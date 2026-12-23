<?php
/**
 * Author: Rymera Web Co.
 *
 * @package AdTribes\PFP\Classes
 */

namespace AdTribes\PFP\Classes;

use AdTribes\PFP\Abstracts\Abstract_Class;
use AdTribes\PFP\Traits\Singleton_Trait;
use AdTribes\PFP\Helpers\Helper;

/**
 * Handles Facebook Pixel client-side tracking.
 *
 * Outputs the Facebook Pixel snippet on the frontend for page views,
 * product views, cart events, category pages, and search results.
 *
 * @since 13.5.8
 */
class Facebook_Pixel extends Abstract_Class {

    use Singleton_Trait;

    /**
     * Facebook Pixel ID.
     *
     * @since 13.5.8
     * @access protected
     *
     * @var string
     */
    protected $pixel_id;

    /**
     * Output the Facebook Pixel snippet on the frontend.
     *
     * @since 13.5.8
     * @access public
     *
     * @param \WC_Product|null $product Optional product object.
     * @return void
     */
    public function add_facebook_pixel( $product = null ) {
        if ( ! class_exists( 'WooCommerce' ) ) {
            return;
        }

        // Pixel ID is shared by both client-side pixel and server-side CAPI.
        $this->pixel_id = get_option( 'adt_facebook_pixel_id' );

        if ( ! is_numeric( $this->pixel_id ) || $this->pixel_id <= 0 ) {
            return;
        }

        $event_id = uniqid( wp_rand(), true );
        $currency = get_woocommerce_currency();
        $event    = $this->resolve_page_event( $product, $event_id, $currency );

        // Client-side pixel (PRO feature, controlled by its own toggle).
        if ( 'yes' === get_option( 'adt_add_facebook_pixel' ) ) {
            $view_content = '';
            if ( $event ) {
                $view_content = $this->build_fbq_call( $event['method'], $event['event_name'], $event['event_data'], $event_id );
            }
            $this->output_pixel_snippet( $event_id, $view_content );
        }

        // Server-side tracking (Elite overrides for CAPI, controlled independently).
        $this->send_server_event( $event, $event_id );
    }

    /**
     * Fire an action after pixel event resolution for server-side tracking.
     *
     * Elite hooks into this to send Facebook Conversion API (CAPI) events.
     *
     * @since 13.5.8
     * @access protected
     *
     * @param array|null $event    Structured event array from resolve_page_event(), or null.
     * @param string     $event_id Unique event ID for deduplication.
     * @return void
     */
    protected function send_server_event( $event, $event_id ) {
        /**
         * Fires after a Facebook pixel event is resolved, allowing server-side
         * tracking (e.g. Conversions API) to send the same event data.
         *
         * @since 13.5.8
         *
         * @param array|null $event    Structured event array, or null for generic pages.
         * @param string     $event_id Unique event ID for deduplication.
         * @param string     $pixel_id The Facebook Pixel ID.
         */
        do_action( 'adt_pfp_after_pixel_event', $event, $event_id, $this->pixel_id );
    }

    /**
     * Detect the current page type and return structured event data.
     *
     * @since 13.5.8
     * @access protected
     *
     * @param \WC_Product|null $product  Optional product object.
     * @param string           $event_id Unique event ID.
     * @param string           $currency Store currency code.
     * @return array|null Event array with keys: method, event_name, event_data. Null if no event.
     */
    protected function resolve_page_event( $product, $event_id, $currency ) {
        $fb_pagetype = Helper::get_wc_page_type();

        if ( 'product' === $fb_pagetype ) {
            if ( ! is_object( $product ) ) {
                $post_id = apply_filters( 'adt_facebook_pixel_post_id', get_the_ID() );
                $product = function_exists( 'wc_get_product' ) ? wc_get_product( $post_id ) : null;
            }

            if ( $product instanceof \WC_Product ) {
                return $this->get_product_page_event( $product, $event_id, $currency );
            }
        } elseif ( 'cart' === $fb_pagetype ) {
            return $this->get_cart_page_event( $event_id, $currency );
        } elseif ( 'category' === $fb_pagetype ) {
            return $this->get_category_page_event( $event_id );
        } elseif ( 'searchresults' === $fb_pagetype ) {
            return $this->get_search_page_event( $event_id );
        }

        return null;
    }

