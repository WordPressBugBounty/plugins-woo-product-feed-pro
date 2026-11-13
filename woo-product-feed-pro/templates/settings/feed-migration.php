<?php
/**
 * Migrate feeds from another plugin, on the Export / Import tab.
 *
 * @package AdTribes\PFP
 *
 * @var array $sources_with_feeds Sources that have feeds, with their feeds.
 * @var array $sources            All supported sources.
 * @var array $imported           Source feeds imported before, keyed `{source}:{feed}`.
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
?>
<table id="adt-feed-migration" class="adt-feed-migration adt-tw-table adt-tw-table-auto adt-tw-border-collapse adt-tw-w-full adt-tw-mt-6">
    <tr>
        <td colspan="2" class="adt-tw-border-0 adt-tw-border-b adt-tw-border-t adt-tw-border-gray-200 adt-tw-border-solid adt-tw-align-top adt-tw-py-2">
            <h3 class="adt-tw-font-semibold adt-tw-mb-1"><?php esc_html_e( 'Migrate Feeds From Another Plugin', 'woo-product-feed-pro' ); ?></h3>
            <p class="adt-tw-m-0 adt-tw-p-0 adt-tw-mb-2">
                <?php esc_html_e( 'Import the feed settings of another product feed plugin. The import does not change the data of the other plugin. Each imported feed is a new draft feed.', 'woo-product-feed-pro' ); ?>
            </p>
        </td>
    </tr>
    <?php if ( empty( $sources_with_feeds ) ) : ?>
        <tr>
            <td colspan="2" class="adt-tw-border-0 adt-tw-border-b adt-tw-border-gray-200 adt-tw-border-solid adt-tw-align-top adt-tw-py-4">
                <p class="adt-tw-m-0 adt-tw-p-0 adt-feed-migration-empty">
                    <?php
                    $source_labels = array();
                    foreach ( $sources as $source ) {
                        $source_labels[] = $source->get_label();
                    }
                    printf(
                        /* translators: %s: comma-separated list of plugin names. */
                        esc_html__( 'No feeds were found. Supported plugins: %s.', 'woo-product-feed-pro' ),
                        esc_html( implode( ', ', $source_labels ) )
                    );
                    ?>
                </p>
            </td>
        </tr>
    <?php endif; ?>
    <?php foreach ( $sources_with_feeds as $item ) : ?>
        <?php $source = $item['source']; ?>
        <tr class="adt-feed-migration-source" data-source="<?php echo esc_attr( $source->get_id() ); ?>">
            <td class="adt-tw-w-[260px] adt-tw-border-0 adt-tw-border-b adt-tw-border-gray-200 adt-tw-border-solid adt-tw-align-top adt-tw-py-4">
                <p class="adt-tw-text-base adt-tw-m-0 adt-tw-p-0"><?php echo esc_html( $source->get_label() ); ?></p>
                <p class="adt-tw-text-sm adt-tw-text-gray-500 adt-tw-m-0 adt-tw-p-0">
                    <?php
                    printf(
                        /* translators: %d: number of feeds. */
                        esc_html( _n( '%d feed found', '%d feeds found', count( $item['feeds'] ), 'woo-product-feed-pro' ) ),
                        count( $item['feeds'] )
                    );
                    ?>
                </p>
            </td>
            <td class="adt-tw-border-0 adt-tw-border-b adt-tw-border-gray-200 adt-tw-border-solid adt-tw-align-top adt-tw-py-4">
                <div class="adt-feed-migration-select">
                    <p class="adt-tw-m-0 adt-tw-p-0 adt-tw-mb-2">
                        <?php esc_html_e( 'Select the feeds to import, then review how they map.', 'woo-product-feed-pro' ); ?>
                    </p>
                    <label class="adt-tw-flex adt-tw-items-center adt-tw-gap-2 adt-tw-mb-2 adt-tw-font-semibold">
                        <input type="checkbox" class="adt-feed-migration-select-all adt-tw-m-0">
                        <?php esc_html_e( 'Select all', 'woo-product-feed-pro' ); ?>
                    </label>
                    <ul class="adt-tw-m-0 adt-tw-mb-3 adt-tw-p-0 adt-tw-list-none">
                        <?php foreach ( $item['feeds'] as $feed ) : ?>
                            <li class="adt-tw-mb-1">
                                <label class="adt-tw-flex adt-tw-items-center adt-tw-gap-2">
                                    <input type="checkbox" class="adt-feed-migration-feed adt-tw-m-0" value="<?php echo esc_attr( $feed['id'] ); ?>">
                                    <?php echo esc_html( $feed['title'] ); ?>
                                    <?php if ( isset( $imported[ $source->get_id() . ':' . $feed['id'] ] ) ) : ?>
                                        <span class="adt-feed-migration-imported adt-tw-text-xs adt-tw-text-gray-500 adt-tw-italic">
                                            <?php esc_html_e( '(imported before)', 'woo-product-feed-pro' ); ?>
                                        </span>
                                    <?php endif; ?>
                                </label>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                    <div class="adt-tw-flex adt-tw-items-center adt-tw-gap-2">
                        <button type="button" class="adt-feed-migration-review-button adt-button adt-button-sm adt-button-primary adt-tw-gap-2">
                            <span class="adt-tw-icon-[lucide--list-checks]" aria-hidden="true"></span>
                            <?php esc_html_e( 'Review import', 'woo-product-feed-pro' ); ?>
                        </button>
                        <span class="adt-loader adt-loader-sm" aria-hidden="true"></span>
                    </div>
                </div>
                <div class="adt-feed-migration-review" hidden></div>
                <div class="adt-feed-migration-result" role="status" hidden></div>
            </td>
        </tr>
    <?php endforeach; ?>
</table>
