<?php
/**
 * One-time upgrade from the plugin's former name (meta keys _ymc_*, options ymc_*).
 *
 * Copies, never moves: old keys stay in place, so a rollback to the old plugin keeps working.
 * Safe to run more than once: existing new keys are never overwritten or duplicated.
 *
 * @package Open_Calendar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Versioned upgrade routine.
 */
class Open_Calendar_Upgrade {

	const VERSION_OPTION = 'opencal_db_version';
	const FLUSH_OPTION   = 'opencal_flush_rewrite';
	const LEGACY_PREFIX  = '_ymc_';
	const LEGACY_OPTION  = 'ymc_settings';

	/**
	 * Legacy defaults that applied when no option was stored. Upgraded sites keep them,
	 * so their feed address (/termine.ics), category and iCal UIDs do not change.
	 */
	const LEGACY_DEFAULTS = array(
		'event_category' => 'termine',
		'hidden_groups'  => 'termine,uncategorized,allgemein',
		'feed_slug'      => 'termine',
		'uid_prefix'     => 'ymc',
	);

	/** Legacy meta suffixes that are copied. */
	const META_SUFFIXES = array( 'is_event', 'start_date', 'start_time', 'end_date', 'end_time', 'all_day', 'location', 'signup_url', 'migrated_from' );

	/**
	 * Run once per version (hooked on init and on activation).
	 */
	public static function maybe_upgrade() {
		if ( version_compare( (string) get_option( self::VERSION_OPTION, '0' ), '1.1.0', '>=' ) ) {
			return;
		}
		self::migrate_legacy();
		update_option( self::VERSION_OPTION, OPENCAL_VERSION, false );
		update_option( self::FLUSH_OPTION, 1, false );
	}

	/** Flush rewrite rules once after an upgrade (the feed slug may have changed). */
	public static function maybe_flush_rewrite() {
		if ( get_option( self::FLUSH_OPTION ) ) {
			delete_option( self::FLUSH_OPTION );
			flush_rewrite_rules( false );
		}
	}

	/**
	 * Whether the site has data from the former plugin.
	 *
	 * @return bool
	 */
	public static function has_legacy_data() {
		global $wpdb;
		if ( false !== get_option( self::LEGACY_OPTION ) ) {
			return true;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$wpdb->postmeta} WHERE meta_key = %s LIMIT 1", self::LEGACY_PREFIX . 'is_event' ) );
	}

	/**
	 * Copy legacy meta and options to the new keys. Idempotent.
	 *
	 * @return array{legacy: bool, meta_copied: int, options_copied: int}
	 */
	public static function migrate_legacy() {
		global $wpdb;
		$out = array(
			'legacy'         => self::has_legacy_data(),
			'meta_copied'    => 0,
			'options_copied' => 0,
		);
		if ( ! $out['legacy'] ) {
			return $out;
		}

		// 1. Post meta. Direct inserts avoid the meta-change hooks; sort keys are rebuilt below.
		$posts = array();
		foreach ( self::META_SUFFIXES as $suffix ) {
			$old = self::LEGACY_PREFIX . $suffix;
			$new = '_opencal_' . $suffix;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT o.post_id, o.meta_value FROM {$wpdb->postmeta} o
					WHERE o.meta_key = %s
					AND NOT EXISTS ( SELECT 1 FROM {$wpdb->postmeta} n WHERE n.post_id = o.post_id AND n.meta_key = %s )
					ORDER BY o.meta_id",
					$old,
					$new
				)
			);
			$seen = array();
			foreach ( $rows as $row ) {
				$pid = (int) $row->post_id;
				if ( isset( $seen[ $pid ] ) ) {
					continue; // Single-value meta: first row wins.
				}
				$seen[ $pid ] = true;
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->insert(
					$wpdb->postmeta,
					array(
						'post_id'    => $pid,
						'meta_key'   => $new, // phpcs:ignore WordPress.DB.SlowDBQuery
						'meta_value' => $row->meta_value, // phpcs:ignore WordPress.DB.SlowDBQuery
					)
				);
				++$out['meta_copied'];
				$posts[ $pid ] = true;
			}
		}
		foreach ( array_keys( $posts ) as $pid ) {
			wp_cache_delete( $pid, 'post_meta' );
			Open_Calendar_Event::sync_sort_keys( $pid );
		}

		// 2. Settings: stored legacy values first, then legacy defaults; existing new values win.
		$legacy  = get_option( self::LEGACY_OPTION, array() );
		$legacy  = is_array( $legacy ) ? $legacy : array();
		$current = get_option( Open_Calendar_Settings::OPTION, array() );
		$current = is_array( $current ) ? $current : array();
		$old_def = self::LEGACY_DEFAULTS;
		if ( '' === (string) get_option( 'timezone_string' ) ) {
			$old_def['timezone'] = 'Europe/Berlin'; // The former plugin's fallback when WordPress has no city timezone.
		}
		$merged = $current + array_filter( $legacy, static fn( $v ) => '' !== $v ) + $old_def;
		if ( $merged !== $current ) {
			update_option( Open_Calendar_Settings::OPTION, $merged );
			$out['options_copied'] += count( $merged ) - count( $current );
		}

		// 3. Timezone hint flag.
		if ( get_option( 'ymc_timezone_notice' ) && false === get_option( 'opencal_timezone_notice' ) ) {
			update_option( 'opencal_timezone_notice', 1, false );
			++$out['options_copied'];
		}
		return $out;
	}
}
