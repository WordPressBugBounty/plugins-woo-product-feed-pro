<?php
/**
 * Author: Rymera Web Co.
 *
 * @package AdTribes\PFP\Classes\Feed_Writers
 */

namespace AdTribes\PFP\Classes\Feed_Writers;

defined( 'ABSPATH' ) || exit;

use AdTribes\PFP\Abstracts\Abstract_Class;
use AdTribes\PFP\Traits\Singleton_Trait;

/**
 * Feed writer for the eBay MIP channel.
 *
 * Writes one product row of an eBay channel feed to the Merchant Integration
 * Platform (MIP) product combined XML structure:
 *
 *     productRequest
 *       productVariationGroup (one per Variation Group ID, before its variations)
 *       product
 *         SKU (@variantOf for a variation)
 *         productInformation, distribution > channelDetails, inventory
 *
 * The row is keyed by the eBay CSV column names that `WooSEA_ebay` declares,
 * so the CSV and XML formats share one field mapping. A mapped column that has
 * no MIP element here is not written to the XML.
 *
 * KEEP IN SYNC: every column name read here is a `feed_name` in `WooSEA_ebay`
 * (`classes/channels/class-ebay.php`). Rename a column in both files.
 *
 * @since 13.6.0
 */
class Feed_Writer_EBay_MIP extends Abstract_Class {

    use Singleton_Trait;

    /**
     * The `fields` value of the eBay channel in `legacy_channel_statics.php`.
     *
     * @since 13.6.0
     */
    const CHANNEL_FIELDS = 'ebay';

    /**
     * The root element of a MIP product combined XML feed.
     *
     * @since 13.6.0
     */
    const ROOT_ELEMENT = 'productRequest';

    /**
     * WooCommerce condition values and their MIP condition enum values.
     *
     * "Used" is eBay condition 3000, which MIP calls USED_EXCELLENT. A value not
     * listed here is converted to the enum form, so a rule can set any MIP value.
     *
     * @since 13.6.0
     */
    const CONDITION_VALUES = array(
        'new'         => 'NEW',
        'used'        => 'USED_EXCELLENT',
        'refurbished' => 'SELLER_REFURBISHED',
    );

    /**
     * Product identifier columns. Each column name is also its `productInformation` element name.
     *
     * The order is the order of eBay's MIP product sample files.
     *
     * @since 13.6.0
     */
    const IDENTIFIER_ELEMENTS = array( 'UPC', 'ISBN', 'EAN', 'MPN', 'Brand', 'ePID' );

    /**
     * Shipping detail columns and their `shippingDetails` elements.
     *
     * @since 13.6.0
     */
    const SHIPPING_DETAIL_ELEMENTS = array(
        'Weight Major' => 'weightMajor',
        'Weight Minor' => 'weightMinor',
        'Length'       => 'length',
        'Width'        => 'width',
        'Height'       => 'height',
        'Package Type' => 'packageType',
    );

    /**
     * Distribution columns written before `pricingDetails` in `channelDetails`.
     *
     * @since 13.6.0
     */
    const CHANNEL_ELEMENTS = array(
        'Channel ID'             => 'channelID',
        'Category'               => 'category',
        'Secondary Category'     => 'secondaryCategory',
        'Shipping Policy'        => 'shippingPolicyName',
        'Payment Policy'         => 'paymentPolicyName',
        'Return Policy'          => 'returnPolicyName',
        'Best Offer Enabled'     => 'bestOfferEnabled',
        'BO Auto Accept Price'   => 'bestOfferAutoAcceptPrice',
        'BO Auto Decline Price'  => 'bestOfferAutoDeclinePrice',
        'Max Quantity Per Buyer' => 'maxQuantityPerBuyer',
    );

    /**
     * Pricing columns and their `pricingDetails` elements.
     *
     * @since 13.6.0
     */
    const PRICING_ELEMENTS = array(
        'List Price'          => 'listPrice',
        'Strikethrough Price' => 'strikeThroughPrice',
    );

    /**
     * Distribution columns written after `pricingDetails` in `channelDetails`.
     *
     * @since 13.6.0
     */
    const CHANNEL_TAIL_ELEMENTS = array(
        'Store Category Name 1' => 'storeCategory1Name',
        'Store Category Name 2' => 'storeCategory2Name',
        'Apply Tax'             => 'applyTax',
        'Tax Category'          => 'taxCategory',
        'VAT Percent'           => 'VATPercent',
    );

