<?php
/**
 * Plugin Name: CartVai LMS
 * Description: White-label, fast Learning Management System extension for CartVai Ecommerce with built-in Video Player, Quiz Attempts, Certificates, Q&A, and Frontend Student/Instructor/Admin Dashboards.
 * Version: 1.1.4
 * Author: CartVai
 * Requires at least: 6.2
 * Requires PHP: 8.0
 * Text Domain: cartvai-lms
 *
 * @package CartVai_LMS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'CARTVAI_LMS_VERSION', '1.1.4' );
define( 'CARTVAI_LMS_FILE', __FILE__ );
define( 'CARTVAI_LMS_DIR', plugin_dir_path( __FILE__ ) );
define( 'CARTVAI_LMS_URL', plugin_dir_url( __FILE__ ) );

require_once CARTVAI_LMS_DIR . 'includes/class-cblms-database.php';
require_once CARTVAI_LMS_DIR . 'includes/class-cblms-helpers.php';
require_once CARTVAI_LMS_DIR . 'includes/class-cblms-post-types.php';
require_once CARTVAI_LMS_DIR . 'includes/class-cblms-video-player.php';
require_once CARTVAI_LMS_DIR . 'includes/class-cblms-enrollment.php';
require_once CARTVAI_LMS_DIR . 'includes/class-cblms-quizzes.php';
require_once CARTVAI_LMS_DIR . 'includes/class-cblms-engagement.php';
require_once CARTVAI_LMS_DIR . 'includes/class-cblms-cartvai-integration.php';
require_once CARTVAI_LMS_DIR . 'includes/class-cblms-admin.php';
require_once CARTVAI_LMS_DIR . 'includes/class-cblms-migrator.php';

/**
 * Bootstrap CartVai LMS.
 */
final class CartVai_LMS {

	private static bool $assets_enqueued = false;

	/**
	 * Initialize all CartVai LMS modules.
	 */
	public static function init(): void {
		CBLMS_Database::maybe_upgrade();
		CBLMS_Post_Types::init();
		CBLMS_Video_Player::init();
		CBLMS_Enrollment::init();
		CBLMS_Quizzes::init();
		CBLMS_Engagement::init();
		CBLMS_CartVai_Integration::init();
		CBLMS_Admin::init();

		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'maybe_enqueue_assets' ) );
		add_filter( 'template_include', array( __CLASS__, 'route_templates' ), 99 );
	}

	/**
	 * Enqueue frontend CSS and JS safely via WordPress enqueue API (zero inline scripts).
	 */
	public static function enqueue_frontend_assets(): void {
		if ( self::$assets_enqueued ) {
			return;
		}
		self::$assets_enqueued = true;

		wp_enqueue_style(
			'cartvai-lms-tw',
			CARTVAI_LMS_URL . 'assets/css/cblms-tw.css',
			array(),
			CARTVAI_LMS_VERSION
		);

		wp_enqueue_style(
			'cartvai-lms',
			CARTVAI_LMS_URL . 'assets/css/cblms.css',
			array( 'cartvai-lms-tw' ),
			CARTVAI_LMS_VERSION
		);

		wp_enqueue_script(
			'cartvai-lms',
			CARTVAI_LMS_URL . 'assets/js/cblms.js',
			array(),
			CARTVAI_LMS_VERSION,
			true
		);

		wp_localize_script(
			'cartvai-lms',
			'cblmsData',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'cblms_nonce' ),
			)
		);
	}

	/**
	 * Conditionally enqueue assets on LMS routes or CartVai account pages.
	 */
	public static function maybe_enqueue_assets(): void {
		$is_lms = is_post_type_archive( 'cv_course' )
			|| is_tax( array( 'cv_course_cat', 'cv_course_tag' ) )
			|| is_singular( array( 'cv_course', 'cv_lesson', 'cv_quiz' ) )
			|| ! empty( $_GET['cblms_cert'] )
			|| self::has_lms_shortcode();

		if ( $is_lms ) {
			self::enqueue_frontend_assets();
		}
	}

	/**
	 * Check whether the current page includes a CartVai LMS or Account shortcode.
	 */
	private static function has_lms_shortcode(): bool {
		if ( ! is_singular() ) {
			return false;
		}
		$post = get_post();
		if ( ! $post ) {
			return false;
		}
		foreach ( array( 'cartvai_courses', 'cartvai_my_courses', 'cartvai_account', 'cartvai_my_account', 'cartvai_lms_login', 'cartvai_lms_instructor', 'cartvai_lms_certificate_verify', 'cartvai_video' ) as $tag ) {
			if ( has_shortcode( $post->post_content, $tag ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Route CartVai LMS templates cleanly.
	 */
	public static function route_templates( string $template ): string {
		$map = array(
			'cv_course' => 'single-courses.php',
			'cv_lesson' => 'single-lesson.php',
			'cv_quiz'   => 'single-cv_quiz.php',
		);

		if ( is_post_type_archive( 'cv_course' ) || is_tax( array( 'cv_course_cat', 'cv_course_tag' ) ) ) {
			$custom = self::locate_template( 'archive-courses.php' );
			return $custom ?: $template;
		}

		foreach ( $map as $post_type => $file ) {
			if ( is_singular( $post_type ) ) {
				$custom = self::locate_template( $file );
				return $custom ?: $template;
			}
		}

		return $template;
	}

	/**
	 * Locate template override in active theme (`cartvai-lms/`) or plugin (`templates/`).
	 */
	public static function locate_template( string $filename ): string {
		$theme_override = locate_template( array( 'cartvai-lms/' . $filename ) );
		if ( $theme_override ) {
			return $theme_override;
		}
		$plugin_tpl = CARTVAI_LMS_DIR . 'templates/' . $filename;
		return file_exists( $plugin_tpl ) ? $plugin_tpl : '';
	}

	/**
	 * Activation hook: create tables, register CPTs, flush rewrite rules.
	 */
	public static function activate(): void {
		CBLMS_Database::create_tables();
		CBLMS_Post_Types::register_all();
		flush_rewrite_rules();
	}
}

add_action( 'plugins_loaded', array( 'CartVai_LMS', 'init' ), 20 );
register_activation_hook( __FILE__, array( 'CartVai_LMS', 'activate' ) );
