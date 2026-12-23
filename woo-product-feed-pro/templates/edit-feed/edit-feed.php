<?php
// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

use AdTribes\PFP\Classes\Admin_Pages\Edit_Feed_Page;
use AdTribes\PFP\Helpers\Formatting;
use AdTribes\PFP\Helpers\Product_Feed_Helper;
use AdTribes\PFP\Helpers\Helper;

$edit_feed_page = Edit_Feed_Page::instance();

$feed    = null;
$feed_id = isset( $_GET['id'] ) ? sanitize_text_field( wp_unslash( $_GET['id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
if ( array_key_exists( 'id', $_GET ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $feed = Product_Feed_Helper::get_product_feed( sanitize_text_field( $feed_id ) );
} else {
    $feed = get_option( ADT_OPTION_TEMP_PRODUCT_FEED, array() );
}

// Get the active tab, default to general.
$active_tab = isset( $_GET['tab'] ) ? sanitize_text_field( wp_unslash( $_GET['tab'] ) ) : 'general'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
?>
<div id="adt-edit-feed" class="adt-page wrap adt-tw-wrapper nosubsub" data-feed-id="<?php echo esc_attr( $feed_id ); ?>" data-active-tab="<?php echo esc_attr( $active_tab ); ?>" data-status="<?php echo Product_Feed_Helper::is_a_product_feed( $feed ) ? esc_attr( $feed->status ) : ''; ?>">
    <div class="adt-container lg:adt-tw-px-8 sm:adt-tw-py-4 adt-tw-py-0">
        <?php
            Helper::locate_admin_template( 'header.php', true );
        ?>
        <h1 class="adt-tw-text-2xl adt-tw-font-semibold adt-tw-text-gray-800 adt-tw-mb-2">
            <?php if ( ! empty( $feed_id ) && $feed ) : ?>
                <?php esc_html_e( 'Edit Feed', 'woo-product-feed-pro' ); ?>:
                <?php echo esc_html( $feed->title ?? '' ); ?>
            <?php else : ?>
                <?php esc_html_e( 'Create New Feed', 'woo-product-feed-pro' ); ?>
            <?php endif; ?>
        </h1>
        <div class="adt-tw-flex adt-tw-flex-wrap adt-tw-items-center adt-tw-justify-between adt-tw-gap-3 adt-tw-mb-6">
            <a href="<?php echo esc_url( admin_url( 'admin.php?page=woo-product-feed' ) ); ?>" class="button">
                <span class="adt-tw-icon-[lucide--arrow-left] adt-tw-align-middle" aria-hidden="true"></span>
                <?php esc_html_e( 'All Feeds', 'woo-product-feed-pro' ); ?>
            </a>
            <?php if ( ! empty( $feed_id ) && Product_Feed_Helper::is_a_product_feed( $feed ) ) : ?>
                <?php
                $feed_file_exists              = file_exists( $feed->get_file_path() );
                $feed_file_unavailable_message = __( 'The feed file is not available. Refresh the feed to generate a new file.', 'woo-product-feed-pro' );
                $is_processing                 = 'processing' === $feed->status;
                ?>
                <div class="adt-edit-feed-actions adt-tw-flex adt-tw-flex-wrap adt-tw-items-center adt-tw-gap-2">
                    <?php
                    /**
                     * Fires before the built-in action buttons on the Edit Feed page.
                     *
                     * @since 13.5.9
                     * @param Product_Feed $feed The product feed object.
                     */
                    do_action( 'adt_edit_feed_action_buttons_before', $feed );
                    ?>
                    <button
                        type="button"
                        class="button adt-edit-feed-action-refresh"
                        <?php disabled( $is_processing ); ?>
                    >
                        <span class="adt-tw-icon-[lucide--refresh-cw] adt-tw-align-middle" aria-hidden="true"></span>
                        <?php esc_html_e( 'Refresh Feed', 'woo-product-feed-pro' ); ?>
                    </button>
                    <a
                        class="button adt-edit-feed-action-view <?php echo $feed_file_exists ? '' : 'disabled'; ?>"
                        data-href="<?php echo esc_url( $feed->file_url ); ?>"
                        <?php if ( $feed_file_exists ) : ?>
                            href="<?php echo esc_url( $feed->file_url ); ?>"
                            target="_blank"
                            rel="noopener"
                        <?php else : ?>
                            aria-disabled="true"
                            title="<?php echo esc_attr( $feed_file_unavailable_message ); ?>"
                        <?php endif; ?>
                    >
                        <span class="adt-tw-icon-[lucide--external-link] adt-tw-align-middle" aria-hidden="true"></span>
                        <?php esc_html_e( 'View Feed', 'woo-product-feed-pro' ); ?>
                        <?php if ( ! $feed_file_exists ) : ?>
                            <span class="screen-reader-text adt-edit-feed-view-unavailable"><?php echo esc_html( $feed_file_unavailable_message ); ?></span>
                        <?php endif; ?>
                    </a>
                    <?php
                    /**
                     * Fires after the built-in action buttons on the Edit Feed page.
                     * Lets add-ons such as Elite add their own buttons.
                     *
                     * @since 13.5.9
                     * @param Product_Feed $feed The product feed object.
                     */
                    do_action( 'adt_edit_feed_action_buttons_after', $feed );
                    ?>
                </div>
            <?php endif; ?>
        </div>
        <?php if ( ! empty( $feed_id ) && Product_Feed_Helper::is_a_product_feed( $feed ) ) : ?>
            <?php
            $is_processing = 'processing' === $feed->status;
            $feed_progress = $is_processing ? (int) $feed->get_processing_percentage() : 0;
            ?>
            <div role="status">
                <div class="adt-edit-feed-progress" data-last-updated="<?php echo esc_attr( '' === (string) $feed->last_updated ? '' : Formatting::format_date( $feed->last_updated ) ); ?>" <?php echo $is_processing ? '' : 'hidden'; ?>>
                    <div class="adt-edit-feed-progress__header">
                        <span class="adt-edit-feed-progress__label">
                            <?php esc_html_e( 'Refreshing feed. Please wait for it to finish before making changes.', 'woo-product-feed-pro' ); ?>
                        </span>
                        <span class="adt-edit-feed-progress__percent" aria-hidden="true"><?php echo esc_html( $feed_progress ); ?>%</span>
                    </div>
                    <div
                        class="adt-edit-feed-progress__track"
                        role="progressbar"
                        aria-label="<?php esc_attr_e( 'Feed refresh progress', 'woo-product-feed-pro' ); ?>"
                        aria-valuemin="0"
                        aria-valuemax="100"
                        aria-valuenow="<?php echo esc_attr( $feed_progress ); ?>"
                    >
                        <div class="adt-edit-feed-progress__fill" style="width: <?php echo esc_attr( $feed_progress ); ?>%"></div>
                    </div>
                </div>
            </div>
        <?php endif; ?>
        <!-- WordPress provides the styling for tabs. -->
        <h2 class="nav-tab-wrapper woo-product-feed-pro-nav-tab-wrapper">
            <?php foreach ( $edit_feed_page->get_tabs( $feed ) as $setting_tabs => $label ) : ?>
                <a href="<?php echo esc_url( Edit_Feed_Page::get_tab_url( $setting_tabs ) ); ?>" class="nav-tab <?php echo $setting_tabs === $active_tab ? 'nav-tab-active' : ''; ?>">
                    <?php echo esc_html( $label ); ?>
                </a>
            <?php endforeach; ?>
        </h2>
        <div class="tab-content adt-tw-mt-6">
            <?php if ( false === $feed ) : ?>
                <div class="notice notice-error">
                    <p><?php esc_html_e( 'Feed not found.', 'woo-product-feed-pro' ); ?></p>
                </div>
            <?php else : ?>
                <?php
                    // Define tab headings.
                    $edit_feed_tabs = $edit_feed_page->get_tabs( $feed );

                    // Check if tab exists and is valid.
                    if ( ! array_key_exists( $active_tab, $edit_feed_tabs ) ) {
                        $active_tab = 'general'; // Default to general if tab is invalid.
                    }

                    // CSS class for the tab content. Convert underscores to hyphens for CSS classes.
                    $tab_class = str_replace( '_', '-', $active_tab );
                    ?>
                    <div class="<?php echo esc_attr( $tab_class ); ?>-tab-content">
                        <?php echo $edit_feed_page->get_tab_content( $active_tab ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                    </div>
            <?php endif; ?>
        </div>
    </div>
</div>
