<?php
/**
 * Author: Rymera Web Co.
 *
 * @package AdTribes\PFP\Classes
 */

namespace AdTribes\PFP\Classes;

defined( 'ABSPATH' ) || exit;

use AdTribes\PFP\Abstracts\Abstract_Class;
use AdTribes\PFP\Traits\Singleton_Trait;
use AdTribes\PFP\Factories\Admin_Notice;
use AdTribes\PFP\Factories\Product_Feed;
use AdTribes\PFP\Factories\Vite_App;
use AdTribes\PFP\Helpers\Helper;
use AdTribes\PFP\Helpers\Product_Feed_Helper;
use AdTribes\PFP\Classes\Admin_Pages\Settings_Page;
use AdTribes\PFP\Classes\Admin_Pages\Edit_Feed_Page;
use AdTribes\PFP\Classes\Feed_Migration\Abstract_Source;
use AdTribes\PFP\Classes\Feed_Migration\Source_CTX_Feed;
use AdTribes\PFP\Classes\Feed_Migration\Source_Rex_Feed;

/**
 * Migrates feed configurations from other feed plugins.
 *
 * The tool lives on the Settings > Export / Import tab. A one-time notice points to
 * it when another feed plugin with feeds is installed. The import only reads the
 * other plugin's data, and it always creates new feeds as drafts.
 *
 * @since 13.6.0
 */
class Feed_Migration extends Abstract_Class {

    use Singleton_Trait;

    /**
     * Notice key, also used as the dismiss nonce suffix.
     *
     * @since 13.6.0
     */
    const NOTICE_KEY = 'feed_migration';

    /**
     * Option set when the notice is dismissed or feeds are imported.
     *
     * @since 13.6.0
     */
    const NOTICE_DISMISSED_OPTION = 'adt_pfp_feed_migration_notice_dismissed';

    /**
     * Transient that holds the feed count of each source for the notice.
     *
     * @since 13.6.0
     */
    const NOTICE_COUNTS_TRANSIENT = 'adt_pfp_feed_migration_notice_counts';

    /**
     * Post meta that records the source of an imported feed.
     *
     * @since 13.6.0
     */
    const SOURCE_META = 'adt_migrated_from';

    /**
     * Get the supported source plugins.
     *
     * @since 13.6.0
     * @return Abstract_Source[] Keyed by source ID.
     */
    public function get_sources() {
        $sources = array();
        foreach ( array( new Source_CTX_Feed(), new Source_Rex_Feed() ) as $source ) {
            $sources[ $source->get_id() ] = $source;
        }

        return $sources;
    }

    /**
     * Get the sources that have feeds, with their feeds.
     *
     * @since 13.6.0
     * @return array[] List of `array( 'source' => Abstract_Source, 'feeds' => array )`.
     */
    public function get_sources_with_feeds() {
        $found = array();
        foreach ( $this->get_sources() as $source ) {
            $feeds = $source->get_feeds();
            if ( ! empty( $feeds ) ) {
                $found[] = array(
                    'source' => $source,
                    'feeds'  => $feeds,
                );
            }
        }

        return $found;
    }

    /**
     * Get the source feeds that were imported before.
     *
     * @since 13.6.0
     * @return array Keys are `{source ID}:{feed ID}`.
     */
    public function get_imported_feed_keys() {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $keys = $wpdb->get_col(
            $wpdb->prepare(
                "SELECT pm.meta_value FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = %s AND p.post_type = %s AND p.post_status != 'trash'",
                self::SOURCE_META,
                Product_Feed::POST_TYPE
            )
        );

        return array_fill_keys( $keys, true );
    }

    /**
     * Get the URL of the migration tool.
     *
     * @since 13.6.0
     * @return string
     */
    public function get_tool_url() {
        return add_query_arg(
            array(
                'page' => Settings_Page::MENU_SLUG,
                'tab'  => 'export_import',
            ),
            admin_url( 'admin.php' )
        ) . '#adt-feed-migration';
    }

