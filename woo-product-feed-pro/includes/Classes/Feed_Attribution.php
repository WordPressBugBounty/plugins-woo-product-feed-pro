<?php
/**
 * Author: Rymera Web Co
 *
 * @package AdTribes\PFP\Classes
 */

namespace AdTribes\PFP\Classes;

use AdTribes\PFP\Abstracts\Abstract_Class;
use AdTribes\PFP\Factories\Product_Feed;
use AdTribes\PFP\Helpers\Product_Feed_Helper;
use AdTribes\PFP\Traits\Singleton_Trait;

defined( 'ABSPATH' ) || exit;

/**
 * Attributes WooCommerce orders to the feed that brought the shopper.
 *
 * Every feed appends `utm_source` and `utm_campaign` to its product links, and
 * WooCommerce Order Attribution stores the landing UTMs on each order. This class
 * joins the two (issue #1184):
 *
 * - At checkout it stamps `_adt_pfp_attributed_feed_id` on the order when exactly
 *   one feed matches both the source and the campaign. When the source matches
 *   but the campaign does not pick out one feed, it stamps the channel key in
 *   `_adt_pfp_attributed_channel` instead, and the order counts for no feed.
 * - It rolls the stamped orders up per feed for 7, 30 and 90 days.
 * - It backfills the orders of the last 90 days once, through Action Scheduler.
 *
 * Attribution is last-click and session-based, so the totals undercount. They
 * are a trend signal, not an accounting figure.
 *
 * @since 13.5.9
 */
class Feed_Attribution extends Abstract_Class {

    use Singleton_Trait;

    /**
     * Order meta key that holds the attributed feed ID.
     *
     * @since 13.5.9
     *
     * @var string
     */
    const FEED_META_KEY = '_adt_pfp_attributed_feed_id';

    /**
     * Order meta key that holds the attributed channel key.
     *
     * @since 13.5.9
     *
     * @var string
     */
    const CHANNEL_META_KEY = '_adt_pfp_attributed_channel';

    /**
     * The periods, in days, the totals are rolled up for.
     *
     * @since 13.5.9
     *
     * @var int[]
     */
    const PERIODS = array( 7, 30, 90 );

    /**
     * Order statuses that count towards the totals, without the `wc-` prefix.
     *
     * @since 13.5.9
     *
     * @var string[]
     */
    const COUNTED_STATUSES = array( 'processing', 'completed', 'on-hold' );

    /**
     * Prefix of the per-feed totals transient.
     *
     * @since 13.5.9
     *
     * @var string
     */
    const CACHE_PREFIX = 'adt_pfp_feed_attribution_';

    /**
     * Number of orders the backfill stamps per batch.
     *
     * @since 13.5.9
     *
     * @var int
     */
    const BACKFILL_BATCH_SIZE = 100;

