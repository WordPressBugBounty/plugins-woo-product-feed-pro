<?php
/**
 * Author: Rymera Web Co.
 *
 * @package AdTribes\PFP\Classes
 */

namespace AdTribes\PFP\Classes;

use AdTribes\PFP\Abstracts\Abstract_Class;
use AdTribes\PFP\Helpers\Helper;
use AdTribes\PFP\Traits\Singleton_Trait;
use AdTribes\PFP\Factories\Vite_App;
use AdTribes\PFP\Factories\Admin_Notice;
use AdTribes\PFP\Classes\Admin_Pages\Manage_Feeds_Page;
use AdTribes\PFP\Classes\Admin_Pages\Edit_Feed_Page;
use AdTribes\PFP\Classes\Admin_Pages\License_Page;
use AdTribes\PFP\Factories\Product_Feed;
use AdTribes\PFP\Updates\Version_13_5_9_Feed_File_Name_Update;

/**
 * Notices class.
 *
 * @since 13.4.5
 */
class Notices extends Abstract_Class {

    use Singleton_Trait;

    /**
     * Property that houses all admin notices data.
     *
     * @since 13.4.5
     * @access private
     * @var array
     */
    private $_notices = array();

    /**
     * Key of the Manage Feeds notice about feeds with UTM tracking off.
     *
     * @since 13.5.9
     * @var string
     */
    const UTM_TRACKING_NOTICE_KEY = 'utm_tracking_off';

    /**
     * User meta that holds the time the UTM tracking notice was dismissed.
     *
     * @since 13.5.9
     * @var string
     */
    const UTM_TRACKING_NOTICE_DISMISSED_META = 'adt_pfp_utm_tracking_notice_dismissed';

    /**
     * Key of the notice about feeds that the 13.5.9 update gave a new file name.
     *
     * @since 13.5.9
     * @var string
     */
    const RENAMED_FEED_FILES_NOTICE_KEY = 'renamed_feed_files';

    /**
     * Key of the notice about an Elite licence key with a crack signature.
     *
     * @since 13.6.0
     * @var string
     */
    const ELITE_UNOFFICIAL_COPY_NOTICE_KEY = 'elite_unofficial_copy';

    /**
     * Key of the notice about an Elite licence key that is not valid.
     *
     * @since 13.6.0
     * @var string
     */
    const ELITE_INVALID_KEY_NOTICE_KEY = 'elite_invalid_license_key';

    /**
     * Prefix of the user meta that holds the time an Elite licence key notice was dismissed.
     * The notice key is added to the end.
     *
     * @since 13.6.0
     * @var string
     */
    const ELITE_LICENSE_KEY_NOTICE_DISMISSED_META_PREFIX = 'adt_pfp_dismissed_';

    /**
     * Schedule all notice crons.
     *
     * @since 13.4.5
     * @access public
     */
    public function schedule_cron_notices() {
        $notices = $this->_get_cron_notices();

        foreach ( $notices as $key => $notice ) {
            if ( ! isset( $notice['option'] ) || get_option( $notice['option'] ) === 'dismissed' ) {
                continue;
            }

            // Skip notices that manage their own scheduling (e.g., addon notices from Elite).
            if ( ! empty( $notice['skip_cron'] ) ) {
                continue;
            }

            $this->_schedule_single_notice_cron( $key, $notice['option'], $notice['days'] );
        }
    }

