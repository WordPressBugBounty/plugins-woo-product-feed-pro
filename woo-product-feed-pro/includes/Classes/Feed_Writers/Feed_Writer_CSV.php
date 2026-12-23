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
use AdTribes\PFP\Classes\Repeatable_Attributes;
use AdTribes\PFP\Classes\Sub_Attribute_Resolver;
use AdTribes\PFP\Factories\Product_Feed;

/**
 * CSV Feed Writer class.
 *
 * Serializes a migrated (`feed_attributes`) feed's configured sub-attribute
 * groups into the single CSV/TSV cell their parent attribute owns, in the format
 * the legacy path already emits: groups joined by `||`, values joined by `:`.
 *
 * Reached through the dispatch fork in the CSV row builder and, for the
 * split-group channels (the `adt_csv_split_group_channels` filter), through the
 * header composition (`write_header()`) and the final column expansion
 * (`expand_split_columns()`). Unmigrated feeds and every non-Google channel keep
 * the legacy path untouched.
 *
 * SCOPE. This writer refines the cells of nested parents on a row the legacy
 * builder has already assembled. It does not re-assemble the row:
 *
 * - The column order is the legacy order by construction, because the writer only
 *   ever replaces a cell in place. That order is the Facebook DRM contract - Elite
 *   reads `$pieces_row` by position.
 *   The split-group channels (since 13.6.0) are no exception while the
 *   row filters run: `write_row()` keeps one cell per mapping row, and only
 *   `expand_split_columns()`, called after every positional consumer, adds a
 *   column per extra group. `write_header()` names the final columns.
 * - Every non-nested cell is still built by the legacy branch chain, which reads
 *   the legacy-shaped rows the compat accessor resolves for a migrated feed. There
 *   is nothing to port: the same code produces the same bytes for both schemas.
 * - `adt_product_feed_csv_header` and `adt_product_feed_csv_row_data` keep their
 *   existing call sites, which already hand out the legacy shape. See the class
 *   docs of `write_row()`.
 *
 * @since 13.5.8
 */
class Feed_Writer_CSV extends Abstract_Class {

    use Singleton_Trait;

    /**
     * Delimiter between two serialized sub-attribute groups.
     *
     * Matches the legacy CSV shipping flatten, which joins zone rows with `||`
     * (`classes/class-get-products.php`, the array arm of the CSV row builder).
     *
     * @since 13.5.8
     */
    const GROUP_DELIMITER = '||';

    /**
     * Delimiter between two values inside one serialized group.
     *
     * @since 13.5.8
     */
    const VALUE_DELIMITER = ':';

    /**
     * Group parents that carry free text and follow Google's text-feed group syntax.
     *
     * Their values are questions, answers and variant names, so they can hold the
     * `:` and `,` delimiters themselves. Google's text format for these attributes
     * joins groups with `,` and quotes a value that holds a reserved character.
     *
     * @since 13.5.9
     */
    const QUOTED_GROUP_PARENTS = array( 'g:variant_option', 'g:question_and_answer', 'g:related_product' );

    /**
     * Delimiter between two groups of a QUOTED_GROUP_PARENTS cell.
     *
     * @since 13.5.9
     */
    const QUOTED_GROUP_DELIMITER = ',';

    /**
     * The feed instance the memoized nested parent rows were derived from.
     *
     * Held as the object, not as an id. Keeping the reference makes the identity
     * test below exact: the object cannot be collected while this property points
     * at it, so its identity can never be reused by a later feed.
     *
     * @since 13.5.8
     * @var Product_Feed|null
     */
    private $nested_attributes_feed = null;

    /**
     * Nested parent rows for the feed instance in `$nested_attributes_feed`.
     *
     * @since 13.5.8
     * @var array
     */
    private $nested_attributes_cache = array();

