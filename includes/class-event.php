<?php
/**
 * Event model: meta keys, sanitising, derived sort keys, queries and date helpers.
 *
 * @package Open_Calendar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Static helpers around an event stored as post meta on a normal post.
 */
class Open_Calendar_Event {

	const META_IS_EVENT   = '_opencal_is_event';
	const META_START_DATE = '_opencal_start_date';
	const META_START_TIME = '_opencal_start_time';
	const META_END_DATE   = '_opencal_end_date';
	const META_END_TIME   = '_opencal_end_time';
	const META_ALL_DAY    = '_opencal_all_day';
	const META_LOCATION   = '_opencal_location';
	const META_SIGNUP_URL = '_opencal_signup_url';
	// Derived, local wall-clock "Y-m-d H:i:s" strings used for range queries and sorting.
	const META_START_SORT = '_opencal_start_sort';
	const META_END_SORT   = '_opencal_end_sort';

	/**
	 * Editable fields => sanitiser type.
	 *
	 * @return array<string,string>
	 */
	public static function fields() {
		return array(
			self::META_IS_EVENT   => 'bool',
			self::META_START_DATE => 'date',
			self::META_START_TIME => 'time',
			self::META_END_DATE   => 'date',
			self::META_END_TIME   => 'time',
			self::META_ALL_DAY    => 'bool',
			self::META_LOCATION   => 'text',
			self::META_SIGNUP_URL => 'url',
		);
	}

	/**
	 * Register meta for posts (REST visible for editors, protected otherwise).
	 */
	public static function register_meta() {
		foreach ( self::fields() as $key => $type ) {
			register_post_meta(
				'post',
				$key,
				array(
					'type'              => 'bool' === $type ? 'boolean' : 'string',
					'single'            => true,
					'default'           => 'bool' === $type ? false : '',
					'show_in_rest'      => true,
					'sanitize_callback' => array( __CLASS__, 'sanitize_' . $type ),
					'auth_callback'     => static function ( $allowed, $meta_key, $post_id ) {
						return current_user_can( 'edit_post', $post_id );
					},
				)
			);
		}
		foreach ( array( self::META_START_SORT, self::META_END_SORT ) as $key ) {
			register_post_meta(
				'post',
				$key,
				array(
					'type'         => 'string',
					'single'       => true,
					'show_in_rest' => false,
				)
			);
		}
		// Keep derived keys in sync when meta is changed via REST or code.
		add_action( 'added_post_meta', array( __CLASS__, 'on_meta_change' ), 10, 3 );
		add_action( 'updated_post_meta', array( __CLASS__, 'on_meta_change' ), 10, 3 );
		add_action( 'deleted_post_meta', array( __CLASS__, 'on_meta_change' ), 10, 3 );
	}

	/**
	 * Timezone for all event wall-clock times.
	 *
	 * @return DateTimeZone
	 */
	public static function tz() {
		$name = apply_filters( 'opencal_timezone', Open_Calendar_Settings::get( 'timezone' ) );
		try {
			return new DateTimeZone( $name );
		} catch ( Exception $e ) {
			return wp_timezone();
		}
	}

	/** @param mixed $v */
	public static function sanitize_bool( $v ) {
		return in_array( $v, array( true, 1, '1', 'true', 'on', 'yes' ), true );
	}

	/** @param mixed $v */
	public static function sanitize_date( $v ) {
		$v = is_string( $v ) ? trim( $v ) : '';
		$d = DateTime::createFromFormat( '!Y-m-d', $v );
		if ( ! $d || $d->format( 'Y-m-d' ) !== $v || (int) $d->format( 'Y' ) < 1970 || (int) $d->format( 'Y' ) > 2100 ) {
			return '';
		}
		return $v;
	}

	/** @param mixed $v */
	public static function sanitize_time( $v ) {
		$v = is_string( $v ) ? trim( $v ) : '';
		if ( preg_match( '/^(\d{2}):(\d{2})(?::\d{2})?$/', $v, $m ) && (int) $m[1] < 24 && (int) $m[2] < 60 ) {
			return $m[1] . ':' . $m[2];
		}
		return '';
	}

	/** @param mixed $v */
	public static function sanitize_text( $v ) {
		return is_string( $v ) ? mb_substr( sanitize_text_field( $v ), 0, 250 ) : '';
	}

