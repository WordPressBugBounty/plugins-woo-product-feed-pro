<?php
/**
 * Author: Rymera Web Co.
 *
 * @package AdTribes\PFP\Classes\Feed_Migration
 */

namespace AdTribes\PFP\Classes\Feed_Migration;

defined( 'ABSPATH' ) || exit;

use AdTribes\PFP\Helpers\Helper;
use AdTribes\PFP\Helpers\Product_Feed_Helper;

/**
 * Base class for a feed plugin that feeds can be migrated from.
 *
 * A source only reads the other plugin's stored data. It never writes to it.
 * `Feed_Migration` turns the array that `build_feed()` returns into a new
 * `adt_product_feed` post.
 *
 * @since 13.6.0
 */
abstract class Abstract_Source {

    /**
     * Channel name used when the source channel has no equivalent.
     *
     * @since 13.6.0
     */
    const FALLBACK_CHANNEL = 'Custom Feed';

    /**
     * Get the source ID used in AJAX requests.
     *
     * @since 13.6.0
     * @return string
     */
    abstract public function get_id();

    /**
     * Get the source plugin name shown to the user.
     *
     * @since 13.6.0
     * @return string
     */
    abstract public function get_label();

    /**
     * Get the plugin basenames (free and paid) of the source plugin.
     *
     * @since 13.6.0
     * @return string[]
     */
    abstract protected function get_plugin_basenames();

    /**
     * Get the feeds stored by the source plugin.
     *
     * @since 13.6.0
     * @return array[] List of `array( 'id' => string, 'title' => string )`.
     */
    abstract public function get_feeds();

    /**
     * Count the feeds stored by the source plugin.
     *
     * @since 13.6.0
     * @return int
     */
    public function count_feeds() {
        return count( $this->get_feeds() );
    }

    /**
     * Build the Product Feed Pro data for one source feed.
     *
     * @since 13.6.0
     *
     * @param string $feed_id The source feed ID, as returned by `get_feeds()`.
     * @return array|null Null when the feed does not exist. Otherwise an array with the keys
     *                    title, source_channel, channel_hash, country (ISO code),
     *                    file_format, delimiter,
     *                    refresh_interval, attributes (legacy rows), feed_filters, variations
     *                    (variation props) and warnings.
     */
    abstract public function build_feed( $feed_id );

