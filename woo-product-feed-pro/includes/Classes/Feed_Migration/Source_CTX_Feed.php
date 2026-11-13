<?php
/**
 * Author: Rymera Web Co.
 *
 * @package AdTribes\PFP\Classes\Feed_Migration
 */

namespace AdTribes\PFP\Classes\Feed_Migration;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the feeds of the CTX Feed plugin by WebAppick.
 *
 * CTX Feed keeps each feed in a `wf_feed_{slug}` option. The value is a serialized
 * array whose `feedrules` key holds the feed settings. Older feeds have only a
 * `wf_config{slug}` option that holds the bare `feedrules` array.
 *
 * @since 13.6.0
 */
class Source_CTX_Feed extends Abstract_Source {

    /**
     * CTX Feed channel codes and the matching Product Feed Pro channel names.
     *
     * @since 13.6.0
     */
    const CHANNELS = array(
        'custom'                 => 'Custom Feed',
        'google'                 => 'Google Shopping',
        'adwords'                => 'Google Shopping',
        'google_shopping_action' => 'Google Shopping',
        'google_local'           => 'Google Local Products',
        'adwords_local_product'  => 'Google Local Products',
        'google_local_inventory' => 'Google Local Products Inventory',
        'googlereview'           => 'Google Product Review',
        'google_promotions'      => 'Google Merchant Promotions Feed',
        'google_dynamic_ads'     => 'Google Remarketing - DRM',
        'facebook'               => 'Meta / Facebook Catalog Feed / Instagram',
        'pinterest'              => 'Pinterest',
        'pinterest_rss'          => 'Pinterest RSS Board',
        'bing'                   => 'Bing Shopping',
        'snapchat'               => 'Snapchat Product Catalog',
        'tiktok'                 => 'TikTok Product Catalog',
        'chatgpt'                => 'OpenAI Product Feed',
        'x'                      => 'Twitter',
    );

    /**
     * CTX Feed product fields and the matching Product Feed Pro field keys.
     *
     * @since 13.6.0
     */
    const FIELDS = array(
        'id'                        => 'id',
        'title'                     => 'title',
        'parent_title'              => 'mother_title',
        'description'               => 'description',
        'description_with_html'     => 'raw_description',
        'parent_description'        => 'mother_description',
        'short_description'         => 'short_description',
        'sku'                       => 'sku',
        'sku_id'                    => 'sku_id',
        'parent_sku'                => 'parent_sku',
        'link'                      => 'link',
        'url'                       => 'link',
        'canonical_link'            => 'link',
        'add_to_cart_link'          => 'add_to_cart_link',
        'availability'              => 'availability',
        'stock_status'              => 'stock_status',
        'stock_quantity'            => 'quantity',
        'quantity'                  => 'quantity',
        'weight'                    => 'weight',
        'length'                    => 'length',
        'width'                     => 'width',
        'height'                    => 'height',
        'condition'                 => 'condition',
        'visibility'                => 'visibility',
        'featured_status'           => 'featured',
        'date_created'              => 'product_creation_date',
        'price'                     => 'regular_price',
        'regular_price'             => 'regular_price',
        'current_price'             => 'price',
        'sale_price'                => 'sale_price',
        'price_with_tax'            => 'regular_price_forced',
        'regular_price_with_tax'    => 'regular_price_forced',
        'current_price_with_tax'    => 'price_forced',
        'sale_price_with_tax'       => 'sale_price_forced',
        'price_excluding_tax'       => 'net_price',
        'sale_price_sdate'          => 'sale_price_start_date',
        'sale_price_edate'          => 'sale_price_end_date',
        'sale_price_effective_date' => 'sale_price_effective_date',
        'currency'                  => 'currency',
        'product_type'              => 'category_path',
        'product_full_cat'          => 'category_path',
        'categories'                => 'categories',
        'primary_category'          => 'one_category',
        'item_group_id'             => 'item_group_id',
        'shipping'                  => 'shipping',
        'shipping_label'            => 'shipping_label',
        'tax_class'                 => 'tax_class',
        'tax_status'                => 'tax_status',
        'image'                     => 'image',
        'feature_image'             => 'feature_image',
        'images'                    => 'all_images',
        'rating_total'              => 'rating_total',
        'rating_average'            => 'rating_average',
        'total_sold'                => 'total_product_orders',
        'wc_brand'                  => 'product_brand',
        'product_brand'             => 'product_brand',
    );

