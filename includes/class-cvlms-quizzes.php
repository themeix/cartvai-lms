<?php
/**
 * Quiz engine: questions, grading, attempts, instructor review.
 *
 * @package CartVai_LMS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Quiz service.
 */
class CVLMS_Quizzes {

	const TYPES = array( 'single_choice', 'multiple_choice', 'true_false' );

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_action( 'wp_ajax_cvlms_start_quiz', array( __CLASS__, 'ajax_start_quiz' ) );
		add_action( 'wp_ajax_cvlms_submit_quiz', array( __CLASS__, 'ajax_submit_quiz' ) );
		add_action( 'wp_ajax_cvlms_get_attempt_details', array( __CLASS__, 'ajax_get_attempt_details' ) );
		add_action( 'wp_ajax_cvlms_save_attempt_feedback', array( __CLASS__, 'ajax_save_attempt_feedback' ) );
		add_action( 'wp_ajax_cvlms_review_attempt_answer', array( __CLASS__, 'ajax_review_attempt_answer' ) );
	}

	/**
	 * Translated question type labels.
	 *
	 * @return array<string,string>
	 */
	public static function type_labels(): array {
		return array(
			'single_choice'   => __( 'Single choice', 'cartvai-lms' ),
			'multiple_choice' => __( 'Multiple choice', 'cartvai-lms' ),
			'true_false'      => __( 'True / False', 'cartvai-lms' ),
		);
	}

	/**
	 * Quiz options with defaults.
	 *
	 * @param int $quiz_id Quiz ID.
	 */
	public static function get_quiz_options( int $quiz_id ): array {
		$opts = get_post_meta( $quiz_id, '_cvlms_quiz_options', true );
		$opts = is_array( $opts ) ? $opts : array();
		$opts = wp_parse_args(
			$opts,
			array(
				'attempts_allowed'  => 10,
				'passing_grade'     => 80,
				'time_limit_min'    => 0,
				'reveal_answers'    => 'pass_or_final',
				'shuffle_questions' => 0,
				'shuffle_answers'   => 0,
			)
		);
		// Legacy (Tutor) time limit structure.
		if ( empty( $opts['time_limit_min'] ) && ! empty( $opts['time_limit'] ) && is_array( $opts['time_limit'] ) ) {
			$val  = absint( $opts['time_limit']['time_value'] ?? 0 );
			$mult = array(
				'seconds' => 1 / 60,
				'minutes' => 1,
				'hours'   => 60,
				'days'    => 1440,
				'weeks'   => 10080,
			);
			$unit                   = sanitize_key( (string) ( $opts['time_limit']['time_type'] ?? 'minutes' ) );
			$opts['time_limit_min'] = (int) ceil( $val * ( $mult[ $unit ] ?? 1 ) );
		}
		return $opts;
	}

	/**
	 * Time limit in seconds (0 = none).
	 *
	 * @param int $quiz_id Quiz ID.
	 */
	public static function get_quiz_time_seconds( int $quiz_id ): int {
		return absint( self::get_quiz_options( $quiz_id )['time_limit_min'] ) * MINUTE_IN_SECONDS;
	}

	/**
	 * Questions with ordered answers.
	 *
	 * @param int $quiz_id Quiz ID.
	 * @return array<int, array{question: object, answers: object[]}>
	 */
	public static function get_quiz_questions( int $quiz_id ): array {
		global $wpdb;
		$q_tbl = CVLMS_Install::table_name( 'quiz_questions' );
		$a_tbl = CVLMS_Install::table_name( 'quiz_answers' );

		$questions = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE quiz_id = %d ORDER BY question_order ASC, question_id ASC', $q_tbl, $quiz_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$result    = array();
		foreach ( $questions ?: array() as $q ) {
			// Imported types this plugin cannot grade (short answer, open ended, fill in the blank) are skipped.
			if ( ! in_array( $q->question_type, self::TYPES, true ) ) {
				continue;
			}
			$answers = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE question_id = %d ORDER BY answer_order ASC, answer_id ASC', $a_tbl, $q->question_id ) ) ?: array(); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			if ( count( $answers ) < 2 ) {
				continue;
			}
			$result[] = array(
				'question' => $q,
				'answers'  => $answers,
			);
		}
		return $result;
	}

	/**
	 * Number of stored questions that cannot be shown (unsupported imported types).
	 *
	 * @param int $quiz_id Quiz ID.
	 */
	public static function count_unsupported( int $quiz_id ): int {
		global $wpdb;
		$tbl   = CVLMS_Install::table_name( 'quiz_questions' );
		$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE quiz_id = %d', $tbl, $quiz_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return max( 0, $total - count( self::get_quiz_questions( $quiz_id ) ) );
	}

	/**
	 * Number of questions in a quiz.
	 *
	 * @param int $quiz_id Quiz ID.
	 */
	public static function count_questions( int $quiz_id ): int {
		return count( self::get_quiz_questions( $quiz_id ) );
	}

	/**
	 * Count a user's attempts on a quiz.
	 *
	 * @param int $quiz_id Quiz ID.
	 * @param int $user_id User ID.
	 */
	public static function count_user_attempts( int $quiz_id, int $user_id ): int {
		global $wpdb;
		$tbl = CVLMS_Install::table_name( 'quiz_attempts' );
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE quiz_id = %d AND user_id = %d', $tbl, $quiz_id, $user_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Whether the user ever passed a quiz.
	 *
	 * @param int $quiz_id Quiz ID.
	 * @param int $user_id User ID.
	 */
	public static function has_passed( int $quiz_id, int $user_id ): bool {
		global $wpdb;
		$tbl = CVLMS_Install::table_name( 'quiz_attempts' );
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT attempt_id FROM %i WHERE quiz_id = %d AND user_id = %d AND result = 'pass' LIMIT 1", $tbl, $quiz_id, $user_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Remaining attempts (null = unlimited).
	 *
	 * @param int $quiz_id Quiz ID.
	 * @param int $user_id User ID.
	 */
	public static function remaining_attempts( int $quiz_id, int $user_id ): ?int {
		$allowed = absint( self::get_quiz_options( $quiz_id )['attempts_allowed'] );
		if ( 0 === $allowed ) {
			return null;
		}
		return max( 0, $allowed - self::count_user_attempts( $quiz_id, $user_id ) );
	}

	/**
	 * Whether correct answers may be shown to a student for this quiz.
	 *
	 * @param int $quiz_id Quiz ID.
	 * @param int $user_id User ID.
	 */
	public static function can_reveal_answers( int $quiz_id, int $user_id ): bool {
		$course_id = CVLMS_Helpers::get_course_id_for_content( $quiz_id );
		if ( CVLMS_Permissions::can_manage_course( $course_id, $user_id ) ) {
			return true;
		}
		$policy = (string) self::get_quiz_options( $quiz_id )['reveal_answers'];
		if ( 'always' === $policy ) {
			return true;
		}
		if ( 'never' === $policy ) {
			return false;
		}
		return self::has_passed( $quiz_id, $user_id ) || 0 === self::remaining_attempts( $quiz_id, $user_id );
	}

	/**
	 * Start (or keep) the server-side timer for a quiz.
	 *
	 * @param int $quiz_id Quiz ID.
	 * @param int $user_id User ID.
	 * @return int Start timestamp.
	 */
	public static function start_timer( int $quiz_id, int $user_id ): int {
		$key     = '_cvlms_quiz_start_' . $quiz_id;
		$started = (int) get_user_meta( $user_id, $key, true );
		$limit   = self::get_quiz_time_seconds( $quiz_id );
		$expired = $limit > 0 ? ( time() - $started ) > ( $limit + 60 ) : ( time() - $started ) > DAY_IN_SECONDS;
		// Keep a running timer across reloads; restart abandoned ones.
		if ( $started <= 0 || $expired ) {
			$started = time();
			update_user_meta( $user_id, $key, $started );
		}
		return $started;
	}

	/**
	 * Questions for a student (no correct flags), optionally shuffled.
	 *
	 * @param int $quiz_id Quiz ID.
	 */
	public static function student_questions( int $quiz_id ): array {
		$opts = self::get_quiz_options( $quiz_id );
		$out  = array();
		foreach ( self::get_quiz_questions( $quiz_id ) as $entry ) {
			$q       = $entry['question'];
			$answers = array_map(
				static function ( $a ) {
					return array(
						'id'    => (int) $a->answer_id,
						'title' => (string) $a->answer_title,
					);
				},
				$entry['answers']
			);
			if ( ! empty( $opts['shuffle_answers'] ) && 'true_false' !== $q->question_type ) {
				shuffle( $answers );
			}
			$out[] = array(
				'id'          => (int) $q->question_id,
				'title'       => (string) $q->question_title,
				'description' => wp_kses_post( (string) ( $q->question_description ?? '' ) ),
				'type'        => in_array( $q->question_type, self::TYPES, true ) ? $q->question_type : 'single_choice',
				'mark'        => (float) $q->question_mark,
				'answers'     => $answers,
			);
		}
		if ( ! empty( $opts['shuffle_questions'] ) ) {
			shuffle( $out );
		}
		return $out;
	}

	/**
	 * AJAX: start (or resume) a quiz; questions are only delivered once the timer runs.
	 */
	public static function ajax_start_quiz(): void {
		check_ajax_referer( 'cvlms_front', 'nonce' );
		$user_id   = get_current_user_id();
		$quiz_id   = absint( $_POST['quiz_id'] ?? 0 );
		$course_id = CVLMS_Helpers::get_course_id_for_content( $quiz_id );
		if ( ! $user_id || 'cvlms_quiz' !== get_post_type( $quiz_id ) || ! CVLMS_Enrollment::is_enrolled( $course_id, $user_id ) || ! CVLMS_Progress::can_view_item( $quiz_id, $user_id ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to take this quiz.', 'cartvai-lms' ) ), 403 );
		}
		$remaining = self::remaining_attempts( $quiz_id, $user_id );
		if ( null !== $remaining && 0 === $remaining && ! CVLMS_Permissions::can_manage_course( $course_id, $user_id ) ) {
			wp_send_json_error( array( 'message' => __( 'You have used all attempts for this quiz.', 'cartvai-lms' ) ), 403 );
		}
		$started = self::start_timer( $quiz_id, $user_id );
		$limit   = self::get_quiz_time_seconds( $quiz_id );
		wp_send_json_success(
			array(
				'questions'      => self::student_questions( $quiz_id ),
				'time_limit'     => $limit,
				'time_remaining' => $limit > 0 ? max( 0, $limit - ( time() - $started ) ) : 0,
			)
		);
	}

	/**
	 * Attempts list with filters and pagination.
	 *
	 * @param array $args course_id, course_ids (int[]|null), quiz_id, user_id, result, search, per_page, paged.
	 * @return array{rows: array, total: int}
	 */
	public static function query_attempts( array $args = array() ): array {
		global $wpdb;
		$att_tbl = CVLMS_Install::table_name( 'quiz_attempts' );
		$args    = wp_parse_args(
			$args,
			array(
				'course_id'  => 0,
				'course_ids' => null,
				'quiz_id'    => 0,
				'user_id'    => 0,
				'result'     => '',
				'search'     => '',
				'per_page'   => 20,
				'paged'      => 1,
			)
		);

		$scope_ids = CVLMS_Helpers::id_list( (array) $args['course_ids'] );
		$sa        = array_merge( array( null === $args['course_ids'] ? 1 : 0 ), $scope_ids );
		$course_id = absint( $args['course_id'] );
		$quiz_id   = absint( $args['quiz_id'] );
		$user_id   = absint( $args['user_id'] );
		$result    = in_array( $args['result'], array( 'pass', 'fail' ), true ) ? (string) $args['result'] : '';
		$search    = trim( (string) $args['search'] );
		$like      = '%' . $wpdb->esc_like( $search ) . '%';
		$per_page  = max( 1, absint( $args['per_page'] ) );
		$offset    = ( max( 1, absint( $args['paged'] ) ) - 1 ) * $per_page;
		// Every filter is always present; a 0 / empty value switches it off.
		$values = array_merge(
			array( $att_tbl, $wpdb->users, $wpdb->posts, $wpdb->posts ),
			$sa,
			array( $course_id, $course_id, $quiz_id, $quiz_id, $user_id, $user_id, $result, $result, $search, $like, $like, $like, $like )
		);

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- The IN() list gets one %d per ID (array_fill); the IDs are passed as an array, which the sniff cannot count.
		$total = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i a
				 LEFT JOIN %i u ON u.ID = a.user_id LEFT JOIN %i q ON q.ID = a.quiz_id LEFT JOIN %i c ON c.ID = a.course_id
				 WHERE ( %d = 1 OR a.course_id IN (" . implode( ', ', array_fill( 0, count( $scope_ids ), '%d' ) ) . ") )
				 AND ( %d = 0 OR a.course_id = %d ) AND ( %d = 0 OR a.quiz_id = %d ) AND ( %d = 0 OR a.user_id = %d )
				 AND ( %s = '' OR a.result = %s )
				 AND ( %s = '' OR u.user_email LIKE %s OR u.user_login LIKE %s OR u.display_name LIKE %s OR q.post_title LIKE %s )",
				$values
			)
		);
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT a.*, u.display_name, u.user_email, q.post_title AS quiz_title, c.post_title AS course_title,
					(SELECT COUNT(*) FROM %i a2 WHERE a2.quiz_id = a.quiz_id AND a2.user_id = a.user_id) AS student_attempt_count
				 FROM %i a
				 LEFT JOIN %i u ON u.ID = a.user_id LEFT JOIN %i q ON q.ID = a.quiz_id LEFT JOIN %i c ON c.ID = a.course_id
				 WHERE ( %d = 1 OR a.course_id IN (" . implode( ', ', array_fill( 0, count( $scope_ids ), '%d' ) ) . ") )
				 AND ( %d = 0 OR a.course_id = %d ) AND ( %d = 0 OR a.quiz_id = %d ) AND ( %d = 0 OR a.user_id = %d )
				 AND ( %s = '' OR a.result = %s )
				 AND ( %s = '' OR u.user_email LIKE %s OR u.user_login LIKE %s OR u.display_name LIKE %s OR q.post_title LIKE %s )
				 ORDER BY a.attempt_id DESC LIMIT %d OFFSET %d",
				array_merge( array( $att_tbl ), $values, array( $per_page, $offset ) )
			)
		);
		// phpcs:enable

		return array(
			'rows'  => $rows ?: array(),
			'total' => $total,
		);
	}

	/**
	 * Get one attempt row.
	 *
	 * @param int $attempt_id Attempt ID.
	 */
	public static function get_attempt( int $attempt_id ): ?object {
		global $wpdb;
		$tbl = CVLMS_Install::table_name( 'quiz_attempts' );
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE attempt_id = %d', $tbl, $attempt_id ) ) ?: null; // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Decode a stored answer (JSON, legacy serialized int list, or scalar).
	 *
	 * @param mixed $raw Stored value.
	 * @return int[]|string
	 */
	private static function decode_given_answer( $raw ) {
		$raw = (string) $raw;
		if ( '' === $raw ) {
			return array();
		}
		$json = json_decode( $raw, true );
		if ( is_array( $json ) ) {
			return array_map( 'absint', $json );
		}
		if ( is_serialized( $raw ) ) {
			// Only integer lists are expected; refuse objects.
			$val = @unserialize( $raw, array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize
			return is_array( $val ) ? array_map( 'absint', $val ) : array( absint( $val ) );
		}
		return is_numeric( $raw ) ? array( absint( $raw ) ) : wp_strip_all_tags( $raw );
	}

	/**
	 * Full attempt breakdown.
	 *
	 * @param int  $attempt_id Attempt ID.
	 * @param bool $reveal     Include correct answers.
	 */
	public static function get_attempt_details( int $attempt_id, bool $reveal = true ): array {
		global $wpdb;
		$aa_tbl  = CVLMS_Install::table_name( 'quiz_attempt_answers' );
		$q_tbl   = CVLMS_Install::table_name( 'quiz_questions' );
		$a_tbl   = CVLMS_Install::table_name( 'quiz_answers' );
		$attempt = self::get_attempt( $attempt_id );
		if ( ! $attempt ) {
			return array();
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT aa.*, q.question_title, q.question_type, q.answer_explanation
				 FROM %i aa LEFT JOIN %i q ON q.question_id = aa.question_id
				 WHERE aa.attempt_id = %d ORDER BY aa.id ASC',
				$aa_tbl,
				$q_tbl,
				$attempt_id
			)
		);
		// phpcs:enable

		$items   = array();
		$correct = 0;
		foreach ( $rows ?: array() as $r ) {
			$given   = self::decode_given_answer( $r->given_answer );
			$answers = $wpdb->get_results( $wpdb->prepare( 'SELECT answer_id, answer_title, is_correct FROM %i WHERE question_id = %d ORDER BY answer_order ASC', $a_tbl, $r->question_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

			$chosen_labels  = array();
			$correct_labels = array();
			foreach ( $answers ?: array() as $ans ) {
				if ( is_array( $given ) && in_array( (int) $ans->answer_id, $given, true ) ) {
					$chosen_labels[] = (string) $ans->answer_title;
				}
				if ( 1 === (int) $ans->is_correct ) {
					$correct_labels[] = (string) $ans->answer_title;
				}
			}
			$is_ok = 1 === (int) $r->is_correct;
			$correct += $is_ok ? 1 : 0;

			$items[] = array(
				'answer_row_id'  => (int) $r->id,
				'question_id'    => (int) $r->question_id,
				'question_type'  => (string) ( $r->question_type ?: 'single_choice' ),
				'question_title' => (string) ( $r->question_title ?? '' ),
				'chosen'         => implode( ', ', $chosen_labels ) ?: ( is_string( $given ) && '' !== $given ? $given : '—' ),
				'correct'        => $reveal ? ( implode( ', ', $correct_labels ) ?: '—' ) : '',
				'explanation'    => $reveal ? wp_strip_all_tags( (string) ( $r->answer_explanation ?? '' ) ) : '',
				'is_correct'     => $reveal ? $is_ok : null,
				'achieved_mark'  => (float) $r->achieved_mark,
				'question_mark'  => (float) $r->question_mark,
			);
		}

		$course_id   = (int) $attempt->course_id > 0 ? (int) $attempt->course_id : CVLMS_Helpers::get_course_id_for_content( (int) $attempt->quiz_id );
		$user        = get_userdata( (int) $attempt->user_id );
		$student     = CVLMS_Helpers::user_name( (int) $attempt->user_id );
		$quiz_sec    = (int) $attempt->quiz_time_seconds ?: self::get_quiz_time_seconds( (int) $attempt->quiz_id );
		$start       = strtotime( (string) $attempt->started_at );
		$end         = strtotime( (string) $attempt->ended_at );
		$attempt_sec = ( $start && $end && $end >= $start ) ? $end - $start : 0;
		$total_marks = (float) $attempt->total_marks;
		$earned      = (float) $attempt->earned_marks;
		$pass_grade  = (float) $attempt->passing_grade;

		return array(
			'attempt' => $attempt,
			'summary' => array(
				'attempt_id'             => (int) $attempt->attempt_id,
				'course_id'              => $course_id,
				'course_title'           => $course_id ? get_the_title( $course_id ) : '',
				'quiz_id'                => (int) $attempt->quiz_id,
				'quiz_title'             => get_the_title( (int) $attempt->quiz_id ),
				'user_id'                => (int) $attempt->user_id,
				'student_name'           => $student,
				'student_email'          => $user ? (string) $user->user_email : '',
				'student_initials'       => mb_strtoupper( mb_substr( $student, 0, 1 ) ),
				'student_attempt_count'  => self::count_user_attempts( (int) $attempt->quiz_id, (int) $attempt->user_id ),
				'date_formatted'         => CVLMS_Helpers::date( (string) $attempt->ended_at, true ),
				'total_questions'        => max( (int) $attempt->total_questions, count( $items ) ),
				'quiz_time_formatted'    => $quiz_sec > 0 ? CVLMS_Helpers::format_duration( $quiz_sec ) : __( 'No limit', 'cartvai-lms' ),
				'attempt_time_formatted' => CVLMS_Helpers::format_duration( $attempt_sec ),
				'total_marks'            => number_format_i18n( $total_marks, 2 ),
				'earned_marks'           => number_format_i18n( $earned, 2 ),
				'passing_grade'          => round( $pass_grade, 1 ),
				'pass_marks'             => number_format_i18n( $total_marks > 0 ? ( $total_marks * $pass_grade ) / 100 : 0, 2 ),
				'percentage'             => $total_marks > 0 ? round( ( $earned / $total_marks ) * 100, 1 ) : 0,
				'correct_count'          => $reveal ? $correct : null,
				'incorrect_count'        => $reveal ? count( $items ) - $correct : null,
				'result'                 => (string) $attempt->result,
				'instructor_feedback'    => wp_strip_all_tags( (string) ( $attempt->instructor_feedback ?? '' ) ),
				'is_manually_reviewed'   => ! empty( $attempt->is_manually_reviewed ),
				'can_review'             => CVLMS_Permissions::can_manage_course( $course_id ),
				'revealed'               => $reveal,
			),
			'items'   => $items,
		);
	}

	/**
	 * Save instructor feedback.
	 *
	 * @param int    $attempt_id Attempt ID.
	 * @param string $feedback   Feedback (plain text).
	 */
	public static function save_attempt_feedback( int $attempt_id, string $feedback ): bool {
		global $wpdb;
		if ( $attempt_id <= 0 ) {
			return false;
		}
		$res = $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			CVLMS_Install::table_name( 'quiz_attempts' ),
			array(
				'instructor_feedback'  => sanitize_textarea_field( $feedback ),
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
	 * Override one answer's correctness and recalculate the attempt.
	 *
	 * @param int  $attempt_id    Attempt ID.
	 * @param int  $answer_row_id Answer row ID.
	 * @param bool $mark_correct  New state.
	 */
	public static function review_attempt_answer( int $attempt_id, int $answer_row_id, bool $mark_correct ): array {
		global $wpdb;
		$att_tbl = CVLMS_Install::table_name( 'quiz_attempts' );
		$aa_tbl  = CVLMS_Install::table_name( 'quiz_attempt_answers' );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d AND attempt_id = %d', $aa_tbl, $answer_row_id, $attempt_id ) );
		if ( ! $row ) {
			return array();
		}
		$wpdb->update(
			$aa_tbl,
			array(
				'is_correct'    => $mark_correct ? 1 : 0,
				'achieved_mark' => $mark_correct ? (float) $row->question_mark : 0.0,
			),
			array( 'id' => $answer_row_id ),
			array( '%d', '%f' ),
			array( '%d' )
		);
		$attempt = self::get_attempt( $attempt_id );
		$earned  = (float) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(SUM(achieved_mark), 0) FROM %i WHERE attempt_id = %d', $aa_tbl, $attempt_id ) );
		// phpcs:enable
		$total  = $attempt ? (float) $attempt->total_marks : 0.0;
		$pass_g = $attempt ? (float) $attempt->passing_grade : 80.0;
		$pct    = $total > 0 ? round( ( $earned / $total ) * 100, 1 ) : 0.0;
		$result = $pct >= $pass_g ? 'pass' : 'fail';

		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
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

		if ( $attempt && 'pass' === $result ) {
			CVLMS_Progress::mark_complete( (int) $attempt->quiz_id, (int) $attempt->user_id, true );
		}

		return self::get_attempt_details( $attempt_id );
	}

	/**
	 * Delete an attempt and its answers.
	 *
	 * @param int $attempt_id Attempt ID.
	 */
	public static function delete_attempt( int $attempt_id ): void {
		global $wpdb;
		$wpdb->delete( CVLMS_Install::table_name( 'quiz_attempt_answers' ), array( 'attempt_id' => $attempt_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete( CVLMS_Install::table_name( 'quiz_attempts' ), array( 'attempt_id' => $attempt_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Course ID of an attempt.
	 *
	 * @param object $attempt Attempt row.
	 */
	private static function attempt_course_id( object $attempt ): int {
		return (int) $attempt->course_id > 0 ? (int) $attempt->course_id : CVLMS_Helpers::get_course_id_for_content( (int) $attempt->quiz_id );
	}

	/**
	 * AJAX: save instructor feedback (course owner or manager only).
	 */
	public static function ajax_save_attempt_feedback(): void {
		check_ajax_referer( 'cvlms_front', 'nonce' );
		$attempt = self::get_attempt( absint( $_POST['attempt_id'] ?? 0 ) );
		if ( ! $attempt || ! CVLMS_Permissions::can_manage_course( self::attempt_course_id( $attempt ) ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'cartvai-lms' ) ), 403 );
		}
		$feedback = isset( $_POST['feedback'] ) ? sanitize_textarea_field( wp_unslash( $_POST['feedback'] ) ) : '';
		self::save_attempt_feedback( (int) $attempt->attempt_id, $feedback );
		wp_send_json_success( array( 'feedback' => $feedback ) );
	}

	/**
	 * AJAX: manual correct/incorrect override (course owner or manager only).
	 */
	public static function ajax_review_attempt_answer(): void {
		check_ajax_referer( 'cvlms_front', 'nonce' );
		$attempt = self::get_attempt( absint( $_POST['attempt_id'] ?? 0 ) );
		if ( ! $attempt || ! CVLMS_Permissions::can_manage_course( self::attempt_course_id( $attempt ) ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'cartvai-lms' ) ), 403 );
		}
		$data = self::review_attempt_answer( (int) $attempt->attempt_id, absint( $_POST['answer_row_id'] ?? 0 ), ! empty( $_POST['mark_correct'] ) );
		if ( empty( $data ) ) {
			wp_send_json_error( array( 'message' => __( 'Could not update the answer.', 'cartvai-lms' ) ), 400 );
		}
		wp_send_json_success( $data );
	}

	/**
	 * AJAX: attempt breakdown for its owner or the course instructor.
	 */
	public static function ajax_get_attempt_details(): void {
		check_ajax_referer( 'cvlms_front', 'nonce' );
		$uid     = get_current_user_id();
		$attempt = self::get_attempt( absint( $_POST['attempt_id'] ?? 0 ) );
		if ( ! $uid || ! $attempt ) {
			wp_send_json_error( array( 'message' => __( 'Attempt not found.', 'cartvai-lms' ) ), 404 );
		}
		$is_staff = CVLMS_Permissions::can_manage_course( self::attempt_course_id( $attempt ), $uid );
		if ( (int) $attempt->user_id !== $uid && ! $is_staff ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to view this attempt.', 'cartvai-lms' ) ), 403 );
		}
		$reveal = $is_staff || self::can_reveal_answers( (int) $attempt->quiz_id, $uid );
		$data   = self::get_attempt_details( (int) $attempt->attempt_id, $reveal );
		unset( $data['attempt'] );
		wp_send_json_success( $data );
	}

	/**
	 * AJAX: grade and store a submission.
	 */
	public static function ajax_submit_quiz(): void {
		check_ajax_referer( 'cvlms_front', 'nonce' );
		$user_id = get_current_user_id();
		if ( ! $user_id ) {
			wp_send_json_error( array( 'message' => __( 'Please log in to take this quiz.', 'cartvai-lms' ) ), 401 );
		}

		$quiz_id   = absint( $_POST['quiz_id'] ?? 0 );
		$course_id = CVLMS_Helpers::get_course_id_for_content( $quiz_id );
		if ( 'cvlms_quiz' !== get_post_type( $quiz_id ) || ! CVLMS_Enrollment::is_enrolled( $course_id, $user_id ) || ! CVLMS_Progress::can_view_item( $quiz_id, $user_id ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to take this quiz.', 'cartvai-lms' ) ), 403 );
		}

		$options   = self::get_quiz_options( $quiz_id );
		$remaining = self::remaining_attempts( $quiz_id, $user_id );
		if ( null !== $remaining && 0 === $remaining && ! CVLMS_Permissions::can_manage_course( $course_id, $user_id ) ) {
			wp_send_json_error( array( 'message' => __( 'You have used all attempts for this quiz.', 'cartvai-lms' ) ), 403 );
		}

		// Server-side timer.
		$limit     = self::get_quiz_time_seconds( $quiz_id );
		$start_key = '_cvlms_quiz_start_' . $quiz_id;
		$started   = (int) get_user_meta( $user_id, $start_key, true );
		$started   = $started > 0 ? $started : time();
		$timed_out = $limit > 0 && ( time() - $started ) > ( $limit + 60 );
		delete_user_meta( $user_id, $start_key );

		$submitted = isset( $_POST['answers'] ) && is_array( $_POST['answers'] ) ? map_deep( wp_unslash( $_POST['answers'] ), 'absint' ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$questions = self::get_quiz_questions( $quiz_id );

		$total_marks = 0.0;
		$earned      = 0.0;
		$answered    = 0;
		$details     = array();

		foreach ( $questions as $entry ) {
			$q      = $entry['question'];
			$qid    = (int) $q->question_id;
			$q_mark = max( 0.5, (float) $q->question_mark );
			$total_marks += $q_mark;

			$correct_ids = array();
			$valid_ids   = array();
			foreach ( $entry['answers'] as $ans ) {
				$valid_ids[] = (int) $ans->answer_id;
				if ( 1 === (int) $ans->is_correct ) {
					$correct_ids[] = (int) $ans->answer_id;
				}
			}
			sort( $correct_ids );

			$chosen = array_values( array_intersect( array_unique( array_map( 'absint', (array) ( $submitted[ $qid ] ?? array() ) ) ), $valid_ids ) );
			sort( $chosen );
			if ( 'multiple_choice' !== $q->question_type ) {
				$chosen = array_slice( $chosen, 0, 1 );
			}
			if ( ! empty( $chosen ) ) {
				++$answered;
			}

			$is_correct = ! $timed_out && ! empty( $correct_ids ) && $chosen === $correct_ids;
			$mark       = $is_correct ? $q_mark : 0.0;
			$earned    += $mark;

			$details[] = array(
				'question_id'   => $qid,
				'correct_ids'   => $correct_ids,
				'chosen_ids'    => $chosen,
				'is_correct'    => $is_correct,
				'question_mark' => $q_mark,
				'achieved_mark' => $mark,
				'explanation'   => wp_strip_all_tags( (string) ( $q->answer_explanation ?? '' ) ),
			);
		}

		$pct           = $total_marks > 0 ? round( ( $earned / $total_marks ) * 100, 1 ) : 0.0;
		$passing_grade = (float) $options['passing_grade'];
		$passed        = ! $timed_out && $pct >= $passing_grade;

		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			CVLMS_Install::table_name( 'quiz_attempts' ),
			array(
				'course_id'         => $course_id,
				'quiz_id'           => $quiz_id,
				'user_id'           => $user_id,
				'total_questions'   => count( $questions ),
				'total_answered'    => $answered,
				'total_marks'       => $total_marks,
				'earned_marks'      => $earned,
				'passing_grade'     => $passing_grade,
				'quiz_time_seconds' => $limit,
				'result'            => $passed ? 'pass' : 'fail',
				'attempt_ip'        => self::client_ip(),
				'started_at'        => wp_date( 'Y-m-d H:i:s', $started ),
				'ended_at'          => current_time( 'mysql' ),
			),
			array( '%d', '%d', '%d', '%d', '%d', '%f', '%f', '%f', '%d', '%s', '%s', '%s', '%s' )
		);
		$attempt_id = (int) $wpdb->insert_id;

		foreach ( $details as $d ) {
			$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				CVLMS_Install::table_name( 'quiz_attempt_answers' ),
				array(
					'attempt_id'    => $attempt_id,
					'user_id'       => $user_id,
					'quiz_id'       => $quiz_id,
					'question_id'   => $d['question_id'],
					'given_answer'  => wp_json_encode( $d['chosen_ids'] ),
					'question_mark' => $d['question_mark'],
					'achieved_mark' => $d['achieved_mark'],
					'is_correct'    => $d['is_correct'] ? 1 : 0,
				),
				array( '%d', '%d', '%d', '%d', '%s', '%f', '%f', '%d' )
			);
		}

		if ( $passed || ! CVLMS_Settings::get( 'require_quizzes_pass' ) ) {
			CVLMS_Progress::mark_complete( $quiz_id, $user_id, true );
		}
		do_action( 'cvlms_quiz_submitted', $user_id, $quiz_id, $attempt_id, $passed );

		$reveal = self::can_reveal_answers( $quiz_id, $user_id );
		if ( ! $reveal ) {
			$details = array();
		}
		$nav = CVLMS_Helpers::get_prev_next_items( $course_id, $quiz_id );

		wp_send_json_success(
			array(
				'attempt_id'         => $attempt_id,
				'total_marks'        => $total_marks,
				'earned_marks'       => $earned,
				'percentage'         => $pct,
				'passing_grade'      => $passing_grade,
				'passed'             => $passed,
				'timed_out'          => $timed_out,
				'revealed'           => $reveal,
				'details'            => $details,
				'remaining_attempts' => self::remaining_attempts( $quiz_id, $user_id ),
				'progress'           => CVLMS_Progress::get_course_progress( $course_id, $user_id ),
				'next_url'           => $nav['next'] ? get_permalink( $nav['next']->ID ) : '',
				'cert_url'           => CVLMS_Certificates::get_view_url_for( $user_id, $course_id ),
			)
		);
	}

	/**
	 * Client IP (stored for audit; erased by the privacy eraser).
	 */
	private static function client_ip(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
	}

	/* ---------------------------------------------------------------------
	 * Question editor (used by admin AJAX; callers verify edit permissions).
	 * ------------------------------------------------------------------- */

	/**
	 * Questions payload for the editor.
	 *
	 * @param int $quiz_id Quiz ID.
	 */
	public static function editor_payload( int $quiz_id ): array {
		$out = array();
		foreach ( self::get_quiz_questions( $quiz_id ) as $entry ) {
			$q     = $entry['question'];
			$out[] = array(
				'id'          => (int) $q->question_id,
				'title'       => (string) $q->question_title,
				'description' => (string) ( $q->question_description ?? '' ),
				'explanation' => (string) ( $q->answer_explanation ?? '' ),
				'type'        => in_array( $q->question_type, self::TYPES, true ) ? $q->question_type : 'single_choice',
				'mark'        => (float) $q->question_mark,
				'answers'     => array_map(
					static function ( $a ) {
						return array(
							'id'      => (int) $a->answer_id,
							'title'   => (string) $a->answer_title,
							'correct' => 1 === (int) $a->is_correct,
						);
					},
					$entry['answers']
				),
			);
		}
		return $out;
	}

	/**
	 * Whether a question belongs to a quiz.
	 *
	 * @param int $question_id Question ID.
	 * @param int $quiz_id     Quiz ID.
	 */
	public static function question_belongs( int $question_id, int $quiz_id ): bool {
		global $wpdb;
		$tbl = CVLMS_Install::table_name( 'quiz_questions' );
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT quiz_id FROM %i WHERE question_id = %d', $tbl, $question_id ) ) === $quiz_id; // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Create or update a question with its answers.
	 *
	 * @param int   $quiz_id Quiz ID.
	 * @param array $data    id, title, description, explanation, type, mark, answers[{title, correct}].
	 * @return int|WP_Error Question ID.
	 */
	public static function save_question( int $quiz_id, array $data ) {
		global $wpdb;
		$q_tbl = CVLMS_Install::table_name( 'quiz_questions' );
		$a_tbl = CVLMS_Install::table_name( 'quiz_answers' );

		$qid   = absint( $data['id'] ?? 0 );
		$title = sanitize_text_field( (string) ( $data['title'] ?? '' ) );
		$type  = in_array( $data['type'] ?? '', self::TYPES, true ) ? $data['type'] : 'single_choice';
		$mark  = max( 0.5, round( (float) ( $data['mark'] ?? 1 ), 2 ) );

		$answers = array();
		foreach ( (array) ( $data['answers'] ?? array() ) as $ans ) {
			$atitle = sanitize_text_field( (string) ( $ans['title'] ?? '' ) );
			if ( '' !== $atitle ) {
				$answers[] = array(
					'title'   => $atitle,
					'correct' => ! empty( $ans['correct'] ) && 'false' !== $ans['correct'],
				);
			}
		}
		if ( 'true_false' === $type && empty( $answers ) ) {
			$answers = array(
				array(
					'title'   => __( 'True', 'cartvai-lms' ),
					'correct' => true,
				),
				array(
					'title'   => __( 'False', 'cartvai-lms' ),
					'correct' => false,
				),
			);
		}

		if ( '' === $title ) {
			return new WP_Error( 'cvlms_question', __( 'Question text is required.', 'cartvai-lms' ) );
		}
		if ( count( $answers ) < 2 ) {
			return new WP_Error( 'cvlms_question', __( 'Add at least two answers.', 'cartvai-lms' ) );
		}
		$correct_count = count( array_filter( wp_list_pluck( $answers, 'correct' ) ) );
		if ( 0 === $correct_count ) {
			return new WP_Error( 'cvlms_question', __( 'Mark at least one answer as correct.', 'cartvai-lms' ) );
		}
		if ( 'multiple_choice' !== $type && $correct_count > 1 ) {
			return new WP_Error( 'cvlms_question', __( 'Single choice questions can only have one correct answer.', 'cartvai-lms' ) );
		}

		$row = array(
			'quiz_id'              => $quiz_id,
			'question_title'       => $title,
			'question_description' => wp_kses_post( (string) ( $data['description'] ?? '' ) ),
			'answer_explanation'   => sanitize_textarea_field( (string) ( $data['explanation'] ?? '' ) ),
			'question_type'        => $type,
			'question_mark'        => $mark,
		);
		$fmt = array( '%d', '%s', '%s', '%s', '%s', '%f' );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		if ( $qid > 0 ) {
			if ( ! self::question_belongs( $qid, $quiz_id ) ) {
				return new WP_Error( 'cvlms_question', __( 'Question not found in this quiz.', 'cartvai-lms' ) );
			}
			$wpdb->update( $q_tbl, $row, array( 'question_id' => $qid ), $fmt, array( '%d' ) );
			$wpdb->delete( $a_tbl, array( 'question_id' => $qid ), array( '%d' ) );
		} else {
			$row['question_order'] = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(MAX(question_order), 0) + 1 FROM %i WHERE quiz_id = %d', $q_tbl, $quiz_id ) );
			$fmt[]                 = '%d';
			$wpdb->insert( $q_tbl, $row, $fmt );
			$qid = (int) $wpdb->insert_id;
		}
		// phpcs:enable

		foreach ( $answers as $i => $ans ) {
			$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$a_tbl,
				array(
					'question_id'  => $qid,
					'answer_title' => $ans['title'],
					'is_correct'   => $ans['correct'] ? 1 : 0,
					'answer_order' => $i + 1,
				),
				array( '%d', '%s', '%d', '%d' )
			);
		}
		return $qid;
	}

	/**
	 * Delete a question.
	 *
	 * @param int $quiz_id     Quiz ID.
	 * @param int $question_id Question ID.
	 */
	public static function delete_question( int $quiz_id, int $question_id ): bool {
		if ( ! self::question_belongs( $question_id, $quiz_id ) ) {
			return false;
		}
		global $wpdb;
		$wpdb->delete( CVLMS_Install::table_name( 'quiz_answers' ), array( 'question_id' => $question_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete( CVLMS_Install::table_name( 'quiz_questions' ), array( 'question_id' => $question_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return true;
	}

	/**
	 * Persist question order.
	 *
	 * @param int   $quiz_id Quiz ID.
	 * @param int[] $ids     Ordered question IDs.
	 */
	public static function reorder_questions( int $quiz_id, array $ids ): void {
		global $wpdb;
		foreach ( array_values( $ids ) as $i => $qid ) {
			$wpdb->update( CVLMS_Install::table_name( 'quiz_questions' ), array( 'question_order' => $i + 1 ), array( 'question_id' => absint( $qid ), 'quiz_id' => $quiz_id ), array( '%d' ), array( '%d', '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
	}
}
