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
		if ( ! self::is_editor_screen() ) {
			return;
		}

		$contact_form = function_exists( 'wpcf7_get_current_contact_form' ) ? wpcf7_get_current_contact_form() : null;

		// Returns false when the user disabled syntax highlighting in their profile.
		$html_settings = wp_enqueue_code_editor( array( 'type' => 'text/html' ) );
		$css_settings  = $html_settings ? wp_get_code_editor_settings( array( 'type' => 'text/css' ) ) : false;

		$deps = array( 'jquery' );
		if ( $html_settings ) {
			$deps = array_merge( $deps, array( 'underscore', 'code-editor' ) );
		}

		wp_enqueue_style( 'coder-wpcf7', CF7_CODER_URL . 'assets/style.css', $html_settings ? array( 'code-editor' ) : array(), CF7_CODER_VERSION );
		wp_enqueue_style( 'coder-wpcf7-matirial', CF7_CODER_URL . 'assets/material.css', array( 'coder-wpcf7' ), CF7_CODER_VERSION );
		wp_enqueue_script( 'coder-wpcf7', CF7_CODER_URL . 'assets/script.js', $deps, CF7_CODER_VERSION, true );

		$tag_types  = array();
		$name_types = array();

		if ( class_exists( 'WPCF7_FormTagsManager' ) ) {
			$manager    = WPCF7_FormTagsManager::get_instance();
			$tag_types  = array_values( $manager->collect_tag_types() );
			$name_types = array_values( $manager->collect_tag_types( 'name-attr' ) );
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
			'panelId'     => self::PANEL_ID,
			'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
			'nonce'       => wp_create_nonce( 'cf7_coder_save_pref' ),
			'i18n'        => array(
				'fullscreen'     => __( 'Fullscreen', 'cf7-coder' ),
				'exitFullscreen' => __( 'Exit fullscreen', 'cf7-coder' ),
				'darkTheme'      => __( 'Dark theme', 'cf7-coder' ),
				'hint'           => __( 'Ctrl+Space: autocomplete · type [ for form-tags · F11: fullscreen', 'cf7-coder' ),
				'mailHint'       => __( 'Type [ for mail-tags · F11: fullscreen', 'cf7-coder' ),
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

	private static function tooltip( $text ) {
		return sprintf( ' <sup class="has-tooltip on-right" data-tooltip="%s">ℹ</sup>', esc_attr( $text ) );
	}

	private static function checkbox( $name, $id, $checked, $label, $toggle = '' ) {
		printf(
			'<label for="%1$s"><input type="checkbox" id="%1$s" name="%2$s" value="1"%3$s%4$s /> %5$s</label>',
			esc_attr( $id ),
			esc_attr( $name ),
			checked( $checked, true, false ),
			$toggle ? ' data-toggle="' . esc_attr( $toggle ) . '"' : '',
			esc_html( $label )
		);
	}

	private static function suboptions_open( $id, $visible ) {
		printf( '<div id="%1$s" class="cf7c-suboptions%2$s">', esc_attr( $id ), $visible ? '' : ' hidden' );
	}

	public static function render_panel( $contact_form ) {
		$s   = static function ( $name ) use ( $contact_form ) {
			return CF7_Coder_Settings::get( $contact_form, $name );
		};
		$on  = static function ( $name ) use ( $contact_form ) {
			return CF7_Coder_Settings::is_on( $contact_form, $name );
		};
		$id  = $contact_form->initial() ? 0 : (int) $contact_form->id();
		$tip = array( __CLASS__, 'tooltip' );
		?>
        <h2><?php esc_html_e( 'Extras', 'cf7-coder' ); ?></h2>
        <fieldset class="cf7c-panel">
            <legend><?php esc_html_e( 'Additional options of this form provided by the CF7 HTML Editor plugin.', 'cf7-coder' ); ?></legend>
            <input type="hidden" name="cf7-coder-settings" value="1" />

            <h3><?php esc_html_e( 'Availability', 'cf7-coder' ); ?></h3>
            <table class="form-table" role="presentation">
                <tbody>
                <tr>
                    <th scope="row"><?php esc_html_e( 'Test Mode', 'cf7-coder' ); ?></th>
                    <td>
						<?php self::checkbox( 'wpcf7-test-mode', 'wpcf7-test-mode', $on( 'wpcf7_test_mode' ), __( 'Show the form only to users who can edit it', 'cf7-coder' ) ); ?>
						<?php echo call_user_func( $tip, __( 'Visitors see nothing and their submissions are rejected. Use it to test the form on a live page.', 'cf7-coder' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="wpcf7-limit-count"><?php esc_html_e( 'Submission limit', 'cf7-coder' ); ?></label></th>
                    <td>
                        <input type="number" id="wpcf7-limit-count" name="wpcf7-limit-count" min="0" step="1" class="small-text"
                               value="<?php echo esc_attr( (int) $s( 'wpcf7_limit_count' ) ); ?>" />
						<?php esc_html_e( '0 = unlimited', 'cf7-coder' ); ?>
						<?php if ( $id ) : ?>
                            <p class="description">
								<?php
								printf(
									/* translators: %d: number of sent submissions */
									esc_html__( 'Submissions sent so far: %d.', 'cf7-coder' ),
									(int) CF7_Coder_Settings::submission_count( $contact_form )
								);
								?>
                                <label for="wpcf7-limit-reset"><input type="checkbox" id="wpcf7-limit-reset" name="wpcf7-limit-reset" value="1" /> <?php esc_html_e( 'Reset the counter on save', 'cf7-coder' ); ?></label>
                            </p>
						<?php endif; ?>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><?php esc_html_e( 'Schedule', 'cf7-coder' ); ?></th>
                    <td>
                        <label for="wpcf7-schedule-start"><?php esc_html_e( 'Open from', 'cf7-coder' ); ?></label>
                        <input type="datetime-local" id="wpcf7-schedule-start" name="wpcf7-schedule-start" value="<?php echo esc_attr( $s( 'wpcf7_schedule_start' ) ); ?>" />
                        <label for="wpcf7-schedule-end"><?php esc_html_e( 'until', 'cf7-coder' ); ?></label>
                        <input type="datetime-local" id="wpcf7-schedule-end" name="wpcf7-schedule-end" value="<?php echo esc_attr( $s( 'wpcf7_schedule_end' ) ); ?>" />
                        <p class="description">
							<?php
							printf(
								/* translators: %s: site time zone */
								esc_html__( 'Site time zone: %s. Leave empty for no restriction. The text shown when the form is closed can be changed in the Messages tab.', 'cf7-coder' ),
								esc_html( wp_timezone_string() )
							);
							?>
                        </p>
                    </td>
                </tr>
                </tbody>
            </table>

            <h3><?php esc_html_e( 'After successful submission', 'cf7-coder' ); ?></h3>
            <table class="form-table" role="presentation">
                <tbody>
                <tr>
                    <th scope="row"><?php esc_html_e( 'Redirect', 'cf7-coder' ); ?></th>
                    <td>
						<?php self::checkbox( 'wpcf7-redirect-enabled', 'wpcf7_redirect_enabled', $on( 'wpcf7_redirect_enabled' ), __( 'Redirect to a URL', 'cf7-coder' ), 'cf7c-redirect-options' ); ?>
						<?php self::suboptions_open( 'cf7c-redirect-options', $on( 'wpcf7_redirect_enabled' ) ); ?>
                        <p>
                            <input type="text" inputmode="url" id="wpcf7-redirect-url" name="wpcf7-redirect-url" class="large-text code"
                                   value="<?php echo esc_attr( str_ireplace( array( '%5B', '%5D' ), array( '[', ']' ), $s( 'wpcf7_redirect_url' ) ) ); ?>"
                                   placeholder="https://example.com/thank-you?name=[your-name]" />
                        </p>
                        <p class="description"><?php esc_html_e( 'Form fields can be used in the URL, e.g. ?name=[your-name]. Values are URL-encoded. Avoid passing personal data you don\'t need.', 'cf7-coder' ); ?></p>
						<?php if ( class_exists( 'ACF' ) ) : ?>
                            <p>
                                <label for="wpcf7-redirect-acf-field"><?php esc_html_e( 'ACF field with the URL (from the current page, overrides the URL above):', 'cf7-coder' ); ?></label><br />
                                <input type="text" id="wpcf7-redirect-acf-field" name="wpcf7-redirect-acf-field" class="regular-text"
                                       value="<?php echo esc_attr( $s( 'wpcf7_redirect_acf_field' ) ); ?>" placeholder="thank_you_url" />
                            </p>
						<?php endif; ?>
                        <p><?php self::checkbox( 'wpcf7-redirect-new-tab', 'wpcf7-redirect-new-tab', $on( 'wpcf7_redirect_new_tab' ), __( 'Open in a new tab', 'cf7-coder' ) ); ?></p>
                        <p><?php self::checkbox( 'wpcf7-redirect-download', 'wpcf7-redirect-download', $on( 'wpcf7_redirect_download' ), __( 'Force download (the URL is a file)', 'cf7-coder' ) ); ?></p>
                        </div>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><?php esc_html_e( 'Form', 'cf7-coder' ); ?></th>
                    <td>
                        <p><?php self::checkbox( 'wpcf7-hide-form', 'wpcf7-hide-form', $on( 'wpcf7_hide_form' ), __( 'Hide the form, show only the success message', 'cf7-coder' ) ); ?></p>
                        <div>
							<?php self::checkbox( 'wpcf7-auto-hide-message', 'wpcf7_auto_hide_message', $on( 'wpcf7_auto_hide_message' ), __( 'Auto-hide the success message', 'cf7-coder' ), 'cf7c-auto-hide-options' ); ?>
							<?php self::suboptions_open( 'cf7c-auto-hide-options', $on( 'wpcf7_auto_hide_message' ) ); ?>
                            <label for="wpcf7-auto-hide-timeout"><?php esc_html_e( 'after', 'cf7-coder' ); ?></label>
                            <input type="number" id="wpcf7-auto-hide-timeout" name="wpcf7-auto-hide-timeout" min="1" max="60" class="small-text"
                                   value="<?php echo esc_attr( (int) $s( 'wpcf7_auto_hide_timeout' ) ); ?>" />
							<?php esc_html_e( 'seconds', 'cf7-coder' ); ?>
                            </div>
                        </div>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><?php esc_html_e( 'Analytics', 'cf7-coder' ); ?></th>
                    <td>
						<?php self::checkbox( 'wpcf7-ga-event', 'wpcf7_ga_event', $on( 'wpcf7_ga_event' ), __( 'Send a GA4 / GTM event', 'cf7-coder' ), 'cf7c-ga-options' ); ?>
						<?php self::suboptions_open( 'cf7c-ga-options', $on( 'wpcf7_ga_event' ) ); ?>
                        <p>
                            <label for="wpcf7-ga-event-name"><?php esc_html_e( 'Event name', 'cf7-coder' ); ?></label>
                            <input type="text" id="wpcf7-ga-event-name" name="wpcf7-ga-event-name" class="regular-text"
                                   value="<?php echo esc_attr( $s( 'wpcf7_ga_event_name' ) ); ?>" placeholder="cf7_form_submit" />
                        </p>
                        <p>
                            <label for="wpcf7-ga-target"><?php esc_html_e( 'Send via', 'cf7-coder' ); ?></label>
                            <select id="wpcf7-ga-target" name="wpcf7-ga-target">
								<?php
								$targets = array(
									'auto'      => __( 'Auto: GTM dataLayer if GTM is on the page, otherwise gtag.js', 'cf7-coder' ),
									'datalayer' => __( 'GTM dataLayer.push()', 'cf7-coder' ),
									'gtag'      => __( 'GA4 gtag("event")', 'cf7-coder' ),
								);
								foreach ( $targets as $value => $label ) {
									printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( $value ), selected( $s( 'wpcf7_ga_target' ), $value, false ), esc_html( $label ) );
								}
								?>
                            </select>
                        </p>
                        <p class="description"><?php esc_html_e( 'dataLayer: { event, cf7FormId, cf7FormTitle }. gtag: event with form_id and form_title parameters.', 'cf7-coder' ); ?></p>
                        </div>
                    </td>
                </tr>
                </tbody>
            </table>

            <h3><?php esc_html_e( 'Form behavior', 'cf7-coder' ); ?></h3>
            <table class="form-table" role="presentation">
                <tbody>
                <tr>
                    <th scope="row"><?php esc_html_e( 'Markup', 'cf7-coder' ); ?></th>
                    <td>
						<?php self::checkbox( 'wpcf7-remove-auto-tags', 'wpcf7-remove-auto-tags', $on( 'wpcf7_remove_auto_tags' ), __( 'Don\'t add <p> and <br> automatically', 'cf7-coder' ) ); ?>
						<?php echo call_user_func( $tip, __( 'Disables the automatic paragraphs of Contact Form 7. Tags you write in the editor are kept.', 'cf7-coder' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><?php esc_html_e( 'Submitting', 'cf7-coder' ); ?></th>
                    <td>
                        <p><?php self::checkbox( 'wpcf7-disable-submit', 'wpcf7-disable-submit', $on( 'wpcf7_disable_submit' ), __( 'Disable the submit button while sending', 'cf7-coder' ) ); ?></p>
                        <p><?php self::checkbox( 'wpcf7-scroll-to-message', 'wpcf7-scroll-to-message', $on( 'wpcf7_scroll_to_message' ), __( 'Scroll to the response message', 'cf7-coder' ) ); ?></p>
                        <p>
							<?php self::checkbox( 'wpcf7-remove-refill', 'wpcf7-remove-refill', $on( 'wpcf7_remove_refill' ), __( 'Clear the fields after a validation error', 'cf7-coder' ) ); ?>
							<?php echo call_user_func( $tip, __( 'Fields return to their default (or pre-filled) values; error messages stay visible.', 'cf7-coder' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                        </p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><?php esc_html_e( 'Pre-fill', 'cf7-coder' ); ?></th>
                    <td>
						<?php self::checkbox( 'wpcf7-prefill-url', 'wpcf7-prefill-url', $on( 'wpcf7_prefill_url' ), __( 'Fill fields from URL parameters', 'cf7-coder' ) ); ?>
                        <p class="description"><?php esc_html_e( 'Example: ?your-email=test@example.com&utm=newsletter (hidden fields work too).', 'cf7-coder' ); ?></p>
                    </td>
                </tr>
                </tbody>
            </table>

            <h3><?php esc_html_e( 'Spam protection', 'cf7-coder' ); ?></h3>
            <table class="form-table" role="presentation">
                <tbody>
                <tr>
                    <th scope="row"><?php esc_html_e( 'Honeypot', 'cf7-coder' ); ?></th>
                    <td>
						<?php self::checkbox( 'wpcf7-honeypot', 'wpcf7-honeypot', $on( 'wpcf7_honeypot' ), __( 'Add a hidden trap field', 'cf7-coder' ) ); ?>
						<?php echo call_user_func( $tip, __( 'People don\'t see the field; bots fill it in and the submission is marked as spam.', 'cf7-coder' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><?php esc_html_e( 'Time check', 'cf7-coder' ); ?></th>
                    <td>
						<?php self::checkbox( 'wpcf7-time-trap', 'wpcf7-time-trap', $on( 'wpcf7_time_trap' ), __( 'Reject forms submitted faster than', 'cf7-coder' ), 'cf7c-time-trap-options' ); ?>
						<?php self::suboptions_open( 'cf7c-time-trap-options', $on( 'wpcf7_time_trap' ) ); ?>
                        <input type="number" id="wpcf7-time-trap-seconds" name="wpcf7-time-trap-seconds" min="1" max="60" class="small-text"
                               value="<?php echo esc_attr( (int) $s( 'wpcf7_time_trap_seconds' ) ); ?>" />
						<?php esc_html_e( 'seconds after the page is opened', 'cf7-coder' ); ?>
                        </div>
                        <p class="description"><?php esc_html_e( 'Requires JavaScript: submissions without it are marked as spam. Spam reasons are saved in Flamingo, if installed.', 'cf7-coder' ); ?></p>
                    </td>
                </tr>
                </tbody>
            </table>

            <h3><label for="wpcf7-custom-css"><?php esc_html_e( 'Custom CSS', 'cf7-coder' ); ?></label></h3>
            <p class="description">
				<?php
				if ( $id ) {
					printf(
						/* translators: 1: {form} placeholder, 2: CSS selector of the form */
						esc_html__( 'Loaded only on pages with this form. Use %1$s to target this form: it is replaced with %2$s.', 'cf7-coder' ),
						'<code>{form}</code>',
						'<code>' . esc_html( '.wpcf7[data-wpcf7-id="' . $id . '"]' ) . '</code>'
					);
				} else {
					printf(
						/* translators: %s: {form} placeholder */
						esc_html__( 'Loaded only on pages with this form. Use %s to target this form.', 'cf7-coder' ),
						'<code>{form}</code>'
					);
				}
				?>
            </p>
            <textarea id="wpcf7-custom-css" name="wpcf7-custom-css" class="large-text code" rows="10" placeholder="{form} .wpcf7-submit { background: #2271b1; }"><?php echo esc_textarea( $s( 'wpcf7_custom_css' ) ); ?></textarea>

            <p class="cf7c-panel-footer">
				<?php if ( current_user_can( 'manage_options' ) ) : ?>
                    <a href="<?php echo esc_url( self::settings_url() ); ?>"><?php esc_html_e( 'Global settings (all forms)', 'cf7-coder' ); ?></a> ·
				<?php endif; ?>
                <a href="https://wordpress.org/plugins/wp-coder/" target="_blank" rel="noopener"><?php esc_html_e( 'Check out WP Coder – advanced code injection', 'cf7-coder' ); ?></a>
            </p>
        </fieldset>
		<?php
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
	}

	public static function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
        <div class="wrap">
            <h1><?php esc_html_e( 'HTML Editor for Contact Form 7', 'cf7-coder' ); ?></h1>
            <form method="post" action="options.php">
				<?php settings_fields( 'cf7_coder' ); ?>
                <table class="form-table" role="presentation">
                    <tbody>
                    <tr>
                        <th scope="row"><?php esc_html_e( 'Contact Form 7 assets', 'cf7-coder' ); ?></th>
                        <td>
                            <label for="cf7-coder-load-assets">
                                <input type="checkbox" id="cf7-coder-load-assets" name="<?php echo esc_attr( CF7_Coder_Settings::GLOBAL_ASSETS ); ?>" value="1" <?php checked( CF7_Coder_Settings::load_assets_only_with_form() ); ?> />
								<?php esc_html_e( 'Load scripts and styles only on pages with a contact form', 'cf7-coder' ); ?>
                            </label>
                            <p class="description"><?php esc_html_e( 'Applies to all forms. Contact Form 7, reCAPTCHA and Turnstile assets are added only where the [contact-form-7] shortcode is used.', 'cf7-coder' ); ?></p>
                        </td>
                    </tr>
                    </tbody>
                </table>
                <p><?php esc_html_e( 'Options of each form are in the "Extras" tab of the form editor.', 'cf7-coder' ); ?></p>
				<?php submit_button(); ?>
            </form>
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
