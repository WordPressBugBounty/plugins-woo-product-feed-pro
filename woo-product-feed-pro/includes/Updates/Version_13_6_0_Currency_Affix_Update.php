<?php
/**
 * Author: Rymera Web Co
 *
 * @package AdTribes\PFP\Updates
 */

namespace AdTribes\PFP\Updates;

use AdTribes\PFP\Abstracts\Abstract_Update;
use AdTribes\PFP\Factories\Product_Feed;
use AdTribes\PFP\Helpers\Helper;
use AdTribes\PFP\Helpers\Product_Feed_Helper;

defined( 'ABSPATH' ) || exit;

/**
 * Class Version_13_6_0_Currency_Affix_Update
 *
 * Puts the `{{CURRENCY}}` placeholder back in the saved prefix and suffix of the
 * price rows of existing feeds.
 *
 * Earlier versions saved the store currency code in a price row:
 *
 * - Since 13.4.9 the field mapping resolved the catalog ` {{CURRENCY}}` suffix
 *   (for example of `g:price`) and saved ` AUD`. The legacy tab saved `  AUD`.
 * - Before 13.4.9 the legacy tab saved the `g:price` prefix `AUD `.
 *
 * Since 13.6.0 the feed resolves the placeholder when it is made, with the feed
 * currency. A saved code stays fixed, so a feed in another currency (WCML, Aelia,
 * CURCY or FOX) writes `12.00 AUD` for an amount in EUR.
 *
 * For each price row, this update changes a prefix or suffix that is only the
 * store currency code (with spaces) to the placeholder. It keeps the position of
 * the space and collapses a run of spaces to one. A price row is a channel
 * catalog row that has `{{CURRENCY}}` in the prefix or suffix, or that suggests
 * a price source (`woo_suggest` ends in `price`, for example `g:sale_price`). A
 * user can type the store currency on such a row, for example ` AUD` on
 * `g:sale_price`, and that code is also wrong on a feed in another currency.
 *
 * - A feed in the store currency writes the same price and code as before. The
 *   legacy double space becomes one space.
 * - An affix with another code (for example a ` EUR` that the user typed) does
 *   not change.
 * - A row that is not a price row (for example `g:title`) does not change.
 *
 * The store currency is the saved `woocommerce_currency` option. A currency
 * switcher filters `get_woocommerce_currency()` with the currency of the visitor,
 * and this update can run on a front-end request.
 *
 * Both storage shapes are updated, as in `Version_13_5_8_Idealo_Feed_Name_Update`:
 * `adt_feed_attributes` (rows keyed `feed_name`) and the legacy `adt_attributes`
 * (rows keyed `attribute`).
 *
 * ROLLBACK. 13.5.9 and earlier do not replace the placeholder when the feed is
 * made, so after a rollback a changed row writes `12.00 {{CURRENCY}}`. The update
 * keeps a copy of each changed meta value in `adt_feed_attributes_pre_13_6_0` and
 * `adt_attributes_pre_13_6_0`.
 *
 * KNOWN LIMITATIONS.
 *
 * - The update uses the store currency when it runs. A feed saved before the
 *   store currency changed keeps the old code.
 * - A feed that is imported from an older version after this update ran keeps
 *   its saved code.
 *
 * Gating/idempotency live in Abstract_Update.
 *
 * @since 13.6.0
 */
class Version_13_6_0_Currency_Affix_Update extends Abstract_Update {

    /**
     * Per-blog option name flagging this migration as complete.
     *
     * @since 13.6.0
     *
     * @var string
     */
    const MIGRATION_FLAG = 'adt_pfp_currency_affix_update_13_6_0_done';

    /**
     * The placeholder the feed replaces with the feed currency.
     *
     * @since 13.6.0
     *
     * @var string
     */
    const PLACEHOLDER = '{{CURRENCY}}';

    /**
     * Suffix of the meta key that keeps a copy of the rows before this update.
     *
     * For example `adt_attributes_pre_13_6_0` keeps the old `adt_attributes` rows.
     *
     * @since 13.6.0
     *
     * @var string
     */
    const BACKUP_META_SUFFIX = '_pre_13_6_0';

