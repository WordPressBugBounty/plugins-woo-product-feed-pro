<?php
/**
 * Plugin settings page template.
 *
 * @package AdTribes\PFP
 */

if ( ! defined( 'ABSPATH' ) ) {
    die( 'You are not allowed to call this page directly.' );
}

use AdTribes\PFP\Factories\Product_Feed;
use AdTribes\PFP\Factories\Product_Feed_Query;
use AdTribes\PFP\Helpers\Helper;
use AdTribes\PFP\Helpers\Product_Feed_Helper;
use AdTribes\PFP\Helpers\Formatting;
use AdTribes\PFP\Helpers\Image_Size_Validator;
use AdTribes\PFP\Classes\Admin_Pages\Manage_Feeds_Page;
use AdTribes\PFP\Classes\Admin_Pages\Edit_Feed_Page;
use AdTribes\PFP\Classes\Feed_Attribution;

// Get pagination parameters from request.
// phpcs:disable WordPress.Security.NonceVerification.Recommended
$items_per_page = isset( $_GET['per_page'] ) ? intval( $_GET['per_page'] ) : 10;
$items_per_page = max( 1, $items_per_page ); // Ensure items_per_page is at least 1 to prevent division by zero.
$current_page   = isset( $_GET['page_num'] ) ? intval( $_GET['page_num'] ) : 1;
$offset         = ( $current_page - 1 ) * $items_per_page;
$subpage        = filter_input( INPUT_GET, 'subpage', FILTER_SANITIZE_FULL_SPECIAL_CHARS );
// phpcs:enable WordPress.Security.NonceVerification.Recommended

// The search, sort and filters of the table, checked against their allowed values.
$table_params = Manage_Feeds_Page::get_table_params();

// Checked once for the whole list; with Order Attribution off no totals query runs.
$attribution_enabled = Feed_Attribution::is_order_attribution_enabled();

// Now get the paginated results.
$feeds_query = new Product_Feed_Query(
    apply_filters(
        'adt_manage_product_feed_query_args',
        array(
            'post_status'                      => array( 'draft', 'publish' ),
            'posts_per_page'                   => $items_per_page,
            'offset'                           => $offset,
            'orderby'                          => 'date',
            'order'                            => 'DESC',
            Manage_Feeds_Page::TABLE_QUERY_VAR => $table_params,
        )
    ),
    'edit'
);

// The total of the feeds that match the search and filters.
$total_items = $feeds_query->found_posts;
$total_pages = ceil( $total_items / $items_per_page );

// The onboarding empty state is only for a store without feeds, not for a search without matches.
$has_matches = $feeds_query->have_posts();
$has_feeds   = $has_matches || Product_Feed_Helper::get_total_feeds_count() > 0;

// Page 1 of the table with the current search, sort and filters. The sort, filter and clear links start from it.
$table_base_url = Helper::get_feed_pagination_url( 1, $items_per_page, $table_params );

