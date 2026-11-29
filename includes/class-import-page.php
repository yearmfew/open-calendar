<?php
/**
 * Tools > Calendar Import (same import as `wp open-calendar migrate-tribe`, for sites without WP-CLI)
 * and the timezone hint after activation.
 *
 * @package Open_Calendar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Import admin page.
 */
class Open_Calendar_Import_Page {

	const SLUG   = 'open-calendar-import';
	const ACTION = 'opencal_import';
	const NOTICE = 'opencal_timezone_notice';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_notices', array( __CLASS__, 'timezone_notice' ) );
		add_action( 'admin_post_opencal_dismiss_tz', array( __CLASS__, 'dismiss_timezone_notice' ) );
	}

	/** Activation: never touch timezone settings, only remember to show a hint. */
	public static function on_activate() {
		if ( '' === (string) get_option( 'timezone_string' ) ) {
			update_option( self::NOTICE, 1, false );
		}
	}

	public static function menu() {
		add_management_page(
			__( 'Calendar Import', 'open-calendar' ),
			__( 'Calendar Import', 'open-calendar' ),
			'manage_options',
			self::SLUG,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Hint when the WordPress timezone is a UTC offset instead of a city.
	 */
	public static function timezone_notice() {
		if ( ! current_user_can( 'manage_options' ) || ! get_option( self::NOTICE ) ) {
			return;
		}
		if ( '' !== (string) get_option( 'timezone_string' ) ) {
			delete_option( self::NOTICE );
			return;
		}
		$dismiss = wp_nonce_url( admin_url( 'admin-post.php?action=opencal_dismiss_tz' ), 'opencal_dismiss_tz' );
		echo '<div class="notice notice-info"><p>';
		printf(
			/* translators: %s: timezone used by the calendar */
			esc_html__( 'Calendar: WordPress has no city timezone set, so daylight saving time cannot be handled. Please choose your city under Settings > General > Timezone. Until then the calendar uses %s.', 'open-calendar' ),
			'<strong>' . esc_html( Open_Calendar_Event::tz()->getName() ) . '</strong>'
		);
		echo ' <a href="' . esc_url( admin_url( 'options-general.php#timezone_string' ) ) . '">' . esc_html__( 'Go to setting', 'open-calendar' ) . '</a>';
		echo ' · <a href="' . esc_url( $dismiss ) . '">' . esc_html__( 'Dismiss', 'open-calendar' ) . '</a>';
		echo '</p></div>';
	}

	public static function dismiss_timezone_notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'open-calendar' ), 403 );
		}
		check_admin_referer( 'opencal_dismiss_tz' );
		delete_option( self::NOTICE );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}

	/**
	 * Labels for row states.
	 *
	 * @param string $state State.
	 */
	private static function state_label( $state ) {
		$map = array(
			'new'     => __( 'Will be created', 'open-calendar' ),
			'created' => __( 'Created (draft)', 'open-calendar' ),
			'exists'  => __( 'Already imported', 'open-calendar' ),
			'error'   => __( 'Error', 'open-calendar' ),
		);
		return $map[ $state ] ?? $state;
	}

	/**
	 * Page output. GET = preview (dry run), POST with nonce = import.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'open-calendar' ), 403 );
		}
		$do_import = isset( $_POST['opencal_do_import'] ); // phpcs:ignore WordPress.Security.NonceVerification -- verified next line.
		if ( $do_import ) {
			check_admin_referer( self::ACTION );
		}
		$res = Open_Calendar_Migrator::run( ! $do_import );

		echo '<div class="wrap"><h1>' . esc_html__( 'Calendar Import', 'open-calendar' ) . '</h1>';
		echo '<p>' . esc_html__( 'Copies events from the plugin “The Events Calendar” into draft posts. The original entries stay unchanged. Running it again creates no duplicates.', 'open-calendar' ) . '</p>';

		if ( ! $res['rows'] ) {
			echo '<div class="notice notice-info inline"><p>' . esc_html__( 'No events from The Events Calendar found.', 'open-calendar' ) . '</p></div></div>';
			return;
		}

		if ( $do_import ) {
			$msg = sprintf(
				/* translators: 1: created, 2: skipped, 3: errors */
				__( 'Done: %1$d created, %2$d skipped, %3$d errors. The new posts are drafts: please review them before publishing.', 'open-calendar' ),
				$res['created'],
				$res['skipped'],
				$res['errors']
			);
			echo '<div class="notice ' . ( $res['errors'] ? 'notice-warning' : 'notice-success' ) . ' inline"><p>' . esc_html( $msg ) . '</p></div>';
		} else {
			$cat = $res['category'];
			$msg = $cat['id']
				/* translators: %s: category name */
				? sprintf( __( 'Preview. New posts are created as drafts in the category “%s”.', 'open-calendar' ), $cat['name'] )
				/* translators: %s: category name */
				: sprintf( __( 'Preview. New posts are created as drafts in the category “%s” (will be created).', 'open-calendar' ), $cat['name'] );
			echo '<p><strong>' . esc_html( $msg ) . '</strong></p>';
		}

		echo '<table class="widefat striped opencal-import-table"><thead><tr>';
		foreach ( array( __( 'Source event', 'open-calendar' ), __( 'Title', 'open-calendar' ), __( 'When', 'open-calendar' ), __( 'Location', 'open-calendar' ), __( 'Image', 'open-calendar' ), __( 'Status', 'open-calendar' ), __( 'Note', 'open-calendar' ) ) as $th ) {
			echo '<th scope="col">' . esc_html( $th ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $res['rows'] as $r ) {
			$hint = $r['message'];
			if ( $r['twin'] ) {
				/* translators: %d: post ID */
				$hint = trim( $hint . ' ' . sprintf( __( 'A post with the same title already exists (ID %d).', 'open-calendar' ), $r['twin'] ) );
			}
			$status = esc_html( self::state_label( $r['state'] ) );
			if ( $r['post_id'] ) {
				$link = get_edit_post_link( $r['post_id'] );
				/* translators: %d: post ID */
				$status .= $link ? ' <a href="' . esc_url( $link ) . '">' . esc_html( sprintf( __( 'Post %d', 'open-calendar' ), $r['post_id'] ) ) . '</a>' : '';
			}
			echo '<tr>';
			echo '<td>#' . (int) $r['source_id'] . '</td>';
			echo '<td>' . esc_html( $r['title'] ) . '</td>';
			echo '<td>' . esc_html( $r['when'] ) . '</td>';
			echo '<td>' . esc_html( $r['location'] ? $r['location'] : '—' ) . '</td>';
			echo '<td>' . ( $r['thumb'] ? wp_get_attachment_image( $r['thumb'], array( 48, 48 ) ) : '—' ) . '</td>';
			echo '<td>' . $status . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above.
			echo '<td>' . esc_html( $hint ) . '</td>';
			echo '</tr>';
		}
		echo '</tbody></table>';

		$pending = count( array_filter( $res['rows'], static fn( $r ) => 'new' === $r['state'] ) );
		if ( ! $do_import && $pending ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'tools.php?page=' . self::SLUG ) ) . '" style="margin-top:1em">';
			wp_nonce_field( self::ACTION );
			echo '<input type="hidden" name="opencal_do_import" value="1">';
			/* translators: %d: number of events */
			submit_button( sprintf( _n( 'Import (%d event)', 'Import (%d events)', $pending, 'open-calendar' ), $pending ), 'primary', 'submit', false );
			echo '</form>';
		} elseif ( ! $do_import ) {
			echo '<p>' . esc_html__( 'All events have already been imported.', 'open-calendar' ) . '</p>';
		}
		echo '</div>';
	}
}
