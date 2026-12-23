<?php
/**
 * Server-side submission handling: spam protection, Test Mode, limits and schedule.
 *
 * @package CF7_Coder
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CF7_Coder_Submission {

	const HONEYPOT_FIELD = '_cf7c_hp';
	const ELAPSED_FIELD  = '_cf7c_elapsed';

	/** ID of the form whose submission is counted, but its mail is not sent yet. */
	private static $reserved = 0;

	public static function init() {
		add_filter( 'wpcf7_spam', array( __CLASS__, 'spam_check' ), 20, 2 );
		add_action( 'wpcf7_before_send_mail', array( __CLASS__, 'abort_if_closed' ), 5, 3 );
		add_action( 'wpcf7_mail_sent', array( __CLASS__, 'confirm' ), 1 );
		// Not sent: failed, stopped by another plugin (wpcf7_submit) or the request was interrupted (shutdown).
		add_action( 'wpcf7_submit', array( __CLASS__, 'release' ), 1 );
		add_action( 'shutdown', array( __CLASS__, 'release' ) );

		// Test Mode: send the REST nonce with the form so CF7 knows who submits it
		// (CF7 doesn't authenticate REST submissions by default).
		add_filter( 'wpcf7_verify_nonce', array( __CLASS__, 'verify_nonce_in_test_mode' ), 10, 2 );
	}

	public static function verify_nonce_in_test_mode( $is_active, $contact_form = null ) {
		if ( CF7_Coder_Settings::is_on( $contact_form, 'wpcf7_test_mode' ) ) {
			return true;
		}

		return $is_active;
	}

	/**
	 * @param bool              $spam       Spam status.
	 * @param WPCF7_Submission $submission Submission.
	 */
	public static function spam_check( $spam, $submission ) {
		if ( $spam || ! $submission instanceof WPCF7_Submission ) {
			return $spam;
		}

		$contact_form = $submission->get_contact_form();

		if ( ! $contact_form instanceof WPCF7_ContactForm ) {
			return $spam;
		}

		// Test Mode: the form is hidden from visitors, so reject direct submissions too.
		if (
			CF7_Coder_Settings::is_on( $contact_form, 'wpcf7_test_mode' ) &&
			! current_user_can( 'wpcf7_edit_contact_form', $contact_form->id() )
		) {
			$submission->add_spam_log( array(
				'agent'  => 'cf7-coder',
				'reason' => __( 'Test Mode is on: submissions are accepted only from users who can edit the form.', 'cf7-coder' ),
			) );

			return true;
		}

		if ( CF7_Coder_Settings::is_active( $contact_form, 'wpcf7_honeypot' ) ) {
			$honeypot = self::posted( self::HONEYPOT_FIELD );

			if ( '' !== $honeypot ) {
				$submission->add_spam_log( array(
					'agent'  => 'cf7-coder',
					'reason' => __( 'The honeypot field is filled in.', 'cf7-coder' ),
				) );
				CF7_Coder_Settings::count_blocked( $contact_form, 'honeypot' );

				return true;
			}
		}

		if ( CF7_Coder_Settings::is_active( $contact_form, 'wpcf7_time_trap' ) ) {
			$min     = CF7_Coder_Settings::time_trap_seconds( $contact_form );
			$elapsed = self::posted( self::ELAPSED_FIELD );

			if ( '' === $elapsed || ! is_numeric( $elapsed ) ) {
				$submission->add_spam_log( array(
					'agent'  => 'cf7-coder',
					'reason' => __( 'The time check value is missing (the form was not submitted from the page with JavaScript).', 'cf7-coder' ),
				) );
				CF7_Coder_Settings::count_blocked( $contact_form, 'time' );

				return true;
			}

			if ( (float) $elapsed < $min ) {
				$submission->add_spam_log( array(
					'agent'  => 'cf7-coder',
					'reason' => sprintf(
						/* translators: 1: seconds spent on the form, 2: minimum seconds */
						__( 'The form was submitted too quickly (%1$s s, minimum %2$d s).', 'cf7-coder' ),
						number_format_i18n( (float) $elapsed, 1 ),
						$min
					),
				) );
				CF7_Coder_Settings::count_blocked( $contact_form, 'time' );

				return true;
			}
		}

		return $spam;
	}

	/**
	 * Rejects submissions when the limit is reached or the form is outside its schedule
	 * (also covers cached pages that still show the form). Counts the accepted ones; the
	 * submissions made in Test Mode are not counted.
	 */
	public static function abort_if_closed( $contact_form, &$abort, $submission = null ) {
		if ( $abort || ! $contact_form instanceof WPCF7_ContactForm ) {
			return;
		}

		if ( '' === CF7_Coder_Settings::closed_reason( $contact_form ) ) {
			if ( $contact_form->initial() || CF7_Coder_Settings::is_on( $contact_form, 'wpcf7_test_mode' ) ) {
				return;
			}

			if ( CF7_Coder_Settings::reserve_submission( $contact_form ) ) {
				self::$reserved = (int) $contact_form->id();

				return;
			}
		}

		$abort = true;

		if ( $submission instanceof WPCF7_Submission ) {
			$submission->set_response( CF7_Coder_Settings::closed_message( $contact_form ) );
		}
	}

	public static function confirm() {
		self::$reserved = 0;
	}

	public static function release() {
		if ( self::$reserved ) {
			CF7_Coder_Settings::release_submission( self::$reserved );
			self::$reserved = 0;
		}
	}

	private static function posted( $name ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Public form submission handled by CF7.
		if ( ! isset( $_POST[ $name ] ) || ! is_scalar( $_POST[ $name ] ) ) {
			return '';
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		return trim( sanitize_text_field( wp_unslash( $_POST[ $name ] ) ) );
	}
}
