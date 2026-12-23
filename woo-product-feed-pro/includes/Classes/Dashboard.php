<?php
/**
 * Author: Rymera Web Co.
 *
 * @package AdTribes\PFP\Classes
 */

namespace AdTribes\PFP\Classes;

use AdTribes\PFP\Abstracts\Abstract_Class;
use AdTribes\PFP\Factories\Product_Feed;
use AdTribes\PFP\Factories\Product_Feed_Query;
use AdTribes\PFP\Helpers\Formatting;
use AdTribes\PFP\Helpers\Product_Feed_Helper;
use AdTribes\PFP\Traits\Singleton_Trait;

defined( 'ABSPATH' ) || exit;

/**
 * Dashboard class.
 *
 * Builds the numbers shown on the Dashboard page from data the plugin already
 * stores: feed meta, the products history, the last run's exclusions and the
 * order attribution totals. Nothing here writes new data.
 *
 * @since 13.6.0
 */
class Dashboard extends Abstract_Class {

    use Singleton_Trait;

    /**
     * Holds the class instance object.
     *
     * @since 13.6.0
     * @access protected
     *
     * @var Dashboard $instance
     */
    protected static $instance;

    /**
     * Transient that holds the dashboard data.
     *
     * @since 13.6.0
     */
    const CACHE_KEY = 'adt_pfp_dashboard_data_v2';

    /**
     * Transient that holds the number of products that can be exported.
     *
     * Kept apart from CACHE_KEY, because a feed run clears that cache and this count
     * does not depend on the feeds. A product save or delete clears it.
     *
     * @since 13.6.0
     */
    const ELIGIBLE_CACHE_KEY = 'adt_pfp_dashboard_eligible';

    /**
     * Scheduled refreshes per day of each refresh interval, for the time saved estimate.
     *
     * The keys are the free refresh intervals and the Product Feed Elite custom
     * schedules (Product_Feed_Helper::CUSTOM_REFRESH_SCHEDULES). A custom `hours`
     * schedule refreshes every `schedule_hours` hours, so get_refreshes_per_day()
     * replaces its value.
     *
     * @since 13.6.0
     */
    const REFRESHES_PER_DAY = array(
        'hourly'     => 24,
        'hours'      => 1,
        'daily'      => 1,
        'twicedaily' => 2,
        'weekly'     => 1 / 7,
        'monthly'    => 1 / 30,
        'yearly'     => 1 / 365,
    );

    /**
     * Number of products history entries shown in the sparkline.
     *
     * @since 13.6.0
     */
    const SPARKLINE_RUNS = 10;

    /**
     * Number of feeds listed in the Revenue by feed card.
     *
     * @since 13.6.0
     */
    const REVENUE_FEEDS_SHOWN = 6;

    /**
     * Get the dashboard data.
     *
     * Cached for an hour. The cache is cleared when a feed is saved, a setting or
     * the run status that the Dashboard shows changes in the feed meta (this
     * includes the edit tabs, WP-CLI and Abilities updates), a feed is deleted,
     * finishes a run or crashes, or the list of paused feeds changes.
     *
     * The attributed revenue is not in this cache. It is added on every load from
     * the per-feed totals of Feed_Attribution, which have their own cache that an
     * order of that feed clears. The number of eligible products is not in this
     * cache either. It has its own cache, which a product save or delete clears.
     *
     * @since 13.6.0
     * @access public
     *
     * @return array The dashboard data.
     */
    public function get_data() {
        $data = get_transient( self::CACHE_KEY );
        if ( ! is_array( $data ) ) {
            $data = $this->build_data();
            set_transient( self::CACHE_KEY, $data, HOUR_IN_SECONDS );
        }

        // Read on every load, so the revenue card follows the setting even when the cache was built by another request.
        $data['attribution_enabled'] = Feed_Attribution::is_order_attribution_enabled();

        // Read from its own cache, so a product change shows without a rebuild of the feed data.
        $data['eligible'] = $this->get_eligible_count();

        return $this->add_revenue( $data );
    }