    /**
     * CTX Feed filter operators and the matching Product Feed Pro conditions.
     *
     * @since 13.6.0
     */
    const CONDITIONS = array(
        '=='        => 'equals',
        '!='        => 'not_equals',
        '>='        => 'greater_than_or_equal',
        '>'         => 'greater_than',
        '<='        => 'less_than_or_equal',
        '<'         => 'less_than',
        'contains'  => 'contains',
        'nContains' => 'not_contains',
    );

    /**
     * {@inheritDoc}
     */
    public function get_id() {
        return 'ctx_feed';
    }

    /**
     * {@inheritDoc}
     */
    public function get_label() {
        return 'CTX Feed';
    }

    /**
     * {@inheritDoc}
     */
    protected function get_plugin_basenames() {
        return array(
            'webappick-product-feed-for-woocommerce/woo-feed.php',
            'webappick-product-feed-for-woocommerce-pro/webappick-product-feed-for-woocommerce-pro.php',
        );
    }

    /**
     * {@inheritDoc}
     */
    public function get_feeds() {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $names = $wpdb->get_col(
            $wpdb->prepare(
                "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s AND option_name != %s ORDER BY option_id ASC",
                $wpdb->esc_like( 'wf_feed_' ) . '%',
                'wf_feed_version'
            )
        );

        $feeds = array();
        foreach ( $names as $name ) {
            $slug  = substr( $name, strlen( 'wf_feed_' ) );
            $rules = $this->get_feed_rules( $slug );
            if ( null === $rules ) {
                continue;
            }

            $feeds[] = array(
                'id'    => $slug,
                'title' => ! empty( $rules['filename'] ) ? (string) $rules['filename'] : $slug,
            );
        }

        return $feeds;
    }

