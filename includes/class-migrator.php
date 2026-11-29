<?php
/**
 * Import of The Events Calendar events (tribe_events) into normal posts.
 * Shared by WP-CLI (`wp open-calendar migrate-tribe`) and Tools > Calendar Import.
 *
 * @package Open_Calendar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Idempotent migrator: originals stay untouched, copies are marked with _opencal_migrated_from.
 */
class Open_Calendar_Migrator {

	const SOURCE_META = '_opencal_migrated_from';

	/**
	 * Number of tribe_events rows (post type may be unregistered).
	 *
	 * @return int
	 */
	public static function source_count() {
		global $wpdb;
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'tribe_events' AND post_status NOT IN ('trash','auto-draft','inherit')" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Run (or preview) the import.
	 *
	 * @param bool   $dry      Preview only.
	 * @param string $slug     Category slug (created if missing).
	 * @param string $cname    Category name used when created.
	 * @param string $status   Post status of new posts (draft|pending|publish).
	 * @return array{category: array, rows: array[], created: int, skipped: int, errors: int}
	 */
	public static function run( $dry = true, $slug = '', $cname = '', $status = 'draft' ) {
		global $wpdb;
		$slug   = sanitize_title( $slug ? $slug : Open_Calendar_Settings::get( 'event_category' ) );
		$cname  = $cname ? sanitize_text_field( $cname ) : ucfirst( $slug );
		$status = in_array( $status, array( 'draft', 'pending', 'publish' ), true ) ? $status : 'draft';
		$out    = array(
			'category' => array(
				'slug'    => $slug,
				'name'    => $cname,
				'id'      => 0,
				'created' => false,
			),
			'rows'     => array(),
			'created'  => 0,
			'skipped'  => 0,
			'errors'   => 0,
		);

		$rows = $wpdb->get_results( "SELECT * FROM {$wpdb->posts} WHERE post_type = 'tribe_events' AND post_status NOT IN ('trash','auto-draft','inherit') ORDER BY ID" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( ! $rows ) {
			return $out;
		}

		$term = get_term_by( 'slug', $slug, 'category' );
		if ( $term ) {
			$out['category']['id']   = (int) $term->term_id;
			$out['category']['name'] = $term->name;
		}

		foreach ( $rows as $row ) {
			$r = array(
				'source_id' => (int) $row->ID,
				'title'     => $row->post_title,
				'when'      => '',
				'location'  => '',
				'thumb'     => 0,
				'state'     => 'new',
				'post_id'   => 0,
				'twin'      => 0,
				'message'   => '',
				'meta'      => array(),
			);

			$existing = get_posts(
				array(
					'post_type'   => 'post',
					'post_status' => 'any',
					'meta_key'    => self::SOURCE_META, // phpcs:ignore WordPress.DB.SlowDBQuery
					'meta_value'  => (string) $row->ID, // phpcs:ignore WordPress.DB.SlowDBQuery
					'fields'      => 'ids',
					'numberposts' => 1,
				)
			);

			$m      = static fn( $k ) => (string) get_post_meta( $row->ID, $k, true );
			$start  = DateTime::createFromFormat( 'Y-m-d H:i:s', $m( '_EventStartDate' ) );
			$end    = DateTime::createFromFormat( 'Y-m-d H:i:s', $m( '_EventEndDate' ) );
			$allday = in_array( strtolower( $m( '_EventAllDay' ) ), array( 'yes', '1', 'true' ), true );

			if ( $existing ) {
				$r['state']   = 'exists';
				$r['post_id'] = (int) $existing[0];
				$e            = Open_Calendar_Event::get( $r['post_id'] );
				$r['when']    = $e ? Open_Calendar_Event::format_range( $e ) : '';
				$r['location'] = $e ? $e['location'] : '';
				++$out['skipped'];
				$out['rows'][] = $r;
				continue;
			}
			if ( ! $start ) {
				$r['state']   = 'error';
				$r['message'] = __( 'No start date.', 'open-calendar' );
				++$out['skipped'];
				++$out['errors'];
				$out['rows'][] = $r;
				continue;
			}

			$meta = array(
				Open_Calendar_Event::META_IS_EVENT   => '1',
				Open_Calendar_Event::META_START_DATE => $start->format( 'Y-m-d' ),
				self::SOURCE_META                        => (string) $row->ID,
			);
			if ( $allday ) {
				$meta[ Open_Calendar_Event::META_ALL_DAY ] = '1';
				if ( $end && $end->format( 'Y-m-d' ) > $start->format( 'Y-m-d' ) ) {
					$meta[ Open_Calendar_Event::META_END_DATE ] = $end->format( 'Y-m-d' );
				}
			} else {
				$meta[ Open_Calendar_Event::META_START_TIME ] = $start->format( 'H:i' );
				if ( $end && $end > $start ) {
					$meta[ Open_Calendar_Event::META_END_DATE ] = $end->format( 'Y-m-d' );
					$meta[ Open_Calendar_Event::META_END_TIME ] = $end->format( 'H:i' );
				}
			}

			$venue_id = (int) $m( '_EventVenueID' );
			if ( $venue_id ) {
				$v     = static fn( $k ) => trim( (string) get_post_meta( $venue_id, $k, true ) );
				$city  = trim( $v( '_VenueZip' ) . ' ' . $v( '_VenueCity' ) );
				$parts = array_filter( array( get_the_title( $venue_id ), $v( '_VenueAddress' ), $city ) );
				if ( $parts ) {
					$meta[ Open_Calendar_Event::META_LOCATION ] = Open_Calendar_Event::sanitize_text( html_entity_decode( implode( ', ', $parts ), ENT_QUOTES, 'UTF-8' ) );
				}
			}
			$url = Open_Calendar_Event::sanitize_url( $m( '_EventURL' ) );
			if ( $url ) {
				$meta[ Open_Calendar_Event::META_SIGNUP_URL ] = $url;
			}
			$r['meta']     = $meta;
			$r['thumb']    = (int) $m( '_thumbnail_id' );
			$r['location'] = $meta[ Open_Calendar_Event::META_LOCATION ] ?? '';
			$r['twin']     = (int) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'post' AND post_status NOT IN ('trash','auto-draft','inherit') AND post_title = %s AND ID NOT IN (SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s) ORDER BY ID LIMIT 1", $row->post_title, self::SOURCE_META ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

			// Human readable date via the normal event formatter (needs a fake event array).
			$tz        = Open_Calendar_Event::tz();
			$s         = new DateTimeImmutable( $start->format( 'Y-m-d' ) . ' ' . ( $allday ? '00:00' : $start->format( 'H:i' ) ), $tz );
			$e_end     = isset( $meta[ Open_Calendar_Event::META_END_DATE ] ) ? new DateTimeImmutable( $meta[ Open_Calendar_Event::META_END_DATE ] . ' ' . ( $meta[ Open_Calendar_Event::META_END_TIME ] ?? '00:00' ), $tz ) : null;
			$r['when'] = Open_Calendar_Event::format_range(
				array(
					'start'        => $s,
					'end'          => $e_end,
					'all_day'      => $allday,
					'has_time'     => ! $allday,
					'has_end_time' => ! $allday && isset( $meta[ Open_Calendar_Event::META_END_TIME ] ),
				)
			);

			if ( $dry ) {
				++$out['created'];
				$out['rows'][] = $r;
				continue;
			}

			if ( ! $out['category']['id'] ) {
				$res = wp_insert_term( $cname, 'category', array( 'slug' => $slug ) );
				if ( is_wp_error( $res ) ) {
					$r['state']   = 'error';
					$r['message'] = $res->get_error_message();
					++$out['errors'];
					$out['rows'][] = $r;
					continue;
				}
				$out['category']['id']      = (int) $res['term_id'];
				$out['category']['created'] = true;
			}

			$new_id = wp_insert_post(
				wp_slash(
					array(
						'post_type'     => 'post',
						'post_status'   => $status,
						'post_title'    => $row->post_title,
						// Remove leftover blocks of The Events Calendar.
						'post_content'  => preg_replace( '#<!--\s+/?wp:tribe/[^>]*-->#', '', (string) $row->post_content ),
						'post_excerpt'  => $row->post_excerpt,
						'post_author'   => (int) $row->post_author,
						'post_category' => array( $out['category']['id'] ),
					)
				),
				true
			);
			if ( is_wp_error( $new_id ) ) {
				$r['state']   = 'error';
				$r['message'] = $new_id->get_error_message();
				++$out['errors'];
				$out['rows'][] = $r;
				continue;
			}
			foreach ( $meta as $k => $val ) {
				update_post_meta( $new_id, $k, $val );
			}
			if ( $r['thumb'] && get_post( $r['thumb'] ) ) {
				set_post_thumbnail( $new_id, $r['thumb'] );
			}
			Open_Calendar_Event::sync_sort_keys( $new_id );
			$r['state']   = 'created';
			$r['post_id'] = (int) $new_id;
			++$out['created'];
			$out['rows'][] = $r;
		}
		return $out;
	}
}