    /**
     * The extra group cells of the row `write_row()` returned last, keyed by column index.
     *
     * A split-group parent takes one column per configured group. The row
     * filters (`adt_product_feed_csv_row_data`, the Elite rules) and the
     * `identifier_exists` calculation read the row by mapping-row position, so
     * `write_row()` keeps the first group in the parent's own cell and holds the
     * rest here until `expand_split_columns()` adds them.
     *
     * @since 13.6.0
     * @var array
     */
    private $pending_split_cells = array();

    /**
     * The cell count of the row `write_row()` returned last, when it held split cells.
     *
     * A row filter between `write_row()` and `expand_split_columns()` can add or
     * remove cells. The held cells are keyed by column index, so they only fit a row
     * of the same length.
     *
     * @since 13.6.0
     * @var int
     */
    private $pending_row_length = 0;

    /**
     * Replace the cell of every configured nested parent with its serialized groups.
     *
     * `$attributes` is the legacy-shaped config the row was built from - the
     * `adt_feed_get_attributes` output, one entry per column, in column order.
     * It is not the raw `feed_attributes` value: the writer needs the same list
     * the legacy builder walked, or a column index would not name the same
     * attribute. The `feed_attributes` rows are read off `$feed`.
     *
     * The two CSV hooks stay where they are, in the monolith. Both already receive
     * the legacy shape for a migrated feed, because the header composition and the
     * row builder both read `$feed->attributes` through the compat accessor, and
     * `adt_product_feed_csv_row_data` still fires once, on the row this writer
     * returns. Firing them from here instead would fork a second call site for each
     * one and would drop the `adt_feed_get_attributes` filter that the monolith
     * applies to the config it passes.
     *
     * A parent whose `feed_name` repeats takes its groups on the FIRST matching
     * column only. `Sub_Attribute_Resolver::apply_to_payload()` resolves a repeated
     * name the same way, so the CSV and the XML paths agree on which occurrence
     * carries the nested value.
     *
     * Since 13.6.0, a split-group feed still gets one cell per mapping row here:
     * the parent cell holds its first configured group (all groups joined for a
     * `zones_auto` parent), and the other groups wait
     * for `expand_split_columns()`, so every positional consumer between the two
     * calls reads the columns it expects.
     *
     * @since 13.5.8
     *
     * @param array        $row          The row the legacy builder assembled, indexed by column position.
     * @param array        $attributes   The legacy-shaped attribute config, one entry per column, in column order.
     * @param array        $product_data The assembled product data for the current product.
     * @param Product_Feed $feed         The product feed instance.
     * @return array The row, with each configured nested parent's cell replaced. Column order is unchanged.
     */
    public function write_row( array $row, array $attributes, array $product_data, Product_Feed $feed ): array {
        // Held cells belong to one row only, so an early return must not leave the last row's cells.
        $this->pending_split_cells = array();
        $this->pending_row_length  = 0;

        $nested = $this->get_nested_attributes( $feed );
        if ( empty( $nested ) ) {
            return $row;
        }

        $columns = array_values( $attributes );

        /*
         * The legacy builder assembles the row as one quoted string and splits it
         * on "','", so a cell whose own value holds that sequence splits into two
         * columns and every later column shifts. A shifted row is already broken
         * output, and writing into a computed index would then overwrite a
         * different attribute's cell, so leave the row exactly as legacy built it.
         */
        $split_groups = self::splits_groups( $feed );

        if ( count( $row ) !== count( $columns ) ) {
            if ( $split_groups ) {
                self::log_unexpanded_row( $feed, 'the row has a different cell count than the attribute config' );
            }
            return $row;
        }

        foreach ( $this->get_parent_columns( $columns, $nested ) as $index => $feed_name ) {
            /*
             * The row is a contiguous list, because it comes straight out of
             * explode(). Assigning a key it does not hold would append the cell to
             * the end of the row instead of replacing a column, so skip rather than
             * move an attribute's value to the wrong position.
             */
            if ( ! array_key_exists( $index, $row ) ) {
                continue;
            }

            $attribute = $nested[ $feed_name ];

            if ( $split_groups && ! self::is_zones_auto( $attribute ) ) {
                $group_cells   = $this->serialize_split_groups( $attribute, $product_data, $feed );
                $row[ $index ] = (string) array_shift( $group_cells );

                $this->pending_split_cells[ $index ] = $group_cells;
                continue;
            }

            /*
             * Raw affixes. The legacy CSV row builder concatenates a row's Prefix and
             * Suffix raw on every arm, while the legacy XML marker builder sanitizes
             * each affix on the `g:shipping` price arm - and sanitize_text_field()
             * trims, so a ' AUD' suffix loses its space there. Passing true keeps a
             * migrated CSV price reading '5.99 AUD', which is what legacy CSV emits
             * and what Google's shipping price format wants.
             */
            $groups = Sub_Attribute_Resolver::resolve( $attribute, $product_data, $feed, true );

            $row[ $index ] = $this->serialize_groups( $groups, $attribute, $feed );
        }

        if ( ! empty( $this->pending_split_cells ) ) {
            $this->pending_row_length = count( $row );
        }

        return $row;
    }

