<?php
/**
 * Trait to handle templates for filters and rules
 *
 * @package AdTribes\PFP\Traits
 * @since 1.0.0
 */

namespace AdTribes\PFP\Traits;

use AdTribes\PFP\Helpers\Helper;
use AdTribes\PFP\Classes\Product_Feed_Attributes;

defined( 'ABSPATH' ) || exit;

/**
 * Filters_Rules_Trait trait.
 */
trait Filters_Rules_Trait {

    /**
     * Legacy: GGet attributes.
     *
     * @deprecated 13.4.6 Use new attributes methods in REST/Filters_Rules.php
     *
     * @since 13.4.6
     * @access public
     *
     * @return array
     */
    protected function get_attributes() {
        $product_feed_attributes = new Product_Feed_Attributes();
        $attributes              = $product_feed_attributes->get_attributes();

        /**
         * Filter the attributes available in the filters/rules builder dropdowns.
         *
         * Fired here from the deprecated trait path with the same 4-argument signature
         * as the canonical REST call site (includes/REST/Filters_Rules.php) so callbacks
         * see one stable contract. This path has no channel/feed context, so $feed_channel
         * and $feed are null and $type is the non-injectable 'filters' value, preserving
         * the prior (no field-mapping/channel injection) behaviour.
         *
         * @since 13.4.6
         * @since 13.5.6 Added `$feed` as the 4th argument so extensions can enrich the
         *               attribute list with feed-specific values (e.g. field-mapping outputs).
         *
         * @param array             $attributes   Grouped attribute list keyed by group label.
         * @param string|null       $feed_channel The feed's channel `fields` value, or null for new feeds.
         * @param string            $type         One of 'filters', 'rules', or 'rules_then'.
         * @param Product_Feed|null $feed         The feed object, or null for new feeds.
         */
        return apply_filters( 'adt_pfp_get_filters_rules_attributes', $attributes, null, 'filters', null );
    }

    /**
     * Legacy: Get template for filter row.
     *
     * @deprecated 13.4.6 Use new filter row rendering methods.
     *
     * @param int   $row_count     Row count for the filter.
     * @param array $filter_data   Optional. Filter data for existing filter.
     * @return string HTML markup for filter row.
     */
    public function get_filter_template( $row_count, $filter_data = array() ) {
        // Legacy implementation.
        $criteria           = isset( $filter_data['criteria'] ) ? $filter_data['criteria'] : '';
        $condition          = isset( $filter_data['condition'] ) ? $filter_data['condition'] : '';
        $than               = isset( $filter_data['than'] ) ? $filter_data['than'] : '';
        $is_case_sensitive  = isset( $filter_data['cs'] ) && 'on' === $filter_data['cs'] ? true : false;
        $selected_attribute = isset( $filter_data['attribute'] ) ? $filter_data['attribute'] : '';

        ob_start();
        Helper::locate_admin_template(
            'filters-rules/filter-row.php',
            true,
            false,
            array(
                'row_count'          => $row_count,
                'attributes'         => $this->get_attributes(),
                'filter_data'        => $filter_data,
                'criteria'           => $criteria,
                'condition'          => $condition,
                'than'               => $than,
                'is_case_sensitive'  => $is_case_sensitive,
                'selected_attribute' => $selected_attribute,
            )
        );
        return ob_get_clean();
    }

    /**
     * Legacy: Get template for rule row.
     *
     * @deprecated 13.4.6 Use new rule row rendering methods.
     *
     * @param int   $row_count     Row count for the rule.
     * @param array $rule_data     Optional. Rule data for existing rule.
     * @return string HTML markup for rule row.
     */
    public function get_rule_template( $row_count, $rule_data = array() ) {
        // Legacy implementation.
        $criteria           = isset( $rule_data['criteria'] ) ? $rule_data['criteria'] : '';
        $condition          = isset( $rule_data['condition'] ) ? $rule_data['condition'] : '';
        $new_value          = isset( $rule_data['newvalue'] ) ? $rule_data['newvalue'] : '';
        $is_case_sensitive  = isset( $rule_data['cs'] ) && 'on' === $rule_data['cs'] ? true : false;
        $selected_attribute = isset( $rule_data['attribute'] ) ? $rule_data['attribute'] : '';
        $than_attribute     = isset( $rule_data['than_attribute'] ) ? $rule_data['than_attribute'] : '';

        ob_start();
        Helper::locate_admin_template(
            'filters-rules/rule-row.php',
            true,
            false,
            array(
                'row_count'          => $row_count,
                'attributes'         => $this->get_attributes(),
                'rule_data'          => $rule_data,
                'criteria'           => $criteria,
                'condition'          => $condition,
                'new_value'          => $new_value,
                'is_case_sensitive'  => $is_case_sensitive,
                'selected_attribute' => $selected_attribute,
                'than_attribute'     => $than_attribute,
            )
        );
        return ob_get_clean();
    }

