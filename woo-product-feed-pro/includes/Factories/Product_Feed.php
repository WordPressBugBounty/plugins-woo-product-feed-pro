<?php
/**
 * Author: Rymera Web Co
 *
 * @package AdTribes\PFP\Factories
 */

namespace AdTribes\PFP\Factories;

use AdTribes\PFP\Helpers\Helper;
use AdTribes\PFP\Helpers\Product_Feed_Helper;
use AdTribes\PFP\Classes\Cron;
use AdTribes\PFP\Classes\Feed_Attributes_Migrator;
use AdTribes\PFP\Classes\Feed_Writers\Feed_Writer_Parquet;

/**
 * Class Product_Feed.
 *
 * @since 13.3.5
 */
class Product_Feed {

    /**
     * Custom post type.
     */
    const POST_TYPE = 'adt_product_feed';

    /**
     * Upload sub directory.
     */
    const UPLOAD_SUB_DIR = 'woo-product-feed-pro';

    /**
     * Meta prefix.
     */
    const META_PREFIX = 'adt_';

    /**
     * Every file format a feed can be written in.
     *
     * The file path checks use this list, and `get_supported_file_formats()`
     * builds on it. It does not change with the host, so a Parquet feed keeps its
     * path on a server that cannot write Parquet.
     *
     * Security: never add an executable or HTML extension (php, phtml, phar, html,
     * svg). The feed file is public in the uploads directory.
     *
     * @since 13.5.9
     * @var string[]
     */
    const FILE_FORMATS = array( 'xml', 'csv', 'txt', 'tsv', 'jsonl', 'jsonl.gz', 'csv.gz', 'parquet' );

    /**
     * Data keys whose property reads resolve through a getter instead of the raw value.
     *
     * `__get()` consults this map before it returns `$this->data[ $key ]`, the way
     * `WC_Data` prefers a `get_<key>()` method. The map is explicit rather than a
     * naming convention, so adding a `get_<key>()` method elsewhere cannot change
     * what a property read returns by accident.
     *
     * `attributes` is here because migrated feeds keep their config in
     * `feed_attributes`, while every reader in PRO, in Elite, and in unaudited
     * third-party code reads the `attributes` property.
     *
     * Note: `save_meta_data()` and `load_meta_data()` walk `$this->data` directly,
     * so they are not affected. That matters — a resolved value must never be
     * written back over the `adt_attributes` meta.
     *
     * @since 13.5.8
     */
    const RESOLVED_DATA_GETTERS = array(
        'attributes' => 'get_attributes',
    );

    /**
     * Data keys that invalidate the resolved-attributes memo when written.
     *
     * `channel_hash` is one of them: `get_attributes()` passes it to
     * `Feed_Attributes_Migrator::to_legacy()`, which reads the channel's repeat
     * limits from it, so switching channel changes the expansion.
     *
     * @since 13.5.8
     */
    const RESOLVED_ATTRIBUTES_INPUTS = array( 'attributes', 'feed_attributes', 'data_version', 'channel_hash' );

    /**
     * Memoised return value of get_attributes(), or null when not resolved yet.
     *
     * @since 13.5.8
     *
     * @var array|null
     */
    private $resolved_attributes = null;

    /**
     * Adaptive batch sizing tuning constants.
     *
     * The batch size self-tunes toward a fraction of a host-derived time budget,
     * growing gently (capped per step) and shrinking hard under time/memory pressure.
     *
     * @since 13.5.7
     */
    const ADAPTIVE_HARD_CAP_SECONDS                = 60;    // A single batch should never target more than this.
    const ADAPTIVE_MIN_SECONDS                     = 10;    // Floor for the per-batch time budget.
    const ADAPTIVE_TARGET_RATIO                    = 0.6;   // Aim each batch at this fraction of the budget.
    const ADAPTIVE_MAX_GROWTH                      = 2.0;   // Never grow the batch by more than this factor per step.
    const ADAPTIVE_MIN_BATCH                       = 50;    // Lower clamp for the adaptive batch size.
    const ADAPTIVE_MIN_BATCH_PARQUET               = 500;   // Lower clamp for Parquet - see get_adaptive_min_batch().
    const ADAPTIVE_MAX_BATCH                       = 25000; // Upper clamp for the adaptive batch size.
    const ADAPTIVE_MEMORY_RATIO                    = 0.8;   // Shrink hard if peak memory exceeds this fraction of the limit.
    const ADAPTIVE_UNLIMITED_MEMORY_FALLBACK_BYTES = 1073741824; // 1 GB ceiling used when memory_limit is -1 (unlimited).
    const ADAPTIVE_COLD_START_MAX                  = 500;   // First-run probe cap: a cold start never begins above this size.
    const ADAPTIVE_CEILING_RECOVERY                = 1.25;  // A crash-learned ceiling grows by this factor per completed run.
    const ADAPTIVE_MAX_CRASHES                     = 3;     // Park scheduled generation after this many consecutive crashed runs.

    /**
     * Option that lists feeds parked after repeated crashed runs, keyed by feed
     * ID. Read by the admin notice; entries are cleared when a run completes.
     */
    const ADAPTIVE_BLOCKED_OPTION = 'adt_pfp_adaptive_blocked_feeds';

    /**
     * Reasons a generation run drops a product before it reaches the feed file.
     *
     * Each one is counted where class-get-products.php drops the product. When you add
     * an exclusion there, add its reason here and count it, or the Expected vs Actual
     * report reads the new drop as a mismatch. Give it a label in get_exclusion_labels()
     * too. 'not_queried' is the exception: it is products_count minus the rows the run's
     * queries returned, worked out in get_expected_vs_actual().
     *
     * @since 13.5.9
     */
    const EXCLUSION_REASONS = array(
        'not_queried',
        'invalid_product',
        'not_sold',
        'catalog_visibility',
        'image_size',
        'manual',
        'variable_parent',
        'default_variation',
        'lowest_variation',
        'channel_variation',
        'nested_variation',
        'extension',
        'filters_rules',
    );

    /**
     * The crash-learned adaptive batch-sizing fields. A reset clears all of them.
     */
    const ADAPTIVE_STATE_KEYS = array( 'adaptive_last_batch_size', 'adaptive_batch_ceiling', 'adaptive_batch_attempt', 'adaptive_crash_count' );

    /**
     * ID for this object.
     *
     * @var int
     */
    protected $id = 0;

    /**
     * Title for this object.
     *
     * @var string
     */
    protected $title = '';

    /**
     * Post status for this object.
     *
     * @var string
     */
    protected $post_status = 'publish';

    /**
     * Whether `post_status` was assigned on this instance since it was loaded or last saved.
     *
     * When set, save() writes the status. An instance that never touched it holds
     * whatever status it was loaded with, which a long-running batch worker can
     * find stale by the time it saves.
     *
     * @since 13.5.9
     * @var bool
     */
    protected $post_status_changed = false;

    /**
     * Whether `title` was assigned on this instance since it was loaded or last saved.
     *
     * Same reasoning as `post_status_changed`: a batch worker must not write back a
     * title it loaded before a rename made while the batch was running.
     *
     * @since 13.5.9
     * @var bool
     */
    protected $title_changed = false;

    /**
     * ID for this object.
     *
     * @var int
     */
    protected $post_type = self::POST_TYPE;

    /**
     * The context for the query.
     *
     * @since 13.3.5
     * @var string
     */
    protected $context = 'view';

    /**
     * Flag to track if shutdown handler is registered.
     *
     * @since 13.4.6
     * @var bool
     */
    private static $shutdown_handler_registered = false;

    /**
     * The feed ID and batch size currently being processed in this request,
     * or null when no batch is in flight. Static because Action Scheduler can
     * chain several batch actions - possibly for different feeds - through one
     * request, while the shutdown handler is only registered once with the
     * first feed instance. Lets the handler attribute a fatal (OOM/timeout)
     * to the batch that actually crashed.
     *
     * @since 13.5.7
     * @var array|null
     */
    private static $current_run = null;

    /**
     * Per-instance memo for is_adaptive_batch_enabled(). The answer cannot change
     * within a single request, and the method is called several times across a
     * generate()/run_batch_event() cycle. Null until first resolved.
     *
     * @since 13.5.7
     * @var bool|null
     */
    private $adaptive_batch_enabled_memo = null;

    /**
     * Per-batch memo for is_first_write_of_run(). The writers ask more than once
     * while assembling a single batch - the XML writer alone asks three times -
     * and every call within a batch must give the same answer, because the first
     * one claims the temp file for the run. Deliberately per-instance rather than
     * static: Action Scheduler can chain several batches through one request, and
     * each of those gets its own feed instance, so only the first batch of a run
     * may answer yes. Null until first resolved.
     *
     * @since 13.5.7
     * @var bool|null
     */
    private $first_write_of_run = null;

    /**
     * Stores product data.
     *
     * @var array
     */
    protected $data = array(
        'status'                                 => '',
        'products_count'                         => 0,
        'total_products_processed'               => 0,
        'batch_size'                             => 0,
        // Resume point of the run in progress: the ( post_date, ID ) sort key of the last
        // row the previous batch walked. Empty means "start at the top of the catalogue".
        'batch_cursor'                           => array(),
        // Skroutz only. Variation rows collected in a batch whose parent product row has
        // not been written yet, keyed by parent product ID. The catalogue is walked newest
        // first, so a parent and its variations can fall on opposite sides of a batch
        // boundary; without this the variations are discarded and the parent writes a node
        // with no <variations>. Anything still here when the run ends had no parent in the
        // feed at all, and is dropped rather than written.
        'batch_pending_variations'               => array(),
        'adaptive_last_batch_size'               => 0,
        'adaptive_batch_ceiling'                 => 0,
        'adaptive_batch_attempt'                 => 0,
        'adaptive_crash_count'                   => 0,
        // Identifies the generation run in flight. Every batch action carries the
        // run ID it was queued for, so work left over from a superseded run can be
        // recognised and discarded instead of corrupting the run that replaced it.
        'batch_run_id'                           => '',
        // Unix timestamp of the last batch activity in the run, which is what tells
        // a healthy in-flight run apart from one that has genuinely stalled.
        'batch_last_active'                      => 0,
        'executed_from'                          => '',
        'country'                                => '',
        'channel_hash'                           => '',
        'channel'                                => array(),
        'file_name'                              => '',
        'file_format'                            => 'xml',
        'file_url'                               => '',
        'delimiter'                              => '',
        'refresh_interval'                       => '',
        'refresh_only_when_product_changed'      => false,
        'create_preview'                         => false,
        'include_product_variations'             => false,
        'only_include_default_product_variation' => false,
        'only_include_lowest_product_variation'  => false,
        'include_all_shipping_countries'         => false,
        'utm_enabled'                            => true,
        'utm_source'                             => '',
        'utm_medium'                             => '',
        'utm_campaign'                           => '',
        'utm_term'                               => '',
        'utm_content'                            => '',
        'utm_total_product_orders_lookback'      => '',
        'attributes'                             => array(),
        'feed_attributes'                        => array(),
        'mappings'                               => array(),
        'rules'                                  => array(),
        'filters'                                => array(),
        'feed_filters'                           => array(),
        'feed_rules'                             => array(),
        'history_products'                       => array(),
        // Products dropped per reason by the run in progress, summed across its batches.
        'run_exclusions'                         => array(),
        // The drop counts of the last completed run, with the products_count it started
        // from. Kept after the run ends, unlike run_exclusions.
        'last_run_exclusions'                    => array(),
        'ship_suffix'                            => false,
        'last_updated'                           => '',
        'legacy_project_hash'                    => '', // Backward compatibility.
        'data_version'                           => array(),
    );

    /**
     * Constructor.
     *
     * @param int|string|WP_Post $feed Feed ID, project hash (legacy) or WP_Post object.
     * @param string             $context Either 'view' or 'edit'.
     */
    public function __construct( $feed = 0, $context = 'view' ) {
        $this->context = $context;

        if ( is_numeric( $feed ) && $feed > 0 ) {
            $this->id = absint( $feed );
        } elseif ( is_string( $feed ) && ! empty( $feed ) ) {
            $this->id = self::get_feed_id_by_project_hash( $feed );
        } elseif ( $feed instanceof \WP_Post ) {
            $this->id = absint( $feed->ID );
        } elseif ( $feed instanceof self || ! empty( $feed->id ) ) {
            $this->id = absint( $feed->id );
        }

        // Set default data and merge with extra data.
        $this->data = array_merge(
            $this->data,
            $this->extra_data(),
            apply_filters( 'adt_product_feed_data', array() ) // Third party integration.
        );

        // Load feed data if ID is set.
        if ( $this->id > 0 ) {
            $this->load();
        }
    }

    /**
     * Get class property.
     *
     * A data key listed in self::RESOLVED_DATA_GETTERS is served by its getter
     * instead of the raw `$this->data` value, so a property read and its getter
     * always agree. Every other key returns the raw value.
     *
     * @since 13.3.5
     * @since 13.5.8 Routes a self::RESOLVED_DATA_GETTERS key through its getter.
     * @access public
     *
     * @param string $key Property name.
     * @throws \Exception If property does not exist.
     * @return null|mixed
     */
    public function __get( $key ) {
        if ( array_key_exists( $key, $this->data ) ) {
            if ( isset( self::RESOLVED_DATA_GETTERS[ $key ] ) ) {
                return $this->{self::RESOLVED_DATA_GETTERS[ $key ]}();
            }
            return $this->data[ $key ];
        } elseif ( property_exists( $this, $key ) ) { // Check if property exists in the class.
            return $this->$key;
        } else {
            throw new \Exception( 'Trying to access unknown property ' . esc_html( $key ) . ' on Product_Feed instance.' );
        }
    }

    /**
     * Set class property.
     *
     * @since 13.3.5
     * @since 13.5.8 Clears the resolved-attributes memo when the key is one of its inputs.
     * @since 13.5.9 Marks `post_status` as changed, so the next save() writes it.
     * @access public
     *
     * @param string $key Property name.
     * @param mixed  $value Property value.
     * @throws \Exception If property does not exist.
     */
    public function __set( $key, $value ) {
        if ( array_key_exists( $key, $this->data ) ) {
            $this->data[ $key ] = $value;
            $this->maybe_clear_resolved_attributes( $key );
        } elseif ( in_array( $key, array( 'id', 'title', 'post_status' ), true ) ) {
            if ( 'post_status' === $key ) {
                $this->post_status_changed = true;
            } elseif ( 'title' === $key ) {
                $this->title_changed = true;
            }
            $this->$key = $value;
        } else {
            // Handle the case where the property does not exist.
            // For example, you can throw an exception or ignore it.
            throw new \Exception( 'Property ' . esc_html( $key ) . ' does not exist on ' . esc_html( get_class( $this ) ) );
        }
    }

    /**
     * Set a collection of props in one go, collect any errors, and return the result.
     * Only sets using public methods.
     *
     * @since 13.3.5
     * @access public
     *
     * @param array $props Key value pairs to set. Key is the prop and should map to a setter function name.
     */
    public function set_props( $props ) {
        foreach ( $props as $prop => $value ) {
            // Checks if the value is not null.
            if ( is_null( $value ) ) {
                continue;
            }
            $this->set_prop( $prop, $value );
        }
    }

