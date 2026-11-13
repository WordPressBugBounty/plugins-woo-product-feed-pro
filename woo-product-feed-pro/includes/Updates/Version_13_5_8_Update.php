<?php
/**
 * Author: Rymera Web Co
 *
 * @package AdTribes\PFP\Updates
 */

namespace AdTribes\PFP\Updates;

use AdTribes\PFP\Abstracts\Abstract_Update;
use AdTribes\PFP\Classes\UCP\Idempotency;

defined( 'ABSPATH' ) || exit;

/**
 * Class Version_13_5_8_Update
 *
 * Gating/idempotency live in Abstract_Update; update() creates the UCP
 * idempotency-key table via dbDelta, which only applies schema
 * differences, so a one-time re-run is a no-op.
 *
 * @since 13.5.8
 */
class Version_13_5_8_Update extends Abstract_Update {

    /**
     * Per-blog option name flagging this migration as complete.
     *
     * The `13_6_0` in the value is historic: sites running 13.5.8 already store
     * it, so renaming it would re-run the migration on every site.
     *
     * @since 13.5.8
     *
     * @var string
     */
    const MIGRATION_FLAG = 'adt_pfp_update_13_6_0_done';

    /**
     * Create the UCP idempotency table.
     *
     * Returns the verified result so a create that failed (e.g. an index
     * the host's MySQL rejects) leaves the migration flag unset and is
     * retried, rather than silently disabling idempotency forever.
     *
     * @since 13.5.8
     *
     * @return bool True when the table exists afterwards.
     */
    public function update() {

        return Idempotency::create_table();
    }
}
