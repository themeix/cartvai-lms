<?php
/**
 * Plugin Name:       CartVai LMS
 * Description:       Learning Management System extension for CartVai Ecommerce: courses, lessons, quizzes, progress tracking, drip content, certificates, announcements, Q&A and reviews.
 * Version:           2.0.0
 * Requires at least: 6.5
 * Requires PHP:      8.0
 * Requires Plugins:  cartvai-ecommerce
 * Author:            cartvai
 * Author URI:        https://cartvai.com/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       cartvai-lms
 * Domain Path:       /languages
 *
 * @package CartVai_LMS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'CARTVAI_LMS_VERSION', '2.0.0' );
define( 'CARTVAI_LMS_FILE', __FILE__ );
define( 'CARTVAI_LMS_DIR', plugin_dir_path( __FILE__ ) );
define( 'CARTVAI_LMS_URL', plugin_dir_url( __FILE__ ) );

require_once CARTVAI_LMS_DIR . 'includes/class-cvlms-install.php';
require_once CARTVAI_LMS_DIR . 'includes/class-cvlms-permissions.php';
require_once CARTVAI_LMS_DIR . 'includes/class-cvlms-settings.php';
require_once CARTVAI_LMS_DIR . 'includes/class-cvlms-post-types.php';
require_once CARTVAI_LMS_DIR . 'includes/class-cvlms-helpers.php';
require_once CARTVAI_LMS_DIR . 'includes/class-cvlms-emails.php';
require_once CARTVAI_LMS_DIR . 'includes/class-cvlms-enrollment.php';
require_once CARTVAI_LMS_DIR . 'includes/class-cvlms-progress.php';
require_once CARTVAI_LMS_DIR . 'includes/class-cvlms-quizzes.php';
require_once CARTVAI_LMS_DIR . 'includes/class-cvlms-certificates.php';
require_once CARTVAI_LMS_DIR . 'includes/class-cvlms-engagement.php';
require_once CARTVAI_LMS_DIR . 'includes/class-cvlms-announcements.php';
require_once CARTVAI_LMS_DIR . 'includes/class-cvlms-video-player.php';
require_once CARTVAI_LMS_DIR . 'includes/class-cvlms-privacy.php';
require_once CARTVAI_LMS_DIR . 'includes/class-cvlms-migrator.php';
require_once CARTVAI_LMS_DIR . 'includes/class-cvlms-frontend.php';
require_once CARTVAI_LMS_DIR . 'includes/class-cvlms-account.php';

if ( is_admin() ) {
	require_once CARTVAI_LMS_DIR . 'includes/admin/class-cvlms-admin-reports.php';
	require_once CARTVAI_LMS_DIR . 'includes/admin/class-cvlms-admin.php';
	require_once CARTVAI_LMS_DIR . 'includes/admin/class-cvlms-admin-metaboxes.php';
}
require_once CARTVAI_LMS_DIR . 'includes/admin/class-cvlms-admin-ajax.php';
require_once CARTVAI_LMS_DIR . 'includes/admin/class-cvlms-tutor-import.php';
require_once CARTVAI_LMS_DIR . 'includes/admin/class-cvlms-transfer.php';

/**
 * Boot all CartVai LMS modules.
 */
function cvlms_boot(): void {
	CVLMS_Install::init();
	CVLMS_Post_Types::init();
	CVLMS_Enrollment::init();
	CVLMS_Progress::init();
	CVLMS_Quizzes::init();
	CVLMS_Certificates::init();
	CVLMS_Engagement::init();
	CVLMS_Announcements::init();
	CVLMS_Video_Player::init();
	CVLMS_Privacy::init();
	CVLMS_Frontend::init();
	CVLMS_Account::init();
	CVLMS_Admin_Ajax::init();
	CVLMS_Tutor_Import::init();
	CVLMS_Transfer::init();

	if ( is_admin() ) {
		CVLMS_Admin::init();
		CVLMS_Admin_Metaboxes::init();
	}
}
add_action( 'plugins_loaded', 'cvlms_boot', 20 );

/**
 * Load the bundled translation (e.g. bn_BD) from /languages.
 *
 * WordPress loads language packs from translate.wordpress.org on its own, so
 * this only runs when the site has no language pack for the current locale.
 */
function cvlms_load_textdomain(): void {
	$locale = determine_locale();
	foreach ( array( '.l10n.php', '.mo' ) as $ext ) {
		if ( is_readable( WP_LANG_DIR . '/plugins/cartvai-lms-' . $locale . $ext ) ) {
			return;
		}
	}
	$mofile = CARTVAI_LMS_DIR . 'languages/cartvai-lms-' . $locale . '.mo';
	if ( is_readable( $mofile ) ) {
		load_textdomain( 'cartvai-lms', $mofile, $locale );
	}
}
add_action( 'init', 'cvlms_load_textdomain', 1 );

register_activation_hook( __FILE__, array( 'CVLMS_Install', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'CVLMS_Install', 'deactivate' ) );
