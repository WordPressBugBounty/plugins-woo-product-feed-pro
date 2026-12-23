<?php
/**
 * Settings for eBay product feeds.
 *
 * Generates an eBay Merchant Integration Platform (MIP) product combined feed:
 * product, distribution and availability data in one file, for manual upload
 * to eBay. Column names match the header of eBay's `product-combined.csv`
 * sample file. That sample stops at Picture URL 12; Picture URL 13 to 24 follow
 * the MIP product feed definitions, which allow 24 pictures for a single SKU.
 * See https://developer.ebay.com/api-docs/user-guides/static/mip-user-guide-landing.html
 *
 * KEEP IN SYNC: `AdTribes\PFP\Classes\Feed_Writers\Feed_Writer_EBay_MIP` reads the
 * product row by these column names to build the XML. Rename a column in both files.
 *
 * @since 13.6.0
 * @package AdTribes\PFP
 */

defined( 'ABSPATH' ) || exit;

class WooSEA_ebay { // phpcs:ignore

    /**
     * Number of `Picture URL n` columns MIP accepts for one SKU.
     *
     * @since 13.6.0
     */
    const PICTURE_URL_COUNT = 24;

    /**
     * Number of `Attribute Name n` / `Attribute Value n` item specifics pairs.
     *
     * @since 13.6.0
     */
    const ATTRIBUTE_PAIR_COUNT = 45;

    /**
     * Number of `Variation Specific Name n` / `Variation Specific Value n` pairs.
     *
     * @since 13.6.0
     */
    const VARIATION_PAIR_COUNT = 5;

