<?php
/**
 * Front end: form behavior options, custom CSS, Test Mode / closed forms, asset loading.
 *
 * @package CF7_Coder
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CF7_Coder_Frontend {

	private static $printed_css = array();

	/** A form was rendered on this page, so its CF7 assets must stay enqueued. */
	private static $form_rendered = false;

	public static function init() {
		// Registered on init: block themes render the content (and the form) before wp_head.
		add_action( 'init', array( __CLASS__, 'register_assets' ) );

		// These run inside WPCF7_ContactForm::form_html(), so they work however the form is rendered.
		add_filter( 'wpcf7_form_additional_atts', array( __CLASS__, 'form_attributes' ) );
		add_filter( 'wpcf7_form_hidden_fields', array( __CLASS__, 'hidden_fields' ) );
		add_filter( 'wpcf7_form_elements', array( __CLASS__, 'honeypot_field' ) );
		add_filter( 'wpcf7_autop_or_not', array( __CLASS__, 'autop_or_not' ), 10, 2 );

		// Hidden (Test Mode) and closed forms are replaced before CF7 renders them.
		add_filter( 'pre_do_shortcode_tag', array( __CLASS__, 'pre_shortcode' ), 10, 3 );
		add_filter( 'do_shortcode_tag', array( __CLASS__, 'shortcode_output' ), 10, 3 );

		if ( CF7_Coder_Settings::load_assets_only_with_form() ) {
			add_action( 'wp_enqueue_scripts', array( __CLASS__, 'dequeue_cf7_assets' ), 100 );
		}
	}

	public static function register_assets() {
		wp_register_script(
			'cf7-coder-frontend',
			CF7_CODER_URL . 'assets/frontend.js',
			array(),
			CF7_CODER_VERSION,
			array( 'in_footer' => true )
		);

		wp_add_inline_script(
			'cf7-coder-frontend',
			'var cf7CoderFront = ' . wp_json_encode( array(
				'sending'    => __( 'Sending...', 'cf7-coder' ),
				'tabBlocked' => __( 'Your browser blocked the new tab.', 'cf7-coder' ),
				'openPage'   => __( 'Open the page', 'cf7-coder' ),
			) ) . ';',
			'before'
		);

		wp_register_style( 'cf7-coder-frontend', CF7_CODER_URL . 'assets/frontend.css', array(), CF7_CODER_VERSION );

		// Holder for per-form custom CSS printed in <head>.
		wp_register_style( 'cf7-coder-forms', false, array(), CF7_CODER_VERSION );
	}

	private static function current_form() {
		$form = function_exists( 'wpcf7_get_current_contact_form' ) ? wpcf7_get_current_contact_form() : null;

		return $form instanceof WPCF7_ContactForm ? $form : null;
	}

	/**
	 * Settings used by assets/frontend.js, passed in the data-cf7-coder attribute of <form>.
	 */
	public static function form_config( WPCF7_ContactForm $form ) {
		$config = array();

		if ( CF7_Coder_Settings::is_on( $form, 'wpcf7_redirect_enabled' ) ) {
			$url       = '';
			$acf_field = (string) CF7_Coder_Settings::get( $form, 'wpcf7_redirect_acf_field' );

			if ( '' !== $acf_field ) {
				// URL from an ACF field of the current page (overrides the static URL).
				if ( function_exists( 'get_field' ) ) {
					$acf_url = get_field( $acf_field, get_the_ID() );
					$url     = is_string( $acf_url ) ? $acf_url : '';
				}
			} else {
				$url = (string) CF7_Coder_Settings::get( $form, 'wpcf7_redirect_url' );
			}

			$url = esc_url_raw( $url );

			if ( '' !== $url ) {
				$config['redirect'] = array(
					'url'      => $url,
					'newTab'   => CF7_Coder_Settings::is_on( $form, 'wpcf7_redirect_new_tab' ),
					'download' => CF7_Coder_Settings::is_on( $form, 'wpcf7_redirect_download' ),
				);
			}
		}

		$flags = array(
			'hideForm'      => 'wpcf7_hide_form',
			'removeRefill'  => 'wpcf7_remove_refill',
			'disableSubmit' => 'wpcf7_disable_submit',
			'prefill'       => 'wpcf7_prefill_url',
			'scroll'        => 'wpcf7_scroll_to_message',
			'timeTrap'      => 'wpcf7_time_trap',
		);

		foreach ( $flags as $key => $property ) {
			if ( CF7_Coder_Settings::is_active( $form, $property ) ) {
				$config[ $key ] = true;
			}
		}

		if ( ! empty( $config['disableSubmit'] ) ) {
			// Shown when the request itself fails (no connection, server error).
			$config['errorMessage'] = $form->message( 'mail_sent_ng' );
		}

		if ( CF7_Coder_Settings::is_on( $form, 'wpcf7_ga_event' ) ) {
			$event = (string) CF7_Coder_Settings::get( $form, 'wpcf7_ga_event_name' );

			$config['ga'] = array(
				'event'  => '' !== $event ? $event : 'cf7_form_submit',
				'target' => CF7_Coder_Settings::get( $form, 'wpcf7_ga_target' ),
				'id'     => $form->id(),
				'title'  => $form->title(),
			);
		}

		// With the form hidden the message is the only thing left, so it stays visible.
		if (
			CF7_Coder_Settings::is_on( $form, 'wpcf7_auto_hide_message' ) &&
			! CF7_Coder_Settings::is_on( $form, 'wpcf7_hide_form' )
		) {
			$config['autoHide'] = (int) CF7_Coder_Settings::get( $form, 'wpcf7_auto_hide_timeout' );
		}

		return apply_filters( 'cf7_coder_form_config', $config, $form );
	}

	public static function form_attributes( $atts ) {
		$form = self::current_form();

		if ( ! $form ) {
			return $atts;
		}

		$config = self::form_config( $form );

		if ( $config ) {
			$atts['data-cf7-coder'] = wp_json_encode( $config );
			wp_enqueue_script( 'cf7-coder-frontend' );
		}

		return $atts;
	}

	public static function hidden_fields( $fields ) {
		$form = self::current_form();

		if ( $form && CF7_Coder_Settings::is_active( $form, 'wpcf7_time_trap' ) ) {
			$fields[ CF7_Coder_Submission::ELAPSED_FIELD ] = '';
		}

		return $fields;
	}

	public static function honeypot_field( $html ) {
		$form = self::current_form();

		if ( ! $form || ! CF7_Coder_Settings::is_active( $form, 'wpcf7_honeypot' ) ) {
			return $html;
		}

		wp_enqueue_style( 'cf7-coder-frontend' );

		$id = 'cf7c-hp-' . wp_unique_id();

		$html .= sprintf(
			'<span class="cf7c-hp" aria-hidden="true"><label for="%1$s">%2$s</label><input type="text" id="%1$s" name="%3$s" value="" tabindex="-1" autocomplete="off" /></span>',
			esc_attr( $id ),
			esc_html__( 'Leave this field empty', 'cf7-coder' ),
			esc_attr( CF7_Coder_Submission::HONEYPOT_FIELD )
		);

		return $html;
	}

	/**
	 * "Remove auto tags p and br": disables CF7's automatic paragraphs for the form
	 * instead of removing every <p>/<br> (including the ones written in the HTML editor).
	 */
	public static function autop_or_not( $autop, $options = array() ) {
		if ( is_array( $options ) && isset( $options['for'] ) && 'mail' === $options['for'] ) {
			return $autop;
		}

		$form = self::current_form();

		if ( $form && CF7_Coder_Settings::is_on( $form, 'wpcf7_remove_auto_tags' ) ) {
			return false;
		}

		return $autop;
	}

	private static function is_form_shortcode( $tag ) {
		return in_array( $tag, array( 'contact-form-7', 'contact-form' ), true );
	}

	/**
	 * Finds the contact form of a shortcode the same way CF7 does: hash, post ID, title
	 * ([contact-form-7]) or the legacy ID ([contact-form 123 "Title"]).
	 */
	public static function shortcode_form( $atts, $tag = 'contact-form-7' ) {
		if ( ! is_array( $atts ) || ! function_exists( 'wpcf7_contact_form' ) ) {
			return null;
		}

		if ( 'contact-form' === $tag ) {
			$form = isset( $atts[0] ) && function_exists( 'wpcf7_get_contact_form_by_old_id' )
				? wpcf7_get_contact_form_by_old_id( (int) $atts[0] )
				: null;

			return $form instanceof WPCF7_ContactForm ? $form : null;
		}

		$id    = isset( $atts['id'] ) ? trim( (string) $atts['id'] ) : '';
		$title = isset( $atts['title'] ) ? trim( (string) $atts['title'] ) : '';
		$form  = null;

		if ( '' !== $id && function_exists( 'wpcf7_get_contact_form_by_hash' ) ) {
			$form = wpcf7_get_contact_form_by_hash( $id );
		}

		if ( ! $form && '' !== $id ) {
			$form = wpcf7_contact_form( $id );
		}

		if ( ! $form && '' !== $title && function_exists( 'wpcf7_get_contact_form_by_title' ) ) {
			$form = wpcf7_get_contact_form_by_title( $title );
		}

		return $form instanceof WPCF7_ContactForm ? $form : null;
	}

	/**
	 * Short-circuits the shortcode (the form is not rendered and its scripts are not loaded):
	 * nothing for visitors in Test Mode, the "closed" message when the limit is reached or
	 * the form is outside its schedule.
	 */
	public static function pre_shortcode( $return, $tag, $atts ) {
		if ( false !== $return || ! self::is_form_shortcode( $tag ) || is_feed() ) {
			return $return;
		}

		$form = self::shortcode_form( $atts, $tag );

		if ( ! $form ) {
			return $return;
		}

		$can_edit  = current_user_can( 'wpcf7_edit_contact_form', $form->id() );
		$test_mode = CF7_Coder_Settings::is_on( $form, 'wpcf7_test_mode' );

		if ( $test_mode && ! $can_edit ) {
			return '';
		}

		$closed = CF7_Coder_Settings::closed_reason( $form );

		if ( '' === $closed ) {
			CF7_Coder_Settings::prepare_counter( $form );

			return $return;
		}

		$output = sprintf(
			'<div class="wpcf7 cf7c-closed" data-wpcf7-id="%1$d"><p class="cf7c-closed-message">%2$s</p></div>',
			(int) $form->id(),
			esc_html( CF7_Coder_Settings::closed_message( $form ) )
		);

		if ( $can_edit ) {
			$output = self::admin_notice( CF7_Coder_Settings::closed_reason_label( $closed, $form ) ) . $output;
		}

		return self::custom_css( $form ) . $output;
	}

	public static function shortcode_output( $output, $tag, $atts ) {
		if ( ! self::is_form_shortcode( $tag ) ) {
			return $output;
		}

		if ( CF7_Coder_Settings::load_assets_only_with_form() ) {
			self::enqueue_cf7_assets();
		}

		$form = self::shortcode_form( $atts, $tag );

		if ( ! $form ) {
			return $output;
		}

		// Visitors never get here in Test Mode (see pre_shortcode()).
		if ( CF7_Coder_Settings::is_on( $form, 'wpcf7_test_mode' ) ) {
			$output = self::admin_notice( __( 'Test Mode is on: this form is visible only to users who can edit it.', 'cf7-coder' ) ) . $output;
		}

		return self::custom_css( $form ) . $output;
	}

	private static function admin_notice( $text ) {
		wp_enqueue_style( 'cf7-coder-frontend' );

		return '<p class="cf7c-admin-notice">' . esc_html( $text ) . '</p>';
	}

	/**
	 * Per-form custom CSS. `{form}` is replaced with the selector of the form wrapper.
	 * Printed in <head> when the page head is not output yet (block themes), otherwise
	 * right before the form to avoid a flash of unstyled content.
	 */
	public static function custom_css( WPCF7_ContactForm $form ) {
		$id  = (int) $form->id();
		$css = (string) CF7_Coder_Settings::get( $form, 'wpcf7_custom_css' );

		if ( '' === trim( $css ) || isset( self::$printed_css[ $id ] ) ) {
			return '';
		}

		self::$printed_css[ $id ] = true;

		$css = str_replace( '{form}', '.wpcf7[data-wpcf7-id="' . $id . '"]', $css );
		$css = str_ireplace( '</style', '<\/style', $css );

		if ( ! did_action( 'wp_head' ) && wp_style_is( 'cf7-coder-forms', 'registered' ) ) {
			wp_enqueue_style( 'cf7-coder-forms' );
			wp_add_inline_style( 'cf7-coder-forms', $css );

			return '';
		}

		return sprintf( '<style id="cf7-coder-css-%1$d">%2$s</style>', $id, $css );
	}

	// Enqueue CF7 assets when the shortcode is found.
	public static function enqueue_cf7_assets() {
		self::$form_rendered = true;

		if ( function_exists( 'wpcf7_enqueue_scripts' ) ) {
			wpcf7_enqueue_scripts();
		}
		if ( function_exists( 'wpcf7_enqueue_styles' ) ) {
			wpcf7_enqueue_styles();
		}
		if ( function_exists( 'wpcf7_recaptcha_enqueue_scripts' ) ) {
			wpcf7_recaptcha_enqueue_scripts();
		}
		if ( function_exists( 'wpcf7_turnstile_enqueue_scripts' ) ) {
			wpcf7_turnstile_enqueue_scripts();
		}
	}

	// Dequeue CF7 scripts and styles on pages without a form.
	public static function dequeue_cf7_assets() {
		// Block themes render the content before wp_enqueue_scripts: the form is already on the page.
		if ( self::$form_rendered ) {
			return;
		}

		wp_dequeue_script( 'contact-form-7' );
		wp_dequeue_style( 'contact-form-7' );
		wp_dequeue_style( 'contact-form-7-rtl' );
		wp_dequeue_script( 'wpcf7-recaptcha' );
		wp_dequeue_script( 'google-recaptcha' );
		wp_dequeue_script( 'cloudflare-turnstile' );
	}
}