    /**
     * Show the one-time notice when an installed feed plugin has feeds.
     *
     * @since 13.6.0
     * @access public
     */
    public function display_notice() {
        // The shared dismiss handler requires `manage_options`, so the notice does too.
        if ( ! current_user_can( 'manage_options' ) || ! Helper::is_plugin_page() || get_option( self::NOTICE_DISMISSED_OPTION ) ) {
            return;
        }

        // The tool itself is on the Export / Import tab.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if ( isset( $_GET['tab'] ) && 'export_import' === sanitize_key( wp_unslash( $_GET['tab'] ) ) ) {
            return;
        }

        // Count the feeds once an hour, not on each page load.
        $counts = get_transient( self::NOTICE_COUNTS_TRANSIENT );
        if ( ! is_array( $counts ) ) {
            $counts = array();
            foreach ( $this->get_sources() as $source ) {
                $counts[ $source->get_id() ] = $source->is_installed() ? $source->count_feeds() : 0;
            }
            set_transient( self::NOTICE_COUNTS_TRANSIENT, $counts, HOUR_IN_SECONDS );
        }

        $messages = array();
        foreach ( $this->get_sources() as $id => $source ) {
            $count = $counts[ $id ] ?? 0;
            if ( $count ) {
                $messages[] = sprintf(
                    /* translators: 1: number of feeds, 2: plugin name. */
                    _n( 'We found %1$d feed from %2$s.', 'We found %1$d feeds from %2$s.', $count, 'woo-product-feed-pro' ),
                    $count,
                    $source->get_label()
                );
            }
        }

        if ( empty( $messages ) ) {
            return;
        }

        $message = '<p>' . esc_html( implode( ' ', $messages ) ) . ' '
            . esc_html__( 'Import them into Product Feed Pro so you do not have to set them up again.', 'woo-product-feed-pro' ) . '</p>'
            . '<p><a class="button button-primary" href="' . esc_url( $this->get_tool_url() ) . '">'
            . esc_html__( 'Import feeds', 'woo-product-feed-pro' ) . '</a></p>';

