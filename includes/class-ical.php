<?php
/**
 * iCalendar (RFC 5545) feed: /<slug>.ics, ?category=slug, ?event=ID.
 *
 * @package Open_Calendar
 */

defined( 'ABSPATH' ) || exit;

/**
 * iCal output.
 */
class Open_Calendar_ICal {

	const QUERY_VAR = 'opencal_ics';

	public static function init() {
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_render' ), 0 );
		add_filter( 'redirect_canonical', array( __CLASS__, 'no_canonical' ), 10, 2 );
	}

	public static function register_rewrite() {
		$slug = preg_quote( Open_Calendar_Settings::get( 'feed_slug' ), '/' );
		add_rewrite_rule( '^' . $slug . '\.ics$', 'index.php?' . self::QUERY_VAR . '=1', 'top' );
	}

	/** @param string[] $vars Vars. */
	public static function query_vars( $vars ) {
		$vars[] = self::QUERY_VAR;
		return $vars;
	}

	/**
	 * Avoid a trailing-slash redirect on the feed.
	 *
	 * @param string|false $redirect Redirect URL.
	 * @param string       $requested Requested URL.
	 */
	public static function no_canonical( $redirect, $requested ) {
		return get_query_var( self::QUERY_VAR ) ? false : $redirect;
	}

	/**
	 * Feed URL (optionally for one category).
	 *
	 * @param string $category Category slug(s).
	 */
	public static function feed_url( $category = '' ) {
		$slug = Open_Calendar_Settings::get( 'feed_slug' );
		$url  = get_option( 'permalink_structure' ) ? home_url( '/' . $slug . '.ics' ) : add_query_arg( self::QUERY_VAR, '1', home_url( '/' ) );
		return $category ? add_query_arg( 'category', rawurlencode( $category ), $url ) : $url;
	}

	/** @param int $id Post ID. */
	public static function event_url( $id ) {
		return add_query_arg( 'event', (int) $id, self::feed_url() );
	}

