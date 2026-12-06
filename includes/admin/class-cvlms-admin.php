<?php
/**
 * Admin: menus, assets, pages and form handlers.
 *
 * @package CartVai_LMS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin controller.
 */
class CVLMS_Admin {

	const PER_PAGE = 20;

	/**
	 * Admin page slugs → [view, capability].
	 *
	 * @var array<string, array{0: string, 1: string}>
	 */
	private static array $pages = array(
		'cartvai-lms'         => array( 'dashboard', 'cvlms_teach' ),
		'cvlms-students'      => array( 'students', 'cvlms_teach' ),
		'cvlms-enrollments'   => array( 'enrollments', 'cvlms_manage' ),
		'cvlms-attempts'      => array( 'attempts', 'cvlms_teach' ),
		'cvlms-qa'            => array( 'qa', 'cvlms_teach' ),
		'cvlms-reviews'       => array( 'reviews', 'cvlms_teach' ),
		'cvlms-announcements' => array( 'announcements', 'cvlms_teach' ),
		'cvlms-certificates'  => array( 'certificates', 'cvlms_manage' ),
		'cvlms-settings'      => array( 'settings', 'cvlms_manage' ),
	);

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ), 9 );
		add_action( 'admin_menu', array( __CLASS__, 'register_submenus' ), 11 );
		add_filter( 'parent_file', array( __CLASS__, 'parent_file' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_filter( 'admin_body_class', array( __CLASS__, 'body_class' ) );

		$handlers = array(
			'save_settings',
			'enroll_add',
			'enroll_status',
			'enroll_delete',
			'cert_issue',
			'cert_revoke',
			'announce_create',
			'announce_delete',
			'attempt_delete',
			'attempt_feedback',
			'review_moderate',
			'qa_reply',
			'qa_delete',
			'qa_toggle',
			'progress_reset',
			'run_migration',
		);
		foreach ( $handlers as $h ) {
			add_action( 'admin_post_cvlms_' . $h, array( __CLASS__, 'handle_' . $h ) );
		}

		// Courses list table.
		add_filter( 'manage_cvlms_course_posts_columns', array( __CLASS__, 'course_columns' ) );
		add_action( 'manage_cvlms_course_posts_custom_column', array( __CLASS__, 'course_column' ), 10, 2 );
		add_filter( 'post_row_actions', array( __CLASS__, 'row_actions' ), 10, 2 );

		// Instructors only see and use their own content and media.
		add_action( 'pre_get_posts', array( __CLASS__, 'scope_instructor_lists' ) );
		add_filter( 'ajax_query_attachments_args', array( __CLASS__, 'scope_media' ) );

		// Instructor profile fields.
		add_action( 'show_user_profile', array( __CLASS__, 'profile_fields' ) );
		add_action( 'edit_user_profile', array( __CLASS__, 'profile_fields' ) );
		add_action( 'personal_options_update', array( __CLASS__, 'save_profile_fields' ) );
		add_action( 'edit_user_profile_update', array( __CLASS__, 'save_profile_fields' ) );

		add_filter( 'plugin_action_links_' . plugin_basename( CARTVAI_LMS_FILE ), array( __CLASS__, 'plugin_links' ) );
		add_action( 'admin_notices', array( __CLASS__, 'migration_notice' ) );
		add_action( 'admin_notices', array( __CLASS__, 'slug_conflict_notice' ) );
	}

	/* ------------------------------------------------------------------ menu */

	/**
	 * Top-level menu (priority 9 so CPT submenus attach to it).
	 */
	public static function register_menu(): void {
		add_menu_page(
			__( 'CartVai LMS', 'cartvai-lms' ),
			__( 'CartVai LMS', 'cartvai-lms' ),
			'cvlms_teach',
			'cartvai-lms',
			array( __CLASS__, 'render_page' ),
			'dashicons-welcome-learn-more',
			26
		);
		add_submenu_page( 'cartvai-lms', __( 'LMS Dashboard', 'cartvai-lms' ), __( 'Dashboard', 'cartvai-lms' ), 'cvlms_teach', 'cartvai-lms', array( __CLASS__, 'render_page' ) );
	}

	/**
	 * Remaining submenus after the post type entries.
	 */
	public static function register_submenus(): void {
		add_submenu_page( 'cartvai-lms', __( 'Course Categories', 'cartvai-lms' ), __( 'Categories', 'cartvai-lms' ), 'cvlms_manage', 'edit-tags.php?taxonomy=cvlms_course_cat&post_type=cvlms_course' );

		$labels = array(
			'cvlms-students'      => __( 'Students', 'cartvai-lms' ),
			'cvlms-enrollments'   => __( 'Enrollments', 'cartvai-lms' ),
			'cvlms-attempts'      => __( 'Quiz Attempts', 'cartvai-lms' ),
			'cvlms-qa'            => __( 'Q&A', 'cartvai-lms' ),
			'cvlms-reviews'       => __( 'Reviews', 'cartvai-lms' ),
			'cvlms-announcements' => __( 'Announcements', 'cartvai-lms' ),
			'cvlms-certificates'  => __( 'Certificates', 'cartvai-lms' ),
			'cvlms-settings'      => __( 'Settings', 'cartvai-lms' ),
		);
		$unanswered = CVLMS_Settings::get( 'qa_enabled' ) && current_user_can( 'cvlms_teach' ) ? CVLMS_Engagement::count_unanswered( CVLMS_Permissions::managed_course_ids() ) : 0;
		foreach ( $labels as $slug => $label ) {
			$menu_label = $label;
			if ( 'cvlms-qa' === $slug && $unanswered > 0 ) {
				$menu_label .= ' <span class="awaiting-mod"><span class="pending-count">' . esc_html( number_format_i18n( $unanswered ) ) . '</span></span>';
			}
			add_submenu_page( 'cartvai-lms', $label, $menu_label, self::$pages[ $slug ][1], $slug, array( __CLASS__, 'render_page' ) );
		}
	}

	/**
	 * Keep the LMS menu open on taxonomy screens.
	 *
	 * @param string $file Parent file.
	 */
	public static function parent_file( $file ) {
		global $current_screen;
		if ( $current_screen && in_array( $current_screen->taxonomy, array( 'cvlms_course_cat', 'cvlms_course_tag' ), true ) ) {
			return 'cartvai-lms';
		}
		return $file;
	}

	/**
	 * Current LMS page slug, or ''.
	 */
	public static function current_page(): string {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return isset( self::$pages[ $page ] ) ? $page : '';
	}

	/**
	 * Whether the current screen belongs to the LMS.
	 */
	private static function is_lms_screen(): bool {
		if ( '' !== self::current_page() ) {
			return true;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		return $screen && ( in_array( $screen->post_type, array( 'cvlms_course', 'cvlms_lesson', 'cvlms_quiz' ), true ) || in_array( $screen->taxonomy, array( 'cvlms_course_cat', 'cvlms_course_tag' ), true ) );
	}

	/**
	 * Admin body class.
	 *
	 * @param string $classes Classes.
	 */
	public static function body_class( $classes ) {
		return self::is_lms_screen() ? $classes . ' cvlms-admin-screen' : $classes;
	}

	/**
	 * Assets on LMS screens only.
	 */
	public static function enqueue(): void {
		if ( ! self::is_lms_screen() ) {
			return;
		}
		wp_enqueue_style( 'cvlms-admin', CARTVAI_LMS_URL . 'assets/css/admin.css', array(), CARTVAI_LMS_VERSION );
		wp_enqueue_script( 'cvlms-admin', CARTVAI_LMS_URL . 'assets/js/admin.js', array(), CARTVAI_LMS_VERSION, true );

		$screen = get_current_screen();
		if ( ( $screen && 'post' === $screen->base ) || 'cvlms-settings' === self::current_page() ) {
			wp_enqueue_media();
		}

		wp_localize_script(
			'cvlms-admin',
			'cvlmsAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'cvlms_admin' ),
				'postId'  => ( $screen && 'post' === $screen->base ) ? (int) get_the_ID() : 0,
				'i18n'    => array(
					'confirmDelete'   => __( 'Delete this permanently?', 'cartvai-lms' ),
					'confirmTrash'    => __( 'Move this item to the trash?', 'cartvai-lms' ),
					'error'           => __( 'Something went wrong. Please try again.', 'cartvai-lms' ),
					'saved'           => __( 'Saved', 'cartvai-lms' ),
					'saving'          => __( 'Saving…', 'cartvai-lms' ),
					'topicTitle'      => __( 'Topic title', 'cartvai-lms' ),
					'lessonTitle'     => __( 'Lesson title', 'cartvai-lms' ),
					'quizTitle'       => __( 'Quiz title', 'cartvai-lms' ),
					'newTopic'        => __( 'New topic', 'cartvai-lms' ),
					'addLesson'       => __( 'Lesson', 'cartvai-lms' ),
					'addQuiz'         => __( 'Quiz', 'cartvai-lms' ),
					'edit'            => __( 'Edit', 'cartvai-lms' ),
					'rename'          => __( 'Rename', 'cartvai-lms' ),
					'delete'          => __( 'Delete', 'cartvai-lms' ),
					'emptyTopic'      => __( 'No lessons yet. Add a lesson or quiz.', 'cartvai-lms' ),
					'emptyCurriculum' => __( 'Start by adding your first topic.', 'cartvai-lms' ),
					'lesson'          => __( 'Lesson', 'cartvai-lms' ),
					'quiz'            => __( 'Quiz', 'cartvai-lms' ),
					'draft'           => __( 'Draft', 'cartvai-lms' ),
					'preview'         => __( 'Preview', 'cartvai-lms' ),
					'dragHint'        => __( 'Drag to reorder', 'cartvai-lms' ),
					'question'        => __( 'Question', 'cartvai-lms' ),
					'addQuestion'     => __( 'Add question', 'cartvai-lms' ),
					'editQuestion'    => __( 'Edit question', 'cartvai-lms' ),
					'questionText'    => __( 'Question', 'cartvai-lms' ),
					'description'     => __( 'Description (optional)', 'cartvai-lms' ),
					'explanation'     => __( 'Explanation shown after answering (optional)', 'cartvai-lms' ),
					'type'            => __( 'Type', 'cartvai-lms' ),
					'marks'           => __( 'Marks', 'cartvai-lms' ),
					'answers'         => __( 'Answers', 'cartvai-lms' ),
					'answerText'      => __( 'Answer text', 'cartvai-lms' ),
					'addAnswer'       => __( 'Add answer', 'cartvai-lms' ),
					'correct'         => __( 'Correct', 'cartvai-lms' ),
					'save'            => __( 'Save', 'cartvai-lms' ),
					'cancel'          => __( 'Cancel', 'cartvai-lms' ),
					'noQuestions'     => __( 'No questions yet.', 'cartvai-lms' ),
					'saveQuizFirst'   => __( 'Save the quiz once before adding questions.', 'cartvai-lms' ),
					'types'           => CVLMS_Quizzes::type_labels(),
					'select'          => __( 'Select', 'cartvai-lms' ),
					'remove'          => __( 'Remove', 'cartvai-lms' ),
					'searching'       => __( 'Searching…', 'cartvai-lms' ),
					'noResults'       => __( 'No results', 'cartvai-lms' ),
					'chooseImage'     => __( 'Choose image', 'cartvai-lms' ),
					'chooseVideo'     => __( 'Choose video', 'cartvai-lms' ),
					'chooseFiles'     => __( 'Choose files', 'cartvai-lms' ),
					'topic'           => __( 'Topic', 'cartvai-lms' ),
					'topics'          => __( 'topics', 'cartvai-lms' ),
					'items'           => __( 'lessons & quizzes', 'cartvai-lms' ),
					'questions'       => __( 'questions', 'cartvai-lms' ),
					'confirmTopic'    => __( 'Delete this topic? Its lessons and quizzes will be moved to the trash.', 'cartvai-lms' ),
					'true'            => __( 'True', 'cartvai-lms' ),
					'false'           => __( 'False', 'cartvai-lms' ),
					'importDone'      => __( 'Import finished.', 'cartvai-lms' ),
					'importStopped'   => __( 'The import stopped. Press Resume to continue.', 'cartvai-lms' ),
					/* translators: %d: number of questions */
					'hiddenQuestions' => __( '%d imported question(s) use a type CartVai LMS cannot grade (short answer, open ended or fill in the blank) and are hidden from students. Recreate them as choice questions if needed.', 'cartvai-lms' ),
				),
			)
		);
	}

	/* ----------------------------------------------------------- rendering */

	/**
	 * Render the current LMS page.
	 */
	public static function render_page(): void {
		$page = self::current_page() ?: 'cartvai-lms';
		list( $view, $cap ) = self::$pages[ $page ];
		if ( ! current_user_can( $cap ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'cartvai-lms' ), 403 );
		}
		$file = CARTVAI_LMS_DIR . 'includes/admin/views/' . $view . '.php';
		echo '<div class="wrap cvlms-admin-wrap">';
		if ( file_exists( $file ) ) {
			include $file;
		}
		echo '</div>';
	}

	/**
	 * Page header.
	 *
	 * @param string $title       Title.
	 * @param string $description Description.
	 * @param string $icon        Dashicon.
	 * @param array  $actions     [label, url, icon, primary].
	 */
	public static function header( string $title, string $description = '', string $icon = 'dashicons-welcome-learn-more', array $actions = array() ): void {
		include CARTVAI_LMS_DIR . 'includes/admin/views/partials/header.php';
	}

	/**
	 * Page footer.
	 */
	public static function footer(): void {
		include CARTVAI_LMS_DIR . 'includes/admin/views/partials/footer.php';
	}

	/**
	 * Admin page URL.
	 *
	 * @param string $page Page slug.
	 * @param array  $args Query args.
	 */
	public static function url( string $page, array $args = array() ): string {
		return add_query_arg( array_merge( array( 'page' => $page ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Nonced admin-post URL for a GET action link.
	 *
	 * @param string $action Action (without the cvlms_ prefix).
	 * @param array  $args   Args.
	 */
	public static function action_url( string $action, array $args = array() ): string {
		$url = add_query_arg( array_merge( array( 'action' => 'cvlms_' . $action ), $args ), admin_url( 'admin-post.php' ) );
		return wp_nonce_url( $url, 'cvlms_' . $action );
	}

	/**
	 * Hidden fields for an admin-post form.
	 *
	 * @param string $action Action without prefix.
	 */
	public static function form_fields( string $action ): void {
		echo '<input type="hidden" name="action" value="' . esc_attr( 'cvlms_' . $action ) . '" />';
		wp_nonce_field( 'cvlms_' . $action );
	}

	/**
	 * Current list page number.
	 */
	public static function paged(): int {
		return max( 1, absint( $_GET['paged'] ?? 1 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * Sanitized GET string.
	 *
	 * @param string $key Key.
	 */
	public static function get_arg( string $key ): string {
		return isset( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * Pagination bar.
	 *
	 * @param int $total    Total.
	 * @param int $per_page Per page.
	 */
	public static function pagination( int $total, int $per_page = self::PER_PAGE ): void {
		$pages = (int) ceil( $total / max( 1, $per_page ) );
		$paged = self::paged();
		$from  = $total ? ( ( $paged - 1 ) * $per_page ) + 1 : 0;
		$to    = min( $total, $paged * $per_page );
		echo '<div class="cv:flex cv:flex-col cv:sm:flex-row cv:items-center cv:justify-between cv:gap-3 cv:px-4 cv:py-3 cv:border-t cv:border-slate-100">';
		/* translators: 1: first row, 2: last row, 3: total rows. */
		echo '<p class="cv:text-xs cv:text-slate-500 cv:m-0">' . esc_html( sprintf( __( 'Showing %1$s–%2$s of %3$s', 'cartvai-lms' ), number_format_i18n( $from ), number_format_i18n( $to ), number_format_i18n( $total ) ) ) . '</p>';
		if ( $pages > 1 ) {
			$links = paginate_links(
				array(
					'base'      => add_query_arg( 'paged', '%#%' ),
					'format'    => '',
					'current'   => $paged,
					'total'     => $pages,
					'prev_text' => '&lsaquo;',
					'next_text' => '&rsaquo;',
				)
			);
			echo '<div class="cartvai-pagination">' . wp_kses_post( (string) $links ) . '</div>';
		}
		echo '</div>';
	}

	/**
	 * Empty table state.
	 *
	 * @param string $message Message.
	 * @param string $icon    Dashicon.
	 * @param int    $colspan Columns.
	 */
	public static function empty_row( string $message, string $icon, int $colspan ): void {
		echo '<tr><td colspan="' . (int) $colspan . '" class="cv:py-14! cv:text-center"><div class="cv:flex cv:flex-col cv:items-center cv:gap-2"><span class="cv:w-12 cv:h-12 cv:rounded-full cv:bg-slate-100 cv:text-slate-400 cv:flex cv:items-center cv:justify-center"><span class="dashicons ' . esc_attr( $icon ) . '"></span></span><p class="cv:text-sm cv:text-slate-500 cv:m-0">' . esc_html( $message ) . '</p></div></td></tr>';
	}

	/**
	 * Status badge.
	 *
	 * @param string $label Label.
	 * @param string $tone  success|warning|danger|info|neutral.
	 */
	public static function badge( string $label, string $tone = 'neutral' ): string {
		return '<span class="cv-badge cv-badge-' . esc_attr( $tone ) . '">' . esc_html( $label ) . '</span>';
	}

	/**
	 * Avatar + name + email cell.
	 *
	 * @param int    $user_id User ID.
	 * @param string $name    Name.
	 * @param string $email   Email.
	 * @param string $link    Optional link.
	 */
	public static function user_cell( int $user_id, string $name, string $email = '', string $link = '' ): void {
		echo '<div class="cv:flex cv:items-center cv:gap-2.5">';
		echo get_avatar( $user_id, 32, '', '', array( 'class' => 'cv:rounded-full cv:shrink-0' ) );
		echo '<div class="cv:min-w-0">';
		if ( $link ) {
			echo '<a href="' . esc_url( $link ) . '" class="cv:text-sm cv:font-semibold cv:text-slate-900 cv:hover:text-cartvai-primary">' . esc_html( $name ?: CVLMS_Helpers::user_name( $user_id ) ) . '</a>';
		} else {
			echo '<span class="cv:text-sm cv:font-semibold cv:text-slate-900">' . esc_html( $name ?: CVLMS_Helpers::user_name( $user_id ) ) . '</span>';
		}
		if ( $email ) {
			echo '<div class="cv:text-xs cv:text-slate-500 cv:truncate">' . esc_html( $email ) . '</div>';
		}
		echo '</div></div>';
	}

	/**
	 * Course filter dropdown (scoped).
	 *
	 * @param int    $selected Selected course.
	 * @param string $name     Field name.
	 * @param bool   $any      Include "All courses".
	 */
	public static function course_select( int $selected = 0, string $name = 'course_id', bool $any = true ): void {
		$scope = CVLMS_Permissions::managed_course_ids();
		$args  = array(
			'post_type'      => 'cvlms_course',
			'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
			'posts_per_page' => 500,
			'orderby'        => 'title',
			'order'          => 'ASC',
		);
		if ( null !== $scope ) {
			$args['post__in'] = $scope ?: array( 0 );
		}
		echo '<select name="' . esc_attr( $name ) . '" class="cv-select cv:w-auto! cv:min-w-48" id="cvlms-' . esc_attr( $name ) . '">';
		if ( $any ) {
			echo '<option value="0">' . esc_html__( 'All courses', 'cartvai-lms' ) . '</option>';
		}
		foreach ( get_posts( $args ) as $c ) {
			echo '<option value="' . esc_attr( (string) $c->ID ) . '"' . selected( $selected, (int) $c->ID, false ) . '>' . esc_html( get_the_title( $c ) ) . '</option>';
		}
		echo '</select>';
	}

	/**
	 * Notice from redirect.
	 */
	public static function notice(): void {
		$key = self::get_arg( 'cvlms_msg' );
		if ( '' === $key ) {
			return;
		}
		$messages = array(
			'saved'          => array( 'success', __( 'Changes saved.', 'cartvai-lms' ) ),
			'enrolled'       => array( 'success', __( 'Student enrolled.', 'cartvai-lms' ) ),
			'enroll_failed'  => array( 'error', __( 'Could not enroll the student. Check the user and course.', 'cartvai-lms' ) ),
			'status'         => array( 'success', __( 'Enrollment status updated.', 'cartvai-lms' ) ),
			'deleted'        => array( 'success', __( 'Deleted.', 'cartvai-lms' ) ),
			'issued'         => array( 'success', __( 'Certificate issued.', 'cartvai-lms' ) ),
			'issue_failed'   => array( 'error', __( 'Could not issue the certificate.', 'cartvai-lms' ) ),
			'revoked'        => array( 'success', __( 'Certificate revoked.', 'cartvai-lms' ) ),
			'announced'      => array( 'success', __( 'Announcement published.', 'cartvai-lms' ) ),
			'announce_error' => array( 'error', __( 'Please choose a course and fill in the title and message.', 'cartvai-lms' ) ),
			'replied'        => array( 'success', __( 'Reply posted.', 'cartvai-lms' ) ),
			'reset'          => array( 'success', __( 'Progress reset.', 'cartvai-lms' ) ),
			'migrated'       => array( 'success', __( 'Migration finished.', 'cartvai-lms' ) ),
			'import_ready'   => array( 'success', __( 'Export file checked. Review what will be imported below.', 'cartvai-lms' ) ),
			'import_failed'  => array( 'error', __( 'The export file could not be used.', 'cartvai-lms' ) ),
			'import_discarded' => array( 'success', __( 'Uploaded file removed.', 'cartvai-lms' ) ),
			'transfer_ready'   => array( 'success', __( 'File checked. Review what will be imported below.', 'cartvai-lms' ) ),
			'transfer_failed'  => array( 'error', __( 'The file could not be used.', 'cartvai-lms' ) ),
			'denied'         => array( 'error', __( 'You are not allowed to do that.', 'cartvai-lms' ) ),
		);
		if ( ! isset( $messages[ $key ] ) ) {
			return;
		}
		list( $type, $msg ) = $messages[ $key ];
		$cls                = 'success' === $type ? 'cv:bg-emerald-50 cv:border-emerald-200/80 cv:text-emerald-900' : 'cv:bg-red-50 cv:border-red-200/80 cv:text-red-900';
		$icon               = 'success' === $type ? 'dashicons-yes-alt cv:text-emerald-600' : 'dashicons-warning cv:text-red-600';
		echo '<div class="cv:flex cv:items-center cv:gap-2.5 cv:px-3.5 cv:py-2.5 cv:rounded-lg cv:border ' . esc_attr( $cls ) . ' cv:text-xs" role="status"><span class="dashicons ' . esc_attr( $icon ) . ' cv:text-sm"></span><span>' . esc_html( $msg ) . '</span></div>';
	}

	/* ------------------------------------------------------------ handlers */
	// phpcs:disable WordPress.Security.NonceVerification -- every handle_*() calls self::guard() first, which runs check_admin_referer().


	/**
	 * Verify nonce + capability for an admin-post handler.
	 *
	 * @param string $action Action without prefix.
	 * @param string $cap    Capability.
	 */
	private static function guard( string $action, string $cap ): void {
		check_admin_referer( 'cvlms_' . $action );
		if ( ! current_user_can( $cap ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'cartvai-lms' ), 403 );
		}
	}

	/**
	 * Redirect back with a message.
	 *
	 * @param string $msg      Message key.
	 * @param string $fallback Fallback URL.
	 */
	private static function back( string $msg, string $fallback = '' ): void {
		$url = wp_get_referer() ?: ( $fallback ?: self::url( 'cartvai-lms' ) );
		$url = remove_query_arg( array( 'cvlms_msg', '_wpnonce' ), $url );
		wp_safe_redirect( add_query_arg( 'cvlms_msg', $msg, $url ) );
		exit;
	}

	/**
	 * Int from POST/GET.
	 *
	 * @param string $key Key.
	 */
	private static function req_int( string $key ): int {
		return absint( $_REQUEST[ $key ] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified in guard().
	}

	/**
	 * Save settings.
	 */
	public static function handle_save_settings(): void {
		self::guard( 'save_settings', 'cvlms_manage' );
		$input = isset( $_POST['cvlms'] ) && is_array( $_POST['cvlms'] ) ? wp_unslash( $_POST['cvlms'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized per key in CVLMS_Settings::save().
		CVLMS_Settings::save( $input );
		self::back( 'saved' );
	}

	/**
	 * Manually enroll a user.
	 */
	public static function handle_enroll_add(): void {
		self::guard( 'enroll_add', 'cvlms_manage' );
		$course_id = self::req_int( 'course_id' );
		$ident     = isset( $_POST['user'] ) ? sanitize_text_field( wp_unslash( $_POST['user'] ) ) : '';
		$user      = is_numeric( $ident ) ? get_userdata( (int) $ident ) : ( is_email( $ident ) ? get_user_by( 'email', $ident ) : get_user_by( 'login', $ident ) );
		$ok        = $user && CVLMS_Enrollment::enroll_user( $course_id, (int) $user->ID ) > 0;
		self::back( $ok ? 'enrolled' : 'enroll_failed' );
	}

	/**
	 * Change enrollment status.
	 */
	public static function handle_enroll_status(): void {
		self::guard( 'enroll_status', 'cvlms_manage' );
		$status = isset( $_REQUEST['status'] ) ? sanitize_key( wp_unslash( $_REQUEST['status'] ) ) : '';
		$ids    = isset( $_POST['ids'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['ids'] ) ) : array( self::req_int( 'id' ) );
		foreach ( array_filter( $ids ) as $id ) {
			CVLMS_Enrollment::set_status( $id, $status );
		}
		self::back( 'status' );
	}

	/**
	 * Delete enrollment.
	 */
	public static function handle_enroll_delete(): void {
		self::guard( 'enroll_delete', 'cvlms_manage' );
		CVLMS_Enrollment::delete( self::req_int( 'id' ) );
		self::back( 'deleted' );
	}

	/**
	 * Issue certificate manually.
	 */
	public static function handle_cert_issue(): void {
		self::guard( 'cert_issue', 'cvlms_manage' );
		$cert = CVLMS_Certificates::issue( self::req_int( 'user_id' ), self::req_int( 'course_id' ), ! empty( $_REQUEST['force'] ) );
		self::back( $cert ? 'issued' : 'issue_failed' );
	}

	/**
	 * Revoke certificate.
	 */
	public static function handle_cert_revoke(): void {
		self::guard( 'cert_revoke', 'cvlms_manage' );
		CVLMS_Certificates::revoke( self::req_int( 'id' ) );
		self::back( 'revoked' );
	}

	/**
	 * Create announcement.
	 */
	public static function handle_announce_create(): void {
		self::guard( 'announce_create', 'cvlms_teach' );
		$course_id = self::req_int( 'course_id' );
		if ( ! CVLMS_Permissions::can_manage_course( $course_id ) ) {
			self::back( 'denied' );
		}
		$id = CVLMS_Announcements::create(
			$course_id,
			isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '',
			isset( $_POST['content'] ) ? wp_kses_post( wp_unslash( $_POST['content'] ) ) : '',
			! empty( $_POST['send_email'] )
		);
		self::back( $id ? 'announced' : 'announce_error' );
	}

	/**
	 * Delete announcement.
	 */
	public static function handle_announce_delete(): void {
		self::guard( 'announce_delete', 'cvlms_teach' );
		$a = CVLMS_Announcements::get( self::req_int( 'id' ) );
		if ( ! $a || ! CVLMS_Permissions::can_manage_course( (int) $a->course_id ) ) {
			self::back( 'denied' );
		}
		CVLMS_Announcements::delete( (int) $a->id );
		self::back( 'deleted' );
	}

	/**
	 * Attempt course (for permission checks).
	 *
	 * @param int $attempt_id Attempt.
	 */
	private static function attempt_course( int $attempt_id ): int {
		$a = CVLMS_Quizzes::get_attempt( $attempt_id );
		if ( ! $a ) {
			return 0;
		}
		return (int) $a->course_id ?: CVLMS_Helpers::get_course_id_for_content( (int) $a->quiz_id );
	}

	/**
	 * Delete attempt.
	 */
	public static function handle_attempt_delete(): void {
		self::guard( 'attempt_delete', 'cvlms_teach' );
		$id = self::req_int( 'id' );
		if ( ! CVLMS_Permissions::can_manage_course( self::attempt_course( $id ) ) ) {
			self::back( 'denied' );
		}
		CVLMS_Quizzes::delete_attempt( $id );
		wp_safe_redirect( add_query_arg( 'cvlms_msg', 'deleted', self::url( 'cvlms-attempts' ) ) );
		exit;
	}

	/**
	 * Save attempt feedback.
	 */
	public static function handle_attempt_feedback(): void {
		self::guard( 'attempt_feedback', 'cvlms_teach' );
		$id = self::req_int( 'id' );
		if ( ! CVLMS_Permissions::can_manage_course( self::attempt_course( $id ) ) ) {
			self::back( 'denied' );
		}
		CVLMS_Quizzes::save_attempt_feedback( $id, isset( $_POST['feedback'] ) ? sanitize_textarea_field( wp_unslash( $_POST['feedback'] ) ) : '' );
		self::back( 'saved' );
	}

	/**
	 * Approve / unapprove / delete a review.
	 */
	public static function handle_review_moderate(): void {
		self::guard( 'review_moderate', 'cvlms_teach' );
		$op = isset( $_REQUEST['op'] ) ? sanitize_key( wp_unslash( $_REQUEST['op'] ) ) : '';
		$ok = CVLMS_Engagement::moderate_review( self::req_int( 'id' ), $op, get_current_user_id() );
		self::back( $ok ? ( 'delete' === $op ? 'deleted' : 'saved' ) : 'denied' );
	}

	/**
	 * Reply to a question.
	 */
	public static function handle_qa_reply(): void {
		self::guard( 'qa_reply', 'cvlms_teach' );
		$q       = CVLMS_Engagement::get_qa( self::req_int( 'parent_id' ) );
		$content = isset( $_POST['content'] ) ? sanitize_textarea_field( wp_unslash( $_POST['content'] ) ) : '';
		if ( ! $q || 0 !== (int) $q->parent_id || '' === trim( $content ) || ! CVLMS_Permissions::can_manage_course( (int) $q->course_id ) ) {
			self::back( 'denied' );
		}
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			CVLMS_Install::table_name( 'qa' ),
			array(
				'course_id'  => (int) $q->course_id,
				'lesson_id'  => (int) $q->lesson_id,
				'user_id'    => get_current_user_id(),
				'parent_id'  => (int) $q->id,
				'content'    => $content,
				'status'     => 'open',
				'created_at' => current_time( 'mysql' ),
			),
			array( '%d', '%d', '%d', '%d', '%s', '%s', '%s' )
		);
		if ( ! empty( $_POST['resolve'] ) ) {
			$wpdb->update( CVLMS_Install::table_name( 'qa' ), array( 'status' => 'resolved' ), array( 'id' => (int) $q->id ), array( '%s' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		do_action( 'cvlms_qa_posted', (int) $wpdb->insert_id, (int) $q->course_id, (int) $q->id );
		self::back( 'replied' );
	}

	/**
	 * Delete a question or reply.
	 */
	public static function handle_qa_delete(): void {
		self::guard( 'qa_delete', 'cvlms_teach' );
		$q = CVLMS_Engagement::get_qa( self::req_int( 'id' ) );
		if ( ! $q || ! CVLMS_Permissions::can_manage_course( (int) $q->course_id ) ) {
			self::back( 'denied' );
		}
		CVLMS_Engagement::delete_qa( (int) $q->id );
		self::back( 'deleted' );
	}

	/**
	 * Toggle resolved.
	 */
	public static function handle_qa_toggle(): void {
		self::guard( 'qa_toggle', 'cvlms_teach' );
		$q = CVLMS_Engagement::get_qa( self::req_int( 'id' ) );
		if ( ! $q || ! CVLMS_Permissions::can_manage_course( (int) $q->course_id ) ) {
			self::back( 'denied' );
		}
		global $wpdb;
		$wpdb->update( CVLMS_Install::table_name( 'qa' ), array( 'status' => 'resolved' === $q->status ? 'open' : 'resolved' ), array( 'id' => (int) $q->id ), array( '%s' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		self::back( 'saved' );
	}

	/**
	 * Reset a student's progress in a course.
	 */
	public static function handle_progress_reset(): void {
		self::guard( 'progress_reset', 'cvlms_manage' );
		CVLMS_Progress::reset( self::req_int( 'course_id' ), self::req_int( 'user_id' ) );
		self::back( 'reset' );
	}

	/**
	 * Run the Tutor LMS migration.
	 */
	public static function handle_run_migration(): void {
		self::guard( 'run_migration', 'cvlms_manage' );
		if ( empty( $_POST['confirm_backup'] ) ) {
			self::back( 'denied' );
		}
		CVLMS_Migrator::run();
		self::back( 'migrated' );
	}

	// phpcs:enable WordPress.Security.NonceVerification

	/* ---------------------------------------------------------- list tables */

	/**
	 * Course list columns.
	 *
	 * @param array $cols Columns.
	 */
	public static function course_columns( array $cols ): array {
		$out = array();
		foreach ( $cols as $k => $v ) {
			$out[ $k ] = $v;
			if ( 'title' === $k ) {
				$out['cvlms_content']  = __( 'Content', 'cartvai-lms' );
				$out['cvlms_students'] = __( 'Students', 'cartvai-lms' );
				$out['cvlms_price']    = __( 'Price', 'cartvai-lms' );
			}
		}
		return $out;
	}

	/**
	 * Course list column values.
	 *
	 * @param string $col     Column.
	 * @param int    $post_id Course ID.
	 */
	public static function course_column( $col, $post_id ): void {
		if ( 'cvlms_students' === $col ) {
			echo esc_html( number_format_i18n( CVLMS_Enrollment::get_course_student_count( (int) $post_id ) ) );
		} elseif ( 'cvlms_content' === $col ) {
			$s = CVLMS_Helpers::get_course_stats( (int) $post_id );
			/* translators: 1: lessons, 2: quizzes. */
			echo esc_html( sprintf( __( '%1$d lessons · %2$d quizzes', 'cartvai-lms' ), $s['lessons'], $s['quizzes'] ) );
		} elseif ( 'cvlms_price' === $col ) {
			echo wp_kses_post( CVLMS_Helpers::get_course_pricing( (int) $post_id )['price_html'] );
		}
	}

	/**
	 * Extra row actions for courses.
	 *
	 * @param array   $actions Actions.
	 * @param WP_Post $post    Post.
	 */
	public static function row_actions( $actions, $post ) {
		if ( 'cvlms_course' === $post->post_type && CVLMS_Permissions::can_manage_course( (int) $post->ID ) ) {
			$actions['cvlms_students'] = '<a href="' . esc_url( self::url( 'cvlms-students', array( 'course_id' => $post->ID ) ) ) . '">' . esc_html__( 'Students', 'cartvai-lms' ) . '</a>';
		}
		return $actions;
	}

	/**
	 * Instructors without edit_others only list their own LMS content.
	 *
	 * @param WP_Query $q Query.
	 */
	public static function scope_instructor_lists( $q ): void {
		if ( ! is_admin() || ! $q->is_main_query() || current_user_can( 'edit_others_cvlms_courses' ) ) {
			return;
		}
		$pt = $q->get( 'post_type' );
		if ( in_array( $pt, array( 'cvlms_course', 'cvlms_lesson', 'cvlms_quiz' ), true ) ) {
			$q->set( 'author', get_current_user_id() );
		}
	}

	/**
	 * Instructors without edit_others_posts only see their own media.
	 *
	 * @param array $query Query args.
	 */
	public static function scope_media( $query ) {
		if ( current_user_can( 'cvlms_teach' ) && ! current_user_can( 'edit_others_posts' ) ) {
			$query['author'] = get_current_user_id();
		}
		return $query;
	}

	/* -------------------------------------------------------------- profile */

	/**
	 * Instructor fields on the user profile screen.
	 *
	 * @param WP_User $user User.
	 */
	public static function profile_fields( $user ): void {
		if ( ! user_can( $user, 'cvlms_teach' ) ) {
			return;
		}
		?>
		<h2><?php esc_html_e( 'Instructor profile', 'cartvai-lms' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th><label for="cvlms_instructor_title"><?php esc_html_e( 'Headline', 'cartvai-lms' ); ?></label></th>
				<td><input type="text" name="cvlms_instructor_title" id="cvlms_instructor_title" class="regular-text" maxlength="120" value="<?php echo esc_attr( (string) get_user_meta( $user->ID, '_cvlms_instructor_title', true ) ); ?>" /></td>
			</tr>
			<tr>
				<th><label for="cvlms_instructor_bio"><?php esc_html_e( 'Short bio', 'cartvai-lms' ); ?></label></th>
				<td><textarea name="cvlms_instructor_bio" id="cvlms_instructor_bio" rows="4" class="large-text" maxlength="1500"><?php echo esc_textarea( (string) get_user_meta( $user->ID, '_cvlms_instructor_bio', true ) ); ?></textarea></td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Save instructor profile fields (core verified the update-user_ nonce).
	 *
	 * @param int $user_id User ID.
	 */
	public static function save_profile_fields( $user_id ): void {
		if ( ! current_user_can( 'edit_user', $user_id ) || ! isset( $_POST['cvlms_instructor_title'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return;
		}
		check_admin_referer( 'update-user_' . $user_id );
		update_user_meta( $user_id, '_cvlms_instructor_title', mb_substr( sanitize_text_field( wp_unslash( $_POST['cvlms_instructor_title'] ) ), 0, 120 ) );
		update_user_meta( $user_id, '_cvlms_instructor_bio', mb_substr( sanitize_textarea_field( wp_unslash( $_POST['cvlms_instructor_bio'] ?? '' ) ), 0, 1500 ) );
	}

	/**
	 * Plugin list links.
	 *
	 * @param array $links Links.
	 */
	public static function plugin_links( array $links ): array {
		array_unshift( $links, '<a href="' . esc_url( self::url( 'cvlms-settings' ) ) . '">' . esc_html__( 'Settings', 'cartvai-lms' ) . '</a>' );
		return $links;
	}

	/**
	 * Notice about pending Tutor LMS data.
	 */
	public static function migration_notice(): void {
		if ( ! current_user_can( 'cvlms_manage' ) || get_option( 'cvlms_migrated_at' ) || 'cvlms-settings' === self::current_page() || ! CVLMS_Migrator::has_legacy_data() ) {
			return;
		}
		echo '<div class="notice notice-info"><p>' . esc_html__( 'CartVai LMS found Tutor LMS courses on this site.', 'cartvai-lms' ) . ' <a href="' . esc_url( self::url( 'cvlms-settings', array( 'tab' => 'tools' ) ) ) . '">' . esc_html__( 'Review the migration tool', 'cartvai-lms' ) . '</a></p></div>';
	}

	/**
	 * Warn when another plugin registers a post type on the same /courses/ URL
	 * (for example Tutor LMS), which makes course pages return 404.
	 */
	public static function slug_conflict_notice(): void {
		if ( ! current_user_can( 'cvlms_manage' ) ) {
			return;
		}
		$ours = get_post_type_object( 'cvlms_course' );
		$slug = $ours && is_array( $ours->rewrite ) ? (string) $ours->rewrite['slug'] : 'courses';
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {
			if ( 'cvlms_course' === $type->name ) {
				continue;
			}
			$other = is_array( $type->rewrite ) && ! empty( $type->rewrite['slug'] ) ? (string) $type->rewrite['slug'] : $type->name;
			if ( $other === $slug ) {
				echo '<div class="notice notice-error"><p>' . esc_html(
					sprintf(
						/* translators: 1: URL slug, 2: post type label */
						__( 'CartVai LMS: another plugin uses the same "/%1$s/" URL for "%2$s", so course pages show "Page not found". Deactivate that plugin (for example Tutor LMS after migrating), then re-save Settings → Permalinks.', 'cartvai-lms' ),
						$slug,
						$type->labels->name
					)
				) . '</p></div>';
				return;
			}
		}
	}
}
