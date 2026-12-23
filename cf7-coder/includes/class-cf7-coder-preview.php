<?php
/**
 * Preview of a form with unsaved changes: a front-end page with the styles of the theme,
 * opened in a dialog of the form editor.
 *
 * @package CF7_Coder
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CF7_Coder_Preview {

	const PARAM  = 'cf7_coder_preview';
	const ACTION = 'cf7_coder_preview';

	public static function init() {
		if ( ! self::is_request() ) {
			return;
		}

		add_filter( 'show_admin_bar', '__return_false' );
		add_action( 'template_redirect', array( __CLASS__, 'render' ), 1 );
	}

	private static function is_request() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The nonce is checked in render().
		return ! empty( $_GET[ self::PARAM ] ) && ! is_admin();
	}

	/**
	 * Data for assets/script.js.
	 */
	public static function config( $contact_form ) {
		return array(
			// The scheme of the admin page: the browser blocks an http page inside an https one.
			'url'   => set_url_scheme( add_query_arg( self::PARAM, '1', home_url( '/' ) ) ),
			'nonce' => wp_create_nonce( self::ACTION ),
			'post'  => $contact_form instanceof WPCF7_ContactForm && ! $contact_form->initial() ? (int) $contact_form->id() : 0,
		);
	}

	public static function render() {
		$nonce   = isset( $_POST['cf7c-nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['cf7c-nonce'] ) ) : '';
		$post_id = isset( $_POST['cf7c-post'] ) ? absint( $_POST['cf7c-post'] ) : 0;
		$allowed = $post_id
			? current_user_can( 'wpcf7_edit_contact_form', $post_id )
			: current_user_can( 'wpcf7_edit_contact_forms' );

		if ( ! $allowed || ! wp_verify_nonce( $nonce, self::ACTION ) ) {
			wp_die( esc_html__( 'The preview is not available. Reload the form editor and try again.', 'cf7-coder' ), '', array( 'response' => 403 ) );
		}

		$form = $post_id ? wpcf7_contact_form( $post_id ) : WPCF7_ContactForm::get_template();

		if ( ! $form instanceof WPCF7_ContactForm ) {
			wp_die( esc_html__( 'The form is not found.', 'cf7-coder' ), '', array( 'response' => 404 ) );
		}

		// The same filters as on saving. Nothing is written to the database.
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized by wpcf7_sanitize_form() and sanitize_css().
		$form->set_properties( array(
			'form'                   => wpcf7_sanitize_form( isset( $_POST['cf7c-form'] ) ? (string) wp_unslash( $_POST['cf7c-form'] ) : '' ),
			'wpcf7_custom_css'       => CF7_Coder_Settings::sanitize_css( isset( $_POST['cf7c-css'] ) ? (string) wp_unslash( $_POST['cf7c-css'] ) : '' ),
			'wpcf7_remove_auto_tags' => empty( $_POST['cf7c-no-autop'] ) ? '' : '1',
		) );
		// phpcs:enable

		if ( CF7_Coder_Settings::load_assets_only_with_form() ) {
			CF7_Coder_Frontend::enqueue_cf7_assets();
		}

		// Before wp_head(), like in block themes: the form adds its scripts and styles to the page.
		$html = CF7_Coder_Frontend::custom_css( $form ) . $form->form_html();

		add_filter( 'wp_robots', 'wp_robots_no_robots' );
		nocache_headers();
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<style>
.cf7c-preview-form { box-sizing: border-box; max-width: 800px; margin: 0 auto; padding: 24px; }
.cf7c-preview-note { position: fixed; z-index: 99999; left: 0; right: 0; bottom: 0; margin: 0; padding: 12px 16px; background: #1d2327; color: #fff; font: 14px/20px sans-serif; text-align: center; }
</style>
<script>
// Nothing is sent from the preview: stop the submission before Contact Form 7 sees it.
window.addEventListener( 'submit', function ( event ) {
	event.preventDefault();
	event.stopImmediatePropagation();
	document.querySelector( '.cf7c-preview-note' ).hidden = false;
}, true );
HTMLFormElement.prototype.submit = function () {};
</script>
<?php wp_head(); ?>
</head>
<body <?php body_class( 'cf7c-preview' ); ?>>
<main class="cf7c-preview-form entry-content">
<?php echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Rendered by Contact Form 7. ?>
</main>
<p class="cf7c-preview-note" role="status" hidden><?php esc_html_e( 'This is a preview: the form is not sent.', 'cf7-coder' ); ?></p>
<?php wp_footer(); ?>
</body>
</html>
		<?php
		exit;
	}
}
