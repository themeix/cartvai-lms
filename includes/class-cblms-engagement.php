<?php
/**
 * Student Engagement: Certificates, Course Q&A, and Course Reviews.
 *
 * @package CartVai_LMS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CBLMS_Engagement {

	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register_shortcodes' ), 25 );
		add_action( 'wp_ajax_cblms_issue_certificate', array( __CLASS__, 'ajax_issue_certificate' ) );
		add_action( 'wp_ajax_cblms_submit_qa', array( __CLASS__, 'ajax_submit_qa' ) );
		add_action( 'wp_ajax_cblms_submit_review', array( __CLASS__, 'ajax_submit_review' ) );
		add_action( 'wp_ajax_cblms_manage_review', array( __CLASS__, 'ajax_manage_review' ) );
		add_action( 'wp_ajax_cblms_edit_review', array( __CLASS__, 'ajax_edit_review' ) );
		add_action( 'admin_post_cblms_manage_review', array( __CLASS__, 'handle_admin_manage_review' ) );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_render_printable_certificate' ) );
	}

	public static function register_shortcodes(): void {
		add_shortcode( 'cartvai_lms_certificate_verify', array( __CLASS__, 'shortcode_verify_certificate' ) );
	}

	/**
	 * Issue or retrieve a certificate for an enrolled student.
	 */
	public static function get_or_create_certificate( int $user_id, int $course_id ) {
		if ( $user_id <= 0 || $course_id <= 0 || ! CBLMS_Enrollment::is_enrolled( $course_id, $user_id ) ) {
			return null;
		}
		global $wpdb;
		$tbl  = CBLMS_Database::table( 'certificates' );
		$cert = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$tbl} WHERE user_id = %d AND course_id = %d LIMIT 1", $user_id, $course_id )
		);
		if ( $cert ) {
			return $cert;
		}

		$code = strtoupper( 'CV-' . substr( md5( $user_id . ':' . $course_id . ':' . wp_generate_password( 8, false ) ), 0, 10 ) );
		$wpdb->insert(
			$tbl,
			array(
				'user_id'   => $user_id,
				'course_id' => $course_id,
				'cert_code' => $code,
			),
			array( '%d', '%d', '%s' )
		);

		return $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$tbl} WHERE user_id = %d AND course_id = %d LIMIT 1", $user_id, $course_id )
		);
	}

	/**
	 * Get all certificates earned by a user.
	 */
	public static function get_user_certificates( int $user_id ): array {
		global $wpdb;
		$tbl = CBLMS_Database::table( 'certificates' );
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT c.*, p.post_title AS course_title
				 FROM {$tbl} c
				 LEFT JOIN {$wpdb->posts} p ON p.ID = c.course_id
				 WHERE c.user_id = %d
				 ORDER BY c.id DESC",
				$user_id
			)
		) ?: array();
	}

	/**
	 * Verify certificate by code.
	 */
	public static function get_certificate_by_code( string $code ) {
		global $wpdb;
		$tbl = CBLMS_Database::table( 'certificates' );
		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT c.*, u.display_name AS student_name, p.post_title AS course_title
				 FROM {$tbl} c
				 LEFT JOIN {$wpdb->users} u ON u.ID = c.user_id
				 LEFT JOIN {$wpdb->posts} p ON p.ID = c.course_id
				 WHERE c.cert_code = %s LIMIT 1",
				strtoupper( sanitize_text_field( $code ) )
			)
		);
	}

	/**
	 * AJAX: Generate certificate for logged-in enrolled student.
	 */
	public static function ajax_issue_certificate(): void {
		check_ajax_referer( 'cblms_nonce', 'nonce' );
		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => __( 'লগইন করুন।', 'cartvai-lms' ) ), 401 );
		}
		$course_id = absint( $_POST['course_id'] ?? 0 );
		$cert      = self::get_or_create_certificate( get_current_user_id(), $course_id );
		if ( ! $cert ) {
			wp_send_json_error( array( 'message' => __( 'সার্টিফিকেট তৈরি করা যায়নি।', 'cartvai-lms' ) ), 403 );
		}
		wp_send_json_success(
			array(
				'cert_code' => $cert->cert_code,
				'view_url'  => add_query_arg( 'cblms_cert', $cert->cert_code, home_url( '/' ) ),
			)
		);
	}

	/**
	 * Render standalone printable certificate view when `?cblms_cert=CODE` is visited.
	 */
	public static function maybe_render_printable_certificate(): void {
		if ( empty( $_GET['cblms_cert'] ) ) {
			return;
		}
		$code = sanitize_text_field( wp_unslash( $_GET['cblms_cert'] ) );
		$cert = self::get_certificate_by_code( $code );
		if ( ! $cert ) {
			wp_die( esc_html__( 'অবৈধ বা অকার্যকর সার্টিফিকেট কোড।', 'cartvai-lms' ), 404 );
		}
		$site_name = get_bloginfo( 'name' );
		?>
		<!doctype html>
		<html <?php language_attributes(); ?>>
		<head>
			<meta charset="<?php bloginfo( 'charset' ); ?>" />
			<meta name="viewport" content="width=device-width, initial-scale=1" />
			<title><?php echo esc_html( $cert->course_title . ' — ' . __( 'Certificate', 'cartvai-lms' ) ); ?></title>
			<?php wp_head(); ?>
		</head>
		<body class="cblms-cert-body">
			<div class="cblms-cert-sheet">
				<div class="cblms-cert-border">
					<p class="cblms-cert-org"><?php echo esc_html( $site_name ); ?></p>
					<h1 class="cblms-cert-heading"><?php esc_html_e( 'Certificate of Completion', 'cartvai-lms' ); ?></h1>
					<p class="cblms-cert-sub"><?php esc_html_e( 'এই মর্মে প্রত্যয়ন করা যাচ্ছে যে', 'cartvai-lms' ); ?></p>
					<h2 class="cblms-cert-student"><?php echo esc_html( $cert->student_name ); ?></h2>
					<p class="cblms-cert-sub"><?php esc_html_e( 'সফলভাবে নিম্নোক্ত কোর্সটি সম্পন্ন করেছেন:', 'cartvai-lms' ); ?></p>
					<h3 class="cblms-cert-course"><?php echo esc_html( $cert->course_title ); ?></h3>
					<div class="cblms-cert-footer">
						<span><?php echo esc_html( __( 'Issue Date: ', 'cartvai-lms' ) . mysql2date( 'd M Y', $cert->issued_at ) ); ?></span>
						<span><?php echo esc_html( __( 'Verification ID: ', 'cartvai-lms' ) . $cert->cert_code ); ?></span>
					</div>
				</div>
				<div class="cblms-cert-actions">
					<button type="button" class="cblms-btn cblms-btn-primary" data-cblms-print="1"><?php esc_html_e( 'প্রিন্ট / PDF সেভ করুন', 'cartvai-lms' ); ?></button>
				</div>
			</div>
			<?php wp_footer(); ?>
		</body>
		</html>
		<?php
		exit;
	}

	/**
	 * Shortcode: [cartvai_lms_certificate_verify].
	 */
	public static function shortcode_verify_certificate(): string {
		$code = isset( $_GET['cert_code'] ) ? sanitize_text_field( wp_unslash( $_GET['cert_code'] ) ) : '';
		$cert = '' !== $code ? self::get_certificate_by_code( $code ) : null;
		ob_start();
		?>
		<div class="cblms-box">
			<h2><?php esc_html_e( 'সার্টিফিকেট ভেরিফিকেশন', 'cartvai-lms' ); ?></h2>
			<form method="get" class="cblms-inline-form">
				<input type="text" name="cert_code" value="<?php echo esc_attr( $code ); ?>" placeholder="CV-XXXXXXXXXX" required />
				<button type="submit" class="cblms-btn cblms-btn-primary"><?php esc_html_e( 'যাচাই করুন', 'cartvai-lms' ); ?></button>
			</form>
			<?php if ( '' !== $code ) : ?>
				<?php if ( $cert ) : ?>
					<div class="cblms-quiz-result is-pass" style="margin-top:16px;">
						✓ <?php echo esc_html( sprintf( 'বৈধ সার্টিফিকেট — শিক্ষার্থী: %s | কোর্স: %s | তারিখ: %s', $cert->student_name, $cert->course_title, mysql2date( 'd M Y', $cert->issued_at ) ) ); ?>
					</div>
				<?php else : ?>
					<div class="cblms-quiz-result is-fail" style="margin-top:16px;">
						✕ <?php esc_html_e( 'এই কোডের কোনো সার্টিফিকেট পাওয়া যায়নি।', 'cartvai-lms' ); ?>
					</div>
				<?php endif; ?>
			<?php endif; ?>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Fetch Q&A threads with pagination.
	 *
	 * @return array{rows: array, total: int}
	 */
	public static function query_qa( array $args = array() ): array {
		global $wpdb;
		$tbl      = CBLMS_Database::table( 'qa' );
		$defaults = array(
			'course_id' => 0,
			'user_id'   => 0,
			'per_page'  => 15,
			'paged'     => 1,
		);
		$args     = wp_parse_args( $args, $defaults );

		$where  = array( 'q.parent_id = 0' );
		$params = array();

		if ( absint( $args['course_id'] ) > 0 ) {
			$where[]  = 'q.course_id = %d';
			$params[] = absint( $args['course_id'] );
		}
		if ( absint( $args['user_id'] ) > 0 ) {
			$where[]  = 'q.user_id = %d';
			$params[] = absint( $args['user_id'] );
		}

		$where_sql = implode( ' AND ', $where );
		$count_sql = "SELECT COUNT(*) FROM {$tbl} q WHERE {$where_sql}";
		$total     = ! empty( $params )
			? (int) $wpdb->get_var( $wpdb->prepare( $count_sql, $params ) ) // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			: (int) $wpdb->get_var( $count_sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		$per_page      = max( 1, absint( $args['per_page'] ) );
		$offset        = ( max( 1, absint( $args['paged'] ) ) - 1 ) * $per_page;
		$list_params   = $params;
		$list_params[] = $per_page;
		$list_params[] = $offset;

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$questions = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT q.*, u.display_name, p.post_title AS course_title
				 FROM {$tbl} q
				 LEFT JOIN {$wpdb->users} u ON u.ID = q.user_id
				 LEFT JOIN {$wpdb->posts} p ON p.ID = q.course_id
				 WHERE {$where_sql}
				 ORDER BY q.id DESC LIMIT %d OFFSET %d",
				$list_params
			)
		);

		foreach ( $questions ?: array() as $q ) {
			$q->replies = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT r.*, u.display_name FROM {$tbl} r LEFT JOIN {$wpdb->users} u ON u.ID = r.user_id WHERE r.parent_id = %d ORDER BY r.id ASC",
					$q->id
				)
			) ?: array();
		}

		return array(
			'rows'  => $questions ?: array(),
			'total' => $total,
		);
	}

	/**
	 * AJAX: Post a new Q&A question or instructor/student reply.
	 */
	public static function ajax_submit_qa(): void {
		check_ajax_referer( 'cblms_nonce', 'nonce' );
		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => __( 'প্রশ্ন করতে লগইন করুন।', 'cartvai-lms' ) ), 401 );
		}

		$uid       = get_current_user_id();
		$course_id = absint( $_POST['course_id'] ?? 0 );
		$lesson_id = absint( $_POST['lesson_id'] ?? 0 );
		$parent_id = absint( $_POST['parent_id'] ?? 0 );
		$title     = sanitize_text_field( wp_unslash( $_POST['title'] ?? '' ) );
		$content   = sanitize_textarea_field( wp_unslash( $_POST['content'] ?? '' ) );

		if ( '' === $content || ( $course_id <= 0 && $parent_id <= 0 ) ) {
			wp_send_json_error( array( 'message' => __( 'বিস্তারিত লিখুন।', 'cartvai-lms' ) ), 400 );
		}

		global $wpdb;
		$tbl = CBLMS_Database::table( 'qa' );

		if ( $parent_id > 0 ) {
			$parent = $wpdb->get_row( $wpdb->prepare( "SELECT course_id FROM {$tbl} WHERE id = %d", $parent_id ) );
			if ( ! $parent ) {
				wp_send_json_error( array( 'message' => __( 'মূল প্রশ্ন পাওয়া যায়নি।', 'cartvai-lms' ) ), 404 );
			}
			$course_id = (int) $parent->course_id;
		}

		if ( ! CBLMS_Enrollment::is_enrolled( $course_id, $uid ) && ! CBLMS_Helpers::is_instructor( $uid ) ) {
			wp_send_json_error( array( 'message' => __( 'কোর্সে এনরোল থাকতে হবে।', 'cartvai-lms' ) ), 403 );
		}

		$wpdb->insert(
			$tbl,
			array(
				'course_id' => $course_id,
				'lesson_id' => $lesson_id,
				'user_id'   => $uid,
				'parent_id' => $parent_id,
				'title'     => $title,
				'content'   => $content,
				'status'    => 'open',
			),
			array( '%d', '%d', '%d', '%d', '%s', '%s', '%s' )
		);

		wp_send_json_success( array( 'message' => __( 'আপনার বার্তা সফলভাবে জমা হয়েছে।', 'cartvai-lms' ) ) );
	}

	/**
	 * Query course reviews (`cblms_course_rating`) with filtering and pagination.
	 *
	 * @return array{rows: array, total: int}
	 */
	public static function query_reviews( array $args = array() ): array {
		global $wpdb;
		$defaults = array(
			'course_id'      => 0,
			'user_id'        => 0,
			'status'         => 'all',
			'rating'         => 0,
			'search'         => '',
			'only_valid_courses' => false,
			'per_page'       => 20,
			'paged'          => 1,
		);
		$args     = wp_parse_args( $args, $defaults );

		$where  = array( "c.comment_type = 'cblms_course_rating'", "c.comment_approved != 'trash'" );
		$params = array();

		if ( ! empty( $args['only_valid_courses'] ) ) {
			$where[] = "p.post_type = 'cv_course'";
		}
		if ( absint( $args['course_id'] ) > 0 ) {
			$where[]  = 'c.comment_post_ID = %d';
			$params[] = absint( $args['course_id'] );
		}
		if ( absint( $args['user_id'] ) > 0 ) {
			$where[]  = 'c.user_id = %d';
			$params[] = absint( $args['user_id'] );
		}
		$status = sanitize_key( (string) $args['status'] );
		if ( 'approved' === $status ) {
			$where[] = "c.comment_approved IN ('1', 'approved')";
		} elseif ( 'pending' === $status ) {
			$where[] = "c.comment_approved = '0'";
		}
		if ( absint( $args['rating'] ) > 0 ) {
			$where[]  = 'CAST(cm.meta_value AS UNSIGNED) = %d';
			$params[] = min( 5, max( 1, absint( $args['rating'] ) ) );
		}
		if ( '' !== trim( (string) $args['search'] ) ) {
			$like     = '%' . $wpdb->esc_like( trim( (string) $args['search'] ) ) . '%';
			$where[]  = '(c.comment_author LIKE %s OR c.comment_author_email LIKE %s OR c.comment_content LIKE %s OR p.post_title LIKE %s)';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}

		$where_sql = implode( ' AND ', $where );
		$join_sql  = "LEFT JOIN {$wpdb->commentmeta} cm ON cm.comment_id = c.comment_ID AND cm.meta_key = 'cblms_rating'
			LEFT JOIN {$wpdb->posts} p ON p.ID = c.comment_post_ID";

		$count_sql = "SELECT COUNT(*) FROM {$wpdb->comments} c {$join_sql} WHERE {$where_sql}";
		$total     = ! empty( $params )
			? (int) $wpdb->get_var( $wpdb->prepare( $count_sql, $params ) ) // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			: (int) $wpdb->get_var( $count_sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		$per_page      = max( 1, absint( $args['per_page'] ) );
		$offset        = ( max( 1, absint( $args['paged'] ) ) - 1 ) * $per_page;
		$list_params   = $params;
		$list_params[] = $per_page;
		$list_params[] = $offset;

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT c.comment_ID, c.comment_post_ID, c.user_id, c.comment_author, c.comment_author_email, c.comment_content, c.comment_date, c.comment_approved,
					COALESCE(CAST(cm.meta_value AS UNSIGNED), 5) AS rating, p.post_title AS course_title, p.post_type AS post_type
				 FROM {$wpdb->comments} c {$join_sql}
				 WHERE {$where_sql}
				 ORDER BY c.comment_date DESC
				 LIMIT %d OFFSET %d",
				$list_params
			)
		);

		return array(
			'rows'  => $rows ?: array(),
			'total' => $total,
		);
	}

	/**
	 * Insert or update an enrolled student's review for a course (`cblms_course_rating`).
	 */
	public static function save_student_review( int $uid, int $course_id, int $rating, string $content ): int {
		if ( $uid <= 0 || $course_id <= 0 || 'cv_course' !== get_post_type( $course_id ) || '' === trim( $content ) ) {
			return 0;
		}
		if ( ! CBLMS_Enrollment::is_enrolled( $course_id, $uid ) && ! CBLMS_Helpers::is_instructor( $uid ) ) {
			return 0;
		}

		$rating = max( 1, min( 5, $rating ) );
		$clean  = sanitize_textarea_field( $content );
		if ( '' === $clean ) {
			return 0;
		}

		global $wpdb;
		$existing_id = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT comment_ID FROM {$wpdb->comments}
				 WHERE comment_post_ID = %d AND user_id = %d AND comment_type = 'cblms_course_rating' AND comment_approved != 'trash'
				 ORDER BY comment_ID DESC LIMIT 1",
				$course_id,
				$uid
			)
		);

		if ( $existing_id > 0 ) {
			wp_update_comment(
				array(
					'comment_ID'       => $existing_id,
					'comment_content'  => $clean,
					'comment_approved' => 'approved',
				)
			);
			update_comment_meta( $existing_id, 'cblms_rating', $rating );
			return $existing_id;
		}

		$user = get_userdata( $uid );
		$cid  = wp_insert_comment(
			array(
				'comment_post_ID'      => $course_id,
				'user_id'              => $uid,
				'comment_author'       => $user ? ( $user->display_name ?: $user->user_login ) : 'Student',
				'comment_author_email' => $user ? (string) $user->user_email : '',
				'comment_content'      => $clean,
				'comment_type'         => 'cblms_course_rating',
				'comment_approved'     => 'approved',
			)
		);
		if ( $cid ) {
			update_comment_meta( $cid, 'cblms_rating', $rating );
		}
		return (int) $cid;
	}

	/**
	 * Check whether a user can edit or delete a specific review comment.
	 */
	public static function can_modify_review( int $comment_id, int $uid ): bool {
		if ( $uid <= 0 || $comment_id <= 0 ) {
			return false;
		}
		$comment = get_comment( $comment_id );
		if ( ! $comment || 'cblms_course_rating' !== $comment->comment_type ) {
			return false;
		}
		if ( CBLMS_Helpers::is_instructor( $uid ) ) {
			return true;
		}
		return (int) $comment->user_id === $uid;
	}

	/**
	 * AJAX: Submit or update a course review/rating (`cblms_course_rating`).
	 */
	public static function ajax_submit_review(): void {
		check_ajax_referer( 'cblms_nonce', 'nonce' );
		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => __( 'রিভিউ দিতে লগইন করুন।', 'cartvai-lms' ) ), 401 );
		}

		$uid       = get_current_user_id();
		$course_id = absint( $_POST['course_id'] ?? 0 );
		$rating    = max( 1, min( 5, absint( $_POST['rating'] ?? 5 ) ) );
		$comment   = isset( $_POST['review'] ) ? sanitize_textarea_field( wp_unslash( $_POST['review'] ) ) : '';

		$cid = self::save_student_review( $uid, $course_id, $rating, $comment );
		if ( $cid <= 0 ) {
			wp_send_json_error( array( 'message' => __( 'রিভিউ জমা দেওয়া যায়নি। কোর্সে এনরোল থাকতে হবে।', 'cartvai-lms' ) ), 403 );
		}

		wp_send_json_success(
			array(
				'comment_id' => $cid,
				'message'    => __( 'ধন্যবাদ! আপনার রিভিউ সংরক্ষিত হয়েছে।', 'cartvai-lms' ),
			)
		);
	}

	/**
	 * AJAX: Edit an existing review rating & content (owner or instructor/admin).
	 */
	public static function ajax_edit_review(): void {
		check_ajax_referer( 'cblms_nonce', 'nonce' );
		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => __( 'অনুমোদিত নয়।', 'cartvai-lms' ) ), 401 );
		}

		$uid        = get_current_user_id();
		$comment_id = absint( $_POST['comment_id'] ?? 0 );
		$rating     = max( 1, min( 5, absint( $_POST['rating'] ?? 5 ) ) );
		$content    = isset( $_POST['review'] ) ? sanitize_textarea_field( wp_unslash( $_POST['review'] ) ) : '';

		if ( '' === $content || ! self::can_modify_review( $comment_id, $uid ) ) {
			wp_send_json_error( array( 'message' => __( 'রিভিউ আপডেট করার অনুমতি নেই।', 'cartvai-lms' ) ), 403 );
		}

		wp_update_comment(
			array(
				'comment_ID'      => $comment_id,
				'comment_content' => $content,
			)
		);
		update_comment_meta( $comment_id, 'cblms_rating', $rating );

		wp_send_json_success( array( 'message' => __( 'রিভিউ আপডেট হয়েছে।', 'cartvai-lms' ) ) );
	}

	/**
	 * Moderate or delete a review (approve / unapprove / delete).
	 */
	public static function moderate_review( int $comment_id, string $op, int $uid ): bool {
		if ( ! self::can_modify_review( $comment_id, $uid ) ) {
			return false;
		}
		if ( 'delete' === $op ) {
			return (bool) wp_delete_comment( $comment_id, true );
		}
		if ( ! CBLMS_Helpers::is_instructor( $uid ) ) {
			return false;
		}
		if ( 'approve' === $op ) {
			wp_update_comment( array( 'comment_ID' => $comment_id, 'comment_approved' => 'approved' ) );
			return true;
		}
		if ( 'unapprove' === $op ) {
			wp_update_comment( array( 'comment_ID' => $comment_id, 'comment_approved' => '0' ) );
			return true;
		}
		return false;
	}

	/**
	 * AJAX: Moderate or delete a review from Frontend Dashboard or Admin.
	 */
	public static function ajax_manage_review(): void {
		check_ajax_referer( 'cblms_nonce', 'nonce' );
		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => __( 'অনুমোদিত নয়।', 'cartvai-lms' ) ), 401 );
		}

		$comment_id = absint( $_POST['comment_id'] ?? 0 );
		$op         = sanitize_key( wp_unslash( $_POST['op'] ?? '' ) );
		if ( ! self::moderate_review( $comment_id, $op, get_current_user_id() ) ) {
			wp_send_json_error( array( 'message' => __( 'অপারেশন সম্পন্ন করা যায়নি।', 'cartvai-lms' ) ), 403 );
		}

		wp_send_json_success( array( 'message' => __( 'আপডেট সম্পন্ন হয়েছে।', 'cartvai-lms' ) ) );
	}

	/**
	 * Admin POST fallback handler for review moderation.
	 */
	public static function handle_admin_manage_review(): void {
		$comment_id = absint( $_GET['comment_id'] ?? 0 );
		$op         = sanitize_key( wp_unslash( $_GET['op'] ?? '' ) );
		check_admin_referer( 'cblms_review_op_' . $comment_id );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'cartvai-lms' ) );
		}

		self::moderate_review( $comment_id, $op, get_current_user_id() );
		wp_safe_redirect( wp_get_referer() ?: admin_url( 'admin.php?page=cblms-reviews' ) );
		exit;
	}
}