    /**
     * Add the attributed revenue and orders of each feed and of all feeds.
     *
     * @since 13.6.0
     * @access private
     *
     * @param array $data The cached dashboard data.
     * @return array The dashboard data with the revenue and orders of each period.
     */
    private function add_revenue( $data ) {
        // Start from zero, so a cache that already holds revenue does not count it twice.
        foreach ( Feed_Attribution::PERIODS as $days ) {
            $data['periods'][ $days ]['revenue'] = 0.0;
            $data['periods'][ $days ]['orders']  = 0;
        }

        foreach ( $data['feeds'] as $index => $row ) {
            $summary = Feed_Attribution::get_summary( $row['id'] );

            foreach ( Feed_Attribution::PERIODS as $days ) {
                $totals = $summary['periods'][ $days ];

                $data['feeds'][ $index ]['periods'][ $days ] = array(
                    'revenue' => (float) $totals['revenue'],
                    'orders'  => (int) $totals['orders'],
                );

                $data['periods'][ $days ]['revenue'] += (float) $totals['revenue'];
                $data['periods'][ $days ]['orders']  += (int) $totals['orders'];
            }
        }

        return $data;
    }

    /**
     * Clear the cached dashboard data.
     *
     * @since 13.6.0
     * @access public
     */
    public static function clear_cache() {
        delete_transient( self::CACHE_KEY );
    }

    /**
     * Clear the cached number of eligible products.
     *
     * @since 13.6.0
     * @access public
     */
    public static function clear_eligible_cache() {
        delete_transient( self::ELIGIBLE_CACHE_KEY );
    }

    /**
     * Clear the cached number of eligible products when a product or variation is deleted.
     *
     * @since 13.6.0
     * @access public
     *
     * @param int           $post_id The deleted post ID.
     * @param \WP_Post|null $post    The deleted post.
     */
    public function clear_eligible_cache_for_deleted_post( $post_id, $post = null ) {
        if ( $post && in_array( $post->post_type, array( 'product', 'product_variation' ), true ) ) {
            self::clear_eligible_cache();
        }
    }

    /**
     * Clear the cached dashboard data when a feed is deleted.
     *
     * @since 13.6.0
     * @access public
     *
     * @param int           $post_id The deleted post ID.
     * @param \WP_Post|null $post    The deleted post.
     */
    public function clear_cache_for_deleted_feed( $post_id, $post = null ) {
        if ( $post && Product_Feed::POST_TYPE === $post->post_type ) {
            self::clear_cache();
        }
    }

    /**
     * Clear the cached dashboard data when a feed setting that the Dashboard shows changes.
     *
     * Product_Feed::save() calls wp_update_post() only for a title or status change,
     * so a meta-only update (WP-CLI, Abilities) does not fire save_post. WordPress
     * fires the meta hooks only when the value changes, so a batch save that writes
     * the same settings again does not clear the cache.
     *
     * @since 13.6.0
     * @access public
     *
     * @param int|int[] $meta_id   The meta ID, or the meta IDs on delete.
     * @param int       $object_id The post ID.
     * @param string    $meta_key  The meta key.
     */
    public function clear_cache_for_feed_meta( $meta_id, $object_id, $meta_key ) {
        $keys = array( 'adt_utm_enabled', 'adt_refresh_interval', 'adt_custom_refresh_interval', 'adt_country', 'adt_channel_hash', 'adt_file_format', 'adt_status' );

        if ( in_array( $meta_key, $keys, true ) && Product_Feed::POST_TYPE === get_post_type( $object_id ) ) {
            self::clear_cache();
        }
    }