    /**
     * Build ViewContent event data for a product page.
     *
     * @since 13.5.8
     * @access protected
     *
     * @param \WC_Product $product  The current product object.
     * @param string      $event_id Unique event ID.
     * @param string      $currency Store currency code.
     * @return array|null Structured event array, or null.
     */
    protected function get_product_page_event( \WC_Product $product, $event_id, $currency ) {
        if ( empty( $product->get_price() ) ) {
            return null;
        }

        $fb_prodid    = $product->get_id();
        $product_name = str_replace( array( '"', "'" ), '', $product->get_name() );
        $cats         = $this->get_product_categories( $fb_prodid );

        if ( empty( $fb_prodid ) ) {
            return null;
        }

        if ( $product->is_type( 'variable' ) ) {
            return $this->get_variable_product_event( $product, $event_id, $currency, $fb_prodid, $product_name, $cats );
        }

        $fb_price = $this->get_numeric_price( $product->get_price() );

        return array(
            'method'     => 'track',
            'event_name' => 'ViewContent',
            'event_data' => array(
                'content_category' => $cats,
                'content_name'     => $product_name,
                'content_type'     => 'product',
                'content_ids'      => array( (string) $fb_prodid ),
                'value'            => $fb_price,
                'currency'         => $currency,
            ),
            'product_id' => $fb_prodid,
        );
    }