    /**
     * Get notices that needs to be scheduled via cron.
     *
     * For the notification drawer, you can use image urls or icons.
     * icon name from https://icon-sets.iconify.design/lucide/?keyword=lucide
     * example:
     * 'icon' => 'message-square-more',
     *
     * IMPORTANT: When adding a new icon to a notice configuration, you MUST also add it to the
     * safelist in tailwind.config.js. This is because:
     * 1. Tailwind/Iconify cannot parse PHP variables during build time
     * 2. Dynamic icon classes like 'adt-tw-icon-[lucide--{$icon}]' won't be detected automatically
     * 3. Without safelist, the icon CSS won't be generated and icons will not display
     *
     * To add a new icon:
     * 1. Add your notice configuration here with 'icon' => 'your-icon-name'
     * 2. Open tailwind.config.js
     * 3. Add 'adt-tw-icon-[lucide--your-icon-name]' to the safelist array
     * 4. Run npm run dev to rebuild assets
     *
     * @since 13.4.5
     * @access private
     */
    private function _get_cron_notices() {
        $notices = array(
            'review_request'                  => array(
                'option'         => 'adt_pfp_show_review_request_notice',
                'days'           => 10,
                'type'           => 'info',
                'is_dismissible' => true,
                'is_html'        => true,
                'message'        => '<p>' . __( "Hey, I noticed you have been using <strong>Product Feed PRO for WooCommerce</strong> for some time - that's awesome! Could you please do me a BIG favor and give it a 5-star rating on WordPress to help us spread the word and boost our motivation?", 'woo-product-feed-pro' ) . '</p>',
                'icon'           => 'message-square-more',
                'actions'        => array(
                    array(
                        'type'        => 'primary',
                        'link'        => 'https://wordpress.org/support/plugin/woo-product-feed-pro/reviews/?filter=5#new-post',
                        'is_external' => true,
                        'text'        => __( 'Ok, you deserve it', 'woo-product-feed-pro' ),
                        'class'       => 'adt-pfp-review-action',
                        'data'        => array( 'response' => 'primary' ),
                    ),
                    array(
                        'type'  => 'secondary',
                        'link'  => '#',
                        'text'  => __( 'Nope, maybe later', 'woo-product-feed-pro' ),
                        'class' => 'adt-pfp-review-action',
                        'data'  => array( 'response' => 'snooze' ),
                    ),
                    array(
                        'type'  => 'secondary',
                        'link'  => '#',
                        'text'  => __( 'I already did', 'woo-product-feed-pro' ),
                        'class' => 'adt-pfp-review-action',
                        'data'  => array( 'response' => 'dismissed' ),
                    ),
                ),
            ),
            'store_agent_recommendation'      => array(
                'notice_type'     => 'plugin_recommendation',
                'plugin_slug'     => 'storeagent-ai-for-woocommerce',
                'plugin_basename' => 'storeagent-ai-for-woocommerce/storeagent-ai-for-woocommerce.php',
                'option'          => 'adt_show_store_agent_recommendation_notice',
                'days'            => 14,
                'is_dismissible'  => true,
                'type'            => 'info',
                'message'         => array(
                    '<h3>' . __( 'Turn More Clicks Into Sales With AI Chat', 'woo-product-feed-pro' ) . '</h3>',
                    '<p>' . __( 'You\'re already driving high-quality traffic with Product Feed PRO. Now make sure those visitors convert. Our sister plugin, StoreAgent, adds an AI-powered chat assistant to your store that answers customer questions instantly, removes purchase doubts, and helps turn browsers into buyers.', 'woo-product-feed-pro' ) . '</p>',
                ),
                'image_url'       => 'https://ps.w.org/storeagent-ai-for-woocommerce/assets/icon-128x128.png',
                'is_html'         => true,
                'actions'         => array(
                    array(
                        'type'  => 'primary',
                        'class' => 'adt-pfp-install-plugin',
                        'data'  => array( 'plugin_slug' => 'storeagent-ai-for-woocommerce' ),
                        'text'  => __( 'Install Now', 'woo-product-feed-pro' ),
                    ),
                    array(
                        'type'        => 'secondary',
                        'link'        => Helper::get_utm_url( '', 'pfp', 'pluginrecommendation', 'learnmore', 'https://storeagent.ai/' ),
                        'is_external' => true,
                        'text'        => __( 'Learn More', 'woo-product-feed-pro' ),
                    ),
                ),
            ),
            'saveto_whishlist_recommendation' => array(
                'notice_type'     => 'plugin_recommendation',
                'plugin_slug'     => 'saveto-wishlist-lite-for-woocommerce',
                'plugin_basename' => 'saveto-wishlist-lite-for-woocommerce/saveto-wishlist-lite-for-woocommerce.php',
                'option'          => 'adt_show_saveto_wishlist_recommendation_notice',
                'days'            => 14,
                'is_dismissible'  => true,
                'type'            => 'info',
                'message'         => array(
                    '<h3>' . __( 'Install SaveTo Wishlist for WooCommerce (Free Plugin)', 'woo-product-feed-pro' ) . '</h3>',
                    '<p>' . __( 'We recommend installing our sister plugin <strong>SaveTo Wishlist for WooCommerce Lite</strong>. It\'s a free and easy to use wishlist plugin for WooCommerce! Instantly add wishlist functionality to your store, letting your customers save lists of products for later purchase.', 'woo-product-feed-pro' ) . '</p>',
                ),
                'image_url'       => 'https://ps.w.org/saveto-wishlist-lite-for-woocommerce/assets/icon-128x128.png',
                'is_html'         => true,
                'actions'         => array(
                    array(
                        'type'  => 'primary',
                        'class' => 'adt-pfp-install-plugin',
                        'data'  => array( 'plugin_slug' => 'saveto-wishlist-lite-for-woocommerce' ),
                        'text'  => __( 'Install Now', 'woo-product-feed-pro' ),
                    ),
                    array(
                        'type'        => 'secondary',
                        'link'        => Helper::get_utm_url( '', 'pfp', 'pluginrecommendation', 'learnmore', 'https://savetowishlist.com/' ),
                        'is_external' => true,
                        'text'        => __( 'Learn More', 'woo-product-feed-pro' ),
                    ),
                ),
            ),
        );

        /**
         * Filter to allow Elite (or other plugins) to register their own notifications.
         *
         * @since 13.4.5
         * @param array $notices Array of notice configurations.
         */
        return apply_filters( 'adt_pfp_cron_notices_data', $notices );
    }

    /**
     * Schedule a single notice cron.
     *
     * @since 1.2
     * @access private
     *
     * @param string $key    Notice key.
     * @param string $option Notice option.
     * @param int    $days   Number of days delay.
     */
    private function _schedule_single_notice_cron( $key, $option, $days ) {
        // Backwards compatibility for old cron notices.
        // If the user has already interacted with the notice, we don't need to show it again.
        // Legacy option: "woosea_review_interaction".
        if ( 'review_request' === $key && 'yes' === get_option( 'woosea_review_interaction' ) ) {
            $this->update_notice_option( $key, 'dismissed' );
            return;
        }

        // Use Action Scheduler if available, otherwise fallback to wp_cron.
        if ( function_exists( 'as_schedule_single_action' ) ) {
            // Check if already scheduled with Action Scheduler.
            if ( function_exists( 'as_next_scheduled_action' ) && as_next_scheduled_action( 'adt_pfp_cron_notices', array( $key ), 'adt-pfp-notices' ) ) {
                return;
            }

            if ( get_option( $option, 'snooze' ) !== 'snooze' ) {
                return;
            }

            as_schedule_single_action( time() + ( DAY_IN_SECONDS * $days ), 'adt_pfp_cron_notices', array( $key ), 'adt-pfp-notices' );
        } else {
            // Fallback to wp_cron.
            if ( wp_next_scheduled( 'adt_pfp_cron_notices', array( $key ) ) || get_option( $option, 'snooze' ) !== 'snooze' ) {
                return;
            }

            wp_schedule_single_event( time() + ( DAY_IN_SECONDS * $days ), 'adt_pfp_cron_notices', array( $key ) );
        }
    }

    /**
     * Trigger cron notices.
     *
     * @since 13.4.5
     * @access public
     *
     * @param string $key Notice key.
     */
    public function trigger_cron_notices( $key ) {
        $notices = $this->_get_cron_notices();
        $notice  = isset( $notices[ $key ] ) ? $notices[ $key ] : array();

        if ( ! isset( $notice['option'] ) || get_option( $notice['option'] ) === 'dismissed' ) {
            return;
        }

        update_option( $notice['option'], 'yes', false );
    }

