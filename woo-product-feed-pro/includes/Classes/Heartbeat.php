<?php
/**
 * Author: Rymera Web Co.
 *
 * @package AdTribes\PFP\Classes
 */

namespace AdTribes\PFP\Classes;

use AdTribes\PFP\Abstracts\Abstract_Class;
use AdTribes\PFP\Helpers\Helper;
use AdTribes\PFP\Helpers\Product_Feed_Helper;
use AdTribes\PFP\Traits\Singleton_Trait;

/**
 * Heartbeat class.
 *
 * @since 13.3.5
 */
class Heartbeat extends Abstract_Class {

    /**
     * Whether the feed batch has been run.
     *
     * @since 13.4.3
     * @access private
     *
     * @var boolean
     */
    private $has_run_feed_batch = false;

    use Singleton_Trait;

    /**
     * Get product feed processing status.
     *
     * @since 13.3.5
     * @access public
     *
     * @return void
     */
    public function ajax_get_product_feed_processing_status() {
        $nonce = isset( $_REQUEST['nonce'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['nonce'] ) ) : '';
        if ( ! wp_verify_nonce( $nonce, 'adt_nonce' ) ) {
            wp_send_json_error( __( 'Invalid security token', 'woo-product-feed-pro' ) );
        }

        if ( ! Helper::is_current_user_allowed() ) {
            wp_send_json_error( __( 'You do not have permission to manage product feed.', 'woo-product-feed-pro' ) );
        }

        if ( ! isset( $_POST['feed_ids'] ) || ! is_array( $_POST['feed_ids'] ) ) {
            wp_send_json_error( __( 'Invalid request.', 'woo-product-feed-pro' ) );
        }

        $feed_ids = array_map( 'sanitize_text_field', wp_unslash( $_POST['feed_ids'] ) );
        $response = array();

        foreach ( $feed_ids as $feed_id ) {
            $feed = Product_Feed_Helper::get_product_feed( $feed_id );
            if ( ! $feed ) {
                continue;
            }

            // Force run a single scheduled batch for the feed (only for the first feed in the queue).
            $this->maybe_run_feed_batch_action_schedules( $feed->id );

            $proc_perc = $feed->get_processing_percentage();

            $response[] = array(
                'feed_id'       => $feed->id,
                'status'        => $feed->status,
                'executed_from' => $feed->executed_from,
                'offset'        => $feed->total_products_processed,
                'batch_size'    => $feed->batch_size,
                'proc_perc'     => $proc_perc,
                'last_updated'  => '' === (string) $feed->last_updated ? '' : \AdTribes\PFP\Helpers\Formatting::format_date( $feed->last_updated ),
                'feed_url_html' => Product_Feed_Helper::get_feed_url_html( $feed ),
            );
        }

        if ( empty( $response ) ) {
            wp_send_json_error( __( 'Product feed(s) not found.', 'woo-product-feed-pro' ) );
        }

        wp_send_json_success( apply_filters( 'adt_product_feed_processing_status_response', $response, $feed ) );
    }

    /**
     * Maybe run the feed batch action schedules.
     *
     * @since 13.4.3
     * @since 13.6.0 Claim the batch action before it runs, so 2 requests cannot run it at the same time.
     * @access private
     *
     * @param string $feed_id Feed ID.
     */
    private function maybe_run_feed_batch_action_schedules( $feed_id ) {
        // Only run once per heartbeat check.
        if ( $this->has_run_feed_batch ) {
            return;
        }

        /**
         * Check if HTTP-based feed generation should be disabled.
         *
         * When batch processing is enabled, we should not run Action Scheduler via HTTP requests
         * as this can overload the server (especially on NGINX/PHP-FPM setups).
         * Instead, rely on WordPress cron or OS-level cron to process the feed.
         *
         * @see https://wordpress.org/support/topic/bug-stuck-feed-generation-on-manage-feeds-page/
         * @since 13.4.10
         */
        $disable_http_processing = get_option( 'adt_disable_http_feed_generation', 'no' );

        // If explicitly disabled via setting, return early.
        if ( 'yes' === $disable_http_processing ) {
            return;
        }

        // Also check if batch processing is enabled - if yes, disable HTTP processing by default.
        $batch_enabled = get_option( 'adt_enable_batch', 'no' );
        if ( 'yes' === $batch_enabled ) {
            return;
        }

        $schedules = $this->query_feed_batch_action_schedules( $feed_id );

        if ( empty( $schedules ) ) {
            return;
        }

        // Force Action Scheduler to run the next scheduled batch event of the feed.
        if ( ! empty( $schedules ) && class_exists( '\ActionScheduler_QueueRunner' ) ) {
            $as_runner = \ActionScheduler_QueueRunner::instance();

            foreach ( $schedules as $schedule ) {
                if ( 'pending' === $schedule['status'] ) {
                    $action_id = (int) $schedule['action_id'];
                    $claim_id  = $this->claim_feed_batch_action( $action_id );

                    // Another request or the Action Scheduler queue runner has the action. Running it
                    // here too would write the same batch into the feed file a second time.
                    if ( ! $claim_id ) {
                        break;
                    }

                    try {
                        $as_runner->process_action( $action_id, __( 'Product Feed: heartbeat', 'woo-product-feed-pro' ) );
                    } finally {
                        \ActionScheduler::store()->release_claim( new \ActionScheduler_ActionClaim( $claim_id, array( $action_id ) ) );
                    }

                    $this->has_run_feed_batch = true;
                    break;
                }
            }
        }
    }

