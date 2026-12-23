<?php
/**
 * Author: Rymera Web Co.
 *
 * @package AdTribes\PFP\Classes\Admin_Pages
 */

namespace AdTribes\PFP\Classes\Admin_Pages;

use AdTribes\PFP\Abstracts\Admin_Page;
use AdTribes\PFP\Factories\Product_Feed;
use AdTribes\PFP\Factories\Vite_App;
use AdTribes\PFP\Traits\Singleton_Trait;
use AdTribes\PFP\Helpers\Formatting;
use AdTribes\PFP\Helpers\Helper;
use AdTribes\PFP\Classes\Notices;
use AdTribes\PFP\Classes\Setup_Checklist;

/**
 * Manage_Feeds_Page class.
 *
 * @since 13.4.4
 */
class Manage_Feeds_Page extends Admin_Page {

    use Singleton_Trait;

    const MENU_SLUG = 'woo-product-feed';

    /**
     * The feeds table columns that can be sorted.
     *
     * @since 13.6.0
     */
    const SORTABLE_COLUMNS = array( 'name', 'format', 'status', 'last_updated', 'refresh_interval' );

    /**
     * The value of the refresh interval filter for feeds that do not refresh.
     *
     * @since 13.6.0
     */
    const NO_REFRESH_FILTER = 'none';

    /**
     * The query args of the feeds table search and filters. The "Clear search and filters" link removes them.
     *
     * @since 13.6.0
     */
    const FILTER_ARGS = array( 's', 'feed_format', 'feed_status', 'feed_refresh_interval' );

    /**
     * The WP_Query var that marks the feeds table query and holds its search, sort and filters.
     *
     * @since 13.6.0
     */
    const TABLE_QUERY_VAR = 'adt_manage_feeds_table';

    /**
     * Holds the class instance object
     *
     * @since 13.4.4
     * @access protected
     *
     * @var Singleton_Trait $instance object
     */
    protected static $instance;

    /**
     * Initialize the class.
     *
     * @since 13.4.4
     */
    public function init() {
        $this->page_title = apply_filters( 'adt_admin_plugin_page_title', __( 'Product Feed Pro for WooCommerce', 'woo-product-feed-pro' ) );
        $this->menu_title = apply_filters( 'adt_admin_plugin_menu_title', __( 'Product Feed', 'woo-product-feed-pro' ) );
        $this->capability = apply_filters( 'adt_pfp_admin_capability', 'manage_options' );
        $this->menu_slug  = self::MENU_SLUG;
        $this->template   = 'manage-feeds.php';
        $this->icon       = esc_url( ADT_PFP_IMAGES_URL . 'icon-16x16.png' );
        $this->position   = 99;
    }

    /**
     * Get the admin menu priority.
     *
     * @since 13.4.4
     * @return int
     */
    protected function get_priority() {
        return 10;
    }

    /**
     * Enqueue admin scripts.
     *
     * @since 13.4.4
     * @return void
     */
    public function enqueue_scripts() {
        $l10n = Helper::vite_app_common_l10n(
            array(
                'adtNonce'            => wp_create_nonce( 'adt_nonce' ),
                'feedPollingInterval' => apply_filters( 'adt_pfp_feed_polling_interval', 5000 ),
                /**
                 * Filter the time, in milliseconds, that the browser waits for one feed batch.
                 *
                 * The browser stops the request and reports the failure after this time,
                 * so a batch that never answers cannot leave the feed on "Processing".
                 *
                 * @since 13.5.8
                 *
                 * @param int $timeout The timeout in milliseconds. Default 120000.
                 * @return int
                 */
                'feedBatchTimeout'    => absint( apply_filters( 'adt_pfp_feed_batch_timeout', 120000 ) ),
                'tableFilterArgs'     => self::FILTER_ARGS,
            )
        );

        $app = new Vite_App(
            'adt-manage-feeds-script',
            'src/vanilla/manage-feeds/index.ts',
            array( 'jquery', 'wp-i18n', Helper::get_wc_script_handle( 'select2' ) ),
            $l10n,
            'adtObj',
            array( 'woocommerce_admin_styles' )
        );
        $app->enqueue();

        // Setup checklist onboarding card (only when it is actually shown).
        Setup_Checklist::instance()->enqueue();
    }