    /**
     * Enqueue admin notice styles and scripts.
     *
     * @since 13.4.5
     * @access public
     */
    public function enqueue_admin_notice_scripts() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        $is_pfp_screen  = Helper::is_plugin_page();
        $notices        = $this->get_all_admin_notices();
        $should_enqueue = false;

        // Check if we have any notices to display or if we're on a plugin page (for drawer).
        if ( $is_pfp_screen ) {
            $should_enqueue = true;
        } else {
            // Check if there are notices that should show admin-wide.
            foreach ( $notices as $notice_key => $notice_data ) {
                if ( isset( $notice_data['show_admin_wide'] ) && $notice_data['show_admin_wide'] && get_option( $notice_data['option'] ) === 'yes' ) {
                    $should_enqueue = true;
                    break;
                }
            }
        }

        // Enqueue unified notices script (includes drawer functionality).
        if ( $should_enqueue ) {
            $vite = new Vite_App(
                'adt-pfp-notices',
                'src/vanilla/notices/index.ts',
                array( 'jquery', 'wp-i18n' ),
            );
            $vite->enqueue();

            // Localize script with nonce for mark all as read (used by drawer).
            wp_localize_script(
                'adt-pfp-notices',
                'adtNotificationsData',
                array(
                    'markAllReadNonce' => wp_create_nonce( 'adt_pfp_mark_all_read' ),
                )
            );
        }
    }

    /**
     * Display notices.
     *
     * @since 13.4.5
     * @access public
     */
    public function display_notices() {
        // only run when current user is atleast an administrator.
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        $is_pfp_screen = Helper::is_plugin_page();
        $context       = $is_pfp_screen ? 'plugin_page' : 'admin_wide';

        // initialize notices.
        $notices = $this->get_all_admin_notices();

        // Count visible notices first to determine if navigation is needed.
        $visible_notices = array();
        foreach ( $notices as $notice_key => $notice_data ) {
            // display only on eligible screens.
            if ( ! $is_pfp_screen && ! ( isset( $notice_data['show_admin_wide'] ) && $notice_data['show_admin_wide'] ) ) {
                continue;
            }

            if ( ! $notice_data || ( isset( $notice_data['option'] ) && get_option( $notice_data['option'] ) !== 'yes' ) ) {
                continue;
            }

            /**
             * Filter to control visibility of a specific notice based on context.
             *
             * @since 13.4.5
             * @param bool   $show_notice Whether to show the notice. Default true.
             * @param string $notice_key  The notice key.
             * @param string $context     The context (plugin_page or admin_wide).
             * @param array  $notice_data The notice data.
             */
            $show_notice = apply_filters( 'adt_pfp_show_notice', true, $notice_key, $context, $notice_data );

            if ( $show_notice ) {
                $visible_notices[ $notice_key ] = $notice_data;
            }
        }

        // Sort by first_shown_at timestamp (most recent first) and limit to 2.
        $visible_notices = $this->sort_notices_by_timestamp( $visible_notices );
        $visible_notices = array_slice( $visible_notices, 0, 2, true );

        $show_navigation = count( $visible_notices ) > 1;

        // Render visible notices.
        foreach ( $visible_notices as $notice_key => $notice_data ) {
            $this->print_admin_notice_content( $notice_key, $notice_data['option'], false, $show_navigation );
        }
    }

    /**
     * Display the Manage Feeds notice about feeds with UTM tracking off.
     *
     * Orders from these feeds cannot be attributed (issue #1185). The notice shows
     * only while WooCommerce Order Attribution is on, and a dismiss hides it for
     * 30 days for the current user.
     *
     * @since 13.5.9
     * @access public
     */
    public function display_utm_tracking_notice() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';

        if ( Manage_Feeds_Page::MENU_SLUG !== $page
            || ! current_user_can( 'manage_options' )
            || ! Feed_Attribution::is_order_attribution_enabled()
        ) {
            return;
        }

        $dismissed_at = (int) get_user_meta( get_current_user_id(), self::UTM_TRACKING_NOTICE_DISMISSED_META, true );
        if ( $dismissed_at && time() - $dismissed_at < 30 * DAY_IN_SECONDS ) {
            return;
        }

        $disabled = Feed_Attribution::get_utm_disabled_feeds();
        if ( 0 === $disabled['count'] ) {
            return;
        }

        $message = '<p>' . sprintf(
            /* translators: %d: number of feeds with UTM tracking off. */
            _n(
                '%d feed has UTM tracking off. Turn it on to see which feeds bring sales.',
                '%d feeds have UTM tracking off. Turn it on to see which feeds bring sales.',
                $disabled['count'],
                'woo-product-feed-pro'
            ),
            $disabled['count']
        ) . '</p>';

        // List the feeds by name when there are only a few. Otherwise point to the
        // "UTM off" badges in the Conversions column.
        if ( $disabled['count'] <= 3 ) {
            $links = array();
            foreach ( $disabled['feeds'] as $feed ) {
                $url     = add_query_arg(
                    array(
                        'page' => Edit_Feed_Page::MENU_SLUG,
                        'id'   => $feed->ID,
                        'tab'  => 'conversion_analytics',
                    ),
                    admin_url( 'admin.php' )
                );
                $links[] = '<a href="' . esc_url( $url ) . '">' . esc_html( get_the_title( $feed ) ) . '</a>';
            }
            $message .= '<p>' . implode( ', ', $links ) . '</p>';
        } else {
            $message .= '<p>' . esc_html__( 'Open each feed and turn UTM tracking on in the Conversion & Google Analytics tab. Feeds with no orders in the last 30 days show a "UTM off" badge in the Conversions column. Some can be on other pages of the list.', 'woo-product-feed-pro' ) . '</p>';
        }

        $admin_notice = new Admin_Notice(
            $message,
            'warning',
            true,
            true,
            array(
                'notice_id' => self::UTM_TRACKING_NOTICE_KEY,
                'class'     => 'adt-pfp-utm-tracking-off-notice',
                'nonce'     => wp_create_nonce( 'adt_pfp_dismiss_notice_' . self::UTM_TRACKING_NOTICE_KEY ),
            )
        );
        $admin_notice->add_notice();
    }

    /**
     * Store the dismiss time of the UTM tracking notice for the current user.
     *
     * Runs after the dismiss AJAX request has passed its nonce and capability checks.
     *
     * @since 13.5.9
     * @access public
     *
     * @param string $notice_key Notice key.
     */
    public function dismiss_utm_tracking_notice( $notice_key ) {
        if ( self::UTM_TRACKING_NOTICE_KEY !== $notice_key ) {
            return;
        }

        update_user_meta( get_current_user_id(), self::UTM_TRACKING_NOTICE_DISMISSED_META, time() );
    }

    /**
     * Display the notice about feeds that the 13.5.9 update gave a new file name.
     *
     * The feed URL of each such feed changed, so the merchant must give the new URL
     * to the channel. The notice shows on the plugin pages until an admin dismisses it.
     *
     * @since 13.5.9
     * @access public
     */
    public function display_renamed_feed_files_notice() {
        if ( ! Helper::is_plugin_page() || ! current_user_can( 'manage_options' ) ) {
            return;
        }

        $renamed = get_option( Version_13_5_9_Feed_File_Name_Update::RENAMED_FEEDS_OPTION, array() );
        if ( empty( $renamed ) || ! is_array( $renamed ) ) {
            return;
        }

        $items = array();
        foreach ( array_keys( $renamed ) as $feed_id ) {
            $feed_id = (int) $feed_id;
            if ( Product_Feed::POST_TYPE !== get_post_type( $feed_id ) ) {
                continue;
            }

            // Read only the meta the notice needs. A full feed load on each page load costs more.
            // Read it without `maybe_unserialize()`, so a serialized object in the meta stays a string.
            $file_url = Product_Feed::get_file_url_from_name(
                Helper::get_post_meta_safely( $feed_id, Product_Feed::META_PREFIX . 'file_name' ),
                Helper::get_post_meta_safely( $feed_id, Product_Feed::META_PREFIX . 'file_format' )
            );

            $edit_url = add_query_arg(
                array(
                    'page' => Edit_Feed_Page::MENU_SLUG,
                    'id'   => $feed_id,
                ),
                admin_url( 'admin.php' )
            );

            $items[] = '<li><a href="' . esc_url( $edit_url ) . '">' . esc_html( get_post_field( 'post_title', $feed_id ) ) . '</a>: <code>' . esc_html( $file_url ) . '</code></li>';
        }

        // All renamed feeds were deleted, so there is nothing to tell.
        if ( empty( $items ) ) {
            delete_option( Version_13_5_9_Feed_File_Name_Update::RENAMED_FEEDS_OPTION );
            return;
        }

        $message  = '<p>' . esc_html__( 'Some feed file names had characters that are not allowed. The update changed these file names, so the feed URLs changed. Refresh each feed, then give the new feed URL to your channel:', 'woo-product-feed-pro' ) . '</p>';
        $message .= '<ul>' . implode( '', $items ) . '</ul>';

        $admin_notice = new Admin_Notice(
            $message,
            'warning',
            true,
            true,
            array(
                'notice_id' => self::RENAMED_FEED_FILES_NOTICE_KEY,
                'class'     => 'adt-pfp-renamed-feed-files-notice',
                'nonce'     => wp_create_nonce( 'adt_pfp_dismiss_notice_' . self::RENAMED_FEED_FILES_NOTICE_KEY ),
            )
        );
        $admin_notice->add_notice();
    }

    /**
     * Delete the list of renamed feeds when an admin dismisses its notice.
     *
     * Runs after the dismiss AJAX request has passed its nonce and capability checks.
     *
     * @since 13.5.9
     * @access public
     *
     * @param string $notice_key Notice key.
     */
    public function dismiss_renamed_feed_files_notice( $notice_key ) {
        if ( self::RENAMED_FEED_FILES_NOTICE_KEY !== $notice_key ) {
            return;
        }

        delete_option( Version_13_5_9_Feed_File_Name_Update::RENAMED_FEEDS_OPTION );
    }

    /**
     * Display a notice when the stored Elite licence key is cracked or not valid.
     *
     * Only the shape of the stored key is checked. There is no network call, and no
     * feature is blocked. A dismiss hides that notice for 30 days for the current user.
     *
     * @since 13.6.0
     * @access public
     */
    public function display_elite_license_key_notice() {
        // Only users who can open the License page can fix the key.
        $capability = is_multisite() ? 'manage_sites' : 'manage_options';

        if ( ! Helper::has_paid_plugin_active()
            || ! defined( 'ADT_PFE_LICENSE_KEY' )
            || ! current_user_can( $capability )
            || ! Helper::is_plugin_page()
        ) {
            return;
        }

        // Elite saves its licence with update_site_option(), so read it the same way for multisite.
        $status = Helper::get_license_key_status( get_site_option( ADT_PFE_LICENSE_KEY ) );
        if ( 'crack' === $status ) {
            $notice_key = self::ELITE_UNOFFICIAL_COPY_NOTICE_KEY;
        } elseif ( 'invalid' === $status && ! $this->is_elite_activate_license_notice_shown() ) {
            $notice_key = self::ELITE_INVALID_KEY_NOTICE_KEY;
        } else {
            return;
        }

        $dismissed_at = (int) get_user_meta( get_current_user_id(), self::ELITE_LICENSE_KEY_NOTICE_DISMISSED_META_PREFIX . $notice_key, true );
        if ( $dismissed_at && time() - $dismissed_at < 30 * DAY_IN_SECONDS ) {
            return;
        }

        // The tab ID must match Elite's `License_Manager::LICENSE_TAB_ID`.
        $license_url = add_query_arg(
            'tab',
            'woo-product-feed-elite',
            is_multisite() ? network_admin_url( 'admin.php?page=' . License_Page::MENU_SLUG ) : admin_url( 'admin.php?page=' . License_Page::MENU_SLUG )
        );

        $dismiss_action = array(
            'link' => '#',
            'type' => 'link',
            'text' => __( 'Dismiss', 'woo-product-feed-pro' ),
            'data' => array( 'response' => 'dismissed' ),
        );

        if ( self::ELITE_UNOFFICIAL_COPY_NOTICE_KEY === $notice_key ) {
            $paragraphs = array(
                __( 'The licence key on this site wasn\'t issued by AdTribes. That usually means the plugin came from a third-party download site, sometimes installed by a developer without the store owner knowing.', 'woo-product-feed-pro' ),
                __( 'Unofficial copies can be modified, often carry hidden code, and never receive our security updates or support. Your product feeds send your catalogue to Google and other channels, so that\'s a risk worth fixing.', 'woo-product-feed-pro' ),
                __( 'Switch to the official version and keep every feed and setting exactly as it is.', 'woo-product-feed-pro' ),
            );
            $title      = __( 'Your copy of Product Feed Elite isn\'t from us', 'woo-product-feed-pro' );
            $actions    = array(
                array(
                    'link'        => add_query_arg(
                        array(
                            'utm_source'   => 'pfp',
                            'utm_medium'   => 'admin-notice',
                            'utm_campaign' => 'unofficial-copy',
                            'utm_content'  => 'get-official',
                        ),
                        'https://adtribes.io/pricing/'
                    ),
                    'type'        => 'primary',
                    'text'        => __( 'Get the official version', 'woo-product-feed-pro' ),
                    'is_external' => true,
                ),
                array(
                    'link' => $license_url,
                    'type' => 'secondary',
                    'text' => __( 'Already bought it? Enter your licence key', 'woo-product-feed-pro' ),
                ),
                $dismiss_action,
            );
        } else {
            $paragraphs = array(
                __( 'The licence key saved on this site doesn\'t match a key we issue, so this site isn\'t receiving updates or support. This can happen when a browser autofills a password into the key field, or when only part of the key was pasted.', 'woo-product-feed-pro' ),
                __( 'Copy your key from your account page and enter it again.', 'woo-product-feed-pro' ),
            );
            $title      = __( 'Your Product Feed Elite licence key isn\'t valid', 'woo-product-feed-pro' );
            $actions    = array(
                array(
                    'link' => $license_url,
                    'type' => 'primary',
                    'text' => __( 'Enter your licence key', 'woo-product-feed-pro' ),
                ),
                array(
                    'link'        => add_query_arg(
                        array(
                            'utm_source'   => 'pfp',
                            'utm_medium'   => 'admin-notice',
                            'utm_campaign' => 'invalid-key',
                            'utm_content'  => 'find-key',
                        ),
                        'https://adtribes.io/my-account/'
                    ),
                    'type'        => 'secondary',
                    'text'        => __( 'Find my key', 'woo-product-feed-pro' ),
                    'is_external' => true,
                ),
                $dismiss_action,
            );
        }

        $message = '<p><strong>' . esc_html( $title ) . '</strong></p>';
        foreach ( $paragraphs as $paragraph ) {
            $message .= '<p>' . esc_html( $paragraph ) . '</p>';
        }

        $admin_notice = new Admin_Notice(
            $message,
            'warning',
            true,
            true,
            array(
                'notice_id' => $notice_key,
                'class'     => 'adt-pfp-elite-license-key-notice',
                'nonce'     => wp_create_nonce( 'adt_pfp_dismiss_notice_' . $notice_key ),
                'actions'   => $actions,
            )
        );
        $admin_notice->add_notice();
    }

    /**
     * Store the dismiss time of an Elite licence key notice for the current user.
     *
     * Runs after the dismiss AJAX request has passed its nonce and capability checks.
     *
     * @since 13.6.0
     * @access public
     *
     * @param string $notice_key Notice key.
     */
    public function dismiss_elite_license_key_notice( $notice_key ) {
        if ( ! in_array( $notice_key, array( self::ELITE_UNOFFICIAL_COPY_NOTICE_KEY, self::ELITE_INVALID_KEY_NOTICE_KEY ), true ) ) {
            return;
        }

        update_user_meta( get_current_user_id(), self::ELITE_LICENSE_KEY_NOTICE_DISMISSED_META_PREFIX . $notice_key, time() );
    }

    /**
     * Check if Elite shows its own "activate licence" notice on this screen.
     *
     * The same check as Elite's `License_Manager::is_show_activate_license_notice()`.
     * That notice has a licence key form, so the invalid licence key notice would ask
     * for the same fix twice.
     *
     * @since 13.6.0
     * @access private
     *
     * @return bool True when Elite shows its activate licence notice.
     */
    private function is_elite_activate_license_notice_shown() {
        // On multisite, Elite shows its notice in the network admin only.
        if ( is_multisite()
            || ! defined( 'ADT_LICENSE_DATA' )
            || ! defined( 'ADT_PFE_SLMW_SOFTWARE_KEY' )
            || ! defined( 'ADT_PFE_SLMW_ACTIVATE_NOTICE_DISMISSED' )
            || ! current_user_can( 'manage_woocommerce' )
        ) {
            return false;
        }

        // Like Elite, check all stored licence data when there is no Elite entry.
        $license_data = (array) get_site_option( ADT_LICENSE_DATA, array() );
        if ( array_key_exists( ADT_PFE_SLMW_SOFTWARE_KEY, $license_data ) ) {
            $license_data = $license_data[ ADT_PFE_SLMW_SOFTWARE_KEY ];
        }

        if ( ! empty( $license_data ) ) {
            return false;
        }

        $page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if ( str_contains( $page, 'adt_license_settings_page' ) ) {
            return false;
        }

        return str_contains( $page, 'woosea_elite' )
            || str_contains( $page, 'woo-product-feed-elite' )
            || 'yes' !== get_site_option( ADT_PFE_SLMW_ACTIVATE_NOTICE_DISMISSED );
    }

    /**
     * Render notification drawer in admin footer.
     *
     * @since 13.4.5
     * @access public
     */
    public function render_notification_drawer() {
        // Only render on plugin pages.
        if ( ! Helper::is_plugin_page() || ! current_user_can( 'manage_options' ) ) {
            return;
        }

        Helper::locate_admin_template( 'notices/notification-drawer.php', true, true );
    }

    /**
     * Get all admin notices.
     *
     * @since 13.4.5
     * @access public
     *
     * @return array List of all admin notices data.
     */
    public function get_all_admin_notices() {
        // skip if notices are already loaded.
        if ( ! empty( $this->_notices ) ) {
            return apply_filters( 'adt_pfp_get_all_admin_notices', $this->_notices );
        }

        foreach ( $this->_get_cron_notices() as $notice_key => $notice_data ) {

            // skip if notice is already dismissed.
            if ( empty( $notice_data ) || get_option( $notice_data['option'] ) !== 'yes' ) {
                continue;
            }

            // Skip plugin recommendation if plugin is already installed.
            if ( isset( $notice_data['notice_type'] ) && 'plugin_recommendation' === $notice_data['notice_type'] && Helper::is_plugin_installed( $notice_data['plugin_basename'] ) ) {
                continue;
            }

            // Store notice data.
            $this->_notices[ $notice_key ] = $notice_data;

            // add notice security nonce value.
            if ( isset( $this->_notices[ $notice_key ] ) ) {
                $this->_notices[ $notice_key ]['nonce'] = wp_create_nonce( 'adt_pfp_dismiss_notice_' . $notice_key );
            }

            // Add notification metadata (read/unread status).
            $meta = $this->get_notification_meta( $notice_key );

            // Set first_shown_at timestamp if not set.
            if ( empty( $meta['first_shown_at'] ) ) {
                $meta['first_shown_at'] = time();
                $this->update_notification_meta( $notice_key, $meta );
            }

            $this->_notices[ $notice_key ]['meta']    = $meta;
            $this->_notices[ $notice_key ]['is_read'] = $meta['read'];

            // Add relative timestamp for display.
            $this->_notices[ $notice_key ]['timestamp'] = $this->get_relative_time( $meta['first_shown_at'] );

            // Generate nonces for notice actions.
            if ( isset( $this->_notices[ $notice_key ]['actions'] ) ) {
                foreach ( $this->_notices[ $notice_key ]['actions'] as &$action ) {
                    // Existing: plugin_recommendation install nonce.
                    if ( isset( $notice_data['notice_type'] )
                        && 'plugin_recommendation' === $notice_data['notice_type']
                        && isset( $action['class'] )
                        && 'adt-pfp-install-plugin' === $action['class']
                    ) {
                        $action['nonce'] = wp_create_nonce( 'adt_install_plugin' );
                    }

                    // Generic: any action can specify its own nonce_action.
                    if ( ! empty( $action['nonce_action'] ) ) {
                        $action['nonce'] = wp_create_nonce( $action['nonce_action'] );
                    }
                }
                unset( $action );
            }
        }

        return apply_filters( 'adt_pfp_get_all_admin_notices', array_filter( $this->_notices ) );
    }

    /**
     * Sort notices by first_shown_at timestamp (newest first).
     *
     * @since 13.4.5
     * @access public
     *
     * @param array $notices Array of notices to sort.
     * @return array Sorted notices array.
     */
    public function sort_notices_by_timestamp( $notices ) {
        uasort(
            $notices,
            function ( $a, $b ) {
                $time_a = $a['meta']['first_shown_at'] ?? 0;
                $time_b = $b['meta']['first_shown_at'] ?? 0;
                return $time_b - $time_a; // Descending order (newest first).
            }
        );
        return $notices;
    }

    /**
     * Display upgrade notice.
     *
     * @since 13.4.5
     * @access public
     *
     * @param string $notice_key       Notice key.
     * @param string $notice_option    Notice show option name.
     * @param bool   $on_settings      Toggle if showing on settings page or not.
     * @param bool   $show_navigation  Whether to show navigation for multiple notices.
     */
    public function print_admin_notice_content( $notice_key, $notice_option, $on_settings = false, $show_navigation = false ) {
        $notice_class  = $on_settings ? 'adt-pfp-settings-notice' : 'notice';
        $notice_class .= sprintf( ' adt-pfp-%s-notice', str_replace( '_', '-', $notice_key ) );

        $notices = $this->get_all_admin_notices();

        if ( isset( $notices[ $notice_key ] ) ) {

            $notice = $notices[ $notice_key ] ?? null;

            // don't display notice when data is not set.
            if ( ! $notice ) {
                return;
            }

            // Use Admin_Notice factory for all notices.
            $admin_notice = new Admin_Notice(
                $notice['message'] ?? '',
                $notice['type'] ?? 'info',
                $notice['is_dismissible'] ?? true,
                $notice['is_html'] ?? false,
                array(
                    'notice_id'       => $notice_key ?? '',
                    'class'           => $notice_class,
                    'image_url'       => $notice['image_url'] ?? '',
                    'actions'         => $notice['actions'] ?? array(),
                    'data'            => $notice['data'] ?? array(),
                    'nonce'           => $notice['nonce'] ?? '',
                    'notice_type'     => $notice['notice_type'] ?? '',
                    'show_navigation' => $show_navigation,
                ),
            );
            $admin_notice->run();
        }
    }

    /**
     * Update notice option.
     *
     * @since 13.4.5
     * @access private
     *
     * @param string $notice_key Notice key.
     * @param string $value      Option value.
     */
    public function update_notice_option( $notice_key, $value ) {
        $notice_data = $this->_get_cron_notices();
        $option      = isset( $notice_data[ $notice_key ] ) ? $notice_data[ $notice_key ]['option'] : null;

        if ( ! $option ) {
            return;
        }

        update_option( $option, $value, false );

        // Update metadata when dismissed.
        if ( 'dismissed' === $value ) {
            $meta                 = $this->get_notification_meta( $notice_key );
            $meta['dismissed_at'] = time();
            $meta['read']         = true;
            $this->update_notification_meta( $notice_key, $meta );
        }

        do_action( 'adt_pfp_notice_updated', $notice_key, $value, $option );
    }

    /**
     * Get notification metadata.
     *
     * @since 13.4.5
     * @access public
     *
     * @param string|null $notice_key Notice key. If null, returns all metadata.
     * @return array Notification metadata.
     */
    public function get_notification_meta( $notice_key = null ) {
        $all_meta = get_option( 'adt_notification_meta', array() );

        if ( null === $notice_key ) {
            return $all_meta;
        }

        return isset( $all_meta[ $notice_key ] ) ? $all_meta[ $notice_key ] : array(
            'read'              => false,
            'last_seen'         => null,
            'interaction_count' => 0,
            'dismissed_at'      => null,
            'first_shown_at'    => null,
        );
    }

    /**
     * Update notification metadata.
     *
     * @since 13.4.5
     * @access public
     *
     * @param string $notice_key Notice key.
     * @param array  $meta_data  Metadata to update.
     * @return bool True on success, false on failure.
     */
    public function update_notification_meta( $notice_key, $meta_data ) {
        $all_meta = get_option( 'adt_notification_meta', array() );

        $all_meta[ $notice_key ] = array_merge(
            isset( $all_meta[ $notice_key ] ) ? $all_meta[ $notice_key ] : array(),
            $meta_data
        );

        return update_option( 'adt_notification_meta', $all_meta, false );
    }

    /**
     * Mark notification as read.
     *
     * @since 13.4.5
     * @access public
     *
     * @param string $notice_key Notice key.
     * @return bool True on success, false on failure.
     */
    public function mark_notification_read( $notice_key ) {
        $meta = $this->get_notification_meta( $notice_key );

        $meta['read']              = true;
        $meta['last_seen']         = time();
        $meta['interaction_count'] = isset( $meta['interaction_count'] ) ? $meta['interaction_count'] + 1 : 1;

        return $this->update_notification_meta( $notice_key, $meta );
    }

    /**
     * Get unread notification count.
     *
     * @since 13.4.5
     * @access public
     *
     * @return int Number of unread notifications.
     */
    public function get_unread_count() {
        $active_notices = $this->get_all_admin_notices();
        $unread         = 0;

        foreach ( $active_notices as $key => $notice ) {
            if ( ! isset( $notice['is_read'] ) || ! $notice['is_read'] ) {
                ++$unread;
            }
        }

        return $unread;
    }

    /**
     * Cleanup old notification metadata.
     *
     * @since 13.4.5
     * @access public
     *
     * @param int $days Number of days to keep dismissed notifications. Default 90.
     * @return bool True on success, false on failure.
     */
    public function cleanup_old_notification_meta( $days = 90 ) {
        $all_meta = $this->get_notification_meta();
        $cutoff   = time() - ( DAY_IN_SECONDS * $days );

        foreach ( $all_meta as $key => $meta ) {
            if ( isset( $meta['dismissed_at'] ) && $meta['dismissed_at'] && $meta['dismissed_at'] < $cutoff ) {
                unset( $all_meta[ $key ] );
            }
        }

        return update_option( 'adt_notification_meta', $all_meta, false );
    }

    /**
     * Reschedule a single notice cron based when snoozed.
     *
     * @since 1.2
     * @access public
     *
     * @param string $key   Notice key.
     * @param string $value Option value.
     */
    public function reschedule_notice_cron( $key, $value ) {
        if ( 'snooze' !== $value ) {
            return;
        }

        $notices = $this->_get_cron_notices();
        $notice  = isset( $notices[ $key ] ) ? $notices[ $key ] : array();

        // Use Action Scheduler if available, otherwise fallback to wp_cron.
        if ( function_exists( 'as_unschedule_all_actions' ) ) {
            // Unschedule any existing actions for this notice.
            as_unschedule_all_actions( 'adt_pfp_cron_notices', array( $key ), 'adt-pfp-notices' );
        } else {
            // Fallback to wp_cron.
            $timestamp = wp_next_scheduled( 'adt_pfp_cron_notices', array( $key ) );
            if ( $timestamp ) {
                wp_unschedule_event( $timestamp, 'adt_pfp_cron_notices', array( $key ) );
            }
        }

        $this->_schedule_single_notice_cron( $key, $notice['option'], $notice['days'] );
    }

    /*
    |--------------------------------------------------------------------------
    | AJAX methods
    |--------------------------------------------------------------------------
     */

    /**
     * AJAX dismiss admin notice.
     *
     * @since 13.4.5
     * @access public
     */
    public function ajax_dismiss_admin_notice() {
        $notice_key = isset( $_REQUEST['notice_id'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['notice_id'] ) ) : '';

        if ( defined( 'DOING_AJAX' )
            && DOING_AJAX
            && current_user_can( 'manage_options' )
            && $notice_key
            && isset( $_REQUEST['nonce'] )
            && wp_verify_nonce( sanitize_key( $_REQUEST['nonce'] ), 'adt_pfp_dismiss_notice_' . $notice_key )
        ) {
            $response = isset( $_REQUEST['response'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['response'] ) ) : '';

            do_action( 'adt_pfp_before_dismiss_admin_notice', $notice_key, $response );

            $response = 'snooze' === $response ? 'snooze' : 'dismissed';
            $this->update_notice_option( $notice_key, $response );
        }

        wp_die();
    }

    /**
     * AJAX mark notification as read.
     *
     * @since 13.4.5
     * @access public
     */
    public function ajax_mark_notice_read() {
        $notice_key = isset( $_REQUEST['notice_id'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['notice_id'] ) ) : '';

        if ( defined( 'DOING_AJAX' )
            && DOING_AJAX
            && current_user_can( 'manage_options' )
            && $notice_key
            && isset( $_REQUEST['nonce'] )
            && wp_verify_nonce( sanitize_key( $_REQUEST['nonce'] ), 'adt_pfp_mark_notice_read' )
        ) {
            $this->mark_notification_read( $notice_key );

            wp_send_json_success(
                array(
                    'message' => __( 'Notification marked as read.', 'woo-product-feed-pro' ),
                )
            );
        }

        wp_send_json_error(
            array(
                'message' => __( 'Failed to mark notification as read.', 'woo-product-feed-pro' ),
            )
        );
    }

    /**
     * AJAX mark all notifications as read.
     *
     * @since 13.4.5
     * @access public
     */
    public function ajax_mark_all_read() {
        if ( ! defined( 'DOING_AJAX' ) || ! DOING_AJAX || ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error(
                array(
                    'message' => __( 'Permission denied.', 'woo-product-feed-pro' ),
                )
            );
        }

        $nonce = isset( $_REQUEST['nonce'] ) ? sanitize_key( $_REQUEST['nonce'] ) : '';
        if ( ! wp_verify_nonce( $nonce, 'adt_pfp_mark_all_read' ) ) {
            wp_send_json_error(
                array(
                    'message' => __( 'Invalid security token.', 'woo-product-feed-pro' ),
                )
            );
        }

        $notice_ids = isset( $_REQUEST['notice_ids'] ) ? array_map( 'sanitize_text_field', wp_unslash( (array) $_REQUEST['notice_ids'] ) ) : array();
        if ( empty( $notice_ids ) ) {
            wp_send_json_error(
                array(
                    'message' => __( 'No notifications to mark as read.', 'woo-product-feed-pro' ),
                )
            );
        }

        $marked_count = 0;
        foreach ( $notice_ids as $notice_id ) {
            if ( $notice_id ) {
                $this->mark_notification_read( $notice_id );
                ++$marked_count;
            }
        }

        wp_send_json_success(
            array(
                'message' => sprintf(
                    /* translators: %d: number of notifications */
                    _n( '%d notification marked as read.', '%d notifications marked as read.', $marked_count, 'woo-product-feed-pro' ),
                    $marked_count
                ),
                'count'   => $marked_count,
            )
        );
    }

    /**
     * Temporary fix for Elite users.
     * Remove the action that shows the old review request notice. We will remove on the Elite side.
     * But, meantime, we need to remove it from the Free version.
     *
     * @since 13.4.5
     * @access public
     */
    public function remove_review_request_notice() {
        remove_action( 'admin_notices', 'woosea_elite_request_review', 10 );
    }

    /**
     * Get relative time string from timestamp.
     *
     * @since 13.4.5
     * @access private
     *
     * @param int $timestamp Unix timestamp.
     * @return string Relative time string (e.g., "5m ago", "2h ago", "3d ago").
     */
    private function get_relative_time( $timestamp ) {
        if ( empty( $timestamp ) ) {
            return __( 'Just now', 'woo-product-feed-pro' );
        }

        $diff = time() - $timestamp;

        if ( $diff < 60 ) {
            return __( 'Just now', 'woo-product-feed-pro' );
        } elseif ( $diff < 3600 ) {
            $minutes = floor( $diff / 60 );
            /* translators: %d: number of minutes */
            return sprintf( _n( '%dm ago', '%dm ago', $minutes, 'woo-product-feed-pro' ), $minutes );
        } elseif ( $diff < 86400 ) {
            $hours = floor( $diff / 3600 );
            /* translators: %d: number of hours */
            return sprintf( _n( '%dh ago', '%dh ago', $hours, 'woo-product-feed-pro' ), $hours );
        } elseif ( $diff < 604800 ) {
            $days = floor( $diff / 86400 );
            /* translators: %d: number of days */
            return sprintf( _n( '%dd ago', '%dd ago', $days, 'woo-product-feed-pro' ), $days );
        } else {
            $weeks = floor( $diff / 604800 );
            /* translators: %d: number of weeks */
            return sprintf( _n( '%dw ago', '%dw ago', $weeks, 'woo-product-feed-pro' ), $weeks );
        }
    }

    /**
     * Run the class
     *
     * @since 13.4.5
     */
    public function run() {
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_notice_scripts' ) );

        // Trigger cron notices.
        add_action( 'adt_pfp_cron_notices', array( $this, 'trigger_cron_notices' ) );

        add_action( 'admin_notices', array( $this, 'display_notices' ) );
        add_action( 'admin_notices', array( $this, 'display_utm_tracking_notice' ) );
        add_action( 'adt_pfp_before_dismiss_admin_notice', array( $this, 'dismiss_utm_tracking_notice' ) );
        // Priority 5 puts it first. The notices script adds arrows to reach the other notices.
        add_action( 'admin_notices', array( $this, 'display_renamed_feed_files_notice' ), 5 );
        add_action( 'adt_pfp_before_dismiss_admin_notice', array( $this, 'dismiss_renamed_feed_files_notice' ) );
        add_action( 'admin_notices', array( $this, 'display_elite_license_key_notice' ), 5 );
        add_action( 'adt_pfp_before_dismiss_admin_notice', array( $this, 'dismiss_elite_license_key_notice' ) );
        add_action( 'admin_footer', array( $this, 'render_notification_drawer' ) );

        add_action( 'wp_ajax_adt_pfp_dismiss_admin_notice', array( $this, 'ajax_dismiss_admin_notice' ) );
        add_action( 'wp_ajax_adt_pfp_mark_notice_read', array( $this, 'ajax_mark_notice_read' ) );
        add_action( 'wp_ajax_adt_pfp_mark_all_read', array( $this, 'ajax_mark_all_read' ) );
        add_action( 'adt_pfp_notice_updated', array( $this, 'reschedule_notice_cron' ), 10, 2 );

        if ( Helper::has_paid_plugin_active() ) {
            add_action( 'admin_init', array( $this, 'remove_review_request_notice' ), 10 );
        }
    }
}