    /**
     * Put the placeholder back in the price rows of every feed.
     *
     * Returns `false` when the store currency is not set or the feed lookup
     * failed, so `Abstract_Update` leaves the flag unset and tries again.
     *
     * @since 13.6.0
     * @access public
     *
     * @return bool|void False when the update did not complete.
     */
    public function update() {
        global $wpdb;

        $store_currency = $this->get_store_currency();
        if ( '' === $store_currency ) {
            return false;
        }

        $feeds = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT p.ID AS id, m.meta_value AS channel_hash
                   FROM {$wpdb->posts} p
                   INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s
                  WHERE p.post_type = %s",
                Product_Feed::META_PREFIX . 'channel_hash',
                Product_Feed::POST_TYPE
            )
        );

        if ( ! empty( $wpdb->last_error ) ) {
            return false;
        }

        foreach ( $feeds as $feed ) {
            $price_rows = $this->get_currency_feed_names( (string) $feed->channel_hash );
            if ( empty( $price_rows ) ) {
                continue;
            }

            $this->restore_rows( (int) $feed->id, 'feed_attributes', 'feed_name', $price_rows, $store_currency );
            $this->restore_rows( (int) $feed->id, 'attributes', 'attribute', $price_rows, $store_currency );
        }
    }

    /**
     * Get the store base currency, without the currency switcher filters.
     *
     * WCML filters the option itself, so its own unfiltered getter is used when
     * WCML is active.
     *
     * @since 13.6.0
     * @access private
     *
     * @return string The currency code, or an empty string when it is not set.
     */
    private function get_store_currency() {
        $currency = function_exists( 'wcml_get_woocommerce_currency_option' )
            ? wcml_get_woocommerce_currency_option()
            : get_option( 'woocommerce_currency' );

        return is_string( $currency ) ? trim( $currency ) : '';
    }

    /**
     * Get the feed names of the price rows of a channel.
     *
     * A price row has the placeholder in its catalog prefix or suffix, or its
     * catalog `woo_suggest` ends in `price` (`price`, `sale_price`,
     * `regular_price`, `offer_price` and so on, but not
     * `sale_price_effective_date`).
     *
     * @since 13.6.0
     * @access private
     *
     * @param string $channel_hash The feed's stored channel hash.
     * @return array<string,bool> Feed name => true.
     */
    private function get_currency_feed_names( $channel_hash ) {
        if ( '' === $channel_hash ) {
            return array();
        }

        $channel = Product_Feed_Helper::get_channel_from_legacy_channel_hash( $channel_hash );
        if ( ! is_array( $channel ) || empty( $channel['fields'] ) ) {
            return array();
        }

        $feed_names = array();
        foreach ( Product_Feed_Helper::get_channel_attribute_catalog( (string) $channel['fields'] ) as $group ) {
            if ( ! is_array( $group ) ) {
                continue;
            }

            foreach ( $group as $channel_attribute ) {
                if ( ! is_array( $channel_attribute ) || empty( $channel_attribute['feed_name'] ) ) {
                    continue;
                }

                $suggests_price = isset( $channel_attribute['woo_suggest'] ) && 1 === preg_match( '/price$/', (string) $channel_attribute['woo_suggest'] );
                $has_currency   = false !== strpos( (string) ( $channel_attribute['prefix'] ?? '' ) . (string) ( $channel_attribute['suffix'] ?? '' ), self::PLACEHOLDER );

                if ( $suggests_price || $has_currency ) {
                    $feed_names[ (string) $channel_attribute['feed_name'] ] = true;
                }
            }
        }

        return $feed_names;
    }

    /**
     * Put the placeholder back in the rows of one attribute meta value.
     *
     * Writes only when a row changed. Before the write, it keeps a copy of the
     * old rows in the meta key with the `_pre_13_6_0` suffix.
     *
     * @since 13.6.0
     * @access private
     *
     * @param int    $feed_id        The feed post ID.
     * @param string $meta_key       The unprefixed meta key that holds the rows.
     * @param string $name_key       The row key that holds the output field name.
     * @param array  $price_rows     The feed names of the rows to update, as keys.
     * @param string $store_currency The store currency code.
     */
    private function restore_rows( $feed_id, $meta_key, $name_key, array $price_rows, $store_currency ) {
        $rows = Helper::get_post_meta_safely( $feed_id, Product_Feed::META_PREFIX . $meta_key );
        if ( ! is_array( $rows ) ) {
            return;
        }

        $original = $rows;
        $changed  = false;
        foreach ( $rows as $index => $row ) {
            if ( ! is_array( $row ) || ! isset( $row[ $name_key ] ) || ! isset( $price_rows[ (string) $row[ $name_key ] ] ) ) {
                continue;
            }

            foreach ( array( 'prefix', 'suffix' ) as $affix ) {
                if ( ! isset( $row[ $affix ] ) || ! is_string( $row[ $affix ] ) || trim( $row[ $affix ] ) !== $store_currency ) {
                    continue;
                }

                // Keep the space before or after the code, for a suffix or a prefix.
                $rows[ $index ][ $affix ] = str_replace( $store_currency, self::PLACEHOLDER, (string) preg_replace( '/\s+/', ' ', $row[ $affix ] ) );
                $changed                  = true;
            }
        }

        if ( $changed ) {
            /*
             * Keep a copy of the old rows. 13.5.x does not replace the placeholder, so
             * after a rollback the user can put this copy back. The copy is added
             * once: a second run does not write over it.
             */
            add_post_meta( $feed_id, Product_Feed::META_PREFIX . $meta_key . self::BACKUP_META_SUFFIX, wp_slash( $original ), true );

            // update_post_meta() unslashes the value, so slash it to keep a backslash in a row.
            update_post_meta( $feed_id, Product_Feed::META_PREFIX . $meta_key, wp_slash( $rows ) );
        }
    }
}