    /**
     * Check if WooCommerce Order Attribution is enabled.
     *
     * With it off, WooCommerce stores no UTMs on orders, so there is nothing to
     * match and no totals query runs.
     *
     * @since 13.5.9
     * @access public
     *
     * @return bool
     */
    public static function is_order_attribution_enabled() {
        if ( ! class_exists( 'Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
            return false;
        }

        return \Automattic\WooCommerce\Utilities\FeaturesUtil::feature_is_enabled( 'order_attribution' );
    }

    /**
     * Stamp the attributed feed, or the channel, on an order.
     *
     * An order that is already stamped is left alone, so a re-run of a checkout
     * hook or of the backfill never moves an order to another feed.
     *
     * @since 13.5.9
     * @access public
     *
     * @param \WC_Order|int $order The order or order ID.
     * @return bool True when the order was stamped.
     */
    public static function stamp_order( $order ) {
        $order = is_a( $order, 'WC_Order' ) ? $order : wc_get_order( $order );
        if ( ! is_a( $order, 'WC_Order' ) || is_a( $order, 'WC_Order_Refund' ) ) {
            return false;
        }

        if ( '' !== (string) $order->get_meta( self::FEED_META_KEY ) || '' !== (string) $order->get_meta( self::CHANNEL_META_KEY ) ) {
            return false;
        }

        $utm_source   = trim( (string) $order->get_meta( '_wc_order_attribution_utm_source' ) );
        $utm_campaign = trim( (string) $order->get_meta( '_wc_order_attribution_utm_campaign' ) );

        // WooCommerce writes no attribution meta for this order.
        if ( '' === $utm_source ) {
            return false;
        }

        $match = self::match_feed( $utm_source, $utm_campaign );

        if ( $match['feed_id'] ) {
            $order->update_meta_data( self::FEED_META_KEY, $match['feed_id'] );
        } elseif ( '' !== $match['channel'] ) {
            $order->update_meta_data( self::CHANNEL_META_KEY, $match['channel'] );
        } else {
            return false;
        }

        $order->save_meta_data();

        if ( $match['feed_id'] ) {
            self::clear_cache( $match['feed_id'] );
        }

        return true;
    }

    /**
     * Find the feed, or the channel, an order's UTMs point to.
     *
     * A feed ID is returned only when exactly one feed matches both the source and
     * the campaign. When no feed or more than one feed matches both, but some feeds
     * match the source, the channel of those feeds is returned instead - provided
     * they all belong to one channel. The comparison follows the column collation,
     * which is case-insensitive on a default WordPress install.
     *
     * @since 13.5.9
     * @access public
     *
     * @param string $utm_source   The order's utm_source.
     * @param string $utm_campaign The order's utm_campaign.
     * @return array{feed_id: int, channel: string} The match; 0 and '' when none.
     */
    public static function match_feed( $utm_source, $utm_campaign ) {
        global $wpdb;

        $match = array(
            'feed_id' => 0,
            'channel' => '',
        );

        $rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->prepare(
                "SELECT p.ID, camp.meta_value AS utm_campaign, ch.meta_value AS channel_hash
                    FROM {$wpdb->posts} p
                    INNER JOIN {$wpdb->postmeta} src ON src.post_id = p.ID AND src.meta_key = %s AND src.meta_value = %s
                    LEFT JOIN {$wpdb->postmeta} camp ON camp.post_id = p.ID AND camp.meta_key = %s
                    LEFT JOIN {$wpdb->postmeta} ch ON ch.post_id = p.ID AND ch.meta_key = %s
                    WHERE p.post_type = %s
                        AND p.post_status IN ( 'publish', 'draft' )",
                Product_Feed::META_PREFIX . 'utm_source',
                $utm_source,
                Product_Feed::META_PREFIX . 'utm_campaign',
                Product_Feed::META_PREFIX . 'channel_hash',
                Product_Feed::POST_TYPE
            )
        );

        if ( empty( $rows ) ) {
            return $match;
        }

        $campaign_matches = array();
        $channels         = array();

        foreach ( $rows as $row ) {
            if ( '' !== $utm_campaign && 0 === strcasecmp( trim( (string) $row->utm_campaign ), $utm_campaign ) ) {
                $campaign_matches[] = absint( $row->ID );
            }

            $channel_data = Product_Feed_Helper::get_channel_from_legacy_channel_hash( (string) $row->channel_hash );
            if ( ! empty( $channel_data['name'] ) ) {
                $channels[] = sanitize_key( $channel_data['name'] );
            }
        }

        if ( 1 === count( $campaign_matches ) ) {
            $match['feed_id'] = $campaign_matches[0];
            return $match;
        }

        $channels = array_unique( $channels );
        if ( 1 === count( $channels ) ) {
            $match['channel'] = reset( $channels );
        }

        return $match;
    }

    /**
     * Get the attributed totals of a feed for one period.
     *
     * @since 13.5.9
     * @access public
     *
     * @param Product_Feed|int $feed The feed or feed ID.
     * @param int              $days The period in days: 7, 30 or 90.
     * @return array{orders: int, revenue: float, items: int} The totals.
     */
    public static function get_totals( $feed, $days ) {
        $summary = self::get_summary( $feed );

        return $summary['periods'][ absint( $days ) ] ?? self::empty_totals();
    }

