<?php
/**
 * Quiz Engine & Attempts Analytics backed by `cartvai_lms_quiz_*` tables.
 *
 * @package CartVai_LMS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CBLMS_Quizzes {

	public static function init(): void {
		add_action( 'wp_ajax_cblms_submit_quiz', array( __CLASS__, 'ajax_submit_quiz' ) );
		add_action( 'wp_ajax_cblms_get_attempt_details', array( __CLASS__, 'ajax_get_attempt_details' ) );
		add_action( 'wp_ajax_cblms_save_attempt_feedback', array( __CLASS__, 'ajax_save_attempt_feedback' ) );
		add_action( 'wp_ajax_cblms_review_attempt_answer', array( __CLASS__, 'ajax_review_attempt_answer' ) );
		add_action( 'admin_post_cblms_save_attempt_feedback', array( __CLASS__, 'handle_save_attempt_feedback' ) );
		add_action( 'admin_post_cblms_review_attempt_answer', array( __CLASS__, 'handle_review_attempt_answer' ) );
	}

	/**
	 * Format seconds as human-readable `Xm Ys` string.
	 */
	public static function format_duration( int $seconds ): string {
		$seconds = max( 0, $seconds );
		$mins    = (int) floor( $seconds / 60 );
		$secs    = $seconds % 60;
		return sprintf( '%dm %ds', $mins, $secs );
	}

	/**
	 * Compute configured time limit in seconds from quiz options.
	 */
	public static function get_quiz_time_seconds( int $quiz_id ): int {
		$opts = self::get_quiz_options( $quiz_id );
		if ( empty( $opts['time_limit'] ) || ! is_array( $opts['time_limit'] ) ) {
			return 0;
		}
		$val  = absint( $opts['time_limit']['time_value'] ?? 0 );
		$unit = sanitize_key( (string) ( $opts['time_limit']['time_type'] ?? 'minutes' ) );
		$mult = array(
			'seconds' => 1,
			'minutes' => 60,
			'hours'   => 3600,
			'days'    => 86400,
			'weeks'   => 604800,
		);
		return $val * ( $mult[ $unit ] ?? 60 );
	}

	/**
	 * Get quiz settings from `_cblms_quiz_options`.
	 */
	public static function get_quiz_options( int $quiz_id ): array {
		$opts = get_post_meta( $quiz_id, '_cblms_quiz_options', true );
		if ( ! is_array( $opts ) ) {
			$opts = array();
		}
		return wp_parse_args(
			$opts,
			array(
				'attempts_allowed'         => 10,
				'passing_grade'            => 80,
				'max_questions_for_answer' => 0,
				'feedback_mode'            => 'default',
			)
		);
	}

	/**
	 * Fetch questions and ordered answers for a quiz.
	 *
	 * @return array<int, array{question: object, answers: object[]}>
	 */
	public static function get_quiz_questions( int $quiz_id ): array {
		global $wpdb;
		$q_tbl = CBLMS_Database::table( 'quiz_questions' );
		$a_tbl = CBLMS_Database::table( 'quiz_answers' );

		$questions = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$q_tbl} WHERE quiz_id = %d ORDER BY question_order ASC, question_id ASC",
				$quiz_id
			)
		);

		$result = array();
		foreach ( $questions ?: array() as $q ) {
			$answers  = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM {$a_tbl} WHERE question_id = %d ORDER BY answer_order ASC, answer_id ASC",
					$q->question_id
				)
			);
			$result[] = array(
				'question' => $q,
				'answers'  => $answers ?: array(),
			);
		}
		return $result;
	}

	/**
	 * Fetch quiz attempts with filtering and pagination.
	 *
	 * @return array{rows: array, total: int}
	 */
	public static function query_attempts( array $args = array() ): array {
		global $wpdb;
		$att_tbl = CBLMS_Database::table( 'quiz_attempts' );

		$defaults = array(
			'course_id' => 0,
			'quiz_id'   => 0,
			'user_id'   => 0,
			'result'    => '',
			'search'    => '',
			'per_page'  => 20,
			'paged'     => 1,
		);
		$args     = wp_parse_args( $args, $defaults );

		$where  = array( '1=1' );
		$params = array();

		if ( absint( $args['course_id'] ) > 0 ) {
			$where[]  = 'a.course_id = %d';
			$params[] = absint( $args['course_id'] );
		}
		if ( absint( $args['quiz_id'] ) > 0 ) {
			$where[]  = 'a.quiz_id = %d';
			$params[] = absint( $args['quiz_id'] );
		}
		if ( absint( $args['user_id'] ) > 0 ) {
			$where[]  = 'a.user_id = %d';
			$params[] = absint( $args['user_id'] );
		}
		if ( in_array( $args['result'], array( 'pass', 'fail' ), true ) ) {
			$where[]  = 'a.result = %s';
			$params[] = $args['result'];
		}
		if ( '' !== trim( (string) $args['search'] ) ) {
			$like     = '%' . $wpdb->esc_like( trim( (string) $args['search'] ) ) . '%';
			$where[]  = '(u.user_email LIKE %s OR u.user_login LIKE %s OR u.display_name LIKE %s OR q.post_title LIKE %s)';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}

		$where_sql = implode( ' AND ', $where );
		$join_sql  = "LEFT JOIN {$wpdb->users} u ON u.ID = a.user_id LEFT JOIN {$wpdb->posts} q ON q.ID = a.quiz_id LEFT JOIN {$wpdb->posts} c ON c.ID = a.course_id";

		$count_sql = "SELECT COUNT(*) FROM {$att_tbl} a {$join_sql} WHERE {$where_sql}";
		$total     = ! empty( $params )
			? (int) $wpdb->get_var( $wpdb->prepare( $count_sql, $params ) ) // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			: (int) $wpdb->get_var( $count_sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		$per_page = max( 1, absint( $args['per_page'] ) );
		$offset   = ( max( 1, absint( $args['paged'] ) ) - 1 ) * $per_page;

		$list_sql = "SELECT a.*, u.display_name, u.user_email, q.post_title AS quiz_title, c.post_title AS course_title,
			(SELECT COUNT(*) FROM {$att_tbl} a2 WHERE a2.quiz_id = a.quiz_id AND a2.user_id = a.user_id) AS student_attempt_count
			FROM {$att_tbl} a {$join_sql}
			WHERE {$where_sql}
			ORDER BY a.attempt_id DESC
			LIMIT %d OFFSET %d";

		$list_params   = $params;
		$list_params[] = $per_page;
		$list_params[] = $offset;

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( $list_sql, $list_params ) );

		return array(
			'rows'  => $rows ?: array(),
			'total' => $total,
		);
	}

	/**
	 * Fetch user's attempts for a single quiz.
	 */
	public static function get_user_attempts( int $quiz_id, int $user_id ): array {
		$res = self::query_attempts(
			array(
				'quiz_id'  => $quiz_id,
				'user_id'  => $user_id,
				'per_page' => 20,
				'paged'    => 1,
			)
		);
		return $res['rows'];
	}

	/**
	 * Fetch detailed quiz summary, question/answer breakdown, and instructor feedback for an attempt.
	 */
	public static function get_attempt_details( int $attempt_id ): array {
		global $wpdb;
		$att_tbl = CBLMS_Database::table( 'quiz_attempts' );
		$aa_tbl  = CBLMS_Database::table( 'quiz_attempt_answers' );
		$q_tbl   = CBLMS_Database::table( 'quiz_questions' );
		$a_tbl   = CBLMS_Database::table( 'quiz_answers' );

		$attempt = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$att_tbl} WHERE attempt_id = %d", $attempt_id ) );
		if ( ! $attempt ) {
			return array();
		}

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT aa.*, q.question_title, q.question_type, q.answer_explanation
				 FROM {$aa_tbl} aa
				 LEFT JOIN {$q_tbl} q ON q.question_id = aa.question_id
				 WHERE aa.attempt_id = %d
				 ORDER BY aa.id ASC",
				$attempt_id
			)
		);

		$items           = array();
		$correct_count   = 0;
		$incorrect_count = 0;

		foreach ( $rows ?: array() as $r ) {
			$chosen_ids = maybe_unserialize( $r->given_answer );
			$chosen_ids = is_array( $chosen_ids ) ? array_map( 'absint', $chosen_ids ) : array( absint( $chosen_ids ) );

			$answers = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT answer_id, answer_title, is_correct FROM {$a_tbl} WHERE question_id = %d ORDER BY answer_order ASC",
					$r->question_id
				)
			);

			$chosen_labels  = array();
			$correct_labels = array();
			foreach ( $answers ?: array() as $ans ) {
				if ( in_array( (int) $ans->answer_id, $chosen_ids, true ) ) {
					$chosen_labels[] = (string) $ans->answer_title;
				}
				if ( (int) $ans->is_correct === 1 ) {
					$correct_labels[] = (string) $ans->answer_title;
				}
			}

			$is_ok = (int) $r->is_correct === 1;
			if ( $is_ok ) {
				$correct_count++;
			} else {
				$incorrect_count++;
			}

			$items[] = array(
				'answer_row_id'  => (int) $r->id,
				'question_id'    => (int) $r->question_id,
				'question_type'  => (string) ( $r->question_type ?: 'single_choice' ),
				'question_title' => (string) ( $r->question_title ?? '' ),
				'chosen'         => implode( ', ', $chosen_labels ) ?: ( is_string( $r->given_answer ) && ! is_serialized( $r->given_answer ) && ! is_numeric( $r->given_answer ) && '' !== trim( $r->given_answer ) ? wp_strip_all_tags( $r->given_answer ) : '—' ),
				'correct'        => implode( ', ', $correct_labels ) ?: '—',
				'is_correct'     => $is_ok,
				'achieved_mark'  => (float) $r->achieved_mark,
				'question_mark'  => (float) $r->question_mark,
			);
		}

		$user           = get_userdata( (int) $attempt->user_id );
		$student_name   = $user ? ( $user->display_name ?: $user->user_login ) : 'User #' . (int) $attempt->user_id;
		$student_email  = $user ? (string) $user->user_email : '';
		$course_id      = (int) $attempt->course_id > 0 ? (int) $attempt->course_id : CBLMS_Helpers::get_course_id_for_content( (int) $attempt->quiz_id );
		$quiz_title     = get_the_title( (int) $attempt->quiz_id ) ?: ( 'Quiz #' . (int) $attempt->quiz_id );
		$course_title   = $course_id > 0 ? get_the_title( $course_id ) : '';
		$attempt_count  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$att_tbl} WHERE quiz_id = %d AND user_id = %d", (int) $attempt->quiz_id, (int) $attempt->user_id ) );
		$quiz_time_sec  = (int) ( $attempt->quiz_time_seconds ?? 0 );
		if ( $quiz_time_sec <= 0 ) {
			$quiz_time_sec = self::get_quiz_time_seconds( (int) $attempt->quiz_id );
		}
		$started_ts     = strtotime( (string) $attempt->started_at );
		$ended_ts       = strtotime( (string) $attempt->ended_at );
		$attempt_sec    = ( $started_ts && $ended_ts && $ended_ts >= $started_ts ) ? ( $ended_ts - $started_ts ) : 0;
		$total_marks    = (float) $attempt->total_marks;
		$earned_marks   = (float) $attempt->earned_marks;
		$passing_grade  = (float) $attempt->passing_grade;
		$pass_marks     = $total_marks > 0 ? round( ( $total_marks * $passing_grade ) / 100, 2 ) : 0.0;
		$pct            = $total_marks > 0 ? round( ( $earned_marks / $total_marks ) * 100, 1 ) : 0.0;
		$total_q        = max( (int) $attempt->total_questions, count( $items ) );

		$summary = array(
			'attempt_id'            => (int) $attempt->attempt_id,
			'course_id'             => $course_id,
			'course_title'          => $course_title,
			'quiz_id'               => (int) $attempt->quiz_id,
			'quiz_title'            => $quiz_title,
			'user_id'               => (int) $attempt->user_id,
			'student_name'          => $student_name,
			'student_email'         => $student_email,
			'student_initials'      => mb_strtoupper( mb_substr( $student_name, 0, 1 ) ),
			'student_attempt_count' => $attempt_count,
			'date_formatted'        => mysql2date( 'F j, Y g:i A', (string) $attempt->ended_at ),
			'total_questions'       => $total_q,
			'quiz_time_seconds'     => $quiz_time_sec,
			'quiz_time_formatted'   => self::format_duration( $quiz_time_sec ),
			'attempt_time_seconds'  => $attempt_sec,
			'attempt_time_formatted'=> self::format_duration( $attempt_sec ),
			'total_marks'           => number_format( $total_marks, 2, '.', '' ),
			'passing_grade'         => round( $passing_grade, 1 ),
			'pass_marks'            => number_format( $pass_marks, 2, '.', '' ),
			'correct_count'         => $correct_count,
			'incorrect_count'       => $incorrect_count,
			'earned_marks'          => number_format( $earned_marks, 2, '.', '' ),
			'percentage'            => $pct,
			'result'                => (string) $attempt->result,
			'instructor_feedback'   => wp_kses_post( (string) ( $attempt->instructor_feedback ?? '' ) ),
			'is_manually_reviewed'  => ! empty( $attempt->is_manually_reviewed ),
			'reviewed_at'           => (string) ( $attempt->reviewed_at ?? '' ),
			'can_review'            => CBLMS_Helpers::is_instructor(),
		);

		return array(
			'attempt' => $attempt,
			'summary' => $summary,
			'items'   => $items,
		);
	}

	/**
	 * Persist instructor feedback for a quiz attempt.
	 */
	public static function save_attempt_feedback( int $attempt_id, string $feedback ): bool {
		global $wpdb;
		$att_tbl = CBLMS_Database::table( 'quiz_attempts' );
		if ( $attempt_id <= 0 ) {
			return false;
		}
		$res = $wpdb->update(
			$att_tbl,
			array(
				'instructor_feedback'  => wp_kses_post( $feedback ),
				'is_manually_reviewed' => 1,
				'reviewed_at'          => current_time( 'mysql' ),
			),
			array( 'attempt_id' => $attempt_id ),
			array( '%s', '%d', '%s' ),
			array( '%d' )
		);
		return false !== $res;
	}

	/**
	 * Toggle a single answer row as correct or incorrect and recalculate attempt marks & result.
	 *
	 * @return array{summary: array, is_correct: bool}|array{}
	 */
	public static function review_attempt_answer( int $attempt_id, int $answer_row_id, bool $mark_correct ): array {
		global $wpdb;
		$att_tbl = CBLMS_Database::table( 'quiz_attempts' );
		$aa_tbl  = CBLMS_Database::table( 'quiz_attempt_answers' );

		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$aa_tbl} WHERE id = %d AND attempt_id = %d", $answer_row_id, $attempt_id )
		);
		if ( ! $row ) {
			return array();
		}

		$new_mark = $mark_correct ? (float) $row->question_mark : 0.00;
		$wpdb->update(
			$aa_tbl,
			array(
				'is_correct'    => $mark_correct ? 1 : 0,
				'achieved_mark' => $new_mark,
			),
			array( 'id' => $answer_row_id ),
			array( '%d', '%f' ),
			array( '%d' )
		);

		$attempt = $wpdb->get_row( $wpdb->prepare( "SELECT total_marks, passing_grade FROM {$att_tbl} WHERE attempt_id = %d", $attempt_id ) );
		$earned  = (float) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(achieved_mark), 0) FROM {$aa_tbl} WHERE attempt_id = %d", $attempt_id ) );
		$total   = $attempt ? (float) $attempt->total_marks : 0.0;
		$pass_g  = $attempt ? (float) $attempt->passing_grade : 80.0;
		$pct     = $total > 0 ? round( ( $earned / $total ) * 100, 1 ) : 0.0;
		$result  = $pct >= $pass_g ? 'pass' : 'fail';

		$wpdb->update(
			$att_tbl,
			array(
				'earned_marks'         => $earned,
				'result'               => $result,
				'is_manually_reviewed' => 1,
				'reviewed_at'          => current_time( 'mysql' ),
			),
			array( 'attempt_id' => $attempt_id ),
			array( '%f', '%s', '%d', '%s' ),
			array( '%d' )
		);

		$details = self::get_attempt_details( $attempt_id );
		return array(
			'summary'    => $details['summary'] ?? array(),
			'items'      => $details['items'] ?? array(),
			'is_correct' => $mark_correct,
		);
	}

	/**
	 * AJAX: Save instructor feedback on an attempt.
	 */
	public static function ajax_save_attempt_feedback(): void {
		check_ajax_referer( 'cblms_nonce', 'nonce' );

		if ( ! CBLMS_Helpers::is_instructor() ) {
			wp_send_json_error( array( 'message' => __( 'অনুমোদিত নয়।', 'cartvai-lms' ) ), 403 );
		}

		$attempt_id = absint( $_POST['attempt_id'] ?? 0 );
		$feedback   = isset( $_POST['feedback'] ) ? wp_kses_post( wp_unslash( $_POST['feedback'] ) ) : '';
		if ( ! self::save_attempt_feedback( $attempt_id, $feedback ) ) {
			wp_send_json_error( array( 'message' => __( 'ফিডব্যাক সংরক্ষণ করা যায়নি।', 'cartvai-lms' ) ), 400 );
		}

		wp_send_json_success( array( 'feedback' => $feedback ) );
	}

	/**
	 * Admin POST fallback: Save instructor feedback.
	 */
	public static function handle_save_attempt_feedback(): void {
		$attempt_id = absint( $_POST['attempt_id'] ?? 0 );
		check_admin_referer( 'cblms_attempt_feedback_' . $attempt_id );
		if ( ! CBLMS_Helpers::is_instructor() ) {
			wp_die( esc_html__( 'Unauthorized.', 'cartvai-lms' ) );
		}
		$feedback = isset( $_POST['instructor_feedback'] ) ? wp_kses_post( wp_unslash( $_POST['instructor_feedback'] ) ) : '';
		self::save_attempt_feedback( $attempt_id, $feedback );
		wp_safe_redirect( admin_url( 'admin.php?page=cblms-quiz-attempts&attempt_id=' . $attempt_id . '&feedback_saved=1' ) );
		exit;
	}

	/**
	 * AJAX: Manual mark override (Correct / Incorrect) for an attempt answer.
	 */
	public static function ajax_review_attempt_answer(): void {
		check_ajax_referer( 'cblms_nonce', 'nonce' );

		if ( ! CBLMS_Helpers::is_instructor() ) {
			wp_send_json_error( array( 'message' => __( 'অনুমোদিত নয়।', 'cartvai-lms' ) ), 403 );
		}

		$attempt_id    = absint( $_POST['attempt_id'] ?? 0 );
		$answer_row_id = absint( $_POST['answer_row_id'] ?? 0 );
		$mark_correct  = '1' === sanitize_text_field( wp_unslash( $_POST['mark_correct'] ?? '0' ) );

		$updated = self::review_attempt_answer( $attempt_id, $answer_row_id, $mark_correct );
		if ( empty( $updated ) ) {
			wp_send_json_error( array( 'message' => __( 'তথ্য আপডেট করা যায়নি।', 'cartvai-lms' ) ), 400 );
		}

		wp_send_json_success( $updated );
	}

	/**
	 * Admin POST fallback: Manual mark override.
	 */
	public static function handle_review_attempt_answer(): void {
		$attempt_id    = absint( $_GET['attempt_id'] ?? 0 );
		$answer_row_id = absint( $_GET['answer_row_id'] ?? 0 );
		check_admin_referer( 'cblms_review_ans_' . $answer_row_id );
		if ( ! CBLMS_Helpers::is_instructor() ) {
			wp_die( esc_html__( 'Unauthorized.', 'cartvai-lms' ) );
		}
		$mark_correct = '1' === sanitize_text_field( wp_unslash( $_GET['mark'] ?? '0' ) );
		self::review_attempt_answer( $attempt_id, $answer_row_id, $mark_correct );
		wp_safe_redirect( admin_url( 'admin.php?page=cblms-quiz-attempts&attempt_id=' . $attempt_id ) );
		exit;
	}

	/**
	 * AJAX: Return attempt breakdown for authorized owner or instructor/admin.
	 */
	public static function ajax_get_attempt_details(): void {
		check_ajax_referer( 'cblms_nonce', 'nonce' );

		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => __( 'অনুমোদিত নয়।', 'cartvai-lms' ) ), 401 );
		}

		$attempt_id = absint( $_POST['attempt_id'] ?? 0 );
		$data       = self::get_attempt_details( $attempt_id );
		if ( empty( $data ) ) {
			wp_send_json_error( array( 'message' => __( 'তথ্য পাওয়া যায়নি।', 'cartvai-lms' ) ), 404 );
		}

		$uid = get_current_user_id();
		if ( (int) $data['attempt']->user_id !== $uid && ! CBLMS_Helpers::is_instructor( $uid ) ) {
			wp_send_json_error( array( 'message' => __( 'অ্যাক্সেস নেই।', 'cartvai-lms' ) ), 403 );
		}

		wp_send_json_success( $data );
	}

	/**
	 * AJAX: Grade and save a quiz submission into `cartvai_lms_quiz_attempts`.
	 */
	public static function ajax_submit_quiz(): void {
		check_ajax_referer( 'cblms_nonce', 'nonce' );

		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => __( 'কুইজ দিতে আগে লগইন করুন।', 'cartvai-lms' ) ), 401 );
		}

		$quiz_id   = absint( $_POST['quiz_id'] ?? 0 );
		$course_id = CBLMS_Helpers::get_course_id_for_content( $quiz_id );
		$user_id   = get_current_user_id();

		if ( $quiz_id <= 0 || 'cv_quiz' !== get_post_type( $quiz_id ) || ! CBLMS_Enrollment::is_enrolled( $course_id, $user_id ) ) {
			wp_send_json_error( array( 'message' => __( 'আপনার এই কুইজে অংশগ্রহণের অনুমতি নেই।', 'cartvai-lms' ) ), 403 );
		}

		$options          = self::get_quiz_options( $quiz_id );
		$attempts_allowed = (int) ( $options['attempts_allowed'] ?? 0 );
		if ( $attempts_allowed > 0 && ! CBLMS_Helpers::is_instructor( $user_id ) ) {
			$prev_count = count( self::get_user_attempts( $quiz_id, $user_id ) );
			if ( $prev_count >= $attempts_allowed ) {
				wp_send_json_error( array( 'message' => __( 'আপনি এই কুইজের সর্বোচ্চ চেষ্টা সীমা অতিক্রম করেছেন।', 'cartvai-lms' ) ), 403 );
			}
		}

		$submitted = isset( $_POST['answers'] ) && is_array( $_POST['answers'] ) ? wp_unslash( $_POST['answers'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$questions = self::get_quiz_questions( $quiz_id );

		$total_marks    = 0.0;
		$earned_marks   = 0.0;
		$answered_count = 0;
		$details        = array();

		foreach ( $questions as $item ) {
			$q            = $item['question'];
			$qid          = (int) $q->question_id;
			$q_mark       = max( 1.0, (float) $q->question_mark );
			$total_marks += $q_mark;

			$correct_ids = array();
			foreach ( $item['answers'] as $ans ) {
				if ( (int) $ans->is_correct === 1 ) {
					$correct_ids[] = (int) $ans->answer_id;
				}
			}
			sort( $correct_ids );

			$raw_choice = $submitted[ $qid ] ?? array();
			$chosen_ids = array_values( array_filter( array_unique( array_map( 'absint', (array) $raw_choice ) ) ) );
			sort( $chosen_ids );

			if ( ! empty( $chosen_ids ) ) {
				$answered_count++;
			}

			$is_correct    = ! empty( $correct_ids ) && $chosen_ids === $correct_ids;
			$achieved_mark = $is_correct ? $q_mark : 0.0;
			$earned_marks += $achieved_mark;

			$details[] = array(
				'question_id'   => $qid,
				'correct_ids'   => $correct_ids,
				'chosen_ids'    => $chosen_ids,
				'is_correct'    => $is_correct,
				'question_mark' => $q_mark,
				'achieved_mark' => $achieved_mark,
				'explanation'   => wp_kses_post( (string) ( $q->answer_explanation ?? '' ) ),
			);
		}

		$pct           = $total_marks > 0 ? round( ( $earned_marks / $total_marks ) * 100, 1 ) : 0.0;
		$passing_grade = (float) ( $options['passing_grade'] ?? 80 );
		$passed        = $pct >= $passing_grade;

		global $wpdb;
		$now           = current_time( 'mysql' );
		$now_ts        = current_time( 'timestamp' );
		$raw_started   = absint( $_POST['started_at_ts'] ?? 0 );
		$started_at    = ( $raw_started > 0 && $raw_started <= $now_ts && ( $now_ts - $raw_started ) < DAY_IN_SECONDS )
			? wp_date( 'Y-m-d H:i:s', $raw_started )
			: $now;
		$quiz_time_sec = self::get_quiz_time_seconds( $quiz_id );
		$att_tbl       = CBLMS_Database::table( 'quiz_attempts' );
		$aa_tbl        = CBLMS_Database::table( 'quiz_attempt_answers' );

		$wpdb->insert(
			$att_tbl,
			array(
				'course_id'         => $course_id,
				'quiz_id'           => $quiz_id,
				'user_id'           => $user_id,
				'total_questions'   => count( $questions ),
				'total_answered'    => $answered_count,
				'total_marks'       => $total_marks,
				'earned_marks'      => $earned_marks,
				'passing_grade'     => $passing_grade,
				'quiz_time_seconds' => $quiz_time_sec,
				'result'            => $passed ? 'pass' : 'fail',
				'attempt_ip'        => sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? '' ) ),
				'started_at'        => $started_at,
				'ended_at'          => $now,
			),
			array( '%d', '%d', '%d', '%d', '%d', '%f', '%f', '%f', '%d', '%s', '%s', '%s', '%s' )
		);

		$attempt_id = (int) $wpdb->insert_id;
		if ( $attempt_id > 0 ) {
			foreach ( $details as $d ) {
				$wpdb->insert(
					$aa_tbl,
					array(
						'attempt_id'    => $attempt_id,
						'user_id'       => $user_id,
						'quiz_id'       => $quiz_id,
						'question_id'   => $d['question_id'],
						'given_answer'  => maybe_serialize( $d['chosen_ids'] ),
						'question_mark' => $d['question_mark'],
						'achieved_mark' => $d['achieved_mark'],
						'is_correct'    => $d['is_correct'] ? 1 : 0,
					),
					array( '%d', '%d', '%d', '%d', '%s', '%f', '%f', '%d' )
				);
			}
		}

		wp_send_json_success(
			array(
				'attempt_id'    => $attempt_id,
				'total_marks'   => $total_marks,
				'earned_marks'  => $earned_marks,
				'percentage'    => $pct,
				'passing_grade' => $passing_grade,
				'passed'        => $passed,
				'details'       => $details,
			)
		);
	}
}
