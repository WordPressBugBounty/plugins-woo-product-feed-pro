<?php
/**
 * Author: Rymera Web Co
 *
 * @package AdTribes\PFP\Updates
 */

namespace AdTribes\PFP\Updates;

use AdTribes\PFP\Abstracts\Abstract_Update;
use AdTribes\PFP\Factories\Product_Feed;
use AdTribes\PFP\Helpers\Product_Feed_Helper;

defined( 'ABSPATH' ) || exit;

/**
 * Class Version_13_5_9_Feed_File_Name_Update
 *
 * Gives a valid file name to each feed that stores a file name the feed path
 * checks refuse.
 *
 * Since 13.5.9 the feed path getters accept only A-Z, a-z, 0-9, `_` and `-` in a
 * file name. Before 13.5.9, `wp adt-feed create --from-file` and an import could
 * store a name with other characters, for example `google-feed.v2`. Such a feed
 * stops with the status `error` on each refresh, and its old public file stays.
 *
 * For each such feed this update:
 *
 * - replaces each character that is not allowed with `-`, and adds a number
 *   when another feed or a file in the format directory has that name;
 * - moves the old feed file to the new name when the old file is directly inside
 *   its format directory, else leaves it;
 * - writes the legacy options (`adt_cron_projects`, `batch_project_<hash>`) again,
 *   so the Settings > Tools "Sync" action does not bring back the old name;
 * - records the feed, so `Notices` tells the merchant the new feed URL.
 *
 * A feed with an empty file name is not changed. Gating/idempotency live in
 * Abstract_Update.
 *
 * @since 13.5.9
 */
class Version_13_5_9_Feed_File_Name_Update extends Abstract_Update {

    /**
     * Per-blog option name flagging this migration as complete.
     *
     * @since 13.5.9
     *
     * @var string
     */
    const MIGRATION_FLAG = 'adt_pfp_feed_file_name_update_13_5_9_done';

    /**
     * Option that holds the renamed feeds, as feed ID => array( old, new ) names.
     *
     * `Notices` reads it to show the new feed URLs and deletes it on dismiss.
     *
     * @since 13.5.9
     *
     * @var string
     */
    const RENAMED_FEEDS_OPTION = 'adt_pfp_renamed_feed_files';