    /**
     * Build ViewContent event data for a variable product page.
     *
     * @since 13.5.8
     * @access protected
     *
     * @param \WC_Product $product      The variable product object.
     * @param string      $event_id     Unique event ID.
     * @param string      $currency     Store currency code.
     * @param int         $fb_prodid    Parent product ID.
     * @param string      $product_name Sanitized product name.
     * @param string      $cats         Comma-separated category names.
     * @return array Structured event array.
     */
    protected function get_variable_product_event( \WC_Product $product, $event_id, $currency, $fb_prodid, $product_name, $cats ) {
        $variation_id = woosea_find_matching_product_variation( $product, $_GET ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $nr_get       = count( $_GET ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

        if ( $nr_get > 0 && $variation_id > 0 ) {
            $variable_product = wc_get_product( $variation_id );
            $fb_prodid        = $variation_id;

            if ( is_object( $variable_product ) ) {
                $fb_price = $this->get_numeric_price( $variable_product->get_price() );
            } else {
                $fb_price = $this->get_variable_price_range( $product );
            }

            return array(
                'method'     => 'track',
                'event_name' => 'ViewContent',
                'event_data' => array(
                    'content_category' => $cats,
                    'content_name'     => $product_name,
                    'content_type'     => 'product',
                    'content_ids'      => array( (string) $fb_prodid ),
                    'value'            => $fb_price,
                    'currency'         => $currency,
                ),
                'product_id' => $fb_prodid,
            );
        }

        // Parent variable product — use child variation IDs.
        $woosea_content_ids = get_option( 'adt_facebook_pixel_content_ids', 'variation' );
        if ( 'variation' === $woosea_content_ids ) {
            $content_ids = array_map( 'strval', $product->get_children() );
        } else {
            $content_ids = array( (string) $fb_prodid );
        }

        $fb_price = $this->get_variable_price_range( $product );

        return array(
            'method'     => 'track',
            'event_name' => 'ViewContent',
            'event_data' => array(
                'content_category' => $cats,
                'content_name'     => $product_name,
                'content_type'     => 'product_group',
                'content_ids'      => $content_ids,
                'value'            => $fb_price,
                'currency'         => $currency,
            ),
            'product_id' => $fb_prodid,
        );
    }

    /**
     * Build Purchase or InitiateCheckout event data for cart-related pages.
     *
     * AddToCart is fired client-side from woosea_add_cart.js when the
     * shopper clicks Add to cart — it is not emitted by this method.
     *
     * @since 13.5.8
     * @access protected
     *
     * @param string $event_id Unique event ID.
     * @param string $currency Store currency code.
     * @return array|null Structured event array, or null when no event applies.
     */
    protected function get_cart_page_event( $event_id, $currency ) {
        // Defensive — bail out if WooCommerce's conditional functions aren't loaded yet.
        // The outer class_exists( 'WooCommerce' ) check in add_facebook_pixel() handles the
        // common case; this is belt-and-braces for test/CI environments where wp_footer can
        // fire before wc-conditional-functions.php is fully wired up.
        if ( ! function_exists( 'is_order_received_page' ) || ! function_exists( 'is_checkout' ) || ! function_exists( 'is_cart' ) ) {
            return null;
        }

        // Order received page — fire Purchase event.
        // Short-circuit BEFORE the is_checkout() branch below: is_checkout() returns true on
        // order-received URLs (the endpoint sits on the checkout page), so a missing
        // $_GET['key'] here must return null rather than fall through and emit a phantom
        // InitiateCheckout on a page where the customer has already converted.
        // Use is_order_received_page() (works on both legacy and block-based checkout) instead
        // of is_wc_endpoint_url( 'order-received' ), which misses the block-checkout flow.
        if ( is_order_received_page() ) {
            if ( ! isset( $_GET['key'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                return null;
            }

            $order_string = sanitize_text_field( wp_unslash( $_GET['key'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

            if ( empty( $order_string ) ) {
                return null;
            }

            $order_id = wc_get_order_id_by_order_key( $order_string );
            $order    = wc_get_order( $order_id );

            if ( ! $order ) {
                return null;
            }

            $order_items = $order->get_items();
            $contents    = array();
            $content_ids = array();
            $order_real  = $this->get_numeric_price( $order->get_total() );

            foreach ( $order_items as $order_item ) {
                $prod_id      = $order_item->get_product_id();
                $variation_id = $order_item->get_variation_id();
                if ( $variation_id > 0 ) {
                    $prod_id = $variation_id;
                }
                $content_ids[] = (string) $prod_id;
                $quantity      = $order_item->get_quantity();
                $item_price    = $quantity > 0
                    ? $this->get_numeric_price( $order_item->get_subtotal() / $quantity )
                    : 0.0;
                $contents[]    = array(
                    'id'         => (string) $prod_id,
                    'quantity'   => $quantity,
                    'item_price' => $item_price,
                );
            }

            return array(
                'method'      => 'track',
                'event_name'  => 'Purchase',
                'event_data'  => array(
                    'currency'     => $currency,
                    'value'        => $order_real,
                    'content_type' => 'product',
                    'content_ids'  => $content_ids,
                    'contents'     => $contents,
                ),
                'content_ids' => $content_ids,
            );
        }

        // Checkout page (excluding order-received above) — fire InitiateCheckout.
        // Use is_checkout() instead of comparing wc_get_checkout_url() to get_permalink(),
        // which silently misfires when the URLs don't match byte-for-byte (trailing slash,
        // HTTPS mismatch, block checkout on a custom page, etc.).
        if ( is_checkout() ) {
            // Defensive — WC()->cart can be null in unusual contexts (REST calls reusing
            // wp_footer, session destroyed mid-request, etc.).
            $cart = function_exists( 'WC' ) ? WC()->cart : null;
            if ( ! $cart ) {
                return null;
            }

            $cart_items        = $cart->get_cart();
            $cart_total_amount = $this->get_numeric_price( $cart->get_cart_contents_total() );
            $content_ids       = array();
            $product_name      = '';

            if ( ! empty( $cart_items ) ) {
                foreach ( $cart_items as $cart_item ) {
                    $prod_id      = $cart_item['product_id'];
                    $product_name = $cart_item['data']->get_name();
                    if ( $cart_item['variation_id'] > 0 ) {
                        $prod_id = $cart_item['variation_id'];
                    }
                    $content_ids[] = (string) $prod_id;
                }
            }

            return array(
                'method'       => 'track',
                'event_name'   => 'InitiateCheckout',
                'event_data'   => array(
                    'currency'     => $currency,
                    'value'        => $cart_total_amount,
                    'content_type' => 'product',
                    'content_ids'  => $content_ids,
                ),
                // Consumed by Elite's Facebook_CAPI::build_capi_custom_data() — mapped to
                // CAPI content_name when event_data has no content_name of its own.
                'product_name' => $product_name,
            );
        }

        // Plain cart page (no event) — AddToCart fires via the woosea_add_cart.js click handler.
        return null;
    }

    /**
     * Build ViewCategory event data for a product category page.
     *
     * @since 13.5.8
     * @access protected
     *
     * @param string $event_id Unique event ID.
     * @return array|null Structured event array, or null.
     */
    protected function get_category_page_event( $event_id ) {
        $term = get_queried_object();

        if ( ! $term instanceof \WP_Term ) {
            return null;
        }

        $fb_prodid     = $this->get_query_product_ids();
        $category_name = $term->name;
        $category_path = $this->get_term_parents( $term->term_id, 'product_cat' );

        return array(
            'method'     => 'trackCustom',
            'event_name' => 'ViewCategory',
            'event_data' => array(
                'content_category' => $category_path,
                'content_name'     => $category_name,
                'content_type'     => 'product',
                'content_ids'      => $fb_prodid,
            ),
        );
    }

    /**
     * Build Search event data for a search results page.
     *
     * @since 13.5.8
     * @access protected
     *
     * @param string $event_id Unique event ID.
     * @return array Structured event array.
     */
    protected function get_search_page_event( $event_id ) {
        $search_string = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $fb_prodid     = $this->get_query_product_ids();

        return array(
            'method'     => 'track',
            'event_name' => 'Search',
            'event_data' => array(
                'search_string' => $search_string,
                'content_type'  => 'product',
                'content_ids'   => $fb_prodid,
            ),
        );
    }

    /**
     * Output the Facebook Pixel HTML/JS snippet.
     *
     * @since 13.5.8
     * @access protected
     *
     * @param string $event_id     Unique event ID for deduplication.
     * @param string $view_content The fbq() event JS call to inline after PageView.
     * @return void
     */
    protected function output_pixel_snippet( $event_id, $view_content ) {
        ?>
        <!-- Facebook Pixel Code - Product Feed Pro for WooCommerce by AdTribes.io -->
        <!------------------------------------------------------------------------------
        Make sure the g:id value in your Facebook catalogue feed matched with
        the content of the content_ids parameter in the Facebook Pixel Code
        ------------------------------------------------------------------------------->
        <script type="text/javascript">
            !function(f,b,e,v,n,t,s)
            {if(f.fbq)return;n=f.fbq=function(){n.callMethod?
            n.callMethod.apply(n,arguments):n.queue.push(arguments)};
            if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';
            n.queue=[];t=b.createElement(e);t.async=!0;
            t.src=v;s=b.getElementsByTagName(e)[0];
            s.parentNode.insertBefore(t,s)}(window, document,'script',
            'https://connect.facebook.net/en_US/fbevents.js');

            fbq("init", "<?php echo esc_attr( $this->pixel_id ); ?>");
            fbq("track", "PageView");
            <?php
                if ( ! empty( $view_content ) ) {
                    echo $view_content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                }
            ?>
        </script>
        <noscript>
            <img height="1" width="1" style="display:none" src="https://www.facebook.com/tr?id=<?php echo esc_attr( $this->pixel_id ); ?>&ev=PageView&noscript=1&eid=<?php echo esc_attr( $event_id ); ?>"/>
        </noscript>
        <!-- End Facebook Pixel Code -->
        <?php
    }

    /**
     * Build an fbq() JS call string.
     *
     * @since 13.5.8
     * @access protected
     *
     * @param string $method     The fbq method ('track' or 'trackCustom').
     * @param string $event_name The Facebook event name.
     * @param array  $event_data The event data payload.
     * @param string $event_id   Unique event ID for deduplication.
     * @return string The fbq() JS call.
     */
    protected function build_fbq_call( $method, $event_name, array $event_data, $event_id ) {
        return 'fbq("' . $method . '","' . $event_name . '",' . wp_json_encode( $event_data ) . ',{"eventID":' . wp_json_encode( $event_id ) . '});';
    }

    /**
     * Convert a price value to a locale-safe float.
     *
     * @since 13.5.8
     * @access protected
     *
     * @param mixed $price Raw price value.
     * @return float
     */
    protected function get_numeric_price( $price ) {
        return (float) wc_format_decimal( $price );
    }

    /**
     * Collect product IDs (including variation children) from the current WP_Query.
     *
     * @since 13.5.8
     * @access protected
     *
     * @return array Array of string product/variation IDs.
     */
    protected function get_query_product_ids() {
        global $wp_query;

        $ids       = wp_list_pluck( $wp_query->posts, 'ID' );
        $fb_prodid = array();

        foreach ( $ids as $id ) {
            $_product = wc_get_product( $id );
            if ( ! $_product ) {
                continue;
            }

            if ( $_product->is_type( 'simple' ) ) {
                $fb_prodid[] = (string) $id;
            } else {
                foreach ( $_product->get_children() as $child_id ) {
                    $fb_prodid[] = (string) $child_id;
                }
            }
        }

        return $fb_prodid;
    }

    /**
     * Get a comma-separated string of category names for a product.
     *
     * @since 13.5.8
     * @access protected
     *
     * @param int $product_id The product post ID.
     * @return string
     */
    protected function get_product_categories( $product_id ) {
        $cats     = '';
        $all_cats = get_the_terms( $product_id, 'product_cat' );

        if ( ! empty( $all_cats ) && ! is_wp_error( $all_cats ) ) {
            foreach ( $all_cats as $category ) {
                $cats .= $category->name . ',';
            }
        }

        $cats = rtrim( $cats, ',' );
        $cats = str_replace( array( '&amp;', '"', "'" ), array( '&', '', '' ), $cats );

        return $cats;
    }

    /**
     * Get the lowest price for a variable product.
     *
     * @since 13.5.8
     * @access protected
     *
     * @param \WC_Product $product The variable product object.
     * @return float
     */
    protected function get_variable_price_range( \WC_Product $product ) {
        $prices = $product->get_variation_prices();

        if ( empty( $prices['price'] ) ) {
            return 0.0;
        }

        $lowest = reset( $prices['price'] );

        return (float) $lowest;
    }

    /**
     * Build a breadcrumb-style category path string for a given term.
     *
     * @since 13.5.8
     * @access protected
     *
     * @param int    $term_id  The term ID.
     * @param string $taxonomy The taxonomy name.
     * @param array  $visited  Term IDs already visited.
     * @return string|\WP_Error
     */
    protected function get_term_parents( $term_id, $taxonomy, $visited = array() ) {
        $chain  = empty( $visited ) ? 'Home' : '';
        $parent = get_term( $term_id, $taxonomy );

        if ( is_wp_error( $parent ) ) {
            return $parent;
        }

        if ( ! $parent ) {
            return $chain;
        }

        $name = $parent->name;

        if ( $parent->parent && $parent->parent !== $parent->term_id && ! in_array( $parent->parent, $visited, true ) ) {
            $visited[] = $parent->parent;
            $chain    .= $this->get_term_parents( $parent->parent, $taxonomy, $visited );
        }

        $chain .= ' > ' . $name;

        return $chain;
    }

    /**
     * Enqueue the AddToCart click-tracking script and localise its AJAX URL.
     *
     * The enqueue and localisation were removed in v9.7.7 (2021-03-09) but the
     * script file was left behind, silently breaking AddToCart Pixel tracking
     * for ~5 years.
     *
     * @since 13.5.8
     * @access public
     */
    public function enqueue_add_cart_script() {
        if ( ! class_exists( 'WooCommerce' ) ) {
            return;
        }

        if ( 'yes' !== get_option( 'adt_add_facebook_pixel' ) ) {
            return;
        }

        $pixel_id = get_option( 'adt_facebook_pixel_id' );
        if ( ! is_numeric( $pixel_id ) || $pixel_id <= 0 ) {
            return;
        }

        // Only enqueue where an Add to Cart button can appear.
        if ( ! function_exists( 'is_woocommerce' ) ) {
            return;
        }

        $should_enqueue = is_woocommerce() || is_cart() || is_checkout() || $this->current_page_renders_add_to_cart();

        /**
         * Filter whether the AddToCart click-tracking script is enqueued on the current request.
         *
         * Lets shops embedding Add to Cart buttons via custom templates / page builders
         * opt the current page in or out without patching the plugin.
         *
         * @since 13.5.8
         *
         * @param bool $should_enqueue Whether to enqueue woosea_add_cart.js on this page.
         */
        if ( ! apply_filters( 'adt_pfp_enqueue_add_cart_script', $should_enqueue ) ) {
            return;
        }

        wp_enqueue_script(
            'woosea-add-cart',
            ADT_PFP_JS_URL . 'woosea_add_cart.js',
            array( 'jquery' ),
            WOOCOMMERCESEA_PLUGIN_VERSION,
            true
        );

        wp_localize_script(
            'woosea-add-cart',
            'adtFrontEndAjax',
            array(
                'ajaxurl' => admin_url( 'admin-ajax.php' ),
            )
        );
    }

    /**
     * Detect whether the current singular request renders a WooCommerce
     * Add to Cart button via a shortcode or block.
     *
     * Covers non-WooCommerce pages (home, static landing pages, blog posts)
     * that embed product grids — `is_woocommerce()` is false there but an
     * Add to Cart button can still be clicked.
     *
     * @since 13.5.8
     * @access private
     *
     * @return bool
     */
    private function current_page_renders_add_to_cart() {
        if ( ! is_singular() ) {
            return false;
        }

        $post = get_post();
        if ( ! $post instanceof \WP_Post || '' === $post->post_content ) {
            return false;
        }

        // WooCommerce shortcodes that render an Add to Cart button.
        $shortcodes = array(
            'products',
            'product_page',
            'product',
            'add_to_cart',
            'recent_products',
            'featured_products',
            'sale_products',
            'best_selling_products',
            'top_rated_products',
            'product_category',
            'product_categories',
        );
        foreach ( $shortcodes as $shortcode ) {
            if ( has_shortcode( $post->post_content, $shortcode ) ) {
                return true;
            }
        }

        // WooCommerce blocks that can render an Add to Cart button.
        if ( function_exists( 'has_block' ) ) {
            $blocks = array(
                'woocommerce/all-products',
                'woocommerce/handpicked-products',
                'woocommerce/product-best-sellers',
                'woocommerce/product-category',
                'woocommerce/product-new',
                'woocommerce/product-on-sale',
                'woocommerce/product-tag',
                'woocommerce/product-top-rated',
                'woocommerce/products-by-attribute',
                'woocommerce/featured-product',
                'woocommerce/single-product',
                'woocommerce/product-button',
            );
            foreach ( $blocks as $block ) {
                if ( has_block( $block, $post ) ) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Return product details for the AddToCart Pixel event.
     *
     * Responds to the `woosea_addtocart_details` AJAX action that
     * `woosea_add_cart.js` calls when the shopper clicks Add to cart.
     *
     * @since 13.5.8
     * @since 13.6.0 Answer only when the Pixel is on, and only for a product the visitor can see.
     * @access public
     */
    public function ajax_addtocart_details() {
        // The script that calls this action loads only when the Pixel is on.
        if ( 'yes' !== get_option( 'adt_add_facebook_pixel' ) ) {
            wp_send_json_error( null, 403 );
        }

        $product_id = isset( $_POST['data_to_pass'] ) ? absint( wp_unslash( $_POST['data_to_pass'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- public read-only lookup of already-public product data.

        if ( ! $product_id || ! function_exists( 'wc_get_product' ) ) {
            wp_send_json_error( null, 400 );
        }

        $product = wc_get_product( $product_id );

        if ( ! $product instanceof \WC_Product || ! $this->is_product_public( $product ) ) {
            wp_send_json_error( null, 404 );
        }

        wp_send_json(
            array(
                'product_id'       => (string) $product->get_id(),
                'product_name'     => $product->get_name(),
                'product_cats'     => $this->get_product_categories( $product->get_id() ),
                'product_price'    => $this->get_numeric_price( $product->get_price() ),
                'product_currency' => get_woocommerce_currency(),
            )
        );
    }

    /**
     * Check if a visitor can see a product on the shop.
     *
     * A variation is checked with its parent product, because the parent sets
     * the status and the password of the product page.
     *
     * @since 13.6.0
     *
     * @param \WC_Product $product The product.
     * @return bool True if the product and its parent are published and the visitor can open them.
     */
    private function is_product_public( $product ) {
        $post_ids = array_filter( array( $product->get_id(), $product->get_parent_id() ) );

        foreach ( $post_ids as $post_id ) {
            if ( 'publish' !== get_post_status( $post_id ) || post_password_required( $post_id ) ) {
                return false;
            }
        }

        return true;
    }

    /**
     * Run the class.
     *
     * @since 13.5.8
     */
    public function run() {
        add_action( 'wp_footer', array( $this, 'add_facebook_pixel' ) );
        add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_add_cart_script' ) );
        add_action( 'wp_ajax_woosea_addtocart_details', array( $this, 'ajax_addtocart_details' ) );
        add_action( 'wp_ajax_nopriv_woosea_addtocart_details', array( $this, 'ajax_addtocart_details' ) );
    }
}