    /**
     * Sets prop for the product feed object.
     *
     * @since 13.3.5
     * @since 13.5.8 Clears the resolved-attributes memo when the prop is one of its inputs.
     * @since 13.5.9 Marks `post_status` as changed, so the next save() writes it.
     * @access public
     *
     * @param string $prop Name of prop to set.
     * @param mixed  $value Value of the prop.
     * @throws \Exception If property does not exist.
     */
    public function set_prop( $prop, $value ) {
        if ( array_key_exists( $prop, $this->data ) ) {
            if ( is_bool( $this->data[ $prop ] ) ) {
                if ( is_string( $value ) ) {
                    $value = ( 'true' === strtolower( $value ) || 'yes' === strtolower( $value ) ) ? true : false;
                } else {
                    $value = (bool) $value;
                }
            } elseif ( is_int( $this->data[ $prop ] ) ) {
                $value = absint( $value );
            }
            $this->data[ $prop ] = $value;
            $this->maybe_clear_resolved_attributes( $prop );
        } elseif ( in_array( $prop, array( 'id', 'title', 'post_status' ), true ) ) {
            if ( 'post_status' === $prop ) {
                $this->post_status_changed = true;
            } elseif ( 'title' === $prop ) {
                $this->title_changed = true;
            }
            $this->$prop = $value;
        } else {
            throw new \Exception( 'Trying to set unknown property ' . esc_html( $prop ) . ' on Product_Feed instance.' );
        }
    }

    /**
     * Clear the resolved-attributes memo when one of its inputs is written.
     *
     * @since 13.5.8
     * @access private
     *
     * @param string $key The data key that was just written.
     */
    private function maybe_clear_resolved_attributes( $key ) {
        if ( in_array( $key, self::RESOLVED_ATTRIBUTES_INPUTS, true ) ) {
            $this->resolved_attributes = null;
        }
    }

    /**
     * Whether this instance carries enough identity to be inserted as a new feed.
     *
     * A feed is created in five places - the admin wizard, the WP-CLI `create`
     * command, the create abilities, the clone/duplicate handlers, and the 13.3.5
     * legacy migration. The first four set a title, a channel and a project hash
     * before they save. The migration is the reason the project hash is one of the
     * three: it carries `projectname` and `project_hash` across from the legacy
     * row, and either the title or the channel may be empty there - but the hash
     * never is, because the loop skips a legacy entry without one.
     *
     * An instance that holds none of the three is not a feed a caller
     * built; it is the factory's own defaults, reached because something asked
     * for a feed by an ID that resolved to nothing and saved the blank object it
     * got back. Inserting it produces a post no merchant can see or use, and a
     * scheduled caller produces one on every run (issue #1189).
     *
     * The check only gates the insert. An existing feed is updated whatever it
     * holds, so a merchant who clears a field on a real feed is unaffected.
     *
     * What `Phantom_Feed_Cleanup::find_ids()` deletes is a strict subset of what
     * this method rejects: it only deletes a post that holds none of these three,
     * and it then narrows further on run history, status and age. Do not try to
     * keep the two symmetric. Widen this guard and the cleanup simply deletes
     * less; widen the cleanup past this guard and it deletes a feed this guard
     * admitted.
     *
     * @since 13.5.8
     * @access private
     *
     * @return bool True when the instance names a real feed.
     */
    private function has_feed_identity() {
        return '' !== trim( (string) $this->title )
            || '' !== trim( (string) $this->channel_hash )
            || '' !== trim( (string) $this->legacy_project_hash );
    }

    /**
     * Save product feed.
     *
     * @since 13.3.5
     * @since 13.5.8 Refuses to insert a feed that carries no identity - see has_feed_identity().
     * @since 13.5.9 Writes `post_status` and `post_title` only when they were assigned on this
     *               instance, and re-reads both afterwards, so a run-state save cannot undo an
     *               activation, deactivation or rename, nor copy a stale title to the legacy options.
     * @access public
     *
     * @throws \Exception If error saving product feed.
     * @return int|WP_Error
     */
    public function save() {
        $post_id = 0;

        if ( $this->id > 0 ) {
            // Only the code that changes a field writes it. A batch worker saves run
            // state from the snapshot it loaded when its batch began, and writing that
            // title or status back would undo a rename, activate or deactivate made
            // while the batch was running.
            $postarr = array( 'ID' => $this->id );
            if ( $this->title_changed ) {
                $postarr['post_title'] = $this->title;
            }
            if ( $this->post_status_changed ) {
                $postarr['post_status'] = $this->post_status;
            }

            if ( count( $postarr ) > 1 ) {
                clean_post_cache( $this->id );
                $post_id = wp_update_post( $postarr );
            } else {
                $post_id = $this->id;
            }
        } else {
            if ( ! $this->has_feed_identity() ) {
                // Logged rather than thrown: the callers that reach this point do so
                // by accident, and none of them expects an exception here. The entry
                // names the request so the remaining route can be found on a site
                // that still produces one.
                if ( function_exists( 'wc_get_logger' ) ) {
                    wc_get_logger()->warning(
                        'Refused to create a product feed with no title, channel or project hash',
                        array(
                            'source'  => 'woo-product-feed-pro',
                            'is_cron' => (bool) ( defined( 'DOING_CRON' ) && DOING_CRON ),
                            'is_ajax' => (bool) ( defined( 'DOING_AJAX' ) && DOING_AJAX ),
                        )
                    );
                }

                return 0;
            }

            $post_id = wp_insert_post(
                array(
                    'post_title'  => $this->title,
                    'post_status' => $this->post_status,
                    'post_type'   => self::POST_TYPE,
                )
            );
        }

        if ( is_wp_error( $post_id ) ) {
            throw new \Exception( esc_html( 'Error saving product feed: ' . $post_id->get_error_message() ) );
        }

        $this->id = absint( $post_id );

        // Keep the instance, and the legacy `active` flag and project name derived from
        // it, on the status and title the database holds rather than the ones this
        // instance was loaded with. A run-state save skips wp_update_post(), so the
        // post cache is flushed first: a batch worker runs in its own process and its
        // cache still holds the post it loaded when the batch began.
        if ( $this->id > 0 ) {
            clean_post_cache( $this->id );
            $saved_status = get_post_status( $this->id );
            if ( $saved_status ) {
                $this->post_status = $saved_status;
            }
            $saved_title = get_post_field( 'post_title', $this->id );
            if ( '' !== $saved_title ) {
                $this->title = $saved_title;
            }
        }
        $this->post_status_changed = false;
        $this->title_changed       = false;

        // Update meta data.
        $this->save_meta_data();

        // Save legacy options.
        $this->save_legacy_options();

        return $this->id;
    }

    /**
     * Save product feed meta data.
     *
     * @since 13.3.5
     * @access public
     */
    public function save_meta_data() {
        /**
         * Exclude data from saving.
         *
         * `channel` and `file_url` are derived rather than stored. The two run
         * fields are excluded because this method rewrites every key from whatever
         * the instance happens to hold, and a batch worker holds the snapshot it
         * loaded when its batch began: were they included, a worker whose run has
         * since been replaced would hand ownership of the feed back to its own
         * dead run on save. They are written directly by the code that owns the
         * run instead - see start_run() and touch_run_activity(). run_exclusions is
         * kept out for the same reason: a superseded worker would write its dead
         * run's drop counts over the new run's - see run_batch_event().
         */
        $meta_keys = array_diff( array_keys( $this->data ), array( 'channel', 'file_url', 'batch_run_id', 'batch_last_active', 'run_exclusions' ) );

        foreach ( $meta_keys as $key ) {
            if ( isset( $this->data[ $key ] ) ) {
                $value = $this->data[ $key ];
                if ( is_bool( $value ) ) {
                    $value = $value ? 'yes' : 'no';
                }

                // Filter meta value.
                $value = $this->_filter_meta_value( $value, $key );

                update_post_meta( $this->id, self::META_PREFIX . $key, $value );
            }
        }
    }

    /**
     * Filter meta value.
     *
     * @since 13.3.5
     * @access private
     *
     * @param mixed  $value Meta value.
     * @param string $key Meta key.
     *
     * @return mixed
     */
    private function _filter_meta_value( $value, $key ) {
        switch ( $key ) {
            case 'filters':
            case 'rules':
                $value = $this->_filter_feed_filters_mapping_meta_value( $value );
                break;
        }
        return $value;
    }

    /**
     * Filter feed filter mapping meta value.
     *
     * @since 13.3.5
     * @access private
     *
     * @param array $value Rules meta value.
     *
     * @return array
     */
    private function _filter_feed_filters_mapping_meta_value( $value ) {
        if ( ! is_array( $value ) || empty( $value ) ) {
            return $value;
        }

        foreach ( $value as $i => $rule ) {
            // Use array map to filter the rule values for 'condition' key!
            $value[ $i ]['condition'] = html_entity_decode( $rule['condition'] );
        }

        return $value;
    }

    /**
     * Load product feed data.
     *
     * @since 13.3.5
     * @access public
     */
    public function load() {
        $post = get_post( $this->id );
        if ( ! $post instanceof \WP_Post || self::POST_TYPE !== $post->post_type ) {
            $this->id = 0;
            return false;
        }

        $this->title               = $post->post_title;
        $this->post_status         = $post->post_status;
        $this->post_status_changed = false;
        $this->title_changed       = false;

        // Load meta data.
        $this->load_meta_data();

        // Set channel data.
        if ( '' !== $this->channel_hash ) {
            $this->data['channel'] = Product_Feed_Helper::get_channel_from_legacy_channel_hash( $this->channel_hash );
        }

        // Set file URL.
        if ( '' !== $this->file_name ) {
            $this->data['file_url'] = $this->get_file_url();
        }

        // Set default delimiter.
        if ( '' === $this->delimiter ) {
            $this->set_default_delimiter();
        }

        return true;
    }

    /**
     * Return extra data.
     *
     * @since 13.3.5
     * @access protected
     *
     * @return array Extra default data.
     */
    protected function extra_data() {
        return array();
    }

    /**
     * Load product feed meta data.
     *
     * @since 13.3.5
     * @access public
     */
    public function load_meta_data() {
        $post_meta_values = get_post_meta( $this->id );

        // Exclude data from loading.
        $meta_keys = array_diff( array_keys( $this->data ), array( 'channel', 'file_url' ) );

        foreach ( $meta_keys as $key ) {
            $meta_key = self::META_PREFIX . $key;
            if ( isset( $post_meta_values[ $meta_key ] ) ) {
                $meta_value = $post_meta_values[ $meta_key ][0] ? Helper::maybe_safely_unserialize( $post_meta_values[ $meta_key ][0] ) : null;
                $this->set_prop( $key, $meta_value );
            }
        }
    }

    /**
     * Delete product feed.
     *
     * @since 13.3.5
     * @access public
     */
    public function delete() {
        $this->remove_file();
        $this->delete_legacy_options();
        $this->unregister_action();

        wp_delete_post( $this->id, true );
    }

    /**
     * Delete the feed file when it is inside the feed upload directory.
     *
     * @since 13.3.5
     * @since 13.5.9 Deletes only a file whose real path is inside the feed upload directory.
     * @access public
     */
    public function remove_file() {
        $file_path = $this->get_file_path();

        if ( '' === $file_path || ! file_exists( $file_path ) ) {
            return;
        }

        // Delete only a file that resolves to a path inside the feed upload directory,
        // or directly inside the format directory. A host can link the format
        // directory to other storage, and its files are still feed files.
        $upload_dir = wp_upload_dir();
        $feed_dir   = realpath( $upload_dir['basedir'] . '/' . self::UPLOAD_SUB_DIR );
        $format_dir = realpath( $this->get_file_dir_path() );
        $real_path  = realpath( $file_path );

        if ( false === $real_path ) {
            return;
        }

        $is_in_feed_dir   = false !== $feed_dir && 0 === strpos( $real_path, $feed_dir . DIRECTORY_SEPARATOR );
        $is_in_format_dir = false !== $format_dir && dirname( $real_path ) === $format_dir;

        if ( ! $is_in_feed_dir && ! $is_in_format_dir ) {
            return;
        }

        wp_delete_file( $real_path );
    }

    /**
     * Set category mapping.
     *
     * @since 13.3.5
     * @access public
     *
     * @param array $mapping Category mapping.
     * @param int   $row     Row number.
     */
    public function set_mappings( $mapping, $row = null ) {
        if ( null !== $row ) {
            $this->data['mappings'][ $row ] = $mapping;
        } else {
            $this->data['mappings'] = $mapping;
        }
    }

    /**
     * Get product feed channel data.
     *
     * @since 13.3.5
     * @access public
     *
     * @param string $key Channel data key.
     *
     * @return array|string|null
     */
    public function get_channel( $key = null ) {
        // Get channel data by key.
        if ( null !== $key ) {
            return ! empty( $this->data['channel'] ) && isset( $this->data['channel'][ $key ] ) ? $this->data['channel'][ $key ] : '';
        }
        return $this->data['channel'];
    }

    /**
     * Get the raw legacy attribute rows exactly as stored in meta.
     *
     * Unlike the `attributes` accessor, this never applies any backward
     * compatibility transformation — it always returns the raw
     * `$data['attributes']` value.
     *
     * @since 13.5.8
     * @access public
     *
     * @return array Raw legacy attribute rows.
     */
    public function get_raw_attributes() {
        return $this->data['attributes'];
    }

    /**
     * Get the legacy-shaped attribute rows.
     *
     * Backward compatibility accessor: once a feed is migrated to the
     * `feed_attributes` schema, this returns
     * `Feed_Attributes_Migrator::to_legacy( $feed->feed_attributes )`. Unmigrated
     * feeds pass through the raw legacy `attributes` value. In both cases the
     * `{{CURRENCY}}` placeholder in a prefix or suffix is replaced with the feed
     * currency, so a saved ` {{CURRENCY}}` suffix follows the feed currency.
     *
     * Every existing reader in PRO and Elite uses the property
     * (`$feed->attributes`), not this method, so `__get()` routes the `attributes`
     * key here through self::RESOLVED_DATA_GETTERS. Keep the two in step:
     * `$feed->attributes` must always equal `$feed->get_attributes()`.
     *
     * The resolved value is memoised, because the property sits on a per-product
     * hot path during feed generation - `woosea_calculate_value()` reads it once per
     * product, and `Shipping_Data` reads it once per shipping rate per product.
     * Any write to `attributes`, `feed_attributes` or `data_version` clears the memo.
     *
     * @since 13.5.8
     * @since 13.6.0 Replaces the `{{CURRENCY}}` placeholder with the feed currency.
     * @access public
     *
     * @return array Legacy-shaped attribute rows (rowCount, attribute, prefix, mapfrom, static_value, value, suffix).
     */
    public function get_attributes() {
        if ( null === $this->resolved_attributes ) {
            $this->resolved_attributes = Product_Feed_Helper::resolve_currency_placeholders( $this->get_unresolved_attributes(), $this );
        }

        return $this->resolved_attributes;
    }

    /**
     * Get the legacy-shaped attribute rows with the `{{CURRENCY}}` placeholder kept.
     *
     * Same rows as get_attributes(), but a ` {{CURRENCY}}` prefix or suffix is not
     * replaced with the feed currency. Use it where the rows can be saved again
     * (export, abilities, CLI), so a saved row keeps following the feed currency.
     *
     * @since 13.6.0
     * @access public
     *
     * @return array Legacy-shaped attribute rows (rowCount, attribute, prefix, mapfrom, static_value, value, suffix).
     */
    public function get_unresolved_attributes() {
        $data_version = is_array( $this->data['data_version'] ?? null ) ? $this->data['data_version'] : array();

        if ( empty( $data_version['feed_attributes'] ) ) {
            return $this->get_raw_attributes();
        }

        /**
         * Filter the legacy-shaped attribute rows a migrated feed serves to legacy consumers.
         *
         * The rows still hold the `{{CURRENCY}}` placeholder. get_attributes()
         * replaces it after this filter.
         *
         * @since 13.5.8
         *
         * @param array        $attributes Legacy-shaped attribute rows.
         * @param Product_Feed $feed       The product feed instance.
         * @return array Legacy-shaped attribute rows.
         */
        return apply_filters(
            'adt_feed_attributes_to_legacy',
            Feed_Attributes_Migrator::to_legacy(
                (array) ( $this->data['feed_attributes'] ?? array() ),
                (string) ( $this->data['channel_hash'] ?? '' )
            ),
            $this
        );
    }

