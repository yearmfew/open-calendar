<?php
/**
 * Editor box "Event" (classic meta box; shown in the block editor sidebar too), save, list column.
 *
 * @package Open_Calendar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin UI.
 */
class Open_Calendar_Admin {

	const NONCE = 'opencal_event_nonce';
	const FIELD = 'opencal';

	public static function init() {
		add_action( 'add_meta_boxes_post', array( __CLASS__, 'add_box' ) );
		add_action( 'save_post_post', array( __CLASS__, 'save' ), 10, 2 );
		add_filter( 'manage_post_posts_columns', array( __CLASS__, 'column' ) );
		add_action( 'manage_post_posts_custom_column', array( __CLASS__, 'column_value' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	public static function add_box() {
		add_meta_box( 'opencal-event', __( 'Event', 'open-calendar' ), array( __CLASS__, 'render' ), 'post', 'side', 'high' );
	}

	/** @param string $hook Admin page. */
	public static function assets( $hook ) {
		if ( in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			wp_enqueue_style( 'open-calendar-admin', OPENCAL_URL . 'assets/admin.css', array(), OPENCAL_VERSION );
		}
	}

	/**
	 * Transient key for a save notice.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function notice_key( $post_id ) {
		return 'opencal_notice_' . get_current_user_id() . '_' . (int) $post_id;
	}

	/** @param WP_Post $post Post. */
	public static function render( $post ) {
		wp_nonce_field( 'opencal_save_' . $post->ID, self::NONCE );
		$v = static fn( $k ) => (string) get_post_meta( $post->ID, $k, true );
		$E = 'Open_Calendar_Event';
		$n = self::FIELD;

		$notice = get_transient( self::notice_key( $post->ID ) );
		if ( $notice ) {
			delete_transient( self::notice_key( $post->ID ) );
			echo '<p class="opencal-admin-error" role="alert">' . esc_html( $notice ) . '</p>';
		}
		?>
		<div class="opencal-admin">
			<p><label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[is_event]" value="1" <?php checked( (bool) get_post_meta( $post->ID, $E::META_IS_EVENT, true ) ); ?>> <strong><?php esc_html_e( 'This post is an event', 'open-calendar' ); ?></strong></label></p>
			<p><label for="opencal-start-date"><?php esc_html_e( 'Date', 'open-calendar' ); ?></label><br>
				<input type="date" id="opencal-start-date" name="<?php echo esc_attr( $n ); ?>[start_date]" value="<?php echo esc_attr( $v( $E::META_START_DATE ) ); ?>"></p>
			<p><label for="opencal-start-time"><?php esc_html_e( 'Start time (optional)', 'open-calendar' ); ?></label><br>
				<input type="time" id="opencal-start-time" name="<?php echo esc_attr( $n ); ?>[start_time]" value="<?php echo esc_attr( $v( $E::META_START_TIME ) ); ?>"></p>
			<p><label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[all_day]" value="1" <?php checked( (bool) get_post_meta( $post->ID, $E::META_ALL_DAY, true ) ); ?>> <?php esc_html_e( 'All day', 'open-calendar' ); ?></label></p>
			<fieldset><legend><?php esc_html_e( 'End (optional)', 'open-calendar' ); ?></legend>
				<label class="screen-reader-text" for="opencal-end-date"><?php esc_html_e( 'End date', 'open-calendar' ); ?></label>
				<input type="date" id="opencal-end-date" name="<?php echo esc_attr( $n ); ?>[end_date]" value="<?php echo esc_attr( $v( $E::META_END_DATE ) ); ?>">
				<label class="screen-reader-text" for="opencal-end-time"><?php esc_html_e( 'End time', 'open-calendar' ); ?></label>
				<input type="time" id="opencal-end-time" name="<?php echo esc_attr( $n ); ?>[end_time]" value="<?php echo esc_attr( $v( $E::META_END_TIME ) ); ?>">
			</fieldset>
			<p><label for="opencal-location"><?php esc_html_e( 'Location', 'open-calendar' ); ?></label><br>
				<input type="text" id="opencal-location" name="<?php echo esc_attr( $n ); ?>[location]" class="widefat" maxlength="250" value="<?php echo esc_attr( $v( $E::META_LOCATION ) ); ?>" placeholder="<?php esc_attr_e( 'e.g. Community hall, 1 Main Street, Springfield', 'open-calendar' ); ?>"></p>
			<p><label for="opencal-signup"><?php esc_html_e( 'Registration link (optional)', 'open-calendar' ); ?></label><br>
				<input type="url" id="opencal-signup" name="<?php echo esc_attr( $n ); ?>[signup_url]" class="widefat" value="<?php echo esc_attr( $v( $E::META_SIGNUP_URL ) ); ?>" placeholder="https://"></p>
			<p class="description"><?php esc_html_e( 'The group is the category of the post.', 'open-calendar' ); ?></p>
		</div>
		<?php
	}

	/**
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post.
	 */
	public static function save( $post_id, $post ) {
		if ( ! isset( $_POST[ self::NONCE ] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST[ self::NONCE ] ) ), 'opencal_save_' . $post_id ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$E  = 'Open_Calendar_Event';
		$in = isset( $_POST[ self::FIELD ] ) && is_array( $_POST[ self::FIELD ] ) ? wp_unslash( $_POST[ self::FIELD ] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- sanitised per field below.

		$data = array(
			$E::META_IS_EVENT   => $E::sanitize_bool( $in['is_event'] ?? '' ),
			$E::META_START_DATE => $E::sanitize_date( $in['start_date'] ?? '' ),
			$E::META_START_TIME => $E::sanitize_time( $in['start_time'] ?? '' ),
			$E::META_END_DATE   => $E::sanitize_date( $in['end_date'] ?? '' ),
			$E::META_END_TIME   => $E::sanitize_time( $in['end_time'] ?? '' ),
			$E::META_ALL_DAY    => $E::sanitize_bool( $in['all_day'] ?? '' ),
			$E::META_LOCATION   => $E::sanitize_text( $in['location'] ?? '' ),
			$E::META_SIGNUP_URL => $E::sanitize_url( $in['signup_url'] ?? '' ),
		);

		$errors = array();
		if ( $data[ $E::META_IS_EVENT ] && '' === $data[ $E::META_START_DATE ] ) {
			$errors[] = __( 'Please enter a valid date, otherwise the event will not appear in the calendar.', 'open-calendar' );
		}
		if ( ! empty( $in['signup_url'] ) && '' === $data[ $E::META_SIGNUP_URL ] ) {
			$errors[] = __( 'The registration link is not a valid address and was not saved.', 'open-calendar' );
		}
		if ( $data[ $E::META_START_DATE ] && $data[ $E::META_END_DATE ] ) {
			$all_day = $data[ $E::META_ALL_DAY ] || '' === $data[ $E::META_START_TIME ];
			$start   = $data[ $E::META_START_DATE ] . ' ' . ( $all_day ? '00:00' : $data[ $E::META_START_TIME ] );
			$end     = $data[ $E::META_END_DATE ] . ' ' . ( $all_day ? '00:00' : ( $data[ $E::META_END_TIME ] ? $data[ $E::META_END_TIME ] : '23:59' ) );
			if ( $end < $start ) {
				$errors[]                  = __( 'The end is before the start. The end was removed.', 'open-calendar' );
				$data[ $E::META_END_DATE ] = '';
				$data[ $E::META_END_TIME ] = '';
			}
		}

		foreach ( $data as $key => $value ) {
			if ( '' === $value || false === $value ) {
				delete_post_meta( $post_id, $key );
			} else {
				update_post_meta( $post_id, $key, true === $value ? '1' : $value );
			}
		}
		$E::sync_sort_keys( $post_id );

		if ( $errors ) {
			set_transient( self::notice_key( $post_id ), implode( ' ', $errors ), 10 * MINUTE_IN_SECONDS );
		}
	}

	/**
	 * @param array $cols Columns.
	 * @return array
	 */
	public static function column( $cols ) {
		$new = array();
		foreach ( $cols as $k => $label ) {
			$new[ $k ] = $label;
			if ( 'title' === $k ) {
				$new['opencal_event'] = __( 'Event', 'open-calendar' );
			}
		}
		return $new;
	}

	/**
	 * @param string $col     Column.
	 * @param int    $post_id Post ID.
	 */
	public static function column_value( $col, $post_id ) {
		if ( 'opencal_event' !== $col ) {
			return;
		}
		$e = Open_Calendar_Event::get( $post_id );
		echo $e ? esc_html( Open_Calendar_Event::format_range( $e ) ) : '—';
	}
}
