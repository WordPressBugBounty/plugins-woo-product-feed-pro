<?php
/**
 * Author: Rymera Web Co.
 *
 * @package AdTribes\PFP\Classes\Feed_Migration
 */

namespace AdTribes\PFP\Classes\Feed_Migration;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the feeds of the Product Feed Manager plugin by RexTheme (RexFeed).
 *
 * RexFeed keeps each feed as a `product-feed` post. The settings are post meta
 * named `_rex_feed_{name}`. Older versions used `rex_feed_{name}`. The categories,
 * tags and brands a feed is limited to are terms on the feed post itself.
 *
 * @since 13.6.0
 */
class Source_Rex_Feed extends Abstract_Source {

    /**
     * The RexFeed post type.
     *
     * @since 13.6.0
     */
    const POST_TYPE = 'product-feed';

    /**
     * The most include groups one imported filter can have.
     *
     * @since 13.6.0
     */
    const MAX_FILTER_GROUPS = 50;

    /**
     * RexFeed merchant codes and the matching Product Feed Pro channel names.
     *
     * @since 13.6.0
     */
    const CHANNELS = array(
        'custom'                          => 'Custom Feed',
        'google'                          => 'Google Shopping',
        'google_shopping_actions'         => 'Google Shopping',
        'google_local_products'           => 'Google Local Products',
        'google_local_products_inventory' => 'Google Local Products Inventory',
        'google_local_inventory_ads'      => 'Google Local Products Inventory',
        'google_merchant_promotion'       => 'Google Merchant Promotions Feed',
        'google_dsa'                      => 'Google - DSA',
        'google_review'                   => 'Google Product Review',
        'drm'                             => 'Google Remarketing - DRM',
        'facebook'                        => 'Meta / Facebook Catalog Feed / Instagram',
        'instagram'                       => 'Meta / Facebook Catalog Feed / Instagram',
        'whatsapp'                        => 'Meta / Facebook Catalog Feed / Instagram',
        'openai'                          => 'OpenAI Product Feed',
        'tiktok'                          => 'TikTok Product Catalog',
        'twitter'                         => 'Twitter',
        'pinterest'                       => 'Pinterest',
        'snapchat'                        => 'Snapchat Product Catalog',
        'bing'                            => 'Bing Shopping',
        'vivino'                          => 'Vivino',
    );

    /**
     * RexFeed product fields and the matching Product Feed Pro field keys.
     *
     * @since 13.6.0
     */
    const FIELDS = array(
        'id'                        => 'id',
        'title'                     => 'title',
        'description'               => 'description',
        'parent_desc'               => 'mother_description',
        'short_description'         => 'short_description',
        'product_cats'              => 'categories',
        'product_cats_path'         => 'category_path',
        'product_cats_path_pipe'    => 'category_path',
        'woo_product_brand'         => 'product_brand',
        'link'                      => 'link',
        'cart_link'                 => 'cart_link',
        'condition'                 => 'condition',
        'item_group_id'             => 'item_group_id',
        'sku'                       => 'sku',
        'parent_sku'                => 'parent_sku',
        'availability'              => 'availability',
        'availability_underscore'   => 'availability',
        'quantity'                  => 'quantity',
        'weight'                    => 'weight',
        'width'                     => 'width',
        'height'                    => 'height',
        'length'                    => 'length',
        'rating_total'              => 'rating_total',
        'rating_average'            => 'rating_average',
        'product_type'              => 'product_type',
        'is_featured'               => 'featured',
        'price'                     => 'regular_price',
        'current_price'             => 'price',
        'sale_price'                => 'sale_price',
        'price_with_tax'            => 'regular_price_forced',
        'current_price_with_tax'    => 'price_forced',
        'sale_price_with_tax'       => 'sale_price_forced',
        'price_excl_tax'            => 'net_regular_price',
        'current_price_excl_tax'    => 'net_price',
        'sale_price_excl_tax'       => 'net_sale_price',
        'main_image'                => 'image',
        'featured_image'            => 'image',
        'all_image'                 => 'all_images',
        'shipping'                  => 'shipping',
        'tax_class'                 => 'tax_class',
        'tax_status'                => 'tax_status',
        'total_sales'               => 'total_product_orders',
        'post_publish_date'         => 'product_creation_date',
        'sale_price_dates_from'     => 'sale_price_start_date',
        'sale_price_dates_to'       => 'sale_price_end_date',
        'sale_price_effective_date' => 'sale_price_effective_date',
        'visibility'                => 'visibility',
    );

