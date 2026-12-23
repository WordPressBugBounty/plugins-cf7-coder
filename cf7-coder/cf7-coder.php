<?php
/**
 * Plugin Name:       CF7 HTML Editor
 * Plugin URI:        https://wordpress.org/cf7-coder
 * Description:       Add HTML editor to Contact Form 7.
 * Version:           2.0
 * Requires Plugins:  contact-form-7
 * Author:            Wow-Company
 * Author URI:        https://wow-estore.com/
 * License:           GPL-2.0+
 * License URI:       http://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain:       cf7-coder
 * Domain Path:       /languages
 *
 * PHP version 7.4
 *
 * @category    Wordpress_Plugin
 * @package     Wow_Plugin
 * @copyright   2021 Wow-Company
 * @license     GNU Public License
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit();
}

define( 'CF7_CODER_VERSION', '2.0' );
define( 'CF7_CODER_FILE', __FILE__ );
define( 'CF7_CODER_DIR', plugin_dir_path( __FILE__ ) );
define( 'CF7_CODER_URL', plugin_dir_url( __FILE__ ) );

add_action( 'plugins_loaded', 'wpcf7_coder_load', 999 );
function wpcf7_coder_load() {
	if ( ! class_exists( 'WPCF7' ) ) {
		// The plugin stays active and waits: otherwise its protections (Test Mode, limits, spam
		// checks) would silently stay off after Contact Form 7 is switched on again.
		if ( is_admin() ) {
			require_once CF7_CODER_DIR . 'class.wpcf7coder-extension-activation.php';
			$activation = new wpcf7_Coder_Extension_Activation( CF7_CODER_DIR, basename( __FILE__ ) );
			$activation->run();
		}

		return;
	}

	require_once CF7_CODER_DIR . 'includes/class-cf7-coder-settings.php';
	require_once CF7_CODER_DIR . 'includes/class-cf7-coder-submission.php';
	require_once CF7_CODER_DIR . 'includes/class-cf7-coder-frontend.php';
	require_once CF7_CODER_DIR . 'includes/class-cf7-coder-preview.php';
	require_once CF7_CODER_DIR . 'includes/class-cf7-coder-history.php';

	CF7_Coder_Settings::init();
	CF7_Coder_Submission::init();
	CF7_Coder_Frontend::init();
	CF7_Coder_Preview::init();
	CF7_Coder_History::init();

	if ( is_admin() ) {
		require_once CF7_CODER_DIR . 'includes/class-cf7-coder-admin.php';
		CF7_Coder_Admin::init();
	}
}
