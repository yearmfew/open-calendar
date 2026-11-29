<?php
/**
 * Front end: shortcodes, event box under the post, JSON-LD.
 *
 * @package Open_Calendar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Front end rendering. No JavaScript.
 */
class Open_Calendar_Frontend {

	const MONTH_ARG        = 'opencal_month';
	const LEGACY_MONTH_ARG = 'ymc_monat';
	const ANCHOR           = 'open-calendar';

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_shortcodes' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ) );
		add_filter( 'the_content', array( __CLASS__, 'append_box' ), 20 );
		add_action( 'wp_head', array( __CLASS__, 'json_ld' ) );
	}

	public static function register_shortcodes() {
		add_shortcode( 'open_calendar', array( __CLASS__, 'shortcode_calendar' ) );
		add_shortcode( 'open_calendar_events', array( __CLASS__, 'shortcode_list' ) );
		// Deprecated aliases from the plugin's former name (kept so existing pages keep working).
		add_shortcode( 'ymc_kalender', array( __CLASS__, 'shortcode_calendar' ) );
		add_shortcode( 'ymc_termine', array( __CLASS__, 'shortcode_list' ) );
	}

	public static function register_assets() {
		wp_register_style( 'open-calendar', OPENCAL_URL . 'assets/calendar.css', array(), OPENCAL_VERSION );
		if ( is_singular( 'post' ) && Open_Calendar_Event::get( get_queried_object_id() ) ) {
			wp_enqueue_style( 'open-calendar' );
		}
	}

	private static function enqueue() {
		wp_enqueue_style( 'open-calendar' );
	}

	/**
	 * Normalise shortcode attributes; accepts the former German names (anzahl, gruppe, titel).
	 *
	 * @param array|string $atts     Raw attributes.
	 * @param array        $defaults Defaults (English names).
	 * @param string       $tag      Shortcode tag.
	 * @return array
	 */
	private static function atts( $atts, array $defaults, $tag ) {
		$atts    = is_array( $atts ) ? $atts : array();
		$aliases = array(
			'anzahl' => 'limit',
			'gruppe' => 'category',
			'titel'  => 'title',
		);
		foreach ( $aliases as $old => $new ) {
			if ( isset( $atts[ $old ] ) && ! isset( $atts[ $new ] ) ) {
				$atts[ $new ] = $atts[ $old ];
			}
			unset( $atts[ $old ] );
		}
		return shortcode_atts( $defaults, $atts, $tag );
	}

	/* ------------------------------------------------------------------ */

	/**
	 * Date badge HTML.
	 *
	 * @param array $e Event.
	 */
	private static function badge( array $e ) {
		return sprintf(
			'<time class="opencal-badge" datetime="%1$s"><span class="opencal-badge__day">%2$s</span><span class="opencal-badge__month">%3$s</span></time>',
			esc_attr( $e['all_day'] ? $e['start']->format( 'Y-m-d' ) : $e['start']->format( 'c' ) ),
			esc_html( $e['start']->format( 'j' ) ),
			esc_html( Open_Calendar_Event::month_abbrev( (int) $e['start']->format( 'n' ) ) )
		);
	}

	/**
	 * Group names (categories) as text.
	 *
	 * @param int $post_id Post ID.
	 */
	private static function group_text( $post_id ) {
		return implode( ', ', wp_list_pluck( Open_Calendar_Event::groups( $post_id ), 'name' ) );
	}

	/**
	 * Upcoming list markup.
	 *
	 * @param array[] $events Events.
	 * @param string  $empty  Empty message.
	 */
	private static function list_html( array $events, $empty ) {
		if ( ! $events ) {
			return '<p class="opencal-empty">' . esc_html( $empty ) . '</p>';
		}
		$h = '<ul class="opencal-list">';
		foreach ( $events as $e ) {
			$group = self::group_text( $e['post']->ID );
			$h    .= '<li class="opencal-item">' . self::badge( $e ) . '<div class="opencal-item__body">';
			$h    .= '<a class="opencal-item__title" href="' . esc_url( get_permalink( $e['post'] ) ) . '">' . esc_html( get_the_title( $e['post'] ) ) . '</a>';
			$h    .= '<span class="opencal-item__meta">';
			$h    .= '<span class="opencal-item__date">' . esc_html( Open_Calendar_Event::format_date( $e['start'] ) ) . '</span>';
			$h    .= '<span class="opencal-item__time">' . esc_html( Open_Calendar_Event::format_time( $e ) ) . '</span>';
			if ( $e['location'] ) {
				$h .= '<span class="opencal-item__place">' . esc_html( $e['location'] ) . '</span>';
			}
			if ( $group ) {
				$h .= '<span class="opencal-item__group">' . esc_html( $group ) . '</span>';
			}
			$h .= '</span></div></li>';
		}
		return $h . '</ul>';
	}

	/**
	 * [open_calendar_events limit="5" category="slug" title="..."]
	 *
	 * @param array|string $atts Attributes.
	 * @param string       $content Content (unused).
	 * @param string       $tag  Tag.
	 */
	public static function shortcode_list( $atts, $content = '', $tag = 'open_calendar_events' ) {
		self::enqueue();
		$atts = self::atts(
			$atts,
			array(
				'limit'    => 5,
				'category' => '',
				'title'    => '',
			),
			$tag
		);
		$n    = max( 1, min( 100, absint( $atts['limit'] ) ) );
		$h    = '<div class="opencal opencal-upcoming">';
		if ( '' !== $atts['title'] ) {
			$h .= '<h2 class="opencal-heading">' . esc_html( $atts['title'] ) . '</h2>';
		}
		$h .= self::list_html( Open_Calendar_Event::upcoming( $n, sanitize_text_field( $atts['category'] ) ), __( 'No upcoming events at the moment.', 'open-calendar' ) );
		return $h . '</div>';
	}

	/**
	 * Requested month (first day) from the query arg, default current month.
	 *
	 * @return DateTimeImmutable
	 */
	private static function requested_month() {
		$tz = Open_Calendar_Event::tz();
		// phpcs:disable WordPress.Security.NonceVerification -- read-only navigation.
		$raw = '';
		if ( isset( $_GET[ self::MONTH_ARG ] ) ) {
			$raw = sanitize_text_field( wp_unslash( $_GET[ self::MONTH_ARG ] ) );
		} elseif ( isset( $_GET[ self::LEGACY_MONTH_ARG ] ) ) {
			$raw = sanitize_text_field( wp_unslash( $_GET[ self::LEGACY_MONTH_ARG ] ) );
		}
		// phpcs:enable
		if ( preg_match( '/^(\d{4})-(\d{2})$/', $raw, $m ) && (int) $m[1] >= 1970 && (int) $m[1] <= 2100 && (int) $m[2] >= 1 && (int) $m[2] <= 12 ) {
			return new DateTimeImmutable( sprintf( '%04d-%02d-01', $m[1], $m[2] ), $tz );
		}
		return Open_Calendar_Event::now()->modify( 'first day of this month' )->setTime( 0, 0 );
	}

	/**
	 * [open_calendar category="slug" limit="5"]
	 *
	 * @param array|string $atts Attributes.
	 * @param string       $content Content (unused).
	 * @param string       $tag  Tag.
	 */
	public static function shortcode_calendar( $atts, $content = '', $tag = 'open_calendar' ) {
		self::enqueue();
		$atts     = self::atts(
			$atts,
			array(
				'category' => '',
				'limit'    => 5,
			),
			$tag
		);
		$category = sanitize_text_field( $atts['category'] );
		$first    = self::requested_month();
		$last     = $first->modify( 'last day of this month' );
		$events   = Open_Calendar_Event::query(
			array(
				'from'     => $first->format( 'Y-m-d 00:00:00' ),
				'to'       => $last->format( 'Y-m-d 23:59:59' ),
				'category' => $category,
			)
		);

		// Map day number => events touching that day.
		$by_day = array();
		foreach ( $events as $e ) {
			$d   = max( $e['start']->setTime( 0, 0 ), $first );
			$end = min( Open_Calendar_Event::last_day( $e ), $last );
			while ( $d <= $end ) {
				$by_day[ (int) $d->format( 'j' ) ][] = $e;
				$d                                    = $d->modify( '+1 day' );
			}
		}

		/* translators: PHP date format for the month title, e.g. "December 2026" */
		$label = Open_Calendar_Event::wp_format( _x( 'F Y', 'calendar month title', 'open-calendar' ), $first );
		$prev  = $first->modify( '-1 month' );
		$next  = $first->modify( '+1 month' );
		$url   = static fn( DateTimeImmutable $d ) => esc_url( remove_query_arg( self::LEGACY_MONTH_ARG, add_query_arg( self::MONTH_ARG, $d->format( 'Y-m' ) ) ) . '#' . self::ANCHOR );
		$today = Open_Calendar_Event::now()->format( 'Y-m-d' );

		$h  = '<div class="opencal opencal-calendar" id="' . esc_attr( self::ANCHOR ) . '">';
		$h .= '<nav class="opencal-nav" aria-label="' . esc_attr__( 'Choose month', 'open-calendar' ) . '">';
		$h .= '<a class="opencal-nav__prev" rel="nofollow" href="' . $url( $prev ) . '"><span aria-hidden="true">‹</span> ' . esc_html( Open_Calendar_Event::month_name( (int) $prev->format( 'n' ) ) ) . '</a>';
		$h .= '<h2 class="opencal-nav__title" aria-live="polite">' . esc_html( $label ) . '</h2>';
		$h .= '<a class="opencal-nav__next" rel="nofollow" href="' . $url( $next ) . '">' . esc_html( Open_Calendar_Event::month_name( (int) $next->format( 'n' ) ) ) . ' <span aria-hidden="true">›</span></a>';
		$h .= '</nav>';

		// Grid (desktop).
		$weekdays = Open_Calendar_Event::weekday_names();
		$columns  = array_keys( $weekdays ); // PHP "w" values in display order.
		/* translators: %s: month and year */
		$h .= '<table class="opencal-grid"><caption class="screen-reader-text">' . esc_html( sprintf( __( 'Events in %s', 'open-calendar' ), $label ) ) . '</caption><thead><tr>';
		foreach ( $weekdays as $wd ) {
			$h .= '<th scope="col"><abbr title="' . esc_attr( $wd[1] ) . '">' . esc_html( $wd[0] ) . '</abbr></th>';
		}
		$h   .= '</tr></thead><tbody><tr>';
		$lead = (int) array_search( (int) $first->format( 'w' ), $columns, true );
		$days = (int) $first->format( 't' );
		$h   .= str_repeat( '<td class="opencal-grid__pad"></td>', $lead );
		$col  = $lead;
		for ( $day = 1; $day <= $days; $day++ ) {
			if ( 7 === $col ) {
				$h  .= '</tr><tr>';
				$col = 0;
			}
			$date    = $first->setDate( (int) $first->format( 'Y' ), (int) $first->format( 'n' ), $day );
			$classes = array( 'opencal-grid__day' );
			if ( $date->format( 'Y-m-d' ) === $today ) {
				$classes[] = 'is-today';
			}
			if ( ! empty( $by_day[ $day ] ) ) {
				$classes[] = 'has-events';
			}
			$h .= '<td class="' . esc_attr( implode( ' ', $classes ) ) . '"' . ( $date->format( 'Y-m-d' ) === $today ? ' aria-current="date"' : '' ) . '>';
			$h .= '<span class="opencal-grid__num">' . $day . '</span>';
			if ( ! empty( $by_day[ $day ] ) ) {
				$h .= '<ul class="opencal-grid__events">';
				foreach ( $by_day[ $day ] as $e ) {
					$time = ( $e['has_time'] && $e['start']->format( 'Y-m-d' ) === $date->format( 'Y-m-d' ) ) ? '<span class="opencal-grid__time">' . esc_html( Open_Calendar_Event::format_clock( $e['start'] ) ) . '</span> ' : '';
					$h   .= '<li><a href="' . esc_url( get_permalink( $e['post'] ) ) . '">' . $time . esc_html( get_the_title( $e['post'] ) ) . '</a></li>';
				}
				$h .= '</ul>';
			}
			$h .= '</td>';
			++$col;
		}
		$h .= str_repeat( '<td class="opencal-grid__pad"></td>', 7 - $col ) . '</tr></tbody></table>';

		// Same month as list (mobile).
		$h .= '<div class="opencal-month-list">';
		$h .= self::list_html(
			$events,
			/* translators: %s: month and year */
			sprintf( __( 'No events in %s.', 'open-calendar' ), $label )
		);
		$h .= '</div>';

		$h .= '<section class="opencal-upcoming"><h2 class="opencal-heading">' . esc_html__( 'Upcoming events', 'open-calendar' ) . '</h2>';
		$h .= self::list_html( Open_Calendar_Event::upcoming( max( 1, min( 100, absint( $atts['limit'] ) ) ), $category ), __( 'No upcoming events at the moment.', 'open-calendar' ) );
		$h .= '</section>';

		$feed   = Open_Calendar_ICal::feed_url( $category );
		$webcal = preg_replace( '#^https?://#', 'webcal://', $feed );
		$h     .= '<p class="opencal-subscribe">' . esc_html__( 'Subscribe to the calendar:', 'open-calendar' ) . ' ';
		$h     .= '<a class="opencal-button" href="' . esc_url( $webcal, array( 'webcal' ) ) . '">' . esc_html__( 'Apple / Outlook', 'open-calendar' ) . '</a> ';
		$h     .= '<a class="opencal-button" href="' . esc_url( 'https://calendar.google.com/calendar/r?cid=' . rawurlencode( $webcal ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Google Calendar', 'open-calendar' ) . '</a> ';
		$h     .= '<span class="opencal-subscribe__url">' . esc_html__( 'or copy the address:', 'open-calendar' ) . ' <code>' . esc_html( $feed ) . '</code></span></p>';
		return $h . '</div>';
	}

	/* ------------------------------------------------------------------ */

	/**
	 * Google Calendar "add event" URL.
	 *
	 * @param array   $e    Event.
	 * @param WP_Post $post Post.
	 */
	public static function google_url( array $e, WP_Post $post ) {
		if ( $e['all_day'] ) {
			$dates = $e['start']->format( 'Ymd' ) . '/' . Open_Calendar_Event::last_day( $e )->modify( '+1 day' )->format( 'Ymd' );
		} else {
			$end   = ( $e['end'] && $e['has_end_time'] ) ? $e['end'] : $e['start']->modify( '+1 hour' );
			$dates = $e['start']->format( 'Ymd\THis' ) . '/' . $end->format( 'Ymd\THis' );
		}
		$details = trim( Open_Calendar_Event::summary( $post ) . ' ' . get_permalink( $post ) );
		return add_query_arg(
			array_map(
				'rawurlencode',
				array(
					'action'   => 'TEMPLATE',
					'text'     => wp_strip_all_tags( get_the_title( $post ) ),
					'dates'    => $dates,
					'ctz'      => Open_Calendar_Event::tz()->getName(),
					'details'  => $details,
					'location' => $e['location'],
				)
			),
			'https://calendar.google.com/calendar/render'
		);
	}

	/**
	 * Append the event box to single event posts.
	 *
	 * @param string $content Content.
	 */
	public static function append_box( $content ) {
		static $busy = false;
		if ( $busy || ! is_singular( 'post' ) || ! in_the_loop() || ! is_main_query() || get_the_ID() !== get_queried_object_id() ) {
			return $content;
		}
		$post = get_post();
		$e    = Open_Calendar_Event::get( $post );
		if ( ! $e ) {
			return $content;
		}
		$busy  = true;
		self::enqueue();
		$group = self::group_text( $post->ID );
		$h     = '<aside class="opencal opencal-box" aria-label="' . esc_attr__( 'Event', 'open-calendar' ) . '">';
		$h    .= self::badge( $e );
		$h    .= '<div class="opencal-box__body"><dl class="opencal-box__facts">';
		$h    .= '<dt>' . esc_html__( 'When', 'open-calendar' ) . '</dt><dd>' . esc_html( Open_Calendar_Event::format_range( $e ) ) . '</dd>';
		if ( $e['location'] ) {
			$h .= '<dt>' . esc_html__( 'Where', 'open-calendar' ) . '</dt><dd>' . esc_html( $e['location'] ) . '</dd>';
		}
		if ( $group ) {
			$h .= '<dt>' . esc_html__( 'Group', 'open-calendar' ) . '</dt><dd>' . esc_html( $group ) . '</dd>';
		}
		$h .= '</dl><p class="opencal-box__actions">';
		if ( $e['signup_url'] && self::last_day_not_past( $e ) ) {
			$h .= '<a class="opencal-button opencal-button--primary" href="' . esc_url( $e['signup_url'] ) . '" rel="noopener">' . esc_html__( 'Register now', 'open-calendar' ) . '</a> ';
		}
		$h .= '<a class="opencal-button" href="' . esc_url( Open_Calendar_ICal::event_url( $post->ID ) ) . '" download>' . esc_html__( 'Add to calendar (.ics)', 'open-calendar' ) . '</a> ';
		$h .= '<a class="opencal-button" href="' . esc_url( self::google_url( $e, $post ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Google Calendar', 'open-calendar' ) . '</a>';
		$h .= '</p></div></aside>';
		$busy = false;
		return $content . $h;
	}

	/** @param array $e Event. */
	private static function last_day_not_past( array $e ) {
		return Open_Calendar_Event::last_day( $e )->format( 'Y-m-d' ) >= Open_Calendar_Event::now()->format( 'Y-m-d' );
	}

	/**
	 * Schema.org Event JSON-LD.
	 */
	public static function json_ld() {
		if ( ! is_singular( 'post' ) ) {
			return;
		}
		$post = get_queried_object();
		$e    = $post instanceof WP_Post ? Open_Calendar_Event::get( $post ) : null;
		if ( ! $e ) {
			return;
		}
		$fmt  = static fn( DateTimeInterface $d ) => $e['all_day'] ? $d->format( 'Y-m-d' ) : $d->format( 'c' );
		$data = array(
			'@context'            => 'https://schema.org',
			'@type'               => 'Event',
			'name'                => wp_strip_all_tags( get_the_title( $post ) ),
			'startDate'           => $fmt( $e['start'] ),
			'eventStatus'         => 'https://schema.org/EventScheduled',
			'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode',
			'url'                 => get_permalink( $post ),
			'organizer'           => array(
				'@type' => 'Organization',
				'name'  => Open_Calendar_Settings::get( 'organizer_name' ),
				'url'   => home_url( '/' ),
			),
		);
		if ( $e['end'] ) {
			$data['endDate'] = $e['all_day'] ? Open_Calendar_Event::last_day( $e )->format( 'Y-m-d' ) : $fmt( $e['end'] );
		}
		$desc = Open_Calendar_Event::summary( $post, 50 );
		if ( $desc ) {
			$data['description'] = $desc;
		}
		if ( has_post_thumbnail( $post ) ) {
			$data['image'] = array( get_the_post_thumbnail_url( $post, 'full' ) );
		}
		if ( $e['location'] ) {
			$data['location'] = array(
				'@type'   => 'Place',
				'name'    => $e['location'],
				'address' => $e['location'],
			);
		}
		if ( $e['signup_url'] ) {
			$data['offers'] = array(
				'@type' => 'Offer',
				'url'   => $e['signup_url'],
			);
		}
		$data = apply_filters( 'opencal_json_ld', $data, $post, $e );
		echo '<script type="application/ld+json">' . wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG ) . "</script>\n";
	}
}