    /**
     * Get the channel attributes.
     *
     * @since 13.6.0
     * @return array
     */
    public static function get_channel_attributes() {

        $ebay = array(
            'Product information' => array(
                'SKU'                 => array(
                    'name'        => 'SKU',
                    'feed_name'   => 'SKU',
                    'format'      => 'required',
                    'woo_suggest' => 'sku',
                ),
                'Localized For'       => array(
                    'name'      => 'Localized For',
                    'feed_name' => 'Localized For',
                    'format'    => 'optional',
                ),
                'Title'               => array(
                    'name'        => 'Title',
                    'feed_name'   => 'Title',
                    'format'      => 'required',
                    // The parent product name, so a variation group's shared title has no variation suffix.
                    'woo_suggest' => 'mother_title',
                ),
                'Subtitle'            => array(
                    'name'      => 'Subtitle',
                    'feed_name' => 'Subtitle',
                    'format'    => 'optional',
                ),
                'Product Description' => array(
                    'name'        => 'Product Description',
                    'feed_name'   => 'Product Description',
                    'format'      => 'required',
                    'woo_suggest' => 'description',
                ),
                'Additional Info'     => array(
                    'name'      => 'Additional Info',
                    'feed_name' => 'Additional Info',
                    'format'    => 'optional',
                ),
                'UPC'                 => array(
                    'name'      => 'UPC',
                    'feed_name' => 'UPC',
                    'format'    => 'optional',
                ),
                'ISBN'                => array(
                    'name'      => 'ISBN',
                    'feed_name' => 'ISBN',
                    'format'    => 'optional',
                ),
                'EAN'                 => array(
                    'name'      => 'EAN',
                    'feed_name' => 'EAN',
                    'format'    => 'optional',
                ),
                'MPN'                 => array(
                    'name'      => 'MPN',
                    'feed_name' => 'MPN',
                    'format'    => 'optional',
                ),
                'Brand'               => array(
                    'name'      => 'Brand',
                    'feed_name' => 'Brand',
                    'format'    => 'optional',
                ),
                'ePID'                => array(
                    'name'      => 'ePID',
                    'feed_name' => 'ePID',
                    'format'    => 'optional',
                ),
            ),
            'Variations'          => array(
                'Variation Group ID' => array(
                    'name'        => 'Variation Group ID',
                    'feed_name'   => 'Variation Group ID',
                    'format'      => 'required',
                    'woo_suggest' => 'item_group_id',
                ),
            ),
            'Pictures'            => array(
                'Group Picture URL' => array(
                    'name'      => 'Group Picture URL',
                    'feed_name' => 'Group Picture URL',
                    'format'    => 'optional',
                ),
            ),
            'Item specifics'      => array(),
            'Condition'           => array(
                'Condition'             => array(
                    'name'        => 'Condition',
                    'feed_name'   => 'Condition',
                    'format'      => 'required',
                    'woo_suggest' => 'condition',
                ),
                'Condition Description' => array(
                    'name'      => 'Condition Description',
                    'feed_name' => 'Condition Description',
                    'format'    => 'optional',
                ),
            ),
            'Shipping details'    => array(
                'Measurement System' => array(
                    'name'      => 'Measurement System',
                    'feed_name' => 'Measurement System',
                    'format'    => 'optional',
                ),
                'Length'             => array(
                    'name'        => 'Length',
                    'feed_name'   => 'Length',
                    'format'      => 'optional',
                    'woo_suggest' => 'length',
                ),
                'Width'              => array(
                    'name'        => 'Width',
                    'feed_name'   => 'Width',
                    'format'      => 'optional',
                    'woo_suggest' => 'width',
                ),
                'Height'             => array(
                    'name'        => 'Height',
                    'feed_name'   => 'Height',
                    'format'      => 'optional',
                    'woo_suggest' => 'height',
                ),
                'Weight Major'       => array(
                    'name'        => 'Weight Major',
                    'feed_name'   => 'Weight Major',
                    'format'      => 'optional',
                    'woo_suggest' => 'weight',
                ),
                'Weight Minor'       => array(
                    'name'      => 'Weight Minor',
                    'feed_name' => 'Weight Minor',
                    'format'    => 'optional',
                ),
                'Package Type'       => array(
                    'name'      => 'Package Type',
                    'feed_name' => 'Package Type',
                    'format'    => 'optional',
                ),
            ),
            'Inventory'           => array(
                'Total Ship To Home Quantity' => array(
                    'name'        => 'Total Ship To Home Quantity',
                    'feed_name'   => 'Total Ship To Home Quantity',
                    'format'      => 'required',
                    'woo_suggest' => 'quantity',
                ),
            ),
            'Distribution'        => array(
                'Channel ID'             => array(
                    'name'        => 'Channel ID',
                    'feed_name'   => 'Channel ID',
                    'format'      => 'required',
                    'woo_suggest' => 'static_value:',
                ),
                'Category'               => array(
                    'name'        => 'Category',
                    'feed_name'   => 'Category',
                    'format'      => 'required',
                    'woo_suggest' => 'static_value:',
                ),
                'Secondary Category'     => array(
                    'name'      => 'Secondary Category',
                    'feed_name' => 'Secondary Category',
                    'format'    => 'optional',
                ),
                'Shipping Policy'        => array(
                    'name'        => 'Shipping Policy',
                    'feed_name'   => 'Shipping Policy',
                    'format'      => 'required',
                    'woo_suggest' => 'static_value:',
                ),
                'Payment Policy'         => array(
                    'name'        => 'Payment Policy',
                    'feed_name'   => 'Payment Policy',
                    'format'      => 'required',
                    'woo_suggest' => 'static_value:',
                ),
                'Return Policy'          => array(
                    'name'        => 'Return Policy',
                    'feed_name'   => 'Return Policy',
                    'format'      => 'required',
                    'woo_suggest' => 'static_value:',
                ),
                'Best Offer Enabled'     => array(
                    'name'      => 'Best Offer Enabled',
                    'feed_name' => 'Best Offer Enabled',
                    'format'    => 'optional',
                ),
                'BO Auto Accept Price'   => array(
                    'name'      => 'BO Auto Accept Price',
                    'feed_name' => 'BO Auto Accept Price',
                    'format'    => 'optional',
                ),
                'BO Auto Decline Price'  => array(
                    'name'      => 'BO Auto Decline Price',
                    'feed_name' => 'BO Auto Decline Price',
                    'format'    => 'optional',
                ),
                'Max Quantity Per Buyer' => array(
                    'name'      => 'Max Quantity Per Buyer',
                    'feed_name' => 'Max Quantity Per Buyer',
                    'format'    => 'optional',
                ),
                'Store Category Name 1'  => array(
                    'name'      => 'Store Category Name 1',
                    'feed_name' => 'Store Category Name 1',
                    'format'    => 'optional',
                ),
                'Store Category Name 2'  => array(
                    'name'      => 'Store Category Name 2',
                    'feed_name' => 'Store Category Name 2',
                    'format'    => 'optional',
                ),
                'Apply Tax'              => array(
                    'name'      => 'Apply Tax',
                    'feed_name' => 'Apply Tax',
                    'format'    => 'optional',
                ),
                'Tax Category'           => array(
                    'name'      => 'Tax Category',
                    'feed_name' => 'Tax Category',
                    'format'    => 'optional',
                ),
                'VAT Percent'            => array(
                    'name'      => 'VAT Percent',
                    'feed_name' => 'VAT Percent',
                    'format'    => 'optional',
                ),
            ),
            'Pricing'             => array(
                'List Price'          => array(
                    'name'        => 'List Price',
                    'feed_name'   => 'List Price',
                    'format'      => 'required',
                    'woo_suggest' => 'price',
                ),
                'Strikethrough Price' => array(
                    'name'      => 'Strikethrough Price',
                    'feed_name' => 'Strikethrough Price',
                    'format'    => 'optional',
                ),
            ),
        );

        for ( $i = 1; $i <= self::VARIATION_PAIR_COUNT; $i++ ) {
            $ebay['Variations'][ 'Variation Specific Name ' . $i ]  = array(
                'name'      => 'Variation Specific Name ' . $i,
                'feed_name' => 'Variation Specific Name ' . $i,
                'format'    => 'optional',
            );
            $ebay['Variations'][ 'Variation Specific Value ' . $i ] = array(
                'name'      => 'Variation Specific Value ' . $i,
                'feed_name' => 'Variation Specific Value ' . $i,
                'format'    => 'optional',
            );
        }

        for ( $i = 1; $i <= self::PICTURE_URL_COUNT; $i++ ) {
            $picture = array(
                'name'      => 'Picture URL ' . $i,
                'feed_name' => 'Picture URL ' . $i,
                'format'    => 1 === $i ? 'required' : 'optional',
            );

            // Picture URL 1 is the main image; 2 to 11 follow WooCommerce's additional images 1 to 10.
            if ( 1 === $i ) {
                $picture['woo_suggest'] = 'image';
            } elseif ( $i <= 11 ) {
                $picture['woo_suggest'] = 'image_' . ( $i - 1 );
            }

            $ebay['Pictures'][ 'Picture URL ' . $i ] = $picture;
        }

        for ( $i = 1; $i <= self::ATTRIBUTE_PAIR_COUNT; $i++ ) {
            $ebay['Item specifics'][ 'Attribute Name ' . $i ]  = array(
                'name'      => 'Attribute Name ' . $i,
                'feed_name' => 'Attribute Name ' . $i,
                'format'    => 'optional',
            );
            $ebay['Item specifics'][ 'Attribute Value ' . $i ] = array(
                'name'      => 'Attribute Value ' . $i,
                'feed_name' => 'Attribute Value ' . $i,
                'format'    => 'optional',
            );
        }

        return $ebay;
    }
}
