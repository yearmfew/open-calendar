<?php
/**
 * Plugin Name:       Open Calendar
 * Plugin URI:        https://github.com/yearmfew/open-calendar
 * Description:       Events as normal posts: an event box in the editor, a month calendar and an event list via shortcode, an iCal feed to subscribe to, add-to-calendar buttons and Schema.org Event data.
 * Version:           1.1.0
 * Requires at least: 6.4
 * Requires PHP:      8.0
 * Author:            Birol Yilmaz
 * Author URI:        https://github.com/yearmfew
 * License:           MIT
 * License URI:       https://opensource.org/licenses/MIT
 * Text Domain:       open-calendar
 * Domain Path:       /languages
 *
 * @package Open_Calendar
 */

defined( 'ABSPATH' ) || exit;

define( 'OPENCAL_VERSION', '1.1.0' );
define( 'OPENCAL_FILE', __FILE__ );
define( 'OPENCAL_DIR', plugin_dir_path( __FILE__ ) );
define( 'OPENCAL_URL', plugin_dir_url( __FILE__ ) );

require_once OPENCAL_DIR . 'includes/class-settings.php';
require_once OPENCAL_DIR . 'includes/class-event.php';
require_once OPENCAL_DIR . 'includes/class-upgrade.php';
require_once OPENCAL_DIR . 'includes/class-admin.php';
require_once OPENCAL_DIR . 'includes/class-frontend.php';
require_once OPENCAL_DIR . 'includes/class-ical.php';
require_once OPENCAL_DIR . 'includes/class-migrator.php';
require_once OPENCAL_DIR . 'includes/class-import-page.php';

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once OPENCAL_DIR . 'includes/class-cli.php';
	WP_CLI::add_command( 'open-calendar', 'Open_Calendar_CLI' );
}

add_action(
	'init',
	static function () {
		load_plugin_textdomain( 'open-calendar', false, dirname( plugin_basename( OPENCAL_FILE ) ) . '/languages' );
	},
	0
);

add_action( 'init', array( 'Open_Calendar_Upgrade', 'maybe_upgrade' ), 1 );
add_action( 'init', array( 'Open_Calendar_Event', 'register_meta' ) );
add_action( 'init', array( 'Open_Calendar_ICal', 'register_rewrite' ) );
add_action( 'init', array( 'Open_Calendar_Upgrade', 'maybe_flush_rewrite' ), 99 );
Open_Calendar_Settings::init();
Open_Calendar_Admin::init();
Open_Calendar_Import_Page::init();
Open_Calendar_Frontend::init();
Open_Calendar_ICal::init();

register_activation_hook(
	__FILE__,
	static function () {
		Open_Calendar_Upgrade::maybe_upgrade();
		Open_Calendar_ICal::register_rewrite();
		flush_rewrite_rules( false );
		delete_option( Open_Calendar_Upgrade::FLUSH_OPTION );
		Open_Calendar_Import_Page::on_activate();
	}
);

register_deactivation_hook(
	__FILE__,
	static function () {
		flush_rewrite_rules( false );
	}
);