    /**
     * Check that the feed file name and file format are safe to use in a file path.
     *
     * Feed meta can come from outside the admin UI (import, migration, legacy data).
     * A name or format with `../` or an unknown extension would point the feed file
     * outside the feed upload directory, so the path getters refuse them.
     *
     * @since 13.5.9
     * @access private
     *
     * @return bool
     */
    private function has_valid_file_path() {
        return self::is_valid_file_format( $this->file_format ) && self::is_valid_file_name( $this->file_name );
    }

    /**
     * Check that a feed file name is safe to use in a file path.
     *
     * Only A-Z, a-z, 0-9, `_` and `-` are allowed. Code that stores a file name from
     * outside the admin UI (WP-CLI, import) uses this to refuse a bad name before it
     * saves the feed.
     *
     * @since 13.5.9
     * @access public
     *
     * @param mixed $file_name The file name, without the extension.
     * @return bool
     */
    public static function is_valid_file_name( $file_name ) {
        return is_string( $file_name ) && 1 === preg_match( '/^[A-Za-z0-9_-]+\z/', $file_name );
    }

    /**
     * Get the file formats a feed can be written in on this host.
     *
     * This is self::FILE_FORMATS, without `parquet` when the host cannot write it.
     * The format select of the Edit feed page and the WP-CLI commands use it.
     *
     * @since 13.5.9
     * @access public
     *
     * @return string[]
     */
    public static function get_supported_file_formats() {
        $formats = self::FILE_FORMATS;

        if ( ! Feed_Writer_Parquet::is_supported() ) {
            $formats = array_values( array_diff( $formats, array( 'parquet' ) ) );
        }

        return $formats;
    }

    /**
     * Check that a feed can be written in a file format on this host.
     *
     * @since 13.5.9
     * @access public
     *
     * @param mixed $file_format The file format.
     * @return bool
     */
    public static function is_supported_file_format( $file_format ) {
        return in_array( $file_format, self::get_supported_file_formats(), true );
    }

    /**
     * Check that a file format is in the allowlist.
     *
     * @since 13.5.9
     * @access public
     *
     * @param mixed $file_format The file format.
     * @return bool
     */
    public static function is_valid_file_format( $file_format ) {
        return in_array( $file_format, self::FILE_FORMATS, true );
    }

    /**
     * Get the base file format, stripping any .gz suffix.
     *
     * For compressed formats like 'jsonl.gz' or 'csv.gz', returns the underlying
     * format ('jsonl' or 'csv') used for directory naming and temp-file extensions.
     * Declared static so it can be reused across classes without duplicating
     * the stripping logic (e.g. Product_Feed::get_base_file_format( $feed->file_format )).
     *
     * @since 13.5.2
     * @access public
     *
     * @param string $format The file format string to evaluate.
     * @return string
     */
    public static function get_base_file_format( $format ) {
        if ( substr( $format, -3 ) === '.gz' ) {
            return substr( $format, 0, -3 );
        }
        return $format;
    }

    /**
     * Get product feed file format.
     *
     * @since 13.3.5
     * @access public
     *
     * @return string
     */
    public function get_file_url() {
        return self::get_file_url_from_name( $this->file_name, $this->file_format );
    }

    /**
     * Get the feed file URL for a file name and a file format.
     *
     * Returns an empty string when the feed path checks refuse the name or the format.
     * Code that has only the stored meta uses this, so it does not load the full feed.
     *
     * @since 13.5.9
     * @access public
     *
     * @param mixed $file_name   The file name, without the extension.
     * @param mixed $file_format The file format.
     * @return string
     */
    public static function get_file_url_from_name( $file_name, $file_format ) {
        if ( ! self::is_valid_file_name( $file_name ) || ! self::is_valid_file_format( $file_format ) ) {
            return '';
        }

        $upload_dir  = wp_upload_dir();
        $base_url    = set_url_scheme( $upload_dir['baseurl'], is_ssl() ? 'https' : 'http' );
        $base_format = self::get_base_file_format( $file_format );
        return $base_url . '/' . self::UPLOAD_SUB_DIR . '/' . $base_format . '/' . $file_name . '.' . $file_format;
    }

    /**
     * Get file path.
     *
     * @since 13.3.5
     * @access public
     *
     * @return string
     */
    public function get_file_path() {
        if ( ! $this->has_valid_file_path() ) {
            return '';
        }

        $upload_dir  = wp_upload_dir();
        $base_format = self::get_base_file_format( $this->file_format );
        return $upload_dir['basedir'] . '/' . self::UPLOAD_SUB_DIR . '/' . $base_format . '/' . $this->file_name . '.' . $this->file_format;
    }

    /**
     * Get temporary file path.
     *
     * The temp file always uses the base format extension (e.g. .jsonl not .jsonl.gz)
     * because compression happens after writing.
     *
     * Note: `file_name` is intentionally used raw (no `sanitize_file_name()`) — it is
     * generated from a controlled keyspace by `Product_Feed_Helper::generate_legacy_project_hash()`
     * and must match the value used by `get_file_path()` / `get_file_url()` byte-for-byte.
     * Any external source of `file_name` (import, migration) must sanitize at the boundary.
     *
     * @since 13.5.4
     * @access public
     *
     * @return string
     */
    public function get_temp_file_path() {
        if ( ! $this->has_valid_file_path() ) {
            return '';
        }

        $upload_dir  = wp_upload_dir();
        $base_format = self::get_base_file_format( $this->file_format );
        return $upload_dir['basedir'] . '/' . self::UPLOAD_SUB_DIR . '/' . $base_format . '/' . $this->file_name . '_tmp.' . $base_format;
    }

    /**
     * Get the feed file directory path.
     *
     * @since 13.5.4
     * @access public
     *
     * @return string
     */
    public function get_file_dir_path() {
        if ( ! self::is_valid_file_format( $this->file_format ) ) {
            return '';
        }

        $upload_dir  = wp_upload_dir();
        $base_format = self::get_base_file_format( $this->file_format );
        return $upload_dir['basedir'] . '/' . self::UPLOAD_SUB_DIR . '/' . $base_format;
    }

    /**
     * Set default delimiter.
     *
     * @since 13.3.5.3
     * @access protected
     *
     * @return string
     */
    protected function set_default_delimiter() {
        $default_delimiter = '';
        switch ( $this->file_format ) {
            case 'tsv':
                return "\t";
            default:
                return ',';
        }

        $this->data['delimiter'] = $default_delimiter;
    }

    /**
     * Get product feed running process percentage.
     *
     * @since 13.3.5
     * @access public
     *
     * @return string
     */
    public function get_processing_percentage() {
        return 'processing' === $this->data['status'] && 0 < $this->data['products_count']
            ? round( ( $this->data['total_products_processed'] / $this->data['products_count'] ) * 100 )
            : 0;
    }

