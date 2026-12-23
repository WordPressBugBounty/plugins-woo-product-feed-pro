<?php
// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
// phpcs:disable
use AdTribes\PFP\Helpers\Product_Feed_Helper;
use AdTribes\PFP\Helpers\Helper;

$total_projects      = Product_Feed_Helper::get_total_product_feed();
$domain              = sanitize_text_field( $_SERVER['HTTP_HOST'] );
$plugin_settings     = get_option( 'plugin_settings' );
$elite_disable       = 'disabled';
$product_breakdown   = Product_Feed_Helper::get_product_count_breakdown();
// Kept in English: support reads the System Report, whatever the site language.
$product_numbers     = array(
    'Simple and other products'               => $product_breakdown['non_variable'],
    'Variable products (parent)'              => $product_breakdown['variable'],
    'Variations, published'                   => $product_breakdown['variations'],
    'Variations, parent published (eligible)' => $product_breakdown['variations_eligible'],
    'Variations, parent not published'        => $product_breakdown['variations_orphaned'],
    'Total eligible for feeds'                => $product_breakdown['total_eligible'],
);

$versions = array(
    'PHP'                          => (float) phpversion(),
    'Wordpress'                    => get_bloginfo( 'version' ),
    'WooCommerce'                  => WC()->version,
    'WooCommerce Product Feed PRO' => WOOCOMMERCESEA_PLUGIN_VERSION,
);

// If Elite plugin is active, get the version of the Elite plugin.
if ( Helper::has_paid_plugin_active() && defined( 'WOOCOMMERCESEA_ELITE_PLUGIN_VERSION' ) ) {
    $versions['WooCommerce Product Feed ELITE'] = WOOCOMMERCESEA_ELITE_PLUGIN_VERSION;
}

$order_rows = '';

// Check if the product feed directory is writeable
$upload_dir         = wp_upload_dir();
$external_base      = $upload_dir['basedir'];
$external_path      = $external_base . '/woo-product-feed-pro/';
$external_path_xml  = $external_base . '/woo-product-feed-pro/';
$external_path_csv  = $external_base . '/woo-product-feed-pro/';
$external_path_txt  = $external_base . '/woo-product-feed-pro/';
$external_path_tsv  = $external_base . '/woo-product-feed-pro/';
$external_path_logs = $external_base . '/woo-product-feed-pro/';
// Probe a directory by writing and deleting a temp file, so the result doesn't depend on a leftover test file.
$probe_directory_writable = function ( $directory ) {
    if ( ! is_dir( $directory ) || ! wp_is_writable( $directory ) ) {
        return 'False';
    }

    $probe_file = trailingslashit( $directory ) . 'writetest-' . wp_generate_password( 8, false ) . '.tmp';
    $fp         = @fopen( $probe_file, 'w' ); // Suppressed to avoid a "failed to open stream" warning.
    if ( false === $fp ) {
        return 'False';
    }

    @fwrite( $fp, 'Cats chase mice' );
    @fclose( $fp );
    $written = is_file( $probe_file );
    wp_delete_file( $probe_file );

    return $written ? 'True' : 'False';
};

$directory_perm      = $probe_directory_writable( $external_path );
$directory_perm_xml  = $probe_directory_writable( $external_path . 'xml' );
$directory_perm_csv  = $probe_directory_writable( $external_path . 'csv' );
$directory_perm_txt  = $probe_directory_writable( $external_path . 'txt' );
$directory_perm_tsv  = $probe_directory_writable( $external_path . 'tsv' );
$directory_perm_logs = $probe_directory_writable( $external_path . 'logs' );

