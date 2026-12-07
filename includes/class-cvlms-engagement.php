<?php
/**
 * Course Q&A and course reviews.
 *
 * @package CartVai_LMS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Engagement service.
 */
class CVLMS_Engagement {

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_action( 'wp_ajax_cvlms_submit_qa', array( __CLASS__, 'ajax_submit_qa' ) );
		add_action( 'wp_ajax_cvlms_delete_qa', array( __CLASS__, 'ajax_delete_qa' ) );
		add_action( 'wp_ajax_cvlms_toggle_qa', array( __CLASS__, 'ajax_toggle_qa' ) );
		add_action( 'wp_ajax_cvlms_submit_review', array( __CLASS__, 'ajax_submit_review' ) );
		add_action( 'wp_ajax_cvlms_edit_review', array( __CLASS__, 'ajax_edit_review' ) );
		add_action( 'wp_ajax_cvlms_manage_review', array( __CLASS__, 'ajax_manage_review' ) );
	}

	/* ------------------------------------------------------------------ Q&A */

	/**
	 * Single Q&A row.
	 *
	 * @param int $id Row ID.
	 */
	public static function get_qa( int $id ): ?object {
		global $wpdb;
		$tbl = CVLMS_Install::table_name( 'qa' );
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $tbl, $id ) ) ?: null; // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Question threads with replies.
	 *
	 * @param array $args course_id, course_ids, user_id, lesson_id, status (all|open|resolved|unanswered), per_page, paged.
	 * @return array{rows: array, total: int}
	 */
	public static function query_qa( array $args = array() ): array {
		global $wpdb;
		$tbl  = CVLMS_Install::table_name( 'qa' );
		$args = wp_parse_args(
			$args,
			array(
				'course_id'  => 0,
				'course_ids' => null,
				'user_id'    => 0,
				'lesson_id'  => 0,
				'status'     => 'all',
				'per_page'   => 15,
				'paged'      => 1,
			)
		);

		$scope_ids = CVLMS_Helpers::id_list( (array) $args['course_ids'] );
		$sa        = array_merge( array( null === $args['course_ids'] ? 1 : 0 ), $scope_ids );
		$course_id  = absint( $args['course_id'] );
		$user_id    = absint( $args['user_id'] );
		$lesson_id  = absint( $args['lesson_id'] );
		$status     = in_array( $args['status'], array( 'open', 'resolved' ), true ) ? (string) $args['status'] : '';
		$unanswered = 'unanswered' === $args['status'] ? 1 : 0;
		$per_page   = max( 1, absint( $args['per_page'] ) );
		$offset     = ( max( 1, absint( $args['paged'] ) ) - 1 ) * $per_page;
		// Every filter is always present; a 0 / empty value switches it off.
		$values = array_merge(
			$sa,
			array( $course_id, $course_id, $user_id, $user_id, $lesson_id, $lesson_id, $status, $status, $unanswered, $tbl )
		);

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- The IN() list gets one %d per ID (array_fill); the IDs are passed as an array, which the sniff cannot count.
		$total = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i q
				 WHERE q.parent_id = 0 AND ( %d = 1 OR q.course_id IN (" . implode( ', ', array_fill( 0, count( $scope_ids ), '%d' ) ) . ") )
				 AND ( %d = 0 OR q.course_id = %d ) AND ( %d = 0 OR q.user_id = %d ) AND ( %d = 0 OR q.lesson_id = %d )
				 AND ( %s = '' OR q.status = %s )
				 AND ( %d = 0 OR NOT EXISTS (SELECT 1 FROM %i r WHERE r.parent_id = q.id) )",
				array_merge( array( $tbl ), $values )
			)
		);
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT q.*, u.display_name, p.post_title AS course_title, l.post_title AS lesson_title
				 FROM %i q
				 LEFT JOIN %i u ON u.ID = q.user_id
				 LEFT JOIN %i p ON p.ID = q.course_id
				 LEFT JOIN %i l ON l.ID = q.lesson_id
				 WHERE q.parent_id = 0 AND ( %d = 1 OR q.course_id IN (" . implode( ', ', array_fill( 0, count( $scope_ids ), '%d' ) ) . ") )
				 AND ( %d = 0 OR q.course_id = %d ) AND ( %d = 0 OR q.user_id = %d ) AND ( %d = 0 OR q.lesson_id = %d )
				 AND ( %s = '' OR q.status = %s )
				 AND ( %d = 0 OR NOT EXISTS (SELECT 1 FROM %i r WHERE r.parent_id = q.id) )
				 ORDER BY q.id DESC LIMIT %d OFFSET %d",
				array_merge( array( $tbl, $wpdb->users, $wpdb->posts, $wpdb->posts ), $values, array( $per_page, $offset ) )
			)
		) ?: array();
		foreach ( $rows as $row ) {
			$row->replies = $wpdb->get_results(
				$wpdb->prepare( 'SELECT r.*, u.display_name FROM %i r LEFT JOIN %i u ON u.ID = r.user_id WHERE r.parent_id = %d ORDER BY r.id ASC', $tbl, $wpdb->users, $row->id )
			) ?: array();
		}
		// phpcs:enable

		return array(
			'rows'  => $rows,
			'total' => $total,
		);
	}

	/**
	 * Count unanswered questions.
	 *
	 * @param int[]|null $course_ids Scope.
	 */
	public static function count_unanswered( ?array $course_ids = null ): int {
		return self::query_qa(
			array(
				'course_ids' => $course_ids,
				'status'     => 'unanswered',
				'per_page'   => 1,
			)
		)['total'];
	}

	/**
	 * AJAX: post a question or a reply.
	 */
	public static function ajax_submit_qa(): void {
		check_ajax_referer( 'cvlms_front', 'nonce' );
		$uid = get_current_user_id();
		if ( ! $uid || ! CVLMS_Settings::get( 'qa_enabled' ) ) {
			wp_send_json_error( array( 'message' => __( 'Please log in to ask a question.', 'cartvai-lms' ) ), 401 );
		}

		$course_id = absint( $_POST['course_id'] ?? 0 );
		$lesson_id = absint( $_POST['lesson_id'] ?? 0 );
		$parent_id = absint( $_POST['parent_id'] ?? 0 );
		$title     = sanitize_text_field( wp_unslash( $_POST['title'] ?? '' ) );
		$content   = sanitize_textarea_field( wp_unslash( $_POST['content'] ?? '' ) );

		if ( '' === trim( $content ) ) {
			wp_send_json_error( array( 'message' => __( 'Please write your message.', 'cartvai-lms' ) ), 400 );
		}

		if ( $parent_id > 0 ) {
			$parent = self::get_qa( $parent_id );
			if ( ! $parent || 0 !== (int) $parent->parent_id ) {
				wp_send_json_error( array( 'message' => __( 'Question not found.', 'cartvai-lms' ) ), 404 );
			}
			$course_id = (int) $parent->course_id;
			$lesson_id = (int) $parent->lesson_id;
			$allowed   = (int) $parent->user_id === $uid || CVLMS_Permissions::can_manage_course( $course_id, $uid );
		} else {
			$allowed = CVLMS_Enrollment::is_enrolled( $course_id, $uid );
			if ( $lesson_id && CVLMS_Helpers::get_course_id_for_content( $lesson_id ) !== $course_id ) {
				$lesson_id = 0;
			}
		}

		if ( ! $allowed ) {
			wp_send_json_error( array( 'message' => __( 'You must be enrolled in this course.', 'cartvai-lms' ) ), 403 );
		}

		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			CVLMS_Install::table_name( 'qa' ),
			array(
				'course_id'  => $course_id,
				'lesson_id'  => $lesson_id,
				'user_id'    => $uid,
				'parent_id'  => $parent_id,
				'title'      => mb_substr( $title, 0, 250 ),
				'content'    => $content,
				'status'     => 'open',
				'created_at' => current_time( 'mysql' ),
			),
			array( '%d', '%d', '%d', '%d', '%s', '%s', '%s', '%s' )
		);
		do_action( 'cvlms_qa_posted', (int) $wpdb->insert_id, $course_id, $parent_id );

		wp_send_json_success( array( 'message' => __( 'Your message has been posted.', 'cartvai-lms' ) ) );
	}

	/**
	 * Whether the user may delete a Q&A row.
	 *
	 * @param object $row Row.
	 * @param int    $uid User ID.
	 */
	public static function can_delete_qa( object $row, int $uid ): bool {
		return (int) $row->user_id === $uid || CVLMS_Permissions::can_manage_course( (int) $row->course_id, $uid );
	}

	/**
	 * Delete a Q&A row and its replies.
	 *
	 * @param int $id Row ID.
	 */
	public static function delete_qa( int $id ): void {
		global $wpdb;
		$tbl = CVLMS_Install::table_name( 'qa' );
		$wpdb->delete( $tbl, array( 'parent_id' => $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete( $tbl, array( 'id' => $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * AJAX: delete a question/reply.
	 */
	public static function ajax_delete_qa(): void {
		check_ajax_referer( 'cvlms_front', 'nonce' );
		$row = self::get_qa( absint( $_POST['id'] ?? 0 ) );
		if ( ! $row || ! self::can_delete_qa( $row, get_current_user_id() ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'cartvai-lms' ) ), 403 );
		}
		self::delete_qa( (int) $row->id );
		wp_send_json_success();
	}

	/**
	 * AJAX: mark a question resolved/open (course staff).
	 */
	public static function ajax_toggle_qa(): void {
		check_ajax_referer( 'cvlms_front', 'nonce' );
		$row = self::get_qa( absint( $_POST['id'] ?? 0 ) );
		if ( ! $row || ! CVLMS_Permissions::can_manage_course( (int) $row->course_id ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'cartvai-lms' ) ), 403 );
		}
		global $wpdb;
		$new = 'resolved' === $row->status ? 'open' : 'resolved';
		$wpdb->update( CVLMS_Install::table_name( 'qa' ), array( 'status' => $new ), array( 'id' => (int) $row->id ), array( '%s' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		wp_send_json_success( array( 'status' => $new ) );
	}

	/* -------------------------------------------------------------- Reviews */

	/**
	 * Reviews with filters.
	 *
	 * @param array $args course_id, course_ids, user_id, status (all|approved|pending), rating, search, per_page, paged.
	 * @return array{rows: array, total: int}
	 */
	public static function query_reviews( array $args = array() ): array {
		global $wpdb;
		$args = wp_parse_args(
			$args,
			array(
				'course_id'  => 0,
				'course_ids' => null,
				'user_id'    => 0,
				'status'     => 'all',
				'rating'     => 0,
				'search'     => '',
				'per_page'   => 20,
				'paged'      => 1,
			)
		);

		$scope_ids = CVLMS_Helpers::id_list( (array) $args['course_ids'] );
		$sa        = array_merge( array( null === $args['course_ids'] ? 1 : 0 ), $scope_ids );
		$course_id = absint( $args['course_id'] );
		$user_id   = absint( $args['user_id'] );
		$approved  = 'approved' === $args['status'] ? '1' : ( 'pending' === $args['status'] ? '0' : '' );
		$rating    = absint( $args['rating'] ) > 0 ? min( 5, max( 1, absint( $args['rating'] ) ) ) : 0;
		$search    = trim( (string) $args['search'] );
		$like      = '%' . $wpdb->esc_like( $search ) . '%';
		$per_page  = max( 1, absint( $args['per_page'] ) );
		$offset    = ( max( 1, absint( $args['paged'] ) ) - 1 ) * $per_page;
		// Every filter is always present; a 0 / empty value switches it off.
		$values = array_merge(
			array( $wpdb->comments, $wpdb->commentmeta, $wpdb->posts ),
			$sa,
			array( $course_id, $course_id, $user_id, $user_id, $approved, $approved, $rating, $rating, $search, $like, $like, $like, $like )
		);

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- The IN() list gets one %d per ID (array_fill); the IDs are passed as an array, which the sniff cannot count.
		$total = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i c
				 LEFT JOIN %i cm ON cm.comment_id = c.comment_ID AND cm.meta_key = 'cvlms_rating'
				 LEFT JOIN %i p ON p.ID = c.comment_post_ID
				 WHERE c.comment_type = 'cvlms_course_rating' AND c.comment_approved IN ('0','1') AND p.post_type = 'cvlms_course'
				 AND ( %d = 1 OR c.comment_post_ID IN (" . implode( ', ', array_fill( 0, count( $scope_ids ), '%d' ) ) . ") )
				 AND ( %d = 0 OR c.comment_post_ID = %d ) AND ( %d = 0 OR c.user_id = %d )
				 AND ( %s = '' OR c.comment_approved = %s )
				 AND ( %d = 0 OR CAST(cm.meta_value AS UNSIGNED) = %d )
				 AND ( %s = '' OR c.comment_author LIKE %s OR c.comment_author_email LIKE %s OR c.comment_content LIKE %s OR p.post_title LIKE %s )",
				$values
			)
		);
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT c.comment_ID, c.comment_post_ID, c.user_id, c.comment_author, c.comment_author_email, c.comment_content, c.comment_date, c.comment_approved,
					COALESCE(CAST(cm.meta_value AS UNSIGNED), 5) AS rating, p.post_title AS course_title
				 FROM %i c
				 LEFT JOIN %i cm ON cm.comment_id = c.comment_ID AND cm.meta_key = 'cvlms_rating'
				 LEFT JOIN %i p ON p.ID = c.comment_post_ID
				 WHERE c.comment_type = 'cvlms_course_rating' AND c.comment_approved IN ('0','1') AND p.post_type = 'cvlms_course'
				 AND ( %d = 1 OR c.comment_post_ID IN (" . implode( ', ', array_fill( 0, count( $scope_ids ), '%d' ) ) . ") )
				 AND ( %d = 0 OR c.comment_post_ID = %d ) AND ( %d = 0 OR c.user_id = %d )
				 AND ( %s = '' OR c.comment_approved = %s )
				 AND ( %d = 0 OR CAST(cm.meta_value AS UNSIGNED) = %d )
				 AND ( %s = '' OR c.comment_author LIKE %s OR c.comment_author_email LIKE %s OR c.comment_content LIKE %s OR p.post_title LIKE %s )
				 ORDER BY c.comment_date DESC LIMIT %d OFFSET %d",
				array_merge( $values, array( $per_page, $offset ) )
			)
		);
		// phpcs:enable

		return array(
			'rows'  => $rows ?: array(),
			'total' => $total,
		);
	}

	/**
	 * The user's review for a course.
	 *
	 * @param int $course_id Course ID.
	 * @param int $uid       User ID.
	 */
	public static function get_user_review( int $course_id, int $uid ): ?WP_Comment {
		$found = get_comments(
			array(
				'post_id' => $course_id,
				'user_id' => $uid,
				'type'    => 'cvlms_course_rating',
				'status'  => 'all',
				'number'  => 1,
			)
		);
		return $found ? $found[0] : null;
	}

	/**
	 * Insert or update a student review.
	 *
	 * @param int    $uid       User ID.
	 * @param int    $course_id Course ID.
	 * @param int    $rating    1-5.
	 * @param string $content   Text.
	 */
	public static function save_student_review( int $uid, int $course_id, int $rating, string $content ): int {
		$clean = sanitize_textarea_field( $content );
		if ( $uid <= 0 || 'cvlms_course' !== get_post_type( $course_id ) || '' === trim( $clean ) || ! CVLMS_Settings::get( 'reviews_enabled' ) ) {
			return 0;
		}
		if ( ! CVLMS_Enrollment::is_enrolled( $course_id, $uid ) ) {
			return 0;
		}
		$rating   = max( 1, min( 5, $rating ) );
		$approved = CVLMS_Settings::get( 'reviews_moderation' ) ? 0 : 1;
		$existing = self::get_user_review( $course_id, $uid );

		if ( $existing ) {
			wp_update_comment(
				array(
					'comment_ID'       => (int) $existing->comment_ID,
					'comment_content'  => $clean,
					'comment_approved' => $approved,
				)
			);
			update_comment_meta( (int) $existing->comment_ID, 'cvlms_rating', $rating );
			return (int) $existing->comment_ID;
		}

		$user = get_userdata( $uid );
		$cid  = wp_insert_comment(
			array(
				'comment_post_ID'      => $course_id,
				'user_id'              => $uid,
				'comment_author'       => $user ? ( $user->display_name ?: $user->user_login ) : '',
				'comment_author_email' => $user ? (string) $user->user_email : '',
				'comment_content'      => $clean,
				'comment_type'         => 'cvlms_course_rating',
				'comment_approved'     => $approved,
			)
		);
		if ( $cid ) {
			update_comment_meta( (int) $cid, 'cvlms_rating', $rating );
		}
		return (int) $cid;
	}

	/**
	 * Whether the user may edit/delete a review.
	 *
	 * @param int $comment_id Comment ID.
	 * @param int $uid        User ID.
	 */
	public static function can_modify_review( int $comment_id, int $uid ): bool {
		$comment = $comment_id ? get_comment( $comment_id ) : null;
		if ( ! $uid || ! $comment || 'cvlms_course_rating' !== $comment->comment_type ) {
			return false;
		}
		return (int) $comment->user_id === $uid || CVLMS_Permissions::can_manage_course( (int) $comment->comment_post_ID, $uid );
	}

	/**
	 * Approve / unapprove / delete a review.
	 *
	 * @param int    $comment_id Comment ID.
	 * @param string $op         approve|unapprove|delete.
	 * @param int    $uid        Acting user.
	 */
	public static function moderate_review( int $comment_id, string $op, int $uid ): bool {
		if ( ! self::can_modify_review( $comment_id, $uid ) ) {
			return false;
		}
		if ( 'delete' === $op ) {
			return (bool) wp_delete_comment( $comment_id, true );
		}
		$comment = get_comment( $comment_id );
		if ( ! CVLMS_Permissions::can_manage_course( (int) $comment->comment_post_ID, $uid ) ) {
			return false;
		}
		if ( in_array( $op, array( 'approve', 'unapprove' ), true ) ) {
			return (bool) wp_set_comment_status( $comment_id, 'approve' === $op ? 'approve' : 'hold' );
		}
		return false;
	}

	/**
	 * AJAX: submit/update review.
	 */
	public static function ajax_submit_review(): void {
		check_ajax_referer( 'cvlms_front', 'nonce' );
		$cid = self::save_student_review(
			get_current_user_id(),
			absint( $_POST['course_id'] ?? 0 ),
			absint( $_POST['rating'] ?? 5 ),
			isset( $_POST['review'] ) ? sanitize_textarea_field( wp_unslash( $_POST['review'] ) ) : ''
		);
		if ( $cid <= 0 ) {
			wp_send_json_error( array( 'message' => __( 'Your review could not be saved. You must be enrolled in the course.', 'cartvai-lms' ) ), 403 );
		}
		wp_send_json_success(
			array(
				'comment_id' => $cid,
				'message'    => CVLMS_Settings::get( 'reviews_moderation' ) ? __( 'Thanks! Your review will appear after approval.', 'cartvai-lms' ) : __( 'Thanks! Your review has been saved.', 'cartvai-lms' ),
			)
		);
	}

	/**
	 * AJAX: edit review.
	 */
	public static function ajax_edit_review(): void {
		check_ajax_referer( 'cvlms_front', 'nonce' );
		$uid        = get_current_user_id();
		$comment_id = absint( $_POST['comment_id'] ?? 0 );
		$content    = isset( $_POST['review'] ) ? sanitize_textarea_field( wp_unslash( $_POST['review'] ) ) : '';
		if ( '' === trim( $content ) || ! self::can_modify_review( $comment_id, $uid ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to edit this review.', 'cartvai-lms' ) ), 403 );
		}
		wp_update_comment(
			array(
				'comment_ID'      => $comment_id,
				'comment_content' => $content,
			)
		);
		update_comment_meta( $comment_id, 'cvlms_rating', max( 1, min( 5, absint( $_POST['rating'] ?? 5 ) ) ) );
		wp_send_json_success( array( 'message' => __( 'Review updated.', 'cartvai-lms' ) ) );
	}

	/**
	 * AJAX: moderate review.
	 */
	public static function ajax_manage_review(): void {
		check_ajax_referer( 'cvlms_front', 'nonce' );
		$op = sanitize_key( wp_unslash( $_POST['op'] ?? '' ) );
		if ( ! self::moderate_review( absint( $_POST['comment_id'] ?? 0 ), $op, get_current_user_id() ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'cartvai-lms' ) ), 403 );
		}
		wp_send_json_success( array( 'message' => __( 'Updated.', 'cartvai-lms' ) ) );
	}
}