    /**
     * Rename every feed that stores a file name that is not valid.
     *
     * Returns `false` when the feed lookup failed, so `Abstract_Update` leaves the
     * flag unset and tries again.
     *
     * @since 13.5.9
     * @access public
     *
     * @return bool|void False when the feed lookup failed.
     */
    public function update() {
        global $wpdb;

        $feeds = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT p.ID AS id, n.meta_value AS file_name, f.meta_value AS file_format, h.meta_value AS project_hash
                   FROM {$wpdb->posts} p
                   INNER JOIN {$wpdb->postmeta} n ON n.post_id = p.ID AND n.meta_key = %s
                   LEFT JOIN {$wpdb->postmeta} f ON f.post_id = p.ID AND f.meta_key = %s
                   LEFT JOIN {$wpdb->postmeta} h ON h.post_id = p.ID AND h.meta_key = %s
                  WHERE p.post_type = %s",
                Product_Feed::META_PREFIX . 'file_name',
                Product_Feed::META_PREFIX . 'file_format',
                Product_Feed::META_PREFIX . 'legacy_project_hash',
                Product_Feed::POST_TYPE
            )
        );

        if ( ! empty( $wpdb->last_error ) ) {
            return false;
        }

        // Names in lowercase, so a new name is unique also on a case-insensitive file system.
        $taken = array();
        foreach ( $feeds as $feed ) {
            $taken[ strtolower( (string) $feed->file_name ) ] = true;
        }

        $renamed = get_option( self::RENAMED_FEEDS_OPTION, array() );
        $renamed = is_array( $renamed ) ? $renamed : array();

        foreach ( $feeds as $feed ) {
            $old_name = (string) $feed->file_name;
            if ( '' === $old_name || Product_Feed::is_valid_file_name( $old_name ) ) {
                continue;
            }

            $file_format = (string) $feed->file_format;
            $new_name    = $this->get_unique_name( preg_replace( '/[^A-Za-z0-9_-]/', '-', $old_name ), $taken, $file_format );

            $taken[ strtolower( $new_name ) ] = true;

            // A feed with no legacy project hash has no legacy options. The calls would remove
            // every entry with no hash, and add back an entry with no hash.
            $has_legacy_hash = '' !== (string) $feed->project_hash;

            // Remove the legacy options of the old hash. Sync would make a new feed from them.
            if ( $has_legacy_hash ) {
                $product_feed = Product_Feed_Helper::get_product_feed( (int) $feed->id );
                if ( $product_feed ) {
                    $product_feed->delete_legacy_options();
                }
            }

            update_post_meta( (int) $feed->id, Product_Feed::META_PREFIX . 'file_name', $new_name );

            // Keep the project hash the same as the file name, as the admin UI saves it.
            if ( $old_name === (string) $feed->project_hash ) {
                update_post_meta( (int) $feed->id, Product_Feed::META_PREFIX . 'legacy_project_hash', $new_name );
            }

            // Write the legacy options again, under the new name.
            if ( $has_legacy_hash ) {
                $product_feed = Product_Feed_Helper::get_product_feed( (int) $feed->id );
                if ( $product_feed ) {
                    $product_feed->save_legacy_options();
                }
            }

            $this->move_file( $old_name, $new_name, $file_format );

            $renamed[ (int) $feed->id ] = array(
                'old' => $old_name,
                'new' => $new_name,
            );
        }

        if ( ! empty( $renamed ) ) {
            update_option( self::RENAMED_FEEDS_OPTION, $renamed, false );
        }
    }

    /**
     * Get a name that no other feed and no file has, by adding `-2`, `-3` and so on.
     *
     * A file with the new name can stay from a deleted feed. The move does not
     * overwrite it, so the new feed URL would serve its data until the next refresh.
     *
     * @since 13.5.9
     * @access private
     *
     * @param string $name        The sanitized name.
     * @param array  $taken       The lowercase names in use, as keys.
     * @param string $file_format The feed file format.
     * @return string
     */
    private function get_unique_name( $name, array $taken, $file_format ) {
        $format_dir = $this->get_format_dir( $file_format );
        $candidate  = $name;
        $suffix     = 2;

        while ( isset( $taken[ strtolower( $candidate ) ] ) || ( '' !== $format_dir && file_exists( $format_dir . '/' . $candidate . '.' . $file_format ) ) ) {
            $candidate = $name . '-' . $suffix;
            ++$suffix;
        }

        return $candidate;
    }

    /**
     * Move the old feed file to the new name.
     *
     * The old name is not valid, so the feed path getters do not return its path.
     * This builds the path, and moves the file only when it is directly inside its
     * format directory. A name with `/` or `\` can point to a file outside that
     * directory, and that file is not touched. When the move fails, the old file
     * is deleted, so the channel does not keep reading stale data.
     *
     * @since 13.5.9
     * @access private
     *
     * @param string $old_name    The old file name, without the extension.
     * @param string $new_name    The new file name, without the extension.
     * @param string $file_format The feed file format.
     */
    private function move_file( $old_name, $new_name, $file_format ) {
        // A name with a directory separator or a null byte is not a file in the format directory.
        if ( false !== strpbrk( $old_name, "/\\\0" ) ) {
            return;
        }

        $format_dir = $this->get_format_dir( $file_format );
        if ( '' === $format_dir ) {
            return;
        }

        $old_path = realpath( $format_dir . '/' . $old_name . '.' . $file_format );
        if ( false === $old_path || ! is_file( $old_path ) || dirname( $old_path ) !== $format_dir ) {
            return;
        }

        $new_path = $format_dir . '/' . $new_name . '.' . $file_format;

        // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.rename_rename -- Same directory move; a failure falls back to a delete.
        if ( file_exists( $new_path ) || ! @rename( $old_path, $new_path ) ) {
            wp_delete_file( $old_path );
        }
    }

    /**
     * Get the real path of the upload directory of a feed file format.
     *
     * @since 13.5.9
     * @access private
     *
     * @param string $file_format The feed file format.
     * @return string The path, or an empty string when the format is not allowed or the directory does not exist.
     */
    private function get_format_dir( $file_format ) {
        if ( ! Product_Feed::is_valid_file_format( $file_format ) ) {
            return '';
        }

        $upload_dir = wp_upload_dir();
        $format_dir = realpath( $upload_dir['basedir'] . '/' . Product_Feed::UPLOAD_SUB_DIR . '/' . Product_Feed::get_base_file_format( $file_format ) );

        return false === $format_dir ? '' : $format_dir;
    }
}