    /**
     * Get the attributed totals of a feed for every period, and its last order date.
     *
     * Cached per feed in a transient. The cache is cleared when a stamped order is
     * created or changes status, and expires after a few hours so the periods roll
     * forward on a quiet store too.
     *
     * Revenue adds only orders placed in the store currency, so totals of a
     * multi-currency store are not mixed. Orders and items count every order.
     *
     * @since 13.5.9
     * @access public
     *
     * @param Product_Feed|int $feed The feed or feed ID.
     * @return array{periods: array, last_order_date: string} Totals keyed by days, and the GMT date of the last attributed order ('' when none).
     */
    public static function get_summary( $feed ) {
        $feed_id = is_object( $feed ) ? absint( $feed->id ) : absint( $feed );

        $summary = array(
            'periods'         => array_fill_keys( self::PERIODS, self::empty_totals() ),
            'last_order_date' => '',
        );

        if ( ! $feed_id || ! self::is_order_attribution_enabled() ) {
            return $summary;
        }

        $cached = get_transient( self::CACHE_PREFIX . $feed_id );
        if ( is_array( $cached ) ) {
            return $cached;
        }

        $max_days       = max( self::PERIODS );
        $now            = time();
        $store_currency = get_woocommerce_currency();

        foreach ( self::query_orders( $feed_id, gmdate( 'Y-m-d H:i:s', $now - $max_days * DAY_IN_SECONDS ) ) as $row ) {
            $order_time = strtotime( $row->date_gmt . ' UTC' );

            foreach ( self::PERIODS as $days ) {
                if ( $order_time >= $now - $days * DAY_IN_SECONDS ) {
                    ++$summary['periods'][ $days ]['orders'];
                    $summary['periods'][ $days ]['items'] += absint( $row->items );
                    if ( $store_currency === $row->currency ) {
                        $summary['periods'][ $days ]['revenue'] += (float) $row->total;
                    }
                }
            }
        }

        foreach ( self::PERIODS as $days ) {
            $summary['periods'][ $days ]['revenue'] = round( $summary['periods'][ $days ]['revenue'], 2 );
        }

        $summary['last_order_date'] = self::query_last_order_date( $feed_id );

        set_transient( self::CACHE_PREFIX . $feed_id, $summary, 6 * HOUR_IN_SECONDS );

        return $summary;
    }

    /**
     * Get the feeds that have UTM tracking off.
     *
     * Orders from these feeds cannot be attributed, because their product links
     * carry no UTM parameters (issue #1185). Feeds without the meta use the
     * default, which is on.
     *
     * @since 13.5.9
     * @access public
     *
     * @param int $limit The maximum number of feeds to return.
     * @return array{count: int, feeds: \WP_Post[]} The number of feeds with UTM tracking off, and up to $limit of them.
     */
    public static function get_utm_disabled_feeds( $limit = 3 ) {
        $query = new \WP_Query(
            array(
                'post_type'              => Product_Feed::POST_TYPE,
                'post_status'            => array( 'publish', 'draft' ),
                'posts_per_page'         => absint( $limit ),
                'orderby'                => 'title',
                'order'                  => 'ASC',
                'meta_key'               => Product_Feed::META_PREFIX . 'utm_enabled', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
                'meta_value'             => 'no', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
                'update_post_meta_cache' => false,
                'update_post_term_cache' => false,
            )
        );

        return array(
            'count' => (int) $query->found_posts,
            'feeds' => $query->posts,
        );
    }

    /**
     * Get the totals row with every value at zero.
     *
     * @since 13.5.9
     * @access private
     *
     * @return array{orders: int, revenue: float, items: int}
     */
    private static function empty_totals() {
        return array(
            'orders'  => 0,
            'revenue' => 0.0,
            'items'   => 0,
        );
    }