    /**
     * RexFeed filter fields that differ from the attribute fields above.
     *
     * @since 13.6.0
     */
    const FILTER_FIELDS = array(
        'availability'  => 'stock_status',
        'regular_price' => 'regular_price',
    );

    /**
     * RexFeed filter conditions, the matching Product Feed Pro conditions, and their opposites.
     *
     * @since 13.6.0
     */
    const CONDITIONS = array(
        'contain'            => array( 'contains', 'not_contains' ),
        'dn_contain'         => array( 'not_contains', 'contains' ),
        'equal_to'           => array( 'equals', 'not_equals' ),
        'nequal_to'          => array( 'not_equals', 'equals' ),
        'greater_than'       => array( 'greater_than', 'less_than_or_equal' ),
        'greater_than_equal' => array( 'greater_than_or_equal', 'less_than' ),
        'less_than'          => array( 'less_than', 'greater_than_or_equal' ),
        'less_than_equal'    => array( 'less_than_or_equal', 'greater_than' ),
        'is_empty'           => array( 'is_empty', 'is_not_empty' ),
        'is_not_empty'       => array( 'is_not_empty', 'is_empty' ),
    );

    /**
     * {@inheritDoc}
     */
    public function get_id() {
        return 'rex_feed';
    }

    /**
     * {@inheritDoc}
     */
    public function get_label() {
        return 'Product Feed Manager by RexTheme';
    }

    /**
     * {@inheritDoc}
     */
    protected function get_plugin_basenames() {
        return array(
            'best-woocommerce-feed/rex-product-feed.php',
            'best-woocommerce-feed-pro/rex-product-feed-pro.php',
        );
    }

