<?php
// phpcs:disable
use AdTribes\PFP\Factories\Product_Feed;
use AdTribes\PFP\Factories\Admin_Notice;
use AdTribes\PFP\Helpers\Product_Feed_Helper;
use AdTribes\PFP\Helpers\Formatting;
use AdTribes\PFP\Classes\Feed_Attribution;

/**
 * Update or get project configuration
 */
$nonce = wp_create_nonce( 'woosea_ajax_nonce' );

$feed      = null;
$feed_id   = isset( $_GET['id'] ) ? sanitize_text_field( $_GET['id'] ) : '';
$edit_feed = false;
if ( $feed_id ) {
    $feed = Product_Feed_Helper::get_product_feed( sanitize_text_field( $feed_id ) );
    if ( $feed ) {
        $channel_data   = $feed->get_channel();
        $manage_project = 'yes';

        $channel_hash = $feed->channel_hash;
        $project_hash = $feed->legacy_project_hash;

        $utm_source                    = $feed->utm_source;
        $utm_campaign                  = $feed->utm_campaign;
        $utm_enabled                   = $feed->utm_enabled;
        $utm_medium                    = $feed->utm_medium;
        $utm_content                   = $feed->utm_content;
        $total_product_orders_lookback = $feed->utm_total_product_orders_lookback;

        $edit_feed = true;
    }
} else {
    $feed         = get_option( ADT_OPTION_TEMP_PRODUCT_FEED, array() );
    $channel_hash = $feed['channel_hash'] ?? '';
    $project_hash = $feed['project_hash'] ?? '';
    $channel_data = '' !== $channel_hash ? Product_Feed_Helper::get_channel_from_legacy_channel_hash( $channel_hash ) : array();

    $utm_source                    = $channel_data['name'] ?? '';
    $utm_medium                    = 'cpc';
    $utm_campaign                  = $feed['projectname'] ?? '';
    $utm_enabled                   = true;
    $utm_content                   = '';
    $total_product_orders_lookback = '';
}

/**
 * Action hook to add content before the product feed manage page.
 *
 * @param int                      $step         Step number.
 * @param string                   $project_hash Project hash.
 * @param array|Product_Feed|null  $feed         Product_Feed object or array of project data.
 */