    /**
     * Add the extra group columns that `write_row()` held back for this row.
     *
     * Call it once per row, after the row filters and the other positional
     * consumers and right before the row is written. Each held cell goes in after
     * its parent's first group cell, so the row matches the `write_header()` columns.
     * A feed whose channel does not split groups has nothing held, and its row comes
     * back unchanged. A row whose cell count a filter changed also comes back
     * unchanged, because the held cells would land in the wrong columns.
     *
     * @since 13.6.0
     *
     * @param array $row The final row, one cell per mapping row.
     * @return array The row, with one cell per configured group for every split parent.
     */
    public function expand_split_columns( array $row ): array {
        $pending                   = $this->pending_split_cells;
        $row_length                = $this->pending_row_length;
        $this->pending_split_cells = array();
        $this->pending_row_length  = 0;

        if ( empty( $pending ) ) {
            return $row;
        }

        if ( count( $row ) !== $row_length ) {
            // Held cells mean `write_row()` read this feed's nested rows, so the memo holds the feed.
            self::log_unexpanded_row( $this->nested_attributes_feed, 'a row filter changed the cell count' );
            return $row;
        }

        // From the last column back, so an earlier index still names the same column.
        krsort( $pending );
        foreach ( $pending as $index => $group_cells ) {
            if ( ! empty( $group_cells ) && array_key_exists( $index, $row ) ) {
                array_splice( $row, $index + 1, 0, $group_cells );
            }
        }

        return $row;
    }

    /**
     * Get the header row of a feed whose channel writes every group in its own column.
     *
     * Mirrors `write_row()` for a split-group feed: the first column of each
     * configured nested parent becomes one column per configured group, named after
     * the parent and the group's sub-attributes, for example
     * `vehicle_fulfillment(option:store_code)`. A `zones_auto` parent and every
     * other column keep one column with its name.
     *
     * @since 13.6.0
     *
     * @param array        $attributes The legacy-shaped attribute config, one entry per column, in column order.
     * @param Product_Feed $feed       The product feed instance.
     * @return array|null The header cells, or null when the feed's channel does not split groups.
     */
    public function write_header( array $attributes, Product_Feed $feed ): ?array {
        if ( ! self::splits_groups( $feed ) ) {
            return null;
        }

        $columns = array_values( $attributes );
        $nested  = $this->get_nested_attributes( $feed );
        $parents = $this->get_parent_columns( $columns, $nested );
        $cells   = array();

        foreach ( $columns as $index => $column ) {
            $feed_name = self::get_column_feed_name( $column );

            // A zones_auto parent keeps one joined column: its one template becomes a group per shipping zone.
            if ( ! isset( $parents[ $index ] ) || self::is_zones_auto( $nested[ $feed_name ] ) ) {
                $cells[] = $feed_name;
                continue;
            }

            foreach ( (array) $nested[ $feed_name ]['sub_attributes'] as $template ) {
                $cells[] = $this->get_group_header( $feed_name, (array) $template );
            }
        }

        return $cells;
    }

