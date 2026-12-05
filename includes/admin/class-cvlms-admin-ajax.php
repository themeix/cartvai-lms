<?php
/**
 * Admin AJAX: curriculum builder, question editor, lookups.
 *
 * @package CartVai_LMS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin AJAX endpoints. Every action checks the `cvlms_admin` nonce and a
 * per-object capability.
 */
class CVLMS_Admin_Ajax {

	/**
	 * Hooks.
	 */
	public static function init(): void {
		$actions = array(
			'builder_get',
			'builder_add_topic',
			'builder_add_item',
			'builder_rename',
			'builder_delete',
			'builder_reorder',
			'questions_get',
			'question_save',
			'question_delete',
			'questions_reorder',
			'user_search',
			'review_answer',
		);
		foreach ( $actions as $action ) {
			add_action( 'wp_ajax_cvlms_' . $action, array( __CLASS__, $action ) );
		}
	}

	/* --------------------------------------------------------------- guards */

	/**
	 * Verify nonce and login.
	 */
	private static function verify(): void {
		check_ajax_referer( 'cvlms_admin', 'nonce' );
		if ( ! current_user_can( 'cvlms_teach' ) && ! current_user_can( 'cvlms_manage' ) ) {
			self::fail( __( 'You are not allowed to do this.', 'cartvai-lms' ), 403 );
		}
	}

	/**
	 * Send an error and stop.
	 *
	 * @param string $message Message.
	 * @param int    $status  HTTP status.
	 */
	private static function fail( string $message, int $status = 400 ): void {
		wp_send_json_error( array( 'message' => $message ), $status );
	}