        $notice = new Admin_Notice(
            $message,
            'info',
            true,
            true,
            array(
                'notice_id' => self::NOTICE_KEY,
                'class'     => 'adt-pfp-feed-migration-notice',
                'nonce'     => wp_create_nonce( 'adt_pfp_dismiss_notice_' . self::NOTICE_KEY ),
            )
        );
        $notice->add_notice();
    }

    /**
     * Remember that the notice was dismissed.
     *
     * Runs after the dismiss AJAX request has passed its nonce and capability checks.
     *
     * @since 13.6.0
     * @access public
     *
     * @param string $notice_key Notice key.
     */
    public function dismiss_notice( $notice_key ) {
        if ( self::NOTICE_KEY === $notice_key ) {
            update_option( self::NOTICE_DISMISSED_OPTION, time(), false );
        }
    }

    /**
     * Count the feeds again after a plugin is installed or activated.
     *
     * @since 13.6.0
     * @access public
     */
    public function clear_notice_counts() {
        delete_transient( self::NOTICE_COUNTS_TRANSIENT );
    }

    /**
     * Enqueue the migration tool script on the Export / Import tab.
     *
     * @since 13.6.0
     * @access public
     */
    public function enqueue_scripts() {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended
        $page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';
        $tab  = isset( $_GET['tab'] ) ? sanitize_text_field( wp_unslash( $_GET['tab'] ) ) : '';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        if ( Settings_Page::MENU_SLUG !== $page || 'export_import' !== $tab ) {
            return;
        }

        $vite_app = new Vite_App(
            'adt-feed-migration-script',
            'src/vanilla/feed-migration/index.ts',
            array( 'jquery', 'wp-i18n' ),
            array(
                'nonce' => wp_create_nonce( 'adt_feed_migration' ),
            ),
            'adtFeedMigration',
            array()
        );
        $vite_app->enqueue();
    }

    /**
     * Render the migration tool on the Export / Import tab.
     *
     * @since 13.6.0
     * @access public
     */
    public function render_tool() {
        Helper::locate_admin_template(
            'settings/feed-migration.php',
            true,
            true,
            array(
                'sources_with_feeds' => $this->get_sources_with_feeds(),
                'sources'            => $this->get_sources(),
                'imported'           => $this->get_imported_feed_keys(),
            )
        );
    }

    /**
     * Handle the review and import AJAX requests.
     *
     * @since 13.6.0
     * @access public
     */
    public function ajax_feed_migration() {
        check_ajax_referer( 'adt_feed_migration', 'nonce' );

        if ( ! Helper::is_current_user_allowed() ) {
            wp_send_json_error( array( 'message' => __( 'You do not have permission to perform this action.', 'woo-product-feed-pro' ) ) );
        }

        // phpcs:disable WordPress.Security.NonceVerification.Missing
        $step      = isset( $_POST['step'] ) ? sanitize_key( wp_unslash( $_POST['step'] ) ) : '';
        $source_id = isset( $_POST['source'] ) ? sanitize_key( wp_unslash( $_POST['source'] ) ) : '';
        $feed_ids  = isset( $_POST['feed_ids'] ) ? array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['feed_ids'] ) ) : array();
        // phpcs:enable WordPress.Security.NonceVerification.Missing

        $sources = $this->get_sources();
        if ( ! isset( $sources[ $source_id ] ) ) {
            wp_send_json_error( array( 'message' => __( 'Unknown plugin.', 'woo-product-feed-pro' ) ) );
        }

        $feed_ids = array_filter( $feed_ids );
        if ( empty( $feed_ids ) ) {
            wp_send_json_error( array( 'message' => __( 'Select at least one feed.', 'woo-product-feed-pro' ) ) );
        }

        $source = $sources[ $source_id ];

        if ( 'review' === $step ) {
            wp_send_json_success( array( 'feeds' => $this->review_feeds( $source, $feed_ids ) ) );
        }

        if ( 'import' === $step ) {
            wp_send_json_success( $this->import_feeds( $source, $feed_ids ) );
        }

        wp_send_json_error( array( 'message' => __( 'Invalid action.', 'woo-product-feed-pro' ) ) );
    }

    /**
     * Build the review data for the selected feeds.
     *
     * @since 13.6.0
     *
     * @param Abstract_Source $source   The source plugin.
     * @param string[]        $feed_ids The source feed IDs.
     * @return array
     */
    private function review_feeds( $source, $feed_ids ) {
        $labels = array();
        foreach ( Product_Feed_Attributes::instance()->get_attributes() as $group ) {
            $labels += (array) $group;
        }

        $review = array();
        foreach ( $feed_ids as $feed_id ) {
            $data = $source->build_feed( $feed_id );
            if ( null === $data ) {
                continue;
            }

            $channel    = Product_Feed_Helper::get_channel_from_legacy_channel_hash( $data['channel_hash'] );
            $filters    = 0;
            $attributes = array();

            foreach ( $data['attributes'] as $row ) {
                $is_static    = isset( $row['static_value'] );
                $attributes[] = array(
                    'attribute' => $row['attribute'],
                    'value'     => $is_static ? $row['mapfrom'] : ( $labels[ $row['mapfrom'] ] ?? $row['mapfrom'] ),
                    'is_static' => $is_static,
                    'is_empty'  => ! $is_static && '' === $row['mapfrom'],
                );
            }

            foreach ( array( 'include', 'exclude' ) as $mode ) {
                foreach ( $data['feed_filters'][ $mode ] as $group ) {
                    if ( 'group' === $group['type'] ) {
                        $filters += count( wp_list_filter( $group['fields'], array( 'type' => 'field' ) ) );
                    }
                }
            }

            $review[] = array(
                'id'               => (string) $feed_id,
                'title'            => $data['title'],
                'source_channel'   => $data['source_channel'],
                'channel'          => $channel['name'] ?? '',
                'file_format'      => $data['file_format'],
                'refresh_interval' => Product_Feed_Helper::get_refresh_interval_label( $data['refresh_interval'] ),
                'attributes'       => $attributes,
                'filters'          => $filters,
                'warnings'         => $data['warnings'],
            );
        }

        return $review;
    }

    /**
     * Create a draft Product Feed Pro feed for each selected feed.
     *
     * @since 13.6.0
     *
     * @param Abstract_Source $source   The source plugin.
     * @param string[]        $feed_ids The source feed IDs.
     * @return array `feeds`: list of `array( 'title' => string, 'edit_url' => string )`.
     *               `failed`: titles of the feeds that could not be saved.
     */
    private function import_feeds( $source, $feed_ids ) {
        $imported = array();
        $failed   = array();

        foreach ( $feed_ids as $feed_id ) {
            $data = $source->build_feed( $feed_id );
            if ( null === $data ) {
                continue;
            }

            $hash  = Product_Feed_Helper::generate_legacy_project_hash();
            $props = array_merge(
                array(
                    'channel_hash'        => $data['channel_hash'],
                    'country'             => $data['country'],
                    'file_format'         => $data['file_format'],
                    'file_name'           => $hash,
                    'legacy_project_hash' => $hash,
                    'delimiter'           => $data['delimiter'],
                    'refresh_interval'    => $data['refresh_interval'],
                    'status'              => 'not run yet',
                    'attributes'          => $data['attributes'],
                    'feed_filters'        => $data['feed_filters'],
                ),
                $data['variations']
            );

            $channel = Product_Feed_Helper::get_channel_from_legacy_channel_hash( $data['channel_hash'] );
            if ( ! empty( $channel['utm_source'] ) ) {
                $props['utm_source'] = $channel['utm_source'];
            }

            $feed              = new Product_Feed();
            $feed->title       = $data['title'];
            $feed->post_status = 'draft';
            $feed->set_props( $props );
            $feed->set_data_version( 'feed_filters', '13.4.6' );
            $feed->set_data_version( 'feed_rules', '13.4.6' );
            Feed_Attributes_Migrator::maybe_run_migration( $feed );

            // save() returns 0 or throws when the feed cannot be created.
            try {
                $saved = $feed->save() > 0;
            } catch ( \Exception $e ) {
                $saved = false;
            }

            if ( ! $saved ) {
                $failed[] = $data['title'];
                continue;
            }

            update_post_meta( $feed->id, self::SOURCE_META, $source->get_id() . ':' . $feed_id );

            $imported[] = array(
                'title'    => $feed->title,
                'edit_url' => add_query_arg(
                    array(
                        'page' => Edit_Feed_Page::MENU_SLUG,
                        'id'   => $feed->id,
                    ),
                    admin_url( 'admin.php' )
                ),
            );
        }

        // The user found the tool, so the notice has done its job.
        if ( ! empty( $imported ) ) {
            update_option( self::NOTICE_DISMISSED_OPTION, time(), false );
        }

        return array(
            'feeds'  => $imported,
            'failed' => $failed,
        );
    }

    /**
     * Run the class.
     *
     * @since 13.6.0
     * @access public
     */
    public function run() {
        add_action( 'admin_notices', array( $this, 'display_notice' ) );
        add_action( 'adt_pfp_before_dismiss_admin_notice', array( $this, 'dismiss_notice' ) );
        add_action( 'activated_plugin', array( $this, 'clear_notice_counts' ) );
        add_action( 'upgrader_process_complete', array( $this, 'clear_notice_counts' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
        add_action( 'adt_pfp_settings_page_export_import_tab_content', array( $this, 'render_tool' ) );
        add_action( 'wp_ajax_adt_feed_migration', array( $this, 'ajax_feed_migration' ) );
    }
}
