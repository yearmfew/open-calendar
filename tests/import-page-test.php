<?php
/**
 * Test: Tools > Calendar Import + timezone notice. Self-contained: runs inside a DB transaction and
 * rolls back; creates tribe_events fixtures when the site has none. Run: wp eval-file tests/import-page-test.php
 *
 * @package Open_Calendar
 */

global $wpdb;
$fail = 0;
$t    = function ( $name, $cond ) use ( &$fail ) {
	echo ( $cond ? 'PASS ' : 'FAIL ' ) . $name . "\n";
	if ( ! $cond ) {
		$fail++;
	}
};
add_filter( 'wp_die_handler', static fn() => static function ( $msg ) { throw new RuntimeException( is_string( $msg ) ? $msg : 'die' ); } );
$render = static function () {
	ob_start();
	try {
		Open_Calendar_Import_Page::render();
	} catch ( RuntimeException $e ) {
		ob_end_clean();
		return 'DIED: ' . $e->getMessage();
	}
	return ob_get_clean();
};
$copies = static fn() => get_posts( array( 'post_type' => 'post', 'post_status' => 'any', 'meta_key' => '_opencal_migrated_from', 'fields' => 'ids', 'numberposts' => -1 ) );
$admin  = get_users( array( 'role' => 'administrator', 'number' => 1 ) )[0];

$copies_before = count( $copies() );
$tz_before     = get_option( 'timezone_string' );
$off_before    = get_option( 'gmt_offset' );

// Run in English so the string checks are stable on any site language.
switch_to_locale( 'en_US' );
$wpdb->query( 'START TRANSACTION' );
try {
	wp_set_current_user( $admin->ID );
	$t( 'menu registered under Tools', (bool) ( function () { global $submenu; set_current_screen( 'dashboard' ); do_action( 'admin_menu' ); foreach ( $submenu['tools.php'] ?? array() as $i ) { if ( 'open-calendar-import' === $i[2] ) { return 'manage_options' === $i[1]; } } return false; } )() );

	// Fresh state: remove earlier copies inside the transaction.
	foreach ( $copies() as $id ) {
		wp_delete_post( $id, true );
	}
	if ( 0 === Open_Calendar_Migrator::source_count() ) {
		foreach ( array( array( 'Summer camp', '2031-07-01 00:00:00', '2031-07-05 23:59:59', 'yes' ), array( 'Workshop', '2031-08-02 10:00:00', '2031-08-02 12:00:00', '' ) ) as $f ) {
			$src = wp_insert_post( array( 'post_type' => 'tribe_events', 'post_status' => 'publish', 'post_title' => $f[0], 'post_content' => '<!-- wp:tribe/event-datetime /-->Text' ) );
			update_post_meta( $src, '_EventStartDate', $f[1] );
			update_post_meta( $src, '_EventEndDate', $f[2] );
			update_post_meta( $src, '_EventAllDay', $f[3] );
		}
	}
	$src = Open_Calendar_Migrator::source_count();
	$t( "source rows: $src", $src > 0 );

	$_POST = array();
	$h     = $render();
	$t( 'preview table rendered', str_contains( $h, 'opencal-import-table' ) && $src === substr_count( $h, 'Will be created' ) );
	$t( 'button + nonce present', str_contains( $h, 'Import (' . $src ) && str_contains( $h, 'name="_wpnonce"' ) );
	$t( 'preview created nothing', 0 === count( $copies() ) );

	$_POST = $_REQUEST = array( 'opencal_do_import' => '1', '_wpnonce' => 'wrong' );
	$h     = $render();
	$t( 'bad nonce rejected', str_starts_with( $h, 'DIED' ) );

	$_POST = $_REQUEST = array( 'opencal_do_import' => '1', '_wpnonce' => wp_create_nonce( 'opencal_import' ) );
	$h     = $render();
	$new   = $copies();
	$t( 'import created ' . count( $new ), $src === count( $new ) && str_contains( $h, 'Done: ' . $src . ' created' ) );
	$t( 'all drafts in category', array( 'draft' ) === array_values( array_unique( array_map( 'get_post_status', $new ) ) ) && ! array_filter( $new, static fn( $id ) => ! has_category( Open_Calendar_Settings::get( 'event_category' ), $id ) ) );
	$t( 'meta + sort keys', ! array_filter( $new, static fn( $id ) => ! get_post_meta( $id, '_opencal_start_sort', true ) ) );
	$t( 'tribe blocks removed', ! array_filter( $new, static fn( $id ) => str_contains( get_post_field( 'post_content', $id ), 'wp:tribe/' ) ) );

	$h = $render(); // Again with nonce: idempotent.
	$t( 'second import creates nothing', str_contains( $h, 'Done: 0 created, ' . $src . ' skipped' ) );
	$_POST = $_REQUEST = array();
	$h     = $render();
	$t( 'preview after import: all exist, no button', $src === substr_count( $h, 'Already imported' ) && ! str_contains( $h, 'opencal_do_import' ) );

	$editor = wp_insert_user( array( 'user_login' => 'opencal_ed_' . wp_rand(), 'user_pass' => wp_generate_password(), 'role' => 'editor' ) );
	wp_set_current_user( $editor );
	$t( 'editor gets no access', str_starts_with( $render(), 'DIED' ) );
	wp_set_current_user( $admin->ID );

	// Timezone: activation must not change it, only flag a notice.
	update_option( 'timezone_string', '' );
	delete_option( 'opencal_timezone_notice' );
	Open_Calendar_Import_Page::on_activate();
	$t( 'activation keeps timezone', '' === get_option( 'timezone_string' ) && $off_before === get_option( 'gmt_offset' ) && get_option( 'opencal_timezone_notice' ) );
	ob_start();
	Open_Calendar_Import_Page::timezone_notice();
	$n = ob_get_clean();
	$t( 'notice links to the timezone setting', str_contains( $n, 'options-general.php' ) && str_contains( $n, 'opencal_dismiss_tz' ) );
	update_option( 'timezone_string', 'Europe/Berlin' );
	ob_start();
	Open_Calendar_Import_Page::timezone_notice();
	$t( 'notice gone once a city is set', '' === ob_get_clean() && ! get_option( 'opencal_timezone_notice' ) );
} finally {
	$wpdb->query( 'ROLLBACK' );
	wp_cache_flush();
	restore_previous_locale();
}
$t( 'rollback restored state', $copies_before === count( $copies() ) && $tz_before === get_option( 'timezone_string' ) );
echo $fail ? "FAILURES: $fail\n" : "ALL PASS\n";