	/** @param mixed $v */
	public static function sanitize_url( $v ) {
		$v = is_string( $v ) ? trim( $v ) : '';
		if ( '' === $v ) {
			return '';
		}
		$url = esc_url_raw( $v, array( 'http', 'https', 'mailto' ) );
		return ( $url && wp_http_validate_url( $url ) ) || str_starts_with( $url, 'mailto:' ) ? $url : '';
	}

	/**
	 * Hook: recompute derived keys when an editable key changes.
	 *
	 * @param int|int[] $meta_id  Meta ID(s).
	 * @param int       $post_id  Post ID.
	 * @param string    $meta_key Meta key.
	 */
	public static function on_meta_change( $meta_id, $post_id, $meta_key ) {
		if ( isset( self::fields()[ $meta_key ] ) ) {
			self::sync_sort_keys( (int) $post_id );
		}
	}

	/**
	 * Raw event data for a post, or null if the post is not a (dated) event.
	 *
	 * @param int|WP_Post $post Post.
	 * @return array|null
	 */
	public static function get( $post ) {
		$post = get_post( $post );
		if ( ! $post || 'post' !== $post->post_type || ! get_post_meta( $post->ID, self::META_IS_EVENT, true ) ) {
			return null;
		}
		$start_date = (string) get_post_meta( $post->ID, self::META_START_DATE, true );
		if ( '' === $start_date ) {
			return null;
		}
		$start_time = (string) get_post_meta( $post->ID, self::META_START_TIME, true );
		$end_date   = (string) get_post_meta( $post->ID, self::META_END_DATE, true );
		$end_time   = (string) get_post_meta( $post->ID, self::META_END_TIME, true );
		$all_day    = (bool) get_post_meta( $post->ID, self::META_ALL_DAY, true ) || '' === $start_time;
		if ( $all_day ) {
			$start_time = '';
			$end_time   = '';
		}
		if ( '' === $end_date && '' !== $end_time ) {
			$end_date = $start_date;
		}
		$tz    = self::tz();
		$start = new DateTimeImmutable( $start_date . ' ' . ( $start_time ? $start_time : '00:00' ), $tz );
		$end   = null;
		if ( '' !== $end_date ) {
			$end = new DateTimeImmutable( $end_date . ' ' . ( $end_time ? $end_time : ( $all_day ? '00:00' : '23:59' ) ), $tz );
			if ( $end < $start ) {
				$end = null;
			}
		}
		return array(
			'id'         => $post->ID,
			'start'      => $start,
			'end'        => $end,
			'all_day'    => $all_day,
			'has_time'   => ! $all_day,
			'has_end_time' => ! $all_day && '' !== $end_time,
			'location'   => (string) get_post_meta( $post->ID, self::META_LOCATION, true ),
			'signup_url' => (string) get_post_meta( $post->ID, self::META_SIGNUP_URL, true ),
		);
	}

	/**
	 * Last calendar day the event touches.
	 *
	 * @param array $e Event.
	 * @return DateTimeImmutable
	 */
	public static function last_day( array $e ) {
		return ( $e['end'] ?? $e['start'] )->setTime( 0, 0 );
	}

	/**
	 * Write derived sort keys (or remove them when the post is not an event).
	 *
	 * @param int $post_id Post ID.
	 */
	public static function sync_sort_keys( $post_id ) {
		static $running = false;
		if ( $running ) {
			return;
		}
		$running = true;
		$e       = self::get( $post_id );
		if ( $e ) {
			update_post_meta( $post_id, self::META_START_SORT, $e['start']->format( 'Y-m-d H:i:s' ) );
			$end_sort = ( $e['end'] && ! $e['all_day'] ) ? $e['end']->format( 'Y-m-d H:i:s' ) : self::last_day( $e )->format( 'Y-m-d' ) . ' 23:59:59';
			update_post_meta( $post_id, self::META_END_SORT, $end_sort );
		} else {
			delete_post_meta( $post_id, self::META_START_SORT );
			delete_post_meta( $post_id, self::META_END_SORT );
		}
		$running = false;
	}

