<?php
/**
 * Per-form settings: stored as Contact Form 7 properties (post meta `_<name>`).
 *
 * @package CF7_Coder
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CF7_Coder_Settings {

	const CLOSED_MESSAGE = 'cf7_coder_closed';
	const COUNTER_META   = '_cf7_coder_submissions';
	const BLOCKED_META   = '_cf7_coder_blocked_';
	const GLOBAL_ASSETS  = 'wpcf7_load_assets_shortcode';
	const ALL_FORMS      = 'cf7_coder_all_forms';

	/** Form options that can also be switched on for all forms: property => key in the ALL_FORMS option. */
	const ALL_FORMS_MAP = array(
		'wpcf7_disable_submit' => 'disable_submit',
		'wpcf7_honeypot'       => 'honeypot',
		'wpcf7_time_trap'      => 'time_trap',
	);

	public static function init() {
		// Registered before CF7 reads the properties from the database, so the stored values
		// are loaded, kept on REST API saves and copied on Duplicate.
		add_filter( 'wpcf7_pre_construct_contact_form_properties', array( __CLASS__, 'register_properties' ) );
		add_action( 'wpcf7_save_contact_form', array( __CLASS__, 'save' ), 10, 3 );
		add_action( 'wpcf7_after_save', array( __CLASS__, 'prepare_counter' ) );
		add_filter( 'wpcf7_messages', array( __CLASS__, 'register_messages' ) );
	}

	/**
	 * Property name => default value.
	 */
	public static function defaults() {
		return array(
			'wpcf7_test_mode'          => '',
			'wpcf7_remove_auto_tags'   => '',
			'wpcf7_redirect_enabled'   => '',
			'wpcf7_redirect_url'       => '',
			'wpcf7_redirect_acf_field' => '',
			'wpcf7_redirect_new_tab'   => '',
			'wpcf7_redirect_download'  => '',
			'wpcf7_hide_form'          => '',
			'wpcf7_remove_refill'      => '',
			'wpcf7_disable_submit'     => '',
			'wpcf7_prefill_url'        => '',
			'wpcf7_ga_event'           => '',
			'wpcf7_ga_event_name'      => '',
			'wpcf7_ga_target'          => 'auto',
			'wpcf7_scroll_to_message'  => '',
			'wpcf7_auto_hide_message'  => '',
			'wpcf7_auto_hide_timeout'  => 5,
			'wpcf7_honeypot'           => '',
			'wpcf7_time_trap'          => '',
			'wpcf7_time_trap_seconds'  => 3,
			'wpcf7_limit_count'        => 0,
			'wpcf7_schedule_start'     => '',
			'wpcf7_schedule_end'       => '',
			'wpcf7_custom_css'         => '',
		);
	}

	public static function register_properties( $properties ) {
		return (array) $properties + self::defaults();
	}

	/**
	 * Returns a setting of the form (falls back to the default value).
	 */
	public static function get( $contact_form, $name ) {
		$defaults = self::defaults();
		$default  = isset( $defaults[ $name ] ) ? $defaults[ $name ] : '';

		if ( ! $contact_form instanceof WPCF7_ContactForm ) {
			return $default;
		}

		$value = $contact_form->prop( $name );

		if ( null === $value || '' === $value ) {
			return $default;
		}

		return $value;
	}

	/**
	 * The option is on in the form itself.
	 */
	public static function is_on( $contact_form, $name ) {
		return ! empty( self::get( $contact_form, $name ) );
	}

	/**
	 * The option works for the form: it is on in the form or for all forms.
	 */
	public static function is_active( $contact_form, $name ) {
		return self::is_on_for_all( $name ) || self::is_on( $contact_form, $name );
	}

	/**
	 * Options of all forms (Contact → HTML Editor).
	 */
	public static function all_forms() {
		$defaults = array(
			'disable_submit'    => '',
			'honeypot'          => '',
			'time_trap'         => '',
			'time_trap_seconds' => 3,
		);
		$saved    = get_option( self::ALL_FORMS );

		return is_array( $saved ) ? array_merge( $defaults, array_intersect_key( $saved, $defaults ) ) : $defaults;
	}

	public static function sanitize_all_forms( $value ) {
		$value   = is_array( $value ) ? $value : array();
		$seconds = isset( $value['time_trap_seconds'] ) && is_numeric( $value['time_trap_seconds'] ) ? (int) $value['time_trap_seconds'] : 3;

		return array(
			'disable_submit'    => empty( $value['disable_submit'] ) ? '' : '1',
			'honeypot'          => empty( $value['honeypot'] ) ? '' : '1',
			'time_trap'         => empty( $value['time_trap'] ) ? '' : '1',
			'time_trap_seconds' => min( 60, max( 1, $seconds ) ),
		);
	}

	public static function is_on_for_all( $name ) {
		if ( ! isset( self::ALL_FORMS_MAP[ $name ] ) ) {
			return false;
		}

		$all = self::all_forms();

		return ! empty( $all[ self::ALL_FORMS_MAP[ $name ] ] );
	}

	/**
	 * Minimum time of the time check: the common value while the check is on for all forms.
	 */
	public static function time_trap_seconds( $contact_form ) {
		if ( self::is_on_for_all( 'wpcf7_time_trap' ) ) {
			$all = self::all_forms();

			return (int) $all['time_trap_seconds'];
		}

		return (int) self::get( $contact_form, 'wpcf7_time_trap_seconds' );
	}

	/**
	 * Saves the settings submitted from the "Extras" panel.
	 *
	 * CF7 has already verified the nonce and the capability. Since CF7 6.2 the same action
	 * also runs for the REST "dry-run" config validation and for REST API saves: those
	 * requests don't contain our fields, so the stored values are left untouched.
	 */
	public static function save( $contact_form, $args = array(), $context = 'save' ) {
		if ( 'save' !== $context || ! is_array( $args ) || empty( $args['cf7-coder-settings'] ) ) {
			return;
		}

		$checkbox = static function ( $key ) use ( $args ) {
			return ! empty( $args[ $key ] ) ? '1' : '';
		};
		$text     = static function ( $key ) use ( $args ) {
			return isset( $args[ $key ] ) && is_scalar( $args[ $key ] ) ? trim( (string) $args[ $key ] ) : '';
		};
		$number   = static function ( $key, $default, $min, $max ) use ( $args ) {
			if ( ! isset( $args[ $key ] ) || '' === $args[ $key ] || ! is_numeric( $args[ $key ] ) ) {
				return $default;
			}

			return min( $max, max( $min, (int) $args[ $key ] ) );
		};

		$ga_target = $text( 'wpcf7-ga-target' );
		if ( ! in_array( $ga_target, array( 'auto', 'datalayer', 'gtag' ), true ) ) {
			$ga_target = 'auto';
		}

		$properties = array(
			'wpcf7_test_mode'         => $checkbox( 'wpcf7-test-mode' ),
			'wpcf7_remove_auto_tags'  => $checkbox( 'wpcf7-remove-auto-tags' ),
			'wpcf7_redirect_enabled'  => $checkbox( 'wpcf7-redirect-enabled' ),
			'wpcf7_redirect_url'      => esc_url_raw( $text( 'wpcf7-redirect-url' ) ),
			'wpcf7_redirect_new_tab'  => $checkbox( 'wpcf7-redirect-new-tab' ),
			'wpcf7_redirect_download' => $checkbox( 'wpcf7-redirect-download' ),
			'wpcf7_hide_form'         => $checkbox( 'wpcf7-hide-form' ),
			'wpcf7_remove_refill'     => $checkbox( 'wpcf7-remove-refill' ),
			'wpcf7_disable_submit'    => $checkbox( 'wpcf7-disable-submit' ),
			'wpcf7_prefill_url'       => $checkbox( 'wpcf7-prefill-url' ),
			'wpcf7_ga_event'          => $checkbox( 'wpcf7-ga-event' ),
			'wpcf7_ga_event_name'     => sanitize_text_field( $text( 'wpcf7-ga-event-name' ) ),
			'wpcf7_ga_target'         => $ga_target,
			'wpcf7_scroll_to_message' => $checkbox( 'wpcf7-scroll-to-message' ),
			'wpcf7_auto_hide_message' => $checkbox( 'wpcf7-auto-hide-message' ),
			'wpcf7_auto_hide_timeout' => $number( 'wpcf7-auto-hide-timeout', 5, 1, 60 ),
			'wpcf7_honeypot'          => $checkbox( 'wpcf7-honeypot' ),
			'wpcf7_time_trap'         => $checkbox( 'wpcf7-time-trap' ),
			'wpcf7_time_trap_seconds' => $number( 'wpcf7-time-trap-seconds', 3, 1, 60 ),
			'wpcf7_limit_count'       => $number( 'wpcf7-limit-count', 0, 0, PHP_INT_MAX ),
			'wpcf7_schedule_start'    => self::sanitize_datetime( $text( 'wpcf7-schedule-start' ) ),
			'wpcf7_schedule_end'      => self::sanitize_datetime( $text( 'wpcf7-schedule-end' ) ),
			'wpcf7_custom_css'        => self::sanitize_css( isset( $args['wpcf7-custom-css'] ) ? (string) $args['wpcf7-custom-css'] : '' ),
		);

		// The ACF field input is rendered only when ACF is active; keep the stored value otherwise.
		if ( isset( $args['wpcf7-redirect-acf-field'] ) ) {
			$properties['wpcf7_redirect_acf_field'] = sanitize_text_field( $text( 'wpcf7-redirect-acf-field' ) );
		}

		// CF7 writes the properties to post meta right after this action (new forms included).
		$contact_form->set_properties( $properties );

		if ( ! empty( $args['wpcf7-limit-reset'] ) && ! $contact_form->initial() ) {
			delete_post_meta( $contact_form->id(), self::COUNTER_META );
		}
	}

	/**
	 * Accepts the value of an <input type="datetime-local"> (site time zone).
	 */
	public static function sanitize_datetime( $value ) {
		if ( '' === $value ) {
			return '';
		}

		$value = substr( $value, 0, 16 );
		$date  = DateTimeImmutable::createFromFormat( '!Y-m-d\TH:i', $value, wp_timezone() );

		return $date ? $date->format( 'Y-m-d\TH:i' ) : '';
	}

	public static function sanitize_css( $css ) {
		$css = wp_strip_all_tags( $css );

		return trim( str_replace( "\r\n", "\n", $css ) );
	}

	public static function register_messages( $messages ) {
		$messages[ self::CLOSED_MESSAGE ] = array(
			'description' => __( 'The form is closed (submission limit reached or outside the schedule)', 'cf7-coder' ),
			'default'     => __( 'This form is currently closed.', 'cf7-coder' ),
		);

		return $messages;
	}

	public static function closed_message( $contact_form ) {
		$message = $contact_form->message( self::CLOSED_MESSAGE );

		if ( '' === trim( (string) $message ) ) {
			$message = __( 'This form is currently closed.', 'cf7-coder' );
		}

		return $message;
	}

	public static function submission_count( $contact_form ) {
		return (int) get_post_meta( $contact_form->id(), self::COUNTER_META, true );
	}

	/**
	 * Creates the counter before the first submission, so that all submissions change the same row.
	 */
	public static function ensure_counter( $contact_form ) {
		$id = (int) $contact_form->id();

		if ( $id && ! metadata_exists( 'post', $id, self::COUNTER_META ) ) {
			add_post_meta( $id, self::COUNTER_META, 0, true );
		}
	}

	/**
	 * A form with a limit gets its counter when it is saved or shown, long before the submissions.
	 */
	public static function prepare_counter( $contact_form ) {
		if ( (int) self::get( $contact_form, 'wpcf7_limit_count' ) > 0 ) {
			self::ensure_counter( $contact_form );
		}
	}

	/**
	 * Counts the submission before its mail is sent. With a limit the check and the change are one
	 * database query: of several submissions sent at the same moment only the allowed number passes.
	 *
	 * @return bool False when the limit is already reached.
	 */
	public static function reserve_submission( $contact_form ) {
		$limit = (int) self::get( $contact_form, 'wpcf7_limit_count' );

		self::ensure_counter( $contact_form );

		$changed = self::change_counter( (int) $contact_form->id(), self::COUNTER_META, 1, $limit > 0 ? $limit : null );

		// `false` is a database error: it must not close the form.
		return ! ( $limit > 0 && 0 === $changed );
	}

	/**
	 * Gives the place back: the mail of the counted submission was not sent.
	 */
	public static function release_submission( $form_id ) {
		self::change_counter( (int) $form_id, self::COUNTER_META, -1 );
	}

	/**
	 * Changes a counter in one query, so parallel requests don't overwrite each other.
	 *
	 * @param int|null $below Change the counter only while it is lower than this number.
	 * @return int|false Number of changed rows, false on a database error.
	 */
	private static function change_counter( $post_id, $key, $step, $below = null ) {
		global $wpdb;

		$min = $step < 0 ? 0 : -1;
		$max = null === $below ? PHP_INT_MAX : (int) $below;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- An atomic change is needed; the cache is cleared below.
		// Parallel requests can create the row twice. The first one is the counter, get_post_meta() reads it too.
		$row = $wpdb->get_var(
			$wpdb->prepare( "SELECT MIN( meta_id ) FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s", $post_id, $key )
		);

		if ( ! $row ) {
			return false;
		}

		$changed = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->postmeta} SET meta_value = CAST( meta_value AS SIGNED ) + %d
				WHERE meta_id = %d AND CAST( meta_value AS SIGNED ) > %d AND CAST( meta_value AS SIGNED ) < %d",
				$step,
				$row,
				$min,
				$max
			)
		);
		// phpcs:enable

		wp_cache_delete( $post_id, 'post_meta' );

		return $changed;
	}

	/**
	 * Counts a submission stopped by the spam protection: 'honeypot' or 'time'.
	 */
	public static function count_blocked( $contact_form, $type ) {
		$id  = (int) $contact_form->id();
		$key = self::BLOCKED_META . $type;

		if ( ! $id ) {
			return;
		}

		if ( ! metadata_exists( 'post', $id, $key ) ) {
			add_post_meta( $id, $key, 0, true );
		}

		self::change_counter( $id, $key, 1 );
		update_post_meta( $id, $key . '_last', time() );
	}

	/**
	 * @return array { count: int, last: int timestamp or 0 }
	 */
	public static function blocked( $contact_form, $type ) {
		$id = (int) $contact_form->id();

		return array(
			'count' => $id ? (int) get_post_meta( $id, self::BLOCKED_META . $type, true ) : 0,
			'last'  => $id ? (int) get_post_meta( $id, self::BLOCKED_META . $type . '_last', true ) : 0,
		);
	}

	/**
	 * Returns why the form doesn't accept submissions: 'limit', 'schedule', 'not_started', 'ended' or ''.
	 */
	public static function closed_reason( $contact_form ) {
		$limit = (int) self::get( $contact_form, 'wpcf7_limit_count' );

		if ( $limit > 0 && self::submission_count( $contact_form ) >= $limit ) {
			return 'limit';
		}

		$now   = new DateTimeImmutable( 'now', wp_timezone() );
		$start = self::to_datetime( self::get( $contact_form, 'wpcf7_schedule_start' ) );
		$end   = self::to_datetime( self::get( $contact_form, 'wpcf7_schedule_end' ) );

		if ( $start && $end && $end <= $start ) {
			return 'schedule';
		}

		if ( $start && $now < $start ) {
			return 'not_started';
		}

		if ( $end && $now >= $end ) {
			return 'ended';
		}

		return '';
	}

	public static function to_datetime( $value ) {
		if ( ! is_string( $value ) || '' === $value ) {
			return null;
		}

		$date = DateTimeImmutable::createFromFormat( '!Y-m-d\TH:i', $value, wp_timezone() );

		return $date ? $date : null;
	}

	public static function closed_reason_label( $reason, $contact_form ) {
		switch ( $reason ) {
			case 'limit':
				return sprintf(
					/* translators: %d: maximum number of submissions */
					__( 'Closed: the limit of %d submissions is reached.', 'cf7-coder' ),
					(int) self::get( $contact_form, 'wpcf7_limit_count' )
				);
			case 'schedule':
				return __( 'Closed: the schedule ends before it starts, so the form never opens.', 'cf7-coder' );
			case 'not_started':
				return sprintf(
					/* translators: %s: date and time */
					__( 'Closed: opens on %s.', 'cf7-coder' ),
					self::format_datetime( self::get( $contact_form, 'wpcf7_schedule_start' ) )
				);
			case 'ended':
				return sprintf(
					/* translators: %s: date and time */
					__( 'Closed: ended on %s.', 'cf7-coder' ),
					self::format_datetime( self::get( $contact_form, 'wpcf7_schedule_end' ) )
				);
		}

		return '';
	}

	public static function format_datetime( $value ) {
		$date = self::to_datetime( $value );

		if ( ! $date ) {
			return '';
		}

		return wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $date->getTimestamp() );
	}

	/**
	 * Global option (all forms): load CF7 scripts and styles only on pages with a form.
	 */
	public static function load_assets_only_with_form() {
		return (bool) get_option( self::GLOBAL_ASSETS );
	}
}