    /**
     * Whether a CSV column-count mismatch was logged in this request.
     *
     * @since 13.6.0
     *
     * @var bool
     */
    private static $mismatch_logged = false;

    /**
     * Whether a variation written as a single SKU was logged in this request.
     *
     * @since 13.6.0
     *
     * @var bool
     */
    private static $single_sku_logged = false;

    /**
     * The CSV columns of the last prepared row.
     *
     * @since 13.6.0
     *
     * @var array
     */
    private $csv_columns = array();

    /**
     * The positions of the CSV columns of the last prepared row, keyed by column name.
     *
     * @since 13.6.0
     *
     * @var array
     */
    private $csv_column_indexes = array();

    /**
     * Whether a channel configuration is the eBay channel.
     *
     * @since 13.6.0
     *
     * @param array $feed_config The feed's channel configuration.
     * @return bool
     */
    public static function is_ebay_channel( $feed_config ) {
        return is_array( $feed_config ) && isset( $feed_config['fields'] ) && self::CHANNEL_FIELDS === $feed_config['fields'];
    }

    /**
     * Prepare one product's data for the eBay channel.
     *
     * A product that is not a variation, such as a grouped product, has
     * `item_group_id` 0 (no parent). eBay would read it as a Variation Group ID,
     * so the value is removed.
     *
     * MIP needs a SKU for each product. A product without a SKU gets its
     * product ID as the SKU, so MIP does not reject it.
     *
     * @since 13.6.0
     *
     * @param array $product_data The product data.
     * @return array
     */
    public function prepare_product_data( array $product_data ) {
        if ( empty( $product_data['item_group_id'] ) ) {
            unset( $product_data['item_group_id'] );
        }

        if ( '' === trim( (string) ( $product_data['sku'] ?? '' ) ) && ! empty( $product_data['id'] ) ) {
            $product_data['sku'] = (string) $product_data['id'];
        }

        return $product_data;
    }

    /**
     * Prepare one CSV row for the eBay channel.
     *
     * - MIP rejects a variation group without a Variation Specific Name/Value
     *   pair, so the Variation Group ID is removed from such a row. The row is
     *   then a single SKU. The XML writer does the same.
     * - A Variation Specific Name without a value is removed, because it is
     *   not a variation specific of the row. The XML writer does the same.
     * - The Condition column is converted to a MIP condition enum value.
     *
     * @since 13.6.0
     *
     * @param array $pieces_row        The CSV row, in the order of the attributes configuration.
     * @param array $attributes_config The feed attributes configuration.
     * @param array $product_data      The product data, used to identify the product in the log.
     * @return array
     */
    public function prepare_csv_row( array $pieces_row, array $attributes_config, array $product_data = array() ) {
        self::load_channel_class();

        $columns = array_column( $attributes_config, 'attribute' );

        // A value that holds the row separator splits into extra cells, so the columns cannot be found.
        if ( count( $columns ) !== count( $pieces_row ) ) {
            // One bad mapping affects every row, so log only the first row.
            if ( ! self::$mismatch_logged && function_exists( 'wc_get_logger' ) ) {
                wc_get_logger()->warning(
                    sprintf(
                        'eBay MIP: the CSV row of product ID %s (SKU "%s") has %d cells for %d columns, so it is not prepared for MIP. Other rows with this problem are not logged.',
                        $product_data['id'] ?? '',
                        $product_data['sku'] ?? '',
                        count( $pieces_row ),
                        count( $columns )
                    ),
                    array( 'source' => 'woo-product-feed-pro' )
                );
                self::$mismatch_logged = true;
            }

            return $pieces_row;
        }

        $row     = array_combine( $columns, $pieces_row );
        $indexes = $this->get_csv_column_indexes( $columns );

        if ( isset( $indexes['Variation Group ID'] ) && empty( $this->get_variation_pairs( $row ) ) ) {
            $this->log_single_sku_variation( $row );
            $pieces_row[ $indexes['Variation Group ID'] ] = '';
        }

        for ( $i = 1; $i <= \WooSEA_ebay::VARIATION_PAIR_COUNT; $i++ ) {
            $name_column = 'Variation Specific Name ' . $i;

            if ( isset( $indexes[ $name_column ] ) && '' === $this->get_value( $row, 'Variation Specific Value ' . $i ) ) {
                $pieces_row[ $indexes[ $name_column ] ] = '';
            }
        }

        if ( isset( $indexes['Condition'] ) ) {
            $pieces_row[ $indexes['Condition'] ] = $this->to_mip_condition( $pieces_row[ $indexes['Condition'] ] );
        }

        return $pieces_row;
    }