    /**
     * Build the dashboard data from the feeds.
     *
     * @since 13.6.0
     * @access private
     *
     * @return array The dashboard data.
     */
    private function build_data() {
        $query = new Product_Feed_Query(
            array(
                'post_status'    => array( 'draft', 'publish' ),
                'posts_per_page' => -1,
                'orderby'        => 'title',
                'order'          => 'ASC',
            ),
            'edit'
        );

        $blocked = get_option( Product_Feed::ADAPTIVE_BLOCKED_OPTION, array() );
        $blocked = is_array( $blocked ) ? $blocked : array();

        $data = array(
            'periods'     => array_fill_keys(
                Feed_Attribution::PERIODS,
                array(
                    'revenue'   => 0.0, // Added by add_revenue(), outside the cache.
                    'orders'    => 0,
                    'refreshes' => 0.0,
                )
            ),
            'feeds'       => array(),
            'live'        => 0,
            'products'    => 0,
            'tracked'     => 0,
            'channels'    => array(),
            'countries'   => array(),
            'exclusions'  => array(),
            'utm_off'     => array(),
            'utm_off_all' => 0,
        );

        $exclusion_reasons = array_flip( Product_Feed::EXCLUSION_REASONS );

        foreach ( $query->get_posts() as $feed ) {
            $paused   = isset( $blocked[ $feed->id ] );
            $live     = 'publish' === $feed->post_status && ! $paused;
            $latest   = $feed->get_latest_products_in_feed();
            $history  = $this->get_history_counts( $feed->history_products );
            $previous = count( $history ) > 1 ? $history[ count( $history ) - 2 ] : null;
            $channel  = (string) $feed->get_channel( 'name' );

            $row = array(
                'id'               => $feed->id,
                'title'            => $feed->title,
                'channel'          => $channel,
                'country'          => strtoupper( (string) $feed->country ),
                'format'           => (string) $feed->file_format,
                'live'             => $live,
                'paused'           => $paused,
                'utm_enabled'      => (bool) $feed->utm_enabled,
                // The key, not the label, so the cache does not keep the admin language of the request that built it.
                'status'           => Formatting::get_feed_status_key( $feed ),
                'products'         => $latest['count'],
                'expected'         => null,
                // Only a live feed can lose products from its channel, so only a live feed shows a drop.
                'dropped'          => $live && null !== $previous && null !== $latest['count'] && $latest['count'] < $previous,
                'previous'         => $previous,
                'history'          => array_slice( $history, -self::SPARKLINE_RUNS ),
                'last_updated'     => (string) $feed->last_updated,
                'refresh_interval' => (string) $feed->refresh_interval,
                'refreshes'        => $live ? $this->get_refreshes_per_day( $feed ) : 0.0,
                'periods'          => array(), // Added by add_revenue(), outside the cache.
            );

            $expected_vs_actual = $feed->get_expected_vs_actual();
            if ( null !== $expected_vs_actual ) {
                $row['expected'] = $expected_vs_actual['expected'];
            }

            foreach ( Feed_Attribution::PERIODS as $days ) {
                $data['periods'][ $days ]['refreshes'] += $row['refreshes'] * $days;
            }

            if ( $row['utm_enabled'] ) {
                ++$data['tracked'];
            }

            $data['feeds'][] = $row;

            // An inactive or paused feed does not reach its channel now, so only live feeds count in the totals below.
            if ( ! $live ) {
                continue;
            }

            ++$data['live'];
            $data['products'] += (int) $latest['count'];

            // Channels and countries.
            if ( '' !== $channel ) {
                if ( ! isset( $data['channels'][ $channel ] ) ) {
                    $data['channels'][ $channel ] = array(
                        'feeds'     => 0,
                        'products'  => 0,
                        'countries' => array(),
                    );
                }
                ++$data['channels'][ $channel ]['feeds'];
                $data['channels'][ $channel ]['products'] += (int) $latest['count'];
                if ( '' !== $row['country'] ) {
                    $data['channels'][ $channel ]['countries'][ $row['country'] ] = true;
                }
            }
            if ( '' !== $row['country'] ) {
                $data['countries'][ $row['country'] ] = true;
            }

            // Left-out reasons from the last completed run. The expected vs actual counts add
            // the rows that the product query did not return, which the run does not store.
            $last_run = (array) $feed->last_run_exclusions;
            $counts   = null !== $expected_vs_actual
                ? $expected_vs_actual['counts']
                : (array) ( $last_run['counts'] ?? array() );
            foreach ( $counts as $reason => $count ) {
                if ( isset( $exclusion_reasons[ $reason ] ) && (int) $count > 0 ) {
                    $data['exclusions'][ $reason ] = ( $data['exclusions'][ $reason ] ?? 0 ) + (int) $count;
                }
            }
        }

        foreach ( $data['channels'] as $name => $channel ) {
            $data['channels'][ $name ]['countries'] = array_keys( $channel['countries'] );
        }
        uasort(
            $data['channels'],
            static function ( $a, $b ) {
                return $b['products'] <=> $a['products'];
            }
        );
        $data['countries'] = array_keys( $data['countries'] );
        arsort( $data['exclusions'] );

        $utm_off             = Feed_Attribution::get_utm_disabled_feeds( 3 );
        $data['utm_off_all'] = $utm_off['count'];
        foreach ( $utm_off['feeds'] as $post ) {
            $data['utm_off'][] = array(
                'id'    => (int) $post->ID,
                'title' => $post->post_title,
            );
        }

        return $data;
    }

    /**
     * Get the number of products that can be exported.
     *
     * @since 13.6.0
     * @access private
     *
     * @return int The number of eligible products.
     */
    private function get_eligible_count() {
        $eligible = get_transient( self::ELIGIBLE_CACHE_KEY );
        if ( false === $eligible ) {
            $eligible = (int) Product_Feed_Helper::get_product_count_breakdown()['total_eligible'];
            set_transient( self::ELIGIBLE_CACHE_KEY, $eligible, HOUR_IN_SECONDS );
        }

        return (int) $eligible;
    }