    /**
     * Add a submenu page.
     *
     * @since 13.4.4
     */
    public function admin_menu() {
        parent::admin_menu();

        add_submenu_page(
            $this->menu_slug,
            __( 'Manage feeds', 'woo-product-feed-pro' ),
            __( 'Manage feeds', 'woo-product-feed-pro' ),
            $this->capability,
            $this->menu_slug,
            array( $this, 'load_admin_page' ),
            10
        );

        // Add notification badge to menu.
        $this->add_notification_badge_to_menu();
    }

    /**
     * Add notification badge to menu title.
     *
     * @since 13.4.5
     * @return void
     */
    private function add_notification_badge_to_menu() {
        global $menu;

        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        $notices      = Notices::instance();
        $unread_count = $notices->get_unread_count();

        if ( $unread_count > 0 ) {
            foreach ( $menu as $key => $item ) {
                if ( isset( $item[2] ) && self::MENU_SLUG === $item[2] ) {
                    // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Intentionally modifying menu item for notification badge.
                    $menu[ $key ][0] .= sprintf(
                        ' <span class="update-plugins count-%1$d"><span class="update-count">%2$d</span></span>',
                        $unread_count,
                        $unread_count
                    );
                    break;
                }
            }
        }
    }

    /**
     * Get product feed setting URL.
     *
     * @since 13.3.5
     * @since 13.6.0 Added the $tab parameter.
     * @access public
     *
     * @param int    $id  The product feed ID.
     * @param string $tab Optional. The edit feed tab to open.
     * @return string
     */
    public static function get_product_feed_setting_url( $id, $tab = '' ) {
        $args = array(
            'page' => 'adt-edit-feed',
            'id'   => $id,
        );
        if ( '' !== $tab ) {
            $args['tab'] = $tab;
        }

        return esc_url( add_query_arg( $args, admin_url( 'admin.php' ) ) );
    }

    /**
     * Add the edit feed action.
     *
     * @since 13.4.4
     * @param object $feed The product feed object.
     */
    public function add_edit_feed_action( $feed ) {
        $actions = array(
            'edit'      => array(
                'class' => 'adt-manage-feeds-action-edit',
                'url'   => self::get_product_feed_setting_url( $feed->id ),
                'label' => __( 'Edit Feed', 'woo-product-feed-pro' ),
                'icon'  => 'lucide--pencil',
            ),
            'duplicate' => array(
                'class' => 'adt-manage-feeds-action-duplicate',
                'label' => __( 'Duplicate Feed', 'woo-product-feed-pro' ),
                'icon'  => 'lucide--files',
            ),
            'refresh'   => array(
                'class' => 'adt-manage-feeds-action-refresh',
                'label' => __( 'Refresh Feed', 'woo-product-feed-pro' ),
                'icon'  => 'lucide--refresh-cw',
            ),
            'cancel'    => array(
                'class' => 'adt-manage-feeds-action-cancel',
                'label' => __( 'Cancel Feed Processing', 'woo-product-feed-pro' ),
                'icon'  => 'lucide--x',
            ),
            'delete'    => array(
                'class' => 'adt-manage-feeds-action-delete',
                'label' => __( 'Delete Feed', 'woo-product-feed-pro' ),
                'icon'  => 'lucide--trash-2',
            ),
        );

        /**
         * Filter the actions for the manage feeds table row.
         *
         * @since 13.4.4
         * @param array $actions The actions.
         * @param object $feed The product feed object.
         */
        $actions = apply_filters( 'adt_manage_feeds_row_actions', $actions, $feed );

        ob_start();
        Helper::locate_admin_template(
            'components/manage-feeds-table-row-action-item.php',
            true,
            false,
            array(
                'actions' => $actions,
                'feed'    => $feed,
            )
        );
        $html = ob_get_clean();

        echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    }

    /**
     * Get the options of the feeds table Format filter, keyed by the stored file format.
     *
     * @since 13.6.0
     * @access public
     *
     * @return array
     */
    public static function get_format_filter_options() {
        $options = array();
        foreach ( Product_Feed::FILE_FORMATS as $file_format ) {
            $options[ $file_format ] = strtoupper( $file_format );
        }

        return $options;
    }

    /**
     * Get the options of the feeds table Status filter, keyed by the feed status key.
     *
     * @since 13.6.0
     * @access public
     *
     * @return array
     */
    public static function get_status_filter_options() {
        $options = array();
        foreach ( array_merge( array( 'processing', 'inactive' ), Formatting::STORED_STATUS_KEYS, array( 'unknown' ) ) as $status_key ) {
            $options[ $status_key ] = Formatting::get_feed_status_key_label( $status_key );
        }

        return $options;
    }

