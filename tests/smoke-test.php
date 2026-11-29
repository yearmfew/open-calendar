<?php
/**
 * Smoke test: meta box save (nonce + caps), validation, REST meta, shortcodes (incl. deprecated aliases),
 * iCal output, legacy upgrade and German translation. Self-contained: creates its own fixtures inside a
 * DB transaction and rolls back. Run: wp eval-file tests/smoke-test.php
 *
 * @package Open_Calendar
 */

global $wpdb;
$admin = get_users( array( 'role' => 'administrator', 'number' => 1 ) )[0];
$fail  = 0;
$t     = function ( $name, $cond ) use ( &$fail ) {
	echo ( $cond ? 'PASS ' : 'FAIL ' ) . $name . "\n";
	if ( ! $cond ) {
		$fail++;
	}
};
$events_before = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = '_opencal_is_event'" );

$wpdb->query( 'START TRANSACTION' );
try {
	// 1. No nonce => nothing saved.
	wp_set_current_user( $admin->ID );
	$id    = wp_insert_post( array( 'post_title' => 'Open Calendar test draft', 'post_status' => 'draft' ) );
	$_POST = array( 'opencal' => array( 'is_event' => '1', 'start_date' => '2031-01-10' ) );
	wp_update_post( array( 'ID' => $id, 'post_title' => 'Open Calendar test draft' ) );
	$t( 'no nonce ignored', '' === get_post_meta( $id, '_opencal_start_date', true ) );

	// 2. Valid save with nonce.
	$_POST = array(
		'opencal_event_nonce' => wp_create_nonce( 'opencal_save_' . $id ),
		'opencal'             => array( 'is_event' => '1', 'start_date' => '2031-01-10', 'start_time' => '18:00', 'end_date' => '2031-01-10', 'end_time' => '20:00', 'location' => '<b>Hall</b> 3', 'signup_url' => 'javascript:alert(1)' ),
	);
	wp_update_post( array( 'ID' => $id, 'post_title' => 'Open Calendar test draft' ) );
	$t( 'date saved', '2031-01-10' === get_post_meta( $id, '_opencal_start_date', true ) );
	$t( 'location sanitised', 'Hall 3' === get_post_meta( $id, '_opencal_location', true ) );
	$t( 'js url rejected', '' === get_post_meta( $id, '_opencal_signup_url', true ) );
	$t( 'sort keys', '2031-01-10 18:00:00' === get_post_meta( $id, '_opencal_start_sort', true ) && '2031-01-10 20:00:00' === get_post_meta( $id, '_opencal_end_sort', true ) );
	$t( 'notice set for bad url', (bool) get_transient( Open_Calendar_Admin::notice_key( $id ) ) );

	// 3. End before start => end removed.
	$_POST['opencal_event_nonce'] = wp_create_nonce( 'opencal_save_' . $id );
	$_POST['opencal']             = array( 'is_event' => '1', 'start_date' => '2031-01-10', 'start_time' => '18:00', 'end_date' => '2031-01-09', 'end_time' => '10:00', 'start_bogus' => 'x' );
	wp_update_post( array( 'ID' => $id, 'post_title' => 'Open Calendar test draft' ) );
	$t( 'end before start removed', '' === get_post_meta( $id, '_opencal_end_date', true ) );
	$t( 'invalid date rejected', '' === Open_Calendar_Event::sanitize_date( '2031-02-30' ) && '' === Open_Calendar_Event::sanitize_time( '25:00' ) );

	// 4. Subscriber cannot save.
	$sub = wp_insert_user( array( 'user_login' => 'opencal_sub_' . wp_rand(), 'user_pass' => wp_generate_password(), 'role' => 'subscriber' ) );
	wp_set_current_user( $sub );
	$_POST['opencal_event_nonce'] = wp_create_nonce( 'opencal_save_' . $id );
	$_POST['opencal']             = array( 'is_event' => '1', 'start_date' => '2030-05-05' );
	Open_Calendar_Admin::save( $id, get_post( $id ) );
	$t( 'subscriber blocked', '2031-01-10' === get_post_meta( $id, '_opencal_start_date', true ) );
	wp_set_current_user( $admin->ID );
	$_POST = array();

	// 5. REST (block editor path).
	$req = new WP_REST_Request( 'POST', '/wp/v2/posts/' . $id );
	$req->set_body_params( array( 'meta' => array( '_opencal_start_date' => '2031-03-01', '_opencal_all_day' => true ) ) );
	$res = rest_do_request( $req );
	$t( 'REST update ' . $res->get_status(), 200 === $res->get_status() && '2031-03-01' === get_post_meta( $id, '_opencal_start_date', true ) );
	$t( 'REST sort sync', '2031-03-01 00:00:00' === get_post_meta( $id, '_opencal_start_sort', true ) && '2031-03-01 23:59:59' === get_post_meta( $id, '_opencal_end_sort', true ) );
	$req = new WP_REST_Request( 'POST', '/wp/v2/posts/' . $id );
	$req->set_body_params( array( 'meta' => array( '_opencal_start_date' => 'broken' ) ) );
	rest_do_request( $req );
	$t( 'REST invalid date sanitised to empty', '' === get_post_meta( $id, '_opencal_start_date', true ) );

	// 6. Fixtures: two published events in two test categories, December 2031.
	$cat_a = wp_insert_term( 'Open Calendar Test A', 'category', array( 'slug' => 'opencal-test-a' ) )['term_id'];
	$cat_b = wp_insert_term( 'Open Calendar Test B', 'category', array( 'slug' => 'opencal-test-b' ) )['term_id'];
	$mk    = static function ( $title, $cat, array $meta ) {
		$p = wp_insert_post( array( 'post_title' => $title, 'post_status' => 'publish', 'post_category' => array( $cat ), 'post_content' => 'Fixture, text; with, commas.' ) );
		foreach ( $meta as $k => $v ) {
			update_post_meta( $p, '_opencal_' . $k, $v );
		}
		return $p;
	};
	$weekend = $mk( 'Weekend trip', $cat_a, array( 'is_event' => '1', 'start_date' => '2031-12-19', 'end_date' => '2031-12-20', 'all_day' => '1' ) );
	$reading = $mk( 'Reading afternoon', $cat_b, array( 'is_event' => '1', 'start_date' => '2031-12-05', 'start_time' => '18:00', 'end_date' => '2031-12-05', 'end_time' => '20:00', 'location' => 'Library, Main Street 1' ) );

	$h = do_shortcode( '[open_calendar_events limit="5" category="opencal-test-a,opencal-test-b"]' );
	$t( 'list has 2 events', 2 === substr_count( $h, 'class="opencal-item"' ) );
	$h = do_shortcode( '[open_calendar_events limit="5" category="opencal-test-b"]' );
	$t( 'category filter', 1 === substr_count( $h, 'class="opencal-item"' ) && str_contains( $h, 'Reading afternoon' ) );
	$t( 'deprecated [ymc_termine] alias', do_shortcode( '[ymc_termine anzahl="5" gruppe="opencal-test-b"]' ) === $h );
	$h = do_shortcode( '[open_calendar_events category="does-not-exist"]' );
	$t( 'empty message', str_contains( $h, 'opencal-empty' ) );

	$_GET['opencal_month'] = '2031-12';
	$h = do_shortcode( '[open_calendar category="opencal-test-a,opencal-test-b"]' );
	$t( 'grid 31 days', 31 === substr_count( $h, 'opencal-grid__day' ) );
	$t( 'multi-day on 19+20, single on 5', 3 === substr_count( $h, 'has-events' ) );
	$t( 'feed link in calendar', str_contains( $h, 'webcal://' ) && str_contains( $h, '.ics?category=opencal-test-a' ) );
	unset( $_GET['opencal_month'] );
	$_GET['ymc_monat'] = '2031-12';
	$t( 'deprecated [ymc_kalender] alias + ymc_monat', 3 === substr_count( do_shortcode( '[ymc_kalender gruppe="opencal-test-a,opencal-test-b"]' ), 'has-events' ) );
	$_GET = array( 'opencal_month' => '<script>' );
	$h    = do_shortcode( '[open_calendar]' );
	$t( 'bad month falls back', ! str_contains( $h, '<script>' ) );
	$_GET = array();

	// 7. iCal.
	$ics = Open_Calendar_ICal::build( Open_Calendar_Event::upcoming( 10, 'opencal-test-a,opencal-test-b' ) );
	$t( 'ics 2 events', 2 === substr_count( $ics, "BEGIN:VEVENT\r\n" ) );
	$t( 'ics all-day DTEND exclusive', str_contains( $ics, "DTSTART;VALUE=DATE:20311219\r\nDTEND;VALUE=DATE:20311221" ) );
	$t( 'ics escaping', str_contains( $ics, 'Library\\, Main Street 1' ) );
	$t( 'ics folded to 75 octets', ! array_filter( explode( "\r\n", $ics ), static fn( $l ) => strlen( $l ) > 75 ) );
	$t( 'feed slug sanitised', 'calendar' === Open_Calendar_Settings::sanitize_feed_slug( 'Calendar.ics' ) );

	// 8. Legacy upgrade (_ymc_* => _opencal_*), idempotent, never overwrites.
	$legacy = wp_insert_post( array( 'post_title' => 'Legacy event', 'post_status' => 'publish', 'post_category' => array( $cat_a ) ) );
	foreach ( array( 'is_event' => '1', 'start_date' => '2031-12-24', 'start_time' => '17:00', 'location' => 'Old hall' ) as $k => $v ) {
		add_post_meta( $legacy, '_ymc_' . $k, $v );
	}
	update_post_meta( $reading, '_ymc_location', 'must not win' );
	$r1 = Open_Calendar_Upgrade::migrate_legacy();
	$r2 = Open_Calendar_Upgrade::migrate_legacy();
	$e  = Open_Calendar_Event::get( $legacy );
	$t( 'upgrade copied meta', $r1['legacy'] && $r1['meta_copied'] >= 4 && $e && 'Old hall' === $e['location'] && '2031-12-24 17:00:00' === get_post_meta( $legacy, '_opencal_start_sort', true ) );
	$t( 'upgrade idempotent', 0 === $r2['meta_copied'] && 1 === count( get_post_meta( $legacy, '_opencal_start_date' ) ) );
	$t( 'upgrade keeps new values', 'Library, Main Street 1' === get_post_meta( $reading, '_opencal_location', true ) );
	$opt = get_option( Open_Calendar_Settings::OPTION );
	$t( 'upgrade keeps feed slug of old install', is_array( $opt ) && '' !== Open_Calendar_Settings::get( 'feed_slug' ) );

	// 9. Translation.
	$e        = Open_Calendar_Event::get( $reading );
	$switched = 'de_DE' !== determine_locale() && switch_to_locale( 'de_DE' );
	if ( 'de_DE' === determine_locale() ) {
		$s = Open_Calendar_Event::format_range( $e );
		$t( "German format: $s", str_contains( $s, '5. Dezember 2031' ) && str_contains( $s, '18:00 – 20:00 Uhr' ) );
		$t( 'German UI string', 'Nächste Termine' === __( 'Upcoming events', 'open-calendar' ) && 'Zum Kalender hinzufügen (.ics)' === __( 'Add to calendar (.ics)', 'open-calendar' ) );
	} else {
		echo "SKIP de_DE not installed\n";
	}
	if ( $switched ) {
		restore_previous_locale();
	}
	switch_to_locale( 'en_US' );
	$s = Open_Calendar_Event::format_range( $e );
	$t( "English format: $s", 'Fri, December 5, 2031, 6:00 pm – 8:00 pm' === $s );
	restore_previous_locale();
} finally {
	$wpdb->query( 'ROLLBACK' );
	wp_cache_flush();
}
$t( 'rollback restored state', $events_before === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = '_opencal_is_event'" ) && ! term_exists( 'opencal-test-a', 'category' ) );
echo $fail ? "FAILURES: $fail\n" : "ALL PASS\n";
