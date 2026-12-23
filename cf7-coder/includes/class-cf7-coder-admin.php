<?php
/**
 * Admin: code editors, the "Extras" editor panel, sidebar status and global settings page.
 *
 * @package CF7_Coder
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CF7_Coder_Admin {

	const PANEL_ID      = 'cf7-coder-panel';
	const SETTINGS_PAGE = 'cf7-coder-settings';
	const DARK_META     = 'cf7_coder_dark_theme';

	public static function init() {
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_filter( 'wpcf7_editor_panels', array( __CLASS__, 'editor_panels' ) );
		add_action( 'wpcf7_admin_misc_pub_section', array( __CLASS__, 'sidebar_status' ) );
		add_action( 'wp_ajax_cf7_coder_save_pref', array( __CLASS__, 'ajax_save_pref' ) );
		add_action( 'admin_menu', array( __CLASS__, 'settings_menu' ), 20 );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'current_screen', array( __CLASS__, 'list_screen' ) );
		add_action( 'wpcf7_manage_custom_column', array( __CLASS__, 'status_column' ), 10, 2 );
		add_filter( 'plugin_action_links_' . plugin_basename( CF7_CODER_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Since CF7 6.2 the "Contact Forms" screen is a submenu of the CF7 Dashboard, so the hook
	 * suffix changed and also depends on the translated menu title. Detect by page slug instead.
	 */
	private static function is_editor_screen() {
		global $plugin_page;

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only check.
		$is_edit = 'wpcf7' === $plugin_page && ! empty( $_GET['post'] );

		return $is_edit || 'wpcf7-new' === $plugin_page;
	}

	private static function dark_theme_enabled( $contact_form ) {
		$value = get_user_meta( get_current_user_id(), self::DARK_META, true );

		if ( '' === $value && $contact_form instanceof WPCF7_ContactForm && ! $contact_form->initial() ) {
			// Before 1.1 the theme was stored per form.
			$value = get_post_meta( $contact_form->id(), '_wpcf7_codemiror_dark', true ) ? '1' : '0';
		}

		return '1' === $value;
	}

	public static function enqueue() {
		global $plugin_page;

		if ( self::SETTINGS_PAGE === $plugin_page ) {
			wp_enqueue_style( 'coder-wpcf7', CF7_CODER_URL . 'assets/style.css', array(), CF7_CODER_VERSION );
			wp_enqueue_script( 'coder-wpcf7', CF7_CODER_URL . 'assets/script.js', array( 'jquery' ), CF7_CODER_VERSION, true );

			return;
		}

		if ( ! self::is_editor_screen() ) {
			if ( 'wpcf7' === $plugin_page ) {
				wp_enqueue_style( 'coder-wpcf7', CF7_CODER_URL . 'assets/style.css', array(), CF7_CODER_VERSION );
			}

			return;
		}

		$contact_form = function_exists( 'wpcf7_get_current_contact_form' ) ? wpcf7_get_current_contact_form() : null;

		// Returns false when the user disabled syntax highlighting in their profile.
		$html_settings = wp_enqueue_code_editor( array( 'type' => 'text/html' ) );

		// The default CF7 template is indented with spaces: don't report it as a problem.
		if ( is_array( $html_settings ) && isset( $html_settings['htmlhint'] ) ) {
			$html_settings['htmlhint']['space-tab-mixed-disabled'] = false;
		}

		$css_settings  = $html_settings ? wp_get_code_editor_settings( array( 'type' => 'text/css' ) ) : false;

		$deps = array( 'jquery' );
		if ( $html_settings ) {
			$deps = array_merge( $deps, array( 'underscore', 'code-editor' ) );
		}

		wp_enqueue_style( 'coder-wpcf7', CF7_CODER_URL . 'assets/style.css', $html_settings ? array( 'code-editor' ) : array(), CF7_CODER_VERSION );
		wp_enqueue_style( 'revisions' ); // Table of changes in the History tab.
		wp_enqueue_style( 'coder-wpcf7-matirial', CF7_CODER_URL . 'assets/material.css', array( 'coder-wpcf7' ), CF7_CODER_VERSION );
		wp_enqueue_script( 'coder-wpcf7', CF7_CODER_URL . 'assets/script.js', $deps, CF7_CODER_VERSION, true );

		$tag_types  = array();
		$name_types = array();

		if ( class_exists( 'WPCF7_FormTagsManager' ) ) {
			$manager    = WPCF7_FormTagsManager::get_instance();
			$tag_types  = array_values( $manager->collect_tag_types() );
			$name_types = array_values( $manager->collect_tag_types( 'name-attr' ) );
		}

		// Mail-tags added by other plugins: they are not in the form template.
		$extra_tags = array();

		if ( $contact_form instanceof WPCF7_ContactForm ) {
			$extra_tags = array_values( array_diff(
				(array) $contact_form->collect_mail_tags(),
				wp_list_pluck( $contact_form->scan_form_tags(), 'name' )
			) );
		}

		$config = array(
			'editor'      => $html_settings ? array(
				'html' => $html_settings,
				'css'  => $css_settings,
			) : false,
			'dark'        => self::dark_theme_enabled( $contact_form ),
			'tagTypes'    => $tag_types,
			'nameTypes'   => $name_types,
			'specialTags' => array(
				'_site_title', '_site_description', '_site_url', '_site_domain', '_site_admin_email',
				'_url', '_date', '_time', '_remote_ip', '_user_agent', '_contact_form_title',
				'_post_id', '_post_name', '_post_title', '_post_url', '_post_author', '_post_author_email',
				'_user_login', '_user_email', '_user_url', '_user_first_name', '_user_last_name',
				'_user_nickname', '_user_display_name', '_invalid_fields',
			),
			'extraTags'   => $extra_tags,
			'preview'     => CF7_Coder_Preview::config( $contact_form ),
			'history'     => CF7_Coder_History::config(),
			'panelId'     => self::PANEL_ID,
			'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
			'nonce'       => wp_create_nonce( 'cf7_coder_save_pref' ),
			'i18n'        => array(
				'fullscreen'     => __( 'Fullscreen', 'cf7-coder' ),
				'exitFullscreen' => __( 'Exit fullscreen', 'cf7-coder' ),
				'darkTheme'      => __( 'Dark theme', 'cf7-coder' ),
				'hint'           => __( 'Ctrl+Space: autocomplete · type [ for form-tags · F11: fullscreen · Esc, Tab: leave the editor', 'cf7-coder' ),
				'mailHint'       => __( 'Type [ for mail-tags · F11: fullscreen · Esc, Tab: leave the editor', 'cf7-coder' ),
				'cssHint'        => __( 'Ctrl+Space: autocomplete · F11: fullscreen · Esc, Tab: leave the editor', 'cf7-coder' ),
				'scheduleError'  => __( 'The end of the schedule must be later than its start.', 'cf7-coder' ),
				'formLabel'      => __( 'Form template', 'cf7-coder' ),
				'mailLabel'      => __( 'Message body', 'cf7-coder' ),
				'mail2Label'     => __( 'Message body, Mail (2)', 'cf7-coder' ),
				'cssLabel'       => __( 'Custom CSS', 'cf7-coder' ),
				/* translators: %s: list of mail-tags */
				'unknownTags'    => __( 'These tags are not in the form, so the mail will contain them as plain text: %s', 'cf7-coder' ),
				'mailWarning'    => __( 'has tags that are not in the form', 'cf7-coder' ),
				'preview'        => __( 'Preview', 'cf7-coder' ),
				/* translators: %s: form title */
				'previewTitle'   => __( 'Preview: %s', 'cf7-coder' ),
				'untitled'       => __( 'Untitled', 'cf7-coder' ),
				'desktop'        => __( 'Desktop', 'cf7-coder' ),
				'phone'          => __( 'Phone', 'cf7-coder' ),
				'close'          => __( 'Close', 'cf7-coder' ),
				'loading'        => __( 'Loading…', 'cf7-coder' ),
				/* translators: %s: date and time */
				'compareTitle'   => __( 'Changes since %s', 'cf7-coder' ),
				'compareError'   => __( 'The changes could not be loaded. Reload the page and try again.', 'cf7-coder' ),
				'restoreConfirm' => __( 'Restore this version? The current version stays in the history, but unsaved changes will be lost.', 'cf7-coder' ),
			),
		);

		wp_add_inline_script( 'coder-wpcf7', 'var cf7CoderAdmin = ' . wp_json_encode( $config ) . ';', 'before' );
	}

	public static function ajax_save_pref() {
		check_ajax_referer( 'cf7_coder_save_pref', 'nonce' );

		if ( ! current_user_can( 'wpcf7_edit_contact_forms' ) ) {
			wp_send_json_error( null, 403 );
		}

		$dark = isset( $_POST['dark'] ) ? sanitize_key( wp_unslash( $_POST['dark'] ) ) : '';
		$dark = in_array( $dark, array( '1', 'true' ), true ) ? '1' : '0';
		update_user_meta( get_current_user_id(), self::DARK_META, $dark );

		wp_send_json_success();
	}

	public static function editor_panels( $panels ) {
		$contact_form = function_exists( 'wpcf7_get_current_contact_form' ) ? wpcf7_get_current_contact_form() : null;

		if ( ! $contact_form instanceof WPCF7_ContactForm ) {
			return $panels;
		}

		$post_id = $contact_form->initial() ? -1 : $contact_form->id();

		if ( ! current_user_can( 'wpcf7_edit_contact_form', $post_id ) ) {
			return $panels;
		}

		$panels[ self::PANEL_ID ] = array(
			'title'    => __( 'Extras', 'cf7-coder' ),
			'callback' => array( __CLASS__, 'render_panel' ),
		);

		return $panels;
	}

	/**
	 * Compact status in the "Status" box; the options themselves are in the "Extras" tab.
	 */
	public static function sidebar_status( $post_id = -1 ) {
		$contact_form = function_exists( 'wpcf7_get_current_contact_form' ) ? wpcf7_get_current_contact_form() : null;

		if ( ! $contact_form instanceof WPCF7_ContactForm ) {
			return;
		}

		$notices = array();

		if ( CF7_Coder_Settings::is_on( $contact_form, 'wpcf7_test_mode' ) ) {
			$notices[] = __( 'Test Mode is on: the form is hidden from visitors.', 'cf7-coder' );
		}

		$closed = CF7_Coder_Settings::closed_reason( $contact_form );
		if ( '' !== $closed ) {
			$notices[] = CF7_Coder_Settings::closed_reason_label( $closed, $contact_form );
		}
		?>
        <div class="misc-pub-section cf7c-sidebar">
			<?php foreach ( $notices as $notice ) : ?>
                <p class="cf7c-sidebar-notice"><?php echo esc_html( $notice ); ?></p>
			<?php endforeach; ?>
            <button type="button" class="button-link cf7c-open-extras" data-cf7c-panel="<?php echo esc_attr( self::PANEL_ID ); ?>">
				<?php esc_html_e( 'Form extras: redirect, spam protection, limits, CSS…', 'cf7-coder' ); ?>
            </button>
        </div>
		<?php
	}

	/**
	 * Prints a checkbox with an optional description aligned with the label text.
	 */
	private static function checkbox( $name, $id, $checked, $label, $toggle = '', $description = '' ) {
		printf(
			'<label for="%1$s" class="cf7c-check"><input type="checkbox" id="%1$s" name="%2$s" value="1"%3$s%4$s%5$s /><span>%6$s</span></label>',
			esc_attr( $id ),
			esc_attr( $name ),
			checked( $checked, true, false ),
			$toggle ? ' data-toggle="' . esc_attr( $toggle ) . '"' : '',
			$description ? ' aria-describedby="' . esc_attr( $id ) . '-help"' : '',
			esc_html( $label )
		);

		if ( $description ) {
			printf( '<p class="description cf7c-check-help" id="%1$s-help">%2$s</p>', esc_attr( $id ), esc_html( $description ) );
		}
	}

	/**
	 * An option that can also be on for all forms. Then it is shown checked and locked, and the
	 * value of the form itself is kept in a hidden field for the time when the common option is off.
	 */
	private static function shared_checkbox( $contact_form, $property, $name, $id, $label, $toggle = '', $description = '' ) {
		$own = CF7_Coder_Settings::is_on( $contact_form, $property );

		if ( ! CF7_Coder_Settings::is_on_for_all( $property ) ) {
			self::checkbox( $name, $id, $own, $label, $toggle, $description );

			return;
		}

		printf(
			'<label for="%1$s" class="cf7c-check"><input type="checkbox" id="%1$s" checked="checked" disabled="disabled" aria-describedby="%1$s-help" /><span>%2$s</span></label>',
			esc_attr( $id ),
			esc_html( $label )
		);

		if ( $own ) {
			printf( '<input type="hidden" name="%s" value="1" />', esc_attr( $name ) );
		}

		printf(
			'<p class="description cf7c-check-help" id="%1$s-help">%2$s%3$s</p>',
			esc_attr( $id ),
			esc_html__( 'On for all forms.', 'cf7-coder' ),
			current_user_can( 'manage_options' )
				? ' <a href="' . esc_url( self::settings_url() ) . '">' . esc_html__( 'Change in the global settings', 'cf7-coder' ) . '</a>'
				: ''
		);
	}

	/**
	 * How many submissions a spam check has stopped: 'honeypot' or 'time'.
	 */
	private static function blocked_text( $contact_form, $type, $active ) {
		$blocked = CF7_Coder_Settings::blocked( $contact_form, $type );

		if ( $contact_form->initial() || ( ! $active && ! $blocked['count'] ) ) {
			return;
		}

		/* translators: %s: number of blocked submissions */
		$text = sprintf( __( 'Blocked so far: %s', 'cf7-coder' ), number_format_i18n( $blocked['count'] ) );

		if ( $blocked['last'] ) {
			/* translators: %s: date and time */
			$text .= ' · ' . sprintf( __( 'last: %s', 'cf7-coder' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $blocked['last'] ) );
		}

		printf( '<p class="description cf7c-check-help cf7c-blocked">%s</p>', esc_html( $text ) );
	}

	private static function suboptions_open( $id, $visible ) {
		printf( '<div id="%1$s" class="cf7c-suboptions%2$s">', esc_attr( $id ), $visible ? '' : ' hidden' );
	}

	/**
	 * Minimum time of the time check.
	 */
	private static function seconds_field( $name, $id, $value ) {
		?>
        <div class="cf7c-inline">
            <label for="<?php echo esc_attr( $id ); ?>"><?php esc_html_e( 'Minimum time', 'cf7-coder' ); ?></label>
            <input type="number" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" min="1" max="60" class="small-text"
                   value="<?php echo esc_attr( $value ); ?>" />
            <span><?php esc_html_e( 'seconds after the page is opened', 'cf7-coder' ); ?></span>
        </div>
		<?php
	}

	private static function timezone_label() {
		$timezone = wp_timezone_string();

		return preg_match( '/^[+-]/', $timezone ) ? 'UTC' . $timezone : $timezone;
	}

	public static function render_panel( $contact_form ) {
		$s    = static function ( $name ) use ( $contact_form ) {
			return CF7_Coder_Settings::get( $contact_form, $name );
		};
		$on   = static function ( $name ) use ( $contact_form ) {
			return CF7_Coder_Settings::is_on( $contact_form, $name );
		};
		$id   = $contact_form->initial() ? 0 : (int) $contact_form->id();
		$sent = $id ? CF7_Coder_Settings::submission_count( $contact_form ) : 0;
		?>
        <h2><?php esc_html_e( 'Extras', 'cf7-coder' ); ?></h2>
        <fieldset class="cf7c-panel">
            <legend><?php esc_html_e( 'Additional options of this form provided by the CF7 HTML Editor plugin.', 'cf7-coder' ); ?></legend>
            <input type="hidden" name="cf7-coder-settings" value="1" />

            <div class="cf7c-card">
                <h3><?php esc_html_e( 'Availability', 'cf7-coder' ); ?></h3>
                <table class="form-table" role="presentation">
                    <tbody>
                    <tr>
                        <th scope="row"><?php esc_html_e( 'Test Mode', 'cf7-coder' ); ?></th>
                        <td>
							<?php self::checkbox( 'wpcf7-test-mode', 'wpcf7-test-mode', $on( 'wpcf7_test_mode' ), __( 'Show the form only to users who can edit it', 'cf7-coder' ), '', __( 'Visitors don\'t see the form and can\'t submit it.', 'cf7-coder' ) ); ?>
                        </td>
                    </tr>
                    <tr class="cf7c-row-field">
                        <th scope="row"><label for="wpcf7-limit-count"><?php esc_html_e( 'Submission limit', 'cf7-coder' ); ?></label></th>
                        <td>
                            <div class="cf7c-inline">
                                <input type="number" id="wpcf7-limit-count" name="wpcf7-limit-count" min="0" step="1" class="small-text"
                                       value="<?php echo esc_attr( (int) $s( 'wpcf7_limit_count' ) ); ?>" />
                                <span><?php esc_html_e( 'submissions, 0 = no limit', 'cf7-coder' ); ?></span>
                            </div>
							<?php if ( $id ) : ?>
                                <p class="description">
									<?php
									printf(
										/* translators: %d: number of sent submissions */
										esc_html__( 'Sent so far: %d', 'cf7-coder' ),
										(int) $sent
									);
									?>
                                </p>
							<?php endif; ?>
							<?php if ( $sent > 0 ) : ?>
                                <div class="cf7c-option">
									<?php self::checkbox( 'wpcf7-limit-reset', 'wpcf7-limit-reset', false, __( 'Reset the counter on save', 'cf7-coder' ) ); ?>
                                </div>
							<?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e( 'Schedule', 'cf7-coder' ); ?></th>
                        <td>
                            <div class="cf7c-columns">
                                <div>
                                    <label for="wpcf7-schedule-start"><?php esc_html_e( 'Opens', 'cf7-coder' ); ?></label>
                                    <input type="datetime-local" id="wpcf7-schedule-start" name="wpcf7-schedule-start" value="<?php echo esc_attr( $s( 'wpcf7_schedule_start' ) ); ?>" />
                                </div>
                                <div>
                                    <label for="wpcf7-schedule-end"><?php esc_html_e( 'Closes', 'cf7-coder' ); ?></label>
                                    <input type="datetime-local" id="wpcf7-schedule-end" name="wpcf7-schedule-end" value="<?php echo esc_attr( $s( 'wpcf7_schedule_end' ) ); ?>" />
                                </div>
                            </div>
                            <p class="description">
								<?php
								printf(
									/* translators: %s: site time zone */
									esc_html__( 'Leave empty for no restriction. Site time zone: %s.', 'cf7-coder' ),
									esc_html( self::timezone_label() )
								);
								?>
                                <br /><?php esc_html_e( 'The text shown when the form is closed is in the Messages tab.', 'cf7-coder' ); ?>
                            </p>
                        </td>
                    </tr>
                    </tbody>
                </table>
            </div>

            <div class="cf7c-card">
                <h3><?php esc_html_e( 'After successful submission', 'cf7-coder' ); ?></h3>
                <table class="form-table" role="presentation">
                    <tbody>
                    <tr>
                        <th scope="row"><?php esc_html_e( 'Redirect', 'cf7-coder' ); ?></th>
                        <td>
							<?php self::checkbox( 'wpcf7-redirect-enabled', 'wpcf7_redirect_enabled', $on( 'wpcf7_redirect_enabled' ), __( 'Redirect to a URL', 'cf7-coder' ), 'cf7c-redirect-options' ); ?>
							<?php self::suboptions_open( 'cf7c-redirect-options', $on( 'wpcf7_redirect_enabled' ) ); ?>
                            <div class="cf7c-field">
                                <label for="wpcf7-redirect-url"><?php esc_html_e( 'URL', 'cf7-coder' ); ?></label>
                                <input type="text" inputmode="url" id="wpcf7-redirect-url" name="wpcf7-redirect-url" class="large-text code"
                                       value="<?php echo esc_attr( str_ireplace( array( '%5B', '%5D' ), array( '[', ']' ), $s( 'wpcf7_redirect_url' ) ) ); ?>"
                                       placeholder="https://example.com/thank-you?name=[your-name]" />
                                <p class="description"><?php esc_html_e( 'Form fields can be used, e.g. ?name=[your-name]. Avoid passing personal data you don\'t need.', 'cf7-coder' ); ?></p>
                            </div>
							<?php if ( class_exists( 'ACF' ) ) : ?>
                                <div class="cf7c-field">
                                    <label for="wpcf7-redirect-acf-field"><?php esc_html_e( 'ACF field with the URL', 'cf7-coder' ); ?></label>
                                    <input type="text" id="wpcf7-redirect-acf-field" name="wpcf7-redirect-acf-field" class="regular-text"
                                           value="<?php echo esc_attr( $s( 'wpcf7_redirect_acf_field' ) ); ?>" placeholder="thank_you_url" />
                                    <p class="description"><?php esc_html_e( 'Read from the current page and used instead of the URL above.', 'cf7-coder' ); ?></p>
                                </div>
							<?php endif; ?>
                            <div class="cf7c-option">
								<?php self::checkbox( 'wpcf7-redirect-new-tab', 'wpcf7-redirect-new-tab', $on( 'wpcf7_redirect_new_tab' ), __( 'Open in a new tab', 'cf7-coder' ) ); ?>
                            </div>
                            <div class="cf7c-option">
								<?php self::checkbox( 'wpcf7-redirect-download', 'wpcf7-redirect-download', $on( 'wpcf7_redirect_download' ), __( 'Force download (the URL is a file)', 'cf7-coder' ) ); ?>
                            </div>
                            </div>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e( 'Form and message', 'cf7-coder' ); ?></th>
                        <td>
                            <div class="cf7c-option">
								<?php self::checkbox( 'wpcf7-hide-form', 'wpcf7-hide-form', $on( 'wpcf7_hide_form' ), __( 'Hide the form, show only the success message', 'cf7-coder' ) ); ?>
                            </div>
                            <div class="cf7c-option">
								<?php self::checkbox( 'wpcf7-auto-hide-message', 'wpcf7_auto_hide_message', $on( 'wpcf7_auto_hide_message' ), __( 'Auto-hide the success message', 'cf7-coder' ), 'cf7c-auto-hide-options' ); ?>
								<?php self::suboptions_open( 'cf7c-auto-hide-options', $on( 'wpcf7_auto_hide_message' ) ); ?>
                                <div class="cf7c-inline">
                                    <label for="wpcf7-auto-hide-timeout"><?php esc_html_e( 'Hide after', 'cf7-coder' ); ?></label>
                                    <input type="number" id="wpcf7-auto-hide-timeout" name="wpcf7-auto-hide-timeout" min="1" max="60" class="small-text"
                                           value="<?php echo esc_attr( (int) $s( 'wpcf7_auto_hide_timeout' ) ); ?>" />
                                    <span><?php esc_html_e( 'seconds', 'cf7-coder' ); ?></span>
                                </div>
                                <p class="description"><?php esc_html_e( 'Not applied when the form is hidden: the message stays visible.', 'cf7-coder' ); ?></p>
                                </div>
                            </div>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e( 'Analytics', 'cf7-coder' ); ?></th>
                        <td>
							<?php self::checkbox( 'wpcf7-ga-event', 'wpcf7_ga_event', $on( 'wpcf7_ga_event' ), __( 'Send a GA4 / GTM event', 'cf7-coder' ), 'cf7c-ga-options' ); ?>
							<?php self::suboptions_open( 'cf7c-ga-options', $on( 'wpcf7_ga_event' ) ); ?>
                            <div class="cf7c-field">
                                <label for="wpcf7-ga-event-name"><?php esc_html_e( 'Event name', 'cf7-coder' ); ?></label>
                                <input type="text" id="wpcf7-ga-event-name" name="wpcf7-ga-event-name" class="regular-text"
                                       value="<?php echo esc_attr( $s( 'wpcf7_ga_event_name' ) ); ?>" placeholder="cf7_form_submit" />
                            </div>
                            <div class="cf7c-field">
                                <label for="wpcf7-ga-target"><?php esc_html_e( 'Send via', 'cf7-coder' ); ?></label>
                                <select id="wpcf7-ga-target" name="wpcf7-ga-target">
									<?php
									$targets = array(
										'auto'      => __( 'Automatic: GTM if found, otherwise gtag.js', 'cf7-coder' ),
										'datalayer' => __( 'GTM (dataLayer)', 'cf7-coder' ),
										'gtag'      => __( 'GA4 (gtag.js)', 'cf7-coder' ),
									);
									foreach ( $targets as $value => $label ) {
										printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( $value ), selected( $s( 'wpcf7_ga_target' ), $value, false ), esc_html( $label ) );
									}
									?>
                                </select>
                                <p class="description">
									<?php esc_html_e( 'GTM variables: cf7FormId, cf7FormTitle.', 'cf7-coder' ); ?>
                                    <br /><?php esc_html_e( 'GA4 parameters: form_id, form_title.', 'cf7-coder' ); ?>
                                    <br />
									<?php
									printf(
										/* translators: %s: link to the WP Coder plugin */
										esc_html__( 'No GTM or GA4 on the site yet? You can add it with %s.', 'cf7-coder' ),
										'<a href="https://wordpress.org/plugins/wp-coder/" target="_blank" rel="noopener">WP Coder</a>'
									);
									?>
                                </p>
                            </div>
                            </div>
                        </td>
                    </tr>
                    </tbody>
                </table>
            </div>

            <div class="cf7c-card">
                <h3><?php esc_html_e( 'Form behavior', 'cf7-coder' ); ?></h3>
                <table class="form-table" role="presentation">
                    <tbody>
                    <tr>
                        <th scope="row"><?php esc_html_e( 'Submitting', 'cf7-coder' ); ?></th>
                        <td>
                            <div class="cf7c-option">
								<?php self::shared_checkbox( $contact_form, 'wpcf7_disable_submit', 'wpcf7-disable-submit', 'wpcf7-disable-submit', __( 'Disable the submit button while sending', 'cf7-coder' ) ); ?>
                            </div>
                            <div class="cf7c-option">
								<?php self::checkbox( 'wpcf7-scroll-to-message', 'wpcf7-scroll-to-message', $on( 'wpcf7_scroll_to_message' ), __( 'Scroll to the response message', 'cf7-coder' ) ); ?>
                            </div>
                            <div class="cf7c-option">
								<?php self::checkbox( 'wpcf7-remove-refill', 'wpcf7-remove-refill', $on( 'wpcf7_remove_refill' ), __( 'Clear the fields after a validation error', 'cf7-coder' ), '', __( 'Fields return to their default values; error messages stay visible.', 'cf7-coder' ) ); ?>
                            </div>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e( 'Pre-fill', 'cf7-coder' ); ?></th>
                        <td>
							<?php self::checkbox( 'wpcf7-prefill-url', 'wpcf7-prefill-url', $on( 'wpcf7_prefill_url' ), __( 'Fill fields from URL parameters', 'cf7-coder' ), '', __( 'Example: ?your-email=test@example.com. Hidden fields work too.', 'cf7-coder' ) ); ?>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e( 'Markup', 'cf7-coder' ); ?></th>
                        <td>
							<?php self::checkbox( 'wpcf7-remove-auto-tags', 'wpcf7-remove-auto-tags', $on( 'wpcf7_remove_auto_tags' ), __( 'Don\'t add <p> and <br> automatically', 'cf7-coder' ), '', __( 'Tags you write in the editor are kept.', 'cf7-coder' ) ); ?>
                        </td>
                    </tr>
                    </tbody>
                </table>
            </div>

            <div class="cf7c-card">
                <h3><?php esc_html_e( 'Spam protection', 'cf7-coder' ); ?></h3>
                <table class="form-table" role="presentation">
                    <tbody>
                    <tr>
                        <th scope="row"><?php esc_html_e( 'Honeypot', 'cf7-coder' ); ?></th>
                        <td>
							<?php self::shared_checkbox( $contact_form, 'wpcf7_honeypot', 'wpcf7-honeypot', 'wpcf7-honeypot', __( 'Add a hidden trap field', 'cf7-coder' ), '', __( 'People don\'t see it. Bots fill it in and are marked as spam.', 'cf7-coder' ) ); ?>
							<?php self::blocked_text( $contact_form, 'honeypot', CF7_Coder_Settings::is_active( $contact_form, 'wpcf7_honeypot' ) ); ?>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e( 'Time check', 'cf7-coder' ); ?></th>
                        <td>
							<?php self::shared_checkbox( $contact_form, 'wpcf7_time_trap', 'wpcf7-time-trap', 'wpcf7-time-trap', __( 'Reject forms submitted too quickly', 'cf7-coder' ), 'cf7c-time-trap-options', __( 'Submissions without JavaScript are also marked as spam.', 'cf7-coder' ) ); ?>
							<?php if ( CF7_Coder_Settings::is_on_for_all( 'wpcf7_time_trap' ) ) : ?>
                                <input type="hidden" name="wpcf7-time-trap-seconds" value="<?php echo esc_attr( (int) $s( 'wpcf7_time_trap_seconds' ) ); ?>" />
							<?php else : ?>
								<?php self::suboptions_open( 'cf7c-time-trap-options', $on( 'wpcf7_time_trap' ) ); ?>
								<?php self::seconds_field( 'wpcf7-time-trap-seconds', 'wpcf7-time-trap-seconds', (int) $s( 'wpcf7_time_trap_seconds' ) ); ?>
                                </div>
							<?php endif; ?>
							<?php self::blocked_text( $contact_form, 'time', CF7_Coder_Settings::is_active( $contact_form, 'wpcf7_time_trap' ) ); ?>
                        </td>
                    </tr>
                    </tbody>
                </table>
                <p class="cf7c-card-note"><?php esc_html_e( 'The reason why a submission is spam is saved in the Flamingo plugin, if installed.', 'cf7-coder' ); ?></p>
            </div>

            <div class="cf7c-card">
                <h3><label for="wpcf7-custom-css"><?php esc_html_e( 'Custom CSS', 'cf7-coder' ); ?></label></h3>
                <div class="cf7c-card-body">
                    <p class="description">
						<?php
						printf(
							/* translators: %s: {form} placeholder */
							esc_html__( 'Loaded only on pages with this form. Write %s to select this form.', 'cf7-coder' ),
							'<code>{form}</code>'
						);
						?>
                    </p>
                    <textarea id="wpcf7-custom-css" name="wpcf7-custom-css" class="large-text code" rows="10" placeholder="{form} .wpcf7-submit { background: #2271b1; }"><?php echo esc_textarea( $s( 'wpcf7_custom_css' ) ); ?></textarea>
                </div>
            </div>

			<?php if ( current_user_can( 'manage_options' ) ) : ?>
                <p class="cf7c-panel-footer">
                    <a href="<?php echo esc_url( self::settings_url() ); ?>"><?php esc_html_e( 'Global settings (all forms)', 'cf7-coder' ); ?></a>
                </p>
			<?php endif; ?>
			<?php self::related_tools(); ?>
        </fieldset>
		<?php
	}

	/** Other tools of the author: plain links, nothing is loaded from other sites. */
	private static function related_tools() {
		?>
        <p class="cf7c-panel-footer">
			<?php
			printf(
				/* translators: %s: link to the WP Coder plugin */
				esc_html__( 'Need CSS, JavaScript or PHP outside the form? Try %s.', 'cf7-coder' ),
				'<a href="https://wordpress.org/plugins/wp-coder/" target="_blank" rel="noopener">WP Coder</a>'
			);
			?>
            <br />
			<?php
			printf(
				/* translators: 1: link to the extension for Chrome, 2: link to the extension for Firefox */
				esc_html__( 'Check the SEO of your contact page with the Soft SEO extension for %1$s or %2$s.', 'cf7-coder' ),
				'<a href="https://chromewebstore.google.com/detail/soft-seo/dfilfogoaanmpjjlifgkbjlolclpbgcf" target="_blank" rel="noopener">Chrome</a>',
				'<a href="https://addons.mozilla.org/firefox/addon/soft-seo/" target="_blank" rel="noopener">Firefox</a>'
			);
			?>
        </p>
		<?php
	}

	/* ---------- List of forms ---------- */

	/**
	 * Adds the "Status" column to the list of forms (Contact Form 7 6.2+ can show custom columns).
	 */
	public static function list_screen( $screen ) {
		global $plugin_page;

		if ( 'wpcf7' !== $plugin_page || self::is_editor_screen() || ! defined( 'WPCF7_VERSION' ) || version_compare( WPCF7_VERSION, '6.2', '<' ) ) {
			return;
		}

		add_filter( "manage_{$screen->id}_columns", array( __CLASS__, 'list_columns' ) );
	}

	public static function list_columns( $columns ) {
		$status = array( 'cf7c-status' => __( 'Status', 'cf7-coder' ) );
		$after  = array_search( 'title', array_keys( $columns ), true );

		if ( false === $after ) {
			return $columns + $status;
		}

		return array_slice( $columns, 0, $after + 1, true ) + $status + array_slice( $columns, $after + 1, null, true );
	}

	public static function status_column( $column, $form_id ) {
		if ( 'cf7c-status' !== $column ) {
			return;
		}

		// wpcf7_contact_form() also makes the form the current one: put the previous one back.
		$current      = wpcf7_get_current_contact_form();
		$contact_form = wpcf7_contact_form( $form_id );
		WPCF7_ContactForm::get_instance( $current );

		if ( ! $contact_form ) {
			return;
		}

		$limit  = (int) CF7_Coder_Settings::get( $contact_form, 'wpcf7_limit_count' );
		$closed = CF7_Coder_Settings::closed_reason( $contact_form );
		$end    = CF7_Coder_Settings::get( $contact_form, 'wpcf7_schedule_end' );

		if ( CF7_Coder_Settings::is_on( $contact_form, 'wpcf7_test_mode' ) ) {
			printf( '<span class="cf7c-state is-test">%s</span>', esc_html__( 'Test Mode: hidden from visitors', 'cf7-coder' ) );
		}

		if ( '' !== $closed ) {
			printf( '<span class="cf7c-state is-closed">%s</span>', esc_html( CF7_Coder_Settings::closed_reason_label( $closed, $contact_form ) ) );
		} elseif ( ! CF7_Coder_Settings::is_on( $contact_form, 'wpcf7_test_mode' ) ) {
			printf( '<span class="cf7c-state is-open">%s</span>', esc_html__( 'Open', 'cf7-coder' ) );
		}

		if ( $limit > 0 && 'limit' !== $closed ) {
			/* translators: 1: number of sent submissions, 2: maximum number of submissions */
			printf( '<span class="cf7c-state-note">%s</span>', esc_html( sprintf( __( 'Sent %1$s of %2$s', 'cf7-coder' ), number_format_i18n( CF7_Coder_Settings::submission_count( $contact_form ) ), number_format_i18n( $limit ) ) ) );
		}

		if ( '' === $closed && $end ) {
			/* translators: %s: date and time */
			printf( '<span class="cf7c-state-note">%s</span>', esc_html( sprintf( __( 'Closes on %s', 'cf7-coder' ), CF7_Coder_Settings::format_datetime( $end ) ) ) );
		}
	}

	/* ---------- Global settings page ---------- */

	private static function parent_menu_slug() {
		global $admin_page_hooks;

		// CF7 6.2+ has the Dashboard as the top-level menu; older versions use "wpcf7".
		return isset( $admin_page_hooks['wpcf7-dashboard'] ) ? 'wpcf7-dashboard' : 'wpcf7';
	}

	public static function settings_url() {
		return admin_url( 'admin.php?page=' . self::SETTINGS_PAGE );
	}

	public static function settings_menu() {
		add_submenu_page(
			self::parent_menu_slug(),
			__( 'HTML Editor Settings', 'cf7-coder' ),
			__( 'HTML Editor', 'cf7-coder' ),
			'manage_options',
			self::SETTINGS_PAGE,
			array( __CLASS__, 'render_settings_page' )
		);
	}

	public static function register_settings() {
		register_setting( 'cf7_coder', CF7_Coder_Settings::GLOBAL_ASSETS, array(
			'type'              => 'string',
			'default'           => '',
			'sanitize_callback' => static function ( $value ) {
				return empty( $value ) ? '' : '1';
			},
		) );

		register_setting( 'cf7_coder', CF7_Coder_Settings::ALL_FORMS, array(
			'type'              => 'array',
			'sanitize_callback' => array( 'CF7_Coder_Settings', 'sanitize_all_forms' ),
		) );
	}

	public static function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$all  = CF7_Coder_Settings::all_forms();
		$name = CF7_Coder_Settings::ALL_FORMS;
		?>
        <div class="wrap cf7c-settings">
            <h1><?php esc_html_e( 'HTML Editor for Contact Form 7', 'cf7-coder' ); ?></h1>
			<?php settings_errors(); ?>
            <p>
				<?php esc_html_e( 'These settings apply to all forms. The options of a single form are in the "Extras" tab of its editor.', 'cf7-coder' ); ?>
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=wpcf7' ) ); ?>"><?php esc_html_e( 'Go to the forms', 'cf7-coder' ); ?></a>
            </p>
            <form method="post" action="options.php">
				<?php settings_fields( 'cf7_coder' ); ?>
                <div class="cf7c-card">
                    <h2><?php esc_html_e( 'On in all forms', 'cf7-coder' ); ?></h2>
                    <table class="form-table" role="presentation">
                        <tbody>
                        <tr>
                            <th scope="row"><?php esc_html_e( 'Submitting', 'cf7-coder' ); ?></th>
                            <td>
								<?php self::checkbox( $name . '[disable_submit]', 'cf7-coder-all-disable-submit', ! empty( $all['disable_submit'] ), __( 'Disable the submit button while sending', 'cf7-coder' ) ); ?>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e( 'Honeypot', 'cf7-coder' ); ?></th>
                            <td>
								<?php self::checkbox( $name . '[honeypot]', 'cf7-coder-all-honeypot', ! empty( $all['honeypot'] ), __( 'Add a hidden trap field', 'cf7-coder' ), '', __( 'People don\'t see it. Bots fill it in and are marked as spam.', 'cf7-coder' ) ); ?>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e( 'Time check', 'cf7-coder' ); ?></th>
                            <td>
								<?php self::checkbox( $name . '[time_trap]', 'cf7-coder-all-time-trap', ! empty( $all['time_trap'] ), __( 'Reject forms submitted too quickly', 'cf7-coder' ), 'cf7c-all-time-trap-options', __( 'Submissions without JavaScript are also marked as spam.', 'cf7-coder' ) ); ?>
								<?php self::suboptions_open( 'cf7c-all-time-trap-options', ! empty( $all['time_trap'] ) ); ?>
								<?php self::seconds_field( $name . '[time_trap_seconds]', 'cf7-coder-all-time-trap-seconds', (int) $all['time_trap_seconds'] ); ?>
                                </div>
                            </td>
                        </tr>
                        </tbody>
                    </table>
                    <p class="cf7c-card-note"><?php esc_html_e( 'An option that is off here can be switched on for a single form. If the site uses a page cache, clear it after saving.', 'cf7-coder' ); ?></p>
                </div>
                <div class="cf7c-card">
                    <h2><?php esc_html_e( 'Performance', 'cf7-coder' ); ?></h2>
                    <table class="form-table" role="presentation">
                        <tbody>
                        <tr>
                            <th scope="row"><?php esc_html_e( 'Scripts and styles', 'cf7-coder' ); ?></th>
                            <td>
								<?php self::checkbox( CF7_Coder_Settings::GLOBAL_ASSETS, 'cf7-coder-load-assets', CF7_Coder_Settings::load_assets_only_with_form(), __( 'Load only on pages with a contact form', 'cf7-coder' ), '', __( 'Other pages load faster: Contact Form 7, reCAPTCHA and Turnstile files are added only where the [contact-form-7] shortcode is used.', 'cf7-coder' ) ); ?>
                            </td>
                        </tr>
                        </tbody>
                    </table>
                </div>
				<?php submit_button(); ?>
            </form>
			<?php self::related_tools(); ?>
        </div>
		<?php
	}

	public static function action_links( $links ) {
		array_unshift(
			$links,
			sprintf( '<a href="%s">%s</a>', esc_url( self::settings_url() ), esc_html__( 'Settings', 'cf7-coder' ) )
		);

		return $links;
	}
}