    /**
     * Get the options of the feeds table Refresh Interval filter, keyed by the stored refresh interval.
     *
     * @since 13.6.0
     * @access public
     *
     * @return array
     */
    public static function get_refresh_interval_filter_options() {
        $options = array_map( 'wp_strip_all_tags', Formatting::get_refresh_interval_labels() );

        $options[ self::NO_REFRESH_FILTER ] = __( 'No Refresh', 'woo-product-feed-pro' );

        return $options;
    }

    /**
     * Get the search, sort and filters of the feeds table from the request.
     *
     * Each value is checked against its allowed values. A value that is not set or not allowed is an empty string.
     *
     * @since 13.6.0
     * @access public
     *
     * @return array {
     *     @type string $s                     The feed name search.
     *     @type string $orderby               The sorted column. One of self::SORTABLE_COLUMNS.
     *     @type string $order                 The sort direction: asc or desc.
     *     @type string $feed_format           The Format filter.
     *     @type string $feed_status           The Status filter.
     *     @type string $feed_refresh_interval The Refresh Interval filter.
     * }
     */
    public static function get_table_params() {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only list view arguments.
        $raw = array();
        foreach ( array_merge( self::FILTER_ARGS, array( 'orderby', 'order' ) ) as $arg ) {
            $raw[ $arg ] = isset( $_GET[ $arg ] ) && is_string( $_GET[ $arg ] ) ? sanitize_text_field( wp_unslash( $_GET[ $arg ] ) ) : '';
        }
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        $orderby = in_array( $raw['orderby'], self::SORTABLE_COLUMNS, true ) ? $raw['orderby'] : '';
        $order   = '';
        if ( '' !== $orderby ) {
            $order = 'desc' === strtolower( $raw['order'] ) ? 'desc' : 'asc';
        }

        return array(
            's'                     => $raw['s'],
            'orderby'               => $orderby,
            'order'                 => $order,
            'feed_format'           => isset( self::get_format_filter_options()[ $raw['feed_format'] ] ) ? $raw['feed_format'] : '',
            'feed_status'           => isset( self::get_status_filter_options()[ $raw['feed_status'] ] ) ? $raw['feed_status'] : '',
            'feed_refresh_interval' => isset( self::get_refresh_interval_filter_options()[ $raw['feed_refresh_interval'] ] ) ? $raw['feed_refresh_interval'] : '',
        );
    }