// Check if the cron is enabled
$action_scheduler_version = null;
$action_scheduler_path    = '';
// Check if Action Scheduler is installed
if ( class_exists( 'ActionScheduler_Versions' ) && class_exists( 'ActionScheduler' ) ) {
    $action_scheduler_version = ActionScheduler_Versions::instance()->latest_version();
    $action_scheduler_path    = ActionScheduler::plugin_path( '' ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
}

print '<table class="woo-product-feed-pro-table">';
print '<tr><td><strong>System check</strong></td><td><strong>Status</strong></td></tr>';
echo '<tr><td>Action Scheduler</td><td>';
if ( ! is_null( $action_scheduler_version ) ) {
    echo '<span class="dashicons dashicons-yes" style="line-height: 16px;"></span> ' . esc_html( $action_scheduler_version ) . '<br/><code class="private">' . esc_html( $action_scheduler_path ) . '</code>';
} else {
    echo '<span class="dashicons dashicons-warning" style="line-height: 16px;"></span> ' . esc_html__( 'Unable to detect the Action Scheduler package.', 'woo-product-feed-pro' );
}
echo '</td></tr>';
echo "<tr><td>PHP-version</td><td>($versions[PHP])</td></tr>";
echo "<tr><td>Product feed directory writable</td><td>$directory_perm</td></tr>";
echo "<tr><td>Product feed XML directory writable</td><td>$directory_perm_xml</td></tr>";
echo "<tr><td>Product feed CSV directory writable</td><td>$directory_perm_csv</td></tr>";
echo "<tr><td>Product feed TXT directory writable</td><td>$directory_perm_txt</td></tr>";
echo "<tr><td>Product feed TSV directory writable</td><td>$directory_perm_tsv</td></tr>";
echo "<tr><td>Product feed LOGS directory writable</td><td>$directory_perm_logs</td></tr>";
print '</table>';

// Product count breakdown: every part of the feed-eligible total on its own row.
$product_rows = array(
    array(
        'label' => __( 'Simple and other products', 'woo-product-feed-pro' ),
        'value' => $product_breakdown['non_variable'],
        'tip'   => __( 'Simple, external, grouped and other non-variable products. Each one is counted toward the total directly.', 'woo-product-feed-pro' ),
    ),
    array(
        'label' => __( 'Variable products (parent)', 'woo-product-feed-pro' ),
        'value' => $product_breakdown['variable'],
        'tip'   => __( 'Variable products do not get their own row in most feed channels. Only their variations do, so they are not part of the total.', 'woo-product-feed-pro' ),
    ),
    array(
        'label' => __( 'Variations, published', 'woo-product-feed-pro' ),
        'value' => $product_breakdown['variations'],
    ),
    array(
        'label'  => __( 'Parent published (eligible)', 'woo-product-feed-pro' ),
        'value'  => $product_breakdown['variations_eligible'],
        'tip'    => __( 'These are the variations that can appear in feeds.', 'woo-product-feed-pro' ),
        'nested' => true,
    ),
    array(
        'label'  => __( 'Parent not published', 'woo-product-feed-pro' ),
        'value'  => $product_breakdown['variations_orphaned'],
        'tip'    => __( 'A variation cannot appear in any feed until its parent product is published.', 'woo-product-feed-pro' ),
        'nested' => true,
        'warn'   => $product_breakdown['variations_orphaned'] > 0,
    ),
);

echo '<table class="woo-product-feed-pro-table adt-product-count-breakdown">';
echo '<tr><td><strong>' . esc_html__( 'Products', 'woo-product-feed-pro' ) . '</strong></td><td><strong>' . esc_html__( 'Count', 'woo-product-feed-pro' ) . '</strong></td></tr>';
foreach ( $product_rows as $product_row ) {
    echo '<tr><td' . ( ! empty( $product_row['nested'] ) ? ' style="padding-left: 24px;"' : '' ) . '>';
    echo ! empty( $product_row['nested'] ) ? '&#8627; ' : '';
    echo esc_html( $product_row['label'] );
    if ( ! empty( $product_row['tip'] ) ) {
        echo ' ' . wc_help_tip( $product_row['tip'] );
    }
    echo '</td><td>' . esc_html( number_format_i18n( $product_row['value'] ) );
    if ( ! empty( $product_row['warn'] ) ) {
        echo ' <span class="dashicons dashicons-warning" style="line-height: 16px; color: #dba617;" title="' . esc_attr__( 'These variations cannot appear in any feed.', 'woo-product-feed-pro' ) . '"></span>';
    }
    echo '</td></tr>';
}
echo '<tr><td><strong>' . esc_html__( 'Total eligible for feeds', 'woo-product-feed-pro' ) . '</strong></td><td><strong>' . esc_html( number_format_i18n( $product_breakdown['total_eligible'] ) ) . '</strong> ';
printf(
    /* translators: 1: simple and other products count, 2: eligible variations count. */
    esc_html__( '= %1$s simple and other + %2$s variations', 'woo-product-feed-pro' ),
    esc_html( number_format_i18n( $product_breakdown['non_variable'] ) ),
    esc_html( number_format_i18n( $product_breakdown['variations_eligible'] ) )
);
echo '</td></tr>';
echo '</table>';

// Display the debugging information.
$notifications_obj  = new \WooSEA_Get_Admin_Notifications();
$debug_info_content = $notifications_obj->woosea_debug_informations( $versions, $product_numbers, $order_rows );
$debug_info_title   = __( 'System Report', 'woo-product-feed-pro' );

print '<div class="woo-product-feed-pro-debug-info">';
print '<button class="button copy-product-feed-pro-debug-info" type="button" data-clipboard-target="#woo-product-feed-pro-debug-info">' . esc_html__( 'Copy to clipboard', 'woo-product-feed-pro' ) . '</button>';
print '<button class="button download-product-feed-pro-debug-info" type="button" data-download-target="#woo-product-feed-pro-debug-info" data-filename-prefix="pfp-debug-log">' . esc_html__( 'Download log', 'woo-product-feed-pro' ) . '</button>';
echo "<h3>{$debug_info_title}</h3>";
print '<p>' . __( 'Copy the below text and paste to the support team when requested to help us debug any systems issues with your feeds.', 'woo-product-feed-pro' ) . '</p>';
// The report holds feed settings and product data, so it is written as text.
echo '<pre id="woo-product-feed-pro-debug-info">' . esc_html( $debug_info_content ) . '</pre>';
print '</div>';
