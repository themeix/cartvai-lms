<?php
/**
 * Front-end controller: templates, assets, content gating, course catalog.
 *
 * @package CartVai_LMS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Front-end controller.
 */
class CVLMS_Frontend {

	/**
	 * Whether assets were enqueued already.
	 *
	 * @var bool
	 */
	private static bool $enqueued = false;

	/**
	 * Footer part pre-rendered in get_header() (block themes only).
	 *
	 * @var string|null
	 */
	private static ?string $footer_html = null;

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_filter( 'template_include', array( __CLASS__, 'template_include' ), 99 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'maybe_enqueue' ) );
		add_filter( 'the_content', array( __CLASS__, 'gate_content' ), 1 );
		add_filter( 'body_class', array( __CLASS__, 'body_class' ) );
		add_action( 'pre_get_posts', array( __CLASS__, 'archive_query' ) );
		add_action( 'init', array( __CLASS__, 'register_shortcodes' ), 20 );
	}

	/**
	 * Shortcodes.
	 */
	public static function register_shortcodes(): void {
		add_shortcode( 'cartvai_lms_courses', array( __CLASS__, 'shortcode_courses' ) );
	}

	/**
	 * Whether the current request is an LMS screen.
	 */
	public static function is_lms_page(): bool {
		return is_singular( array( 'cvlms_course', 'cvlms_lesson', 'cvlms_quiz' ) )
			|| is_post_type_archive( 'cvlms_course' )
			|| is_tax( array( 'cvlms_course_cat', 'cvlms_course_tag' ) );
	}

	/**
	 * Theme override (`yourtheme/cartvai-lms/<name>`) or bundled template.
	 *
	 * @param string $name Template file name.
	 */
	public static function locate_template( string $name ): string {
		$name  = ltrim( $name, '/' );
		$theme = locate_template( array( 'cartvai-lms/' . $name ) );
		if ( $theme ) {
			return $theme;
		}
		$file = CARTVAI_LMS_DIR . 'templates/' . $name;
		return file_exists( $file ) ? $file : '';
	}

	/**
	 * Include a partial with variables.
	 *
	 * @param string $name Template name.
	 * @param array  $vars Variables to extract.
	 */
	public static function partial( string $name, array $vars = array() ): void {
		$file = self::locate_template( $name );
		if ( $file ) {
			extract( $vars, EXTR_SKIP ); // phpcs:ignore WordPress.PHP.DontExtract
			include $file;
		}
	}

	/**
	 * Route LMS screens to plugin templates.
	 *
	 * @param string $template Template path.
	 */
	public static function template_include( $template ) {
		$map = array(
			'cvlms_course' => 'single-course.php',
			'cvlms_lesson' => 'single-lesson.php',
			'cvlms_quiz'   => 'single-quiz.php',
		);
		foreach ( $map as $pt => $file ) {
			if ( is_singular( $pt ) ) {
				return self::locate_template( $file ) ?: $template;
			}
		}
		if ( is_post_type_archive( 'cvlms_course' ) || is_tax( array( 'cvlms_course_cat', 'cvlms_course_tag' ) ) ) {
			return self::locate_template( 'archive-courses.php' ) ?: $template;
		}
		return $template;
	}

	/**
	 * Header that works with classic and block themes.
	 */
	public static function get_header(): void {
		if ( ! wp_is_block_theme() ) {
			get_header();
			return;
		}

		/*
		 * Render the header and footer parts before wp_head(), like core's
		 * template canvas does, so the block styles they enqueue print in
		 * <head>. Rendering them later leaves the header unstyled until the
		 * footer styles load (a flash of broken layout).
		 */
		ob_start();
		block_template_part( 'header' );
		$header_html = (string) ob_get_clean();

		ob_start();
		block_template_part( 'footer' );
		self::$footer_html = (string) ob_get_clean();
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
		<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
		<?php wp_body_open(); ?>
<div class="wp-site-blocks">
		<?php
		echo $header_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- rendered block markup.
	}

	/**
	 * Footer that works with classic and block themes.
	 */
	public static function get_footer(): void {
		if ( ! wp_is_block_theme() ) {
			get_footer();
			return;
		}
		if ( null !== self::$footer_html ) {
			echo self::$footer_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- rendered block markup.
			self::$footer_html = null;
		} else {
			block_template_part( 'footer' );
		}
		echo '</div>';
		wp_footer();
		echo '</body></html>';
	}

	/**
	 * Enqueue on LMS screens.
	 */
	public static function maybe_enqueue(): void {
		if ( self::is_lms_page() ) {
			self::enqueue_assets();
		}
	}

	/**
	 * Enqueue front-end CSS/JS (safe to call repeatedly, e.g. from shortcodes).
	 */
	public static function enqueue_assets(): void {
		if ( self::$enqueued ) {
			return;
		}
		self::$enqueued = true;

		wp_enqueue_style( 'cvlms-frontend', CARTVAI_LMS_URL . 'assets/css/frontend.css', array(), CARTVAI_LMS_VERSION );
		wp_enqueue_script( 'cvlms-player', CARTVAI_LMS_URL . 'assets/js/player.js', array(), CARTVAI_LMS_VERSION, true );
		wp_enqueue_script( 'cvlms-frontend', CARTVAI_LMS_URL . 'assets/js/frontend.js', array( 'cvlms-player' ), CARTVAI_LMS_VERSION, true );

		$data = array(
			'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
			'nonce'     => is_user_logged_in() ? wp_create_nonce( 'cvlms_front' ) : '',
			'loggedIn'  => is_user_logged_in(),
			'threshold' => (int) CVLMS_Settings::get( 'auto_complete_video', 90 ),
			'i18n'      => array(
				'error'          => __( 'Something went wrong. Please try again.', 'cartvai-lms' ),
				'saving'         => __( 'Saving…', 'cartvai-lms' ),
				'completed'      => __( 'Completed', 'cartvai-lms' ),
				'markComplete'   => __( 'Mark as complete', 'cartvai-lms' ),
				'markIncomplete' => __( 'Mark as incomplete', 'cartvai-lms' ),
				'confirmSubmit'  => __( 'Submit your answers now?', 'cartvai-lms' ),
				'unanswered'     => __( 'Some questions are unanswered. Submit anyway?', 'cartvai-lms' ),
				'confirmDelete'  => __( 'Delete this permanently?', 'cartvai-lms' ),
				'timeUp'         => __( 'Time is up! Submitting your answers…', 'cartvai-lms' ),
				'passed'         => __( 'Congratulations, you passed!', 'cartvai-lms' ),
				'failed'         => __( 'You did not reach the passing grade.', 'cartvai-lms' ),
				'timedOut'       => __( 'Time limit exceeded. This attempt was marked as failed.', 'cartvai-lms' ),
				'score'          => __( 'Score', 'cartvai-lms' ),
				'passMark'       => __( 'Passing grade', 'cartvai-lms' ),
				'attemptsLeft'   => __( 'Attempts left', 'cartvai-lms' ),
				'unlimited'      => __( 'Unlimited', 'cartvai-lms' ),
				'correct'        => __( 'Correct', 'cartvai-lms' ),
				'incorrect'      => __( 'Incorrect', 'cartvai-lms' ),
				'yourAnswer'     => __( 'Your answer', 'cartvai-lms' ),
				'correctAnswer'  => __( 'Correct answer', 'cartvai-lms' ),
				'explanation'    => __( 'Explanation', 'cartvai-lms' ),
				'question'       => __( 'Question', 'cartvai-lms' ),
				'retake'         => __( 'Try again', 'cartvai-lms' ),
				'next'           => __( 'Next lesson', 'cartvai-lms' ),
				'certificate'    => __( 'View certificate', 'cartvai-lms' ),
				'submit'         => __( 'Submit quiz', 'cartvai-lms' ),
				'multiHint'      => __( 'Select all that apply', 'cartvai-lms' ),
				'loading'        => __( 'Loading…', 'cartvai-lms' ),
				'close'          => __( 'Close', 'cartvai-lms' ),
				'feedback'       => __( 'Instructor feedback', 'cartvai-lms' ),
				'hiddenAnswers'  => __( 'Correct answers will be shown after you pass or use all attempts.', 'cartvai-lms' ),
			),
			'player'    => array(
				'play'       => __( 'Play', 'cartvai-lms' ),
				'pause'      => __( 'Pause', 'cartvai-lms' ),
				'mute'       => __( 'Mute', 'cartvai-lms' ),
				'unmute'     => __( 'Unmute', 'cartvai-lms' ),
				'fullscreen' => __( 'Fullscreen', 'cartvai-lms' ),
				'speed'      => __( 'Playback speed', 'cartvai-lms' ),
				'seek'       => __( 'Seek', 'cartvai-lms' ),
				'volume'     => __( 'Volume', 'cartvai-lms' ),
				'replay'     => __( 'Replay', 'cartvai-lms' ),
				'back10'     => __( 'Back 10 seconds', 'cartvai-lms' ),
				'fwd10'      => __( 'Forward 10 seconds', 'cartvai-lms' ),
			),
		);
		wp_localize_script( 'cvlms-frontend', 'cvlmsFront', $data );
		wp_localize_script( 'cvlms-player', 'cvlmsPlayer', array_merge( $data['player'], array( 'threshold' => $data['threshold'] ) ) );
	}

	/**
	 * Body classes.
	 *
	 * @param string[] $classes Classes.
	 */
	public static function body_class( array $classes ): array {
		if ( is_singular( array( 'cvlms_lesson', 'cvlms_quiz' ) ) ) {
			$classes[] = 'cvlms-learning';
		}
		if ( self::is_lms_page() ) {
			$classes[] = 'cvlms-page';
		}
		return $classes;
	}

	/**
	 * Hide lesson/quiz content from anyone who may not view it (feeds, themes
	 * that ignore our templates, block themes rendering post content).
	 *
	 * @param string $content Content.
	 */
	public static function gate_content( $content ) {
		$post = get_post();
		if ( ! $post || ! in_array( $post->post_type, array( 'cvlms_lesson', 'cvlms_quiz' ), true ) ) {
			return $content;
		}
		if ( current_user_can( 'edit_post', $post->ID ) || CVLMS_Progress::can_view_item( (int) $post->ID ) ) {
			return $content;
		}
		return '<p class="cvlms-notice is-info">' . esc_html__( 'This content is available to enrolled students.', 'cartvai-lms' ) . '</p>';
	}

	/**
	 * Archive query: page size, search and level filter.
	 *
	 * @param WP_Query $q Query.
	 */
	public static function archive_query( $q ): void {
		if ( is_admin() || ! $q->is_main_query() ) {
			return;
		}
		if ( $q->is_post_type_archive( 'cvlms_course' ) || $q->is_tax( array( 'cvlms_course_cat', 'cvlms_course_tag' ) ) ) {
			$q->set( 'posts_per_page', 12 );
			$level = isset( $_GET['level'] ) ? sanitize_key( wp_unslash( $_GET['level'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( in_array( $level, array_keys( self::levels() ), true ) ) {
				$q->set(
					'meta_query',
					array(
						array(
							'key'   => '_cvlms_level',
							'value' => $level,
						),
					)
				);
			}
			$s = isset( $_GET['course_search'] ) ? sanitize_text_field( wp_unslash( $_GET['course_search'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( '' !== $s ) {
				$q->set( 's', $s );
			}
		}
	}

	/**
	 * Course difficulty levels.
	 *
	 * @return array<string,string>
	 */
	public static function levels(): array {
		return array(
			'all_levels'   => __( 'All levels', 'cartvai-lms' ),
			'beginner'     => __( 'Beginner', 'cartvai-lms' ),
			'intermediate' => __( 'Intermediate', 'cartvai-lms' ),
			'expert'       => __( 'Expert', 'cartvai-lms' ),
		);
	}

	/**
	 * Translated level label.
	 *
	 * @param int $course_id Course ID.
	 */
	public static function level_label( int $course_id ): string {
		$level = (string) get_post_meta( $course_id, '_cvlms_level', true );
		return self::levels()[ $level ] ?? '';
	}

	/**
	 * Primary call-to-action for a course for the current visitor.
	 *
	 * @param int $course_id Course ID.
	 * @return array{label: string, url: string, style: string}
	 */
	public static function course_cta( int $course_id ): array {
		$uid = get_current_user_id();
		if ( $uid && CVLMS_Enrollment::is_enrolled( $course_id, $uid ) ) {
			$p = CVLMS_Progress::get_course_progress( $course_id, $uid );
			return array(
				'label' => $p['completed'] > 0 ? __( 'Continue learning', 'cartvai-lms' ) : __( 'Start learning', 'cartvai-lms' ),
				'url'   => CVLMS_Progress::get_resume_url( $course_id, $uid ),
				'style' => 'primary',
			);
		}
		$pricing = CVLMS_Helpers::get_course_pricing( $course_id );
		if ( ! empty( $pricing['unavailable'] ) ) {
			return array(
				'label' => __( 'Enrollment is not open yet', 'cartvai-lms' ),
				'url'   => (string) get_permalink( $course_id ),
				'style' => 'outline',
			);
		}
		if ( ! $uid && ! $pricing['is_paid'] ) {
			return array(
				'label' => __( 'Log in to enroll', 'cartvai-lms' ),
				'url'   => CVLMS_Enrollment::get_login_url( (string) get_permalink( $course_id ) ),
				'style' => 'primary',
			);
		}
		return array(
			'label' => $pricing['is_paid'] ? __( 'Buy now', 'cartvai-lms' ) : __( 'Enroll for free', 'cartvai-lms' ),
			'url'   => CVLMS_Enrollment::get_enroll_action_url( $course_id ),
			'style' => 'primary',
		);
	}

	/**
	 * Render a course card.
	 *
	 * @param WP_Post $course Course post.
	 */
	public static function render_course_card( WP_Post $course ): void {
		self::partial( 'partials/course-card.php', array( 'course' => $course ) );
	}

	/**
	 * Pagination links for front-end lists.
	 *
	 * @param int    $total    Total rows.
	 * @param int    $per_page Rows per page.
	 * @param int    $paged    Current page.
	 * @param string $arg      Query arg.
	 */
	public static function pagination( int $total, int $per_page, int $paged, string $arg = 'cvlms_page' ): void {
		$pages = (int) ceil( $total / max( 1, $per_page ) );
		if ( $pages <= 1 ) {
			return;
		}
		$links = paginate_links(
			array(
				'base'      => esc_url_raw( add_query_arg( $arg, '%#%' ) ),
				'format'    => '',
				'current'   => $paged,
				'total'     => $pages,
				'prev_text' => '&larr;',
				'next_text' => '&rarr;',
			)
		);
		if ( $links ) {
			echo '<nav class="cvlms-pagination" aria-label="' . esc_attr__( 'Pagination', 'cartvai-lms' ) . '">' . wp_kses_post( $links ) . '</nav>';
		}
	}

	/**
	 * Progress bar markup.
	 *
	 * @param int  $percent Percent.
	 * @param bool $label   Show text label.
	 */
	public static function progress_bar( int $percent, bool $label = true ): string {
		$percent = max( 0, min( 100, $percent ) );
		$html    = '<div class="cvlms-progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' . esc_attr( (string) $percent ) . '"><span style="width:' . esc_attr( (string) $percent ) . '%"></span></div>';
		if ( $label ) {
			/* translators: %d: percentage complete. */
			$html .= '<div class="cvlms-progress-label">' . esc_html( sprintf( __( '%d%% complete', 'cartvai-lms' ), $percent ) ) . '</div>';
		}
		return $html;
	}

	/**
	 * Inline SVG icon (decorative).
	 *
	 * @param string $name Icon name.
	 * @param int    $size Size in px.
	 */
	public static function icon( string $name, int $size = 18 ): string {
		$paths = array(
			'play'     => '<path d="M8 5v14l11-7z" fill="currentColor" stroke="none"/>',
			'quiz'     => '<path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/>',
			'lock'     => '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
			'check'    => '<path d="M20 6L9 17l-5-5"/>',
			'clock'    => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 3"/>',
			'book'     => '<path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/>',
			'users'    => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
			'award'    => '<circle cx="12" cy="8" r="6"/><path d="M15.5 13L17 22l-5-3-5 3 1.5-9"/>',
			'bar'      => '<path d="M12 20V10M18 20V4M6 20v-4"/>',
			'menu'     => '<path d="M3 6h18M3 12h18M3 18h18"/>',
			'x'        => '<path d="M18 6L6 18M6 6l12 12"/>',
			'left'     => '<path d="M15 18l-6-6 6-6"/>',
			'right'    => '<path d="M9 18l6-6-6-6"/>',
			'star'     => '<path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01z" fill="currentColor" stroke="none"/>',
			'megaphone'=> '<path d="M3 11l18-5v12L3 14v-3z"/><path d="M11.6 16.8a3 3 0 1 1-5.8-1.6"/>',
			'chat'     => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
			'file'     => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/>',
			'eye'      => '<path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/>',
		);
		$path = $paths[ $name ] ?? $paths['book'];
		return '<svg class="cvlms-icon" width="' . (int) $size . '" height="' . (int) $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $path . '</svg>';
	}

	/**
	 * Allowed SVG markup for wp_kses.
	 */
	public static function svg_kses(): array {
		$common = array(
			'd'               => true,
			'fill'            => true,
			'stroke'          => true,
			'stroke-width'    => true,
			'stroke-linecap'  => true,
			'stroke-linejoin' => true,
			'cx'              => true,
			'cy'              => true,
			'r'               => true,
			'x'               => true,
			'y'               => true,
			'width'           => true,
			'height'          => true,
			'rx'              => true,
		);
		return array(
			'svg'    => array_merge(
				$common,
				array(
					'class'       => true,
					'viewbox'     => true,
					'aria-hidden' => true,
					'focusable'   => true,
				)
			),
			'path'   => $common,
			'circle' => $common,
			'rect'   => $common,
		);
	}

	/**
	 * Echo an icon.
	 *
	 * @param string $name Icon.
	 * @param int    $size Size.
	 */
	public static function the_icon( string $name, int $size = 18 ): void {
		echo wp_kses( self::icon( $name, $size ), self::svg_kses() );
	}

	/**
	 * [cartvai_lms_courses limit="12" columns="3" category="slug" orderby="date|title|popular"].
	 *
	 * @param array|string $atts Attributes.
	 */
	public static function shortcode_courses( $atts ): string {
		$atts = shortcode_atts(
			array(
				'limit'    => 12,
				'columns'  => 3,
				'category' => '',
				'orderby'  => 'date',
			),
			$atts,
			'cartvai_lms_courses'
		);
		self::enqueue_assets();

		$args = array(
			'post_type'      => 'cvlms_course',
			'post_status'    => 'publish',
			'posts_per_page' => max( 1, min( 48, (int) $atts['limit'] ) ),
			'orderby'        => 'title' === $atts['orderby'] ? 'title' : 'date',
			'order'          => 'title' === $atts['orderby'] ? 'ASC' : 'DESC',
		);
		if ( '' !== $atts['category'] ) {
			$args['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery
				array(
					'taxonomy' => 'cvlms_course_cat',
					'field'    => 'slug',
					'terms'    => array_map( 'sanitize_title', explode( ',', (string) $atts['category'] ) ),
				),
			);
		}
		$courses = get_posts( $args );
		if ( empty( $courses ) ) {
			return '<p class="cvlms-empty">' . esc_html__( 'No courses found.', 'cartvai-lms' ) . '</p>';
		}
		$cols = max( 1, min( 4, (int) $atts['columns'] ) );
		ob_start();
		echo '<div class="cvlms cvlms-grid cvlms-grid-' . esc_attr( (string) $cols ) . '">';
		foreach ( $courses as $course ) {
			self::render_course_card( $course );
		}
		echo '</div>';
		return (string) ob_get_clean();
	}
}
