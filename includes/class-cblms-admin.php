<?php
/**
 * WordPress Admin UI for CartVai LMS:
 * - Paginated & Filtered Enrollments
 * - Paginated & Filtered Quiz Attempts (with per-student attempt count & breakdown modal)
 * - Interactive Course Curriculum Builder & Lesson/Quiz Editors
 * - Settings & Migration
 *
 * @package CartVai_LMS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CBLMS_Admin {

	const MENU_SLUG = 'cartvai-lms';

	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'register_menus' ), 30 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_admin_assets' ) );
		add_action( 'add_meta_boxes', array( __CLASS__, 'register_meta_boxes' ) );
		add_action( 'save_post_cv_course', array( __CLASS__, 'save_course_meta' ) );
		add_action( 'save_post_cv_lesson', array( __CLASS__, 'save_lesson_meta' ) );
		add_action( 'save_post_cv_quiz', array( __CLASS__, 'save_quiz_meta' ) );
		add_action( 'admin_post_cblms_manual_enroll', array( __CLASS__, 'handle_manual_enroll' ) );
		add_action( 'admin_post_cblms_toggle_enrollment', array( __CLASS__, 'handle_toggle_enrollment' ) );
		add_action( 'admin_post_cblms_bulk_enrollments', array( __CLASS__, 'handle_bulk_enrollments' ) );
		add_action( 'admin_post_cblms_save_settings', array( __CLASS__, 'handle_save_settings' ) );
		add_action( 'admin_post_cblms_run_migration', array( __CLASS__, 'handle_run_migration' ) );
		add_action( 'admin_post_cblms_delete_attempt', array( __CLASS__, 'handle_delete_attempt' ) );

		// Interactive Builder AJAX endpoints.
		add_action( 'wp_ajax_cblms_admin_add_topic', array( __CLASS__, 'ajax_add_topic' ) );
		add_action( 'wp_ajax_cblms_admin_add_item', array( __CLASS__, 'ajax_add_item' ) );
		add_action( 'wp_ajax_cblms_admin_add_question', array( __CLASS__, 'ajax_add_question' ) );
		add_action( 'wp_ajax_cblms_admin_delete_question', array( __CLASS__, 'ajax_delete_question' ) );
	}

	/**
	 * Enqueue admin CSS & JS only on CartVai LMS pages and post editors.
	 */
	public static function enqueue_admin_assets( string $hook ): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$is_lms = false !== strpos( $hook, 'cartvai-lms' )
			|| false !== strpos( $hook, 'cblms-' )
			|| ( $screen && in_array( $screen->post_type, array( 'cv_course', 'cv_lesson', 'cv_quiz' ), true ) );

		if ( ! $is_lms ) {
			return;
		}

		wp_enqueue_style( 'cartvai-lms-tw', CARTVAI_LMS_URL . 'assets/css/cblms-tw.css', array(), CARTVAI_LMS_VERSION );
		wp_enqueue_style( 'cartvai-lms-admin', CARTVAI_LMS_URL . 'assets/css/cblms.css', array( 'cartvai-lms-tw' ), CARTVAI_LMS_VERSION );
		wp_enqueue_script( 'cartvai-lms-admin', CARTVAI_LMS_URL . 'assets/js/cblms-admin.js', array(), CARTVAI_LMS_VERSION, true );
		wp_localize_script(
			'cartvai-lms-admin',
			'cblmsAdminData',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'cblms_nonce' ),
			)
		);
	}

	/**
	 * Register CartVai LMS admin menus.
	 */
	public static function register_menus(): void {
		add_menu_page(
			__( 'CartVai LMS', 'cartvai-lms' ),
			__( 'CartVai LMS', 'cartvai-lms' ),
			'manage_options',
			self::MENU_SLUG,
			array( __CLASS__, 'render_enrollments_page' ),
			'dashicons-welcome-learn-more',
			26
		);

		add_submenu_page( self::MENU_SLUG, __( 'Enrollments', 'cartvai-lms' ), __( 'Enrollments', 'cartvai-lms' ), 'manage_options', self::MENU_SLUG, array( __CLASS__, 'render_enrollments_page' ) );
		add_submenu_page( self::MENU_SLUG, __( 'Quiz Attempts', 'cartvai-lms' ), __( 'Quiz Attempts', 'cartvai-lms' ), 'manage_options', 'cblms-quiz-attempts', array( __CLASS__, 'render_quiz_attempts_page' ) );
		add_submenu_page( self::MENU_SLUG, __( 'Course Reviews', 'cartvai-lms' ), __( 'Reviews', 'cartvai-lms' ), 'manage_options', 'cblms-reviews', array( __CLASS__, 'render_reviews_page' ) );
		add_submenu_page( self::MENU_SLUG, __( 'Courses', 'cartvai-lms' ), __( 'Courses', 'cartvai-lms' ), 'manage_options', 'edit.php?post_type=cv_course' );
		add_submenu_page( self::MENU_SLUG, __( 'Lessons', 'cartvai-lms' ), __( 'Lessons', 'cartvai-lms' ), 'manage_options', 'edit.php?post_type=cv_lesson' );
		add_submenu_page( self::MENU_SLUG, __( 'Quizzes', 'cartvai-lms' ), __( 'Quizzes', 'cartvai-lms' ), 'manage_options', 'edit.php?post_type=cv_quiz' );
		add_submenu_page( self::MENU_SLUG, __( 'Course Categories', 'cartvai-lms' ), __( 'Categories', 'cartvai-lms' ), 'manage_options', 'edit-tags.php?taxonomy=cv_course_cat&post_type=cv_course' );
		add_submenu_page( self::MENU_SLUG, __( 'Settings & Migration', 'cartvai-lms' ), __( 'Settings & Migration', 'cartvai-lms' ), 'manage_options', 'cblms-settings', array( __CLASS__, 'render_settings_page' ) );

		if ( class_exists( 'CARTVAI_Admin' ) && defined( 'CARTVAI_Admin::PANEL_SLUG' ) ) {
			add_submenu_page( CARTVAI_Admin::PANEL_SLUG, __( 'LMS Courses', 'cartvai-lms' ), __( 'LMS Courses', 'cartvai-lms' ), 'manage_options', 'edit.php?post_type=cv_course' );
			add_submenu_page( CARTVAI_Admin::PANEL_SLUG, __( 'LMS Enrollments', 'cartvai-lms' ), __( 'LMS Enrollments', 'cartvai-lms' ), 'manage_options', 'admin.php?page=' . self::MENU_SLUG );
			add_submenu_page( CARTVAI_Admin::PANEL_SLUG, __( 'LMS Quiz Attempts', 'cartvai-lms' ), __( 'LMS Quiz Attempts', 'cartvai-lms' ), 'manage_options', 'admin.php?page=cblms-quiz-attempts' );
			add_submenu_page( CARTVAI_Admin::PANEL_SLUG, __( 'LMS Reviews', 'cartvai-lms' ), __( 'LMS Reviews', 'cartvai-lms' ), 'manage_options', 'admin.php?page=cblms-reviews' );
		}
	}

	/**
	 * Register meta boxes for Courses, Lessons, and Quizzes.
	 */
	public static function register_meta_boxes(): void {
		add_meta_box( 'cblms_course_settings', __( 'CartVai LMS Course Settings & Curriculum', 'cartvai-lms' ), array( __CLASS__, 'render_course_meta_box' ), 'cv_course', 'normal', 'high' );
		add_meta_box( 'cblms_lesson_settings', __( 'CartVai LMS Lesson Video & Settings', 'cartvai-lms' ), array( __CLASS__, 'render_lesson_meta_box' ), 'cv_lesson', 'normal', 'high' );
		add_meta_box( 'cblms_quiz_builder', __( 'CartVai LMS Quiz Questions & Settings', 'cartvai-lms' ), array( __CLASS__, 'render_quiz_meta_box' ), 'cv_quiz', 'normal', 'high' );
	}

	public static function render_course_meta_box( WP_Post $post ): void {
		wp_nonce_field( 'cblms_course_meta', 'cblms_course_nonce' );

		$product_id = CBLMS_Helpers::get_course_product_id( $post->ID );
		$price_type = (string) get_post_meta( $post->ID, '_cblms_price_type', true );
		$level      = (string) get_post_meta( $post->ID, '_cblms_level', true );
		$benefits   = (string) get_post_meta( $post->ID, '_cblms_benefits', true );
		$materials  = (string) get_post_meta( $post->ID, '_cblms_materials', true );
		$video      = get_post_meta( $post->ID, '_cblms_video', true );
		$yt_url     = is_array( $video ) ? (string) ( $video['source_youtube'] ?? '' ) : '';
		$cv_prods   = get_posts( array( 'post_type' => 'cartvai_product', 'post_status' => array( 'publish', 'draft' ), 'posts_per_page' => -1 ) );
		$curriculum = CBLMS_Helpers::get_course_curriculum( $post->ID );
		?>
		<table class="form-table">
			<tr>
				<th><label for="cblms_price_type"><?php esc_html_e( 'Course Access Type', 'cartvai-lms' ); ?></label></th>
				<td>
					<select name="cblms_price_type" id="cblms_price_type">
						<option value="paid" <?php selected( $price_type, 'paid' ); ?>><?php esc_html_e( 'Paid (CartVai Product)', 'cartvai-lms' ); ?></option>
						<option value="free" <?php selected( $price_type, 'free' ); ?>><?php esc_html_e( 'Free', 'cartvai-lms' ); ?></option>
					</select>
				</td>
			</tr>
			<tr>
				<th><label for="cblms_product_id"><?php esc_html_e( 'Linked CartVai Product', 'cartvai-lms' ); ?></label></th>
				<td>
					<select name="cblms_product_id" id="cblms_product_id" style="min-width:340px;">
						<option value="0"><?php esc_html_e( '— None (Free) —', 'cartvai-lms' ); ?></option>
						<?php foreach ( $cv_prods as $prod ) : ?>
							<option value="<?php echo esc_attr( (string) $prod->ID ); ?>" <?php selected( $product_id, $prod->ID ); ?>>
								<?php echo esc_html( $prod->post_title . ' (#' . $prod->ID . ')' ); ?>
							</option>
						<?php endforeach; ?>
					</select>
				</td>
			</tr>
			<tr>
				<th><label for="cblms_level"><?php esc_html_e( 'Difficulty Level', 'cartvai-lms' ); ?></label></th>
				<td><input type="text" name="cblms_level" id="cblms_level" value="<?php echo esc_attr( $level ); ?>" class="regular-text" /></td>
			</tr>
			<tr>
				<th><label for="cblms_intro_youtube"><?php esc_html_e( 'Intro Video URL (YouTube / MP4)', 'cartvai-lms' ); ?></label></th>
				<td><input type="url" name="cblms_intro_youtube" id="cblms_intro_youtube" value="<?php echo esc_attr( $yt_url ); ?>" class="large-text" /></td>
			</tr>
			<tr>
				<th><label for="cblms_benefits"><?php esc_html_e( 'What You Will Learn (1 per line)', 'cartvai-lms' ); ?></label></th>
				<td><textarea name="cblms_benefits" id="cblms_benefits" rows="4" class="large-text"><?php echo esc_textarea( $benefits ); ?></textarea></td>
			</tr>
			<tr>
				<th><label for="cblms_materials"><?php esc_html_e( 'Course Includes (1 per line)', 'cartvai-lms' ); ?></label></th>
				<td><textarea name="cblms_materials" id="cblms_materials" rows="4" class="large-text"><?php echo esc_textarea( $materials ); ?></textarea></td>
			</tr>
		</table>

		<hr />
		<h3><?php esc_html_e( 'Course Curriculum Builder', 'cartvai-lms' ); ?></h3>
		<div style="display:flex;gap:8px;margin-bottom:12px;">
			<input type="text" id="cblms-new-topic-title" class="regular-text" placeholder="<?php esc_attr_e( 'New Topic / Module Title', 'cartvai-lms' ); ?>" />
			<button type="button" class="button button-secondary" id="cblms-add-topic-btn" data-course-id="<?php echo esc_attr( (string) $post->ID ); ?>"><?php esc_html_e( '+ Add Topic', 'cartvai-lms' ); ?></button>
		</div>
		<div id="cblms-curriculum-list" style="background:#f9fafb;border:1px solid #e5e7eb;padding:12px;border-radius:6px;">
			<?php foreach ( $curriculum as $sec ) : ?>
				<div class="cblms-builder-topic" style="background:#fff;border:1px solid #d1d5db;padding:10px;border-radius:6px;margin-bottom:10px;">
					<strong><?php echo esc_html( $sec['topic']->post_title ); ?></strong>
					<ul style="margin:8px 0 8px 18px;list-style:disc;">
						<?php foreach ( $sec['items'] as $item ) : ?>
							<li>
								<a href="<?php echo esc_url( get_edit_post_link( $item->ID ) ); ?>"><?php echo esc_html( $item->post_title ); ?></a>
								<small style="color:#6b7280;">(<?php echo esc_html( 'cv_quiz' === $item->post_type ? 'Quiz' : 'Lesson' ); ?>)</small>
							</li>
						<?php endforeach; ?>
					</ul>
					<div style="display:flex;gap:6px;flex-wrap:wrap;">
						<input type="text" class="cblms-new-item-title" placeholder="<?php esc_attr_e( 'Lesson or Quiz title', 'cartvai-lms' ); ?>" />
						<button type="button" class="button button-small cblms-add-item-btn" data-type="cv_lesson" data-topic-id="<?php echo esc_attr( (string) $sec['topic']->ID ); ?>"><?php esc_html_e( '+ Lesson', 'cartvai-lms' ); ?></button>
						<button type="button" class="button button-small cblms-add-item-btn" data-type="cv_quiz" data-topic-id="<?php echo esc_attr( (string) $sec['topic']->ID ); ?>"><?php esc_html_e( '+ Quiz', 'cartvai-lms' ); ?></button>
					</div>
				</div>
			<?php endforeach; ?>
		</div>
		<?php
	}

	public static function save_course_meta( int $post_id ): void {
		if ( empty( $_POST['cblms_course_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['cblms_course_nonce'] ) ), 'cblms_course_meta' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		update_post_meta( $post_id, '_cblms_price_type', sanitize_key( wp_unslash( $_POST['cblms_price_type'] ?? 'paid' ) ) );
		update_post_meta( $post_id, '_cblms_product_id', absint( $_POST['cblms_product_id'] ?? 0 ) );
		update_post_meta( $post_id, '_cblms_level', sanitize_text_field( wp_unslash( $_POST['cblms_level'] ?? '' ) ) );
		update_post_meta( $post_id, '_cblms_benefits', sanitize_textarea_field( wp_unslash( $_POST['cblms_benefits'] ?? '' ) ) );
		update_post_meta( $post_id, '_cblms_materials', sanitize_textarea_field( wp_unslash( $_POST['cblms_materials'] ?? '' ) ) );

		$yt_url = esc_url_raw( wp_unslash( $_POST['cblms_intro_youtube'] ?? '' ) );
		$video  = get_post_meta( $post_id, '_cblms_video', true );
		$video  = is_array( $video ) ? $video : array();
		if ( '' !== $yt_url ) {
			$video['source']         = 'youtube';
			$video['source_youtube'] = $yt_url;
			update_post_meta( $post_id, '_cblms_video', $video );
		}
	}

	public static function render_lesson_meta_box( WP_Post $post ): void {
		wp_nonce_field( 'cblms_lesson_meta', 'cblms_lesson_nonce' );
		$video      = get_post_meta( $post->ID, '_cblms_video', true );
		$video      = is_array( $video ) ? $video : array();
		$yt_url     = (string) ( $video['source_youtube'] ?? '' );
		$shortcode  = (string) ( $video['source_shortcode'] ?? '' );
		$playtime   = CBLMS_Helpers::get_lesson_duration_text( $post->ID );
		$is_preview = CBLMS_Helpers::is_lesson_preview( $post->ID );
		?>
		<table class="form-table">
			<tr>
				<th><label for="cblms_lesson_yt"><?php esc_html_e( 'Video URL (YouTube / Vimeo / MP4)', 'cartvai-lms' ); ?></label></th>
				<td><input type="url" name="cblms_lesson_yt" id="cblms_lesson_yt" value="<?php echo esc_attr( $yt_url ); ?>" class="large-text" /></td>
			</tr>
			<tr>
				<th><label for="cblms_lesson_sc"><?php esc_html_e( 'Player Shortcode ([cartvai_video id="..."])', 'cartvai-lms' ); ?></label></th>
				<td><input type="text" name="cblms_lesson_sc" id="cblms_lesson_sc" value="<?php echo esc_attr( $shortcode ); ?>" class="regular-text" /></td>
			</tr>
			<tr>
				<th><label for="cblms_lesson_playtime"><?php esc_html_e( 'Duration (e.g. 5:30)', 'cartvai-lms' ); ?></label></th>
				<td><input type="text" name="cblms_lesson_playtime" id="cblms_lesson_playtime" value="<?php echo esc_attr( $playtime ); ?>" class="small-text" /></td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'Free Preview', 'cartvai-lms' ); ?></th>
				<td><label><input type="checkbox" name="cblms_lesson_preview" value="1" <?php checked( $is_preview ); ?> /> <?php esc_html_e( 'Allow non-enrolled visitors to watch this lesson', 'cartvai-lms' ); ?></label></td>
			</tr>
		</table>
		<?php
	}

	public static function save_lesson_meta( int $post_id ): void {
		if ( empty( $_POST['cblms_lesson_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['cblms_lesson_nonce'] ) ), 'cblms_lesson_meta' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$video = get_post_meta( $post_id, '_cblms_video', true );
		$video = is_array( $video ) ? $video : array();

		$yt_url   = esc_url_raw( wp_unslash( $_POST['cblms_lesson_yt'] ?? '' ) );
		$sc       = sanitize_text_field( wp_unslash( $_POST['cblms_lesson_sc'] ?? '' ) );
		$playtime = sanitize_text_field( wp_unslash( $_POST['cblms_lesson_playtime'] ?? '' ) );

		$video['source_youtube']   = $yt_url;
		$video['source_shortcode'] = $sc;
		$video['playtime']         = $playtime;
		if ( '' !== $yt_url && '' === $sc ) {
			$video['source'] = 'youtube';
		}
		update_post_meta( $post_id, '_cblms_video', $video );

		if ( ! empty( $_POST['cblms_lesson_preview'] ) ) {
			update_post_meta( $post_id, '_cblms_is_preview', '1' );
		} else {
			delete_post_meta( $post_id, '_cblms_is_preview' );
		}
	}

	public static function render_quiz_meta_box( WP_Post $post ): void {
		wp_nonce_field( 'cblms_quiz_meta', 'cblms_quiz_nonce' );
		$opts      = CBLMS_Quizzes::get_quiz_options( $post->ID );
		$questions = CBLMS_Quizzes::get_quiz_questions( $post->ID );
		?>
		<table class="form-table">
			<tr>
				<th><label for="cblms_passing_grade"><?php esc_html_e( 'Passing Grade (%)', 'cartvai-lms' ); ?></label></th>
				<td><input type="number" name="cblms_passing_grade" id="cblms_passing_grade" value="<?php echo esc_attr( (string) $opts['passing_grade'] ); ?>" min="0" max="100" /></td>
			</tr>
			<tr>
				<th><label for="cblms_attempts_allowed"><?php esc_html_e( 'Max Attempts (0 = Unlimited)', 'cartvai-lms' ); ?></label></th>
				<td><input type="number" name="cblms_attempts_allowed" id="cblms_attempts_allowed" value="<?php echo esc_attr( (string) $opts['attempts_allowed'] ); ?>" min="0" /></td>
			</tr>
		</table>
		<hr />
		<h3><?php esc_html_e( 'Questions', 'cartvai-lms' ); ?></h3>
		<div style="background:#f9fafb;padding:12px;border:1px solid #e5e7eb;border-radius:6px;margin-bottom:14px;">
			<p style="margin-top:0;"><strong><?php esc_html_e( 'Add Question', 'cartvai-lms' ); ?></strong></p>
			<p><input type="text" id="cblms-q-title" class="large-text" placeholder="<?php esc_attr_e( 'Question text', 'cartvai-lms' ); ?>" /></p>
			<p>
				<select id="cblms-q-type">
					<option value="single_choice"><?php esc_html_e( 'Single Choice', 'cartvai-lms' ); ?></option>
					<option value="multiple_choice"><?php esc_html_e( 'Multiple Choice', 'cartvai-lms' ); ?></option>
					<option value="true_false"><?php esc_html_e( 'True / False', 'cartvai-lms' ); ?></option>
				</select>
				<input type="number" id="cblms-q-mark" value="1" min="1" step="0.5" style="width:80px;" />
			</p>
			<p><textarea id="cblms-q-answers" rows="4" class="large-text" placeholder="<?php esc_attr_e( "One answer per line. Prefix the correct answer(s) with * e.g.\n*Correct Answer\nWrong Answer", 'cartvai-lms' ); ?>"></textarea></p>
			<button type="button" class="button button-primary" id="cblms-add-question-btn" data-quiz-id="<?php echo esc_attr( (string) $post->ID ); ?>"><?php esc_html_e( '+ Add Question', 'cartvai-lms' ); ?></button>
		</div>

		<?php foreach ( $questions as $idx => $entry ) : $q = $entry['question']; ?>
			<div style="background:#fff;border:1px solid #d1d5db;padding:10px;border-radius:6px;margin-bottom:8px;">
				<div style="display:flex;justify-content:space-between;">
					<strong><?php echo esc_html( ( $idx + 1 ) . '. ' . $q->question_title . ' (' . $q->question_type . ', ' . $q->question_mark . ' marks)' ); ?></strong>
					<button type="button" class="button-link-delete cblms-del-question-btn" data-question-id="<?php echo esc_attr( (string) $q->question_id ); ?>"><?php esc_html_e( 'Delete', 'cartvai-lms' ); ?></button>
				</div>
				<ul style="margin:6px 0 0 18px;">
					<?php foreach ( $entry['answers'] as $ans ) : ?>
						<li><?php echo (int) $ans->is_correct === 1 ? '✓ <strong>' . esc_html( $ans->answer_title ) . '</strong>' : esc_html( $ans->answer_title ); ?></li>
					<?php endforeach; ?>
				</ul>
			</div>
		<?php endforeach; ?>
		<?php
	}

	public static function save_quiz_meta( int $post_id ): void {
		if ( empty( $_POST['cblms_quiz_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['cblms_quiz_nonce'] ) ), 'cblms_quiz_meta' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$opts                     = CBLMS_Quizzes::get_quiz_options( $post_id );
		$opts['passing_grade']    = min( 100, max( 0, (int) ( $_POST['cblms_passing_grade'] ?? 80 ) ) );
		$opts['attempts_allowed'] = max( 0, (int) ( $_POST['cblms_attempts_allowed'] ?? 10 ) );
		update_post_meta( $post_id, '_cblms_quiz_options', $opts );
	}

	/**
	 * Render Enrollments Manager with full filtering + pagination.
	 */
	public static function render_enrollments_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		global $wpdb;
		$courses    = get_posts( array( 'post_type' => 'cv_course', 'post_status' => 'any', 'posts_per_page' => -1 ) );
		$filter_cid = absint( $_GET['course_id'] ?? 0 );
		$filter_st  = sanitize_key( wp_unslash( $_GET['status'] ?? '' ) );
		$sort       = sanitize_key( wp_unslash( $_GET['sort'] ?? 'newest' ) );
		$search     = sanitize_text_field( wp_unslash( $_GET['s'] ?? '' ) );
		$paged      = max( 1, absint( $_GET['paged'] ?? 1 ) );
		$per_page   = 25;
		$offset     = ( $paged - 1 ) * $per_page;

		$where  = array( "p.post_type = 'cv_enrollment'" );
		$params = array();

		if ( $filter_cid > 0 ) {
			$where[]  = 'p.post_parent = %d';
			$params[] = $filter_cid;
		}
		if ( '' !== $filter_st && in_array( $filter_st, array( 'completed', 'cancelled', 'on-hold', 'pending', 'processing', 'cancel', 'canceled', 'failed' ), true ) ) {
			$where[]  = 'p.post_status = %s';
			$params[] = $filter_st;
		} else {
			$where[] = "p.post_status != 'trash'";
		}
		if ( '' !== $search ) {
			$like     = '%' . $wpdb->esc_like( $search ) . '%';
			$where[]  = '(u.user_email LIKE %s OR u.user_login LIKE %s OR u.display_name LIKE %s)';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}

		$order_map = array(
			'newest'   => 'p.ID DESC',
			'oldest'   => 'p.ID ASC',
			'name_asc' => 'u.display_name ASC, p.ID DESC',
		);
		$order_sql = $order_map[ $sort ] ?? 'p.ID DESC';

		$where_sql = implode( ' AND ', $where );
		$join_sql  = "LEFT JOIN {$wpdb->users} u ON u.ID = p.post_author LEFT JOIN {$wpdb->posts} c ON c.ID = p.post_parent";

		$count_sql = "SELECT COUNT(*) FROM {$wpdb->posts} p {$join_sql} WHERE {$where_sql}";
		$total     = ! empty( $params )
			? (int) $wpdb->get_var( $wpdb->prepare( $count_sql, $params ) ) // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			: (int) $wpdb->get_var( $count_sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		$stat_approved  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'cv_enrollment' AND post_status = 'completed'" );
		$stat_cancelled = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'cv_enrollment' AND post_status = 'cancelled'" );
		$stat_total     = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'cv_enrollment' AND post_status != 'trash'" );

		$list_params   = $params;
		$list_params[] = $per_page;
		$list_params[] = $offset;

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.*, u.display_name, u.user_email, c.post_title AS course_title
				 FROM {$wpdb->posts} p {$join_sql}
				 WHERE {$where_sql}
				 ORDER BY {$order_sql}
				 LIMIT %d OFFSET %d",
				$list_params
			)
		);
		$total_pages = (int) ceil( $total / $per_page );
		?>
		<div class="wrap cblms-admin-ui cb:max-w-7xl cb:my-5 cb:pr-4">
			<!-- Header Bar -->
			<div class="cb:flex cb:flex-wrap cb:items-center cb:justify-between cb:gap-4 cb:mb-5">
				<div>
					<h1 class="cb:text-2xl cb:font-bold cb:text-slate-900 cb:m-0 cb:p-0 cb:leading-tight cb:flex cb:items-center cb:gap-2.5">
						<span><?php esc_html_e( 'Enrollments', 'cartvai-lms' ); ?></span>
						<span class="cb:inline-flex cb:items-center cb:rounded-full cb:bg-slate-200/70 cb:px-2.5 cb:py-0.5 cb:text-xs cb:font-semibold cb:text-slate-700"><?php echo esc_html( number_format_i18n( $total ) ); ?></span>
					</h1>
					<p class="cb:text-xs cb:text-slate-500 cb:mt-1 cb:mb-0"><?php esc_html_e( 'Manage student access, order-linked enrollments & manual grants in CartVai LMS.', 'cartvai-lms' ); ?></p>
				</div>
				<button type="button" id="cblms-open-enroll-drawer" class="cb:inline-flex cb:items-center cb:gap-2 cb:rounded-lg cb:bg-teal-700 cb:hover:bg-teal-800 cb:text-white cb:text-sm cb:font-semibold cb:px-4 cb:py-2.5 cb:border-0 cb:cursor-pointer cb:shadow-sm cb:transition">
					<span>+</span>
					<span><?php esc_html_e( 'Enroll Student', 'cartvai-lms' ); ?></span>
				</button>
			</div>

			<?php if ( ! empty( $_GET['bulk_done'] ) ) : ?>
				<div class="notice notice-success is-dismissible cb:mb-4"><p><?php esc_html_e( 'Enrollment action completed.', 'cartvai-lms' ); ?></p></div>
			<?php endif; ?>

			<!-- Quick Stats Strip -->
			<div class="cb:grid cb:grid-cols-1 cb:sm:grid-cols-3 cb:gap-3 cb:mb-4">
				<div class="cb:bg-white cb:border cb:border-slate-200 cb:rounded-xl cb:px-4 cb:py-3 cb:flex cb:items-center cb:justify-between cb:shadow-2xs">
					<div>
						<span class="cb:text-xs cb:font-medium cb:text-slate-500 cb:block"><?php esc_html_e( 'Total Enrollments', 'cartvai-lms' ); ?></span>
						<strong class="cb:text-lg cb:font-bold cb:text-slate-900"><?php echo esc_html( number_format_i18n( $stat_total ) ); ?></strong>
					</div>
					<span class="cb:inline-flex cb:items-center cb:justify-center cb:w-9 cb:h-9 cb:rounded-lg cb:bg-slate-100 cb:text-slate-600 cb:text-sm cb:font-bold">#</span>
				</div>
				<div class="cb:bg-white cb:border cb:border-slate-200 cb:rounded-xl cb:px-4 cb:py-3 cb:flex cb:items-center cb:justify-between cb:shadow-2xs">
					<div>
						<span class="cb:text-xs cb:font-medium cb:text-slate-500 cb:block"><?php esc_html_e( 'Active / Approved', 'cartvai-lms' ); ?></span>
						<strong class="cb:text-lg cb:font-bold cb:text-emerald-700"><?php echo esc_html( number_format_i18n( $stat_approved ) ); ?></strong>
					</div>
					<span class="cb:inline-flex cb:items-center cb:justify-center cb:w-9 cb:h-9 cb:rounded-lg cb:bg-emerald-50 cb:text-emerald-600 cb:text-sm cb:font-bold">&#10003;</span>
				</div>
				<div class="cb:bg-white cb:border cb:border-slate-200 cb:rounded-xl cb:px-4 cb:py-3 cb:flex cb:items-center cb:justify-between cb:shadow-2xs">
					<div>
						<span class="cb:text-xs cb:font-medium cb:text-slate-500 cb:block"><?php esc_html_e( 'Cancelled', 'cartvai-lms' ); ?></span>
						<strong class="cb:text-lg cb:font-bold cb:text-rose-700"><?php echo esc_html( number_format_i18n( $stat_cancelled ) ); ?></strong>
					</div>
					<span class="cb:inline-flex cb:items-center cb:justify-center cb:w-9 cb:h-9 cb:rounded-lg cb:bg-rose-50 cb:text-rose-600 cb:text-sm cb:font-bold">&#10005;</span>
				</div>
			</div>

			<!-- Unified Bulk & Filter Toolbar -->
			<div class="cb:bg-white cb:border cb:border-slate-200 cb:rounded-xl cb:p-3.5 cb:mb-4 cb:flex cb:flex-wrap cb:items-center cb:justify-between cb:gap-3 cb:shadow-2xs">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="cblms-bulk-enroll-form" class="cb:flex cb:items-center cb:gap-2">
					<input type="hidden" name="action" value="cblms_bulk_enrollments" />
					<?php wp_nonce_field( 'cblms_bulk_enrollments' ); ?>
					<div id="cblms-bulk-ids"></div>
					<select name="bulk_op" id="cblms-bulk-op" class="cb:h-9 cb:rounded-lg cb:border cb:border-slate-300 cb:bg-white cb:px-3 cb:text-xs cb:text-slate-700">
						<option value=""><?php esc_html_e( 'Bulk Action', 'cartvai-lms' ); ?></option>
						<option value="approve"><?php esc_html_e( 'Approve / Activate', 'cartvai-lms' ); ?></option>
						<option value="cancel"><?php esc_html_e( 'Cancel Selected', 'cartvai-lms' ); ?></option>
						<option value="delete"><?php esc_html_e( 'Delete Selected', 'cartvai-lms' ); ?></option>
					</select>
					<button type="submit" class="cb:h-9 cb:rounded-lg cb:border cb:border-slate-300 cb:bg-slate-50 cb:hover:bg-slate-100 cb:px-3.5 cb:text-xs cb:font-semibold cb:text-slate-700 cb:cursor-pointer cb:transition"><?php esc_html_e( 'Apply', 'cartvai-lms' ); ?></button>
				</form>

				<form method="get" class="cb:flex cb:flex-wrap cb:items-center cb:gap-2">
					<input type="hidden" name="page" value="<?php echo esc_attr( self::MENU_SLUG ); ?>" />
					<select name="course_id" class="cb:h-9 cb:rounded-lg cb:border cb:border-slate-300 cb:bg-white cb:px-2.5 cb:text-xs cb:text-slate-700 cb:max-w-[200px]">
						<option value="0"><?php esc_html_e( 'All Courses', 'cartvai-lms' ); ?></option>
						<?php foreach ( $courses as $c ) : ?>
							<option value="<?php echo esc_attr( (string) $c->ID ); ?>" <?php selected( $filter_cid, $c->ID ); ?>><?php echo esc_html( $c->post_title ); ?></option>
						<?php endforeach; ?>
					</select>
					<select name="status" class="cb:h-9 cb:rounded-lg cb:border cb:border-slate-300 cb:bg-white cb:px-2.5 cb:text-xs cb:text-slate-700">
						<option value=""><?php esc_html_e( 'All Statuses', 'cartvai-lms' ); ?></option>
						<option value="completed" <?php selected( $filter_st, 'completed' ); ?>><?php esc_html_e( 'Approved', 'cartvai-lms' ); ?></option>
						<option value="cancelled" <?php selected( $filter_st, 'cancelled' ); ?>><?php esc_html_e( 'Cancelled', 'cartvai-lms' ); ?></option>
						<option value="pending" <?php selected( $filter_st, 'pending' ); ?>><?php esc_html_e( 'Pending', 'cartvai-lms' ); ?></option>
						<option value="on-hold" <?php selected( $filter_st, 'on-hold' ); ?>><?php esc_html_e( 'On Hold', 'cartvai-lms' ); ?></option>
					</select>
					<select name="sort" class="cb:h-9 cb:rounded-lg cb:border cb:border-slate-300 cb:bg-white cb:px-2.5 cb:text-xs cb:text-slate-700">
						<option value="newest" <?php selected( $sort, 'newest' ); ?>><?php esc_html_e( 'Newest First', 'cartvai-lms' ); ?></option>
						<option value="oldest" <?php selected( $sort, 'oldest' ); ?>><?php esc_html_e( 'Oldest First', 'cartvai-lms' ); ?></option>
						<option value="name_asc" <?php selected( $sort, 'name_asc' ); ?>><?php esc_html_e( 'Name A–Z', 'cartvai-lms' ); ?></option>
					</select>
					<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search student or email...', 'cartvai-lms' ); ?>" class="cb:h-9 cb:w-48 cb:rounded-lg cb:border cb:border-slate-300 cb:bg-white cb:px-3 cb:text-xs cb:text-slate-800" />
					<button type="submit" class="cb:h-9 cb:rounded-lg cb:border cb:border-teal-700 cb:bg-teal-700 cb:hover:bg-teal-800 cb:px-3.5 cb:text-xs cb:font-semibold cb:text-white cb:cursor-pointer cb:transition"><?php esc_html_e( 'Filter', 'cartvai-lms' ); ?></button>
					<?php if ( $filter_cid || $filter_st || $search || 'newest' !== $sort ) : ?>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG ) ); ?>" class="cb:inline-flex cb:items-center cb:h-9 cb:rounded-lg cb:border cb:border-slate-300 cb:bg-white cb:px-3 cb:text-xs cb:font-medium cb:text-slate-600 cb:no-underline cb:hover:bg-slate-50"><?php esc_html_e( 'Reset', 'cartvai-lms' ); ?></a>
					<?php endif; ?>
				</form>
			</div>

			<!-- Enrollments Data Table Card -->
			<div class="cb:bg-white cb:border cb:border-slate-200 cb:rounded-xl cb:overflow-x-auto cb:shadow-2xs">
				<table class="cb:w-full cb:border-collapse cb:text-left">
					<thead>
						<tr class="cb:bg-slate-50/80 cb:border-b cb:border-slate-200">
							<th class="cb:w-10 cb:px-4 cb:py-3"><input type="checkbox" id="cblms-enroll-select-all" /></th>
							<th class="cb:px-4 cb:py-3 cb:text-xs cb:font-semibold cb:text-slate-500 cb:uppercase cb:tracking-wider"><?php esc_html_e( 'Date', 'cartvai-lms' ); ?></th>
							<th class="cb:px-4 cb:py-3 cb:text-xs cb:font-semibold cb:text-slate-500 cb:uppercase cb:tracking-wider"><?php esc_html_e( 'Course', 'cartvai-lms' ); ?></th>
							<th class="cb:px-4 cb:py-3 cb:text-xs cb:font-semibold cb:text-slate-500 cb:uppercase cb:tracking-wider"><?php esc_html_e( 'Student', 'cartvai-lms' ); ?></th>
							<th class="cb:px-4 cb:py-3 cb:text-xs cb:font-semibold cb:text-slate-500 cb:uppercase cb:tracking-wider"><?php esc_html_e( 'Status', 'cartvai-lms' ); ?></th>
							<th class="cb:px-4 cb:py-3 cb:text-xs cb:font-semibold cb:text-slate-500 cb:uppercase cb:tracking-wider cb:text-right"><?php esc_html_e( 'Actions', 'cartvai-lms' ); ?></th>
						</tr>
					</thead>
					<tbody class="cb:divide-y cb:divide-slate-100">
						<?php if ( empty( $rows ) ) : ?>
							<tr><td colspan="6" class="cb:px-4 cb:py-10 cb:text-center cb:text-sm cb:text-slate-500"><?php esc_html_e( 'No enrollments match the current filters.', 'cartvai-lms' ); ?></td></tr>
						<?php else : ?>
							<?php foreach ( $rows as $row ) :
								$order_ref  = get_post_meta( $row->ID, '_cblms_order_id', true ) ?: get_post_meta( $row->ID, '_cblms_legacy_order_id', true );
								$is_active  = 'completed' === $row->post_status;
								$toggle_to  = $is_active ? 'cancelled' : 'completed';
								$toggle_url = wp_nonce_url(
									admin_url( 'admin-post.php?action=cblms_toggle_enrollment&enroll_id=' . $row->ID . '&to=' . $toggle_to ),
									'cblms_toggle_' . $row->ID
								);
								$del_url    = wp_nonce_url(
									admin_url( 'admin-post.php?action=cblms_toggle_enrollment&enroll_id=' . $row->ID . '&to=delete' ),
									'cblms_toggle_' . $row->ID
								);
								$sname      = $row->display_name ?: ( 'User #' . $row->post_author );
								$initial    = mb_strtoupper( mb_substr( $sname, 0, 1 ) );
								$course_url = $row->post_parent ? get_permalink( (int) $row->post_parent ) : '';
								$badge_cls  = $is_active
									? 'cb:bg-emerald-50 cb:text-emerald-700 cb:border-emerald-200'
									: ( 'cancelled' === $row->post_status
										? 'cb:bg-rose-50 cb:text-rose-700 cb:border-rose-200'
										: 'cb:bg-amber-50 cb:text-amber-700 cb:border-amber-200' );
								$status_lbl = $is_active ? __( 'Approved', 'cartvai-lms' ) : ucfirst( $row->post_status );
								?>
								<tr class="cb:hover:bg-slate-50/70 cb:transition">
									<td class="cb:px-4 cb:py-3.5 cb:align-middle">
										<input type="checkbox" class="cblms-enroll-check" value="<?php echo esc_attr( (string) $row->ID ); ?>" />
									</td>
									<td class="cb:px-4 cb:py-3.5 cb:align-middle cb:whitespace-nowrap">
										<div class="cb:text-sm cb:font-medium cb:text-slate-800"><?php echo esc_html( mysql2date( 'F j, Y', $row->post_date ) ); ?></div>
										<div class="cb:text-xs cb:text-slate-400"><?php echo esc_html( mysql2date( 'g:i A', $row->post_date ) ); ?></div>
									</td>
									<td class="cb:px-4 cb:py-3.5 cb:align-middle">
										<div class="cb:flex cb:items-center cb:gap-1.5">
											<span class="cb:text-sm cb:font-semibold cb:text-slate-900"><?php echo esc_html( $row->course_title ?: '#' . $row->post_parent ); ?></span>
											<?php if ( $course_url ) : ?>
												<a href="<?php echo esc_url( $course_url ); ?>" target="_blank" rel="noopener noreferrer" class="cb:text-slate-400 cb:hover:text-teal-700 cb:no-underline cb:text-xs" title="<?php esc_attr_e( 'View Course', 'cartvai-lms' ); ?>">&#8599;</a>
											<?php endif; ?>
										</div>
										<?php if ( $order_ref ) : ?>
											<span class="cb:mt-1 cb:inline-flex cb:items-center cb:rounded cb:bg-slate-100 cb:px-1.5 cb:py-0.5 cb:text-[11px] cb:font-medium cb:text-slate-500"><?php echo esc_html( 'Order #' . $order_ref ); ?></span>
										<?php endif; ?>
									</td>
									<td class="cb:px-4 cb:py-3.5 cb:align-middle">
										<div class="cb:flex cb:items-center cb:gap-2.5">
											<span class="cb:inline-flex cb:items-center cb:justify-center cb:w-8 cb:h-8 cb:rounded-full cb:bg-teal-50 cb:text-teal-700 cb:text-xs cb:font-bold cb:shrink-0"><?php echo esc_html( $initial ); ?></span>
											<div>
												<div class="cb:text-sm cb:font-medium cb:text-slate-900"><?php echo esc_html( $sname ); ?></div>
												<?php if ( $row->user_email ) : ?>
													<div class="cb:text-xs cb:text-slate-500"><?php echo esc_html( $row->user_email ); ?></div>
												<?php endif; ?>
											</div>
										</div>
									</td>
									<td class="cb:px-4 cb:py-3.5 cb:align-middle">
										<span class="cb:inline-flex cb:items-center cb:rounded-full cb:border cb:px-2.5 cb:py-0.5 cb:text-xs cb:font-semibold <?php echo esc_attr( $badge_cls ); ?>">
											<?php echo esc_html( $status_lbl ); ?>
										</span>
									</td>
									<td class="cb:px-4 cb:py-3.5 cb:align-middle cb:text-right cb:whitespace-nowrap">
										<div class="cb:inline-flex cb:items-center cb:gap-1.5">
											<a href="<?php echo esc_url( $toggle_url ); ?>" class="cb:inline-flex cb:items-center cb:rounded-md cb:border cb:border-slate-200 cb:bg-white cb:hover:bg-slate-50 cb:px-2.5 cb:py-1 cb:text-xs cb:font-medium cb:text-slate-700 cb:no-underline">
												<?php echo $is_active ? esc_html__( 'Cancel', 'cartvai-lms' ) : esc_html__( 'Approve', 'cartvai-lms' ); ?>
											</a>
											<a href="<?php echo esc_url( $del_url ); ?>" class="cblms-confirm-delete cb:inline-flex cb:items-center cb:rounded-md cb:border cb:border-rose-200 cb:bg-white cb:hover:bg-rose-50 cb:px-2.5 cb:py-1 cb:text-xs cb:font-medium cb:text-rose-600 cb:no-underline">
												<?php esc_html_e( 'Delete', 'cartvai-lms' ); ?>
											</a>
										</div>
									</td>
								</tr>
							<?php endforeach; ?>
						<?php endif; ?>
					</tbody>
				</table>
			</div>

			<?php self::render_admin_pagination( $total_pages, $paged ); ?>

			<!-- Manual Enrollment Modal -->
			<div id="cblms-enroll-drawer" class="cb:fixed cb:inset-0 cb:z-50 cb:bg-slate-900/50 cb:flex cb:items-center cb:justify-center cb:p-4" hidden>
				<div class="cb:bg-white cb:rounded-2xl cb:border cb:border-slate-200 cb:shadow-xl cb:w-full cb:max-w-md cb:overflow-hidden">
					<div class="cb:flex cb:items-center cb:justify-between cb:px-5 cb:py-4 cb:border-b cb:border-slate-200">
						<h2 class="cb:text-base cb:font-bold cb:text-slate-900 cb:m-0"><?php esc_html_e( 'Enroll a Student', 'cartvai-lms' ); ?></h2>
						<button type="button" id="cblms-close-enroll-drawer" class="cb:bg-transparent cb:border-0 cb:text-slate-400 cb:hover:text-slate-700 cb:text-lg cb:cursor-pointer">&#10005;</button>
					</div>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cb:p-5 cb:space-y-4">
						<input type="hidden" name="action" value="cblms_manual_enroll" />
						<?php wp_nonce_field( 'cblms_manual_enroll' ); ?>
						<div>
							<label class="cb:block cb:text-xs cb:font-semibold cb:text-slate-700 cb:mb-1.5"><?php esc_html_e( 'Student Email', 'cartvai-lms' ); ?></label>
							<input type="email" name="user_email" required placeholder="student@example.com" class="cb:w-full cb:h-10 cb:rounded-lg cb:border cb:border-slate-300 cb:px-3 cb:text-sm cb:text-slate-900" />
						</div>
						<div>
							<label class="cb:block cb:text-xs cb:font-semibold cb:text-slate-700 cb:mb-1.5"><?php esc_html_e( 'Select Course', 'cartvai-lms' ); ?></label>
							<select name="course_id" required class="cb:w-full cb:h-10 cb:rounded-lg cb:border cb:border-slate-300 cb:bg-white cb:px-3 cb:text-sm cb:text-slate-900">
								<?php foreach ( $courses as $c ) : ?>
									<option value="<?php echo esc_attr( (string) $c->ID ); ?>"><?php echo esc_html( $c->post_title ); ?></option>
								<?php endforeach; ?>
							</select>
						</div>
						<div class="cb:flex cb:items-center cb:justify-end cb:gap-2 cb:pt-2">
							<button type="button" id="cblms-cancel-enroll-drawer" class="cb:rounded-lg cb:border cb:border-slate-300 cb:bg-white cb:px-4 cb:py-2 cb:text-xs cb:font-semibold cb:text-slate-700 cb:cursor-pointer"><?php esc_html_e( 'Cancel', 'cartvai-lms' ); ?></button>
							<button type="submit" class="cb:rounded-lg cb:border-0 cb:bg-teal-700 cb:hover:bg-teal-800 cb:px-4 cb:py-2 cb:text-xs cb:font-semibold cb:text-white cb:cursor-pointer"><?php esc_html_e( 'Enroll Student', 'cartvai-lms' ); ?></button>
						</div>
					</form>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Render Quiz Attempts Admin Page (with Course/Quiz/Result/Search filters, Attempt Count & Pagination).
	 */
	public static function render_quiz_attempts_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$view_attempt_id = absint( $_GET['attempt_id'] ?? 0 );
		if ( $view_attempt_id > 0 ) {
			self::render_quiz_attempt_detail_page( $view_attempt_id );
			return;
		}

		$courses    = get_posts( array( 'post_type' => 'cv_course', 'post_status' => 'any', 'posts_per_page' => -1 ) );
		$quizzes    = get_posts( array( 'post_type' => 'cv_quiz', 'post_status' => 'any', 'posts_per_page' => -1 ) );
		$course_id  = absint( $_GET['course_id'] ?? 0 );
		$quiz_id    = absint( $_GET['quiz_id'] ?? 0 );
		$result     = sanitize_key( wp_unslash( $_GET['result'] ?? '' ) );
		$search     = sanitize_text_field( wp_unslash( $_GET['s'] ?? '' ) );
		$paged      = max( 1, absint( $_GET['paged'] ?? 1 ) );
		$per_page   = 25;

		$data        = CBLMS_Quizzes::query_attempts(
			array(
				'course_id' => $course_id,
				'quiz_id'   => $quiz_id,
				'result'    => $result,
				'search'    => $search,
				'per_page'  => $per_page,
				'paged'     => $paged,
			)
		);
		$total_pages = (int) ceil( $data['total'] / $per_page );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'CartVai LMS — Quiz Attempts', 'cartvai-lms' ); ?> (<?php echo esc_html( number_format_i18n( $data['total'] ) ); ?>)</h1>

			<form method="get" style="margin:12px 0;display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
				<input type="hidden" name="page" value="cblms-quiz-attempts" />
				<select name="course_id">
					<option value="0"><?php esc_html_e( 'All Courses', 'cartvai-lms' ); ?></option>
					<?php foreach ( $courses as $c ) : ?>
						<option value="<?php echo esc_attr( (string) $c->ID ); ?>" <?php selected( $course_id, $c->ID ); ?>><?php echo esc_html( $c->post_title ); ?></option>
					<?php endforeach; ?>
				</select>
				<select name="quiz_id">
					<option value="0"><?php esc_html_e( 'All Quizzes', 'cartvai-lms' ); ?></option>
					<?php foreach ( $quizzes as $qz ) : ?>
						<option value="<?php echo esc_attr( (string) $qz->ID ); ?>" <?php selected( $quiz_id, $qz->ID ); ?>><?php echo esc_html( $qz->post_title ); ?></option>
					<?php endforeach; ?>
				</select>
				<select name="result">
					<option value=""><?php esc_html_e( 'All Results', 'cartvai-lms' ); ?></option>
					<option value="pass" <?php selected( $result, 'pass' ); ?>><?php esc_html_e( 'Pass', 'cartvai-lms' ); ?></option>
					<option value="fail" <?php selected( $result, 'fail' ); ?>><?php esc_html_e( 'Fail', 'cartvai-lms' ); ?></option>
				</select>
				<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Student name, email, or quiz', 'cartvai-lms' ); ?>" />
				<button type="submit" class="button"><?php esc_html_e( 'Filter', 'cartvai-lms' ); ?></button>
			</form>

			<table class="widefat striped">
				<thead>
					<tr>
						<th>ID</th>
						<th><?php esc_html_e( 'Student', 'cartvai-lms' ); ?></th>
						<th><?php esc_html_e( 'Quiz & Course', 'cartvai-lms' ); ?></th>
						<th><?php esc_html_e( 'Total Attempts by Student', 'cartvai-lms' ); ?></th>
						<th><?php esc_html_e( 'Score', 'cartvai-lms' ); ?></th>
						<th><?php esc_html_e( 'Result', 'cartvai-lms' ); ?></th>
						<th><?php esc_html_e( 'Date', 'cartvai-lms' ); ?></th>
						<th><?php esc_html_e( 'Actions', 'cartvai-lms' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $data['rows'] ) ) : ?>
						<tr><td colspan="8"><?php esc_html_e( 'No quiz attempts found.', 'cartvai-lms' ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $data['rows'] as $row ) :
							$del_url = wp_nonce_url(
								admin_url( 'admin-post.php?action=cblms_delete_attempt&attempt_id=' . $row->attempt_id ),
								'cblms_del_attempt_' . $row->attempt_id
							);
							?>
							<tr>
								<td>#<?php echo esc_html( (string) $row->attempt_id ); ?></td>
								<td><?php echo esc_html( ( $row->display_name ?: 'User #' . $row->user_id ) . ( $row->user_email ? ' (' . $row->user_email . ')' : '' ) ); ?></td>
								<td>
									<strong><?php echo esc_html( $row->quiz_title ?: '#' . $row->quiz_id ); ?></strong><br />
									<small><?php echo esc_html( $row->course_title ?: '' ); ?></small>
								</td>
								<td><strong><?php echo esc_html( (string) $row->student_attempt_count ); ?></strong></td>
								<td>
									<?php echo esc_html( $row->earned_marks . ' / ' . $row->total_marks ); ?>
									<?php if ( '' !== trim( wp_strip_all_tags( (string) ( $row->instructor_feedback ?? '' ) ) ) ) : ?>
										<br /><span class="cblms-feedback-chip"><?php esc_html_e( 'Feedback Sent', 'cartvai-lms' ); ?></span>
									<?php endif; ?>
								</td>
								<td><span class="cblms-pill <?php echo 'pass' === $row->result ? 'is-pass' : 'is-fail'; ?>"><?php echo esc_html( strtoupper( $row->result ) ); ?></span></td>
								<td><?php echo esc_html( $row->ended_at ); ?></td>
								<td>
									<a href="<?php echo esc_url( add_query_arg( 'attempt_id', (int) $row->attempt_id ) ); ?>" class="button button-small button-primary"><?php esc_html_e( 'Details', 'cartvai-lms' ); ?></a>
									<a href="<?php echo esc_url( $del_url ); ?>" class="button button-small button-link-delete"><?php esc_html_e( 'Delete', 'cartvai-lms' ); ?></a>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>

			<?php self::render_admin_pagination( $total_pages, $paged ); ?>
		</div>
		<?php
	}

	/**
	 * Render rich single Quiz Attempt Detail View with Summary, Quiz Overview, Review actions & Instructor Feedback.
	 */
	public static function render_quiz_attempt_detail_page( int $attempt_id ): void {
		$details = CBLMS_Quizzes::get_attempt_details( $attempt_id );
		$back    = remove_query_arg( array( 'attempt_id', 'feedback_saved' ) );
		?>
		<div class="wrap cblms-admin-attempt-wrap">
			<p style="margin:8px 0 12px;">
				<a href="<?php echo esc_url( $back ); ?>" class="button">&larr; <?php esc_html_e( 'Back to Quiz Attempts', 'cartvai-lms' ); ?></a>
			</p>

			<?php if ( empty( $details ) ) : ?>
				<div class="notice notice-error"><p><?php esc_html_e( 'Quiz attempt not found.', 'cartvai-lms' ); ?></p></div>
			<?php return; endif; ?>

			<?php
			$s     = $details['summary'];
			$items = $details['items'];
			?>

			<?php if ( ! empty( $_GET['feedback_saved'] ) ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Instructor feedback saved successfully.', 'cartvai-lms' ); ?></p></div>
			<?php endif; ?>

			<?php if ( '' !== $s['course_title'] ) : ?>
				<p class="cblms-detail-course"><?php echo esc_html( 'Course: ' . $s['course_title'] ); ?></p>
			<?php endif; ?>
			<h1 class="cblms-detail-title"><?php echo esc_html( 'Quiz: ' . $s['quiz_title'] ); ?></h1>

			<div class="cblms-attempt-summary-card" id="cblms-admin-summary-card" data-attempt-id="<?php echo esc_attr( (string) $attempt_id ); ?>">
				<div class="cblms-summary-cell is-student">
					<span class="cblms-summary-label"><?php esc_html_e( 'Attempt By', 'cartvai-lms' ); ?></span>
					<div class="cblms-student-chip">
						<span class="cblms-avatar-circle"><?php echo esc_html( $s['student_initials'] ); ?></span>
						<div>
							<strong><?php echo esc_html( $s['student_name'] ); ?></strong>
							<?php if ( '' !== $s['student_email'] ) : ?>
								<small><?php echo esc_html( $s['student_email'] ); ?></small>
							<?php endif; ?>
							<small><?php echo esc_html( sprintf( __( 'Attempts: %d', 'cartvai-lms' ), (int) $s['student_attempt_count'] ) ); ?></small>
						</div>
					</div>
				</div>
				<div class="cblms-summary-cell">
					<span class="cblms-summary-label"><?php esc_html_e( 'Date', 'cartvai-lms' ); ?></span>
					<strong class="cblms-summary-val"><?php echo esc_html( $s['date_formatted'] ); ?></strong>
				</div>
				<div class="cblms-summary-cell">
					<span class="cblms-summary-label"><?php esc_html_e( 'Question', 'cartvai-lms' ); ?></span>
					<strong class="cblms-summary-val"><?php echo esc_html( (string) $s['total_questions'] ); ?></strong>
				</div>
				<div class="cblms-summary-cell">
					<span class="cblms-summary-label"><?php esc_html_e( 'Quiz Time', 'cartvai-lms' ); ?></span>
					<strong class="cblms-summary-val"><?php echo esc_html( $s['quiz_time_formatted'] ); ?></strong>
				</div>
				<div class="cblms-summary-cell">
					<span class="cblms-summary-label"><?php esc_html_e( 'Attempt Time', 'cartvai-lms' ); ?></span>
					<strong class="cblms-summary-val"><?php echo esc_html( $s['attempt_time_formatted'] ); ?></strong>
				</div>
				<div class="cblms-summary-cell">
					<span class="cblms-summary-label"><?php esc_html_e( 'Total Marks', 'cartvai-lms' ); ?></span>
					<strong class="cblms-summary-val"><?php echo esc_html( $s['total_marks'] ); ?></strong>
				</div>
				<div class="cblms-summary-cell">
					<span class="cblms-summary-label"><?php esc_html_e( 'Pass Marks', 'cartvai-lms' ); ?></span>
					<strong class="cblms-summary-val"><?php echo esc_html( $s['pass_marks'] . ' (' . $s['passing_grade'] . '%)' ); ?></strong>
				</div>
				<div class="cblms-summary-cell">
					<span class="cblms-summary-label"><?php esc_html_e( 'Correct Answer', 'cartvai-lms' ); ?></span>
					<strong class="cblms-summary-val" id="cblms-sum-correct"><?php echo esc_html( (string) $s['correct_count'] ); ?></strong>
				</div>
				<div class="cblms-summary-cell">
					<span class="cblms-summary-label"><?php esc_html_e( 'Incorrect Answer', 'cartvai-lms' ); ?></span>
					<strong class="cblms-summary-val" id="cblms-sum-incorrect"><?php echo esc_html( (string) $s['incorrect_count'] ); ?></strong>
				</div>
				<div class="cblms-summary-cell">
					<span class="cblms-summary-label"><?php esc_html_e( 'Earned Marks', 'cartvai-lms' ); ?></span>
					<strong class="cblms-summary-val" id="cblms-sum-earned"><?php echo esc_html( $s['earned_marks'] . ' (' . $s['percentage'] . '%)' ); ?></strong>
				</div>
				<div class="cblms-summary-cell">
					<span class="cblms-summary-label"><?php esc_html_e( 'Result', 'cartvai-lms' ); ?></span>
					<span id="cblms-sum-result" class="cblms-pill <?php echo 'pass' === $s['result'] ? 'is-pass' : 'is-fail'; ?>"><?php echo esc_html( ucfirst( $s['result'] ) ); ?></span>
				</div>
			</div>

			<h2 style="margin:22px 0 12px;"><?php esc_html_e( 'Quiz Overview', 'cartvai-lms' ); ?></h2>
			<table class="widefat cblms-overview-table">
				<thead>
					<tr>
						<th style="width:46px;"><?php esc_html_e( 'No', 'cartvai-lms' ); ?></th>
						<th style="width:90px;"><?php esc_html_e( 'Type', 'cartvai-lms' ); ?></th>
						<th><?php esc_html_e( 'Questions', 'cartvai-lms' ); ?></th>
						<th><?php esc_html_e( 'Given Answer', 'cartvai-lms' ); ?></th>
						<th><?php esc_html_e( 'Correct Answer', 'cartvai-lms' ); ?></th>
						<th style="width:120px;"><?php esc_html_e( 'Result', 'cartvai-lms' ); ?></th>
						<th style="width:110px;"><?php esc_html_e( 'Review', 'cartvai-lms' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $items ) ) : ?>
						<tr><td colspan="7"><?php esc_html_e( 'No question responses recorded for this attempt.', 'cartvai-lms' ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $items as $idx => $item ) :
							$type_label = ucwords( str_replace( '_', ' ', $item['question_type'] ) );
							?>
							<tr data-answer-row-id="<?php echo esc_attr( (string) $item['answer_row_id'] ); ?>">
								<td><?php echo esc_html( (string) ( $idx + 1 ) ); ?></td>
								<td><span class="cblms-type-badge"><?php echo esc_html( $type_label ); ?></span></td>
								<td><strong><?php echo esc_html( $item['question_title'] ); ?></strong></td>
								<td><?php echo esc_html( $item['chosen'] ); ?></td>
								<td><?php echo esc_html( $item['correct'] ); ?></td>
								<td class="cblms-row-result-cell">
									<span class="cblms-pill <?php echo $item['is_correct'] ? 'is-pass' : 'is-fail'; ?>">
										<?php echo $item['is_correct'] ? esc_html__( 'Correct', 'cartvai-lms' ) : esc_html__( 'Incorrect', 'cartvai-lms' ); ?>
									</span>
									<small class="cblms-row-score"><?php echo esc_html( 'Score: ' . $item['achieved_mark'] . '/' . $item['question_mark'] ); ?></small>
								</td>
								<td>
									<div class="cblms-review-btns">
										<button type="button" class="cblms-rev-btn cblms-rev-pass <?php echo $item['is_correct'] ? 'is-active' : ''; ?>" data-attempt-id="<?php echo esc_attr( (string) $attempt_id ); ?>" data-answer-row-id="<?php echo esc_attr( (string) $item['answer_row_id'] ); ?>" data-mark="1" title="<?php esc_attr_e( 'Mark Correct', 'cartvai-lms' ); ?>">&#10003;</button>
										<button type="button" class="cblms-rev-btn cblms-rev-fail <?php echo ! $item['is_correct'] ? 'is-active' : ''; ?>" data-attempt-id="<?php echo esc_attr( (string) $attempt_id ); ?>" data-answer-row-id="<?php echo esc_attr( (string) $item['answer_row_id'] ); ?>" data-mark="0" title="<?php esc_attr_e( 'Mark Incorrect', 'cartvai-lms' ); ?>">&#10005;</button>
									</div>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>

			<div class="cblms-feedback-panel">
				<h2><?php esc_html_e( 'Instructor Feedback', 'cartvai-lms' ); ?></h2>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="cblms-admin-feedback-form" data-attempt-id="<?php echo esc_attr( (string) $attempt_id ); ?>">
					<input type="hidden" name="action" value="cblms_save_attempt_feedback" />
					<input type="hidden" name="attempt_id" value="<?php echo esc_attr( (string) $attempt_id ); ?>" />
					<?php wp_nonce_field( 'cblms_attempt_feedback_' . $attempt_id ); ?>
					<textarea name="instructor_feedback" id="cblms-admin-feedback-input" rows="4" class="large-text" placeholder="<?php esc_attr_e( 'Write detailed feedback for this student...', 'cartvai-lms' ); ?>"><?php echo esc_textarea( wp_strip_all_tags( $s['instructor_feedback'] ) ); ?></textarea>
					<div class="cblms-feedback-actions">
						<button type="submit" class="button button-primary" id="cblms-admin-feedback-btn"><?php esc_html_e( 'Save Feedback', 'cartvai-lms' ); ?></button>
						<span id="cblms-admin-feedback-status" class="cblms-feedback-status"></span>
					</div>
				</form>
			</div>
		</div>
		<?php
	}

	/**
	 * Render WP Admin Course Reviews moderation & management page.
	 */
	public static function render_reviews_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$courses   = get_posts( array( 'post_type' => 'cv_course', 'post_status' => 'any', 'posts_per_page' => -1 ) );
		$course_id = absint( $_GET['course_id'] ?? 0 );
		$status    = sanitize_key( wp_unslash( $_GET['status'] ?? 'all' ) );
		$rating    = absint( $_GET['rating'] ?? 0 );
		$search    = sanitize_text_field( wp_unslash( $_GET['s'] ?? '' ) );
		$paged     = max( 1, absint( $_GET['paged'] ?? 1 ) );
		$per_page  = 25;

		$data        = CBLMS_Engagement::query_reviews(
			array(
				'course_id'          => $course_id,
				'status'             => $status,
				'rating'             => $rating,
				'search'             => $search,
				'only_valid_courses' => $course_id > 0,
				'per_page'           => $per_page,
				'paged'              => $paged,
			)
		);
		$total_pages = (int) ceil( $data['total'] / $per_page );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'CartVai LMS — Course Reviews', 'cartvai-lms' ); ?> (<?php echo esc_html( number_format_i18n( $data['total'] ) ); ?>)</h1>

			<form method="get" style="margin:12px 0;display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
				<input type="hidden" name="page" value="cblms-reviews" />
				<select name="course_id">
					<option value="0"><?php esc_html_e( 'All Courses', 'cartvai-lms' ); ?></option>
					<?php foreach ( $courses as $c ) : ?>
						<option value="<?php echo esc_attr( (string) $c->ID ); ?>" <?php selected( $course_id, $c->ID ); ?>><?php echo esc_html( $c->post_title ); ?></option>
					<?php endforeach; ?>
				</select>
				<select name="status">
					<option value="all" <?php selected( $status, 'all' ); ?>><?php esc_html_e( 'All Statuses', 'cartvai-lms' ); ?></option>
					<option value="approved" <?php selected( $status, 'approved' ); ?>><?php esc_html_e( 'Approved', 'cartvai-lms' ); ?></option>
					<option value="pending" <?php selected( $status, 'pending' ); ?>><?php esc_html_e( 'Pending / Hidden', 'cartvai-lms' ); ?></option>
				</select>
				<select name="rating">
					<option value="0"><?php esc_html_e( 'All Ratings', 'cartvai-lms' ); ?></option>
					<?php for ( $r = 5; $r >= 1; $r-- ) : ?>
						<option value="<?php echo esc_attr( (string) $r ); ?>" <?php selected( $rating, $r ); ?>><?php echo esc_html( $r . ' ★' ); ?></option>
					<?php endfor; ?>
				</select>
				<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Student, review text, or course', 'cartvai-lms' ); ?>" />
				<button type="submit" class="button"><?php esc_html_e( 'Filter', 'cartvai-lms' ); ?></button>
			</form>

			<table class="widefat striped">
				<thead>
					<tr>
						<th>ID</th>
						<th><?php esc_html_e( 'Course', 'cartvai-lms' ); ?></th>
						<th><?php esc_html_e( 'Student', 'cartvai-lms' ); ?></th>
						<th><?php esc_html_e( 'Rating', 'cartvai-lms' ); ?></th>
						<th><?php esc_html_e( 'Review', 'cartvai-lms' ); ?></th>
						<th><?php esc_html_e( 'Status', 'cartvai-lms' ); ?></th>
						<th><?php esc_html_e( 'Date', 'cartvai-lms' ); ?></th>
						<th><?php esc_html_e( 'Actions', 'cartvai-lms' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $data['rows'] ) ) : ?>
						<tr><td colspan="8"><?php esc_html_e( 'No reviews found.', 'cartvai-lms' ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $data['rows'] as $row ) :
							$stars       = max( 1, min( 5, absint( $row->rating ) ) );
							$is_approved = in_array( (string) $row->comment_approved, array( '1', 'approved' ), true );
							$toggle_op   = $is_approved ? 'unapprove' : 'approve';
							$toggle_url  = wp_nonce_url(
								admin_url( 'admin-post.php?action=cblms_manage_review&op=' . $toggle_op . '&comment_id=' . $row->comment_ID ),
								'cblms_review_op_' . $row->comment_ID
							);
							$del_url     = wp_nonce_url(
								admin_url( 'admin-post.php?action=cblms_manage_review&op=delete&comment_id=' . $row->comment_ID ),
								'cblms_review_op_' . $row->comment_ID
							);
							?>
							<tr>
								<td>#<?php echo esc_html( (string) $row->comment_ID ); ?></td>
								<td><?php echo esc_html( $row->course_title ?: ( 'Course #' . $row->comment_post_ID ) ); ?></td>
								<td><?php echo esc_html( $row->comment_author . ( $row->comment_author_email ? ' (' . $row->comment_author_email . ')' : '' ) ); ?></td>
								<td><span class="cblms-rating"><?php echo esc_html( str_repeat( '★', $stars ) . ' (' . $stars . ')' ); ?></span></td>
								<td><?php echo esc_html( $row->comment_content ); ?></td>
								<td>
									<span class="cblms-pill <?php echo $is_approved ? 'is-pass' : 'is-fail'; ?>">
										<?php echo $is_approved ? esc_html__( 'Approved', 'cartvai-lms' ) : esc_html__( 'Hidden', 'cartvai-lms' ); ?>
									</span>
								</td>
								<td><?php echo esc_html( $row->comment_date ); ?></td>
								<td>
									<a href="<?php echo esc_url( $toggle_url ); ?>" class="button button-small"><?php echo $is_approved ? esc_html__( 'Hide', 'cartvai-lms' ) : esc_html__( 'Approve', 'cartvai-lms' ); ?></a>
									<a href="<?php echo esc_url( $del_url ); ?>" class="button button-small button-link-delete"><?php esc_html_e( 'Delete', 'cartvai-lms' ); ?></a>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>

			<?php self::render_admin_pagination( $total_pages, $paged ); ?>
		</div>
		<?php
	}

	/**
	 * Render WP Admin pagination bar cleanly preserving query filters.
	 */
	private static function render_admin_pagination( int $total_pages, int $paged ): void {
		if ( $total_pages <= 1 ) {
			return;
		}
		$links = paginate_links(
			array(
				'base'      => esc_url_raw( add_query_arg( 'paged', '%#%' ) ),
				'format'    => '',
				'prev_text' => '&laquo;',
				'next_text' => '&raquo;',
				'total'     => $total_pages,
				'current'   => $paged,
			)
		);
		if ( $links ) {
			echo '<div class="tablenav"><div class="tablenav-pages">' . wp_kses_post( $links ) . '</div></div>';
		}
	}

	public static function handle_manual_enroll(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Forbidden' );
		}
		check_admin_referer( 'cblms_manual_enroll' );
		$email     = sanitize_email( wp_unslash( $_POST['user_email'] ?? '' ) );
		$course_id = absint( $_POST['course_id'] ?? 0 );
		$user      = get_user_by( 'email', $email );
		if ( $user && $course_id > 0 ) {
			CBLMS_Enrollment::enroll_user( $course_id, (int) $user->ID );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::MENU_SLUG ) );
		exit;
	}

	public static function handle_toggle_enrollment(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Forbidden' );
		}
		$enroll_id = absint( $_GET['enroll_id'] ?? 0 );
		check_admin_referer( 'cblms_toggle_' . $enroll_id );
		$to = sanitize_key( wp_unslash( $_GET['to'] ?? 'cancelled' ) );
		if ( 'cv_enrollment' === get_post_type( $enroll_id ) ) {
			if ( 'delete' === $to ) {
				wp_delete_post( $enroll_id, true );
			} elseif ( in_array( $to, array( 'completed', 'cancelled' ), true ) ) {
				wp_update_post( array( 'ID' => $enroll_id, 'post_status' => $to ) );
			}
		}
		wp_safe_redirect( wp_get_referer() ?: admin_url( 'admin.php?page=' . self::MENU_SLUG ) );
		exit;
	}

	public static function handle_bulk_enrollments(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Forbidden' );
		}
		check_admin_referer( 'cblms_bulk_enrollments' );
		$op  = sanitize_key( wp_unslash( $_POST['bulk_op'] ?? '' ) );
		$ids = isset( $_POST['enroll_ids'] ) && is_array( $_POST['enroll_ids'] ) ? array_map( 'absint', wp_unslash( $_POST['enroll_ids'] ) ) : array();
		foreach ( $ids as $eid ) {
			if ( $eid <= 0 || 'cv_enrollment' !== get_post_type( $eid ) ) {
				continue;
			}
			if ( 'approve' === $op ) {
				wp_update_post( array( 'ID' => $eid, 'post_status' => 'completed' ) );
			} elseif ( 'cancel' === $op ) {
				wp_update_post( array( 'ID' => $eid, 'post_status' => 'cancelled' ) );
			} elseif ( 'delete' === $op ) {
				wp_delete_post( $eid, true );
			}
		}
		wp_safe_redirect( add_query_arg( 'bulk_done', '1', wp_get_referer() ?: admin_url( 'admin.php?page=' . self::MENU_SLUG ) ) );
		exit;
	}

	public static function handle_delete_attempt(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Forbidden' );
		}
		$attempt_id = absint( $_GET['attempt_id'] ?? 0 );
		check_admin_referer( 'cblms_del_attempt_' . $attempt_id );
		global $wpdb;
		$wpdb->delete( CBLMS_Database::table( 'quiz_attempt_answers' ), array( 'attempt_id' => $attempt_id ), array( '%d' ) );
		$wpdb->delete( CBLMS_Database::table( 'quiz_attempts' ), array( 'attempt_id' => $attempt_id ), array( '%d' ) );
		wp_safe_redirect( wp_get_referer() ?: admin_url( 'admin.php?page=cblms-quiz-attempts' ) );
		exit;
	}

	public static function render_settings_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$enroll_statuses = CBLMS_Enrollment::get_enroll_statuses();
		$all_statuses    = class_exists( 'CARTVAI_Orders' ) ? CARTVAI_Orders::get_statuses() : array(
			'confirmed'  => 'Confirmed',
			'processing' => 'Processing',
			'delivered'  => 'Delivered',
		);
		$migrated_at     = (string) get_option( 'cblms_migrated_at', '' );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'CartVai LMS — Settings & Migration', 'cartvai-lms' ); ?></h1>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="card" style="max-width:680px;padding:16px;margin-top:16px;">
				<input type="hidden" name="action" value="cblms_save_settings" />
				<?php wp_nonce_field( 'cblms_save_settings' ); ?>
				<h2><?php esc_html_e( 'Auto-Enrollment Order Statuses', 'cartvai-lms' ); ?></h2>
				<?php foreach ( $all_statuses as $key => $label ) : ?>
					<label style="display:inline-block;margin-right:14px;margin-bottom:6px;">
						<input type="checkbox" name="cblms_enroll_statuses[]" value="<?php echo esc_attr( $key ); ?>" <?php checked( in_array( $key, $enroll_statuses, true ) ); ?> />
						<?php echo esc_html( $label ); ?>
					</label>
				<?php endforeach; ?>
				<p style="margin-top:14px;"><button type="submit" class="button button-primary"><?php esc_html_e( 'Save Settings', 'cartvai-lms' ); ?></button></p>
			</form>

			<div class="card" style="max-width:680px;padding:16px;margin-top:16px;">
				<h2><?php esc_html_e( 'CartVai LMS Data Migrator', 'cartvai-lms' ); ?></h2>
				<p><?php echo $migrated_at ? esc_html( 'Last migrated: ' . $migrated_at ) : esc_html__( 'Not migrated yet.', 'cartvai-lms' ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="cblms_run_migration" />
					<?php wp_nonce_field( 'cblms_run_migration' ); ?>
					<button type="submit" class="button"><?php esc_html_e( 'Run Idempotent Migration', 'cartvai-lms' ); ?></button>
				</form>
			</div>
		</div>
		<?php
	}

	public static function handle_save_settings(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Forbidden' );
		}
		check_admin_referer( 'cblms_save_settings' );
		$statuses = isset( $_POST['cblms_enroll_statuses'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['cblms_enroll_statuses'] ) ) : array( 'confirmed', 'delivered' );
		update_option( 'cblms_enroll_statuses', $statuses );
		wp_safe_redirect( admin_url( 'admin.php?page=cblms-settings&updated=1' ) );
		exit;
	}

	public static function handle_run_migration(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Forbidden' );
		}
		check_admin_referer( 'cblms_run_migration' );
		CBLMS_Migrator::run();
		wp_safe_redirect( admin_url( 'admin.php?page=cblms-settings&migrated=1' ) );
		exit;
	}

	public static function ajax_add_topic(): void {
		check_ajax_referer( 'cblms_nonce', 'nonce' );
		$course_id = absint( $_POST['course_id'] ?? 0 );
		$title     = sanitize_text_field( wp_unslash( $_POST['title'] ?? '' ) );
		if ( ! current_user_can( 'edit_post', $course_id ) || '' === $title ) {
			wp_send_json_error( array( 'message' => 'Invalid request' ), 400 );
		}
		$tid = wp_insert_post(
			array(
				'post_type'   => 'cv_topic',
				'post_title'  => $title,
				'post_status' => 'publish',
				'post_parent' => $course_id,
			)
		);
		wp_send_json_success( array( 'id' => $tid, 'title' => $title ) );
	}

	public static function ajax_add_item(): void {
		check_ajax_referer( 'cblms_nonce', 'nonce' );
		$topic_id = absint( $_POST['topic_id'] ?? 0 );
		$type     = sanitize_key( wp_unslash( $_POST['type'] ?? 'cv_lesson' ) );
		$title    = sanitize_text_field( wp_unslash( $_POST['title'] ?? '' ) );
		if ( ! in_array( $type, array( 'cv_lesson', 'cv_quiz' ), true ) || ! current_user_can( 'edit_post', $topic_id ) || '' === $title ) {
			wp_send_json_error( array( 'message' => 'Invalid request' ), 400 );
		}
		$id = wp_insert_post(
			array(
				'post_type'   => $type,
				'post_title'  => $title,
				'post_status' => 'publish',
				'post_parent' => $topic_id,
			)
		);
		wp_send_json_success( array( 'id' => $id, 'edit_url' => get_edit_post_link( $id, 'raw' ) ) );
	}

	public static function ajax_add_question(): void {
		check_ajax_referer( 'cblms_nonce', 'nonce' );
		$quiz_id = absint( $_POST['quiz_id'] ?? 0 );
		if ( ! current_user_can( 'edit_post', $quiz_id ) ) {
			wp_send_json_error( array( 'message' => 'Forbidden' ), 403 );
		}
		$title   = sanitize_text_field( wp_unslash( $_POST['title'] ?? '' ) );
		$qtype   = sanitize_key( wp_unslash( $_POST['question_type'] ?? 'single_choice' ) );
		$mark    = max( 0.5, (float) ( $_POST['mark'] ?? 1 ) );
		$raw_ans = sanitize_textarea_field( wp_unslash( $_POST['answers'] ?? '' ) );

		if ( '' === $title || '' === $raw_ans ) {
			wp_send_json_error( array( 'message' => 'Missing question or answers' ), 400 );
		}

		global $wpdb;
		$q_tbl = CBLMS_Database::table( 'quiz_questions' );
		$a_tbl = CBLMS_Database::table( 'quiz_answers' );

		$wpdb->insert(
			$q_tbl,
			array(
				'quiz_id'        => $quiz_id,
				'question_title' => $title,
				'question_type'  => $qtype,
				'question_mark'  => $mark,
			),
			array( '%d', '%s', '%s', '%f' )
		);
		$qid = (int) $wpdb->insert_id;

		$lines = preg_split( '/\r\n|\r|\n/', $raw_ans );
		$order = 1;
		foreach ( $lines as $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}
			$is_correct = 0;
			if ( 0 === strpos( $line, '*' ) ) {
				$is_correct = 1;
				$line       = ltrim( substr( $line, 1 ) );
			}
			$wpdb->insert(
				$a_tbl,
				array(
					'question_id'  => $qid,
					'answer_title' => $line,
					'is_correct'   => $is_correct,
					'answer_order' => $order++,
				),
				array( '%d', '%s', '%d', '%d' )
			);
		}

		wp_send_json_success( array( 'question_id' => $qid ) );
	}

	public static function ajax_delete_question(): void {
		check_ajax_referer( 'cblms_nonce', 'nonce' );
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( array( 'message' => 'Forbidden' ), 403 );
		}
		$qid = absint( $_POST['question_id'] ?? 0 );
		global $wpdb;
		$wpdb->delete( CBLMS_Database::table( 'quiz_answers' ), array( 'question_id' => $qid ), array( '%d' ) );
		$wpdb->delete( CBLMS_Database::table( 'quiz_questions' ), array( 'question_id' => $qid ), array( '%d' ) );
		wp_send_json_success();
	}
}