// The current page, search, sort and filters as hidden fields for the search and filter forms.
$table_form_args = array_filter(
    array(
        'page'     => Manage_Feeds_Page::MENU_SLUG,
        'per_page' => $items_per_page,
        'subpage'  => (string) $subpage,
    ) + $table_params,
    function ( $value ) {
        return '' !== (string) $value;
    }
);
?>
<div class="wrap adt-tw-wrapper">
    <div class="adt-container lg:adt-tw-px-8 sm:adt-tw-py-4 adt-tw-py-0">
        <?php
            Helper::locate_admin_template( 'header.php', true );

            /**
             * Fires inside the Manage Feeds wrapper, above the page title.
             *
             * @since 13.5.7
             */
            do_action( 'adt_pfp_manage_feeds_before_title' );
        ?>
        <div class="adt-tw-flex adt-tw-flex-wrap adt-tw-items-center adt-tw-gap-3 adt-tw-mb-6">
            <h1 class="adt-tw-text-2xl adt-tw-font-semibold adt-tw-text-gray-800 adt-tw-mb-0">
                <?php esc_html_e( 'Manage Feeds', 'woo-product-feed-pro' ); ?>
            </h1>
            <?php
                /**
                 * Fires next to the Manage Feeds page title.
                 *
                 * @since 13.5.7
                 */
                do_action( 'adt_pfp_manage_feeds_after_title' );
            ?>
        </div>
        <hr class="wp-header-end" />
        <?php if ( $has_feeds ) : ?>
            <div class="adt-tw-flex adt-tw-flex-col sm:adt-tw-flex-row adt-tw-justify-between adt-tw-gap-4 adt-tw-mb-6">
                <select 
                    class="adt-manage-feeds-bulk-actions-select"
                    disabled
                >
                    <option value=""><?php esc_html_e( 'Bulk Actions', 'woo-product-feed-pro' ); ?></option>
                    <option value="activate"><?php esc_html_e( 'Activate', 'woo-product-feed-pro' ); ?></option>
                    <option value="deactivate"><?php esc_html_e( 'Deactivate', 'woo-product-feed-pro' ); ?></option>
                    <option value="refresh"><?php esc_html_e( 'Refresh', 'woo-product-feed-pro' ); ?></option>
                    <option value="cancel"><?php esc_html_e( 'Cancel', 'woo-product-feed-pro' ); ?></option>
                    <option value="duplicate"><?php esc_html_e( 'Duplicate', 'woo-product-feed-pro' ); ?></option>
                    <option value="delete"><?php esc_html_e( 'Delete', 'woo-product-feed-pro' ); ?></option>
                </select>
                <div class="adt-tw-flex adt-tw-flex-col sm:adt-tw-flex-row adt-tw-gap-4">
                    <form method="get" class="adt-manage-feeds-search" role="search">
                        <?php foreach ( $table_form_args as $form_arg => $form_value ) : ?>
                            <?php if ( 's' !== $form_arg ) : ?>
                                <input type="hidden" name="<?php echo esc_attr( $form_arg ); ?>" value="<?php echo esc_attr( $form_value ); ?>" />
                            <?php endif; ?>
                        <?php endforeach; ?>
                        <label for="adt-manage-feeds-search-input" class="screen-reader-text"><?php esc_html_e( 'Search feeds by name', 'woo-product-feed-pro' ); ?></label>
                        <input
                            type="search"
                            id="adt-manage-feeds-search-input"
                            class="adt-manage-feeds-search-input"
                            name="s"
                            value="<?php echo esc_attr( $table_params['s'] ); ?>"
                            placeholder="<?php esc_attr_e( 'Search by feed name', 'woo-product-feed-pro' ); ?>"
                        />
                        <button
                            type="button"
                            class="adt-manage-feeds-search-clear"
                            data-clear-url="<?php echo '' !== $table_params['s'] ? esc_url( remove_query_arg( 's', $table_base_url ) ) : ''; ?>"
                            <?php echo '' === $table_params['s'] ? 'hidden' : ''; ?>
                        >
                            <span class="adt-tw-icon-[lucide--x] adt-tw-w-4 adt-tw-h-4" aria-hidden="true"></span>
                            <span class="screen-reader-text"><?php esc_html_e( 'Clear search', 'woo-product-feed-pro' ); ?></span>
                        </button>
                        <button type="submit" class="adt-manage-feeds-search-submit">
                            <span class="adt-tw-icon-[lucide--search] adt-tw-w-4 adt-tw-h-4" aria-hidden="true"></span>
                            <span class="screen-reader-text"><?php esc_html_e( 'Search', 'woo-product-feed-pro' ); ?></span>
                        </button>
                    </form>
                    <a href="admin.php?page=adt-edit-feed" class="adt-button adt-button-primary adt-tw-flex adt-tw-items-center adt-tw-justify-center adt-tw-gap-2">
                        <span class="adt-tw-icon-[fluent--add-square-16-regular] adt-tw-w-5 adt-tw-h-5"></span>
                        <?php esc_html_e( 'Add New Feed', 'woo-product-feed-pro' ); ?>
                    </a>
                </div>
            </div>
            <div class="adt-manage-feeds-table">
                <!-- Header Row -->
                <div class="adt-manage-feeds-table-header adt-manage-feeds-table-row"">
                    <div class="adt-manage-feeds-table-header-item adt-manage-feeds-table-header-checkbox">
                        <div>
                            <input type="checkbox" class="" />
                        </div>
                    </div>
                    <?php
                    // The columns and their order come from Manage_Feeds_Page::SORTABLE_COLUMNS.
                    $column_labels  = array(
                        'name'             => __( 'Feed Name', 'woo-product-feed-pro' ),
                        'format'           => __( 'Format', 'woo-product-feed-pro' ),
                        'status'           => __( 'Status', 'woo-product-feed-pro' ),
                        'last_updated'     => __( 'Last Updated', 'woo-product-feed-pro' ),
                        'refresh_interval' => __( 'Refresh Interval', 'woo-product-feed-pro' ),
                    );
                    $column_filters = array(
                        'format'           => array(
                            'arg'     => 'feed_format',
                            'options' => Manage_Feeds_Page::get_format_filter_options(),
                        ),
                        'status'           => array(
                            'arg'     => 'feed_status',
                            'options' => Manage_Feeds_Page::get_status_filter_options(),
                        ),
                        'refresh_interval' => array(
                            'arg'     => 'feed_refresh_interval',
                            'options' => Manage_Feeds_Page::get_refresh_interval_filter_options(),
                        ),
                    );
                    ?>
                    <?php foreach ( Manage_Feeds_Page::SORTABLE_COLUMNS as $column_key ) : ?>
                        <?php
                        $column_label = $column_labels[ $column_key ];

                        $is_sorted  = $column_key === $table_params['orderby'];
                        $next_order = $is_sorted && 'asc' === $table_params['order'] ? 'desc' : 'asc';
                        $sort_url   = add_query_arg(
                            array(
                                'orderby' => $column_key,
                                'order'   => $next_order,
                            ),
                            $table_base_url
                        );
                        if ( ! $is_sorted ) {
                            $sort_icon = 'adt-tw-icon-[lucide--arrow-up-down]';
                        } elseif ( 'asc' === $table_params['order'] ) {
                            $sort_icon = 'adt-tw-icon-[lucide--arrow-up]';
                        } else {
                            $sort_icon = 'adt-tw-icon-[lucide--arrow-down]';
                        }
                        ?>
                        <div class="adt-manage-feeds-table-header-item" data-column="<?php echo esc_attr( $column_key ); ?>">
                            <div>
                                <a
                                    href="<?php echo esc_url( $sort_url ); ?>"
                                    class="adt-manage-feeds-sort-link<?php echo $is_sorted ? ' adt-manage-feeds-sort-link--active' : ''; ?>"
                                    <?php echo $is_sorted ? 'data-order="' . esc_attr( $table_params['order'] ) . '"' : ''; ?>
                                >
                                    <?php echo esc_html( $column_label ); ?>
                                    <span class="<?php echo esc_attr( $sort_icon ); ?> adt-tw-w-3 adt-tw-h-3" aria-hidden="true"></span>
                                    <span class="screen-reader-text">
                                        <?php
                                        if ( ! $is_sorted ) {
                                            esc_html_e( 'Sort ascending.', 'woo-product-feed-pro' );
                                        } elseif ( 'asc' === $table_params['order'] ) {
                                            esc_html_e( 'Sorted ascending. Sort descending.', 'woo-product-feed-pro' );
                                        } else {
                                            esc_html_e( 'Sorted descending. Sort ascending.', 'woo-product-feed-pro' );
                                        }
                                        ?>
                                    </span>
                                </a>
                                <?php if ( isset( $column_filters[ $column_key ] ) ) : ?>
                                    <?php
                                    $filter_arg   = $column_filters[ $column_key ]['arg'];
                                    $filter_value = $table_params[ $filter_arg ];
                                    /* translators: %s: table column name. */
                                    $filter_label = sprintf( __( 'Filter by %s', 'woo-product-feed-pro' ), $column_label );
                                    ?>
                                    <details class="adt-manage-feeds-filter<?php echo '' !== $filter_value ? ' adt-manage-feeds-filter--active' : ''; ?>" data-filter="<?php echo esc_attr( $filter_arg ); ?>">
                                        <summary class="adt-manage-feeds-filter-toggle" title="<?php echo esc_attr( $filter_label ); ?>">
                                            <span class="adt-tw-icon-[lucide--filter] adt-tw-w-3 adt-tw-h-3" aria-hidden="true"></span>
                                            <span class="screen-reader-text"><?php echo esc_html( $filter_label ); ?></span>
                                        </summary>
                                        <form method="get" class="adt-manage-feeds-filter-popover">
                                            <?php foreach ( $table_form_args as $form_arg => $form_value ) : ?>
                                                <?php if ( $filter_arg !== $form_arg ) : ?>
                                                    <input type="hidden" name="<?php echo esc_attr( $form_arg ); ?>" value="<?php echo esc_attr( $form_value ); ?>" />
                                                <?php endif; ?>
                                            <?php endforeach; ?>
                                            <fieldset>
                                                <legend class="screen-reader-text"><?php echo esc_html( $filter_label ); ?></legend>
                                                <?php foreach ( $column_filters[ $column_key ]['options'] as $option_value => $option_label ) : ?>
                                                    <label>
                                                        <input type="radio" name="<?php echo esc_attr( $filter_arg ); ?>" value="<?php echo esc_attr( $option_value ); ?>" <?php checked( $filter_value, (string) $option_value ); ?> />
                                                        <?php echo esc_html( $option_label ); ?>
                                                    </label>
                                                <?php endforeach; ?>
                                            </fieldset>
                                            <div class="adt-manage-feeds-filter-actions">
                                                <a href="<?php echo esc_url( remove_query_arg( $filter_arg, $table_base_url ) ); ?>" class="adt-manage-feeds-filter-reset"><?php esc_html_e( 'Reset', 'woo-product-feed-pro' ); ?></a>
                                                <button type="submit" class="adt-button adt-button-primary adt-button-xs"><?php esc_html_e( 'OK', 'woo-product-feed-pro' ); ?></button>
                                            </div>
                                        </form>
                                    </details>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                    <div class="adt-manage-feeds-table-header-item"><div><?php esc_html_e( 'Conversions (30d)', 'woo-product-feed-pro' ); ?></div></div>
                    <div class="adt-manage-feeds-table-header-item"><div><?php esc_html_e( 'Feed URL', 'woo-product-feed-pro' ); ?></div></div>
                    <div class="adt-manage-feeds-table-header-item"><div><?php esc_html_e( 'Actions', 'woo-product-feed-pro' ); ?></div></div>
                </div>
                
                <!-- Data Row -->
                <?php $exclusion_labels = Product_Feed::get_exclusion_labels(); ?>
                <?php foreach ( $feeds_query->get_posts() as $feed ) : ?>
                    <?php
                    // The feed's meta is already loaded with the row, so the counts below cost no extra query.
                    $latest_products    = $feed->get_latest_products_in_feed();
                    $published_products = (int) $feed->products_count;

                    // A feed that generated before history tracking existed, or whose stats cron never
                    // populated the history, has a last_updated date but no recorded count. Only such a
                    // feed can have a null count and a date, so gate the "not generated yet" line on both
                    // the same way Abilities::get_feed_stats() gates its products_in_feed.
                    $feed_has_generated = '' !== (string) $feed->last_updated;

                    // Null until a full run has completed and its file has been counted.
                    $expected_vs_actual = $feed->get_expected_vs_actual();

                    // Null when adaptive batch sizing is off, e.g. a fixed batch size is set in the settings.
                    $adaptive_state = $feed->get_adaptive_batch_state();
                    ?>
                    <div class="adt-manage-feeds-table-row" data-feed-id="<?php echo esc_attr( $feed->id ); ?>" data-post-status="<?php echo esc_attr( $feed->post_status ); ?>">
                        <div class="adt-manage-feeds-table-row-item adt-manage-feeds-table-row-checkbox">
                            <div>
                                <input type="checkbox" class="adt-tw-rounded adt-tw-border-gray-300" />
                            </div>
                        </div>
                        <div class="adt-manage-feeds-table-row-item adt-manage-feeds-table-row-name" data-label="Feed Name">
                            <div>
                                <a href="<?php echo esc_url( Manage_Feeds_Page::get_product_feed_setting_url( $feed->id ) ); ?>" class="adt-manage-feeds-table-row-name-link">
                                    <?php echo esc_html( $feed->title ); ?>
                                </a>
                                <span class="adt-tooltip">
                                    <span class="adt-tw-icon-[lucide--circle-help] adt-tw-w-4 adt-tw-h-4 adt-tw-text-gray-400"></span>
                                    <div class="adt-tooltip-content">
                                        <div>
                                            <?php esc_html_e( 'Feed Type:', 'woo-product-feed-pro' ); ?> <?php echo esc_html( $feed->get_channel( 'name' ) ); ?>
                                        </div>
                                        <?php if ( null === $latest_products['count'] ) : ?>
                                            <?php if ( ! $feed_has_generated ) : ?>
                                                <div>
                                                    <?php esc_html_e( 'Products in feed: counted once the feed generates', 'woo-product-feed-pro' ); ?>
                                                </div>
                                            <?php endif; ?>
                                        <?php else : ?>
                                            <div>
                                                <?php
                                                printf(
                                                    /* translators: %s: number of products written to the feed file. */
                                                    esc_html__( 'Products in feed: %s', 'woo-product-feed-pro' ),
                                                    esc_html( number_format_i18n( $latest_products['count'] ) )
                                                );
                                                ?>
                                            </div>
                                            <?php if ( $published_products > 0 ) : ?>
                                                <div>
                                                    <?php
                                                    printf(
                                                        /* translators: %s: number of published products the feed started from, before filters and rules. */
                                                        esc_html__( 'Published products: %s', 'woo-product-feed-pro' ),
                                                        esc_html( number_format_i18n( $published_products ) )
                                                    );
                                                    ?>
                                                </div>
                                            <?php endif; ?>
                                            <?php if ( null !== $expected_vs_actual ) : ?>
                                                <?php
                                                // Rows driven by a feed setting show even at 0, so "off" and
                                                // "dropped nothing" do not look the same.
                                                $always_shown_reasons = array( 'default_variation', 'lowest_variation', 'manual', 'filters_rules', 'image_size' );
                                                $reasons_off          = array(
                                                    'default_variation' => ! $feed->only_include_default_product_variation,
                                                    'lowest_variation'  => ! $feed->only_include_lowest_product_variation,
                                                    'image_size'        => ! Image_Size_Validator::applies_to_channel( $feed->get_channel() ),
                                                );
                                                $products_gap         = $expected_vs_actual['actual'] - $expected_vs_actual['expected'];
                                                ?>
                                                <div class="adt-tw-mt-2">
                                                    <?php
                                                    printf(
                                                        /* translators: %s: number of products the last run started from. */
                                                        esc_html__( 'Products read at last run: %s', 'woo-product-feed-pro' ),
                                                        esc_html( number_format_i18n( $expected_vs_actual['baseline'] ) )
                                                    );
                                                    ?>
                                                </div>
                                                <?php foreach ( $expected_vs_actual['counts'] as $exclusion_reason => $exclusion_count ) : ?>
                                                    <?php if ( $exclusion_count > 0 || in_array( $exclusion_reason, $always_shown_reasons, true ) ) : ?>
                                                        <div>
                                                            <?php
                                                            printf(
                                                                /* translators: 1: reason the products were left out of the feed, 2: number of products. */
                                                                esc_html__( '- %1$s: %2$s', 'woo-product-feed-pro' ),
                                                                esc_html( $exclusion_labels[ $exclusion_reason ] ?? $exclusion_reason ),
                                                                esc_html( number_format_i18n( $exclusion_count ) )
                                                            );
                                                            if ( 0 === $exclusion_count && ! empty( $reasons_off[ $exclusion_reason ] ) ) {
                                                                echo ' ' . esc_html__( '(off on this feed)', 'woo-product-feed-pro' );
                                                            }
                                                            ?>
                                                        </div>
                                                    <?php endif; ?>
                                                <?php endforeach; ?>
                                                <div>
                                                    <?php
                                                    printf(
                                                        /* translators: %s: number of products the feed should contain. */
                                                        esc_html__( 'Expected products in feed: %s', 'woo-product-feed-pro' ),
                                                        esc_html( number_format_i18n( $expected_vs_actual['expected'] ) )
                                                    );
                                                    ?>
                                                </div>
                                                <div class="adt-expected-vs-actual" data-match="<?php echo 0 === $products_gap ? 'yes' : 'no'; ?>">
                                                    <?php
                                                    if ( 0 === $products_gap ) {
                                                        printf(
                                                            /* translators: %s: number of products written to the feed file. */
                                                            esc_html__( 'Actual products in feed: %s ✓ matches', 'woo-product-feed-pro' ),
                                                            esc_html( number_format_i18n( $expected_vs_actual['actual'] ) )
                                                        );
                                                    } elseif ( $products_gap < 0 ) {
                                                        printf(
                                                            /* translators: 1: number of products written to the feed file, 2: number of products missing without a known reason. */
                                                            esc_html__( 'Actual products in feed: %1$s ✗ %2$s missing', 'woo-product-feed-pro' ),
                                                            esc_html( number_format_i18n( $expected_vs_actual['actual'] ) ),
                                                            esc_html( number_format_i18n( abs( $products_gap ) ) )
                                                        );
                                                    } else {
                                                        printf(
                                                            /* translators: 1: number of products written to the feed file, 2: number of products more than expected. */
                                                            esc_html__( 'Actual products in feed: %1$s ✗ %2$s more than expected', 'woo-product-feed-pro' ),
                                                            esc_html( number_format_i18n( $expected_vs_actual['actual'] ) ),
                                                            esc_html( number_format_i18n( $products_gap ) )
                                                        );
                                                    }
                                                    ?>
                                                </div>
                                            <?php endif; ?>
                                            <?php if ( '' !== $latest_products['date'] ) : ?>
                                                <div>
                                                    <?php
                                                    printf(
                                                        /* translators: %s: date and time the feed last generated. */
                                                        esc_html__( 'Last generated: %s', 'woo-product-feed-pro' ),
                                                        esc_html( Formatting::format_date( $latest_products['date'] ) )
                                                    );
                                                    ?>
                                                </div>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                        <?php if ( $adaptive_state && $adaptive_state['batch_size'] > 0 ) : ?>
                                            <div>
                                                <?php
                                                if ( $adaptive_state['in_progress'] ) {
                                                    /* translators: %s: number of products in each batch of the run in progress. */
                                                    $batch_size_label = __( 'Batch size (current run): %s', 'woo-product-feed-pro' );
                                                } else {
                                                    /* translators: %s: number of products in the first batch of the next run. */
                                                    $batch_size_label = __( 'Batch size (next run starts at): %s', 'woo-product-feed-pro' );
                                                }
                                                printf( esc_html( $batch_size_label ), esc_html( number_format_i18n( $adaptive_state['batch_size'] ) ) );
                                                ?>
                                            </div>
                                        <?php endif; ?>
                                        <?php if ( $adaptive_state && $adaptive_state['ceiling'] > 0 ) : ?>
                                            <div>
                                                <?php
                                                printf(
                                                    /* translators: %s: highest batch size allowed after a crashed run. */
                                                    esc_html__( 'Batch size limit: %s (set by a previous crash)', 'woo-product-feed-pro' ),
                                                    esc_html( number_format_i18n( $adaptive_state['ceiling'] ) )
                                                );
                                                ?>
                                            </div>
                                        <?php endif; ?>
                                        <?php if ( $adaptive_state && $adaptive_state['crash_count'] > 0 ) : ?>
                                            <div>
                                                <?php
                                                printf(
                                                    /* translators: %s: number of crashed runs in a row. */
                                                    esc_html__( 'Crashed runs in a row: %s', 'woo-product-feed-pro' ),
                                                    esc_html( number_format_i18n( $adaptive_state['crash_count'] ) )
                                                );
                                                ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </span>
                            </div>
                        </div>
                        <div class="adt-manage-feeds-table-row-item adt-manage-feeds-table-row-format adt-manage-feeds-table-row-labeled" data-label="<?php esc_html_e( 'Format', 'woo-product-feed-pro' ); ?>">
                            <div class="adt-tw-uppercase">
                                <?php echo esc_html( $feed->file_format ); ?>
                            </div>
                        </div>
                        <div class="adt-manage-feeds-table-row-item adt-manage-feeds-table-row-status adt-manage-feeds-table-row-labeled" data-label="<?php esc_html_e( 'Status', 'woo-product-feed-pro' ); ?>">
                            <div>
                                <div class="adt-manage-feeds-table-row-status-dot" data-status="<?php echo esc_html( strtolower( Formatting::get_feed_status_label( $feed ) ) ); ?>"></div>
                                <span class="adt-manage-feeds-table-row-status-text adt-manage-feeds-status-toggle adt-tooltip" data-current-status="<?php echo esc_attr( strtolower( Formatting::get_feed_status_label( $feed ) ) ); ?>">
                                    <?php echo esc_html( Formatting::get_feed_status_label( $feed ) ); ?>
                                    <div class="adt-tooltip-content adt-tw-text-xs adt-tw-text-gray adt-tw-normal-case">
                                        <?php if ( 'publish' === $feed->post_status ) : ?>
                                            <?php esc_html_e( 'Click to deactivate the feed.', 'woo-product-feed-pro' ); ?>
                                        <?php else : ?>
                                            <?php esc_html_e( 'Click to activate the feed.', 'woo-product-feed-pro' ); ?>
                                        <?php endif; ?>
                                    </div>
                                </span>
                                <?php if ( $adaptive_state && $adaptive_state['ceiling'] > 0 && ! $adaptive_state['in_progress'] ) : ?>
                                    <?php
                                    $ceiling_message = sprintf(
                                        /* translators: %s: highest batch size allowed after a crashed run. */
                                        __( 'Batch size is currently limited to %s due to a previous crash. This will recover gradually as refreshes complete successfully, or you can reset it.', 'woo-product-feed-pro' ),
                                        number_format_i18n( $adaptive_state['ceiling'] )
                                    );
                                    ?>
                                    <button type="button" class="adt-manage-feeds-reset-adaptive-batch adt-tooltip adt-tw-ml-1 adt-tw-inline-flex adt-tw-items-center adt-tw-border-0 adt-tw-bg-transparent adt-tw-p-0 adt-tw-cursor-pointer adt-tw-text-amber-600" aria-label="<?php echo esc_attr( $ceiling_message . ' ' . __( 'Activate to reset the limit.', 'woo-product-feed-pro' ) ); ?>">
                                        <span class="adt-tw-icon-[lucide--triangle-alert] adt-tw-w-4 adt-tw-h-4" aria-hidden="true"></span>
                                        <span class="adt-tooltip-content adt-tw-text-xs adt-tw-text-gray adt-tw-normal-case" aria-hidden="true">
                                            <?php echo esc_html( $ceiling_message ); ?>
                                            <?php esc_html_e( 'Click to reset the limit.', 'woo-product-feed-pro' ); ?>
                                        </span>
                                    </button>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="adt-manage-feeds-table-row-item adt-manage-feeds-table-row-last-updated adt-manage-feeds-table-row-labeled" data-label="<?php esc_html_e( 'Last Updated', 'woo-product-feed-pro' ); ?>">
                            <div>
                                <?php echo esc_html( '' === (string) $feed->last_updated ? '' : Formatting::format_date( $feed->last_updated ) ); ?>
                            </div>
                        </div>
                        <div class="adt-manage-feeds-table-row-item adt-manage-feeds-table-row-refresh-interval adt-manage-feeds-table-row-labeled" data-label="<?php esc_html_e( 'Refresh Interval', 'woo-product-feed-pro' ); ?>">
                            <div>
                                <?php echo wp_kses_post( Formatting::format_refresh_interval( $feed->refresh_interval, $feed ) ); ?>
                            </div>
                        </div>
                        <div class="adt-manage-feeds-table-row-item adt-manage-feeds-table-row-conversions adt-manage-feeds-table-row-labeled" data-label="<?php esc_attr_e( 'Conversions (30d)', 'woo-product-feed-pro' ); ?>">
                            <div class="adt-tw-whitespace-nowrap adt-tw-text-xs">
                                <?php if ( $attribution_enabled ) : ?>
                                    <?php $attributed = Feed_Attribution::get_totals( $feed, 30 ); ?>
                                    <?php if ( ! $feed->utm_enabled && 0 === $attributed['orders'] ) : ?>
                                        <?php
                                        $utm_tab_url = add_query_arg(
                                            array(
                                                'page' => Edit_Feed_Page::MENU_SLUG,
                                                'id'   => $feed->id,
                                                'tab'  => 'conversion_analytics',
                                            ),
                                            admin_url( 'admin.php' )
                                        );
                                        ?>
                                        <a
                                            href="<?php echo esc_url( $utm_tab_url ); ?>"
                                            class="adt-manage-feeds-utm-off adt-tw-inline-block adt-tw-rounded-full adt-tw-bg-amber-100 adt-tw-px-2 adt-tw-py-0.5 adt-tw-font-semibold adt-tw-text-amber-800 adt-tw-no-underline"
                                            title="<?php esc_attr_e( 'UTM tracking is off, so orders cannot be attributed to this feed. Click to turn it on.', 'woo-product-feed-pro' ); ?>"
                                        >
                                            <?php esc_html_e( 'UTM off', 'woo-product-feed-pro' ); ?>
                                            <span class="screen-reader-text">
                                                <?php
                                                /* translators: %s: feed name. */
                                                echo esc_html( sprintf( __( 'Turn on UTM tracking for %s', 'woo-product-feed-pro' ), $feed->title ) );
                                                ?>
                                            </span>
                                        </a>
                                    <?php else : ?>
                                        <?php
                                        printf(
                                            /* translators: 1: number of attributed orders, 2: attributed revenue. */
                                            esc_html( _n( '%1$s order, %2$s', '%1$s orders, %2$s', $attributed['orders'], 'woo-product-feed-pro' ) ),
                                            esc_html( number_format_i18n( $attributed['orders'] ) ),
                                            wp_kses_post( wc_price( $attributed['revenue'] ) )
                                        );
                                        ?>
                                    <?php endif; ?>
                                <?php else : ?>
                                    <span aria-hidden="true" title="<?php esc_attr_e( 'WooCommerce Order Attribution is turned off.', 'woo-product-feed-pro' ); ?>">&mdash;</span>
                                    <span class="screen-reader-text"><?php esc_html_e( 'WooCommerce Order Attribution is turned off.', 'woo-product-feed-pro' ); ?></span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="adt-manage-feeds-table-row-item adt-manage-feeds-table-row-url adt-manage-feeds-table-row-labeled" data-label="<?php esc_html_e( 'Feed URL', 'woo-product-feed-pro' ); ?>">
                            <div>
                                <?php echo Product_Feed_Helper::get_feed_url_html( $feed ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                            </div>
                        </div>
                        <div class="adt-manage-feeds-table-row-item adt-manage-feeds-table-row-actions" data-label="<?php esc_html_e( 'Actions', 'woo-product-feed-pro' ); ?>">
                            <div>
                                <?php do_action( 'adt_manage_feeds_table_row_actions', $feed ); ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            <?php if ( ! $has_matches ) : ?>
                <div class="adt-manage-feeds-no-matches">
                    <?php if ( $current_page > 1 ) : ?>
                        <?php esc_html_e( 'There are no feeds on this page.', 'woo-product-feed-pro' ); ?>
                        <a href="<?php echo esc_url( $table_base_url ); ?>"><?php esc_html_e( 'Go to the first page', 'woo-product-feed-pro' ); ?></a>
                    <?php else : ?>
                        <?php esc_html_e( 'No feeds match your search or filters.', 'woo-product-feed-pro' ); ?>
                        <a href="<?php echo esc_url( remove_query_arg( Manage_Feeds_Page::FILTER_ARGS, $table_base_url ) ); ?>"><?php esc_html_e( 'Clear search and filters', 'woo-product-feed-pro' ); ?></a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            <?php if ( $total_pages > 0 ) : ?>
            <!-- Pagination -->
            <div class="adt-manage-feeds-pagination">
                <div class="adt-manage-feeds-pagination-show">
                    <span><?php esc_html_e( 'Show', 'woo-product-feed-pro' ); ?></span>
                    <select
                        class="adt-manage-feeds-pagination-show-select"
                        data-current-page-size="<?php echo esc_attr( $items_per_page ); ?>"
                    >
                        <option value="10" <?php selected( $items_per_page, 10 ); ?>><?php esc_html_e( '10', 'woo-product-feed-pro' ); ?></option>
                        <option value="25" <?php selected( $items_per_page, 25 ); ?>><?php esc_html_e( '25', 'woo-product-feed-pro' ); ?></option>
                        <option value="50" <?php selected( $items_per_page, 50 ); ?>><?php esc_html_e( '50', 'woo-product-feed-pro' ); ?></option>
                        <option value="100" <?php selected( $items_per_page, 100 ); ?>><?php esc_html_e( '100', 'woo-product-feed-pro' ); ?></option>
                    </select>
                    <span><?php esc_html_e( 'feeds per page', 'woo-product-feed-pro' ); ?></span>
                    <span class="adt-manage-feeds-pagination-total">
                        <?php
                        echo esc_html(
                            sprintf(
                                /* translators: Shown after "Show [10] feeds per page", as in "Show 10 feeds per page from 25 product feeds". %s: the number of product feeds that match the search and filters. */
                                _n( 'from %s product feed', 'from %s product feeds', $total_items, 'woo-product-feed-pro' ),
                                number_format_i18n( $total_items )
                            )
                        );
                        ?>
                    </span>
                </div>
            
                <div class="adt-manage-feeds-pagination-buttons">
                    <ul>
                        <?php
                        // First page button.
                        $first_page_url      = Helper::get_feed_pagination_url( 1, $items_per_page, $table_params );
                        $first_page_disabled = ( $current_page <= 1 ) ? 'adt-manage-feeds-pagination-buttons-item--disabled' : '';
                        ?>
                        <li>
                            <a
                                href="<?php echo $current_page > 1 ? esc_url( $first_page_url ) : '#'; ?>"
                                class="adt-manage-feeds-pagination-buttons-item <?php echo esc_attr( $first_page_disabled ); ?>"
                                title="<?php esc_attr_e( 'First page', 'woo-product-feed-pro' ); ?>"
                            >
                                <span class="adt-tw-icon-[lucide--chevrons-left] adt-manage-feeds-pagination-buttons-item-icon"></span>
                            </a>
                        </li>
                        
                        <?php
                        // Previous page button.
                        $prev_page          = max( 1, $current_page - 1 );
                        $prev_page_url      = Helper::get_feed_pagination_url( $prev_page, $items_per_page, $table_params );
                        $prev_page_disabled = ( $current_page <= 1 ) ? 'adt-manage-feeds-pagination-buttons-item--disabled' : '';
                        ?>
                        <li>
                            <a
                                href="<?php echo $current_page > 1 ? esc_url( $prev_page_url ) : '#'; ?>"
                                class="adt-manage-feeds-pagination-buttons-item <?php echo esc_attr( $prev_page_disabled ); ?>"
                                title="<?php esc_attr_e( 'Previous page', 'woo-product-feed-pro' ); ?>"
                            >
                                <span class="adt-tw-icon-[lucide--chevron-left] adt-manage-feeds-pagination-buttons-item-icon"></span>
                            </a>
                        </li>
                        
                        <?php
                        // Calculate which page numbers to show.
                        $max_visible_pages = 5;
                        $start_page        = max( 1, min( $total_pages - $max_visible_pages + 1, $current_page - floor( $max_visible_pages / 2 ) ) );
                        $end_page          = min( $total_pages, $start_page + $max_visible_pages - 1 );

                        // Adjust start page if we're at the end.
                        if ( $end_page - $start_page + 1 < $max_visible_pages ) {
                            $start_page = max( 1, $end_page - $max_visible_pages + 1 );
                        }

                        // Always show first page with ellipsis if not included in the range.
                        if ( $start_page > 1 ) {
                            $page_url     = Helper::get_feed_pagination_url( 1, $items_per_page, $table_params );
                            $active_class = ( 1 === $current_page ) ? 'adt-manage-feeds-pagination-buttons-item--active' : '';
                            ?>
                            <li>
                                <a
                                    href="<?php echo esc_url( $page_url ); ?>"
                                    class="adt-manage-feeds-pagination-buttons-item adt-manage-feeds-pagination-buttons-item-number <?php echo esc_attr( $active_class ); ?>"
                                >
                                    <span>1</span>
                                </a>
                            </li>
                            <?php

                            // Add ellipsis if there's a gap.
                            if ( $start_page > 2 ) {
                                ?>
                                <li>
                                    <span class="adt-tw-px-1 adt-tw-text-gray-400">...</span>
                                </li>
                                <?php
                            }
                        }

                        // Page number buttons.
                        for ( $i = $start_page; $i <= $end_page; $i++ ) {
                            $page_url     = Helper::get_feed_pagination_url( $i, $items_per_page, $table_params );
                            $active_class = ( $current_page === $i ) ? 'adt-manage-feeds-pagination-buttons-item--active' : '';
                            ?>
                            <li>
                                <a
                                    href="<?php echo esc_url( $page_url ); ?>"
                                    class="adt-manage-feeds-pagination-buttons-item adt-manage-feeds-pagination-buttons-item-number <?php echo esc_attr( $active_class ); ?>"
                                >
                                    <span><?php echo esc_html( $i ); ?></span>
                                </a>
                            </li>
                            <?php
                        }

                        // Always show ellipsis and last page if not already included.
                        if ( $end_page < $total_pages ) {
                            // Add ellipsis if there's a gap.
                            if ( $end_page < $total_pages - 1 ) {
                                ?>
                                <li>
                                    <span class="adt-tw-px-1 adt-tw-text-gray-400">...</span>
                                </li>
                                <?php
                            }

                            $page_url     = Helper::get_feed_pagination_url( $total_pages, $items_per_page, $table_params );
                            $active_class = ( $total_pages === $current_page ) ? 'adt-manage-feeds-pagination-buttons-item--active' : '';
                            ?>
                            <li>
                                <a
                                    href="<?php echo esc_url( $page_url ); ?>"
                                    class="adt-manage-feeds-pagination-buttons-item adt-manage-feeds-pagination-buttons-item-number <?php echo esc_attr( $active_class ); ?>"
                                >
                                    <span><?php echo esc_html( $total_pages ); ?></span>
                                </a>
                            </li>
                            <?php
                        }

                        // Next page button.
                        $next_page          = min( $total_pages, $current_page + 1 );
                        $next_page_url      = Helper::get_feed_pagination_url( $next_page, $items_per_page, $table_params );
                        $next_page_disabled = ( $current_page >= $total_pages ) ? 'adt-manage-feeds-pagination-buttons-item--disabled' : '';
                        ?>
                        <li>
                            <a
                                href="<?php echo $current_page < $total_pages ? esc_url( $next_page_url ) : '#'; ?>"
                                class="adt-manage-feeds-pagination-buttons-item <?php echo esc_attr( $next_page_disabled ); ?>"
                                title="<?php esc_attr_e( 'Next page', 'woo-product-feed-pro' ); ?>"
                            >
                                <span class="adt-tw-icon-[lucide--chevron-right] adt-manage-feeds-pagination-buttons-item-icon"></span>
                            </a>
                        </li>
                        
                        <?php
                        // Last page button.
                        $last_page_url      = Helper::get_feed_pagination_url( $total_pages, $items_per_page, $table_params );
                        $last_page_disabled = ( $current_page >= $total_pages ) ? 'adt-manage-feeds-pagination-buttons-item--disabled' : '';
                        ?>
                        <li>
                            <a
                                href="<?php echo $current_page < $total_pages ? esc_url( $last_page_url ) : '#'; ?>"
                                class="adt-manage-feeds-pagination-buttons-item <?php echo esc_attr( $last_page_disabled ); ?>"
                                title="<?php esc_attr_e( 'Last page', 'woo-product-feed-pro' ); ?>"
                            >
                                <span class="adt-tw-icon-[lucide--chevrons-right] adt-manage-feeds-pagination-buttons-item-icon"></span>
                            </a>
                        </li>
                    </ul>
                </div>
            </div>
            <?php endif; ?>
        <?php else : ?>
            <div class="adt-manage-feeds-no-results">
                <div class="adt-tw-flex adt-tw-flex-col adt-tw-items-center adt-tw-justify-center">
                    <img src="<?php echo esc_url( ADT_PFP_IMAGES_URL . 'empty-feeds.png' ); ?>" alt="<?php esc_attr_e( 'No feeds', 'woo-product-feed-pro' ); ?>" />
                    <p class="adt-tw-text-center adt-tw-text-gray-500 adt-tw-text-base adt-tw-font-semibold adt-tw-italic">
                        <?php
                        esc_html_e(
                            'Whoops! It looks like you don\'t have any feeds yet.',
                            'woo-product-feed-pro'
                        );
                        ?>
                    </p>
                </div>
                <div class="adt-tw-bg-white adt-tw-shadow-md adt-tw-rounded-lg adt-tw-px-6 adt-tw-py-8 adt-tw-mb-6 adt-tw-max-w-lg adt-tw-mx-auto">
                    <div class="adt-tw-flex adt-tw-flex-col">
                        <h2 class="adt-tw-flex adt-tw-items-center adt-tw-justify-center adt-tw-gap-2 adt-tw-text-2xl adt-tw-text-center adt-tw-font-semibold adt-tw-text-gray-800 adt-tw-mb-2 adt-tw-mt-0">
                            <img src="<?php echo esc_url( ADT_PFP_IMAGES_URL . 'icon-fluent-emoji-magic-wand.png' ); ?>" alt="Product Feed Pro Logo" class="adt-tw-w-auto adt-tw-h-auto" />
                            <?php esc_html_e( "Let's Get Started!", 'woo-product-feed-pro' ); ?>
                        </h2>
                        <p class="adt-tw-text-gray-600 adt-tw-text-base adt-tw-font-normal adt-tw-mb-2">
                            <?php echo wp_kses_post( __( 'Click the <strong>Add New Feed</strong> button to begin creating your feed.', 'woo-product-feed-pro' ) ); ?>
                        </p>
                        <p class="adt-tw-text-gray-600 adt-tw-text-base adt-tw-font-normal adt-tw-mb-1 adt-tw-mt-1">
                            <?php
                                echo wp_kses_post(
                                    sprintf(
                                        // translators: %1$s: Opening anchor tag, %2$s: Closing anchor tag.
                                        __(
                                            '<strong>Need help?</strong> Check out our %1$sGetting Started%2$s guide for step-by-step instructions and tips!',
                                            'woo-product-feed-pro'
                                        ),
                                        '<a class="adt-tw-text-primary adt-tw-underline adt-tw-font-semibold" href="' . esc_url( Helper::get_utm_url( 'setting-up-your-first-google-shopping-product-feed', 'pfp', 'manage-feed', 'first shopping feed' ) ) . '" target="_blank">',
                                        '</a>'
                                    )
                                );
                            ?>
                        </p>
                    </div>
                </div>
                <div class="adt-tw-flex adt-tw-flex-col adt-tw-items-center adt-tw-justify-center">
                    <a href="admin.php?page=adt-edit-feed" class="adt-button adt-button-outline adt-button-outline-primary adt-tw-font-semibold adt-tw-flex adt-tw-items-center adt-tw-justify-center adt-tw-gap-2">
                        <span class="adt-tw-icon-[fluent--add-square-16-regular] adt-tw-w-5 adt-tw-h-5"></span>
                        <?php esc_html_e( 'Add New Feed', 'woo-product-feed-pro' ); ?>
                    </a>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>
<!-- Icon Preloader - Hidden elements to ensure icon fonts are loaded -->
<div class="adt-icon-preloader" style="height: 0; width: 0; position: absolute; visibility: hidden; overflow: hidden;">
    <span class="adt-tw-icon-[lucide--copy]"></span>
    <span class="adt-tw-icon-[lucide--pencil]"></span>
    <span class="adt-tw-icon-[lucide--files]"></span>
    <span class="adt-tw-icon-[lucide--trash-2]"></span>
    <span class="adt-tw-icon-[lucide--chart-area]"></span>
    <span class="adt-tw-icon-[lucide--refresh-cw]"></span>
    <span class="adt-tw-icon-[lucide--x]"></span>
    <span class="adt-tw-icon-[lucide--calendar-clock]"></span>
    <span class="adt-tw-icon-[lucide--download]"></span>
    <span class="adt-tw-icon-[lucide--loader-circle]"></span>
</div>