    /**
     * Get the column of each configured nested parent.
     *
     * `write_row()` and `write_header()` share it, so the header and the rows
     * always pick the same column. A parent whose `feed_name` repeats takes the
     * FIRST matching column only.
     *
     * @since 13.6.0
     *
     * @param array $columns The legacy-shaped attribute config, as a list in column order.
     * @param array $nested  The feed's nested parent rows, keyed by `feed_name`.
     * @return array The parent `feed_name` of each parent column, keyed by column index.
     */
    private function get_parent_columns( array $columns, array $nested ): array {
        $parents = array();

        foreach ( $columns as $index => $column ) {
            $feed_name = self::get_column_feed_name( $column );

            if ( '' !== $feed_name && isset( $nested[ $feed_name ] ) && ! in_array( $feed_name, $parents, true ) ) {
                $parents[ $index ] = $feed_name;
            }
        }

        return $parents;
    }

    /**
     * Get the output tag of one column of the legacy-shaped attribute config.
     *
     * @since 13.6.0
     *
     * @param mixed $column One entry of the legacy-shaped attribute config.
     * @return string The output tag, or an empty string when the entry has none.
     */
    private static function get_column_feed_name( $column ): string {
        return is_array( $column ) && isset( $column['attribute'] ) ? (string) $column['attribute'] : '';
    }

    /**
     * Whether a nested parent writes one group per shipping zone.
     *
     * A `zones_auto` parent, such as `g:shipping`, has one template that
     * `Sub_Attribute_Resolver::resolve()` repeats for each shipping zone. The
     * number of groups changes per product, so a split-group feed keeps the parent
     * in one column with the groups joined, the same as every other feed.
     *
     * @since 13.6.0
     *
     * @param array $attribute The parent's `feed_attributes` row.
     * @return bool True for a `zones_auto` parent.
     */
    private static function is_zones_auto( array $attribute ): bool {
        return ! empty( $attribute['zones_auto'] );
    }

    /**
     * Log a split-group row that keeps one cell per mapping row.
     *
     * The header of a split-group feed has one column per configured group. A row
     * that does not get its extra group cells has fewer cells than the header, so
     * each later value is in the wrong column. Logs once per feed in a request, so a
     * large feed does not write one entry per product, and a second feed in the same
     * queue run still logs.
     *
     * @since 13.6.0
     *
     * @param Product_Feed|null $feed   The product feed instance, when known.
     * @param string            $reason Why the row was not expanded.
     */
    private static function log_unexpanded_row( ?Product_Feed $feed, string $reason ): void {
        static $logged = array();

        $feed_id = null !== $feed ? (int) $feed->id : 0;

        if ( isset( $logged[ $feed_id ] ) || ! function_exists( 'wc_get_logger' ) ) {
            return;
        }

        $logged[ $feed_id ] = true;

        wc_get_logger()->warning(
            sprintf(
                'Split-group CSV row written without its extra group columns%s: %s. Later columns in this row do not match the header.',
                null !== $feed ? ' (feed ' . $feed->id . ')' : '',
                $reason
            ),
            array( 'source' => 'woo-product-feed-pro' )
        );
    }