    /**
     * Read the product counts out of a products history, oldest first.
     *
     * @since 13.6.0
     * @access private
     *
     * @param mixed $history The products history, as stored in adt_history_products.
     * @return int[] The product count of each run.
     */
    private function get_history_counts( $history ) {
        $counts = array();
        foreach ( (array) $history as $entry ) {
            $count = is_array( $entry ) ? reset( $entry ) : $entry;
            if ( is_numeric( $count ) ) {
                $counts[] = (int) $count;
            }
        }
        return $counts;
    }

    /**
     * Get the number of scheduled refreshes per day of a feed, for the time saved estimate.
     *
     * The count is capped, so a feed that refreshes every hour does not claim
     * an hour of manual work for each refresh.
     *
     * @since 13.6.0
     * @access private
     *
     * @param Product_Feed $feed The feed.
     * @return float Refreshes per day.
     */
    private function get_refreshes_per_day( $feed ) {
        $schedule = (string) $feed->refresh_interval;
        $custom   = array();

        // The custom interval comes from Product Feed Elite.
        if ( 'custom' === $schedule && method_exists( $feed, 'get_custom_refresh_interval' ) ) {
            $custom   = (array) $feed->get_custom_refresh_interval();
            $schedule = (string) ( $custom['schedule'] ?? '' );
        }

        // Only a custom schedule has `hours`, so a free interval cannot match it.
        $count = self::REFRESHES_PER_DAY[ $schedule ] ?? 0;
        $hours = absint( $custom['schedule_hours'] ?? 0 );
        if ( 'hours' === $schedule && $hours > 0 ) {
            // A schedule of more than 24 hours still counts as 1 refresh per day.
            $count = max( 1, 24 / $hours );
        }

        /**
         * Filter the maximum scheduled refreshes per day counted for one feed in the time saved estimate.
         *
         * @since 13.6.0
         *
         * @param float $max The maximum refreshes per day. Default 1.
         * @return float
         */
        $max = (float) apply_filters( 'adt_pfp_dashboard_max_refreshes_per_day', 1 );

        return (float) min( $count, max( 0, $max ) );
    }

    /**
     * Get the minutes of manual work that one refresh saves.
     *
     * @since 13.6.0
     * @access public
     *
     * @return float Minutes per refresh.
     */
    public static function get_minutes_per_refresh() {
        /**
         * Filter the minutes of manual work that one scheduled feed refresh saves.
         *
         * @since 13.6.0
         *
         * @param float $minutes The minutes per refresh. Default 15.
         * @return float
         */
        return max( 0, (float) apply_filters( 'adt_pfp_dashboard_minutes_per_refresh', 15 ) );
    }

    /**
     * Run the class.
     *
     * @since 13.6.0
     * @access public
     */
    public function run() {
        $clear = array( self::class, 'clear_cache' );

        add_action( 'save_post_' . Product_Feed::POST_TYPE, $clear );
        add_action( 'deleted_post', array( $this, 'clear_cache_for_deleted_feed' ), 10, 2 );
        add_action( 'adt_after_product_feed_generation', $clear );
        add_action( 'adt_after_cancel_product_feed', $clear );
        // The products history is written by this action, after the run itself ends.
        add_action( ADT_PFP_AS_PRODUCT_FEED_UPDATE_STATS, $clear, 20 );
        // Edit-tab, WP-CLI and Abilities updates change meta only, so save_post does not fire for them.
        add_action( 'added_post_meta', array( $this, 'clear_cache_for_feed_meta' ), 10, 3 );
        add_action( 'updated_post_meta', array( $this, 'clear_cache_for_feed_meta' ), 10, 3 );
        add_action( 'deleted_post_meta', array( $this, 'clear_cache_for_feed_meta' ), 10, 3 );
        add_action( 'add_option_' . Product_Feed::ADAPTIVE_BLOCKED_OPTION, $clear );
        add_action( 'update_option_' . Product_Feed::ADAPTIVE_BLOCKED_OPTION, $clear );
        add_action( 'delete_option_' . Product_Feed::ADAPTIVE_BLOCKED_OPTION, $clear );

        // A product save or delete can change the number of eligible products.
        add_action( 'save_post_product', array( self::class, 'clear_eligible_cache' ) );
        add_action( 'save_post_product_variation', array( self::class, 'clear_eligible_cache' ) );
        add_action( 'deleted_post', array( $this, 'clear_eligible_cache_for_deleted_post' ), 10, 2 );
    }
}