    /**
     * Legacy: Get condition options HTML.
     *
     * @deprecated 13.4.6 Use new condition options rendering methods.
     *
     * @param string $selected Selected condition.
     * @param string $type     Filter or rule type.
     * @return string HTML for condition options.
     */
    public static function get_condition_options( $selected = '', $type = 'filter' ) {
        $conditions = self::get_condition_list( $type );
        $html       = '';

        // Backward compatibility for <=. Old version used =<.
        if ( '=<' === $selected ) {
            $selected = '<=';
        }

        foreach ( $conditions as $value => $label ) {
            $html .= '<option value="' . esc_attr( $value ) . '"' . selected( $selected, $value, false ) . '>' . esc_html( $label ) . '</option>';
        }

        return $html;
    }

    /**
     * Legacy: Get list of available conditions.
     *
     * @deprecated 13.4.6 Use new condition list methods.
     *
     * @param string $type Filter or rule type.
     * @return array Array of conditions.
     */
    public static function get_condition_list( $type = 'filter' ) {
        $conditions = array(
            'contains'    => __( 'contains', 'woo-product-feed-pro' ),
            'containsnot' => __( 'doesn\'t contain', 'woo-product-feed-pro' ),
            '='           => __( 'is equal to', 'woo-product-feed-pro' ),
            '!='          => __( 'is not equal to', 'woo-product-feed-pro' ),
            '>'           => __( 'is greater than', 'woo-product-feed-pro' ),
            '>='          => __( 'is greater or equal to', 'woo-product-feed-pro' ),
            '<'           => __( 'is less than', 'woo-product-feed-pro' ),
            '<='          => __( 'is less or equal to', 'woo-product-feed-pro' ),
            'empty'       => __( 'is empty', 'woo-product-feed-pro' ),
            'notempty'    => __( 'is not empty', 'woo-product-feed-pro' ),
        );

        // Add additional conditions for rules.
        if ( 'rule' === $type ) {
            $rule_conditions = array(
                'multiply'    => __( 'multiply', 'woo-product-feed-pro' ),
                'divide'      => __( 'divide', 'woo-product-feed-pro' ),
                'plus'        => __( 'plus', 'woo-product-feed-pro' ),
                'minus'       => __( 'minus', 'woo-product-feed-pro' ),
                'findreplace' => __( 'find and replace', 'woo-product-feed-pro' ),
            );

            $conditions = array_merge( $conditions, $rule_conditions );
        }

        return $conditions;
    }

    /**
     * Legacy: Get action options HTML.
     *
     * @deprecated 13.4.6 Use new action options rendering methods.
     *
     * @param string $selected Selected action.
     * @return string HTML for action options.
     */
    public static function get_action_options( $selected = '' ) {
        $actions = array(
            'exclude'      => __( 'Exclude', 'woo-product-feed-pro' ),
            'include_only' => __( 'Include only', 'woo-product-feed-pro' ),
        );

        $html = '<optgroup label="' . esc_attr__( 'Action', 'woo-product-feed-pro' ) . '">';

        foreach ( $actions as $value => $label ) {
            $html .= '<option value="' . esc_attr( $value ) . '"' . selected( $selected, $value, false ) . '>' . esc_html( $label ) . '</option>';
        }

        $html .= '</optgroup>';

        return $html;
    }

    /**
     * Get the category hierarchy.
     *
     * @since 13.4.4.1
     * @since 13.6.0 Add the `$apply_filter` parameter.
     * @access private
     *
     * @param string $value The value to get the category hierarchy for.
     * @param string $attribute The attribute to get the category hierarchy for.
     * @param array  $data The data to get the category hierarchy for.
     * @param bool   $apply_filter Whether to apply the category slugs filter. Pass false when the value goes to the feed output.
     * @return string|string[] The category slugs, or the value when the attribute is not a category attribute or the product has no categories.
     */
    public function maybe_get_category_hierarchy( $value, $attribute, $data, $apply_filter = true ) {
        $categories_attributes = array( 'categories', 'raw_categories' );
        if ( in_array( $attribute, $categories_attributes, true ) ) {
            $value = $this->get_category_hierarchy( $value, $data, $apply_filter );
        }

        return $value;
    }