	/**
	 * Integer from POST.
	 *
	 * @param string $key Key.
	 */
	private static function int( string $key ): int {
		return isset( $_POST[ $key ] ) ? absint( wp_unslash( $_POST[ $key ] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verify() runs first.
	}

	/**
	 * Text from POST.
	 *
	 * @param string $key Key.
	 */
	private static function text( string $key ): string {
		return isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verify() runs first.
	}

	/**
	 * Course the user may edit, or fail.
	 *
	 * @param int $course_id Course ID.
	 */
	private static function course_or_fail( int $course_id ): void {
		if ( 'cvlms_course' !== get_post_type( $course_id ) || ! current_user_can( 'edit_post', $course_id ) || ! CVLMS_Permissions::can_manage_course( $course_id ) ) {
			self::fail( __( 'You cannot edit this course.', 'cartvai-lms' ), 403 );
		}
	}

	/**
	 * Quiz the user may edit, or fail.
	 *
	 * @param int $quiz_id Quiz ID.
	 */
	private static function quiz_or_fail( int $quiz_id ): void {
		if ( 'cvlms_quiz' !== get_post_type( $quiz_id ) || ! current_user_can( 'edit_post', $quiz_id ) ) {
			self::fail( __( 'You cannot edit this quiz.', 'cartvai-lms' ), 403 );
		}
	}

	/* -------------------------------------------------------------- builder */

	/**
	 * Builder state for a course.
	 *
	 * @param int $course_id Course ID.
	 */
	private static function builder_state( int $course_id ): array {
		CVLMS_Helpers::flush_cache();
		$out = array();
		foreach ( CVLMS_Helpers::get_course_curriculum( $course_id, true ) as $section ) {
			$items = array();
			foreach ( $section['items'] as $item ) {
				$is_quiz = 'cvlms_quiz' === $item->post_type;
				$items[] = array(
					'id'       => (int) $item->ID,
					'type'     => $is_quiz ? 'quiz' : 'lesson',
					'title'    => $item->post_title,
					'status'   => $item->post_status,
					'editUrl'  => (string) get_edit_post_link( $item->ID, 'raw' ),
					'viewUrl'  => (string) get_permalink( $item ),
					'preview'  => ! $is_quiz && CVLMS_Helpers::is_lesson_preview( (int) $item->ID ),
					'meta'     => $is_quiz
						/* translators: %d: number of questions */
						? sprintf( _n( '%d question', '%d questions', CVLMS_Quizzes::count_questions( (int) $item->ID ), 'cartvai-lms' ), CVLMS_Quizzes::count_questions( (int) $item->ID ) )
						: CVLMS_Helpers::get_lesson_duration_text( (int) $item->ID ),
					'dripDays' => $is_quiz ? 0 : absint( get_post_meta( $item->ID, '_cvlms_drip_days', true ) ),
				);
			}
			$out[] = array(
				'id'    => (int) $section['topic']->ID,
				'title' => $section['topic']->post_title,
				'items' => $items,
			);
		}
		return $out;
	}

	/**
	 * Get curriculum.
	 */
	public static function builder_get(): void {
		self::verify();
		$course_id = self::int( 'course_id' );
		self::course_or_fail( $course_id );
		wp_send_json_success( array( 'topics' => self::builder_state( $course_id ) ) );
	}

	/**
	 * Add a topic.
	 */
	public static function builder_add_topic(): void {
		self::verify();
		$course_id = self::int( 'course_id' );
		self::course_or_fail( $course_id );
		$title = self::text( 'title' );
		if ( '' === $title ) {
			self::fail( __( 'Please enter a title.', 'cartvai-lms' ) );
		}
		$count = count( CVLMS_Helpers::get_course_curriculum( $course_id, true ) );
		$id    = wp_insert_post(
			array(
				'post_type'   => 'cvlms_topic',
				'post_title'  => $title,
				'post_status' => 'publish',
				'post_parent' => $course_id,
				'menu_order'  => $count,
				'post_author' => (int) get_post_field( 'post_author', $course_id ),
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			self::fail( $id->get_error_message() );
		}
		wp_send_json_success( array( 'topics' => self::builder_state( $course_id ) ) );
	}

	/**
	 * Add a lesson or quiz to a topic.
	 */
	public static function builder_add_item(): void {
		self::verify();
		$topic_id = self::int( 'topic_id' );
		if ( 'cvlms_topic' !== get_post_type( $topic_id ) ) {
			self::fail( __( 'Topic not found.', 'cartvai-lms' ), 404 );
		}
		$course_id = (int) get_post_field( 'post_parent', $topic_id );
		self::course_or_fail( $course_id );
		$type  = 'quiz' === self::text( 'type' ) ? 'cvlms_quiz' : 'cvlms_lesson';
		$title = self::text( 'title' );
		if ( '' === $title ) {
			self::fail( __( 'Please enter a title.', 'cartvai-lms' ) );
		}
		$cap = get_post_type_object( $type )->cap->create_posts ?? 'edit_posts';
		if ( ! current_user_can( $cap ) ) {
			self::fail( __( 'You are not allowed to do this.', 'cartvai-lms' ), 403 );
		}
		$siblings = get_posts(
			array(
				'post_type'      => array( 'cvlms_lesson', 'cvlms_quiz' ),
				'post_status'    => 'any',
				'post_parent'    => $topic_id,
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);
		$id       = wp_insert_post(
			array(
				'post_type'   => $type,
				'post_title'  => $title,
				'post_status' => CVLMS_Permissions::creatable_status(),
				'post_parent' => $topic_id,
				'menu_order'  => count( $siblings ),
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			self::fail( $id->get_error_message() );
		}
		update_post_meta( $id, '_cvlms_course_id', $course_id );
		wp_send_json_success(
			array(
				'topics'  => self::builder_state( $course_id ),
				'editUrl' => (string) get_edit_post_link( $id, 'raw' ),
			)
		);
	}

	/**
	 * Rename a topic, lesson or quiz.
	 */
	public static function builder_rename(): void {
		self::verify();
		$id    = self::int( 'id' );
		$title = self::text( 'title' );
		if ( '' === $title ) {
			self::fail( __( 'Please enter a title.', 'cartvai-lms' ) );
		}
		$course_id = CVLMS_Helpers::get_course_id_for_content( $id );
		if ( ! CVLMS_Permissions::can_edit_content( $id ) && ! ( 'cvlms_topic' === get_post_type( $id ) && $course_id ) ) {
			self::fail( __( 'You are not allowed to do this.', 'cartvai-lms' ), 403 );
		}
		self::course_or_fail( $course_id );
		wp_update_post(
			array(
				'ID'         => $id,
				'post_title' => $title,
			)
		);
		wp_send_json_success( array( 'topics' => self::builder_state( $course_id ) ) );
	}

	/**
	 * Trash a topic (with its items) or an item.
	 */
	public static function builder_delete(): void {
		self::verify();
		$id        = self::int( 'id' );
		$type      = get_post_type( $id );
		$course_id = CVLMS_Helpers::get_course_id_for_content( $id );
		if ( ! in_array( $type, array( 'cvlms_topic', 'cvlms_lesson', 'cvlms_quiz' ), true ) ) {
			self::fail( __( 'Item not found.', 'cartvai-lms' ), 404 );
		}
		self::course_or_fail( $course_id );
		if ( 'cvlms_topic' === $type ) {
			$children = get_posts(
				array(
					'post_type'      => array( 'cvlms_lesson', 'cvlms_quiz' ),
					'post_status'    => 'any',
					'post_parent'    => $id,
					'posts_per_page' => -1,
					'fields'         => 'ids',
				)
			);
			foreach ( $children as $child ) {
				if ( current_user_can( 'delete_post', $child ) ) {
					wp_trash_post( $child );
				}
			}
			wp_delete_post( $id, true );
		} else {
			if ( ! current_user_can( 'delete_post', $id ) ) {
				self::fail( __( 'You are not allowed to delete this item.', 'cartvai-lms' ), 403 );
			}
			wp_trash_post( $id );
		}
		wp_send_json_success( array( 'topics' => self::builder_state( $course_id ) ) );
	}

	/**
	 * Save topic order and item placement.
	 *
	 * Expects `order` as JSON: [{id: topicId, items: [itemId, …]}, …].
	 */
	public static function builder_reorder(): void {
		self::verify();
		$course_id = self::int( 'course_id' );
		self::course_or_fail( $course_id );
		$order = json_decode( isset( $_POST['order'] ) ? sanitize_text_field( wp_unslash( $_POST['order'] ) ) : '[]', true ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verify() runs first.
		if ( ! is_array( $order ) ) {
			self::fail( __( 'Invalid order.', 'cartvai-lms' ) );
		}
		global $wpdb;
		foreach ( array_values( $order ) as $t_index => $topic ) {
			$topic_id = absint( $topic['id'] ?? 0 );
			if ( 'cvlms_topic' !== get_post_type( $topic_id ) || (int) get_post_field( 'post_parent', $topic_id ) !== $course_id ) {
				continue;
			}
			$wpdb->update( $wpdb->posts, array( 'menu_order' => $t_index ), array( 'ID' => $topic_id ), array( '%d' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			clean_post_cache( $topic_id );
			foreach ( array_values( (array) ( $topic['items'] ?? array() ) ) as $i_index => $item_id ) {
				$item_id = absint( $item_id );
				if ( ! in_array( get_post_type( $item_id ), array( 'cvlms_lesson', 'cvlms_quiz' ), true ) || CVLMS_Helpers::get_course_id_for_content( $item_id ) !== $course_id ) {
					continue;
				}
				$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
					$wpdb->posts,
					array(
						'menu_order'  => $i_index,
						'post_parent' => $topic_id,
					),
					array( 'ID' => $item_id ),
					array( '%d', '%d' ),
					array( '%d' )
				);
				clean_post_cache( $item_id );
			}
		}
		wp_send_json_success( array( 'topics' => self::builder_state( $course_id ) ) );
	}

	/* ------------------------------------------------------------ questions */

	/**
	 * List questions.
	 */
	public static function questions_get(): void {
		self::verify();
		$quiz_id = self::int( 'quiz_id' );
		self::quiz_or_fail( $quiz_id );
		wp_send_json_success(
			array(
				'questions' => CVLMS_Quizzes::editor_payload( $quiz_id ),
				'hidden'    => CVLMS_Quizzes::count_unsupported( $quiz_id ),
			)
		);
	}

	/**
	 * Create/update a question. `question` is a JSON object.
	 */
	public static function question_save(): void {
		self::verify();
		$quiz_id = self::int( 'quiz_id' );
		self::quiz_or_fail( $quiz_id );
		$raw  = isset( $_POST['question'] ) ? wp_unslash( $_POST['question'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- decoded then sanitized field by field in save_question().
		$data = json_decode( (string) $raw, true );
		if ( ! is_array( $data ) ) {
			self::fail( __( 'Invalid question data.', 'cartvai-lms' ) );
		}
		$result = CVLMS_Quizzes::save_question( $quiz_id, $data );
		if ( is_wp_error( $result ) ) {
			self::fail( $result->get_error_message() );
		}
		wp_send_json_success( array( 'questions' => CVLMS_Quizzes::editor_payload( $quiz_id ) ) );
	}

	/**
	 * Delete a question.
	 */
	public static function question_delete(): void {
		self::verify();
		$quiz_id = self::int( 'quiz_id' );
		self::quiz_or_fail( $quiz_id );
		if ( ! CVLMS_Quizzes::delete_question( $quiz_id, self::int( 'question_id' ) ) ) {
			self::fail( __( 'Question not found.', 'cartvai-lms' ), 404 );
		}
		wp_send_json_success( array( 'questions' => CVLMS_Quizzes::editor_payload( $quiz_id ) ) );
	}

	/**
	 * Reorder questions. `ids` is a comma separated list.
	 */
	public static function questions_reorder(): void {
		self::verify();
		$quiz_id = self::int( 'quiz_id' );
		self::quiz_or_fail( $quiz_id );
		$ids = array_filter( array_map( 'absint', explode( ',', self::text( 'ids' ) ) ) );
		CVLMS_Quizzes::reorder_questions( $quiz_id, $ids );
		wp_send_json_success();
	}

	/* -------------------------------------------------------------- lookups */

	/**
	 * Student lookup for manual enrollment (managers only).
	 */
	public static function user_search(): void {
		self::verify();
		if ( ! current_user_can( 'cvlms_manage' ) ) {
			self::fail( __( 'You are not allowed to do this.', 'cartvai-lms' ), 403 );
		}
		$term = self::text( 'term' );
		if ( strlen( $term ) < 2 ) {
			wp_send_json_success( array( 'users' => array() ) );
		}
		$users = get_users(
			array(
				'search'         => '*' . $term . '*',
				'search_columns' => array( 'user_login', 'user_email', 'display_name' ),
				'number'         => 10,
				'fields'         => array( 'ID', 'display_name', 'user_email' ),
			)
		);
		wp_send_json_success(
			array(
				'users' => array_map(
					static function ( $u ) {
						return array(
							'id'    => (int) $u->ID,
							'name'  => $u->display_name,
							'email' => $u->user_email,
						);
					},
					$users
				),
			)
		);
	}

	/**
	 * Override one graded answer from the admin attempt screen.
	 */
	public static function review_answer(): void {
		self::verify();
		$attempt = CVLMS_Quizzes::get_attempt( self::int( 'attempt_id' ) );
		if ( ! $attempt ) {
			self::fail( __( 'Attempt not found.', 'cartvai-lms' ), 404 );
		}
		$course_id = (int) $attempt->course_id ?: CVLMS_Helpers::get_course_id_for_content( (int) $attempt->quiz_id );
		if ( ! CVLMS_Permissions::can_manage_course( $course_id ) ) {
			self::fail( __( 'You are not allowed to do this.', 'cartvai-lms' ), 403 );
		}
		$data = CVLMS_Quizzes::review_attempt_answer( (int) $attempt->attempt_id, self::int( 'answer_row_id' ), ! empty( $_POST['mark_correct'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verify() runs first.
		if ( empty( $data ) ) {
			self::fail( __( 'Could not update the answer.', 'cartvai-lms' ) );
		}
		wp_send_json_success( $data );
	}
}
