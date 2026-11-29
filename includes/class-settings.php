<?php
/**
 * Options with generic defaults (Settings > Calendar).
 *
 * @package Open_Calendar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Options page and accessors. Option name: opencal_settings (array).
 */
class Open_Calendar_Settings {

	const OPTION = 'opencal_settings';
	const PAGE   = 'open-calendar';

	/** @return array<string,string> */
	public static function defaults() {
		$hidden  = array( 'events' );
		$default = get_term( (int) get_option( 'default_category' ), 'category' );
		if ( $default instanceof WP_Term ) {
			$hidden[] = $default->slug;
		}
		$hidden[] = 'uncategorized';
		return array(
			'timezone'       => wp_timezone_string(),
			'event_category' => 'events',
			'hidden_groups'  => implode( ',', array_unique( $hidden ) ),
			'feed_slug'      => 'calendar',
			'calendar_name'  => '',
			'organizer_name' => '',
			// Internal: prefix of iCal UIDs (kept stable on upgraded installs so subscribers see no duplicates).
			'uid_prefix'     => 'opencal',
		);
	}

	/**
	 * Get one option value (falls back to default).
	 *
	 * @param string $key Key.
	 * @return string
	 */
	public static function get( $key ) {
		$opts = get_option( self::OPTION, array() );
		$def  = self::defaults();
		$val  = is_array( $opts ) && isset( $opts[ $key ] ) && '' !== $opts[ $key ] ? (string) $opts[ $key ] : ( $def[ $key ] ?? '' );
		if ( in_array( $key, array( 'calendar_name', 'organizer_name' ), true ) && '' === $val ) {
			$val = (string) get_bloginfo( 'name' );
		}
		return $val;
	}

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'update_option_' . self::OPTION, array( __CLASS__, 'after_update' ), 10, 2 );
	}

	public static function menu() {
		add_options_page(
			__( 'Calendar', 'open-calendar' ),
			__( 'Calendar', 'open-calendar' ),
			'manage_options',
			self::PAGE,
			array( __CLASS__, 'render' )
		);
	}

	public static function register() {
		register_setting(
			self::PAGE,
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => array(),
			)
		);
	}

	/**
	 * Sanitise a feed slug: "Calendar.ics" => "calendar".
	 *
	 * @param mixed $slug Raw.
	 * @return string
	 */
	public static function sanitize_feed_slug( $slug ) {
		$slug = sanitize_title( preg_replace( '/\.ics$/i', '', trim( (string) $slug ) ) );
		return $slug ? $slug : 'calendar';
	}

	/**
	 * @param mixed $in Raw input.
	 * @return array
	 */
	public static function sanitize( $in ) {
		$in  = is_array( $in ) ? $in : array();
		$old = get_option( self::OPTION, array() );
		$out = array();
		// Keep internal keys that are not part of the form.
		if ( is_array( $old ) && isset( $old['uid_prefix'] ) ) {
			$out['uid_prefix'] = sanitize_key( $old['uid_prefix'] );
		}
		if ( isset( $in['uid_prefix'] ) ) {
			$out['uid_prefix'] = sanitize_key( $in['uid_prefix'] );
		}
		$tz = isset( $in['timezone'] ) ? sanitize_text_field( $in['timezone'] ) : '';
		if ( '' !== $tz && in_array( $tz, timezone_identifiers_list(), true ) ) {
			$out['timezone'] = $tz;
		}
		if ( isset( $in['event_category'] ) ) {
			$out['event_category'] = sanitize_title( $in['event_category'] );
		}
		if ( isset( $in['hidden_groups'] ) ) {
			$out['hidden_groups'] = implode( ',', array_filter( array_map( 'sanitize_title', explode( ',', (string) $in['hidden_groups'] ) ) ) );
		}
		if ( isset( $in['feed_slug'] ) ) {
			$out['feed_slug'] = self::sanitize_feed_slug( $in['feed_slug'] );
		}
		foreach ( array( 'calendar_name', 'organizer_name' ) as $k ) {
			if ( isset( $in[ $k ] ) ) {
				$out[ $k ] = sanitize_text_field( $in[ $k ] );
			}
		}
		return $out;
	}

	/**
	 * Feed slug changed => rebuild rewrite rules.
	 *
	 * @param mixed $old Old.
	 * @param mixed $new New.
	 */
	public static function after_update( $old, $new ) {
		if ( ( $old['feed_slug'] ?? '' ) !== ( $new['feed_slug'] ?? '' ) ) {
			Open_Calendar_ICal::register_rewrite();
			flush_rewrite_rules( false );
		}
	}

	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$fields = array(
			'timezone'       => array( __( 'Timezone', 'open-calendar' ), __( 'For example Europe/Berlin. All event times are in this timezone. Empty = WordPress timezone.', 'open-calendar' ) ),
			'event_category' => array( __( 'Category for imported events (slug)', 'open-calendar' ), __( 'Used when importing events from The Events Calendar. Created if it does not exist.', 'open-calendar' ) ),
			'hidden_groups'  => array( __( 'Categories not shown as group (slugs, comma separated)', 'open-calendar' ), __( 'These categories are not shown as the group of an event.', 'open-calendar' ) ),
			'feed_slug'      => array( __( 'Calendar feed address', 'open-calendar' ), __( 'Results in /<address>.ics', 'open-calendar' ) ),
			'calendar_name'  => array( __( 'Calendar name', 'open-calendar' ), __( 'Empty = site title.', 'open-calendar' ) ),
			'organizer_name' => array( __( 'Organizer', 'open-calendar' ), __( 'For search engines (Schema.org). Empty = site title.', 'open-calendar' ) ),
		);
		$opts   = get_option( self::OPTION, array() );
		echo '<div class="wrap"><h1>' . esc_html__( 'Calendar', 'open-calendar' ) . '</h1>';
		echo '<p>' . esc_html__( 'Shortcodes: [open_calendar] shows the month calendar, [open_calendar_events limit="5" category="slug"] a list of upcoming events.', 'open-calendar' ) . '</p>';
		echo '<p>' . esc_html__( 'Calendar feed to subscribe to:', 'open-calendar' ) . ' <code>' . esc_html( Open_Calendar_ICal::feed_url() ) . '</code></p>';
		echo '<form method="post" action="options.php">';
		settings_fields( self::PAGE );
		echo '<table class="form-table" role="presentation">';
		foreach ( $fields as $key => $label ) {
			$id  = 'opencal-' . $key;
			$val = is_array( $opts ) && isset( $opts[ $key ] ) ? $opts[ $key ] : '';
			printf(
				'<tr><th scope="row"><label for="%1$s">%2$s</label></th><td><input type="text" class="regular-text" id="%1$s" name="%3$s[%4$s]" value="%5$s" placeholder="%6$s"><p class="description">%7$s</p></td></tr>',
				esc_attr( $id ),
				esc_html( $label[0] ),
				esc_attr( self::OPTION ),
				esc_attr( $key ),
				esc_attr( $val ),
				esc_attr( self::defaults()[ $key ] ),
				esc_html( $label[1] )
			);
		}
		echo '</table>';
		submit_button();
		echo '</form></div>';
	}
}