    /**
     * Whether a feed's channel writes every group in its own column.
     *
     * @since 13.6.0
     *
     * @param Product_Feed $feed The product feed instance.
     * @return bool True for a channel in the `adt_csv_split_group_channels` filter.
     */
    private static function splits_groups( Product_Feed $feed ): bool {
        /**
         * Filter the channels whose text feeds write every group in its own column.
         *
         * A split-group channel names the sub-attributes in the column header and
         * repeats the column once per group, as Google's vehicle ads text format
         * asks (https://support.google.com/merchants/answer/14154094):
         *
         *     vehicle_fulfillment(option)   vehicle_fulfillment(option:store_code)
         *     online                        in_store:1111
         *
         * Each cell then holds one group, with one position per header name, so an
         * empty sub-attribute keeps its position (`48:899.00 USD::finance:3.9`). A
         * value that holds a reserved character is quoted, for example
         * `in_store:"2222:2"`.
         *
         * Applies only to a feed that writes through this class: a migrated feed whose
         * channel `taxonomy` is `google_shopping` (see `uses_new_writer()`). Every other
         * feed and channel keeps one column per attribute with the groups joined into
         * it, which is what its existing feeds already contain.
         *
         * @since 13.6.0
         *
         * @param array $channels Channel keys (the channel `fields` value). Empty by default.
         * @return array Channel keys.
         */
        $channels = (array) apply_filters( 'adt_csv_split_group_channels', array() );

        return in_array( (string) $feed->get_channel( 'fields' ), $channels, true );
    }

    /**
     * Get the named column header of one configured group.
     *
     * The `g:` prefix is left out, as `woosea_create_csvtxt_feed()` strips it from
     * every other header cell of a text feed.
     *
     * @since 13.6.0
     *
     * @param string $feed_name The parent output tag, e.g. `g:vehicle_fulfillment`.
     * @param array  $template  One configured group: a list of sub-attribute rows.
     * @return string The header, e.g. `vehicle_fulfillment(option:store_code)`.
     */
    private function get_group_header( string $feed_name, array $template ): string {
        $tags = array();

        foreach ( $template as $sub ) {
            if ( is_array( $sub ) && ! empty( $sub['tag'] ) ) {
                $tags[] = Sub_Attribute_Resolver::strip_namespace_prefix( (string) $sub['tag'] );
            }
        }

        return Sub_Attribute_Resolver::strip_namespace_prefix( $feed_name ) . '(' . implode( self::VALUE_DELIMITER, $tags ) . ')';
    }

    /**
     * Serialize each configured group of a parent into its own cell.
     *
     * Every configured group is resolved on its own, so a group that resolves to
     * nothing for this product leaves an empty cell and the next group stays under
     * its own header. A resolved group keeps one position per sub-attribute, empty
     * ones included, to match the header that names them.
     *
     * @since 13.6.0
     *
     * @param array        $attribute    The parent's `feed_attributes` row.
     * @param array        $product_data The assembled product data for the current product.
     * @param Product_Feed $feed         The product feed instance.
     * @return array One cell per configured group, in the configured order.
     */
    private function serialize_split_groups( array $attribute, array $product_data, Product_Feed $feed ): array {
        $cells = array();

        foreach ( (array) $attribute['sub_attributes'] as $template ) {
            $groups = Sub_Attribute_Resolver::resolve(
                array_merge( $attribute, array( 'sub_attributes' => array( $template ) ) ),
                $product_data,
                $feed,
                true
            );

            $values = array();
            foreach ( isset( $groups[0] ) ? (array) $groups[0] : array() as $sub ) {
                if ( is_array( $sub ) && ! empty( $sub['tag'] ) ) {
                    $values[] = $this->quote_group_value( isset( $sub['value'] ) ? (string) $sub['value'] : '' );
                }
            }

            // A group whose every value resolved empty writes an empty cell, not bare delimiters.
            $cell = '' === implode( '', $values ) ? '' : trim( implode( self::VALUE_DELIMITER, $values ) );

            /*
             * The serialize_groups() filter, fired once per group cell on a
             * split-group feed: $cell holds one group, and $groups holds
             * that group only.
             */
            $cells[] = (string) apply_filters( 'adt_csv_sub_attribute_format', $cell, $groups, $attribute, $feed );
        }

        return $cells;
    }