    /**
     * Claim a pending feed batch action for this request.
     *
     * `process_action()` does not claim the action, so 2 status requests at the same time
     * can both run it. The claim is 1 atomic update: only 1 request can change the row,
     * and the Action Scheduler queue runner skips an action that has a claim.
     *
     * @since 13.6.0
     * @access private
     *
     * @param int $action_id Action ID.
     * @return int The claim ID, or 0 when the action is already claimed or no longer pending.
     */
    private function claim_feed_batch_action( $action_id ) {
        global $wpdb;

        $inserted = $wpdb->insert(
            $wpdb->actionscheduler_claims,
            array( 'date_created_gmt' => gmdate( 'Y-m-d H:i:s' ) ),
            array( '%s' )
        );
        $claim_id = (int) $wpdb->insert_id;

        // A failed insert can leave the ID of an earlier insert in `insert_id`.
        if ( 1 !== $inserted || ! $claim_id ) {
            return 0;
        }

        // Set the last attempt time, as `claim_actions()` does. Else the queue cleaner sees the claim as
        // timed out at once, and it can unclaim the action before it runs.
        $claimed = $wpdb->query(
            $wpdb->prepare(
                "UPDATE {$wpdb->actionscheduler_actions} SET claim_id = %d, last_attempt_gmt = %s, last_attempt_local = %s
                WHERE action_id = %d AND claim_id = 0 AND status = 'pending'",
                $claim_id,
                current_time( 'mysql', true ),
                current_time( 'mysql' ),
                $action_id
            )
        );

        if ( 1 !== $claimed ) {
            $wpdb->delete( $wpdb->actionscheduler_claims, array( 'claim_id' => $claim_id ), array( '%d' ) );
            return 0;
        }

        return $claim_id;
    }

    /**
     * Query the import action schedules for a given plugin.
     *
     * @since 13.4.3
     * @since 13.6.0 Match the exact feed ID, so feed 1 does not match the batches of feed 12.
     * @access private
     *
     * @param string $feed_id Feed ID.
     */
    private function query_feed_batch_action_schedules( $feed_id ) {
        global $wpdb;

        // Action Scheduler stores the args as JSON, and offset always follows feed_id.
        $feed_id_like = '%' . $wpdb->esc_like( '"feed_id":' . absint( $feed_id ) . ',' ) . '%';

        $schedules = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT action_id, status, args, extended_args FROM {$wpdb->prefix}actionscheduler_actions WHERE hook=%s 
                AND (args LIKE %s OR extended_args LIKE %s)
                AND status='pending'
                ORDER BY scheduled_date_gmt ASC",
                ADT_PFP_AS_GENERATE_PRODUCT_FEED_BATCH,
                $feed_id_like,
                $feed_id_like,
            ),
            ARRAY_A
        );

        return $schedules;
    }

    /**
     * Generate product feed via AJAX.
     *
     * @since 13.4.1
     * @since 13.5.8 Read the nonce the manage feeds script actually sends.
     * @access public
     */
    public function ajax_generate_product_feed() {
        $nonce = isset( $_REQUEST['nonce'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['nonce'] ) ) : '';
        if ( ! wp_verify_nonce( $nonce, 'adt_nonce' ) ) {
            wp_send_json_error( __( 'Invalid security token', 'woo-product-feed-pro' ) );
        }

        if ( ! Helper::is_current_user_allowed() ) {
            wp_send_json_error( __( 'You do not have permission to manage product feed.', 'woo-product-feed-pro' ) );
        }

        $feed_id    = sanitize_text_field( wp_unslash( $_POST['feed_id'] ?? '' ) );
        $offset     = sanitize_text_field( wp_unslash( $_POST['offset'] ?? '' ) );
        $batch_size = sanitize_text_field( wp_unslash( $_POST['batch_size'] ?? '' ) );

        $feed = Product_Feed_Helper::get_product_feed( $feed_id );
        if ( ! $feed ) {
            wp_send_json_error( __( 'Product feed not found.', 'woo-product-feed-pro' ) );
        }

        /**
         * Check if the feed is stopped.
         *
         * If in the middle of processing a feed and the feed is stopped by the user.
         * This is to avoid the feed from continuing to process when the user has stopped it.
         */
        if ( 'stopped' === $feed->status ) {
            wp_send_json_success(
                array(
                    'feed_id'    => $feed->id,
                    'offset'     => $offset,
                    'batch_size' => $batch_size,
                    'status'     => $feed->status,
                )
            );
        }

        $feed->run_batch_event( $offset, $batch_size, 'ajax' );
    }

    /**
     * Run the class
     *
     * @codeCoverageIgnore
     * @since 13.3.5
     */
    public function run() {
        add_action( 'wp_ajax_adt_get_feed_processing_status', array( $this, 'ajax_get_product_feed_processing_status' ) );

        add_action( 'wp_ajax_adt_pfp_generate_product_feed', array( $this, 'ajax_generate_product_feed' ) );
    }
}