	public static function maybe_render() {
		if ( ! get_query_var( self::QUERY_VAR ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification -- public read-only feed.
		$event_id = isset( $_GET['event'] ) ? absint( $_GET['event'] ) : 0;
		$raw      = isset( $_GET['category'] ) ? wp_unslash( $_GET['category'] ) : ( isset( $_GET['gruppe'] ) ? wp_unslash( $_GET['gruppe'] ) : '' ); // ?gruppe= is the former name.
		$category = implode( ',', array_filter( array_map( 'sanitize_title', explode( ',', is_string( $raw ) ? $raw : '' ) ) ) );
		// phpcs:enable

		if ( $event_id ) {
			$post = get_post( $event_id );
			$e    = ( $post && 'publish' === $post->post_status && empty( $post->post_password ) ) ? Open_Calendar_Event::get( $post ) : null;
			if ( ! $e ) {
				status_header( 404 );
				nocache_headers();
				header( 'Content-Type: text/plain; charset=utf-8' );
				echo esc_html__( 'Event not found.', 'open-calendar' );
				exit;
			}
			$e['post'] = $post;
			$events    = array( $e );
			$filename  = sanitize_file_name( $post->post_name ? $post->post_name : 'event-' . $post->ID ) . '.ics';
			$dispo     = 'attachment';
		} else {
			$events   = Open_Calendar_Event::upcoming( 500, $category );
			$filename = Open_Calendar_Settings::get( 'feed_slug' ) . ( $category ? '-' . str_replace( ',', '-', $category ) : '' ) . '.ics';
			$dispo    = 'inline';
		}
		$events = array_values( array_filter( $events, static fn( $e ) => empty( $e['post']->post_password ) ) );

		status_header( 200 );
		header( 'Content-Type: text/calendar; charset=utf-8' );
		header( 'Content-Disposition: ' . $dispo . '; filename="' . $filename . '"' );
		header( 'Cache-Control: public, max-age=900' );
		header( 'X-Robots-Tag: noindex' );
		echo self::build( $events, $category ); // phpcs:ignore WordPress.Security.EscapeOutput -- text/calendar, escaped per RFC 5545.
		exit;
	}

	/**
	 * RFC 5545 TEXT escaping.
	 *
	 * @param string $s Text.
	 */
	public static function esc( $s ) {
		$s = str_replace( array( "\r\n", "\r" ), "\n", (string) $s );
		return str_replace( array( '\\', ';', ',', "\n" ), array( '\\\\', '\\;', '\\,', '\\n' ), $s );
	}

	/**
	 * Fold a content line at 75 octets without splitting UTF-8 characters.
	 *
	 * @param string $line Line without CRLF.
	 */
	public static function fold( $line ) {
		$out   = '';
		$cur   = '';
		$limit = 75;
		foreach ( preg_split( '//u', $line, -1, PREG_SPLIT_NO_EMPTY ) as $ch ) {
			if ( strlen( $cur ) + strlen( $ch ) > $limit ) {
				$out  .= $cur . "\r\n";
				$cur   = ' ';
				$limit = 75;
			}
			$cur .= $ch;
		}
		return $out . $cur . "\r\n";
	}

	/** VTIMEZONE built from PHP transitions (yearly EU-style rules for European zones, else the actual transitions). */
	private static function vtimezone( DateTimeZone $tz ) {
		$name  = $tz->getName();
		$lines = array( 'BEGIN:VTIMEZONE', 'TZID:' . $name, 'X-LIC-LOCATION:' . $name );
		$off   = static function ( $sec ) {
			$sign = $sec < 0 ? '-' : '+';
			$sec  = abs( $sec );
			return sprintf( '%s%02d%02d', $sign, intdiv( $sec, 3600 ), intdiv( $sec % 3600, 60 ) );
		};
		$year  = (int) gmdate( 'Y' );
		$tr    = $tz->getTransitions( gmmktime( 0, 0, 0, 1, 1, $year - 1 ), gmmktime( 0, 0, 0, 12, 31, $year + 1 ) );
		$prev  = $tr[0]['offset'] ?? 0;
		$done  = array();
		// Recurring EU-style rules when the zone has yearly DST (covers Europe/Berlin), else fixed STANDARD.
		if ( str_starts_with( $name, 'Europe/' ) && count( $tr ) > 2 ) {
			$std = $tz->getOffset( new DateTimeImmutable( $year . '-01-15', $tz ) );
			$dst = $tz->getOffset( new DateTimeImmutable( $year . '-07-15', $tz ) );
			if ( $std !== $dst ) {
				$lines = array_merge(
					$lines,
					array(
						'BEGIN:DAYLIGHT',
						'TZOFFSETFROM:' . $off( $std ),
						'TZOFFSETTO:' . $off( $dst ),
						'TZNAME:' . ( new DateTimeImmutable( $year . '-07-15', $tz ) )->format( 'T' ),
						'DTSTART:19700329T' . self::local_switch_time( $std, true ),
						'RRULE:FREQ=YEARLY;BYMONTH=3;BYDAY=-1SU',
						'END:DAYLIGHT',
						'BEGIN:STANDARD',
						'TZOFFSETFROM:' . $off( $dst ),
						'TZOFFSETTO:' . $off( $std ),
						'TZNAME:' . ( new DateTimeImmutable( $year . '-01-15', $tz ) )->format( 'T' ),
						'DTSTART:19701025T' . self::local_switch_time( $dst, false ),
						'RRULE:FREQ=YEARLY;BYMONTH=10;BYDAY=-1SU',
						'END:STANDARD',
						'END:VTIMEZONE',
					)
				);
				return $lines;
			}
		}
		// Generic: list actual transitions in the window (or one STANDARD block).
		foreach ( array_slice( $tr, 1 ) as $t ) {
			$type    = $t['isdst'] ? 'DAYLIGHT' : 'STANDARD';
			$local   = ( new DateTimeImmutable( '@' . $t['ts'] ) )->modify( ( $prev >= 0 ? '+' : '' ) . $prev . ' seconds' );
			$lines[] = 'BEGIN:' . $type;
			$lines[] = 'TZOFFSETFROM:' . $off( $prev );
			$lines[] = 'TZOFFSETTO:' . $off( $t['offset'] );
			$lines[] = 'TZNAME:' . $t['abbr'];
			$lines[] = 'DTSTART:' . $local->format( 'Ymd\THis' );
			$lines[] = 'END:' . $type;
			$prev    = $t['offset'];
			$done[]  = 1;
		}
		if ( ! $done ) {
			$o       = $tz->getOffset( new DateTimeImmutable( 'now', $tz ) );
			$lines   = array_merge( $lines, array( 'BEGIN:STANDARD', 'TZOFFSETFROM:' . $off( $o ), 'TZOFFSETTO:' . $off( $o ), 'DTSTART:19700101T000000', 'END:STANDARD' ) );
		}
		$lines[] = 'END:VTIMEZONE';
		return $lines;
	}

	/**
	 * EU switch happens at 01:00 UTC: local time before the switch.
	 *
	 * @param int  $offset_before Offset before switch (seconds).
	 * @param bool $spring        Unused, kept for readability.
	 */
	private static function local_switch_time( $offset_before, $spring ) {
		unset( $spring );
		$sec = ( 3600 + $offset_before ) % 86400;
		return sprintf( '%02d%02d00', intdiv( $sec, 3600 ), intdiv( $sec % 3600, 60 ) );
	}

	/**
	 * Build the calendar text.
	 *
	 * @param array[] $events Events with 'post'.
	 * @param string  $category Category slug(s).
	 * @return string
	 */
	public static function build( array $events, $category = '' ) {
		$tz    = Open_Calendar_Event::tz();
		$tzid  = $tz->getName();
		$host  = wp_parse_url( home_url(), PHP_URL_HOST );
		$name  = Open_Calendar_Settings::get( 'calendar_name' );
		if ( $category && false === strpos( $category, ',' ) ) {
			$term = get_term_by( 'slug', $category, 'category' );
			if ( $term ) {
				$name .= ' – ' . $term->name;
			}
		}
		$lines = array(
			'BEGIN:VCALENDAR',
			'VERSION:2.0',
			'PRODID:-//Open Calendar//Open Calendar ' . OPENCAL_VERSION . '//EN',
			'CALSCALE:GREGORIAN',
			'METHOD:PUBLISH',
			'X-WR-CALNAME:' . self::esc( $name ),
			'REFRESH-INTERVAL;VALUE=DURATION:PT6H',
			'X-PUBLISHED-TTL:PT6H',
		);
		// A fixed UTC offset ("+01:00") is no valid TZID: write UTC times then.
		$utc = ! in_array( $tzid, timezone_identifiers_list(), true ) || 'UTC' === $tzid;
		if ( ! $utc ) {
			$lines[] = 'X-WR-TIMEZONE:' . $tzid;
			$lines   = array_merge( $lines, self::vtimezone( $tz ) );
		}
		$dt     = static fn( DateTimeImmutable $d ) => $utc ? ':' . $d->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Ymd\THis\Z' ) : ';TZID=' . $tzid . ':' . $d->format( 'Ymd\THis' );
		$prefix = sanitize_key( Open_Calendar_Settings::get( 'uid_prefix' ) );
		$now   = gmdate( 'Ymd\THis\Z' );

		foreach ( $events as $e ) {
			$post    = $e['post'];
			$lines[] = 'BEGIN:VEVENT';
			$lines[] = 'UID:' . ( $prefix ? $prefix : 'opencal' ) . '-' . $post->ID . '@' . $host;
			$lines[] = 'DTSTAMP:' . $now;
			$mod     = $post->post_modified_gmt && '0000-00-00 00:00:00' !== $post->post_modified_gmt ? gmdate( 'Ymd\THis\Z', strtotime( $post->post_modified_gmt . ' UTC' ) ) : $now;
			$lines[] = 'LAST-MODIFIED:' . $mod;
			if ( $e['all_day'] ) {
				$lines[] = 'DTSTART;VALUE=DATE:' . $e['start']->format( 'Ymd' );
				$lines[] = 'DTEND;VALUE=DATE:' . Open_Calendar_Event::last_day( $e )->modify( '+1 day' )->format( 'Ymd' );
			} else {
				$lines[] = 'DTSTART' . $dt( $e['start'] );
				if ( $e['end'] && $e['has_end_time'] ) {
					$lines[] = 'DTEND' . $dt( $e['end'] );
				}
			}
			$lines[] = 'SUMMARY:' . self::esc( html_entity_decode( wp_strip_all_tags( get_the_title( $post ) ), ENT_QUOTES, 'UTF-8' ) );
			$desc    = Open_Calendar_Event::summary( $post );
			$desc    = trim( $desc . "\n\n" . get_permalink( $post ) );
			$lines[] = 'DESCRIPTION:' . self::esc( $desc );
			if ( $e['location'] ) {
				$lines[] = 'LOCATION:' . self::esc( $e['location'] );
			}
			$lines[] = 'URL:' . get_permalink( $post );
			$groups  = wp_list_pluck( Open_Calendar_Event::groups( $post->ID ), 'name' );
			if ( $groups ) {
				$lines[] = 'CATEGORIES:' . implode( ',', array_map( array( __CLASS__, 'esc' ), $groups ) );
			}
			$lines[] = 'STATUS:CONFIRMED';
			$lines[] = 'TRANSP:OPAQUE';
			$lines[] = 'END:VEVENT';
		}
		$lines[] = 'END:VCALENDAR';
		return implode( '', array_map( array( __CLASS__, 'fold' ), $lines ) );
	}
}