    /**
     * Count the feeds without reading their settings.
     *
     * @since 13.6.0
     * @return int
     */
    public function count_feeds() {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        return (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s AND option_name != %s",
                $wpdb->esc_like( 'wf_feed_' ) . '%',
                'wf_feed_version'
            )
        );
    }

    /**
     * Get the `feedrules` array of a feed.
     *
     * @since 13.6.0
     *
     * @param string $slug The feed slug.
     * @return array|null
     */
    private function get_feed_rules( $slug ) {
        $data = $this->unserialize( get_option( 'wf_feed_' . $slug ) );
        if ( ! is_array( $data ) ) {
            $data = $this->unserialize( get_option( 'wf_config' . $slug ) );
        }

        if ( ! is_array( $data ) ) {
            return null;
        }

        $rules = isset( $data['feedrules'] ) ? $this->unserialize( $data['feedrules'] ) : $data;
        if ( ! is_array( $rules ) || ! isset( $rules['provider'] ) ) {
            return null;
        }

        $rules['_status'] = isset( $data['status'] ) ? (int) $data['status'] : 1;

        return $rules;
    }

    /**
     * Unserialize a value that may be serialized more than once, without objects.
     *
     * @since 13.6.0
     *
     * @param mixed $value The value.
     * @return mixed
     */
    private function unserialize( $value ) {
        for ( $i = 0; $i < 2; $i++ ) {
            if ( ! is_string( $value ) || ! is_serialized( $value ) ) {
                break;
            }
            $value = @unserialize( trim( $value ), array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize
        }

        return $value;
    }

    /**
     * Build the Product Feed Pro data for one source feed.
     *
     * @since 13.6.0
     *
     * @param string $feed_id The source feed ID.
     * @return array|null See `Abstract_Source::build_feed()`.
     */
    public function build_feed( $feed_id ) {
        $rules = $this->get_feed_rules( sanitize_title( $feed_id ) );
        if ( null === $rules ) {
            return null;
        }

        $warnings = array();
        $provider = (string) $rules['provider'];
        $channel  = $this->resolve_channel( self::CHANNELS[ $provider ] ?? '', $provider, $warnings );

        $file_format = $this->get_file_format( $rules, $warnings );
        $statuses    = isset( $rules['post_status'] ) ? array_filter( (array) $rules['post_status'] ) : array();

        $this->warn_unsupported_settings(
            array(
                __( 'Post status', 'woo-product-feed-pro' )             => ! empty( $statuses ) && array( 'publish' ) !== array_values( $statuses ),
                __( 'Product visibility', 'woo-product-feed-pro' )      => ! empty( $rules['product_visibility'] ),
                __( 'Out of stock visibility', 'woo-product-feed-pro' ) => ! empty( $rules['outofstock_visibility'] ),
            ),
            $warnings
        );

        return array(
            'title'            => ! empty( $rules['filename'] ) ? (string) $rules['filename'] : (string) $feed_id,
            'source_channel'   => $provider,
            'channel_hash'     => $channel['channel_hash'],
            'country'          => $this->resolve_country( isset( $rules['feed_country'] ) ? (string) $rules['feed_country'] : '', $warnings ),
            'file_format'      => $file_format,
            'delimiter'        => 'csv' === $file_format ? $this->normalize_delimiter( isset( $rules['delimiter'] ) ? (string) $rules['delimiter'] : '', $warnings ) : '',
            'refresh_interval' => $this->get_refresh_interval( $rules, $warnings ),
            'attributes'       => $this->get_attributes( $rules, $channel, $warnings ),
            'feed_filters'     => $this->get_feed_filters( $rules, $warnings ),
            'variations'       => $this->get_variations( $rules, $warnings ),
            'warnings'         => $warnings,
        );
    }

    /**
     * Get the variation settings.
     *
     * @since 13.6.0
     *
     * @param array $rules    The feed rules.
     * @param array $warnings Warnings list, passed by reference.
     * @return array The `include_product_variations`, `only_include_default_product_variation`
     *               and `only_include_lowest_product_variation` props.
     */
    private function get_variations( $rules, &$warnings ) {
        $mode = isset( $rules['is_variations'] ) && '' !== $rules['is_variations'] ? (string) $rules['is_variations'] : 'y';

        if ( in_array( $mode, array( 'both', 'expensive', 'first', 'last' ), true ) ) {
            $warnings[] = sprintf(
                /* translators: %s: variation setting in the other plugin. */
                __( 'The variation setting "%s" has no equivalent. The feed includes all variations.', 'woo-product-feed-pro' ),
                $mode
            );
        }

        return $this->variation_props( 'n' !== $mode, 'default' === $mode, 'cheap' === $mode );
    }

    /**
     * Get the file format.
     *
     * @since 13.6.0
     *
     * @param array $rules    The feed rules.
     * @param array $warnings Warnings list, passed by reference.
     * @return string
     */
    private function get_file_format( $rules, &$warnings ) {
        $format = isset( $rules['feedType'] ) ? strtolower( (string) $rules['feedType'] ) : 'xml';

        return $this->resolve_file_format(
            $format,
            array(
                'xml' => 'xml',
                'csv' => 'csv',
                'tsv' => 'tsv',
                'txt' => 'txt',
            ),
            array(
                'json' => 'jsonl',
                'xls'  => 'csv',
                'xlsx' => 'csv',
            ),
            $warnings
        );
    }

    /**
     * Get the refresh interval.
     *
     * CTX Feed stores the interval in hours in `cron`, or in seconds in `update_interval`.
     * A feed with auto update off has no refresh interval.
     *
     * @since 13.6.0
     *
     * @param array $rules    The feed rules.
     * @param array $warnings Warnings list, passed by reference.
     * @return string
     */
    private function get_refresh_interval( $rules, &$warnings ) {
        if ( 1 !== $rules['_status'] ) {
            return '';
        }

        if ( ! empty( $rules['update_interval'] ) ) {
            $hours = (int) $rules['update_interval'] / HOUR_IN_SECONDS;
        } else {
            $hours = ! empty( $rules['cron'] ) ? (int) $rules['cron'] : 24;
        }

        return $this->refresh_interval_from_hours( $hours, $warnings );
    }

    /**
     * Convert the field mapping rows.
     *
     * @since 13.6.0
     *
     * @param array $rules    The feed rules.
     * @param array $channel  The Product Feed Pro channel.
     * @param array $warnings Warnings list, passed by reference.
     * @return array Legacy attribute rows.
     */
    private function get_attributes( $rules, $channel, &$warnings ) {
        $attributes = array();
        $names      = isset( $rules['mattributes'] ) ? (array) $rules['mattributes'] : array();

        foreach ( $names as $index => $name ) {
            $name = trim( (string) $name );
            if ( '' === $name ) {
                continue;
            }

            $feed_name = $this->resolve_feed_name( $name, $channel );
            $type      = isset( $rules['type'][ $index ] ) ? (string) $rules['type'][ $index ] : 'attribute';
            $prefix    = isset( $rules['prefix'][ $index ] ) ? (string) $rules['prefix'][ $index ] : '';
            $suffix    = isset( $rules['suffix'][ $index ] ) ? (string) $rules['suffix'][ $index ] : '';

            if ( in_array( $type, array( 'pattern', 'text' ), true ) ) {
                $value        = isset( $rules['default'][ $index ] ) ? (string) $rules['default'][ $index ] : '';
                $attributes[] = $this->attribute_row( $feed_name, $value, true, $prefix, $suffix );
                continue;
            }

            $source = isset( $rules['attributes'][ $index ] ) ? (string) $rules['attributes'][ $index ] : '';
            $field  = $this->map_field( $source );

            if ( '' === $field ) {
                $this->warn_unmapped_attribute( $name, $source, $warnings );
            }

            $output_types = isset( $rules['output_type'][ $index ] ) ? array_diff( (array) $rules['output_type'][ $index ], array( '', '1' ) ) : array();
            if ( ! empty( $output_types ) || ! empty( $rules['limit'][ $index ] ) ) {
                $warnings[] = sprintf(
                    /* translators: %s: attribute name in the feed. */
                    __( 'Attribute "%s": the output type and command settings are not imported. Add a rule for them after the import.', 'woo-product-feed-pro' ),
                    $name
                );
            }

            $attributes[] = $this->attribute_row( $feed_name, $field, false, $prefix, $suffix );
        }

        return $attributes;
    }

    /**
     * Map a CTX Feed product field to a Product Feed Pro field key.
     *
     * @since 13.6.0
     *
     * @param string $source The CTX Feed field.
     * @return string The Product Feed Pro field key, or an empty string when there is no equivalent.
     */
    private function map_field( $source ) {
        if ( isset( self::FIELDS[ $source ] ) ) {
            return self::FIELDS[ $source ];
        }

        if ( preg_match( '/^image_(\d+)$/', $source, $matches ) && (int) $matches[1] <= 10 ) {
            return $source;
        }

        // Product attribute: a global attribute is a taxonomy, a local attribute is not.
        if ( 0 === strpos( $source, 'wf_attr_' ) ) {
            $attribute = substr( $source, strlen( 'wf_attr_' ) );
            return taxonomy_exists( $attribute ) ? $attribute : 'custom_attributes_' . $attribute;
        }

        if ( 0 === strpos( $source, 'wf_taxo_' ) ) {
            return substr( $source, strlen( 'wf_taxo_' ) );
        }

        if ( 0 === strpos( $source, 'wf_cattr_' ) ) {
            return 'custom_attributes_' . substr( $source, strlen( 'wf_cattr_' ) );
        }

        return '';
    }

    /**
     * Convert the product filters.
     *
     * @since 13.6.0
     *
     * @param array $rules    The feed rules.
     * @param array $warnings Warnings list, passed by reference.
     * @return array The `feed_filters` value.
     */
    private function get_feed_filters( $rules, &$warnings ) {
        $include = array();
        $exclude = array();
        $mode    = isset( $rules['filter_mode'] ) ? (array) $rules['filter_mode'] : array();

        // Simple "exclude products" switches.
        $switches = array(
            'is_outOfStock'       => array( 'stock_status', 'equals', 'outofstock' ),
            'is_backorder'        => array( 'stock_status', 'equals', 'onbackorder' ),
            'is_emptyDescription' => array( 'description', 'is_empty', '' ),
            'is_emptyImage'       => array( 'image', 'is_empty', '' ),
            'is_emptyPrice'       => array( 'price', 'is_empty', '' ),
        );
        foreach ( $switches as $key => $filter ) {
            if ( ! empty( $rules[ $key ] ) && 'n' !== $rules[ $key ] ) {
                $exclude[] = $this->filter_field( ...$filter );
            }
        }

        // Category and product scope.
        $scopes = array(
            'categories'  => 'categories',
            'product_ids' => 'id',
        );
        foreach ( $scopes as $key => $attribute ) {
            $values = isset( $rules[ $key ] ) ? array_filter( array_map( 'strval', (array) $rules[ $key ] ) ) : array();
            if ( empty( $values ) ) {
                continue;
            }

            // A product limit also matches the variations of each product.
            $fields = array();
            foreach ( $values as $value ) {
                $fields = array_merge( $fields, 'id' === $attribute ? $this->product_id_fields( $value ) : array( $this->filter_field( $attribute, 'equals', $value ) ) );
            }

            if ( isset( $mode[ $key ] ) && 'exclude' === $mode[ $key ] ) {
                $exclude = array_merge( $exclude, $fields );
                continue;
            }

            // Products in any of the listed values. The OR list must come first so that
            // the AND conditions below apply to all of it, so only one list fits.
            if ( ! empty( $include ) ) {
                $warnings[] = __( 'The feed limits products by both category and product. Only the category limit is imported.', 'woo-product-feed-pro' );
                continue;
            }

            foreach ( $fields as $field ) {
                $include[] = array(
                    'logic' => 'or',
                    'field' => $field,
                );
            }
        }

        // Advanced filter rows. CTX Feed reads them from left to right, like Product Feed Pro.
        // Each row has its own AND/OR (`concatType`), and `filterType` is the default.
        // The category or product limit above always joins them with AND.
        $default     = isset( $rules['filterType'] ) && '1' === (string) $rules['filterType'] ? 'or' : 'and';
        $joins       = isset( $rules['concatType'] ) ? (array) $rules['concatType'] : array();
        $scope_count = count( $include );
        $rows        = isset( $rules['fattribute'] ) ? array_filter( (array) $rules['fattribute'] ) : array();
        $warned      = false;

        foreach ( $rows as $index => $source ) {
            $logic = $default;
            if ( isset( $joins[ $index ] ) && '' !== (string) $joins[ $index ] ) {
                $logic = 'OR' === strtoupper( (string) $joins[ $index ] ) ? 'or' : 'and';
            }

            $operator  = isset( $rules['condition'][ $index ] ) ? (string) $rules['condition'][ $index ] : '';
            $field     = $this->map_field( (string) $source );
            $condition = self::CONDITIONS[ $operator ] ?? '';

            if ( '' === $field || '' === $condition ) {
                $this->warn_unmapped_filter( $source, $operator, $warnings );
                continue;
            }

            $logic = count( $include ) === $scope_count ? 'and' : $logic;
            if ( $scope_count && 'or' === $logic && ! $warned ) {
                $warned     = true;
                $warnings[] = __( 'The feed joins its filters with OR and also limits products by category or product. Check the filter logic after the import.', 'woo-product-feed-pro' );
            }

            $include[] = array(
                'logic' => $logic,
                'field' => $this->filter_field( $field, $condition, isset( $rules['filterCompare'][ $index ] ) ? (string) $rules['filterCompare'][ $index ] : '' ),
            );
        }

        return $this->build_feed_filters( array( $include ), $exclude );
    }
}
