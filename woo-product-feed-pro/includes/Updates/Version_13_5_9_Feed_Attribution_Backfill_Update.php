<?php
/**
 * Author: Rymera Web Co
 *
 * @package AdTribes\PFP\Updates
 */

namespace AdTribes\PFP\Updates;

use AdTribes\PFP\Abstracts\Abstract_Update;
use AdTribes\PFP\Classes\Feed_Attribution;

defined( 'ABSPATH' ) || exit;

/**
 * Class Version_13_5_9_Feed_Attribution_Backfill_Update
 *
 * Queues the one-time Action Scheduler job that stamps the orders of the last
 * 90 days with the feed their UTMs point to (issue #1184). The job stamps one
 * bounded page of orders per action, so this migration does no order work itself.
 *
 * Gating/idempotency live in Abstract_Update.
 *
 * @since 13.5.9
 */
class Version_13_5_9_Feed_Attribution_Backfill_Update extends Abstract_Update {

    /**
     * Per-blog option name flagging this migration as complete.
     *
     * @since 13.5.9
     *
     * @var string
     */
    const MIGRATION_FLAG = 'adt_pfp_feed_attribution_backfill_queued';

    /**
     * Queue the backfill for this blog.
     *
     * Returns `false` when Action Scheduler is not loaded yet, so the flag stays
     * unset and the next run queues the backfill instead of skipping it forever.
     *
     * @since 13.5.9
     * @access public
     *
     * @return bool True when the backfill is queued.
     */
    public function update() {
        return Feed_Attribution::schedule_backfill();
    }
}