    /**
     * Query the counted orders stamped with a feed since a date.
     *
     * Reads the order tables directly, the same way `Orders::get_orders()` does,
     * so HPOS and legacy storage return the same rows.
     *
     * @since 13.5.9
     * @access private
     *
     * @param int    $feed_id  The feed ID.
     * @param string $since    GMT date (Y-m-d H:i:s) of the oldest order to include.
     * @return object[] Rows with date_gmt, total, currency and items.
     */
    private static function query_orders( $feed_id, $since ) {
        global $wpdb;

        $items_sql = "SELECT COALESCE( SUM( qty.meta_value ), 0 )
            FROM {$wpdb->prefix}woocommerce_order_items oi
            INNER JOIN {$wpdb->prefix}woocommerce_order_itemmeta qty ON qty.order_item_id = oi.order_item_id AND qty.meta_key = '_qty'
            WHERE oi.order_item_type = 'line_item'";

        $statuses = self::get_counted_statuses_sql();

        if ( self::is_hpos_enabled() ) {
            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT o.date_created_gmt AS date_gmt, o.total_amount AS total, o.currency AS currency,
                        ( {$items_sql} AND oi.order_id = o.id ) AS items
                        FROM {$wpdb->prefix}wc_orders o
                        INNER JOIN {$wpdb->prefix}wc_orders_meta om ON om.order_id = o.id AND om.meta_key = %s AND om.meta_value = %s
                        WHERE o.type = 'shop_order'
                            AND o.status IN ( {$statuses} )
                            AND o.date_created_gmt >= %s",
                    self::FEED_META_KEY,
                    (string) $feed_id,
                    $since
                )
            );
        } else {
            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT p.post_date_gmt AS date_gmt, pt.meta_value AS total, pc.meta_value AS currency,
                        ( {$items_sql} AND oi.order_id = p.ID ) AS items
                        FROM {$wpdb->posts} p
                        INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = %s AND pm.meta_value = %s
                        LEFT JOIN {$wpdb->postmeta} pt ON pt.post_id = p.ID AND pt.meta_key = '_order_total'
                        LEFT JOIN {$wpdb->postmeta} pc ON pc.post_id = p.ID AND pc.meta_key = '_order_currency'
                        WHERE p.post_type = 'shop_order'
                            AND p.post_status IN ( {$statuses} )
                            AND p.post_date_gmt >= %s",
                    self::FEED_META_KEY,
                    (string) $feed_id,
                    $since
                )
            );
            // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        }

        return is_array( $rows ) ? $rows : array();
    }

    /**
     * Query the GMT date of the last counted order stamped with a feed.
     *
     * @since 13.5.9
     * @access private
     *
     * @param int $feed_id The feed ID.
     * @return string GMT date (Y-m-d H:i:s), or '' when the feed has none.
     */
    private static function query_last_order_date( $feed_id ) {
        global $wpdb;

        $statuses = self::get_counted_statuses_sql();

        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        if ( self::is_hpos_enabled() ) {
            $date = $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT MAX( o.date_created_gmt )
                        FROM {$wpdb->prefix}wc_orders o
                        INNER JOIN {$wpdb->prefix}wc_orders_meta om ON om.order_id = o.id AND om.meta_key = %s AND om.meta_value = %s
                        WHERE o.type = 'shop_order'
                            AND o.status IN ( {$statuses} )",
                    self::FEED_META_KEY,
                    (string) $feed_id
                )
            );
        } else {
            $date = $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT MAX( p.post_date_gmt )
                        FROM {$wpdb->posts} p
                        INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = %s AND pm.meta_value = %s
                        WHERE p.post_type = 'shop_order'
                            AND p.post_status IN ( {$statuses} )",
                    self::FEED_META_KEY,
                    (string) $feed_id
                )
            );
        }
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

        return (string) $date;
    }

    /**
     * Get the counted statuses as a quoted SQL list, with the `wc-` prefix.
     *
     * Built from a class constant, so it holds no user input.
     *
     * @since 13.5.9
     * @access private
     *
     * @return string
     */
    private static function get_counted_statuses_sql() {
        return "'wc-" . implode( "', 'wc-", self::COUNTED_STATUSES ) . "'";
    }

    /**
     * Check if HPOS is the authoritative order storage.
     *
     * @since 13.5.9
     * @access private
     *
     * @return bool
     */
    private static function is_hpos_enabled() {
        return class_exists( 'Automattic\WooCommerce\Utilities\OrderUtil' )
            && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
    }

    /**
     * Clear the cached totals of a feed.
     *
     * @since 13.5.9
     * @access public
     *
     * @param int $feed_id The feed ID.
     */
    public static function clear_cache( $feed_id ) {
        delete_transient( self::CACHE_PREFIX . absint( $feed_id ) );
    }

    /**
     * Clear the cached totals of the feed an order is stamped with.
     *
     * @since 13.5.9
     * @access public
     *
     * @param int $order_id The order ID.
     */
    public static function clear_cache_for_order( $order_id ) {
        $order = wc_get_order( $order_id );
        if ( ! is_a( $order, 'WC_Order' ) ) {
            return;
        }

        $feed_id = absint( $order->get_meta( self::FEED_META_KEY ) );
        if ( $feed_id ) {
            self::clear_cache( $feed_id );
        }
    }

    /**
     * Queue the one-time backfill of the last 90 days of orders.
     *
     * @since 13.5.9
     * @access public
     *
     * @return bool True when the backfill is queued or already queued.
     */
    public static function schedule_backfill() {
        if ( ! function_exists( 'as_schedule_single_action' ) || ! function_exists( 'as_has_scheduled_action' ) ) {
            return false;
        }

        if ( as_has_scheduled_action( ADT_PFP_AS_FEED_ATTRIBUTION_BACKFILL, null, ADT_PFP_AS_FEED_ATTRIBUTION_BACKFILL_GROUP ) ) {
            return true;
        }

        // The cutoff is fixed here and passed to every batch. A window that moved
        // between batches would shift the pages and skip orders.
        return (bool) as_schedule_single_action(
            time() + 60,
            ADT_PFP_AS_FEED_ATTRIBUTION_BACKFILL,
            array( 1, time() - max( self::PERIODS ) * DAY_IN_SECONDS ),
            ADT_PFP_AS_FEED_ATTRIBUTION_BACKFILL_GROUP
        );
    }

    /**
     * Action Scheduler callback: stamp one page of orders, then queue the next.
     *
     * The page is taken from all orders since the cutoff that carry a utm_source,
     * not only the unstamped ones, so an order that matches no feed does not stay
     * in the set and the pages stay stable while the batch stamps them. Legacy
     * storage drops the `meta_query` argument, so the same clause is added there
     * through the CPT query filter.
     *
     * @since 13.5.9
     * @access public
     *
     * @param int $page   The page of orders to stamp, from 1.
     * @param int $cutoff Unix time of the oldest order to stamp, fixed when the backfill is queued.
     */
    public function as_backfill_callback( $page = 1, $cutoff = 0 ) {
        $page   = max( 1, absint( $page ) );
        $cutoff = absint( $cutoff ) ? absint( $cutoff ) : time() - max( self::PERIODS ) * DAY_IN_SECONDS;

        $utm_source_clause = array(
            'key'     => '_wc_order_attribution_utm_source',
            'compare' => 'EXISTS',
        );

        $add_cpt_clause = function ( $query ) use ( $utm_source_clause ) {
            $query['meta_query'][] = $utm_source_clause; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
            return $query;
        };
        add_filter( 'woocommerce_order_data_store_cpt_get_orders_query', $add_cpt_clause );

        $order_ids = wc_get_orders(
            array(
                'type'         => 'shop_order',
                'date_created' => '>=' . $cutoff,
                'meta_query'   => array( $utm_source_clause ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
                'orderby'      => 'ID',
                'order'        => 'ASC',
                'limit'        => self::BACKFILL_BATCH_SIZE,
                'paged'        => $page,
                'return'       => 'ids',
            )
        );

        remove_filter( 'woocommerce_order_data_store_cpt_get_orders_query', $add_cpt_clause );

        foreach ( $order_ids as $order_id ) {
            self::stamp_order( $order_id );
        }

        if ( count( $order_ids ) >= self::BACKFILL_BATCH_SIZE ) {
            as_schedule_single_action(
                time(),
                ADT_PFP_AS_FEED_ATTRIBUTION_BACKFILL,
                array( $page + 1, $cutoff ),
                ADT_PFP_AS_FEED_ATTRIBUTION_BACKFILL_GROUP
            );
        }
    }

    /**
     * Run the class.
     *
     * @codeCoverageIgnore
     * @since 13.5.9
     * @access public
     */
    public function run() {
        // Priority 100: WooCommerce writes the attribution meta earlier in the same request.
        add_action( 'woocommerce_checkout_order_processed', array( self::class, 'stamp_order' ), 100, 1 );
        add_action( 'woocommerce_store_api_checkout_order_processed', array( self::class, 'stamp_order' ), 100, 1 );

        add_action( 'woocommerce_order_status_changed', array( self::class, 'clear_cache_for_order' ), 10, 1 );
        add_action( 'woocommerce_trash_order', array( self::class, 'clear_cache_for_order' ), 10, 1 );
        add_action( 'woocommerce_untrash_order', array( self::class, 'clear_cache_for_order' ), 10, 1 );
        add_action( 'woocommerce_before_delete_order', array( self::class, 'clear_cache_for_order' ), 10, 1 );

        add_action( ADT_PFP_AS_FEED_ATTRIBUTION_BACKFILL, array( $this, 'as_backfill_callback' ), 10, 2 );
    }
}