    /**
     * Get the category hierarchy.
     *
     * @since 13.4.4.1
     * @since 13.6.0 Add the `$apply_filter` parameter.
     * @access private
     *
     * @param string $value The value to get the category hierarchy for.
     * @param array  $data The data to get the category hierarchy for.
     * @param bool   $apply_filter Whether to apply the category slugs filter. Pass false when the value goes to the feed output.
     * @return string|string[] The category slugs, or the value when the product has no categories.
     */
    public function get_category_hierarchy( $value, $data, $apply_filter = true ) {
        list( $product, $categories ) = $this->get_category_product_and_term_ids( $data );

        if ( empty( $categories ) ) {
            return $value;
        }

        $category_hierarchy = array();
        foreach ( $categories as $category ) {
            $category_hierarchy[] = get_term( $category, 'product_cat' )->slug;
        }

        if ( ! $apply_filter ) {
            return $category_hierarchy;
        }

        /**
         * Filter the category slugs that a category filter or rule compares to its value.
         *
         * A translation add-on can add the slugs of the categories in other languages.
         * Then a filter or rule saved for a category in one language matches a product in another language.
         * For a negative rule condition, the filter also runs once for each category, with its one slug and its one term ID.
         * Add slugs only for the term IDs in `$categories`. Do not add slugs for other categories of the product.
         *
         * @since 13.6.0
         *
         * @param string[]    $category_hierarchy The category slugs of the product.
         * @param \WC_Product $product            The product. For a variation, this is the variation.
         * @param int[]       $categories         The category term IDs of the product. For a variation, these are the term IDs of the parent.
         */
        return apply_filters( 'adt_pfp_filters_rules_category_slugs', $category_hierarchy, $product, $categories );
    }

    /**
     * Get the product and its category term IDs for the category hierarchy.
     *
     * @since 13.6.0
     * @access private
     *
     * @param array $data The product data.
     * @return array The product (null when not found) and its category term IDs. For a variation, the term IDs of the parent.
     */
    public function get_category_product_and_term_ids( $data ) {
        $product_id = $data['id'] ?? 0;
        $product    = $product_id ? wc_get_product( $product_id ) : false;
        if ( ! $product ) {
            return array( null, array() );
        }

        $categories = array();
        if ( $product->is_type( 'variation' ) ) {
            $parent_product = wc_get_product( $product->get_parent_id() );
            if ( $parent_product ) {
                $categories = $parent_product->get_category_ids();
            }
        } else {
            $categories = $product->get_category_ids();
        }

        return array( $product, $categories );
    }

    /**
     * Check a rule condition on the categories with the slugs that the category slugs filter added.
     *
     * A rule meets a condition when any slug of the product meets it. For a negative condition (not equals,
     * not contains), a translated product must get the same result as the product in the default language.
     * So the slugs go in one group for each product category: the category slug and the slugs that the filter
     * adds for that category. The condition is met when all the slugs of at least one group meet it.
     *
     * @since 13.6.0
     * @access private
     *
     * @param bool     $is_met          Whether the condition is met for the category slugs of the product.
     * @param string   $condition       The rule condition.
     * @param string   $attribute       The rule attribute.
     * @param array    $data            The product data.
     * @param callable $meets_condition Gets one slug and returns whether it meets the condition.
     * @return bool Whether the condition is met.
     */
    public function category_condition_is_met( $is_met, $condition, $attribute, $data, $meets_condition ) {
        $negative_conditions = array( 'not_equals', 'not_contains', '!=', 'containsnot' );
        if (
            ! $is_met
            || ! in_array( $condition, $negative_conditions, true )
            || ! in_array( $attribute, array( 'categories', 'raw_categories' ), true )
            || ! has_filter( 'adt_pfp_filters_rules_category_slugs' )
        ) {
            return $is_met;
        }

        list( $product, $categories ) = $this->get_category_product_and_term_ids( $data );
        if ( empty( $categories ) ) {
            return $is_met;
        }

        foreach ( $categories as $term_id ) {
            $term = get_term( $term_id, 'product_cat' );
            if ( ! $term instanceof \WP_Term ) {
                continue;
            }

            /** This filter is documented in get_category_hierarchy(). */
            $group = (array) apply_filters( 'adt_pfp_filters_rules_category_slugs', array( $term->slug ), $product, array( $term_id ) );
            if ( count( array_filter( $group, $meets_condition ) ) === count( $group ) ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Get the category slug.
     * Backward compatibility for category slug, for previous versions we used to use the category name.
     *
     * @since 13.4.4.1
     * @access private
     *
     * @param array  $filter_or_rule The filter or rule to get the category slug for.
     * @param string $attribute The attribute to get the category slug for.
     * @return array The filter with the category slug.
     */
    public function maybe_get_category_slug( $filter_or_rule, $attribute ) {
        $categories_attributes = array( 'categories', 'raw_categories' );
        if ( in_array( $attribute, $categories_attributes, true ) ) {
            $criteria = $filter_or_rule['criteria'] ?? '';

            // If the value is a category name, convert it to a slug.
            if ( is_string( $criteria ) && ! empty( $criteria ) ) {
                $term = get_term_by( 'name', $criteria, 'product_cat' );
                if ( $term && ! is_wp_error( $term ) ) {
                    $filter_or_rule['criteria'] = $term->slug;
                }
            }
        }
        return $filter_or_rule;
    }
}