    /**
     * {@inheritDoc}
     */
    public function get_feeds() {
        // The post type is not registered when RexFeed is inactive, so query the table directly.
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT ID, post_title FROM {$wpdb->posts} WHERE post_type = %s AND post_status IN ( 'publish', 'draft', 'private', 'future', 'pending' ) ORDER BY ID ASC",
                self::POST_TYPE
            )
        );

        $feeds = array();
        foreach ( $rows as $row ) {
            $feeds[] = array(
                'id'    => (string) $row->ID,
                'title' => '' !== $row->post_title ? $row->post_title : '#' . $row->ID,
            );
        }

        return $feeds;
    }

    /**
     * Get a feed setting, with the fallback to the legacy meta key.
     *
     * @since 13.6.0
     *
     * @param int    $post_id The feed post ID.
     * @param string $name    The setting name without the prefix.
     * @return mixed
     */
    private function get_meta( $post_id, $name ) {
        $value = get_post_meta( $post_id, '_rex_feed_' . $name, true );
        if ( '' === $value || false === $value ) {
            $value = get_post_meta( $post_id, 'rex_feed_' . $name, true );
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
        $post = get_post( absint( $feed_id ) );
        if ( ! $post || self::POST_TYPE !== $post->post_type ) {
            return null;
        }

        $warnings    = array();
        $merchant    = (string) $this->get_meta( $post->ID, 'merchant' );
        $channel     = $this->resolve_channel( self::CHANNELS[ $merchant ] ?? '', $merchant, $warnings );
        $file_format = $this->get_file_format( (string) $this->get_meta( $post->ID, 'feed_format' ), $warnings );

        $settings = array(
            'hidden_products'         => __( 'Exclude hidden products', 'woo-product-feed-pro' ),
            'exclude_simple_products' => __( 'Exclude simple products', 'woo-product-feed-pro' ),
            'variable_product'        => __( 'Include variable parent products', 'woo-product-feed-pro' ),
            'parent_product'          => __( 'Include grouped products', 'woo-product-feed-pro' ),
            'highest_variation'       => __( 'Include highest priced variation', 'woo-product-feed-pro' ),
            'first_variation'         => __( 'Include first variation', 'woo-product-feed-pro' ),
            'last_variation'          => __( 'Include last variation', 'woo-product-feed-pro' ),
            'skip_product'            => __( 'Skip products with empty values', 'woo-product-feed-pro' ),
            'skip_row'                => __( 'Skip attributes with empty values', 'woo-product-feed-pro' ),
        );
        $enabled  = array();
        foreach ( $settings as $key => $label ) {
            $enabled[ $label ] = 'yes' === $this->get_meta( $post->ID, $key );
        }
        $this->warn_unsupported_settings( $enabled, $warnings );

        return array(
            'title'            => '' !== $post->post_title ? $post->post_title : '#' . $post->ID,
            'source_channel'   => $merchant,
            'channel_hash'     => $channel['channel_hash'],
            'country'          => $this->resolve_country( (string) $this->get_meta( $post->ID, 'feed_country' ), $warnings ),
            'file_format'      => $file_format,
            'delimiter'        => 'csv' === $file_format ? $this->normalize_delimiter( (string) $this->get_meta( $post->ID, 'separator' ), $warnings ) : '',
            'refresh_interval' => $this->get_refresh_interval( $post->ID, $warnings ),
            'attributes'       => $this->get_attributes( $post->ID, $channel, $warnings ),
            'feed_filters'     => $this->get_feed_filters( $post->ID, $warnings ),
            'variations'       => $this->variation_props(
                'no' !== $this->get_meta( $post->ID, 'variations' ),
                'yes' === $this->get_meta( $post->ID, 'default_variation' ),
                'yes' === $this->get_meta( $post->ID, 'cheapest_variation' )
            ),
            'warnings'         => $warnings,
        );
    }

    /**
     * Get the file format.
     *
     * @since 13.6.0
     *
     * @param string $format   The RexFeed file format.
     * @param array  $warnings Warnings list, passed by reference.
     * @return string
     */
    private function get_file_format( $format, &$warnings ) {
        return $this->resolve_file_format(
            '' === $format ? 'xml' : strtolower( $format ),
            array(
                'xml'  => 'xml',
                'csv'  => 'csv',
                'tsv'  => 'tsv',
                'text' => 'txt',
            ),
            array( 'json' => 'jsonl' ),
            $warnings
        );
    }

    /**
     * Get the refresh interval.
     *
     * The "custom" schedule runs once a day at a set hour, so it maps to daily.
     *
     * @since 13.6.0
     *
     * @param int   $post_id  The feed post ID.
     * @param array $warnings Warnings list, passed by reference.
     * @return string
     */
    private function get_refresh_interval( $post_id, &$warnings ) {
        $hours = array(
            'hourly' => 1,
            'daily'  => 24,
            'custom' => 24,
            'weekly' => 168,
        );

        $schedule = (string) $this->get_meta( $post_id, 'schedule' );

        return $this->refresh_interval_from_hours( $hours[ $schedule ] ?? 0, $warnings );
    }

    /**
     * Convert the field mapping rows.
     *
     * @since 13.6.0
     *
     * @param int   $post_id  The feed post ID.
     * @param array $channel  The Product Feed Pro channel.
     * @param array $warnings Warnings list, passed by reference.
     * @return array Legacy attribute rows.
     */
    private function get_attributes( $post_id, $channel, &$warnings ) {
        $attributes = array();
        $rows       = $this->get_meta( $post_id, 'feed_config' );

        foreach ( is_array( $rows ) ? $rows : array() as $row ) {
            if ( ! is_array( $row ) ) {
                continue;
            }

            $name = ! empty( $row['attr'] ) ? (string) $row['attr'] : ( isset( $row['cust_attr'] ) ? (string) $row['cust_attr'] : '' );
            $name = trim( $name );
            if ( '' === $name ) {
                continue;
            }

            $feed_name = $this->resolve_feed_name( $name, $channel );
            $prefix    = isset( $row['prefix'] ) ? (string) $row['prefix'] : '';
            $suffix    = isset( $row['suffix'] ) ? (string) $row['suffix'] : '';

            if ( isset( $row['type'] ) && 'static' === $row['type'] ) {
                $attributes[] = $this->attribute_row( $feed_name, isset( $row['st_value'] ) ? (string) $row['st_value'] : '', true, $prefix, $suffix );
                continue;
            }

            $source = isset( $row['meta_key'] ) ? (string) $row['meta_key'] : '';
            $field  = $this->map_field( $source );

            if ( '' === $field ) {
                $this->warn_unmapped_attribute( $name, $source, $warnings );
            }

            $escapes = isset( $row['escape'] ) ? array_diff( (array) $row['escape'], array( '', 'default' ) ) : array();
            if ( ! empty( $escapes ) || ! empty( $row['limit'] ) ) {
                $warnings[] = sprintf(
                    /* translators: %s: attribute name in the feed. */
                    __( 'Attribute "%s": the output sanitization and character limit settings are not imported. Add a rule for them after the import.', 'woo-product-feed-pro' ),
                    $name
                );
            }

            $attributes[] = $this->attribute_row( $feed_name, $field, false, $prefix, $suffix );
        }

        return $attributes;
    }

    /**
     * Map a RexFeed product field to a Product Feed Pro field key.
     *
     * @since 13.6.0
     *
     * @param string $source    The RexFeed field.
     * @param bool   $is_filter Whether the field is used in a filter row.
     * @return string The Product Feed Pro field key, or an empty string when there is no equivalent.
     */
    private function map_field( $source, $is_filter = false ) {
        $fields = $is_filter ? array_merge( self::FIELDS, self::FILTER_FIELDS ) : self::FIELDS;
        if ( isset( $fields[ $source ] ) ) {
            return $fields[ $source ];
        }

        if ( preg_match( '/^additional_image_(\d+)$/', $source, $matches ) && (int) $matches[1] <= 10 ) {
            return 'image_' . $matches[1];
        }

        // RexFeed and Product Feed Pro use the same prefix for post meta and local attributes.
        if ( 0 === strpos( $source, 'custom_attributes_' ) ) {
            return $source;
        }

        if ( 0 === strpos( $source, 'bwf_attr_' ) ) {
            $source = substr( $source, strlen( 'bwf_attr_' ) );
        }

        // Global product attributes and other product taxonomies.
        if ( '' !== $source && taxonomy_exists( $source ) && ! in_array( $source, array( 'product_cat', 'product_tag', 'product_type', 'product_visibility', 'product_shipping_class' ), true ) ) {
            return $source;
        }

        return '';
    }

    /**
     * Convert the product scope and the custom filter.
     *
     * RexFeed reads each filter row as a condition. An "exclude" row is the opposite
     * condition. It joins the rows of a group, and then the groups, in one SQL
     * `WHERE` clause, so AND binds before OR. Product Feed Pro reads a group from left
     * to right and joins include groups with OR. So each include group here is one
     * run of conditions joined with AND, and the scope is put before each run.
     *
     * @since 13.6.0
     *
     * @param int   $post_id  The feed post ID.
     * @param array $warnings Warnings list, passed by reference.
     * @return array The `feed_filters` value.
     */
    private function get_feed_filters( $post_id, &$warnings ) {
        $exclude = array();
        $scope   = $this->get_scope( $post_id, $exclude, $warnings );

        // RexFeed also leaves out products on backorder when out of stock products are off.
        if ( 'no' === $this->get_meta( $post_id, 'include_out_of_stock' ) ) {
            $exclude[] = $this->filter_field( 'stock_status', 'equals', 'outofstock' );
            $exclude[] = $this->filter_field( 'stock_status', 'equals', 'onbackorder' );
        }

        // RexFeed leaves out products with no price or a zero price, unless the feed includes them.
        if ( 'yes' !== $this->get_meta( $post_id, 'include_zero_price_products' ) ) {
            $exclude[] = $this->filter_field( 'price', 'is_empty' );
            $exclude[] = $this->filter_field( 'price', 'less_than_or_equal', '0' );
        }

        $runs = array();
        if ( 'added' === $this->get_meta( $post_id, 'custom_filter_option' ) ) {
            $runs = $this->get_filter_runs( $post_id, $warnings );
        }

        $include_groups = array();
        foreach ( $runs as $fields ) {
            $items = $scope;
            foreach ( $fields as $field ) {
                $items[] = array(
                    'logic' => 'and',
                    'field' => $field,
                );
            }
            $include_groups[] = $items;
        }

        if ( empty( $include_groups ) && ! empty( $scope ) ) {
            $include_groups[] = $scope;
        }

        return $this->build_feed_filters( $include_groups, $exclude );
    }

    /**
     * Convert the product scope ("All products", a category list, and so on).
     *
     * @since 13.6.0
     *
     * @param int   $post_id  The feed post ID.
     * @param array $exclude  Exclude conditions, passed by reference.
     * @param array $warnings Warnings list, passed by reference.
     * @return array Include items joined with OR.
     */
    private function get_scope( $post_id, &$exclude, &$warnings ) {
        $scope  = (string) $this->get_meta( $post_id, 'products' );
        $fields = array();

        switch ( $scope ) {
            case 'product_cat':
                // RexFeed includes the products of the child categories too.
                $slugs = wp_get_object_terms( $post_id, 'product_cat', array( 'fields' => 'slugs' ) );
                $slugs = is_wp_error( $slugs ) ? array() : $slugs;
                foreach ( $slugs as $slug ) {
                    $term = get_term_by( 'slug', $slug, 'product_cat' );
                    foreach ( $term ? get_term_children( $term->term_id, 'product_cat' ) : array() as $child_id ) {
                        $child = get_term( $child_id, 'product_cat' );
                        if ( $child && ! is_wp_error( $child ) ) {
                            $slugs[] = $child->slug;
                        }
                    }
                }
                foreach ( array_unique( $slugs ) as $slug ) {
                    $fields[] = $this->filter_field( 'categories', 'equals', $slug );
                }
                break;

            case 'product_brand':
                // The brand field holds the brand names, joined with commas.
                $names = wp_get_object_terms( $post_id, 'product_brand', array( 'fields' => 'names' ) );
                foreach ( is_wp_error( $names ) ? array() : $names as $name ) {
                    $fields[] = $this->filter_field( 'product_brand', 'contains', $name );
                }
                break;

            case 'product_filter':
                $ids       = array_filter( array_map( 'absint', (array) $this->get_meta( $post_id, 'product_filter_ids' ) ) );
                $condition = $this->get_meta( $post_id, 'product_condition' );
                $condition = is_array( $condition ) ? reset( $condition ) : $condition;
                foreach ( $ids as $id ) {
                    if ( 'exc' === $condition ) {
                        $exclude = array_merge( $exclude, $this->product_id_fields( $id ) );
                    } else {
                        $fields = array_merge( $fields, $this->product_id_fields( $id ) );
                    }
                }
                break;

            case '':
            case 'all':
            case 'filter':
                break;

            default:
                $warnings[] = sprintf(
                    /* translators: %s: product scope in the other plugin. */
                    __( 'The product limit "%s" has no equivalent and is not imported.', 'woo-product-feed-pro' ),
                    $scope
                );
        }

        $items = array();
        foreach ( $fields as $field ) {
            $items[] = array(
                'logic' => 'or',
                'field' => $field,
            );
        }

        return $items;
    }

    /**
     * Convert the custom filter groups to runs of conditions joined with AND.
     *
     * A product matches the filter when it matches any run.
     *
     * @since 13.6.0
     *
     * @param int   $post_id  The feed post ID.
     * @param array $warnings Warnings list, passed by reference.
     * @return array[] List of runs. A run is a list of conditions from `filter_field()`.
     */
    private function get_filter_runs( $post_id, &$warnings ) {
        $config = $this->get_meta( $post_id, 'feed_config_filter' );
        if ( ! is_array( $config ) || empty( $config ) ) {
            return array();
        }

        // Older feeds store a flat list of rows: one group.
        $first = reset( $config );
        if ( is_array( $first ) && isset( $first['if'] ) ) {
            $config = array( $config );
        }

        // Each group is a list of runs. Groups joined by AND form a chain, and chains are joined by OR.
        $chains = array();
        foreach ( $config as $group ) {
            if ( ! is_array( $group ) ) {
                continue;
            }

            $runs = $this->get_group_runs( $group, $warnings );
            if ( empty( $runs ) ) {
                continue;
            }

            $is_or = isset( $group['cfo'] ) && 'OR' === strtoupper( (string) $group['cfo'] );
            if ( empty( $chains ) || $is_or ) {
                $chains[] = array();
            }
            $chains[ count( $chains ) - 1 ][] = $runs;
        }

        // (a OR b) AND (c OR d) is (a AND c) OR (a AND d) OR (b AND c) OR (b AND d).
        $result = array();
        foreach ( $chains as $chain ) {
            $combined = array( array() );
            foreach ( $chain as $runs ) {
                $next = array();
                foreach ( $combined as $left ) {
                    foreach ( $runs as $right ) {
                        $next[] = array_merge( $left, $right );
                    }
                }
                $combined = $next;
            }

            $result = array_merge( $result, $combined );
        }

        if ( count( $result ) > self::MAX_FILTER_GROUPS ) {
            $warnings[] = sprintf(
                /* translators: %d: number of filter groups. */
                __( 'The filter is too complex. Only the first %d filter groups are imported. Check the filter logic after the import.', 'woo-product-feed-pro' ),
                self::MAX_FILTER_GROUPS
            );
            $result = array_slice( $result, 0, self::MAX_FILTER_GROUPS );
        }

        return $result;
    }

    /**
     * Convert the rows of one custom filter group to runs of conditions joined with AND.
     *
     * @since 13.6.0
     *
     * @param array $group    The RexFeed filter group.
     * @param array $warnings Warnings list, passed by reference.
     * @return array[] List of runs.
     */
    private function get_group_runs( $group, &$warnings ) {
        $runs = array();

        foreach ( $group as $key => $row ) {
            if ( 'cfo' === $key || ! is_array( $row ) || empty( $row['if'] ) || empty( $row['condition'] ) ) {
                continue;
            }

            $field      = $this->map_field( (string) $row['if'], true );
            $conditions = self::CONDITIONS[ $row['condition'] ] ?? null;

            if ( '' === $field || null === $conditions ) {
                $this->warn_unmapped_filter( (string) $row['if'], (string) $row['condition'], $warnings );
                continue;
            }

            // The category filter compares slugs, and RexFeed may store a name.
            $value = isset( $row['value'] ) ? (string) $row['value'] : '';
            if ( 'categories' === $field ) {
                $term  = get_term_by( 'name', $value, 'product_cat' );
                $value = $term ? $term->slug : $value;
            }

            $exclude = isset( $row['then'] ) && in_array( $row['then'], array( 'exc', 'exclude' ), true );
            $is_or   = isset( $row['cfo'] ) && 'OR' === strtoupper( (string) $row['cfo'] );

            if ( empty( $runs ) || $is_or ) {
                $runs[] = array();
            }
            $runs[ count( $runs ) - 1 ][] = $this->filter_field( $field, $conditions[ $exclude ? 1 : 0 ], $value );
        }

        return $runs;
    }
}