    /**
     * Get the position of each CSV column.
     *
     * Every row of a feed has the same columns, so the positions are computed
     * again only when the columns change. A repeated column keeps its first
     * position.
     *
     * @since 13.6.0
     *
     * @param array $columns The CSV column names, in row order.
     * @return array Column positions, keyed by column name.
     */
    private function get_csv_column_indexes( array $columns ) {
        if ( $columns !== $this->csv_columns ) {
            $this->csv_columns        = $columns;
            $this->csv_column_indexes = array_flip( array_reverse( $columns, true ) );
        }

        return $this->csv_column_indexes;
    }

    /**
     * Log a variation that is written as a single SKU, once per request.
     *
     * With the preset mapping, no Variation Specific Name/Value is mapped. Each
     * variation is then a single SKU, and the log tells the merchant why.
     *
     * @since 13.6.0
     *
     * @param array $row The product row, keyed by eBay column name.
     * @return void
     */
    private function log_single_sku_variation( array $row ) {
        $group_id = $this->get_value( $row, 'Variation Group ID' );

        if ( '' === $group_id || self::$single_sku_logged || ! function_exists( 'wc_get_logger' ) ) {
            return;
        }

        wc_get_logger()->notice(
            sprintf(
                'eBay MIP: the variation with SKU "%s" (Variation Group ID %s) is written as a single SKU, because it has no Variation Specific Name/Value pair. To list variations in a group, map Variation Specific Name 1 and Variation Specific Value 1. Other variations with this problem are not logged.',
                $this->get_value( $row, 'SKU' ),
                $group_id
            ),
            array( 'source' => 'woo-product-feed-pro' )
        );
        self::$single_sku_logged = true;
    }

    /**
     * Get the variation group IDs that a feed file already holds.
     *
     * The feed is written in batches, and each batch reloads the XML file. A
     * group written by an earlier batch must not be written again.
     *
     * @since 13.6.0
     *
     * @param \SimpleXMLElement $root The `productRequest` root element.
     * @return array Group IDs as keys, and their `variationVector` elements as values.
     */
    public function get_written_group_ids( $root ) {
        $group_ids = array();

        foreach ( $root->productVariationGroup as $group ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
            $group_ids[ (string) $group->groupID ] = $group->groupInformation->variationVector; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
        }

        return $group_ids;
    }