	/**
	 * Query published events.
	 *
	 * @param array $args from (Y-m-d H:i:s, end >= from), to (start <= to), category (slug list), limit, order.
	 * @return array[] Events with 'post' key.
	 */
	public static function query( array $args = array() ) {
		$args = wp_parse_args(
			$args,
			array(
				'from'   => '',
				'to'     => '',
				'category' => '',
				'limit'  => -1,
				'order'  => 'ASC',
			)
		);
		$meta = array(
			'relation' => 'AND',
			'is_event' => array(
				'key'   => self::META_IS_EVENT,
				'value' => '1',
			),
			'start'    => array(
				'key'     => self::META_START_SORT,
				'compare' => 'EXISTS',
			),
		);
		if ( $args['from'] ) {
			$meta['end_from'] = array(
				'key'     => self::META_END_SORT,
				'value'   => $args['from'],
				'compare' => '>=',
				'type'    => 'CHAR',
			);
		}
		if ( $args['to'] ) {
			$meta['start_to'] = array(
				'key'     => self::META_START_SORT,
				'value'   => $args['to'],
				'compare' => '<=',
				'type'    => 'CHAR',
			);
		}
		$q = array(
			'post_type'           => 'post',
			'post_status'         => 'publish',
			'posts_per_page'      => (int) $args['limit'] > 0 ? (int) $args['limit'] : 500,
			'no_found_rows'       => true,
			'ignore_sticky_posts' => true,
			'meta_query'          => $meta, // phpcs:ignore WordPress.DB.SlowDBQuery
			'orderby'             => array( 'start' => 'ASC' === strtoupper( $args['order'] ) ? 'ASC' : 'DESC' ),
		);
		if ( $args['category'] ) {
			$q['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery
				array(
					'taxonomy'         => 'category',
					'field'            => 'slug',
					'terms'            => array_map( 'sanitize_title', explode( ',', (string) $args['category'] ) ),
					'include_children' => true,
				),
			);
		}
		$out = array();
		foreach ( get_posts( $q ) as $p ) {
			$e = self::get( $p );
			if ( $e ) {
				$e['post'] = $p;
				$out[]     = $e;
			}
		}
		return $out;
	}

	/**
	 * Upcoming (not yet ended) events.
	 *
	 * @param int    $limit    Max number.
	 * @param string $category Category slug(s), comma separated.
	 * @return array[]
	 */
	public static function upcoming( $limit = 5, $category = '' ) {
		return self::query(
			array(
				'from'   => self::now()->format( 'Y-m-d H:i:s' ),
				'category' => $category,
				'limit'  => $limit,
			)
		);
	}

	/** @return DateTimeImmutable */
	public static function now() {
		return new DateTimeImmutable( 'now', self::tz() );
	}

	/**
	 * Categories used as the "group" of an event (generic event categories excluded).
	 *
	 * @param int $post_id Post ID.
	 * @return WP_Term[]
	 */
	public static function groups( $post_id ) {
		$skip  = apply_filters( 'opencal_hidden_categories', array_filter( explode( ',', Open_Calendar_Settings::get( 'hidden_groups' ) ) ) );
		$terms = get_the_category( $post_id );
		return array_values( array_filter( $terms, static fn( $t ) => ! in_array( $t->slug, $skip, true ) ) );
	}

	/**
	 * Plain-text summary without running the_content filters (avoids recursion with page builders).
	 *
	 * @param WP_Post $post  Post.
	 * @param int     $words Max words.
	 * @return string
	 */
	public static function summary( WP_Post $post, $words = 40 ) {
		$text = '' !== trim( $post->post_excerpt ) ? $post->post_excerpt : excerpt_remove_blocks( strip_shortcodes( $post->post_content ) );
		$text = html_entity_decode( wp_strip_all_tags( $text, true ), ENT_QUOTES, 'UTF-8' );
		return wp_trim_words( $text, $words, '…' );
	}

	/* ---------- Date formatting (formats translatable, names from the WordPress locale) ---------- */

	/**
	 * Format a date with wp_date() in the event timezone.
	 *
	 * @param string            $format PHP date format.
	 * @param DateTimeInterface $d      Date.
	 */
	public static function wp_format( $format, DateTimeInterface $d ) {
		return (string) wp_date( $format, $d->getTimestamp(), $d->getTimezone() );
	}

	/** @return string Full month name for 1..12. */
	public static function month_name( $n ) {
		global $wp_locale;
		return $wp_locale->get_month( (int) $n );
	}