    /**
     * Add the search, filters and sort of the feeds table to its SQL query.
     *
     * Runs only for the query that has the self::TABLE_QUERY_VAR query var. The status uses the same rules as
     * Formatting::get_feed_status_key(), and the sort uses the value the table shows.
     *
     * @since 13.6.0
     * @access public
     *
     * @param array     $clauses The query clauses.
     * @param \WP_Query $query   The query.
     * @return array
     */
    public function filter_feeds_table_query_clauses( $clauses, $query ) {
        $params = $query->get( self::TABLE_QUERY_VAR );
        if ( empty( $params ) || ! is_array( $params ) ) {
            return $clauses;
        }

        global $wpdb;

        // Join each feed meta once, and keep feeds that do not have the meta.
        $joined_meta = array();
        $meta_value  = function ( $key ) use ( $wpdb, &$clauses, &$joined_meta ) {
            $alias = 'adt_mf_' . $key;
            if ( ! isset( $joined_meta[ $key ] ) ) {
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names and a fixed alias.
                $clauses['join']    .= $wpdb->prepare( " LEFT JOIN {$wpdb->postmeta} AS {$alias} ON ( {$alias}.post_id = {$wpdb->posts}.ID AND {$alias}.meta_key = %s )", Product_Feed::META_PREFIX . $key );
                $joined_meta[ $key ] = true;
            }
            return "{$alias}.meta_value";
        };

        // The same rules as Formatting::get_feed_status_key(). Change both together.
        $status_key = function () use ( $wpdb, $meta_value ) {
            $status        = $meta_value( 'status' );
            $stored_status = $wpdb->prepare( implode( ', ', array_fill( 0, count( Formatting::STORED_STATUS_KEYS ), '%s' ) ), Formatting::STORED_STATUS_KEYS );
            return "( CASE WHEN {$status} = 'processing' THEN 'processing'"
                . " WHEN {$wpdb->posts}.post_status <> 'publish' THEN 'inactive'"
                . " WHEN {$status} IN ( {$stored_status} ) THEN {$status}"
                . " ELSE 'unknown' END )";
        };

        $refresh_interval_keys = array_keys( Formatting::get_refresh_interval_labels() );

        if ( ! empty( $params['s'] ) ) {
            $clauses['where'] .= $wpdb->prepare( " AND {$wpdb->posts}.post_title LIKE %s", '%' . $wpdb->esc_like( $params['s'] ) . '%' );
        }

        if ( ! empty( $params['feed_format'] ) ) {
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Columns come from the closures above.
            $clauses['where'] .= $wpdb->prepare( ' AND ' . $meta_value( 'file_format' ) . ' = %s', $params['feed_format'] );
        }

        if ( ! empty( $params['feed_status'] ) ) {
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Columns come from the closures above.
            $clauses['where'] .= $wpdb->prepare( ' AND ' . $status_key() . ' = %s', $params['feed_status'] );
        }

        if ( ! empty( $params['feed_refresh_interval'] ) ) {
            if ( self::NO_REFRESH_FILTER === $params['feed_refresh_interval'] ) {
                // With no interval labels, every feed shows as "No Refresh", so the filter keeps all feeds.
                if ( ! empty( $refresh_interval_keys ) ) {
                    $placeholders = implode( ', ', array_fill( 0, count( $refresh_interval_keys ), '%s' ) );
                    // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Columns come from the closures above. The placeholders are a fixed %s list.
                    $clauses['where'] .= $wpdb->prepare( ' AND COALESCE( ' . $meta_value( 'refresh_interval' ) . ", '' ) NOT IN ( {$placeholders} )", $refresh_interval_keys );
                }
            } else {
                // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Columns come from the closures above.
                $clauses['where'] .= $wpdb->prepare( ' AND ' . $meta_value( 'refresh_interval' ) . ' = %s', $params['feed_refresh_interval'] );
            }
        }

        if ( ! empty( $params['orderby'] ) ) {
            switch ( $params['orderby'] ) {
                case 'name':
                    $sort_by = "{$wpdb->posts}.post_title";
                    break;
                case 'format':
                    $sort_by = $meta_value( 'file_format' );
                    break;
                case 'status':
                    $sort_by = 'CASE ' . $status_key();
                    foreach ( self::get_status_filter_options() as $key => $label ) {
                        $sort_by .= $wpdb->prepare( ' WHEN %s THEN %s', $key, $label );
                    }
                    $sort_by .= ' END';
                    break;
                case 'last_updated':
                    // The feed stores the date as "d M Y H:i:s" text, so convert it to sort by date.
                    $sort_by = 'STR_TO_DATE( NULLIF( ' . $meta_value( 'last_updated' ) . ", '' ), '%d %b %Y %H:%i:%s' )";
                    break;
                case 'refresh_interval':
                    $sort_by = 'CASE COALESCE( ' . $meta_value( 'refresh_interval' ) . ", '' )";
                    foreach ( self::get_refresh_interval_filter_options() as $key => $label ) {
                        if ( self::NO_REFRESH_FILTER !== $key ) {
                            $sort_by .= $wpdb->prepare( ' WHEN %s THEN %s', $key, $label );
                        }
                    }
                    $sort_by .= $wpdb->prepare( ' ELSE %s END', __( 'No Refresh', 'woo-product-feed-pro' ) );
                    break;
                default:
                    $sort_by = '';
                    break;
            }

            if ( '' !== $sort_by ) {
                $order = 'desc' === $params['order'] ? 'DESC' : 'ASC';

                // Two feeds can have the same value and the same post date, so sort by ID last to keep the order and the pages stable.
                $clauses['orderby'] = "{$sort_by} {$order}, {$wpdb->posts}.post_date DESC, {$wpdb->posts}.ID DESC";
            }
        }

        return $clauses;
    }

    /**
     * Run the class.
     *
     * @since 13.4.4
     * @return void
     */
    public function run() {
        parent::run();

        add_action( 'adt_manage_feeds_table_row_actions', array( $this, 'add_edit_feed_action' ) );
        add_filter( 'posts_clauses', array( $this, 'filter_feeds_table_query_clauses' ), 10, 2 );
    }
}