do_action( 'adt_before_product_feed_manage_page', 5, $project_hash, $feed );
?>
<div class="woo-product-feed-pro-form-style-2">
    <tbody class="woo-product-feed-pro-body">
        <?php if ( $edit_feed && ! $utm_enabled ) : ?>
            <?php // Orders cannot be attributed to a feed without UTMs (issue #1185). ?>
            <div class="notice notice-warning inline adt-utm-tracking-off-notice">
                <?php if ( Feed_Attribution::is_order_attribution_enabled() ) : ?>
                    <p><?php esc_html_e( 'UTM tracking is off. Orders from this feed cannot be attributed and the Conversions column stays empty. Turn it on to see sales per feed.', 'woo-product-feed-pro' ); ?></p>
                <?php else : ?>
                    <?php // Without Order Attribution, UTMs only help Google Analytics. Do not promise sales per feed. ?>
                    <p><?php esc_html_e( 'UTM tracking is off. Turn it on to see the traffic from this feed in Google Analytics.', 'woo-product-feed-pro' ); ?></p>
                <?php endif; ?>
                <p>
                    <button type="button" class="adt-button adt-button-sm adt-button-primary adt-enable-utm-tracking" data-feed-id="<?php echo esc_attr( $feed->id ); ?>">
                        <?php esc_html_e( 'Turn on UTM tracking', 'woo-product-feed-pro' ); ?>
                    </button>
                </p>
            </div>
        <?php endif; ?>
        <?php
        // Display info message notice.
        $admin_notice = new Admin_Notice(
            '<p>' . __('<strong>Google Analytics UTM codes:</strong><br/>Adding Google Analytics UTM codes is not mandatory, it will however enable you to get detailed insights into how your products are performing in Google Analytics reporting and allow you to tweak and tune your campaign making it more profitable. We strongly advise you to add the Google Analytics tracking. When enabled the plugin will append the Google Analytics UTM parameters to your landingpage URL\'s.', 'woo-product-feed-pro') . '</p>',
            'info',
            false,
            true
        );
        $admin_notice->run();
        ?>

        <?php if ( $edit_feed ) : ?>
            <?php
            // Orders attributed to this feed through its UTMs (issue #1184). No query
            // runs while WooCommerce Order Attribution is off.
            $attribution_enabled = Feed_Attribution::is_order_attribution_enabled();
            $attribution_summary = Feed_Attribution::get_summary( $feed );
            $attribution_longest = max( Feed_Attribution::PERIODS );
            $attribution_periods = array_intersect_key(
                array(
                    7  => __( 'Last 7 days', 'woo-product-feed-pro' ),
                    30 => __( 'Last 30 days', 'woo-product-feed-pro' ),
                    90 => __( 'Last 90 days', 'woo-product-feed-pro' ),
                ),
                $attribution_summary['periods']
            );
            ?>
            <div class="adt-feed-attribution-summary adt-tw-mb-4">
                <h3 class="adt-tw-font-semibold"><?php esc_html_e( 'Attributed orders', 'woo-product-feed-pro' ); ?></h3>
                <table class="woo-product-feed-pro-table">
                    <tr>
                        <td style="width: 350px;"><strong><?php esc_html_e( 'Period', 'woo-product-feed-pro' ); ?></strong></td>
                        <td><strong><?php esc_html_e( 'Orders', 'woo-product-feed-pro' ); ?></strong></td>
                        <td><strong><?php esc_html_e( 'Revenue', 'woo-product-feed-pro' ); ?></strong></td>
                        <td><strong><?php esc_html_e( 'Items sold', 'woo-product-feed-pro' ); ?></strong></td>
                    </tr>
                    <?php foreach ( $attribution_periods as $days => $label ) : ?>
                        <?php $totals = $attribution_summary['periods'][ $days ]; ?>
                        <tr>
                            <td><?php echo esc_html( $label ); ?></td>
                            <td><?php echo esc_html( number_format_i18n( $totals['orders'] ) ); ?></td>
                            <td><?php echo wp_kses_post( wc_price( $totals['revenue'] ) ); ?></td>
                            <td><?php echo esc_html( number_format_i18n( $totals['items'] ) ); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </table>
                <?php if ( '' !== $attribution_summary['last_order_date'] ) : ?>
                    <p class="adt-tw-text-sm">
                        <?php
                        printf(
                            /* translators: %s: date and time of the last order attributed to the feed. */
                            esc_html__( 'Last attributed order: %s', 'woo-product-feed-pro' ),
                            esc_html( Formatting::format_date( $attribution_summary['last_order_date'] ) )
                        );
                        ?>
                    </p>
                <?php endif; ?>
                <?php if ( ! $attribution_enabled ) : ?>
                    <p class="adt-tw-text-sm adt-feed-attribution-reason" data-reason="order-attribution-disabled">
                        <?php esc_html_e( 'WooCommerce Order Attribution is turned off, so orders cannot be attributed to this feed.', 'woo-product-feed-pro' ); ?>
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=wc-settings&tab=advanced&section=features' ) ); ?>"><?php esc_html_e( 'Turn it on in the WooCommerce features settings.', 'woo-product-feed-pro' ); ?></a>
                    </p>
                <?php elseif ( ! $utm_enabled && 0 === $attribution_summary['periods'][ $attribution_longest ]['orders'] ) : ?>
                    <p class="adt-tw-text-sm adt-feed-attribution-reason" data-reason="utm-disabled">
                        <?php esc_html_e( 'UTM tracking is turned off for this feed, so its product links carry no UTM parameters and orders cannot be attributed to it.', 'woo-product-feed-pro' ); ?>
                    </p>
                <?php elseif ( 0 === $attribution_summary['periods'][ $attribution_longest ]['orders'] ) : ?>
                    <p class="adt-tw-text-sm adt-feed-attribution-reason" data-reason="no-orders">
                        <?php esc_html_e( 'No orders have been attributed to this feed in the last 90 days.', 'woo-product-feed-pro' ); ?>
                    </p>
                <?php endif; ?>
                <p class="adt-tw-text-xs adt-tw-text-gray-500">
                    <?php esc_html_e( 'Orders are matched on the utm_source and utm_campaign below, using WooCommerce Order Attribution. Attribution is last-click and session-based, and consent blockers reduce what is captured, so these numbers undercount. Use them as a trend, not as an accounting figure.', 'woo-product-feed-pro' ); ?>
                </p>
            </div>
        <?php endif; ?>

        <form class="adt-edit-feed-form" id="googleanalytics" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
            <?php wp_nonce_field( 'woosea_ajax_nonce' ); ?>
            <input type="hidden" id="feed_id" name="feed_id" value="<?php echo esc_attr( $feed->id ?? 0 ); ?>">
            <input type="hidden" name="action" value="edit_feed_form_process" />
            <input type="hidden" name="active_tab" value="conversion_analytics" />
            
            <table class="woo-product-feed-pro-table">
                <tr>
                    <td style="width: 350px;"><span><?php esc_html_e( 'Enable UTM tracking (Google Analytics and feed conversions)', 'woo-product-feed-pro' ); ?>: </span></td>
                    <td>
                        <label class="woo-product-feed-pro-switch">
                            <input type="checkbox" name="utm_on" class="checkbox-field" <?php echo $utm_enabled ? 'checked' : ''; ?>>
                            <div class="woo-product-feed-pro-slider round"></div>
                        </label>    
                    </td>
                </tr>           
                <tr>
                    <td><span><?php esc_html_e( 'Google Analytics campaign source (utm_source)', 'woo-product-feed-pro' ); ?>:</span></td>
                    <td><input type="text" class="input-field" name="utm_source" value="<?php echo esc_attr( $utm_source ); ?>" /></td>
                </tr>
                <tr>
                    <td><span><?php esc_html_e( 'Google Analytics campaign medium (utm_medium)', 'woo-product-feed-pro' ); ?>:</span></td>
                    <td><input type="text" class="input-field" name="utm_medium" value="<?php echo esc_attr( $utm_medium ); ?>" /></td>
                </tr>
                <tr>
                    <td><span><?php esc_html_e( 'Google Analytics campaign name (utm_campaign)', 'woo-product-feed-pro' ); ?>:</span></td>
                    <td><input type="text" class="input-field" name="utm_campaign" value="<?php echo esc_attr( $utm_campaign ); ?>" /></td>
                </tr>
                <tr>
                    <td><span><?php esc_html_e( 'Google Analytics campaign content (utm_content)', 'woo-product-feed-pro' ); ?>:</span></td>
                    <td><input type="text" class="input-field" name="utm_content" value="<?php echo esc_attr( $utm_content ); ?>" /></td>
                </tr>
                

                <tr>
                    <td colspan="2">
                        <div class="adt-edit-feed-form-buttons adt-tw-flex adt-tw-gap-2 adt-tw-items-center">
                        <?php if ( $edit_feed ) : ?>
                                <input type="hidden" name="channel_hash" value="<?php echo esc_attr( $channel_hash ); ?>">
                                <input type="hidden" name="project_update" id="project_update" value="yes">
                                <input type="hidden" name="project_hash" value="<?php echo esc_attr( $project_hash ); ?>">
                                <input type="hidden" name="woosea_page" value="analytics">
                                <button type="submit" class="adt-button adt-button-sm adt-button-primary adt-tw-gap-2" id="savebutton">
                                    <?php esc_attr_e( 'Save Changes', 'woo-product-feed-pro' ); ?>
                                </button>
                            <?php else : ?>
                                <input type="hidden" name="channel_hash" value="<?php echo esc_attr( $channel_hash ); ?>">
                                <input type="hidden" name="project_hash" value="<?php echo esc_attr( $project_hash ); ?>">
                                <input type="hidden" name="woosea_page" value="analytics">
                                <button type="submit" class="adt-button adt-button-sm adt-button-primary adt-tw-gap-2" id="savebutton">
                                    <?php esc_attr_e( 'Generate Product Feed', 'woo-product-feed-pro' ); ?>
                                </button>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
            </table>
        </form>
    </tbody>
</div>