    /**
     * Collect the feed's nested parent attributes, keyed by `feed_name`.
     *
     * Only a row that actually carries `sub_attributes` is collected. A migrated
     * parent with none - `g:product_detail` and the other marker-driven parents,
     * which the migrator deliberately leaves unseeded - keeps the legacy cell its
     * own branch builds.
     *
     * Memoized against the `$feed` OBJECT, because the result is feed
     * configuration and `write_row()` asks for it once per product. It is not
     * memoized against the feed id: this class is a singleton, so a memo keyed by
     * id outlives the batch that filled it, and `Cron` loads a fresh `Product_Feed`
     * from the database on every batch tick. An admin who saves a field-mapping
     * change while a large catalog is still generating would then keep the old
     * mapping for every remaining batch in that queue-runner request. Every product
     * in one tick shares one `$feed` object, so the object test keeps the whole
     * per-tick saving and re-derives as soon as the next tick loads its own feed.
     *
     * @since 13.5.8
     *
     * @param Product_Feed $feed The product feed instance.
     * @return array The nested parent rows, keyed by `feed_name`. First occurrence wins.
     */
    private function get_nested_attributes( Product_Feed $feed ): array {
        if ( $this->nested_attributes_feed === $feed ) {
            return $this->nested_attributes_cache;
        }

        $feed_attributes = $feed->feed_attributes;
        if ( ! is_array( $feed_attributes ) ) {
            return array();
        }

        $nested        = array();
        $repeat_limits = Repeatable_Attributes::get_limits( (string) $feed->channel_hash );

        foreach ( $feed_attributes as $attribute ) {
            if ( ! is_array( $attribute ) || empty( $attribute['sub_attributes'] ) ) {
                continue;
            }

            $feed_name = isset( $attribute['feed_name'] ) ? (string) $attribute['feed_name'] : '';

            if ( '' === $feed_name || isset( $nested[ $feed_name ] ) ) {
                continue;
            }

            /*
             * Scalar repeats (#1133) keep values two and up in untagged `sub_attributes`
             * groups. They are not nested groups: `to_legacy()` already expanded them
             * into their own columns, and resolving them would drop every untagged row
             * and blank the first column. `Sub_Attribute_Resolver::apply_to_payload()`
             * skips them for XML and JSONL with the same test.
             */
            if ( isset( $repeat_limits[ $feed_name ] ) && Repeatable_Attributes::get_repeat_groups( $attribute ) ) {
                continue;
            }

            $nested[ $feed_name ] = $attribute;
        }

        $this->nested_attributes_feed  = $feed;
        $this->nested_attributes_cache = $nested;

        return $nested;
    }