    /**
     * Write one product row to the feed.
     *
     * A row with a Variation Group ID is a variation. The first variation of a
     * group also writes the `productVariationGroup` with the shared title,
     * description, item specifics and group pictures, because MIP needs the
     * group before its variations. A later variation adds its variation
     * specific names to the `variationVector` of the group.
     *
     * @since 13.6.0
     *
     * @param \SimpleXMLElement $root      The `productRequest` root element.
     * @param array             $row       The product row, keyed by eBay column name.
     * @param array             $group_ids The group IDs already written, as keys, and their `variationVector`
     *                                     elements as values. Updated in place.
     * @return void
     */
    public function write_product( $root, array $row, array &$group_ids ) {
        self::load_channel_class();

        // MIP rejects a variation group without variation specifics, so such a row is a single SKU.
        $variation_pairs = $this->get_variation_pairs( $row );
        $group_id        = empty( $variation_pairs ) ? '' : $this->get_value( $row, 'Variation Group ID' );
        $localized_for   = $this->get_value( $row, 'Localized For' );
        $specifics       = $this->get_pairs( $row, 'Attribute Name ', 'Attribute Value ', \WooSEA_ebay::ATTRIBUTE_PAIR_COUNT );
        $brand           = $this->get_value( $row, 'Brand' );

        if ( empty( $variation_pairs ) ) {
            $this->log_single_sku_variation( $row );
        }

        if ( '' !== $group_id && isset( $group_ids[ $group_id ] ) ) {
            $this->add_vector_names( $group_ids[ $group_id ], $variation_pairs );
        } elseif ( '' !== $group_id ) {
            // MIP takes the Brand of a variation group as a shared item specific.
            if ( '' !== $brand && ! in_array( 'Brand', array_column( $specifics, 0 ), true ) ) {
                $specifics[] = array( 'Brand', $brand );
            }

            $group_ids[ $group_id ] = $this->write_variation_group( $root, $row, $group_id, $localized_for, $specifics, $variation_pairs );
        }

        $product = $root->addChild( 'product' );
        $sku     = $this->add_child( $product, 'SKU', $this->get_value( $row, 'SKU' ) );

        if ( '' !== $group_id ) {
            $sku->addAttribute( 'variantOf', $group_id );
        }

        $information = $product->addChild( 'productInformation' );
        $this->add_localized_for( $information, $localized_for );

        if ( '' === $group_id ) {
            $this->write_description( $information, $row );
            $this->write_attributes( $information, $specifics );
        } else {
            $this->write_attributes( $information, $variation_pairs );
        }

        foreach ( self::IDENTIFIER_ELEMENTS as $identifier ) {
            // The group carries the Brand as a shared item specific.
            if ( 'Brand' === $identifier && '' !== $group_id ) {
                continue;
            }

            $this->add_child_if_set( $information, $identifier, $this->get_value( $row, $identifier ) );
        }

        for ( $i = 1; $i <= \WooSEA_ebay::PICTURE_URL_COUNT; $i++ ) {
            $this->add_child_if_set( $information, 'pictureURL', $this->get_value( $row, 'Picture URL ' . $i ) );
        }

        $condition             = $this->to_mip_condition( $this->get_value( $row, 'Condition' ) );
        $condition_description = $this->get_value( $row, 'Condition Description' );

        if ( '' !== $condition || '' !== $condition_description ) {
            $condition_info = $information->addChild( 'conditionInfo' );
            $this->add_child_if_set( $condition_info, 'condition', $condition );
            $this->add_child_if_set( $condition_info, 'conditionDescription', $condition_description );
        }

        $this->write_shipping_details( $information, $row );

        $distribution = $product->addChild( 'distribution' );
        $this->add_localized_for( $distribution, $localized_for );

        $channel_details = $distribution->addChild( 'channelDetails' );
        $this->add_children( $channel_details, $row, self::CHANNEL_ELEMENTS );

        if ( $this->has_any_value( $row, self::PRICING_ELEMENTS ) ) {
            $this->add_children( $channel_details->addChild( 'pricingDetails' ), $row, self::PRICING_ELEMENTS );
        }

        $this->add_children( $channel_details, $row, self::CHANNEL_TAIL_ELEMENTS );

        $quantity = $this->get_value( $row, 'Total Ship To Home Quantity' );

        if ( '' !== $quantity ) {
            $this->add_child( $product->addChild( 'inventory' ), 'totalShipToHomeQuantity', $quantity );
        }
    }

    /**
     * Write the `productVariationGroup` element for a variation group.
     *
     * @since 13.6.0
     *
     * @param \SimpleXMLElement $root            The `productRequest` root element.
     * @param array             $row             The first variation row of the group.
     * @param string            $group_id        The Variation Group ID.
     * @param string            $localized_for   The Localized For value, or an empty string.
     * @param array             $specifics       The shared item specifics, as name/value pairs.
     * @param array             $variation_pairs The variation specifics of the first variation, as name/value pairs.
     * @return \SimpleXMLElement The `variationVector` element of the group.
     */
    private function write_variation_group( $root, array $row, $group_id, $localized_for, array $specifics, array $variation_pairs ) {
        $group = $root->addChild( 'productVariationGroup' );
        $this->add_child( $group, 'groupID', $group_id );

        $information = $group->addChild( 'groupInformation' );
        $this->add_localized_for( $information, $localized_for );

        $vector = $information->addChild( 'variationVector' );
        $this->add_vector_names( $vector, $variation_pairs );

        $shared = $information->addChild( 'sharedProductInformation' );
        $this->write_description( $shared, $row );
        $this->write_attributes( $shared, $specifics );

        // The CSV column is pipe delimited, so one cell can hold several group pictures.
        foreach ( explode( '|', $this->get_value( $row, 'Group Picture URL' ) ) as $picture_url ) {
            $this->add_child_if_set( $shared, 'pictureURL', trim( $picture_url ) );
        }

        return $vector;
    }