	/** @return string Short month name ("Dec") for 1..12, without trailing dot. */
	public static function month_abbrev( $n ) {
		global $wp_locale;
		return rtrim( $wp_locale->get_month_abbrev( $wp_locale->get_month( (int) $n ) ), '.' );
	}

	/**
	 * Weekday columns starting with the site's "Week Starts On" setting.
	 *
	 * @return array<int,array{0:string,1:string}> PHP "w" (0 = Sunday) => [short, long].
	 */
	public static function weekday_names() {
		global $wp_locale;
		$start = (int) get_option( 'start_of_week', 1 );
		$out   = array();
		for ( $i = 0; $i < 7; $i++ ) {
			$w         = ( $start + $i ) % 7;
			$long      = $wp_locale->get_weekday( $w );
			$out[ $w ] = array( rtrim( $wp_locale->get_weekday_abbrev( $long ), '.' ), $long );
		}
		return $out;
	}

	/**
	 * "Sat, December 12, 2026" (German: "Sa., 12. Dezember 2026").
	 *
	 * @param DateTimeInterface $d    Date.
	 * @param bool              $year Include year.
	 */
	public static function format_date( DateTimeInterface $d, $year = true ) {
		/* translators: PHP date format for an event date with year, see https://www.php.net/manual/datetime.format.php */
		$with_year = _x( 'D, F j, Y', 'event date format', 'open-calendar' );
		/* translators: PHP date format for an event date without year */
		$no_year = _x( 'D, F j', 'event date format without year', 'open-calendar' );
		return self::wp_format( $year ? $with_year : $no_year, $d );
	}

	/**
	 * Clock time ("6:00 pm", German "18:00").
	 *
	 * @param DateTimeInterface $d Date.
	 */
	public static function format_clock( DateTimeInterface $d ) {
		/* translators: PHP time format for event times */
		return self::wp_format( _x( 'g:i a', 'event time format', 'open-calendar' ), $d );
	}

	/**
	 * Clock time as the last part of a text, with the locale's suffix if any (German "18:00 Uhr").
	 *
	 * @param DateTimeInterface $d Date.
	 */
	public static function format_clock_end( DateTimeInterface $d ) {
		/* translators: PHP time format for the last time in an event text. Escape literal letters, e.g. German "H:i \U\h\r". */
		return self::wp_format( _x( 'g:i a', 'event time format with suffix', 'open-calendar' ), $d );
	}

	/**
	 * Human readable date/time range.
	 *
	 * @param array $e Event.
	 * @return string
	 */
	public static function format_range( array $e ) {
		$start    = $e['start'];
		$last     = self::last_day( $e );
		$multiday = $last > $start->setTime( 0, 0 );
		if ( $e['all_day'] ) {
			return $multiday ? self::format_date( $start, $start->format( 'Y' ) !== $last->format( 'Y' ) ) . ' – ' . self::format_date( $last ) : self::format_date( $start );
		}
		if ( $multiday ) {
			$end_part = self::format_date( $e['end'] ) . ( $e['has_end_time'] ? ', ' . self::format_clock_end( $e['end'] ) : '' );
			return self::format_date( $start ) . ', ' . self::format_clock_end( $start ) . ' – ' . $end_part;
		}
		if ( $e['end'] && $e['has_end_time'] ) {
			return self::format_date( $start ) . ', ' . self::format_clock( $start ) . ' – ' . self::format_clock_end( $e['end'] );
		}
		return self::format_date( $start ) . ', ' . self::format_clock_end( $start );
	}

	/**
	 * Time part only ("18:00 – 20:00 Uhr", "all day").
	 *
	 * @param array $e Event.
	 */
	public static function format_time( array $e ) {
		if ( $e['all_day'] ) {
			$days = (int) $e['start']->setTime( 0, 0 )->diff( self::last_day( $e ) )->days;
			if ( $days > 0 ) {
				/* translators: %s: end date */
				return sprintf( __( 'until %s', 'open-calendar' ), self::format_date( self::last_day( $e ), false ) );
			}
			return __( 'all day', 'open-calendar' );
		}
		if ( $e['end'] && $e['has_end_time'] ) {
			return self::format_clock( $e['start'] ) . ' – ' . ( self::last_day( $e ) > $e['start']->setTime( 0, 0 ) ? self::format_date( $e['end'], false ) . ', ' : '' ) . self::format_clock_end( $e['end'] );
		}
		return self::format_clock_end( $e['start'] );
	}
}
