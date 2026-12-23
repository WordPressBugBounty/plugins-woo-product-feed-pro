<?php
/**
 * Dashboard page template.
 *
 * The presentation lives in `src/vanilla/dashboard/style.scss`. Values that
 * change with the 7 / 30 / 90 day toggle carry every period in a
 * `data-adt-periods` attribute, and `src/vanilla/dashboard/index.ts` swaps them.
 *
 * @package AdTribes\PFP
 *
 * @var array $data The dashboard data from Dashboard::get_data().
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

use AdTribes\PFP\Classes\Dashboard;
use AdTribes\PFP\Classes\Feed_Attribution;
use AdTribes\PFP\Classes\Upsell;
use AdTribes\PFP\Classes\Admin_Pages\Manage_Feeds_Page;
use AdTribes\PFP\Factories\Product_Feed;
use AdTribes\PFP\Helpers\Helper;
use AdTribes\PFP\Helpers\Formatting;
use AdTribes\PFP\Helpers\Product_Feed_Helper;

$adt_periods        = Feed_Attribution::PERIODS;
$adt_default_period = 30;
$adt_is_elite       = Helper::has_paid_plugin_active();
$adt_feeds          = $data['feeds'];
$adt_feed_count     = count( $adt_feeds );
$adt_live_count     = $data['live']; // The totals count only live feeds: published and not paused.
$adt_attribution_on = ! empty( $data['attribution_enabled'] );
$adt_new_feed_url   = admin_url( 'admin.php?page=adt-edit-feed' );
$adt_upgrade_url    = Helper::get_utm_url( 'pricing', 'pfp', 'dashboard', 'dashboardupsell' );

/**
 * Format an amount in the store currency as plain text.
 *
 * @param float $amount The amount.
 * @return string
 */
$adt_money = static function ( $amount ) {
    return html_entity_decode( wp_strip_all_tags( wc_price( $amount ) ), ENT_QUOTES, 'UTF-8' );
};

/**
 * Build the JSON for a `data-adt-periods` attribute.
 *
 * @param callable $callback Receives the days and returns the text for that period.
 * @return string
 */
$adt_period_json = static function ( $callback ) use ( $adt_periods ) {
    $values = array();
    foreach ( $adt_periods as $days ) {
        $values[ $days ] = (string) $callback( $days );
    }
    return wp_json_encode( $values );
};

// The longest period. The revenue rows use it, so they stay the same when the period changes.
$adt_longest = max( $adt_periods );

/**
 * Whether a feed shows its revenue: it is tracked now, or it has orders from an earlier time.
 *
 * A paused feed keeps its file, and a feed with UTM tagging off can have orders from
 * before. Their orders count in the revenue total, so their rows show them too.
 *
 * @param array $feed The feed row.
 * @return bool
 */
$adt_shows_revenue = static function ( $feed ) use ( $adt_longest ) {
    return ( $feed['utm_enabled'] && ! $feed['paused'] ) || $feed['periods'][ $adt_longest ]['orders'] > 0;
};