    /**
     * Add the variation specific names that a `variationVector` does not hold yet.
     *
     * The vector holds only the names that at least one variation of the group
     * has a value for. A first variation with an empty value must not drop a
     * name that a later variation uses.
     *
     * @since 13.6.0
     *
     * @param \SimpleXMLElement $vector The `variationVector` element.
     * @param array             $pairs  The variation specifics, as name/value pairs.
     * @return void
     */
    private function add_vector_names( $vector, array $pairs ) {
        $names = array();

        foreach ( $vector->name as $name ) {
            $names[] = (string) $name;
        }

        foreach ( array_diff( array_column( $pairs, 0 ), $names ) as $name ) {
            $this->add_child( $vector, 'name', $name );
        }
    }

    /**
     * Write the title, subtitle and description elements.
     *
     * @since 13.6.0
     *
     * @param \SimpleXMLElement $element The `productInformation` or `sharedProductInformation` element.
     * @param array             $row     The product row.
     * @return void
     */
    private function write_description( $element, array $row ) {
        $this->add_child_if_set( $element, 'title', $this->get_value( $row, 'Title' ) );
        $this->add_child_if_set( $element, 'subtitle', $this->get_value( $row, 'Subtitle' ) );

        $product_description = $this->get_value( $row, 'Product Description' );
        $additional_info     = $this->get_value( $row, 'Additional Info' );

        if ( '' !== $product_description || '' !== $additional_info ) {
            $description = $element->addChild( 'description' );
            $this->add_child_if_set( $description, 'productDescription', $product_description );
            $this->add_child_if_set( $description, 'additionalInfo', $additional_info );
        }
    }

    /**
     * Write `attribute` elements, one per name/value pair.
     *
     * @since 13.6.0
     *
     * @param \SimpleXMLElement $element The parent element.
     * @param array             $pairs   Name/value pairs.
     * @return void
     */
    private function write_attributes( $element, array $pairs ) {
        foreach ( $pairs as $pair ) {
            $attribute = $this->add_child( $element, 'attribute', $pair[1] );
            $attribute->addAttribute( 'name', $pair[0] );
        }
    }

    /**
     * Write the `shippingDetails` element when the row has a shipping detail.
     *
     * @since 13.6.0
     *
     * @param \SimpleXMLElement $information The `productInformation` element.
     * @param array             $row         The product row.
     * @return void
     */
    private function write_shipping_details( $information, array $row ) {
        if ( ! $this->has_any_value( $row, self::SHIPPING_DETAIL_ELEMENTS ) ) {
            return;
        }

        $shipping_details   = $information->addChild( 'shippingDetails' );
        $measurement_system = $this->get_value( $row, 'Measurement System' );

        if ( '' !== $measurement_system ) {
            $shipping_details->addAttribute( 'measurementSystem', $measurement_system );
        }

        $this->add_children( $shipping_details, $row, self::SHIPPING_DETAIL_ELEMENTS );
    }

    /**
     * Load the eBay channel class, which declares the column counts.
     *
     * Nothing autoloads `WooSEA_ebay`. A batch after the first can write products
     * before any other code loads it.
     *
     * @since 13.6.0
     *
     * @return void
     */
    private static function load_channel_class() {
        if ( ! class_exists( 'WooSEA_ebay', false ) ) {
            require_once ADT_PFP_CHANNEL_CLASS_ROOT_PATH . 'class-ebay.php';
        }
    }

    /**
     * Convert a Condition value to a MIP condition enum value.
     *
     * The value is converted by output column, so a static value, a custom
     * attribute and a rule value are converted too.
     *
     * @since 13.6.0
     *
     * @param string $value The Condition value.
     * @return string The MIP enum value, or an empty string.
     */
    private function to_mip_condition( $value ) {
        $condition = strtolower( trim( (string) $value ) );

        if ( '' === $condition ) {
            return '';
        }

        return self::CONDITION_VALUES[ $condition ] ?? strtoupper( preg_replace( '/[\s_-]+/', '_', $condition ) );
    }

