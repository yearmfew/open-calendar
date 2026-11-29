<?php
/**
 * WP-CLI: wp open-calendar migrate-tribe [--dry-run] [--category=<slug>] [--status=<status>]
 *
 * @package Open_Calendar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Open Calendar commands.
 */
class Open_Calendar_CLI {

	/**
	 * Copy The Events Calendar events (tribe_events) into normal posts as drafts.
	 *
	 * Originals stay untouched. Already copied events are skipped (meta _opencal_migrated_from).
	 *
	 * ## OPTIONS
	 *
	 * [--dry-run]
	 * : Only show what would be created.
	 *
	 * [--category=<slug>]
	 * : Category slug for the new posts (created if missing). Default: setting "event_category" (events).
	 *
	 * [--category-name=<name>]
	 * : Name used when the category has to be created. Default: slug with capital first letter.
	 *
	 * [--status=<status>]
	 * : Post status of the new posts.
	 * ---
	 * default: draft
	 * options:
	 *   - draft
	 *   - pending
	 *   - publish
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp open-calendar migrate-tribe --dry-run
	 *     wp open-calendar migrate-tribe
	 *
	 * @subcommand migrate-tribe
	 *
	 * @param array $args       Positional.
	 * @param array $assoc_args Assoc.
	 */
	public function migrate_tribe( $args, $assoc_args ) {
		$dry = (bool) \WP_CLI\Utils\get_flag_value( $assoc_args, 'dry-run', false );
		$res = Open_Calendar_Migrator::run( $dry, $assoc_args['category'] ?? '', $assoc_args['category-name'] ?? '', $assoc_args['status'] ?? 'draft' );
		if ( ! $res['rows'] ) {
			WP_CLI::success( 'No tribe_events found.' );
			return;
		}
		$c = $res['category'];
		if ( $c['created'] ) {
			WP_CLI::log( "Category created: {$c['name']} ({$c['slug']}, ID {$c['id']})" );
		} elseif ( ! $c['id'] ) {
			WP_CLI::log( "[dry-run] Category would be created: {$c['name']} ({$c['slug']})" );
		}
		foreach ( $res['rows'] as $r ) {
			$line = sprintf( '#%d "%s" | %s | %s', $r['source_id'], $r['title'], $r['when'], $r['location'] ? $r['location'] : '-' );
			if ( $r['twin'] ) {
				WP_CLI::log( "Note: a post with the same title already exists (ID {$r['twin']}). Check whether the draft is needed." );
			}
			switch ( $r['state'] ) {
				case 'exists':
					WP_CLI::log( "Skipped (already imported as post {$r['post_id']}): {$line}" );
					break;
				case 'error':
					WP_CLI::warning( "Error: {$line}: {$r['message']}" );
					break;
				case 'created':
					WP_CLI::log( "Created: post {$r['post_id']} from {$line}" );
					break;
				default:
					WP_CLI::log( '[dry-run] would create: ' . $line . ( $r['thumb'] ? " | image {$r['thumb']}" : '' ) . ' | ' . wp_json_encode( $r['meta'], JSON_UNESCAPED_UNICODE ) );
			}
		}
		WP_CLI::success( ( $dry ? '[dry-run] ' : '' ) . "{$res['created']} created, {$res['skipped']} skipped, {$res['errors']} errors." );
	}

	/**
	 * Copy data of the plugin's former name (_ymc_* meta, ymc_settings) to the current keys.
	 *
	 * Runs automatically once on upgrade; safe to run again (nothing is overwritten or duplicated).
	 *
	 * ## EXAMPLES
	 *
	 *     wp open-calendar upgrade-legacy
	 *
	 * @subcommand upgrade-legacy
	 */
	public function upgrade_legacy() {
		$res = Open_Calendar_Upgrade::migrate_legacy();
		if ( ! $res['legacy'] ) {
			WP_CLI::success( 'No legacy data found.' );
			return;
		}
		WP_CLI::success( "{$res['meta_copied']} meta values and {$res['options_copied']} options copied." );
	}
}