$adt_minutes_per_refresh = Dashboard::get_minutes_per_refresh();
$adt_hours               = static function ( $days ) use ( $data, $adt_minutes_per_refresh ) {
    $hours = $data['periods'][ $days ]['refreshes'] * $adt_minutes_per_refresh / 60;
    $hours = $hours < 10 ? round( $hours, 1 ) : round( $hours );
    return number_format_i18n( $hours, floor( $hours ) === $hours ? 0 : 1 );
};
?>
<div class="wrap adt-tw-wrapper">
    <div class="adt-container lg:adt-tw-px-8 sm:adt-tw-py-4 adt-tw-py-0">
        <?php
        Helper::locate_admin_template( 'header.php', true );

        /**
         * Fires inside the Dashboard wrapper, above the page title.
         *
         * @since 13.6.0
         */
        do_action( 'adt_pfp_dashboard_before_title' );
        ?>

        <div class="adt-dashboard">
            <?php if ( 0 === $adt_feed_count ) : ?>
                <h1 class="adt-dashboard__title"><?php esc_html_e( 'Dashboard', 'woo-product-feed-pro' ); ?></h1>
                <?php
                /** This action is documented below, next to the title of the Dashboard with feeds. */
                do_action( 'adt_pfp_dashboard_after_title' );
                ?>
                <hr class="wp-header-end" />

                <section class="adt-dashboard__card adt-dashboard__start" aria-labelledby="adt-dashboard-start-title">
                    <img class="adt-dashboard__start-mascot" src="<?php echo esc_url( ADT_PFP_IMAGES_URL . 'mascot-feeds.png' ); ?>" alt="" />
                    <div class="adt-dashboard__start-intro">
                        <h2 id="adt-dashboard-start-title"><?php esc_html_e( 'Whoops! It looks like you don\'t have any feeds yet.', 'woo-product-feed-pro' ); ?></h2>
                        <p><?php echo wp_kses_post( __( 'After your first feed runs, this page shows the <strong>revenue your feeds bring</strong>, the products you send to each channel, and the time we save you.', 'woo-product-feed-pro' ) ); ?></p>
                    </div>
                    <ol class="adt-dashboard__steps">
                        <?php
                        $adt_steps = array(
                            array(
                                'title' => __( 'Create a feed', 'woo-product-feed-pro' ),
                                'text'  => __( 'Pick a channel such as Google Shopping or Meta.', 'woo-product-feed-pro' ),
                            ),
                            array(
                                'title' => __( 'Turn on UTM tagging', 'woo-product-feed-pro' ),
                                'text'  => __( 'So the dashboard can count the orders each feed brings.', 'woo-product-feed-pro' ),
                            ),
                            array(
                                'title' => __( 'Add the feed URL to your channel', 'woo-product-feed-pro' ),
                                'text'  => __( 'We refresh the file for you on a schedule.', 'woo-product-feed-pro' ),
                            ),
                        );
                        foreach ( $adt_steps as $adt_index => $adt_step ) :
                            ?>
                            <li class="adt-dashboard__step">
                                <span class="adt-dashboard__step-number" aria-hidden="true"><?php echo esc_html( number_format_i18n( $adt_index + 1 ) ); ?></span>
                                <div>
                                    <strong><?php echo esc_html( $adt_step['title'] ); ?></strong>
                                    <div class="adt-dashboard__muted"><?php echo esc_html( $adt_step['text'] ); ?></div>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                    <div class="adt-dashboard__start-actions">
                        <a href="<?php echo esc_url( $adt_new_feed_url ); ?>" class="adt-button adt-button-primary adt-button-lg adt-dashboard__get-started">
                            <span class="adt-tw-icon-[lucide--square-plus] adt-tw-w-5 adt-tw-h-5 adt-tw-mr-2" aria-hidden="true"></span>
                            <?php esc_html_e( "Let's Get Started!", 'woo-product-feed-pro' ); ?>
                        </a>
                        <?php if ( ! $adt_is_elite ) : ?>
                            <a href="<?php echo esc_url( Helper::get_utm_url( 'pricing', 'pfp', 'dashboard', 'dashboardemptystate' ) ); ?>" target="_blank" rel="noopener" class="adt-button adt-button-outline adt-button-outline-primary adt-button-lg adt-dashboard__start-upgrade">
                                <?php esc_html_e( 'Upgrade to Elite', 'woo-product-feed-pro' ); ?>
                                <span class="adt-tw-icon-[fluent--sparkle-16-filled] adt-tw-w-5 adt-tw-h-5 adt-tw-ml-2" aria-hidden="true"></span>
                            </a>
                        <?php endif; ?>
                    </div>
                    <p class="adt-dashboard__muted">
                        <?php
                        echo wp_kses_post(
                            sprintf(
                                // translators: %1$s: Opening anchor tag, %2$s: Closing anchor tag.
                                __( '<strong>Need help?</strong> Check out our %1$sGetting Started%2$s guide for step-by-step instructions and tips!', 'woo-product-feed-pro' ),
                                '<a href="' . esc_url( Helper::get_utm_url( 'setting-up-your-first-google-shopping-product-feed', 'pfp', 'dashboard', 'first shopping feed' ) ) . '" target="_blank" rel="noopener">',
                                '</a>'
                            )
                        );
                        ?>
                    </p>
                </section>

                <section class="adt-dashboard__stats" aria-label="<?php esc_attr_e( 'Preview of the key numbers', 'woo-product-feed-pro' ); ?>">
                    <div class="adt-dashboard__stat adt-dashboard__stat--empty">
                        <div class="adt-dashboard__stat-label"><?php esc_html_e( 'Tracked revenue from your feeds', 'woo-product-feed-pro' ); ?></div>
                        <div class="adt-dashboard__stat-value">&ndash;</div>
                        <div class="adt-dashboard__muted"><?php esc_html_e( 'Shows after the first tracked order', 'woo-product-feed-pro' ); ?></div>
                    </div>
                    <div class="adt-dashboard__stat adt-dashboard__stat--empty">
                        <div class="adt-dashboard__stat-label"><?php esc_html_e( 'Products in your feeds', 'woo-product-feed-pro' ); ?></div>
                        <div class="adt-dashboard__stat-value">&ndash;</div>
                        <div class="adt-dashboard__muted">
                            <?php
                            printf(
                                /* translators: %s: number of products that can be exported. */
                                esc_html( _n( '%s product is ready to export', '%s products are ready to export', $data['eligible'], 'woo-product-feed-pro' ) ),
                                esc_html( number_format_i18n( $data['eligible'] ) )
                            );
                            ?>
                        </div>
                    </div>
                    <div class="adt-dashboard__stat adt-dashboard__stat--empty">
                        <div class="adt-dashboard__stat-label"><?php esc_html_e( 'Time saved', 'woo-product-feed-pro' ); ?></div>
                        <div class="adt-dashboard__stat-value">&ndash;</div>
                        <div class="adt-dashboard__muted"><?php esc_html_e( 'Shows after the first automatic refresh', 'woo-product-feed-pro' ); ?></div>
                    </div>
                    <div class="adt-dashboard__stat adt-dashboard__stat--empty">
                        <div class="adt-dashboard__stat-label"><?php esc_html_e( 'Channels you reach', 'woo-product-feed-pro' ); ?></div>
                        <div class="adt-dashboard__stat-value">0</div>
                        <div class="adt-dashboard__muted"><?php esc_html_e( 'Choose from 100+ channels', 'woo-product-feed-pro' ); ?></div>
                    </div>
                </section>
            <?php else : ?>
                <?php
                $adt_channels  = $data['channels'];
                $adt_countries = $data['countries'];
                ?>
                <div class="adt-dashboard__toolbar">
                    <div>
                        <h1 class="adt-dashboard__title"><?php esc_html_e( 'Dashboard', 'woo-product-feed-pro' ); ?></h1>
                        <?php
                        /**
                         * Fires next to the Dashboard page title.
                         *
                         * @since 13.6.0
                         */
                        do_action( 'adt_pfp_dashboard_after_title' );
                        ?>
                        <p class="adt-dashboard__subtitle"><?php esc_html_e( 'Here is what your product feeds did for your store.', 'woo-product-feed-pro' ); ?></p>
                    </div>
                    <div class="adt-dashboard__toolbar-actions">
                        <div class="adt-dashboard__range" role="group" aria-label="<?php esc_attr_e( 'Date range', 'woo-product-feed-pro' ); ?>">
                            <?php foreach ( $adt_periods as $adt_days ) : ?>
                                <button type="button" class="adt-dashboard__range-button" data-period="<?php echo esc_attr( $adt_days ); ?>" aria-pressed="<?php echo $adt_days === $adt_default_period ? 'true' : 'false'; ?>">
                                    <?php
                                    /* translators: %d: number of days. */
                                    echo esc_html( sprintf( _n( '%d Day', '%d Days', $adt_days, 'woo-product-feed-pro' ), $adt_days ) );
                                    ?>
                                </button>
                            <?php endforeach; ?>
                        </div>
                        <?php
                        $adt_showing_text = static function ( $days ) {
                            /* translators: %d: number of days. */
                            return sprintf( _n( 'Showing the last %d day', 'Showing the last %d days', $days, 'woo-product-feed-pro' ), $days );
                        };
                        ?>
                        <p class="screen-reader-text" role="status" data-adt-periods="<?php echo esc_attr( $adt_period_json( $adt_showing_text ) ); ?>"><?php echo esc_html( $adt_showing_text( $adt_default_period ) ); ?></p>
                        <a href="<?php echo esc_url( $adt_new_feed_url ); ?>" class="adt-button adt-button-primary">
                            <span class="adt-tw-icon-[lucide--square-plus] adt-tw-w-5 adt-tw-h-5 adt-tw-mr-2" aria-hidden="true"></span>
                            <?php esc_html_e( 'Add New Feed', 'woo-product-feed-pro' ); ?>
                        </a>
                    </div>
                </div>
                <hr class="wp-header-end" />

                <section class="adt-dashboard__stats" aria-label="<?php esc_attr_e( 'Key numbers', 'woo-product-feed-pro' ); ?>">
                    <div class="adt-dashboard__stat adt-dashboard__stat--revenue">
                        <div class="adt-dashboard__stat-label"><?php esc_html_e( 'Tracked revenue from your feeds', 'woo-product-feed-pro' ); ?></div>
                        <?php if ( $adt_attribution_on ) : ?>
                            <div class="adt-dashboard__stat-value adt-dashboard__stat-value--brand" data-adt-periods="<?php echo esc_attr( $adt_period_json( static fn( $days ) => $adt_money( $data['periods'][ $days ]['revenue'] ) ) ); ?>">
                                <?php echo esc_html( $adt_money( $data['periods'][ $adt_default_period ]['revenue'] ) ); ?>
                            </div>
                            <?php
                            $adt_orders_text = static function ( $days ) use ( $data ) {
                                $orders = $data['periods'][ $days ]['orders'];
                                /* translators: %1$s: number of orders, %2$d: number of days. */
                                return sprintf( _n( '%1$s order in the last %2$d days', '%1$s orders in the last %2$d days', $orders, 'woo-product-feed-pro' ), number_format_i18n( $orders ), $days );
                            };
                            ?>
                            <div data-adt-periods="<?php echo esc_attr( $adt_period_json( $adt_orders_text ) ); ?>"><?php echo esc_html( $adt_orders_text( $adt_default_period ) ); ?></div>
                            <div class="adt-dashboard__note">
                                <?php
                                printf(
                                    /* translators: %1$s: number of feeds with UTM tagging on, %2$s: number of feeds. */
                                    esc_html( _n( 'Tracked on %1$s of %2$s feed · uses WooCommerce order attribution', 'Tracked on %1$s of %2$s feeds · uses WooCommerce order attribution', $adt_feed_count, 'woo-product-feed-pro' ) ),
                                    esc_html( number_format_i18n( $data['tracked'] ) ),
                                    esc_html( number_format_i18n( $adt_feed_count ) )
                                );
                                ?>
                            </div>
                        <?php else : ?>
                            <div class="adt-dashboard__stat-value adt-dashboard__stat-value--empty">&ndash;</div>
                            <div class="adt-dashboard__attribution-off">
                                <?php
                                echo wp_kses_post(
                                    sprintf(
                                        /* translators: %1$s: opening anchor tag, %2$s: closing anchor tag. */
                                        __( 'To see the revenue your feeds bring, turn on %1$sWooCommerce Order Attribution%2$s and keep UTM tagging on in each feed.', 'woo-product-feed-pro' ),
                                        '<a href="' . esc_url( admin_url( 'admin.php?page=wc-settings&tab=advanced&section=features' ) ) . '">',
                                        '</a>'
                                    )
                                );
                                ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="adt-dashboard__stat adt-dashboard__stat--products">
                        <div class="adt-dashboard__stat-label"><?php esc_html_e( 'Products in your feeds', 'woo-product-feed-pro' ); ?></div>
                        <div class="adt-dashboard__stat-value"><?php echo esc_html( number_format_i18n( $data['products'] ) ); ?></div>
                        <div>
                            <?php
                            printf(
                                /* translators: %s: number of feeds. */
                                esc_html( _n( 'Across %s live feed', 'Across %s live feeds', $adt_live_count, 'woo-product-feed-pro' ) ),
                                esc_html( number_format_i18n( $adt_live_count ) )
                            );
                            ?>
                        </div>
                        <div class="adt-dashboard__note">
                            <?php
                            printf(
                                /* translators: %s: number of products that can be exported. */
                                esc_html( _n( '%s product eligible in your store', '%s products eligible in your store', $data['eligible'], 'woo-product-feed-pro' ) ),
                                esc_html( number_format_i18n( $data['eligible'] ) )
                            );
                            ?>
                        </div>
                    </div>

                    <div class="adt-dashboard__stat adt-dashboard__stat--time">
                        <div class="adt-dashboard__stat-label"><?php esc_html_e( 'Time saved (estimate)', 'woo-product-feed-pro' ); ?></div>
                        <?php
                        /* translators: %s: number of hours. */
                        $adt_hours_text = static fn( $days ) => sprintf( __( '≈ %s h', 'woo-product-feed-pro' ), $adt_hours( $days ) );
                        $adt_runs_text  = static function ( $days ) use ( $data ) {
                            $runs = (int) round( $data['periods'][ $days ]['refreshes'] );
                            /* translators: %s: number of refreshes. */
                            return sprintf( _n( '%s scheduled refresh', '%s scheduled refreshes', $runs, 'woo-product-feed-pro' ), number_format_i18n( $runs ) );
                        };
                        ?>
                        <div class="adt-dashboard__stat-value" data-adt-periods="<?php echo esc_attr( $adt_period_json( $adt_hours_text ) ); ?>"><?php echo esc_html( $adt_hours_text( $adt_default_period ) ); ?></div>
                        <div data-adt-periods="<?php echo esc_attr( $adt_period_json( $adt_runs_text ) ); ?>"><?php echo esc_html( $adt_runs_text( $adt_default_period ) ); ?></div>
                        <div class="adt-dashboard__note">
                            <?php
                            printf(
                                /* translators: %s: minutes of manual work per refresh. */
                                esc_html__( 'Estimate: each feed\'s refresh schedule × %s min per manual update', 'woo-product-feed-pro' ),
                                esc_html( number_format_i18n( $adt_minutes_per_refresh ) )
                            );
                            ?>
                        </div>
                    </div>

                    <div class="adt-dashboard__stat adt-dashboard__stat--channels">
                        <div class="adt-dashboard__stat-label"><?php esc_html_e( 'Channels you reach', 'woo-product-feed-pro' ); ?></div>
                        <div class="adt-dashboard__stat-value"><?php echo esc_html( number_format_i18n( count( $adt_channels ) ) ); ?></div>
                        <div><?php echo esc_html( implode( ', ', array_keys( $adt_channels ) ) ); ?></div>
                        <?php if ( ! empty( $adt_countries ) ) : ?>
                            <div class="adt-dashboard__note">
                                <?php
                                printf(
                                    /* translators: %1$s: number of countries, %2$s: comma-separated country codes. */
                                    esc_html( _n( '%1$s country: %2$s', '%1$s countries: %2$s', count( $adt_countries ), 'woo-product-feed-pro' ) ),
                                    esc_html( number_format_i18n( count( $adt_countries ) ) ),
                                    esc_html( implode( ', ', $adt_countries ) )
                                );
                                ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </section>

                <?php if ( ! $adt_is_elite ) : ?>
                    <section class="adt-dashboard__card adt-dashboard__upsell" aria-labelledby="adt-dashboard-upsell-title">
                        <div class="adt-dashboard__upsell-body">
                            <span class="adt-dashboard__badge adt-dashboard__badge--elite">
                                <span class="adt-tw-icon-[fluent--sparkle-16-filled]" aria-hidden="true"></span>
                                <?php esc_html_e( 'Elite', 'woo-product-feed-pro' ); ?>
                            </span>
                            <?php $adt_upsell_text = Upsell::get_custom_refresh_interval_text(); ?>
                            <h2 id="adt-dashboard-upsell-title"><?php echo esc_html( $adt_upsell_text['title'] ); ?></h2>
                            <p><?php echo esc_html( $adt_upsell_text['message'] ); ?></p>
                            <div>
                                <a href="<?php echo esc_url( $adt_upgrade_url ); ?>" target="_blank" rel="noopener" class="adt-button adt-button-primary"><?php esc_html_e( 'Upgrade to Elite', 'woo-product-feed-pro' ); ?></a>
                            </div>
                        </div>
                        <div class="adt-dashboard__upsell-compare">
                            <div class="adt-dashboard__eyebrow"><?php esc_html_e( 'Refresh Interval', 'woo-product-feed-pro' ); ?></div>
                            <div><span class="adt-dashboard__muted"><?php esc_html_e( 'Free', 'woo-product-feed-pro' ); ?></span><strong><?php esc_html_e( 'Hourly, twice daily, daily', 'woo-product-feed-pro' ); ?></strong></div>
                            <div><span class="adt-dashboard__muted"><?php esc_html_e( 'Elite', 'woo-product-feed-pro' ); ?></span><strong><?php esc_html_e( 'Every X hours, weekly, at set times', 'woo-product-feed-pro' ); ?></strong></div>
                        </div>
                    </section>
                <?php endif; ?>

                <div class="adt-dashboard__row">
                    <section class="adt-dashboard__card adt-dashboard__revenue" aria-labelledby="adt-dashboard-revenue-title">
                        <div class="adt-dashboard__card-head">
                            <h2 id="adt-dashboard-revenue-title"><?php esc_html_e( 'Revenue by feed', 'woo-product-feed-pro' ); ?></h2>
                            <?php
                            /* translators: %d: number of days. */
                            $adt_range_text = static fn( $days ) => sprintf( _n( 'Last %d day · from WooCommerce order attribution', 'Last %d days · from WooCommerce order attribution', $days, 'woo-product-feed-pro' ), $days );
                            ?>
                            <span class="adt-dashboard__muted" data-adt-periods="<?php echo esc_attr( $adt_period_json( $adt_range_text ) ); ?>"><?php echo esc_html( $adt_range_text( $adt_default_period ) ); ?></span>
                        </div>
                        <?php if ( ! $adt_attribution_on ) : ?>
                            <p class="adt-dashboard__muted"><?php esc_html_e( 'Revenue by feed shows once WooCommerce Order Attribution is on.', 'woo-product-feed-pro' ); ?></p>
                        <?php else : ?>
                            <?php
                            $adt_max_revenue = array();
                            foreach ( $adt_periods as $adt_days ) {
                                $adt_max_revenue[ $adt_days ] = max( array_merge( array( 0 ), array_map( static fn( $feed ) => $feed['periods'][ $adt_days ]['revenue'], $adt_feeds ) ) );
                            }

                            // The top feeds by revenue over the longest period, so the order stays the same when the period changes.
                            $adt_revenue_feeds = $adt_feeds;
                            usort(
                                $adt_revenue_feeds,
                                static function ( $a, $b ) use ( $adt_longest, $adt_shows_revenue ) {
                                    $a_tracked = $adt_shows_revenue( $a );
                                    $b_tracked = $adt_shows_revenue( $b );
                                    if ( $a_tracked !== $b_tracked ) {
                                        return $a_tracked ? -1 : 1;
                                    }
                                    return $b['periods'][ $adt_longest ]['revenue'] <=> $a['periods'][ $adt_longest ]['revenue'];
                                }
                            );
                            $adt_revenue_more  = max( 0, count( $adt_revenue_feeds ) - Dashboard::REVENUE_FEEDS_SHOWN );
                            $adt_revenue_feeds = array_slice( $adt_revenue_feeds, 0, Dashboard::REVENUE_FEEDS_SHOWN );
                            ?>
                            <ul class="adt-dashboard__bars">
                                <?php foreach ( $adt_revenue_feeds as $adt_feed ) : ?>
                                    <li class="adt-dashboard__bar-row">
                                        <div class="adt-dashboard__bar-name"><?php echo esc_html( $adt_feed['title'] ); ?></div>
                                        <?php if ( ! $adt_shows_revenue( $adt_feed ) && $adt_feed['paused'] ) : ?>
                                            <div class="adt-dashboard__muted"><?php esc_html_e( 'No revenue. The feed is paused.', 'woo-product-feed-pro' ); ?></div>
                                        <?php elseif ( ! $adt_shows_revenue( $adt_feed ) ) : ?>
                                            <div class="adt-dashboard__muted">
                                                <?php esc_html_e( 'Not tracked.', 'woo-product-feed-pro' ); ?>
                                                <a href="<?php echo esc_url( Manage_Feeds_Page::get_product_feed_setting_url( $adt_feed['id'], 'conversion_analytics' ) ); ?>"><?php esc_html_e( 'Turn On UTM Tagging', 'woo-product-feed-pro' ); ?></a>
                                            </div>
                                        <?php else : ?>
                                            <?php
                                            $adt_bar_width = static function ( $days ) use ( $adt_feed, $adt_max_revenue ) {
                                                $max = $adt_max_revenue[ $days ];
                                                return $max > 0 ? max( 2, round( $adt_feed['periods'][ $days ]['revenue'] / $max * 100 ) ) . '%' : '0%';
                                            };
                                            $adt_bar_text  = static function ( $days ) use ( $adt_feed, $adt_money ) {
                                                $orders = $adt_feed['periods'][ $days ]['orders'];
                                                /* translators: %1$s: revenue, %2$s: number of orders. */
                                                return sprintf( _n( '%1$s · %2$s order', '%1$s · %2$s orders', $orders, 'woo-product-feed-pro' ), $adt_money( $adt_feed['periods'][ $days ]['revenue'] ), number_format_i18n( $orders ) );
                                            };
                                            ?>
                                            <div class="adt-dashboard__bar-value">
                                                <div class="adt-dashboard__bar-track" aria-hidden="true">
                                                    <div class="adt-dashboard__bar-fill" style="width: <?php echo esc_attr( $adt_bar_width( $adt_default_period ) ); ?>" data-adt-periods-width="<?php echo esc_attr( $adt_period_json( $adt_bar_width ) ); ?>"></div>
                                                </div>
                                                <div data-adt-periods="<?php echo esc_attr( $adt_period_json( $adt_bar_text ) ); ?>"><?php echo esc_html( $adt_bar_text( $adt_default_period ) ); ?></div>
                                            </div>
                                            <?php if ( $adt_feed['paused'] ) : ?>
                                                <div class="adt-dashboard__muted adt-dashboard__bar-note"><?php esc_html_e( 'The feed is paused.', 'woo-product-feed-pro' ); ?></div>
                                            <?php elseif ( ! $adt_feed['utm_enabled'] ) : ?>
                                                <div class="adt-dashboard__muted adt-dashboard__bar-note">
                                                    <?php esc_html_e( 'UTM tagging is off, so new orders are not tracked.', 'woo-product-feed-pro' ); ?>
                                                    <a href="<?php echo esc_url( Manage_Feeds_Page::get_product_feed_setting_url( $adt_feed['id'], 'conversion_analytics' ) ); ?>"><?php esc_html_e( 'Turn On UTM Tagging', 'woo-product-feed-pro' ); ?></a>
                                                </div>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                            <?php if ( $adt_revenue_more > 0 ) : ?>
                                <p class="adt-dashboard__muted">
                                    <?php
                                    printf(
                                        /* translators: %s: number of feeds. */
                                        esc_html( _n( '%s more feed is listed in the feed health table.', '%s more feeds are listed in the feed health table.', $adt_revenue_more, 'woo-product-feed-pro' ) ),
                                        esc_html( number_format_i18n( $adt_revenue_more ) )
                                    );
                                    ?>
                                </p>
                            <?php endif; ?>
                        <?php endif; ?>
                    </section>

                    <?php
                    $adt_attention = array();
                    foreach ( $adt_feeds as $adt_feed ) {
                        if ( $adt_feed['paused'] ) {
                            $adt_attention[] = array(
                                'type'  => 'paused',
                                /* translators: %s: feed name. */
                                'title' => sprintf( __( '%s is paused', 'woo-product-feed-pro' ), $adt_feed['title'] ),
                                'text'  => __( 'It stopped after repeated errors during generation.', 'woo-product-feed-pro' ),
                                'url'   => Manage_Feeds_Page::get_product_feed_setting_url( $adt_feed['id'] ),
                                'link'  => __( 'Open Feed', 'woo-product-feed-pro' ),
                            );
                        }
                        if ( $adt_feed['dropped'] ) {
                            $adt_lost        = $adt_feed['previous'] - $adt_feed['products'];
                            $adt_attention[] = array(
                                'type'  => 'drop',
                                /* translators: %1$s: feed name, %2$s: number of products. */
                                'title' => sprintf( _n( '%1$s lost %2$s product', '%1$s lost %2$s products', $adt_lost, 'woo-product-feed-pro' ), $adt_feed['title'], number_format_i18n( $adt_lost ) ),
                                /* translators: %1$s: products now, %2$s: products in the run before. */
                                'text'  => sprintf( _n( '%1$s product now, %2$s in the run before.', '%1$s products now, %2$s in the run before.', $adt_feed['products'], 'woo-product-feed-pro' ), number_format_i18n( $adt_feed['products'] ), number_format_i18n( $adt_feed['previous'] ) ),
                                'url'   => Manage_Feeds_Page::get_product_feed_setting_url( $adt_feed['id'] ),
                                'link'  => __( 'See Why', 'woo-product-feed-pro' ),
                            );
                        }
                    }
                    foreach ( $data['utm_off'] as $adt_utm_feed ) {
                        $adt_attention[] = array(
                            'type'  => 'utm',
                            /* translators: %s: feed name. */
                            'title' => sprintf( __( '%s revenue is not tracked', 'woo-product-feed-pro' ), $adt_utm_feed['title'] ),
                            'text'  => __( 'Turn on UTM tagging to see the orders this feed brings.', 'woo-product-feed-pro' ),
                            'url'   => Manage_Feeds_Page::get_product_feed_setting_url( $adt_utm_feed['id'], 'conversion_analytics' ),
                            'link'  => __( 'Turn On Tracking', 'woo-product-feed-pro' ),
                        );
                    }
                    $adt_utm_more = max( 0, $data['utm_off_all'] - count( $data['utm_off'] ) );
                    ?>
                    <section class="adt-dashboard__card adt-dashboard__attention" aria-labelledby="adt-dashboard-attention-title">
                        <h2 id="adt-dashboard-attention-title">
                            <?php esc_html_e( 'Needs attention', 'woo-product-feed-pro' ); ?>
                            <?php if ( $adt_attention ) : ?>
                                <span class="adt-dashboard__muted">(<?php echo esc_html( number_format_i18n( count( $adt_attention ) + $adt_utm_more ) ); ?>)</span>
                            <?php endif; ?>
                        </h2>
                        <?php if ( empty( $adt_attention ) ) : ?>
                            <div class="adt-dashboard__notice adt-dashboard__notice--success">
                                <span class="adt-tw-icon-[lucide--circle-check-big] adt-dashboard__notice-icon" aria-hidden="true"></span>
                                <div>
                                    <div class="adt-dashboard__notice-title"><?php esc_html_e( 'All feeds are healthy', 'woo-product-feed-pro' ); ?></div>
                                    <?php esc_html_e( 'No paused feeds, no product drops, and UTM tagging is on for every feed.', 'woo-product-feed-pro' ); ?>
                                </div>
                            </div>
                        <?php else : ?>
                            <?php foreach ( $adt_attention as $adt_item ) : ?>
                                <div class="adt-dashboard__notice adt-dashboard__notice--<?php echo esc_attr( $adt_item['type'] ); ?>" data-attention="<?php echo esc_attr( $adt_item['type'] ); ?>">
                                    <span class="adt-tw-icon-[lucide--triangle-alert] adt-dashboard__notice-icon" aria-hidden="true"></span>
                                    <div>
                                        <div class="adt-dashboard__notice-title"><?php echo esc_html( $adt_item['title'] ); ?></div>
                                        <?php echo esc_html( $adt_item['text'] ); ?>
                                        <a href="<?php echo esc_url( $adt_item['url'] ); ?>"><?php echo esc_html( $adt_item['link'] ); ?></a>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                            <?php if ( $adt_utm_more > 0 ) : ?>
                                <p class="adt-dashboard__muted">
                                    <?php
                                    printf(
                                        /* translators: %s: number of feeds. */
                                        esc_html( _n( '%s more feed has UTM tagging off.', '%s more feeds have UTM tagging off.', $adt_utm_more, 'woo-product-feed-pro' ) ),
                                        esc_html( number_format_i18n( $adt_utm_more ) )
                                    );
                                    ?>
                                </p>
                            <?php endif; ?>
                        <?php endif; ?>
                    </section>
                </div>

                <section class="adt-dashboard__card adt-dashboard__health" aria-labelledby="adt-dashboard-health-title">
                    <div class="adt-dashboard__card-head">
                        <h2 id="adt-dashboard-health-title"><?php esc_html_e( 'Feed health', 'woo-product-feed-pro' ); ?></h2>
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=' . Manage_Feeds_Page::MENU_SLUG ) ); ?>" class="adt-button adt-button-sm"><?php esc_html_e( 'Manage Feeds', 'woo-product-feed-pro' ); ?></a>
                    </div>
                    <div class="adt-dashboard__table-wrap">
                        <table class="adt-dashboard__table">
                            <thead>
                                <tr>
                                    <th scope="col"><?php esc_html_e( 'Feed Name', 'woo-product-feed-pro' ); ?></th>
                                    <th scope="col"><?php esc_html_e( 'Format', 'woo-product-feed-pro' ); ?></th>
                                    <th scope="col"><?php esc_html_e( 'Status', 'woo-product-feed-pro' ); ?></th>
                                    <th scope="col"><?php esc_html_e( 'Products / Expected', 'woo-product-feed-pro' ); ?></th>
                                    <th scope="col">
                                        <?php
                                        /* translators: %d: number of feed runs. */
                                        echo esc_html( sprintf( _n( 'Last %d Run', 'Last %d Runs', Dashboard::SPARKLINE_RUNS, 'woo-product-feed-pro' ), Dashboard::SPARKLINE_RUNS ) );
                                        ?>
                                    </th>
                                    <th scope="col"><?php esc_html_e( 'Last Updated', 'woo-product-feed-pro' ); ?></th>
                                    <th scope="col"><?php esc_html_e( 'Orders', 'woo-product-feed-pro' ); ?></th>
                                    <th scope="col"><?php esc_html_e( 'Revenue', 'woo-product-feed-pro' ); ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                // Sparkline size. The line keeps 3px free at the top and bottom, so the stroke is not cut.
                                $adt_spark_width  = 96;
                                $adt_spark_height = 24;
                                ?>
                                <?php foreach ( $adt_feeds as $adt_feed ) : ?>
                                    <?php
                                    if ( $adt_feed['paused'] ) {
                                        $adt_health = array( 'paused', __( 'Paused', 'woo-product-feed-pro' ) );
                                    } elseif ( $adt_feed['dropped'] ) {
                                        $adt_health = array( 'drop', __( 'Product Drop', 'woo-product-feed-pro' ) );
                                    } else {
                                        $adt_health = array( $adt_feed['status'], Formatting::get_feed_status_key_label( $adt_feed['status'] ) );
                                    }

                                    // Sparkline points, oldest run first.
                                    $adt_spark = '';
                                    $adt_runs  = $adt_feed['history'];
                                    if ( count( $adt_runs ) > 1 ) {
                                        $adt_min    = min( $adt_runs );
                                        $adt_span   = max( $adt_runs ) - $adt_min;
                                        $adt_span   = $adt_span ? $adt_span : 1;
                                        $adt_points = array();
                                        foreach ( $adt_runs as $adt_i => $adt_value ) {
                                            $adt_points[] = round( $adt_i * $adt_spark_width / ( count( $adt_runs ) - 1 ), 1 ) . ',' . round( $adt_spark_height - 3 - ( $adt_value - $adt_min ) / $adt_span * ( $adt_spark_height - 6 ), 1 );
                                        }
                                        $adt_spark = implode( ' ', $adt_points );
                                    }

                                    $adt_tracked = $adt_attribution_on && $adt_shows_revenue( $adt_feed );
                                    ?>
                                    <tr data-feed-id="<?php echo esc_attr( $adt_feed['id'] ); ?>">
                                        <td>
                                            <a href="<?php echo esc_url( Manage_Feeds_Page::get_product_feed_setting_url( $adt_feed['id'] ) ); ?>"><?php echo esc_html( $adt_feed['title'] ); ?></a>
                                            <div class="adt-dashboard__muted"><?php echo esc_html( $adt_feed['channel'] ); ?></div>
                                        </td>
                                        <td><span class="adt-dashboard__format"><?php echo esc_html( strtoupper( $adt_feed['format'] ) ); ?></span></td>
                                        <td>
                                            <span class="adt-dashboard__status adt-dashboard__status--<?php echo esc_attr( $adt_health[0] ); ?>">
                                                <span class="adt-dashboard__status-dot" aria-hidden="true"></span><?php echo esc_html( $adt_health[1] ); ?>
                                            </span>
                                        </td>
                                        <td class="adt-dashboard__products">
                                            <strong><?php echo esc_html( null === $adt_feed['products'] ? '–' : number_format_i18n( $adt_feed['products'] ) ); ?></strong>
                                            <span class="adt-dashboard__muted">/ <?php echo esc_html( null === $adt_feed['expected'] ? '–' : number_format_i18n( $adt_feed['expected'] ) ); ?></span>
                                        </td>
                                        <td>
                                            <?php if ( $adt_spark ) : ?>
                                                <?php
                                                /* translators: %1$s: products in the oldest run, %2$s: products in the newest run. */
                                                $adt_spark_label = sprintf( __( 'Products per run, %1$s to %2$s', 'woo-product-feed-pro' ), number_format_i18n( reset( $adt_runs ) ), number_format_i18n( end( $adt_runs ) ) );
                                                ?>
                                                <svg class="adt-dashboard__spark" width="<?php echo esc_attr( $adt_spark_width ); ?>" height="<?php echo esc_attr( $adt_spark_height ); ?>" viewBox="0 0 <?php echo esc_attr( $adt_spark_width . ' ' . $adt_spark_height ); ?>" role="img" aria-label="<?php echo esc_attr( $adt_spark_label ); ?>">
                                                    <polyline points="<?php echo esc_attr( $adt_spark ); ?>" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" stroke-linecap="round"></polyline>
                                                </svg>
                                            <?php else : ?>
                                                <span class="adt-dashboard__muted">&ndash;</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div><?php echo esc_html( '' === $adt_feed['last_updated'] ? '–' : Formatting::format_date( $adt_feed['last_updated'] ) ); ?></div>
                                            <div class="adt-dashboard__muted"><?php echo esc_html( Product_Feed_Helper::get_refresh_interval_label( $adt_feed['refresh_interval'] ) ); ?></div>
                                        </td>
                                        <?php if ( $adt_tracked ) : ?>
                                            <td data-adt-periods="<?php echo esc_attr( $adt_period_json( static fn( $days ) => number_format_i18n( $adt_feed['periods'][ $days ]['orders'] ) ) ); ?>"><?php echo esc_html( number_format_i18n( $adt_feed['periods'][ $adt_default_period ]['orders'] ) ); ?></td>
                                            <td data-adt-periods="<?php echo esc_attr( $adt_period_json( static fn( $days ) => $adt_money( $adt_feed['periods'][ $days ]['revenue'] ) ) ); ?>"><?php echo esc_html( $adt_money( $adt_feed['periods'][ $adt_default_period ]['revenue'] ) ); ?></td>
                                        <?php else : ?>
                                            <td>&ndash;</td>
                                            <td class="adt-dashboard__muted"><?php echo $adt_feed['paused'] ? '&ndash;' : esc_html__( 'Not tracked', 'woo-product-feed-pro' ); ?></td>
                                        <?php endif; ?>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </section>

                <div class="adt-dashboard__row">
                    <section class="adt-dashboard__card adt-dashboard__exclusions" aria-labelledby="adt-dashboard-exclusions-title">
                        <div class="adt-dashboard__card-head adt-dashboard__card-head--stacked">
                            <h2 id="adt-dashboard-exclusions-title"><?php esc_html_e( 'Why products were left out', 'woo-product-feed-pro' ); ?></h2>
                            <span class="adt-dashboard__muted"><?php echo wp_kses_post( __( 'From the last run of each feed. Most of these come from <strong>your own settings</strong>, so the plugin is doing what you asked.', 'woo-product-feed-pro' ) ); ?></span>
                        </div>
                        <?php if ( empty( $data['exclusions'] ) ) : ?>
                            <p class="adt-dashboard__muted"><?php esc_html_e( 'No products were left out in the last run of your feeds.', 'woo-product-feed-pro' ); ?></p>
                        <?php else : ?>
                            <?php
                            $adt_labels        = Product_Feed::get_exclusion_labels();
                            $adt_max_exclusion = max( $data['exclusions'] );
                            ?>
                            <ul class="adt-dashboard__bars">
                                <?php foreach ( $data['exclusions'] as $adt_reason => $adt_count ) : ?>
                                    <li class="adt-dashboard__bar-row adt-dashboard__bar-row--inline">
                                        <div class="adt-dashboard__bar-name"><?php echo esc_html( $adt_labels[ $adt_reason ] ?? $adt_reason ); ?></div>
                                        <div class="adt-dashboard__bar-track" aria-hidden="true">
                                            <div class="adt-dashboard__bar-fill adt-dashboard__bar-fill--muted" style="width: <?php echo esc_attr( max( 2, round( $adt_count / $adt_max_exclusion * 100 ) ) ); ?>%"></div>
                                        </div>
                                        <div class="adt-dashboard__bar-count"><?php echo esc_html( number_format_i18n( $adt_count ) ); ?></div>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </section>

                    <section class="adt-dashboard__card adt-dashboard__channels" aria-labelledby="adt-dashboard-channels-title">
                        <h2 id="adt-dashboard-channels-title"><?php esc_html_e( 'Where your products show', 'woo-product-feed-pro' ); ?></h2>
                        <ul class="adt-dashboard__channel-list">
                            <?php foreach ( $adt_channels as $adt_channel_name => $adt_channel ) : ?>
                                <li class="adt-dashboard__channel">
                                    <div>
                                        <div class="adt-dashboard__channel-name"><?php echo esc_html( $adt_channel_name ); ?></div>
                                        <div class="adt-dashboard__muted">
                                            <?php
                                            printf(
                                                /* translators: %s: number of feeds. */
                                                esc_html( _n( '%s feed', '%s feeds', $adt_channel['feeds'], 'woo-product-feed-pro' ) ),
                                                esc_html( number_format_i18n( $adt_channel['feeds'] ) )
                                            );
                                            if ( ! empty( $adt_channel['countries'] ) ) {
                                                echo esc_html( ' · ' . implode( ', ', $adt_channel['countries'] ) );
                                            }
                                            ?>
                                        </div>
                                    </div>
                                    <div class="adt-dashboard__channel-products">
                                        <strong><?php echo esc_html( number_format_i18n( $adt_channel['products'] ) ); ?></strong>
                                        <div class="adt-dashboard__muted"><?php echo esc_html( _n( 'product', 'products', $adt_channel['products'], 'woo-product-feed-pro' ) ); ?></div>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                        <a href="<?php echo esc_url( $adt_new_feed_url ); ?>" class="adt-button adt-button-outline adt-button-outline-primary adt-button-sm"><?php esc_html_e( 'Reach a New Channel', 'woo-product-feed-pro' ); ?></a>
                    </section>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