    /**
     * Get feed ID by project hash.
     *
     * @since 13.3.5
     * @access public
     *
     * @param string $project_hash Project hash.
     * @return int|bool
     */
    public function get_feed_id_by_project_hash( $project_hash ) {
        global $wpdb;

        $query = $wpdb->prepare(
            "SELECT ID FROM {$wpdb->posts} AS p
                LEFT JOIN {$wpdb->postmeta} AS pm
                    ON p.ID = pm.post_id
                WHERE p.post_type = %s 
                    AND pm.meta_key = %s
                    AND pm.meta_value = %s",
            self::POST_TYPE,
            'adt_legacy_project_hash',
            $project_hash
        );

        $result = $wpdb->get_var( $query ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

        if ( $result ) {
            return absint( $result );
        }

        return false;
    }

    /**
     * Get legacy country name.
     *
     * This method is used to get the legacy country name.
     * We used to store the country name in the codebase, but now use the country code available in WooCommerce.
     *
     * @since 13.3.5
     * @access public
     *
     * @return string
     */
    public function get_legacy_country() {
        $legacy_countries = include ADT_PFP_PLUGIN_DIR_PATH . 'includes/I18n/legacy_countries.php';
        return $legacy_countries[ $this->country ] ?? '';
    }

    /**
     * Add history product.
     *
     * @since 13.3.5
     * @access public
     *
     * @param int $products_count Products count.
     */
    public function add_history_product( $products_count ) {
        // Filter the amount of history products in the system report.
        $max_history_products = apply_filters( 'adt_product_feed_max_history_products', 10 );

        $count_timestamp = gmdate( 'd M Y H:i:s' );

        $this->data['history_products'][][ $count_timestamp ] = $products_count;

        // Remove old history products.
        if ( count( $this->data['history_products'] ) > $max_history_products ) {
            // trim the array to the max history products but preserve the last updated key.
            $this->data['history_products'] = array_slice( $this->data['history_products'], - $max_history_products, null, true );
        }
    }

    /**
     * Get the newest entry in the products history.
     *
     * The history records the number of products actually written to the feed file at
     * the end of each generation, keyed by the timestamp of that count (see
     * add_history_product()). That number is what a merchant means by "products in the
     * feed". products_count answers a different question: it is the number of products
     * the run started from, counted before any filter or rule ran, so a feed that
     * filters by category reports the same products_count as one that does not.
     *
     * The count is null when the history is empty. That does not prove the feed never
     * generated: a feed that generated before history tracking existed, or whose stats
     * cron never wrote an entry, also has an empty history. Pair the null with an empty
     * last_updated before you tell a merchant the feed has not generated yet.
     *
     * The date is a GMT 'd M Y H:i:s' string, empty for a history entry written before
     * the timestamp key existed.
     *
     * @since 13.5.8
     * @access public
     *
     * @return array {
     *     @type int|null $count The products written by the most recent generation.
     *     @type string   $date  When that count was taken, as a GMT date string.
     * }
     */
    public function get_latest_products_in_feed() {
        return self::parse_latest_products_in_feed( $this->history_products );
    }

    /**
     * Get the label shown for each reason in EXCLUSION_REASONS.
     *
     * @since 13.5.9
     * @access public
     *
     * @return array Labels keyed by EXCLUSION_REASONS.
     */
    public static function get_exclusion_labels() {
        return array(
            'not_queried'        => __( 'Not returned by the product query', 'woo-product-feed-pro' ),
            'invalid_product'    => __( 'Not a valid product', 'woo-product-feed-pro' ),
            'not_sold'           => __( 'Not sold in the order lookback', 'woo-product-feed-pro' ),
            'catalog_visibility' => __( 'Hidden by catalog visibility', 'woo-product-feed-pro' ),
            'image_size'         => __( 'Image size validation', 'woo-product-feed-pro' ),
            'manual'             => __( 'Manually excluded products', 'woo-product-feed-pro' ),
            'variable_parent'    => __( 'Variable products (parent)', 'woo-product-feed-pro' ),
            'default_variation'  => __( '"Only include default variation"', 'woo-product-feed-pro' ),
            'lowest_variation'   => __( '"Only include lowest priced variation"', 'woo-product-feed-pro' ),
            'channel_variation'  => __( 'Channel variation rules', 'woo-product-feed-pro' ),
            'nested_variation'   => __( 'Variations nested in their parent', 'woo-product-feed-pro' ),
            'extension'          => __( 'Excluded by an integration', 'woo-product-feed-pro' ),
            'filters_rules'      => __( 'Filters & Rules', 'woo-product-feed-pro' ),
        );
    }

    /**
     * Add the drop counts of one batch to the run in progress.
     *
     * @since 13.5.9
     * @access public
     *
     * @param array $counts Products dropped per reason, keyed by EXCLUSION_REASONS.
     */
    public function add_run_exclusions( $counts ) {
        $totals = (array) $this->run_exclusions;
        foreach ( $counts as $reason => $count ) {
            $totals[ $reason ] = (int) ( $totals[ $reason ] ?? 0 ) + (int) $count;
        }
        $this->run_exclusions = $totals;
    }

    /**
     * Compare the products the last run should have written with the products it wrote.
     *
     * Expected is the products_count the run started from, minus every product the run
     * dropped for a known reason. Actual is the count taken off the finished file. A gap
     * between the two means products went missing without a recorded reason.
     *
     * Only a feed whose last run completed has a report: a cancelled run also writes a
     * file count, but of a partial file. The file is counted just after the run ends, so
     * the report also waits until the newest count is not older than the run. A Google
     * Product Review feed has no report.
     *
     * @since 13.5.9
     * @access public
     *
     * @return array|null {
     *     @type int   $baseline The products_count the last run started from.
     *     @type array $counts   Products dropped per reason, keyed by EXCLUSION_REASONS.
     *     @type int   $expected $baseline minus every dropped product.
     *     @type int   $actual   Products written to the feed file.
     * } Null until a full run has completed and its file has been counted.
     */
    public function get_expected_vs_actual() {
        $last_run = (array) $this->last_run_exclusions;
        $latest   = $this->get_latest_products_in_feed();
        if ( 'ready' !== $this->status || ! isset( $last_run['products_count'] ) || null === $latest['count'] ) {
            return null;
        }

        // A review feed writes review rows, not product rows, so its file count is not comparable.
        $channel = $this->get_channel();
        if ( isset( $channel['name'] ) && 'Google Product Review' === $channel['name'] ) {
            return null;
        }

        if ( ! empty( $last_run['date'] ) && strtotime( $latest['date'] . ' UTC' ) < strtotime( $last_run['date'] . ' UTC' ) ) {
            return null;
        }

        $counts = array();
        foreach ( self::EXCLUSION_REASONS as $reason ) {
            $counts[ $reason ] = (int) ( $last_run['counts'][ $reason ] ?? 0 );
        }

        $baseline = (int) $last_run['products_count'];

        // products_count counts the whole catalogue, but the query can return fewer rows:
        // a language filter from a translation add-on, password-protected products, or
        // products deleted during the run. Those rows were never read, so they are shown
        // as their own line instead of as missing products.
        if ( isset( $last_run['counts']['walked'] ) ) {
            $counts['not_queried'] = max( 0, $baseline - (int) $last_run['counts']['walked'] );
        }

        return array(
            'baseline' => $baseline,
            'counts'   => $counts,
            'expected' => max( 0, $baseline - array_sum( $counts ) ),
            'actual'   => (int) $latest['count'],
        );
    }

    /**
     * Read the newest entry out of a raw products history.
     *
     * Same contract as get_latest_products_in_feed(), but it takes the history array
     * directly, so a caller that already holds the raw adt_history_products meta -
     * the weekly usage check-in reads every feed in one query - does not have to load
     * a feed object to get the count.
     *
     * @since 13.5.8
     * @access public
     *
     * @param mixed $history The products history, as stored in adt_history_products.
     * @return array {
     *     @type int|null $count The products written by the most recent generation.
     *     @type string   $date  When that count was taken, as a GMT date string.
     * }
     */
    public static function parse_latest_products_in_feed( $history ) {
        $history = (array) $history;

        if ( empty( $history ) ) {
            return array(
                'count' => null,
                'date'  => '',
            );
        }

        $latest = end( $history );

        // Entries are a single-element [ timestamp => count ] array, but tolerate a
        // bare count from a history written before the timestamp key was added. A
        // non-numeric entry is a damaged row, not a count of zero, so it reads as no
        // recorded count - the check-in must never report a damaged feed as empty.
        if ( ! is_array( $latest ) ) {
            return array(
                'count' => is_numeric( $latest ) ? (int) $latest : null,
                'date'  => '',
            );
        }

        $count = reset( $latest );

        return array(
            'count' => is_numeric( $count ) ? (int) $count : null,
            'date'  => (string) key( $latest ),
        );
    }

    /**
     * End a run that cannot go on: set the feed to `error`, reset the run state and save.
     *
     * @since 13.5.9
     * @access private
     *
     * @return bool Always false, so a caller can return it.
     */
    private function stop_run_with_error() {
        $this->status       = 'error';
        $this->last_updated = gmdate( 'd M Y H:i:s' );
        $this->set_run_state();
        $this->save();

        return false;
    }

    /**
     * Set the run-scoped fields that every start and end of a generation run touches.
     *
     * These four move as a set - how far the run got, the size it is working in, its
     * keyset resume point, and what started it - and are assigned at six sites (run
     * start, completion, caught error, the admin and WP-CLI cancel paths, and the
     * race-condition harness). Keeping the list here means a field added to the run
     * state is added once instead of in six places, one of which is easy to miss.
     *
     * Called with no arguments this clears the state, which is what a run that has
     * ended wants; generate() passes the size and context the new run starts with.
     * Status, last_updated and the adaptive counters differ per caller and stay with
     * the caller, as does the save() - callers set other fields alongside and persist
     * them in one write.
     *
     * @since 13.5.7
     * @access public
     *
     * @param int    $batch_size The batch size the run starts with, or 0 when clearing.
     * @param string $context    The context that started the run, or '' when clearing.
     * @return void
     */
    public function set_run_state( $batch_size = 0, $context = '' ) {
        $this->total_products_processed = 0;
        $this->batch_size               = (int) $batch_size;
        $this->batch_cursor             = array(); // A run never inherits another run's resume point.
        $this->batch_pending_variations = array(); // Nor another run's half-collected variations.
        $this->run_exclusions           = array(); // Nor another run's drop counts.
        $this->executed_from            = $context;

        // save() skips run_exclusions, so its reset is written here.
        if ( $this->id ) {
            update_post_meta( $this->id, self::META_PREFIX . 'run_exclusions', array() );
        }
    }

    /**
     * Put the feed into the state a user-cancelled run leaves it in.
     *
     * The admin AJAX handler and the WP-CLI command both cancel a run, and both have
     * to land on the same fields; keeping that set here means a field added to
     * "cancelled" is added once rather than in two files. Unscheduling the batches,
     * the surrounding do_action() hooks and the stats re-count stay with the callers,
     * as does the save() - each persists this alongside its own writes.
     *
     * @since 13.5.7
     * @access public
     *
     * @return void
     */
    public function cancel_run() {
        $this->set_run_state();
        $this->adaptive_batch_attempt = 0; // A user cancel is not a crash - clear the write-ahead marker.
        $this->status                 = 'stopped';
        $this->last_updated           = gmdate( 'd M Y H:i:s' );
    }

    /**
     * Generate product feed.
     *
     * @since 13.4.1
     * @access public
     *
     * @param string $context The context of the generation. 'schedule' or 'manual'.
     */
    public function generate( $context = 'schedule' ) {
        // Nothing to generate for a feed that was never saved. See register_action()
        // for why an unsaved feed must never reach the scheduler.
        if ( $this->id <= 0 ) {
            return false;
        }

        // Guard: skip if feed is already being processed to prevent concurrent generation.
        if ( 'processing' === $this->status ) {
            if ( function_exists( 'wc_get_logger' ) ) {
                wc_get_logger()->warning(
                    'Skipping feed generation: feed is already processing',
                    array(
                        'source'  => 'woo-product-feed-pro',
                        'feed_id' => $this->id,
                        'context' => $context,
                    )
                );
            }
            return false;
        }

        // Stop a feed whose file name or format is not safe to use in a file path. The
        // path getters return an empty string for it, so the writers have no file to use.
        if ( ! $this->has_valid_file_path() ) {
            if ( function_exists( 'wc_get_logger' ) ) {
                wc_get_logger()->error(
                    'Skipping feed generation: the feed file name or file format is not valid',
                    array(
                        'source'     => 'woo-product-feed-pro',
                        'feed_id'    => $this->id,
                        'feed_title' => $this->title,
                        'context'    => $context,
                    )
                );
            }

            return $this->stop_run_with_error();
        }

        // Stop an XML feed before it starts when the server cannot write XML at all.
        // Without this the run dies deep inside the writer on `new XMLWriter()` and the
        // only trace is a caught exception, leaving the feed on `error` with nothing to
        // read anywhere. Failing here records the real reason and names the extension.
        $missing_extensions = Product_Feed_Helper::feed_needs_xml_php_extensions( $this )
            ? Product_Feed_Helper::get_missing_xml_php_extensions()
            : array();

        if ( ! empty( $missing_extensions ) ) {
            $this->log_missing_xml_php_extensions( $missing_extensions, $context );

            return $this->stop_run_with_error();
        }

        // Same reasoning as the XML gate above, for Parquet. Without this the run walks
        // the whole catalogue, the writer refuses every batch, no temp file is ever
        // created, and the feed still finishes on `ready` with a fresh timestamp - so the
        // merchant sees a successful run while the file on disk is the previous one's.
        if ( 'parquet' === $this->file_format && ! Feed_Writer_Parquet::is_supported() ) {
            if ( function_exists( 'wc_get_logger' ) ) {
                wc_get_logger()->error(
                    'Skipping feed generation: ' . Feed_Writer_Parquet::get_unsupported_reason(),
                    array(
                        'source'      => 'woo-product-feed-pro',
                        'feed_id'     => $this->id,
                        'feed_title'  => $this->title,
                        'context'     => $context,
                        'file_format' => $this->file_format,
                    )
                );
            }

            return $this->stop_run_with_error();
        }

        if ( $this->is_adaptive_batch_enabled() ) {
            // The write-ahead marker is still set from the previous run: that
            // batch never survived, and the process died in a way no shutdown
            // handler could see (e.g. SIGKILL from a host process killer).
            // Learn from it before sizing this run.
            if ( $this->adaptive_batch_attempt > 0 ) {
                $this->learn_from_unclean_crash();
            }

            // After repeated crashed runs, stop burning the host with scheduled
            // retries: park the feed and surface an admin notice. A manual
            // refresh still runs, and a completed run resets the counter and
            // un-parks the feed.
            if ( 'schedule' === $context && $this->adaptive_crash_count >= self::ADAPTIVE_MAX_CRASHES ) {
                $this->save(); // Persist any crash-learning from above.
                self::flag_blocked_feed( $this->id, $this->title, (int) $this->adaptive_crash_count );

                if ( function_exists( 'wc_get_logger' ) ) {
                    wc_get_logger()->warning(
                        'Skipping scheduled feed generation: parked after repeated crashed runs',
                        array(
                            'source'      => 'woo-product-feed-pro',
                            'feed_id'     => $this->id,
                            'crash_count' => (int) $this->adaptive_crash_count,
                        )
                    );
                }
                return false;
            }
        }

        // Log when feed generation starts.
        $logging = get_option( 'adt_enable_logging', 'no' );
        if ( 'yes' === $logging ) {
            $start_info  = array(
                'feed_id'        => $this->id,
                'feed_title'     => $this->title,
                'execution_date' => current_time( 'Y-m-d H:i:s' ),
                'context'        => $context,
                'channel'        => $this->channel,
                'file_format'    => $this->file_format,
                'action'         => 'Feed generation started',
            );
            $log_message = 'Product Feed Generation Started: ' . print_r( $start_info, true ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_print_r

            $logger = new \WC_Logger();
            $logger->add( 'Product Feed Pro by AdTribes.io', $log_message, 'info' );

            if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                error_log( $log_message ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            }
        }

        // Get the total number of products.
        $published_products = Product_Feed_Helper::get_feed_total_published_products( $this );
        $batch_size         = Product_Feed_Helper::get_batch_size( $this, $published_products );

        if ( $this->is_adaptive_batch_enabled() ) {
            $batch_size = $this->get_adaptive_start_batch_size( $batch_size );
        }

        // Set feed status to processing.
        $this->status = 'processing';

        // Stamp this run so its batches can be told apart from any earlier run's.
        $this->start_run();

        // Update the feed with the total number of products.
        $this->products_count = intval( $published_products );
        $this->set_run_state( $batch_size, $context );
        $this->save();

        return Cron::schedule_next_batch( $this->id, 0, $batch_size, $this->batch_run_id );
    }

    /**
     * Run batch event.
     *
     * @since 13.4.1
     * @access public
     *
     * @param int    $offset     The offset of the batch.
     * @param int    $batch_size The batch size.
     * @param string $context The context of the generation. 'ajax' or 'cron'.
     * @param string $run_id     The generation run this batch belongs to. Empty falls
     *                           back to the feed's current run, for callers that
     *                           continue a run rather than carrying its ID (AJAX).
     */
    public function run_batch_event( $offset = 0, $batch_size = 0, $context = '', $run_id = '' ) {
        // Register shutdown handler only once per request to avoid duplicate registrations.
        if ( ! self::$shutdown_handler_registered ) {
            register_shutdown_function( array( $this, 'handle_fatal_error' ), $context );
            self::$shutdown_handler_registered = true;
        }

        $run_id = '' !== (string) $run_id ? (string) $run_id : (string) $this->batch_run_id;

        // Nothing about a superseded run should reach the file: its rows would land
        // in the current run's output and its offsets are measured against a run
        // that no longer exists. Checked again after the batch, in case the takeover
        // lands while this one is working.
        if ( $this->is_run_superseded( $run_id ) ) {
            $this->log_superseded_batch( $offset, $run_id );
            return;
        }

        // Stop a run whose feed file name or format is not safe to use in a file path,
        // for example a run that was queued before an upgrade to the path checks. The
        // path getters return an empty string for it, and the writers fail on it.
        if ( ! $this->has_valid_file_path() ) {
            if ( function_exists( 'wc_get_logger' ) ) {
                wc_get_logger()->error(
                    'Stopping feed batch: the feed file name or file format is not valid',
                    array(
                        'source'     => 'woo-product-feed-pro',
                        'feed_id'    => $this->id,
                        'feed_title' => $this->title,
                        'context'    => $context,
                        'offset'     => $offset,
                    )
                );
            }

            $this->stop_run_with_error();

            // Tell an AJAX batch now, as the catch path below does.
            if ( 'ajax' === $context && wp_doing_ajax() ) {
                wp_send_json_error(
                    array(
                        'feed_id' => $this->id,
                        'message' => __( 'The feed file name or file format is not valid.', 'woo-product-feed-pro' ),
                        'status'  => $this->status,
                    )
                );
            }

            return;
        }

        // Mark the run as alive before the work starts, so a batch that takes a
        // while is not mistaken for a stalled run by a scheduled run firing
        // alongside it.
        $this->touch_run_activity();

        try {
            // Log memory usage at the start of batch processing.
            $this->log_memory_usage( 'Batch start', $offset, $batch_size );

            // Check memory availability (logs warning if low, but doesn't prevent execution).
            $this->check_memory_availability();

            /**
             * Before product feed batch processing action.
             *
             * @since 13.5.1
             *
             * @param int    $feed_id    Feed ID.
             * @param int    $offset     Batch offset.
             * @param int    $batch_size Batch size.
             */
            do_action( 'adt_before_product_feed_batch_processing', $this->id, $offset, $batch_size );

            // Create the product class instance.
            $get_product_class = new \WooSEA_Get_Products();

            // Record the batch in flight so a fatal (OOM/timeout) can be
            // attributed to it by the shutdown handler. Carry the crashed feed's
            // identity too, so the fatal-error log names it rather than the first
            // feed instance the handler happened to be registered with.
            self::$current_run = array(
                'feed_id'         => $this->id,
                'batch_size'      => (int) $batch_size,
                'title'           => $this->title,
                'channel'         => $this->channel,
                'file_format'     => $this->file_format,
                'products_count'  => $this->products_count,
                'processed_count' => $this->total_products_processed,
            );

            // Write-ahead marker: persist the size being attempted BEFORE the
            // batch runs. A surviving batch clears it below; if the process
            // dies in a way no shutdown handler can see (e.g. SIGKILL from a
            // host process killer), the next generate() finds it still set and
            // treats it as a crash at this size.
            if ( $this->is_adaptive_batch_enabled() ) {
                $this->adaptive_batch_attempt = (int) $batch_size;
                update_post_meta( $this->id, self::META_PREFIX . 'adaptive_batch_attempt', (int) $batch_size );
            }

            // Reset the peak tracker where available (PHP 8.2+) so the reading
            // after the batch reflects THIS batch, not an earlier one in the
            // same request. On older PHP the baseline below serves instead.
            if ( function_exists( 'memory_reset_peak_usage' ) ) {
                memory_reset_peak_usage();
            }
            $peak_before = memory_get_peak_usage( true );

            // Time the batch so the size can adapt to what this host actually handled.
            $batch_started_at = microtime( true );

            // This is where errors might occur. The try block holds only the batch, because the
            // AJAX response below ends the request with die, and PHP skips a finally block on die.
            try {
                $batch_exclusions = $get_product_class->woosea_get_products( $this, $offset, $batch_size );
            } finally {
                /**
                 * After product feed batch processing action.
                 *
                 * Runs after the products of each batch are processed, also when the batch throws.
                 * Use it to undo what a `woosea_before_get_products` callback changed for the batch,
                 * for example the language. Only the last batch fires `adt_after_product_feed_generation`.
                 * It can run without `woosea_before_get_products`, for example when the feed channel
                 * is empty, so a callback must check that its change was made before it undoes it.
                 *
                 * @since 13.6.0
                 *
                 * @param int $feed_id    Feed ID.
                 * @param int $offset     Batch offset.
                 * @param int $batch_size Batch size.
                 */
                do_action( 'adt_after_product_feed_batch_processing', $this->id, (int) $offset, (int) $batch_size );
            }

            $batch_elapsed = microtime( true ) - $batch_started_at;

            // The batch survived - a fatal from here on is not a batch-size
            // problem. Clear the stash and the write-ahead marker (the marker
            // is persisted by the save() below).
            self::$current_run            = null;
            $this->adaptive_batch_attempt = 0;

            // Stop if the run this batch belongs to has been superseded while the
            // batch was working. Both the progress counter this worker is about to
            // write and the next batch it would chain describe a run that no longer
            // exists, so saving either would overwrite the current run's state.
            if ( $this->is_run_superseded( $run_id ) ) {
                $this->log_superseded_batch( $offset, $run_id );

                // Clear the write-ahead marker this batch set, so the run that
                // replaced it is not charged with a crash at this batch size.
                if ( $this->is_adaptive_batch_enabled() ) {
                    update_post_meta( $this->id, self::META_PREFIX . 'adaptive_batch_attempt', 0 );
                }

                return;
            }

            // Added only now: a superseded batch must not write its counts into the run that
            // replaced it. Written straight to meta, because save() skips this field.
            if ( is_array( $batch_exclusions ) ) {
                $this->add_run_exclusions( $batch_exclusions );
                update_post_meta( $this->id, self::META_PREFIX . 'run_exclusions', $this->run_exclusions );
            }

            // Log memory usage after processing.
            $this->log_memory_usage( 'Batch end', $offset, $batch_size );

            // Update the total number of products processed. This uses the size that
            // was just processed ($batch_size), not the next one.
            $offset_before                  = $this->total_products_processed;
            $this->total_products_processed = min( $offset_before + $batch_size, $this->products_count );
            $processed_this_batch           = $this->total_products_processed - $offset_before;

            // Decide the size for the NEXT batch. The completion/offset math above
            // intentionally still uses the size just processed.
            $next_batch_size = $batch_size;
            if ( $this->is_adaptive_batch_enabled() ) {
                $memory_pressed  = false;
                $next_batch_size = $this->calculate_next_batch_size( $batch_size, $batch_elapsed, $peak_before, $memory_pressed );

                // Warm-start only from a full batch that stayed within the time budget
                // AND did not hit memory pressure, so a repeat run never *starts* larger
                // than a size this host has actually sustained comfortably. A partial
                // final batch finishes fast and would otherwise over-project the
                // warm-start size; a memory-pressured batch was just halved for the next
                // step, so persisting its (pressured) size would warm-start into the same
                // pressure every run on a memory-constrained host.
                if ( $processed_this_batch >= $batch_size && $batch_elapsed <= $this->get_batch_time_budget() && ! $memory_pressed ) {
                    $this->adaptive_last_batch_size = $batch_size;
                }

                $this->log_adaptive_batch( $batch_size, $next_batch_size, $batch_elapsed );
            }

            /**
             * Batch processing.
             *
             * If the batch size is less than the total number of published products, then we need to create a batch.
             * The batching logic is from the legacy code base as it's has the batch size.
             * We need to refactor this logic so it's not stupid.
             */
            if ( $this->total_products_processed >= $this->products_count || $batch_size >= $this->products_count ) { // End of processing.
                // Set status to ready.
                $this->status = 'ready';

                // Keep the drop counts of this run for the Expected vs Actual report.
                $this->last_run_exclusions = array(
                    'products_count' => (int) $this->products_count,
                    'counts'         => (array) $this->run_exclusions,
                    'date'           => gmdate( 'd M Y H:i:s' ),
                );

                // Set counters back to 0.
                $this->set_run_state();

                // A completed run is evidence the host handles the current
                // sizes: let a crash-learned ceiling recover gradually instead
                // of pinning the feed forever (AIMD across runs). Fully lifted
                // once it reaches the absolute maximum.
                if ( $this->is_adaptive_batch_enabled() && $this->adaptive_batch_ceiling > 0 ) {
                    $ceiling                      = (int) ceil( $this->adaptive_batch_ceiling * self::ADAPTIVE_CEILING_RECOVERY );
                    $this->adaptive_batch_ceiling = $ceiling >= self::ADAPTIVE_MAX_BATCH ? 0 : $ceiling;
                }

                // A completed run also clears crash tracking and un-parks the
                // feed from the repeated-crash admin notice.
                $this->adaptive_crash_count   = 0;
                $this->adaptive_batch_attempt = 0;
                self::unflag_blocked_feed( $this->id );

                // Set last updated date and time.
                $this->last_updated = gmdate( 'd M Y H:i:s' );
            }

            // Save feed changes.
            $this->save();

            if ( 'ready' === $this->status ) {
                // Log when feed generation ends.
                $logging = get_option( 'adt_enable_logging', 'no' );
                if ( 'yes' === $logging ) {
                    // No `processed_count` here. It only ever repeated products_count:
                    // total_products_processed is a batch-size accumulator clamped to
                    // products_count, and completion requires it to have reached that
                    // clamp, so the pair always matched however much the file held. The
                    // rows the file really carries are counted off the finished file and
                    // logged by Cron::as_product_feed_update_stats().
                    $end_info = array(
                        'feed_id'        => $this->id,
                        'feed_title'     => $this->title,
                        'execution_date' => current_time( 'Y-m-d H:i:s' ),
                        'context'        => $context,
                        'products_count' => $this->products_count,
                        'channel'        => $this->channel,
                        'file_format'    => $this->file_format,
                        'file_url'       => $this->file_url,
                        'action'         => 'Feed generation completed',
                    );

                    // A published variation stays published when its parent product is
                    // set to draft, pending or private - WooCommerce has no separate
                    // status control for one - and no feed can carry it, because the row
                    // has no published product page behind it. Those variations are left
                    // out of products_count as well, so without this line nothing in the
                    // log tells a merchant that part of the catalogue never reached the
                    // file.
                    //
                    // The figure is catalogue-wide, not run-scoped: it counts the
                    // published variations no feed can reach, not the ones this run
                    // dropped. Feed filters and category restrictions are applied
                    // per-product downstream, so a narrower feed cannot narrow it, and
                    // the key is named for the catalogue to keep it from reading as a
                    // count of this run.
                    if ( $this->include_product_variations ) {
                        $end_info['catalogue_variations_with_unpublished_parent'] = Product_Feed_Helper::get_total_variations_with_unpublished_parent();
                    }

                    $log_message = 'Product Feed Generation Completed: ' . print_r( $end_info, true ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_print_r

                    $logger = new \WC_Logger();
                    $logger->add( 'Product Feed Pro by AdTribes.io', $log_message, 'info' );

                    if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                        error_log( $log_message ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
                    }
                }

                $this->move_feed_file_to_final();

                // Check the amount of products in the feed and update the history count.
                as_schedule_single_action( time() + 1, ADT_PFP_AS_PRODUCT_FEED_UPDATE_STATS, array( 'feed_id' => $this->id ) );

                /**
                 * After feed generation action.
                 */
                do_action( 'adt_after_product_feed_generation', $this->id, $offset, $batch_size );

                if ( 'ajax' === $context && defined( 'DOING_AJAX' ) && DOING_AJAX ) {
                    wp_send_json_success(
                        array(
                            'feed_id'    => $this->id,
                            'offset'     => $this->total_products_processed,
                            'batch_size' => $batch_size,
                            'status'     => $this->status,
                        )
                    );
                }

                return;
            }

            // Run next batch event via AJAX or cron, using the adaptively-sized next batch.
            if ( 'ajax' === $context && defined( 'DOING_AJAX' ) && DOING_AJAX ) {
                wp_send_json_success(
                    array(
                        'feed_id'    => $this->id,
                        'offset'     => $this->total_products_processed,
                        'batch_size' => $next_batch_size,
                        'status'     => $this->status,
                    )
                );
            } else {
                Cron::schedule_next_batch( $this->id, $this->total_products_processed, $next_batch_size, $run_id );
            }
        } catch ( \Throwable $e ) {

            // Always log a failed run, whether or not "Enable logging" is on. The setting
            // gates the routine start/end/progress entries, but an exception here is the
            // only record of why a feed broke: it leaves no entry in the WooCommerce
            // fatal-errors log and none in the Scheduled Actions failed list, so gating it
            // means the site owner has nothing to read and no way to reproduce it after
            // the fact. One entry per failed batch, so this stays quiet on a healthy site.
            // A callback of adt_after_product_feed_batch_processing that throws replaces the
            // batch exception, so also log the replaced one, which is the real batch error.
            $previous       = $e->getPrevious();
            $previous_error = $previous ? $previous->getMessage() . ' (' . $previous->getFile() . ':' . $previous->getLine() . ')' : '';
            $error_info     = array(
                'feed_id'         => $this->id,
                'feed_title'      => $this->title,
                'execution_date'  => gmdate( 'Y-m-d H:i:s' ),
                'context'         => $context,
                'offset'          => $offset,
                'batch_size'      => $batch_size,
                'error_message'   => $e->getMessage(),
                'error_code'      => $e->getCode(),
                'error_file'      => $e->getFile(),
                'error_line'      => $e->getLine(),
                'previous_error'  => $previous_error,
                'products_count'  => $this->products_count,
                'processed_count' => $this->total_products_processed,
                'channel'         => $this->channel,
                'file_format'     => $this->file_format,
            );
            $log_message    = 'Product Feed Error: ' . print_r( $error_info, true ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_print_r

            $logger = new \WC_Logger();
            $logger->add( 'Product Feed Pro by AdTribes.io', $log_message, 'error' );

            if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                error_log( $log_message ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            }

            // Set status to error.
            $this->status = 'error';

            // Set counters back to 0.
            $this->set_run_state();

            // A caught exception is a logic/data problem, not resource
            // exhaustion - clear the write-ahead marker so it is not counted
            // as a batch-size crash by the next run. Also clear the in-flight
            // stash (mirroring the success path) so a later unrelated fatal in
            // the same request is not misattributed to this batch by the
            // shutdown handler and used to halve its learned size.
            self::$current_run            = null;
            $this->adaptive_batch_attempt = 0;

            // Save feed changes.
            $this->save();

            // If this is an AJAX request, send back the error.
            if ( 'ajax' === $context && defined( 'DOING_AJAX' ) && DOING_AJAX ) {
                wp_send_json_error(
                    array(
                        'feed_id' => $this->id,
                        'message' => $e->getMessage(),
                        'status'  => $this->status,
                    )
                );
            }
        }
    }

    /**
     * Take ownership of the feed for a new generation run.
     *
     * Written straight to meta rather than left to save(), because the blanket
     * meta save deliberately skips these fields - see save_meta_data().
     *
     * @since 13.5.7
     * @access private
     */
    private function start_run() {
        $this->data['batch_run_id'] = wp_generate_uuid4();
        update_post_meta( $this->id, self::META_PREFIX . 'batch_run_id', $this->data['batch_run_id'] );

        $this->touch_run_activity();
    }

    /**
     * Log a batch that was dropped because its run no longer owns the feed.
     *
     * @since 13.5.7
     * @access private
     *
     * @param int    $offset The offset of the discarded batch.
     * @param string $run_id The run ID the batch belonged to.
     */
    private function log_superseded_batch( $offset, $run_id ) {
        if ( ! function_exists( 'wc_get_logger' ) ) {
            return;
        }

        wc_get_logger()->warning(
            'Discarding feed batch: the generation run it belongs to has been superseded',
            array(
                'source'  => 'woo-product-feed-pro',
                'feed_id' => $this->id,
                'offset'  => $offset,
                'run_id'  => $run_id,
            )
        );
    }

    /**
     * Record that the generation run in flight is still making progress.
     *
     * Written straight to meta as well as to the in-memory data, because the
     * scheduled-run guard reads it from another request while this batch is still
     * executing - a value that only reaches the database when the batch finishes
     * would leave a long batch looking stalled for its whole duration.
     *
     * @since 13.5.7
     * @access private
     */
    private function touch_run_activity() {
        $now = time();

        $this->data['batch_last_active'] = $now;
        update_post_meta( $this->id, self::META_PREFIX . 'batch_last_active', $now );
    }

    /**
     * Whether the generation run a batch belongs to has been superseded.
     *
     * Reads the feed's current run ID straight from the database, bypassing the
     * object cache: the run may have been replaced by another request after this
     * one loaded the feed, which is precisely the case worth detecting.
     *
     * Busting the cache means dropping the feed post's whole meta cache, since
     * WordPress has no per-key invalidation - that is deliberate, not an oversight.
     * It costs one extra meta query per call, which at a couple of calls per batch
     * and roughly a batch a minute is not worth trading a correct read for.
     *
     * @since 13.5.7
     * @access private
     *
     * @param string $run_id The run ID the batch belongs to.
     * @return bool
     */
    private function is_run_superseded( $run_id ) {
        // A batch queued before run IDs existed cannot be placed in a run, so it
        // is given the benefit of the doubt rather than dropped.
        if ( '' === (string) $run_id ) {
            return false;
        }

        wp_cache_delete( $this->id, 'post_meta' );
        $current_run_id = (string) Helper::get_post_meta_safely( $this->id, self::META_PREFIX . 'batch_run_id' );

        return '' !== $current_run_id && $current_run_id !== (string) $run_id;
    }

    /**
     * Whether this batch is the first of its run to write the feed file.
     *
     * The temp file is appended to across the batches of a run, so exactly one
     * batch may start it: the first to write truncates any leftover file and lays
     * down the header or XML root, and the rest append. That used to be inferred
     * from `total_products_processed == 0`, which describes the feed's progress
     * counter rather than the file - so a run that started over while the counter
     * was non-zero appended to the previous run's rows instead of replacing them,
     * duplicating every product the earlier run had already written. The file now
     * records the run that owns it, and this returns true exactly when that
     * ownership is about to change.
     *
     * The owning run is kept in its own meta key rather than on the feed's data,
     * because it describes the file on disk and not the feed's configuration, and
     * must not be rewritten by an unrelated save().
     *
     * Note that this is side-effecting: the call that answers yes claims the file
     * for the run. It must therefore be called once per batch before any writer
     * runs - see woosea_get_products() - because most of the call sites ask behind
     * a file_exists() check and would skip the claim on the batch that creates the
     * file, leaving the next batch to truncate it.
     *
     * @since 13.5.7
     * @access public
     *
     * @return bool
     */
    public function is_first_write_of_run() {
        if ( null !== $this->first_write_of_run ) {
            return $this->first_write_of_run;
        }

        $run_id = (string) $this->batch_run_id;

        // A run started before this release has no ID to key the file on: fall
        // back to the progress counter, which is what gated truncation until now.
        // Memoised like the run-ID branch, so that the counter advancing as the
        // batch processes products cannot change the answer partway through it.
        if ( '' === $run_id ) {
            $this->first_write_of_run = 0 === (int) $this->total_products_processed;

            return $this->first_write_of_run;
        }

        $owner_run_id             = (string) Helper::get_post_meta_safely( $this->id, self::META_PREFIX . 'temp_file_run_id' );
        $this->first_write_of_run = $owner_run_id !== $run_id;

        if ( $this->first_write_of_run ) {
            // Claim the file for this run, so the batches that follow append to it.
            update_post_meta( $this->id, self::META_PREFIX . 'temp_file_run_id', $run_id );
        }

        return $this->first_write_of_run;
    }

    /**
     * Handle fatal errors during batch processing.
     *
     * @since 13.5.1
     * @access public
     *
     * @param string $context The context of the generation. 'ajax' or 'cron'.
     */
    public function handle_fatal_error( $context = '' ) {
        $error = error_get_last();

        // Check if this is a fatal error.
        if ( null === $error || ! in_array( $error['type'], array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR ), true ) ) {
            return;
        }

        // Attribute the fatal to the feed whose batch was actually in flight.
        // Action Scheduler can chain batches for different feeds through one
        // request, while this handler is only registered with the first
        // instance that processed a batch. Fall back to $this when no batch is
        // stashed (e.g. a fatal outside batch processing).
        $run     = is_array( self::$current_run ) ? self::$current_run : array();
        $feed_id = ! empty( $run['feed_id'] ) ? (int) $run['feed_id'] : $this->id;

        // Log the fatal error.
        $logging = get_option( 'adt_enable_logging', 'no' );
        if ( 'yes' === $logging ) {
            // Source the feed identity from the in-flight stash so the whole log
            // block describes the crashed feed, not the handler's registered instance.
            $error_info  = array(
                'feed_id'         => $feed_id,
                'feed_title'      => isset( $run['title'] ) ? $run['title'] : $this->title,
                'execution_date'  => gmdate( 'Y-m-d H:i:s' ),
                'context'         => $context,
                'error_type'      => $this->get_error_type_name( $error['type'] ),
                'error_message'   => isset( $error['message'] ) ? sanitize_text_field( $error['message'] ) : '',
                'error_file'      => isset( $error['file'] ) ? esc_html( $error['file'] ) : '',
                'error_line'      => isset( $error['line'] ) ? absint( $error['line'] ) : 0,
                'memory_usage'    => size_format( memory_get_usage( true ) ),
                'memory_limit'    => ini_get( 'memory_limit' ),
                'products_count'  => isset( $run['products_count'] ) ? $run['products_count'] : $this->products_count,
                'processed_count' => isset( $run['processed_count'] ) ? $run['processed_count'] : $this->total_products_processed,
                'channel'         => isset( $run['channel'] ) ? $run['channel'] : $this->channel,
                'file_format'     => isset( $run['file_format'] ) ? $run['file_format'] : $this->file_format,
            );
            $log_message = 'Product Feed Fatal Error: ' . print_r( $error_info, true ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_print_r

            // Use error_log directly as WC_Logger might fail in shutdown handler.
            error_log( $log_message ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
        }

        // Set status to error, then reset the run state. The batch cursor belongs to the
        // same teardown set as the counters: the batch that crashed never finished, so its
        // resume point is meaningless, and no resume path may inherit a stale mid-catalogue
        // cursor. (Today every restart goes through generate(), which clears it anyway -
        // that is the only reason a stale cursor here would be harmless rather than a bug.)
        //
        // These are direct database writes to avoid allocating in a shutdown handler that
        // may be running after an OOM.
        self::update_feed_meta_direct( $feed_id, 'status', 'error' );
        self::update_feed_meta_direct( $feed_id, 'total_products_processed', '0' );
        self::update_feed_meta_direct( $feed_id, 'batch_size', '0' );
        self::update_feed_meta_direct( $feed_id, 'executed_from', '' );
        self::update_feed_meta_direct( $feed_id, 'batch_cursor', maybe_serialize( array() ) );
        self::update_feed_meta_direct( $feed_id, 'batch_pending_variations', maybe_serialize( array() ) );

        // Crash-learning: a fatal that lands here with a batch in flight is
        // resource exhaustion (OOM or execution timeout - anything catchable is
        // handled by the try/catch in run_batch_event, which clears the stash
        // once the batch survives). Halve the crashed size and persist it as
        // both the next warm-start and a ceiling the controller may not grow
        // past, so the next run converges below the crash point instead of
        // ramping straight back into it.
        if ( is_array( self::$current_run ) && ! empty( self::$current_run['batch_size'] ) ) {
            $safe_size = max( self::ADAPTIVE_MIN_BATCH, (int) floor( self::$current_run['batch_size'] / 2 ) );

            foreach ( array( 'adaptive_last_batch_size', 'adaptive_batch_ceiling' ) as $meta_key ) {
                self::update_feed_meta_direct( $feed_id, $meta_key, (string) $safe_size );
            }
        }

        // WP caches a post's meta as one array per post ID, so a single delete covers
        // every write above. Done once, at the end, rather than per write: under a
        // persistent object cache each delete is a network round-trip, and only the last
        // one would have mattered anyway - nothing repopulates the entry in between.
        wp_cache_delete( $feed_id, 'post_meta' );

        // The direct writes above skip the meta hooks, so clear the Dashboard cache here.
        // It is last, so a failure here cannot stop the writes that matter.
        \AdTribes\PFP\Classes\Dashboard::clear_cache();
    }

    /**
     * Write a single feed meta value straight to the database.
     *
     * For use from the shutdown handler only: update_post_meta() and this class' own
     * property setters both allocate, which is not safe in a handler that may be running
     * because the request ran out of memory.
     *
     * Unlike update_post_meta() a raw $wpdb->update() leaves the post-meta cache holding
     * the pre-crash value, so under a persistent object cache (Redis/Memcached) the next
     * request would read the state this teardown just cleared - for the batch cursor that
     * means resuming mid-catalogue and reintroducing the duplicated/missing rows of #1081.
     * Invalidating that cache is the caller's job: handle_fatal_error() writes several
     * keys in a row and drops the (single, per-post) cache entry once they are all done.
     *
     * @since 13.5.7
     * @access private
     *
     * @param int    $feed_id  The feed post ID.
     * @param string $meta_key The feed meta key, without the class' meta prefix.
     * @param string $value    The value to store, already serialized if it is not a scalar.
     */
    private static function update_feed_meta_direct( $feed_id, $meta_key, $value ) {
        global $wpdb;

        $wpdb->update(
            $wpdb->postmeta,
            array( 'meta_value' => $value ),
            array(
                'post_id'  => $feed_id,
                'meta_key' => self::META_PREFIX . $meta_key,
            ),
            array( '%s' ),
            array( '%d', '%s' )
        );
    }

    /**
     * Get error type name from error code.
     *
     * @since 13.5.1
     * @access private
     *
     * @param int $type Error type code.
     * @return string
     */
    private function get_error_type_name( $type ) {
        $error_types = array(
            E_ERROR             => 'E_ERROR',
            E_WARNING           => 'E_WARNING',
            E_PARSE             => 'E_PARSE',
            E_NOTICE            => 'E_NOTICE',
            E_CORE_ERROR        => 'E_CORE_ERROR',
            E_CORE_WARNING      => 'E_CORE_WARNING',
            E_COMPILE_ERROR     => 'E_COMPILE_ERROR',
            E_COMPILE_WARNING   => 'E_COMPILE_WARNING',
            E_USER_ERROR        => 'E_USER_ERROR',
            E_USER_WARNING      => 'E_USER_WARNING',
            E_USER_NOTICE       => 'E_USER_NOTICE',
            E_STRICT            => 'E_STRICT',
            E_RECOVERABLE_ERROR => 'E_RECOVERABLE_ERROR',
            E_DEPRECATED        => 'E_DEPRECATED',
            E_USER_DEPRECATED   => 'E_USER_DEPRECATED',
        );

        return isset( $error_types[ $type ] ) ? $error_types[ $type ] : 'UNKNOWN';
    }

    /**
     * Log memory availability warnings for batch processing (non-blocking).
     *
     * Checks available memory and logs a warning if below threshold when logging is enabled.
     * Does not prevent feed generation from proceeding.
     *
     * @since 13.5.1
     * @access private
     */
    private function check_memory_availability() {
        $memory_limit = ini_get( 'memory_limit' );

        // If memory limit is -1, it's unlimited.
        if ( '-1' === $memory_limit ) {
            return;
        }

        // Convert memory limit to bytes.
        $memory_limit_bytes = $this->convert_to_bytes( $memory_limit );
        $memory_used        = memory_get_usage( true );
        $memory_available   = $memory_limit_bytes - $memory_used;

        // Log memory status for debugging purposes only - don't throw exceptions.
        $logging = get_option( 'adt_enable_logging', 'no' );
        if ( 'yes' === $logging ) {
            $threshold = 128 * 1024 * 1024; // 128MB in bytes.

            /**
             * Filter the memory threshold for warnings.
             *
             * @since 13.5.1
             *
             * @param int $threshold Memory threshold in bytes (default: 128MB).
             * @param int $feed_id Feed ID.
             */
            $threshold = apply_filters( 'adt_product_feed_memory_warning_threshold', $threshold, $this->id );

            if ( $memory_available < $threshold ) {
                $logger = wc_get_logger();
                $logger->warning(
                    'Low memory detected before batch processing',
                    array(
                        'source'           => 'woo-product-feed-pro',
                        'feed_id'          => $this->id,
                        'memory_available' => size_format( $memory_available ),
                        'memory_limit'     => size_format( $memory_limit_bytes ),
                        'memory_used'      => size_format( $memory_used ),
                        'threshold'        => size_format( $threshold ),
                    )
                );
            }
        }

        // Don't throw exceptions - let the shutdown handler catch actual memory exhaustion.
    }

    /**
     * Convert PHP memory limit notation to bytes.
     *
     * @since 13.5.1
     * @access private
     *
     * @param string $value Memory limit string (e.g., '512M', '2G').
     * @return int Memory in bytes.
     */
    private function convert_to_bytes( $value ) {
        $value = trim( $value );

        // Handle empty values.
        if ( empty( $value ) ) {
            return 0;
        }

        // Handle numeric-only values (assume bytes).
        if ( is_numeric( $value ) ) {
            return (int) $value;
        }

        // Extract the last character and convert to lowercase.
        $last  = strtolower( substr( $value, -1 ) );
        $value = (int) $value;

        switch ( $last ) {
            case 'g':
                $value *= 1024;
                // Fall through.
            case 'm':
                $value *= 1024;
                // Fall through.
            case 'k':
                $value *= 1024;
        }

        return $value;
    }

    /**
     * Log memory usage during batch processing.
     *
     * @since 13.5.1
     * @access private
     *
     * @param string $label      Label for the log entry.
     * @param int    $offset     Current offset.
     * @param int    $batch_size Batch size.
     */
    private function log_memory_usage( $label, $offset, $batch_size ) {
        $logging = get_option( 'adt_enable_logging', 'no' );
        if ( 'yes' !== $logging ) {
            return;
        }

        $memory_info = array(
            'feed_id'        => $this->id,
            'label'          => $label,
            'offset'         => $offset,
            'batch_size'     => $batch_size,
            'memory_current' => size_format( memory_get_usage() ),
            'memory_real'    => size_format( memory_get_usage( true ) ),
            'memory_peak'    => size_format( memory_get_peak_usage( true ) ),
            'memory_limit'   => ini_get( 'memory_limit' ),
        );

        $log_message = 'Product Feed Memory Usage: ' . print_r( $memory_info, true ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_print_r

        if ( function_exists( 'wc_get_logger' ) ) {
            $logger = wc_get_logger();
            $logger->debug( $log_message, array( 'source' => 'woo-product-feed-pro' ) );
        }

        if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
            error_log( $log_message ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
        }
    }

    /**
     * Whether adaptive batch sizing is enabled for this run.
     *
     * A user-pinned batch size (the adt_enable_batch / adt_batch_size options)
     * always wins and disables adaptation.
     *
     * @since 13.5.7
     * @access private
     *
     * @return bool
     */
    private function is_adaptive_batch_enabled() {
        if ( null !== $this->adaptive_batch_enabled_memo ) {
            return $this->adaptive_batch_enabled_memo;
        }

        $enabled = true;
        if ( 'yes' === get_option( 'adt_enable_batch', 'no' ) ) {
            $manual = get_option( 'adt_batch_size', '' );
            if ( ! empty( $manual ) && is_numeric( $manual ) ) {
                $enabled = false;
            }
        }

        if ( $enabled ) {
            /**
             * Filter whether adaptive batch sizing is enabled.
             *
             * @since 13.5.7
             *
             * @param bool $enabled Whether adaptive batch sizing is enabled. Default true.
             * @param int  $feed_id Feed ID.
             */
            $enabled = (bool) apply_filters( 'adt_product_feed_adaptive_batch_enabled', true, $this->id );
        }

        $this->adaptive_batch_enabled_memo = $enabled;

        return $enabled;
    }

    /**
     * Clear the crash-learned adaptive batch-sizing state.
     *
     * Used when a feed is duplicated: the copy has no crash history of its own,
     * so it must not inherit the original's shrunk ceiling, warm-start size,
     * crash count, or write-ahead marker.
     *
     * The caller is responsible for persisting via save().
     *
     * @since 13.5.9
     * @access public
     */
    public function reset_adaptive_batch_state() {
        foreach ( self::ADAPTIVE_STATE_KEYS as $key ) {
            $this->$key = 0;
        }
    }

    /**
     * Clear a stored feed's adaptive batch-sizing state and un-park it.
     *
     * Writes only the adaptive meta fields. A full save() would write back a whole
     * loaded snapshot, and could undo a run that started in the meantime.
     *
     * @since 13.5.9
     * @access public
     *
     * @param int $feed_id Feed ID.
     */
    public static function clear_adaptive_batch_meta( $feed_id ) {
        foreach ( self::ADAPTIVE_STATE_KEYS as $key ) {
            update_post_meta( $feed_id, self::META_PREFIX . $key, 0 );
        }
        self::unflag_blocked_feed( $feed_id );
    }

    /**
     * Get the batch size a run starts with when adaptive batch sizing is on.
     *
     * @since 13.5.9
     * @access private
     *
     * @param int $base_size The tiered or filtered batch size for the feed.
     * @return int
     */
    private function get_adaptive_start_batch_size( $base_size ) {
        if ( $this->adaptive_last_batch_size > 0 ) {
            // Warm-start from the size the previous run sustained, so a
            // repeat run doesn't re-learn the host's capacity each time.
            $batch_size = (int) $this->adaptive_last_batch_size;
        } else {
            // Cold start: probe with a conservative size. The controller
            // ramps up within a few batches, while a too-large first guess
            // on a weak host would fatal before it ever gets a sample.
            $batch_size = min( (int) $base_size, self::ADAPTIVE_COLD_START_MAX );
        }

        // Never start above a ceiling learned from a previous fatal (OOM /
        // execution timeout).
        if ( $this->adaptive_batch_ceiling > 0 ) {
            $batch_size = min( $batch_size, (int) $this->adaptive_batch_ceiling );
        }

        return max( $this->get_adaptive_min_batch(), min( self::ADAPTIVE_MAX_BATCH, $batch_size ) );
    }

    /**
     * Get the adaptive batch-sizing state to show in the admin.
     *
     * While a run is in progress the batch size is the one in flight (the
     * write-ahead marker), else the size the run started with. Otherwise it is
     * the size the next run starts from, as generate() works it out, including
     * a crash that generate() has not learned from yet. The ceiling is the
     * effective one, so it never reads below the format's lower clamp.
     *
     * @since 13.5.9
     * @access public
     *
     * @return array|null The state, or null when adaptive batch sizing is off for this feed.
     */
    public function get_adaptive_batch_state() {
        if ( ! $this->is_adaptive_batch_enabled() ) {
            return null;
        }

        $state       = $this;
        $in_progress = 'processing' === $this->status;
        if ( $in_progress ) {
            $batch_size = $this->adaptive_batch_attempt > 0 ? $this->adaptive_batch_attempt : $this->batch_size;
        } else {
            // The write-ahead marker is still set: a run crashed and generate() has
            // not learned from it yet. Learn on a copy, so the numbers match the next run.
            if ( $this->adaptive_batch_attempt > 0 ) {
                $state = clone $this;
                $state->apply_unclean_crash();
            }

            // Use the stored product count, so no product query runs per row.
            $batch_size = $state->get_adaptive_start_batch_size( Product_Feed_Helper::get_batch_size( $this, (int) $this->products_count ) );
        }

        $ceiling = (int) $state->adaptive_batch_ceiling;

        return array(
            'batch_size'  => (int) $batch_size,
            'in_progress' => $in_progress,
            'ceiling'     => $ceiling > 0 ? max( $this->get_adaptive_min_batch(), $ceiling ) : 0,
            'crash_count' => (int) $state->adaptive_crash_count,
        );
    }

    /**
     * Learn from a run that died without a trace.
     *
     * Called when generate() finds the write-ahead marker still set: the batch
     * it recorded never survived, and no shutdown handler ran (e.g. SIGKILL
     * from a host process killer). Applies the same halving as the shutdown
     * handler and merges with anything the handler may already have learned
     * (a PHP-visible fatal writes the same values, making this idempotent).
     *
     * The caller is responsible for persisting via save().
     *
     * @since 13.5.7
     * @access private
     */
    private function learn_from_unclean_crash() {
        $safe_size = $this->apply_unclean_crash();

        if ( function_exists( 'wc_get_logger' ) ) {
            wc_get_logger()->warning(
                'Previous feed generation run died unexpectedly; batch size reduced',
                array(
                    'source'      => 'woo-product-feed-pro',
                    'feed_id'     => $this->id,
                    'safe_size'   => $safe_size,
                    'crash_count' => (int) $this->adaptive_crash_count,
                )
            );
        }
    }

    /**
     * Apply the crash-learning for the batch in the write-ahead marker.
     *
     * Halves the crashed size into the warm-start size and the ceiling, counts
     * the crash, and clears the marker. Does not save or log.
     *
     * @since 13.5.9
     * @access private
     *
     * @return int The safe batch size learned from the crash.
     */
    private function apply_unclean_crash() {
        $safe_size = max( self::ADAPTIVE_MIN_BATCH, (int) floor( $this->adaptive_batch_attempt / 2 ) );

        $this->adaptive_last_batch_size = $this->adaptive_last_batch_size > 0
            ? min( (int) $this->adaptive_last_batch_size, $safe_size )
            : $safe_size;
        $this->adaptive_batch_ceiling   = $this->adaptive_batch_ceiling > 0
            ? min( (int) $this->adaptive_batch_ceiling, $safe_size )
            : $safe_size;
        $this->adaptive_crash_count     = (int) $this->adaptive_crash_count + 1;
        $this->adaptive_batch_attempt   = 0;

        return $safe_size;
    }

    /**
     * Record a feed as parked after repeated crashed runs, for the admin notice.
     *
     * @since 13.5.7
     * @access private
     *
     * @param int    $feed_id Feed ID.
     * @param string $title   Feed title.
     * @param int    $count   Consecutive crash count.
     */
    private static function flag_blocked_feed( $feed_id, $title, $count ) {
        $blocked = get_option( self::ADAPTIVE_BLOCKED_OPTION, array() );
        if ( ! is_array( $blocked ) ) {
            $blocked = array();
        }

        $blocked[ $feed_id ] = array(
            'title' => $title,
            'count' => $count,
        );

        update_option( self::ADAPTIVE_BLOCKED_OPTION, $blocked, false );
    }

    /**
     * Remove a feed from the parked-feeds record.
     *
     * @since 13.5.7
     * @access private
     *
     * @param int $feed_id Feed ID.
     */
    private static function unflag_blocked_feed( $feed_id ) {
        $blocked = get_option( self::ADAPTIVE_BLOCKED_OPTION, array() );
        if ( ! is_array( $blocked ) || ! isset( $blocked[ $feed_id ] ) ) {
            return;
        }

        unset( $blocked[ $feed_id ] );
        update_option( self::ADAPTIVE_BLOCKED_OPTION, $blocked, false );
    }

    /**
     * Host-derived per-batch time budget, in seconds.
     *
     * Ported from the pattern in StoreAgent's Data_Upload::get_upload_time_budget():
     * stay under the PHP execution ceiling and Action Scheduler's failure window,
     * capped and floored so every host makes forward progress.
     *
     * @since 13.5.7
     * @access private
     *
     * @return int The per-batch time budget in seconds.
     */
    private function get_batch_time_budget() {
        // PHP execution ceiling. 0 / negative means unlimited (common on CLI/cron).
        $max_execution = (int) ini_get( 'max_execution_time' );
        $php_budget    = $max_execution > 0 ? (int) floor( $max_execution * 0.7 ) : self::ADAPTIVE_HARD_CAP_SECONDS;

        // Action Scheduler marks an action failed once it runs past this window and
        // re-runs it, which would duplicate work. Stay well under it.
        $as_failure = (int) apply_filters( 'action_scheduler_failure_period', 5 * MINUTE_IN_SECONDS );
        $as_budget  = $as_failure > 0 ? (int) floor( $as_failure * 0.8 ) : self::ADAPTIVE_HARD_CAP_SECONDS;

        $budget = min( $php_budget, $as_budget, self::ADAPTIVE_HARD_CAP_SECONDS );

        // Floor for forward progress, but never above the PHP-derived ceiling on a
        // host with a very low max_execution_time.
        $floor  = $max_execution > 0 ? min( self::ADAPTIVE_MIN_SECONDS, $php_budget ) : self::ADAPTIVE_MIN_SECONDS;
        $budget = max( $floor, $budget );

        /**
         * Filter the per-batch time budget, in seconds, for feed generation.
         *
         * @since 13.5.7
         *
         * @param int $budget  The per-batch time budget in seconds.
         * @param int $feed_id Feed ID.
         */
        return max( 1, (int) apply_filters( 'adt_product_feed_batch_time_budget', $budget, $this->id ) );
    }

    /**
     * Get the lower clamp for the adaptive batch size.
     *
     * Parquet writes one row group per batch and rewrites the whole accumulated footer
     * each time, so footer I/O grows with the number of batches already written and the
     * total across a run is quadratic in the batch count. That cost lands in the elapsed
     * time this controller measures, while being independent of the row count - so a
     * constrained host sitting near the ordinary floor reads the rising footer cost as
     * "batches too slow" and shrinks further, which produces more batches, a bigger
     * footer and a slower run still. A higher floor bounds the row groups a large
     * catalogue accumulates and breaks that feedback.
     *
     * Crash recovery deliberately keeps the ordinary floor: a feed that fatals must still
     * be able to halve below this, or it would relaunch into the same fatal every run.
     *
     * @since 13.5.8
     * @access private
     *
     * @return int
     */
    private function get_adaptive_min_batch() {
        return 'parquet' === $this->file_format ? self::ADAPTIVE_MIN_BATCH_PARQUET : self::ADAPTIVE_MIN_BATCH;
    }

    /**
     * Compute the next batch size from the last batch's wall-time and memory use.
     *
     * Proportional controller: aim each batch at a target fraction of the time
     * budget, grow gently (capped per step to avoid overshoot), and shrink hard
     * under time or memory pressure.
     *
     * @since 13.5.7
     * @access private
     *
     * @param int   $current        The batch size that was just processed.
     * @param float $elapsed        Seconds the last batch took.
     * @param int   $peak_before    Peak memory in bytes recorded before the batch ran.
     * @param bool  $memory_pressed Set by reference to whether this batch hit the memory
     *                              guard, so the caller can avoid warm-starting from a
     *                              pressured size. Reflects the measured reading, not the
     *                              filtered next-size result.
     * @return int The next batch size.
     */
    private function calculate_next_batch_size( $current, $elapsed, $peak_before = 0, &$memory_pressed = false ) {
        $current = max( 1, (int) $current );
        $budget  = $this->get_batch_time_budget();
        $target  = max( 1, $budget * self::ADAPTIVE_TARGET_RATIO );

        // Memory guard: if this batch's peak approached the limit, shrink hard.
        $memory_pressed = false;
        $memory_limit   = $this->convert_to_bytes( ini_get( 'memory_limit' ) );

        // A memory_limit of -1 (unlimited) still runs on finite physical RAM, so fall
        // back to a sane absolute ceiling. Otherwise nothing but the time budget bounds
        // batch growth and a large batch can exhaust the host's real memory.
        if ( $memory_limit <= 0 ) {
            $memory_limit = self::ADAPTIVE_UNLIMITED_MEMORY_FALLBACK_BYTES;
        }

        /**
         * Filter the memory limit, in bytes, used by the adaptive memory guard.
         *
         * Return 0 to disable the guard entirely.
         *
         * @since 13.5.7
         *
         * @param int $memory_limit Memory limit in bytes.
         * @param int $feed_id      Feed ID.
         */
        $memory_limit = (int) apply_filters( 'adt_product_feed_memory_limit_bytes', $memory_limit, $this->id );

        // Only count pressure when THIS batch raised the peak: the tracker is
        // monotonic per process, and Action Scheduler can chain several batches
        // through one request - without this, one big early batch would look
        // like permanent pressure and shrink every batch after it. On PHP 8.2+
        // the tracker is also reset before each batch, making the reading
        // genuinely per-batch.
        $peak_now = memory_get_peak_usage( true );
        if ( $memory_limit > 0 && $peak_now >= $memory_limit * self::ADAPTIVE_MEMORY_RATIO && $peak_now > $peak_before ) {
            $memory_pressed = true;
        }

        if ( $memory_pressed ) {
            $next = (int) floor( $current / 2 );
        } elseif ( $elapsed <= 0 ) {
            // Too fast to measure — grow by the per-step cap.
            $next = (int) floor( $current * self::ADAPTIVE_MAX_GROWTH );
        } else {
            $next     = (int) round( $current * ( $target / $elapsed ) );
            $max_step = (int) floor( $current * self::ADAPTIVE_MAX_GROWTH );
            if ( $next > $max_step ) {
                $next = $max_step; // Cap growth per step to avoid overshoot.
            }
        }

        // Clamp to any crash-learned ceiling, then to sane bounds.
        if ( $this->adaptive_batch_ceiling > 0 ) {
            $next = min( $next, (int) $this->adaptive_batch_ceiling );
        }
        $next = max( $this->get_adaptive_min_batch(), min( self::ADAPTIVE_MAX_BATCH, $next ) );

        /**
         * Filter the adaptively-computed next batch size.
         *
         * @since 13.5.7
         *
         * @param int   $next    The next batch size.
         * @param int   $current The batch size just processed.
         * @param float $elapsed Seconds the last batch took.
         * @param int   $feed_id Feed ID.
         */
        return (int) apply_filters( 'adt_product_feed_adaptive_next_batch_size', $next, $current, $elapsed, $this->id );
    }

    /**
     * Log an adaptive batch-sizing decision (only when logging is enabled).
     *
     * @since 13.5.7
     * @access private
     *
     * @param int   $current The batch size just processed.
     * @param int   $next    The next batch size.
     * @param float $elapsed Seconds the last batch took.
     */
    private function log_adaptive_batch( $current, $next, $elapsed ) {
        if ( 'yes' !== get_option( 'adt_enable_logging', 'no' ) ) {
            return;
        }

        $info = array(
            'feed_id'         => $this->id,
            'batch_processed' => $current,
            'elapsed_seconds' => round( $elapsed, 3 ),
            'next_batch_size' => $next,
            'batch_ceiling'   => (int) $this->adaptive_batch_ceiling,
            'time_budget'     => $this->get_batch_time_budget(),
            'memory_peak'     => size_format( memory_get_peak_usage( true ) ),
            'memory_limit'    => ini_get( 'memory_limit' ),
        );

        $log_message = 'Product Feed Adaptive Batch: ' . print_r( $info, true ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_print_r

        if ( function_exists( 'wc_get_logger' ) ) {
            wc_get_logger()->debug( $log_message, array( 'source' => 'woo-product-feed-pro' ) );
        }

        if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
            error_log( $log_message ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
        }
    }

    /**
     * Log an XML feed run refused because the server is missing PHP extensions.
     *
     * Written unconditionally, like the caught-error log in run_batch_event(): the site
     * owner cannot turn on "Enable logging" after the fact to find out why a feed broke,
     * and this failure produces no other trace on any diagnostic surface.
     *
     * @since 13.5.8
     * @access private
     *
     * @param array  $missing_extensions Names of the missing PHP extensions.
     * @param string $context            The generation context. 'schedule' or 'manual'.
     */
    private function log_missing_xml_php_extensions( $missing_extensions, $context ) {
        if ( ! function_exists( 'wc_get_logger' ) ) {
            return;
        }

        $extension_list = implode( ', ', $missing_extensions );

        wc_get_logger()->error(
            sprintf(
                'Skipping feed generation: this server is missing the PHP extension(s) required to write XML feeds: %s. Ask your host to enable them.',
                $extension_list
            ),
            array(
                'source'             => 'woo-product-feed-pro',
                'feed_id'            => $this->id,
                'feed_title'         => $this->title,
                'context'            => $context,
                'file_format'        => $this->file_format,
                'missing_extensions' => $extension_list,
            )
        );
    }

    /**
     * Move the feed file to the final file.
     *
     * @since 13.4.1
     * @access public
     */
    public function move_feed_file_to_final() {
        $base_format = self::get_base_file_format( $this->file_format );
        $is_gz       = $base_format !== $this->file_format;

        $tmp_file = $this->get_temp_file_path();
        $new_file = $this->get_file_path();

        // Check if temporary file exists before attempting to copy.
        if ( ! file_exists( $tmp_file ) ) {
            if ( function_exists( 'wc_get_logger' ) ) {
                $logger = wc_get_logger();
                $logger->warning(
                    'Temporary feed file does not exist',
                    array(
                        'source'      => 'woo-product-feed-pro',
                        'feed_id'     => $this->id,
                        'feed_title'  => $this->title,
                        'tmp_file'    => $tmp_file,
                        'file_format' => $this->file_format,
                    )
                );
            }
            return;
        }

        // Validate the tmp file is not corrupt before overwriting the live feed.
        // Note: we only block on parse errors (-1). A count of 0 is allowed because:
        // - feeds may legitimately have 0 products after filtering, and
        // - some XML channel structures are not recognized by count_products_in_tmp_file().
        if ( 'xml' === $this->file_format ) {
            $tmp_product_count = $this->count_products_in_tmp_file( $tmp_file );
            if ( -1 === $tmp_product_count ) {
                if ( function_exists( 'wc_get_logger' ) ) {
                    wc_get_logger()->error(
                        'Refusing to overwrite live feed: tmp file is corrupt (parse error)',
                        array(
                            'source'         => 'woo-product-feed-pro',
                            'feed_id'        => $this->id,
                            'feed_title'     => $this->title,
                            'products_count' => $this->products_count,
                        )
                    );
                }
                // Delete the corrupt tmp file but preserve the existing live feed.
                wp_delete_file( $tmp_file );
                return;
            }
        }

        // Parquet is a binary container whose schema and row counts live in a footer
        // written on every batch. A run that died mid-batch leaves a file with no valid
        // footer, and unlike a truncated text feed that is not partially usable - no
        // reader can open it. Refuse to publish one, and keep the previous feed live.
        // Only a negative count blocks the publish. A readable file holding zero rows is
        // legitimate - the same position the XML guard above takes - and must not cost
        // the merchant a full catalogue walk to rebuild.
        if ( 'parquet' === $this->file_format ) {
            $tmp_row_count = Feed_Writer_Parquet::count_rows( $tmp_file );

            if ( $tmp_row_count < 0 ) {
                $is_corrupt = Feed_Writer_Parquet::ROWS_CORRUPT === $tmp_row_count;

                if ( function_exists( 'wc_get_logger' ) ) {
                    wc_get_logger()->error(
                        $is_corrupt
                            ? 'Refusing to overwrite live feed: tmp Parquet file is corrupt (parse error)'
                            : 'Refusing to overwrite live feed: the tmp Parquet file could not be read on this host',
                        array(
                            'source'         => 'woo-product-feed-pro',
                            'feed_id'        => $this->id,
                            'feed_title'     => $this->title,
                            'products_count' => $this->products_count,
                        )
                    );
                }

                // Only a genuine parse failure condemns the file. "Could not read it at
                // all" - an unloadable library, or the support filter flipping between
                // the write and this move - says nothing about the file, so keep it
                // rather than throw away a catalogue walk that may be perfectly good. The
                // next run's first batch replaces it either way.
                if ( $is_corrupt ) {
                    wp_delete_file( $tmp_file );
                }

                // generate() has already set this run to `ready` and saved it, so without
                // this the merchant reads a successful run while the file on disk is the
                // previous one's. This is the position the is_supported() gate in
                // generate() already takes for the analogous case.
                $this->status       = 'error';
                $this->last_updated = gmdate( 'd M Y H:i:s' );
                $this->set_run_state();
                $this->save();

                return;
            }
        }

        if ( $is_gz ) {
            // Compress the plain tmp file into a gzip-compressed final file.
            $gz_handle    = gzopen( $new_file, 'wb9' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
            $plain_handle = fopen( $tmp_file, 'rb' );   // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen

            if ( false === $gz_handle || false === $plain_handle ) {
                if ( $gz_handle ) {
                    gzclose( $gz_handle );
                }
                if ( $plain_handle ) {
                    fclose( $plain_handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
                }
                if ( function_exists( 'wc_get_logger' ) ) {
                    $logger = wc_get_logger();
                    $logger->error(
                        'Failed to open files for gzip compression',
                        array(
                            'source'      => 'woo-product-feed-pro',
                            'feed_id'     => $this->id,
                            'feed_title'  => $this->title,
                            'tmp_file'    => $tmp_file,
                            'new_file'    => $new_file,
                            'file_format' => $this->file_format,
                        )
                    );
                }
                return;
            }

            $write_error = false;
            while ( ! feof( $plain_handle ) ) {
                $data = fread( $plain_handle, 65536 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
                if ( false === $data ) {
                    $write_error = true;
                    break;
                }
                $bytes_written = gzwrite( $gz_handle, $data );
                if ( false === $bytes_written || ( 0 === $bytes_written && strlen( $data ) > 0 ) ) {
                    $write_error = true;
                    break;
                }
            }

            fclose( $plain_handle );  // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
            gzclose( $gz_handle );

            if ( $write_error ) {
                wp_delete_file( $new_file );
                if ( function_exists( 'wc_get_logger' ) ) {
                    $logger = wc_get_logger();
                    $logger->error(
                        'Gzip compression failed during feed file write',
                        array(
                            'source'      => 'woo-product-feed-pro',
                            'feed_id'     => $this->id,
                            'feed_title'  => $this->title,
                            'tmp_file'    => $tmp_file,
                            'new_file'    => $new_file,
                            'file_format' => $this->file_format,
                        )
                    );
                }
                return;
            }

            wp_delete_file( $tmp_file );
            return;
        }

        // Format XML file with proper indentation before moving (for large feeds).
        if ( 'xml' === $this->file_format ) {
            $get_products = new \WooSEA_Get_Products();
            if ( ! $get_products->woosea_format_xml_file( $tmp_file ) ) {
                // Log warning but continue - unformatted XML is still valid.
                if ( function_exists( 'wc_get_logger' ) ) {
                    $logger = wc_get_logger();
                    $logger->warning(
                        'XML formatting failed, proceeding with unformatted file',
                        array(
                            'source'   => 'woo-product-feed-pro',
                            'feed_id'  => $this->id,
                            'tmp_file' => $tmp_file,
                        )
                    );
                }
            }
        }

        // Move the temporary file to the final file.
        if ( copy( $tmp_file, $new_file ) ) {
            wp_delete_file( $tmp_file );
        } elseif ( function_exists( 'wc_get_logger' ) ) {
            $logger = wc_get_logger();
            $logger->error(
                'Failed to copy temporary feed file to final location',
                array(
                    'source'      => 'woo-product-feed-pro',
                    'feed_id'     => $this->id,
                    'feed_title'  => $this->title,
                    'tmp_file'    => $tmp_file,
                    'new_file'    => $new_file,
                    'file_format' => $this->file_format,
                )
            );
        }
    }

    /**
     * Count products in a temporary XML feed file.
     *
     * @since 13.5.4
     * @access private
     *
     * @param string $file The temporary XML file path.
     * @return int The number of products found, or -1 on parse error.
     */
    private function count_products_in_tmp_file( $file ) {
        if ( ! file_exists( $file ) ) {
            return 0;
        }

        $xml = @simplexml_load_file( $file, 'SimpleXMLElement', LIBXML_NOCDATA ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
        if ( false === $xml ) {
            return -1;
        }

        $feed_channel = $this->get_channel();
        $channel_name = ! empty( $feed_channel ) ? ( $feed_channel['name'] ?? '' ) : '';

        if ( 'Yandex' === $channel_name ) {
            return isset( $xml->offers->offer ) && is_countable( $xml->offers->offer ) ? count( $xml->offers->offer ) : 0;
        }

        // Google Shopping / Facebook / standard RSS feeds.
        if ( isset( $xml->channel->item ) && is_countable( $xml->channel->item ) ) {
            return count( $xml->channel->item );
        }

        // Generic product feeds (non-Google taxonomy).
        if ( isset( $xml->product ) && is_countable( $xml->product ) ) {
            return count( $xml->product );
        }

        // Feeds with nested <products><product> structure (Bestprice, Skroutz, Shopflix).
        if ( isset( $xml->products->product ) && is_countable( $xml->products->product ) ) {
            return count( $xml->products->product );
        }

        // Heureka/Zbozi/Glami SHOPITEM.
        if ( isset( $xml->SHOPITEM ) && is_countable( $xml->SHOPITEM ) ) {
            return count( $xml->SHOPITEM );
        }

        // Yandex offers (nested path).
        if ( isset( $xml->shop->offers->offer ) && is_countable( $xml->shop->offers->offer ) ) {
            return count( $xml->shop->offers->offer );
        }

        return 0;
    }

    /**
     * Register the product feed action.
     *
     * @since 13.3.9
     * @access public
     */
    public function register_action() {
        // An unsaved feed has no ID, and scheduling against ID 0 is what produced
        // the phantom feeds of #1189: the callback loaded the blank feed that
        // `get_product_feed( 0 )` hands back and saved it. save() now refuses to
        // insert such a feed, so a caller that ignores its return value can reach
        // here holding one.
        if ( $this->id <= 0 ) {
            return;
        }

        // Unschedule the Action Scheduler event if it exists.
        $this->unregister_action();

        $interval = $this->refresh_interval ?? '';

        // Return if the interval is empty, to prevent scheduling recurring the event.
        if ( empty( $interval ) ) {
            return;
        }

        $interval_in_seconds = 0;
        $timestamp           = 0;
        switch ( $interval ) {
            case 'twicedaily':
                // Time is set to the next 12 hours, get the current hour and decide if it is the first or second 12 hours.
                $timestamp           = strtotime( ( gmdate( 'H' ) < 12 ? 'today 12:00:00' : 'tomorrow 00:00:00' ) );
                $interval_in_seconds = DAY_IN_SECONDS / 2;
                break;
            case 'hourly':
                // Time is set to the next hour.
                $timestamp           = strtotime( '+1 hour' );
                $timestamp           = strtotime( gmdate( 'Y-m-d H:00:00', $timestamp ) );
                $interval_in_seconds = HOUR_IN_SECONDS;
                break;
            case 'daily':
                // Time is set to the next day.
                $timestamp           = strtotime( 'tomorrow 00:00:00' );
                $interval_in_seconds = DAY_IN_SECONDS;
                break;
        }

        // Stagger the first run so feeds on the same interval do not all fire at the same time (#1178).
        $timestamp += $this->get_schedule_offset();

        /*
         * Schedule the Action Scheduler event.
         *
         * Do not pass $unique = true here: Action Scheduler's uniqueness check
         * matches on hook + group only and ignores args, so passing true would
         * silently reject every feed after the first (all feeds share the same
         * hook/group, only the feed_id arg differs). Duplicate prevention for
         * this specific feed is already handled by unregister_action() above.
         */
        as_schedule_recurring_action(
            $timestamp,
            $interval_in_seconds,
            ADT_PFP_AS_GENERATE_PRODUCT_FEED,
            array( 'feed_id' => $this->id ),
            ADT_PFP_AS_GENERATE_PRODUCT_FEED_GROUP
        );
    }

    /**
     * Get the offset in seconds to add to this feed's scheduled start time.
     *
     * All interval base times are aligned to the top of an hour, so every feed
     * shares the same 5-minute slots within the hour. Pick the slot used by the
     * fewest other scheduled feeds, so feeds on the same interval run apart.
     * With more than 12 feeds, slots are shared evenly.
     *
     * @since 13.5.9
     * @access private
     *
     * @return int The offset in seconds.
     */
    private function get_schedule_offset() {
        $slot_length = 5 * MINUTE_IN_SECONDS;
        $slot_usage  = array_fill( 0, HOUR_IN_SECONDS / $slot_length, 0 );

        $actions = as_get_scheduled_actions(
            array(
                'hook'     => ADT_PFP_AS_GENERATE_PRODUCT_FEED,
                'status'   => \ActionScheduler_Store::STATUS_PENDING,
                'per_page' => -1,
            )
        );

        foreach ( $actions as $action ) {
            $date = $action->get_schedule()->get_date();
            if ( $date ) {
                $slot = intdiv( $date->getTimestamp() % HOUR_IN_SECONDS, $slot_length );
                ++$slot_usage[ $slot ];
            }
        }

        // array_search() returns the first slot with the lowest usage.
        return (int) array_search( min( $slot_usage ), $slot_usage, true ) * $slot_length;
    }

    /**
     * Unregister the product feed action.
     *
     * @since 13.3.9
     * @access public
     */
    public function unregister_action() {
        as_unschedule_all_actions( ADT_PFP_AS_GENERATE_PRODUCT_FEED, array( 'feed_id' => $this->id ), ADT_PFP_AS_GENERATE_PRODUCT_FEED_GROUP );
    }

    /**
     * Set the data version for the product feed.
     *
     * @since 13.4.6
     * @since 13.5.8 Clears the resolved-attributes memo, because the version selects which source it reads.
     * @access public
     *
     * @param string $key The key of the data version.
     * @param string $data_version The data version.
     */
    public function set_data_version( $key, $data_version ) {
        $this->data['data_version'][ $key ] = $data_version;
        $this->maybe_clear_resolved_attributes( 'data_version' );
    }

    /***************************************************************************
     * Legacy methods.
     * **************************************************************************
     *
     * For backwards compatibility, we have to keep saving the product feed configuration in the database.
     * This is because if the user decided to use previous versions of the plugin, the configuration will still be available.
     */

    /**
     * Save legacy options.
     *
     * The `attributes` key mirrors the resolved value, not the raw one. A migrated
     * feed edits `feed_attributes`, so the raw key keeps the pre-migration rows and
     * would mirror a config the user has since changed. An unmigrated feed resolves
     * to the same raw value, so its mirror is unchanged.
     *
     * @since 13.3.5.1
     * @since 13.5.8 Mirrors the resolved `attributes` value.
     * @access public
     */
    public function save_legacy_options() {
        $cron_projects = get_option( 'adt_cron_projects', array() );
        $feed_data     = array();
        $data          = array();

        $data['projectname']                    = $this->title;
        $data['active']                         = 'publish' === $this->post_status ? 'true' : 'false';
        $data['running']                        = $this->data['status'] ?? '';
        $data['countries']                      = Product_Feed_Helper::get_legacy_country_from_code( $this->country );
        $data['channel_hash']                   = $this->data['channel_hash'] ?? '';
        $data['filename']                       = $this->data['file_name'] ?? '';
        $data['fileformat']                     = $this->data['file_format'] ?? '';
        $data['delimiter']                      = $this->data['delimiter'] ?? '';
        $data['cron']                           = $this->data['refresh_interval'] ?? '';
        $data['product_variations']             = $this->data['include_product_variations'] ? 'on' : '';
        $data['default_variations']             = $this->data['only_include_default_product_variation'] ? 'on' : '';
        $data['lowest_price_variations']        = $this->data['only_include_lowest_product_variation'] ? 'on' : '';
        $data['include_all_shipping_countries'] = $this->data['include_all_shipping_countries'] ? 'on' : '';
        $data['preview_feed']                   = $this->data['create_preview'] ? 'on' : '';
        $data['products_changed']               = $this->data['refresh_only_when_product_changed'] ? 'on' : '';
        $data['attributes']                     = $this->get_attributes();
        $data['mappings']                       = $this->data['mappings'] ?? array();
        $data['rules']                          = $this->data['filters'] ?? array();
        $data['rules2']                         = $this->data['rules'] ?? array();
        $data['nr_products']                    = $this->data['products_count'] ?? 0;
        $data['nr_products_processed']          = $this->data['total_products_processed'] ?? 0;
        $data['utm_on']                         = $this->data['utm_enabled'] ? 'on' : '';
        $data['utm_source']                     = $this->data['utm_source'] ?? '';
        $data['utm_medium']                     = $this->data['utm_medium'] ?? '';
        $data['utm_campaign']                   = $this->data['utm_campaign'] ?? '';
        $data['utm_term']                       = $this->data['utm_term'] ?? '';
        $data['utm_content']                    = $this->data['utm_content'] ?? '';
        $data['total_product_orders_lookback']  = $this->data['utm_total_product_orders_lookback'] ?? '';
        $data['project_hash']                   = $this->data['legacy_project_hash'] ?? '';
        $data['history_products']               = $this->data['history_products'] ?? array();
        $data['last_updated']                   = $this->data['last_updated'] ?? '';
        $data['external_file']                  = $this->get_file_url();

        // Get the channel data from the legacy channel hash.
        if ( $data['channel_hash'] ) {
            $channel_data = Product_Feed_Helper::get_channel_from_legacy_channel_hash( $data['channel_hash'] );

            if ( ! empty( $channel_data ) ) {
                $data['name']       = $channel_data['name'] ?? '';
                $data['fields']     = $channel_data['fields'] ?? '';
                $data['taxonomy']   = $channel_data['taxonomy'] ?? '';
                $data['utm_source'] = empty( $data['utm_source'] ) ? $channel_data['utm_source'] : $data['utm_source'];
            }
        }

        $data = $this->add_legacy_option_extra_data( $data );

        // Revert the deleted 'batch_project_' options.
        if ( ! empty( $data['project_hash'] ) ) {
            update_option( 'batch_project_' . $data['project_hash'], $data, false );
        }

        $feed_data[] = $data;

        // Check if the feed data already exists.
        $feed_exists = array_filter(
            $cron_projects,
            function ( $cron_project ) use ( $data ) {
                return $cron_project['project_hash'] === $data['project_hash'];
            }
        );

        // Save the feed data.
        // If the feed data does not exist, add it to the cron projects.
        // If the feed data exists, update the existing cron project.
        if ( empty( $feed_exists ) ) {
            $cron_projects = array_merge( $cron_projects, $feed_data );
        } else {
            $cron_projects = array_map(
                function ( $cron_project ) use ( $data ) {
                    return $cron_project['project_hash'] === $data['project_hash'] ? array_merge( $cron_project, $data ) : $cron_project;
                },
                $cron_projects
            );
        }

        update_option( 'adt_cron_projects', $cron_projects, false );
    }

    /**
     * Add extra data to the legacy options.
     *
     * @since 13.3.7
     * @access protected
     *
     * @param array $data Legacy options.
     * @return array
     */
    protected function add_legacy_option_extra_data( $data ) {
        return $data;
    }

    /**
     * Delete legacy options.
     *
     * @since 13.3.5.1
     * @access public
     */
    public function delete_legacy_options() {
        $feed_data = get_option( 'adt_cron_projects', array() );

        if ( ! empty( $feed_data ) ) {
            $feed_data = array_filter(
                $feed_data,
                function ( $feed ) {
                    return $feed['project_hash'] !== $this->data['legacy_project_hash'];
                }
            );

            update_option( 'adt_cron_projects', $feed_data, false );
        }

        // Delete the 'batch_project_' option.
        delete_option( 'batch_project_' . $this->data['legacy_project_hash'] );
    }
}