    /**
     * Get the Variation Specific Name/Value pairs of the row.
     *
     * @since 13.6.0
     *
     * @param array $row The product row, keyed by eBay column name.
     * @return array List of array( name, value ).
     */
    private function get_variation_pairs( array $row ) {
        return $this->get_pairs( $row, 'Variation Specific Name ', 'Variation Specific Value ', \WooSEA_ebay::VARIATION_PAIR_COUNT );
    }

    /**
     * Get the name/value pairs of a numbered column series.
     *
     * A pair is kept only when both its name and its value are set.
     *
     * @since 13.6.0
     *
     * @param array  $row          The product row.
     * @param string $name_prefix  The name column prefix, e.g. "Attribute Name ".
     * @param string $value_prefix The value column prefix, e.g. "Attribute Value ".
     * @param int    $count        The number of pairs in the series.
     * @return array List of array( name, value ).
     */
    private function get_pairs( array $row, $name_prefix, $value_prefix, $count ) {
        $pairs = array();

        for ( $i = 1; $i <= $count; $i++ ) {
            $name  = $this->get_value( $row, $name_prefix . $i );
            $value = $this->get_value( $row, $value_prefix . $i );

            if ( '' !== $name && '' !== $value ) {
                $pairs[] = array( $name, $value );
            }
        }

        return $pairs;
    }

    /**
     * Get one trimmed column value of the row.
     *
     * @since 13.6.0
     *
     * @param array  $row    The product row.
     * @param string $column The eBay column name.
     * @return string The value, or an empty string when the column is not mapped.
     */
    private function get_value( array $row, $column ) {
        return isset( $row[ $column ] ) && is_scalar( $row[ $column ] ) ? trim( (string) $row[ $column ] ) : '';
    }

    /**
     * Whether the row has a value for any of the columns.
     *
     * @since 13.6.0
     *
     * @param array $row      The product row.
     * @param array $elements Column names as keys.
     * @return bool
     */
    private function has_any_value( array $row, array $elements ) {
        foreach ( array_keys( $elements ) as $column ) {
            if ( '' !== $this->get_value( $row, $column ) ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Add one child element per column that has a value.
     *
     * @since 13.6.0
     *
     * @param \SimpleXMLElement $element  The parent element.
     * @param array             $row      The product row.
     * @param array             $elements Column names mapped to element names.
     * @return void
     */
    private function add_children( $element, array $row, array $elements ) {
        foreach ( $elements as $column => $child_name ) {
            $this->add_child_if_set( $element, $child_name, $this->get_value( $row, $column ) );
        }
    }

    /**
     * Add a child element when the value is not empty.
     *
     * @since 13.6.0
     *
     * @param \SimpleXMLElement $element The parent element.
     * @param string            $name    The element name.
     * @param string            $value   The element value.
     * @return void
     */
    private function add_child_if_set( $element, $name, $value ) {
        if ( '' !== $value ) {
            $this->add_child( $element, $name, $value );
        }
    }

    /**
     * Add a child element with an escaped text value.
     *
     * `SimpleXMLElement::addChild()` does not escape an ampersand in the value.
     *
     * @since 13.6.0
     *
     * @param \SimpleXMLElement $element The parent element.
     * @param string            $name    The element name.
     * @param string            $value   The element value.
     * @return \SimpleXMLElement The new element.
     */
    private function add_child( $element, $name, $value ) {
        return $element->addChild( $name, htmlspecialchars( $value, ENT_XML1, 'UTF-8' ) );
    }

    /**
     * Add the `localizedFor` attribute when the row sets one.
     *
     * @since 13.6.0
     *
     * @param \SimpleXMLElement $element       The element.
     * @param string            $localized_for The Localized For value.
     * @return void
     */
    private function add_localized_for( $element, $localized_for ) {
        if ( '' !== $localized_for ) {
            $element->addAttribute( 'localizedFor', $localized_for );
        }
    }

    /**
     * Run the class.
     *
     * @since 13.6.0
     */
    public function run() {}
}