    /**
     * Whether the source plugin is installed, active or not.
     *
     * @since 13.6.0
     * @return bool
     */
    public function is_installed() {
        foreach ( $this->get_plugin_basenames() as $basename ) {
            if ( Helper::is_plugin_installed( $basename ) ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Resolve a Product Feed Pro channel by its name.
     *
     * Falls back to the Custom Feed channel and adds a warning when the name is unknown.
     *
     * @since 13.6.0
     *
     * @param string $name           The Product Feed Pro channel name.
     * @param string $source_channel The channel name in the source plugin, for the warning.
     * @param array  $warnings       Warnings list, passed by reference.
     * @return array The channel data from the filtered channel list (`Product_Feed_Helper::get_legacy_channel_statics()`).
     */
    protected function resolve_channel( $name, $source_channel, &$warnings ) {
        $channels = Product_Feed_Helper::get_legacy_channel_statics();
        $fallback = null;

        foreach ( $channels as $group ) {
            foreach ( $group as $channel ) {
                if ( '' !== $name && $channel['name'] === $name ) {
                    return $channel;
                }
                if ( null === $fallback && self::FALLBACK_CHANNEL === $channel['name'] ) {
                    $fallback = $channel;
                }
            }
        }

        $warnings[] = sprintf(
            /* translators: %s: channel name in the other plugin. */
            __( 'Channel "%s" has no equivalent. The feed uses the Custom Feed channel.', 'woo-product-feed-pro' ),
            $source_channel
        );

        return $fallback;
    }

    /**
     * Match a source attribute name to the attribute name the channel uses.
     *
     * Google-style channels name attributes `g:title`, while other plugins often store
     * `title`. An unknown name is kept as a custom attribute.
     *
     * @since 13.6.0
     *
     * @param string $name    The attribute name in the source feed.
     * @param array  $channel The channel data.
     * @return string
     */
    protected function resolve_feed_name( $name, $channel ) {
        static $feed_names = array();

        $fields = isset( $channel['fields'] ) ? (string) $channel['fields'] : '';
        if ( ! isset( $feed_names[ $fields ] ) ) {
            $feed_names[ $fields ] = array();
            foreach ( Product_Feed_Helper::get_channel_attribute_catalog( $fields ) as $group ) {
                foreach ( (array) $group as $channel_attribute ) {
                    if ( isset( $channel_attribute['feed_name'] ) ) {
                        $feed_names[ $fields ][ (string) $channel_attribute['feed_name'] ] = true;
                    }
                }
            }
        }

        $name = trim( (string) $name );
        foreach ( array( $name, 'g:' . $name, preg_replace( '/^g:/', '', $name ) ) as $candidate ) {
            if ( isset( $feed_names[ $fields ][ $candidate ] ) ) {
                return $candidate;
            }
        }

        return $name;
    }

    /**
     * Build a legacy attribute row.
     *
     * @since 13.6.0
     *
     * @param string $feed_name The attribute name in the feed.
     * @param string $value     The Product Feed Pro field key, or the static text.
     * @param bool   $is_static Whether `$value` is static text.
     * @param string $prefix    Prefix.
     * @param string $suffix    Suffix.
     * @return array
     */
    protected function attribute_row( $feed_name, $value, $is_static = false, $prefix = '', $suffix = '' ) {
        $row = array(
            'attribute' => $feed_name,
            'prefix'    => (string) $prefix,
            'mapfrom'   => (string) $value,
            'suffix'    => (string) $suffix,
        );

        if ( $is_static ) {
            $row['static_value'] = 'true';
        }

        return $row;
    }

    /**
     * Add a warning for an attribute whose product field has no equivalent.
     *
     * @since 13.6.0
     *
     * @param string $name     The attribute name in the feed.
     * @param string $source   The product field in the source plugin.
     * @param array  $warnings Warnings list, passed by reference.
     */
    protected function warn_unmapped_attribute( $name, $source, &$warnings ) {
        $warnings[] = sprintf(
            /* translators: 1: attribute name in the feed, 2: product field in the other plugin. */
            __( 'Attribute "%1$s": the product field "%2$s" has no equivalent. Select a field for it after the import.', 'woo-product-feed-pro' ),
            $name,
            $source
        );
    }

    /**
     * Add a warning for a filter row that has no equivalent.
     *
     * @since 13.6.0
     *
     * @param string $field     The product field in the source plugin.
     * @param string $condition The filter condition in the source plugin.
     * @param array  $warnings  Warnings list, passed by reference.
     */
    protected function warn_unmapped_filter( $field, $condition, &$warnings ) {
        $warnings[] = sprintf(
            /* translators: 1: product field, 2: filter condition. */
            __( 'The filter "%1$s %2$s" has no equivalent and is not imported.', 'woo-product-feed-pro' ),
            $field,
            $condition
        );
    }

    /**
     * Convert a source file format to one that Product Feed Pro supports.
     *
     * @since 13.6.0
     *
     * @param string $format    The source file format, in lower case.
     * @param array  $supported Source formats that have an equivalent => the Product Feed Pro format.
     * @param array  $fallbacks Source formats that have no equivalent => the format to use. Others use XML.
     * @param array  $warnings  Warnings list, passed by reference.
     * @return string
     */
    protected function resolve_file_format( $format, $supported, $fallbacks, &$warnings ) {
        if ( isset( $supported[ $format ] ) ) {
            return $supported[ $format ];
        }

        $new_format = $fallbacks[ $format ] ?? 'xml';

        $warnings[] = sprintf(
            /* translators: 1: file format in the other plugin, 2: file format in Product Feed Pro. */
            __( 'File format "%1$s" has no equivalent. The feed uses "%2$s".', 'woo-product-feed-pro' ),
            $format,
            $new_format
        );

        return $new_format;
    }

    /**
     * Build the variation props.
     *
     * @since 13.6.0
     *
     * @param bool $variations   Whether the feed includes variations.
     * @param bool $only_default Whether the feed includes only the default variation.
     * @param bool $only_lowest  Whether the feed includes only the lowest priced variation.
     * @return array The `include_product_variations`, `only_include_default_product_variation`
     *               and `only_include_lowest_product_variation` props.
     */
    protected function variation_props( $variations, $only_default, $only_lowest ) {
        return array(
            'include_product_variations'             => $variations ? 'yes' : 'no',
            'only_include_default_product_variation' => $only_default ? 'yes' : 'no',
            'only_include_lowest_product_variation'  => $only_lowest ? 'yes' : 'no',
        );
    }

    /**
     * Build one filter condition.
     *
     * @since 13.6.0
     *
     * @param string $attribute The Product Feed Pro field key.
     * @param string $condition The Product Feed Pro condition.
     * @param string $value     The value to compare with.
     * @return array
     */
    protected function filter_field( $attribute, $condition, $value = '' ) {
        return array(
            'type' => 'field',
            'data' => array(
                'attribute'      => (string) $attribute,
                'condition'      => (string) $condition,
                'value'          => in_array( $condition, array( 'is_empty', 'is_not_empty' ), true ) ? '' : (string) $value,
                'case_sensitive' => false,
            ),
        );
    }

    /**
     * Build the conditions that match one product and its variations.
     *
     * A variation has its own ID. Its `item_group_id` is the ID of its parent product.
     *
     * @since 13.6.0
     *
     * @param int    $product_id The product ID.
     * @param string $condition  'equals' to match the product, 'not_equals' to not match it.
     * @return array[] Two conditions from `filter_field()`.
     */
    protected function product_id_fields( $product_id, $condition = 'equals' ) {
        return array(
            $this->filter_field( 'id', $condition, (string) $product_id ),
            $this->filter_field( 'item_group_id', $condition, (string) $product_id ),
        );
    }

    /**
     * Convert a source country to an ISO country code that Product Feed Pro supports.
     *
     * The value can be a code, or a `{region}:{code}` pair. An unknown value falls back
     * to the store base country, with a warning.
     *
     * @since 13.6.0
     *
     * @param string $country  The source country.
     * @param array  $warnings Warnings list, passed by reference.
     * @return string
     */
    protected function resolve_country( $country, &$warnings ) {
        $countries = include ADT_PFP_PLUGIN_DIR_PATH . 'includes/I18n/legacy_countries.php';
        $base      = WC()->countries->get_base_country();
        $parts     = explode( ':', (string) $country );
        $code      = strtoupper( trim( end( $parts ) ) );

        if ( isset( $countries[ $code ] ) ) {
            return $code;
        }

        if ( '' !== $code ) {
            $warnings[] = sprintf(
                /* translators: 1: country in the other plugin, 2: store base country code. */
                __( 'The country "%1$s" has no equivalent. The feed uses the store country (%2$s).', 'woo-product-feed-pro' ),
                $country,
                $base
            );
        }

        return $base;
    }

    /**
     * Add a warning for each source setting that is set but is not imported.
     *
     * @since 13.6.0
     *
     * @param array $settings Setting label => whether the setting is on.
     * @param array $warnings Warnings list, passed by reference.
     */
    protected function warn_unsupported_settings( $settings, &$warnings ) {
        foreach ( array_keys( array_filter( $settings ) ) as $label ) {
            $warnings[] = sprintf(
                /* translators: %s: setting name in the other plugin. */
                __( 'The setting "%s" is not imported. Check which products the feed includes after the import.', 'woo-product-feed-pro' ),
                $label
            );
        }
    }

    /**
     * Build the `feed_filters` value.
     *
     * A product is included when any include group matches. The filter engine reads a
     * group from left to right, so each condition after the first carries the logic
     * that joins it to the result so far. Each exclude condition is a group of its own,
     * and a product is excluded when any of them matches.
     *
     * @since 13.6.0
     *
     * @param array $include_groups List of groups. A group is a list of
     *                              `array( 'logic' => 'and'|'or', 'field' => array )`.
     * @param array $exclude        List of conditions from `filter_field()`.
     * @return array
     */
    protected function build_feed_filters( $include_groups, $exclude ) {
        $feed_filters = array(
            'include' => array(),
            'exclude' => array(),
        );

        foreach ( array_filter( $include_groups ) as $include ) {
            $fields = array();
            foreach ( array_values( $include ) as $index => $item ) {
                if ( $index > 0 ) {
                    $fields[] = array(
                        'type' => 'logic',
                        'data' => 'or' === $item['logic'] ? 'or' : 'and',
                    );
                }
                $fields[] = $item['field'];
            }

            $feed_filters['include'][] = array(
                'type'   => 'group',
                'fields' => $fields,
            );
        }

        foreach ( array_values( $exclude ) as $index => $field ) {
            if ( $index > 0 ) {
                $feed_filters['exclude'][] = array(
                    'type'  => 'group_logic',
                    'value' => 'or',
                );
            }
            $feed_filters['exclude'][] = array(
                'type'   => 'group',
                'fields' => array( $field ),
            );
        }

        return $feed_filters;
    }

    /**
     * Convert a CSV delimiter to one that Product Feed Pro supports.
     *
     * @since 13.6.0
     *
     * @param string $delimiter The delimiter, or its name.
     * @param array  $warnings  Warnings list, passed by reference.
     * @return string
     */
    protected function normalize_delimiter( $delimiter, &$warnings ) {
        $map = array(
            ','          => ',',
            'comma'      => ',',
            '|'          => '|',
            'pipe'       => '|',
            ';'          => ';',
            'semi_colon' => ';',
            "\t"         => 'tab',
            '\t'         => 'tab',
            'tab'        => 'tab',
            '#'          => '#',
            ''           => ',',
        );

        if ( isset( $map[ $delimiter ] ) ) {
            return $map[ $delimiter ];
        }

        $warnings[] = sprintf(
            /* translators: %s: CSV delimiter in the other plugin. */
            __( 'The delimiter "%s" has no equivalent. The feed uses a comma.', 'woo-product-feed-pro' ),
            $delimiter
        );

        return ',';
    }

    /**
     * Convert a refresh interval in hours to the closest Product Feed Pro interval.
     *
     * @since 13.6.0
     *
     * @param float $hours    The interval in hours. Zero or less means no refresh.
     * @param array $warnings Warnings list, passed by reference.
     * @return string '', 'hourly', 'twicedaily' or 'daily'.
     */
    protected function refresh_interval_from_hours( $hours, &$warnings ) {
        if ( $hours <= 0 ) {
            return '';
        }

        $map = array(
            1  => 'hourly',
            12 => 'twicedaily',
            24 => 'daily',
        );

        if ( isset( $map[ (string) $hours ] ) ) {
            return $map[ (string) $hours ];
        }

        $interval = $hours < 12 ? 'hourly' : ( $hours < 24 ? 'twicedaily' : 'daily' );

        $warnings[] = sprintf(
            /* translators: 1: refresh interval in hours, 2: Product Feed Pro refresh interval label. */
            _n(
                'The refresh interval of %1$s hour has no equivalent. The feed uses the "%2$s" interval.',
                'The refresh interval of %1$s hours has no equivalent. The feed uses the "%2$s" interval.',
                $hours,
                'woo-product-feed-pro'
            ),
            $hours,
            Product_Feed_Helper::get_refresh_interval_label( $interval )
        );

        return $interval;
    }
}