    /**
     * Serialize resolved sub-attribute groups into one cell.
     *
     * Two rules decide what an empty value does, and they are not the same rule:
     *
     * - A zone-driven parent (`zones_auto`, i.e. `g:shipping`) DROPS an empty
     *   value. `Shipping_Data` runs its rows through `array_filter()`, so the
     *   legacy cell already emits no position for a zone with no region -
     *   `US:10001:Standard:5.99`, not `US::10001:Standard:5.99`. The arity of the
     *   cell varies per zone on both paths.
     * - Every other parent KEEPS an empty position. Google reads a bare column
     *   header as the attribute's full positional order, so a `product_detail`
     *   group with no section name has to emit the leading placeholder -
     *   `:Warranty:1 year`, not `Warranty:1 year`. Collapsing it produces output
     *   that generates no error and only surfaces later as a Merchant Center
     *   diagnostic. See the `product_detail` note on #1039.
     *
     * A group whose every value resolved empty writes nothing at all, rather than a
     * cell of bare delimiters. `Feed_Writer_XML::write_nested()` omits the same
     * group for the same reason.
     *
     * The value is NOT escaped here. `woosea_create_csvtxt_feed()` owns the CSV
     * quoting for both paths.
     *
     * @since 13.5.8
     *
     * @param array        $groups    Resolved groups from `Sub_Attribute_Resolver::resolve()`.
     * @param array        $attribute The parent's `feed_attributes` row.
     * @param Product_Feed $feed      The product feed instance.
     * @return string The serialized cell.
     */
    private function serialize_groups( array $groups, array $attribute, Product_Feed $feed ): string {
        $drop_empty_positions = ! empty( $attribute['zones_auto'] );
        $quote_values         = isset( $attribute['feed_name'] ) && in_array( (string) $attribute['feed_name'], self::QUOTED_GROUP_PARENTS, true );
        $serialized_groups    = array();

        foreach ( $groups as $group ) {
            if ( ! is_array( $group ) ) {
                continue;
            }

            $values = array();
            foreach ( $group as $sub ) {
                if ( ! is_array( $sub ) || empty( $sub['tag'] ) ) {
                    continue;
                }

                $value = isset( $sub['value'] ) ? (string) $sub['value'] : '';

                if ( '' === $value && $drop_empty_positions ) {
                    continue;
                }

                $values[] = $quote_values ? $this->quote_group_value( $value ) : $value;
            }

            // Every position resolved empty - write nothing rather than delimiters.
            if ( '' === implode( '', $values ) ) {
                continue;
            }

            $serialized_groups[] = implode( self::VALUE_DELIMITER, $values );
        }

        // The legacy row builder trims every cell (`array_map( 'trim', $pieces_row )`),
        // so trim here too: a configured prefix of "USD " on the first value would
        // otherwise survive where the legacy cell lost it.
        $cell = trim( implode( $quote_values ? self::QUOTED_GROUP_DELIMITER : self::GROUP_DELIMITER, $serialized_groups ) );

        /**
         * Filter the serialized sub-attribute cell of one CSV/TSV column.
         *
         * Version 1 emits the default serialization only - groups joined by `||`,
         * values joined by `:` - which is the format the legacy CSV path already
         * produces. A channel whose CSV specification wants another shape overrides
         * it here.
         *
         * @since 13.5.8
         *
         * @param string       $cell      The serialized cell.
         * @param array        $groups    The resolved groups, each a list of `array( 'tag' => …, 'value' => … )` rows.
         * @param array        $attribute The parent's `feed_attributes` row, including its `sub_attributes` config.
         * @param Product_Feed $feed      The product feed instance.
         * @return string The cell to write.
         */
        return (string) apply_filters( 'adt_csv_sub_attribute_format', $cell, $groups, $attribute, $feed );
    }

    /**
     * Quote one group value for Google's text format: a value of a QUOTED_GROUP_PARENTS
     * group, or any group value of a split-group channel (since 13.6.0).
     *
     * A value that holds a comma, colon, double quote or backslash is wrapped in
     * double quotes, with each double quote doubled and each backslash escaped, as
     * Google's `question_and_answer` text examples show. Any other value is left
     * as it is, so `required_part:id:AZ7A` stays unquoted.
     *
     * @since 13.5.9
     *
     * @param string $value The resolved sub-attribute value.
     * @return string The value, quoted when it holds a reserved character.
     */
    private function quote_group_value( string $value ): string {
        if ( '' === $value || ! preg_match( '/[,:"\\\\]/', $value ) ) {
            return $value;
        }

        return '"' . str_replace( array( '\\', '"' ), array( '\\\\', '""' ), $value ) . '"';
    }

    /**
     * Whether a feed's CSV/TSV rows are written through this writer.
     *
     * Delegates to `Feed_Writer_XML::uses_new_writer()` on purpose. That method is
     * the epic's single dispatch predicate - a migrated feed on the Google Shopping
     * chain - and the XML fork, the nested JSONL payload and this fork all have to
     * answer it the same way. A second copy here would let the formats drift.
     *
     * @since 13.5.8
     *
     * @param Product_Feed $feed        The product feed instance.
     * @param array        $feed_config The feed's channel configuration.
     * @return bool True when the feed writes through this writer.
     */
    public static function uses_new_writer( Product_Feed $feed, $feed_config ): bool {
        return Feed_Writer_XML::uses_new_writer( $feed, $feed_config );
    }

    /**
     * Run the class.
     *
     * @since 13.5.8
     */
    public function run() {
        // No hooks needed for this writer class.
        // It's called directly from the feed generation dispatch fork.
    }
}
