<?php
/**
 * One-click, idempotent importer from Tutor LMS (and FV Player videos).
 *
 * @package CartVai_LMS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tutor LMS migrator.
 */
class CVLMS_Migrator {

	/**
	 * Whether legacy Tutor data exists.
	 */
	public static function has_legacy_data(): bool {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT ID FROM %i WHERE post_type IN (%s, %s, %s, %s, %s) LIMIT 1', $wpdb->posts, 'courses', 'lesson', 'tutor_quiz', 'topics', 'tutor_enrolled' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Whether a table exists.
	 *
	 * @param string $table Table name.
	 */
	private static function table_exists( string $table ): bool {
		global $wpdb;
		return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) === $table; // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Row count of a table.
	 *
	 * @param string $table Table name.
	 */
	private static function count( string $table ): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Run the migration.
	 *
	 * @return array<string,int> Migrated record counts.
	 */
	public static function run(): array {
		global $wpdb;
		CVLMS_Install::create_tables();

		$stats = array_fill_keys( array( 'courses', 'topics', 'lessons', 'quizzes', 'enrollments', 'videos', 'questions', 'answers', 'attempts', 'certificates', 'ratings', 'qa', 'progress' ), 0 );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery
		// 1. Post types (IDs, permalinks, thumbnails and hierarchy are preserved).
		$pt_map = array(
			'courses'        => array( 'cvlms_course', 'courses' ),
			'topics'         => array( 'cvlms_topic', 'topics' ),
			'lesson'         => array( 'cvlms_lesson', 'lessons' ),
			'tutor_quiz'     => array( 'cvlms_quiz', 'quizzes' ),
			'tutor_enrolled' => array( 'cvlms_enrollment', 'enrollments' ),
		);
		foreach ( $pt_map as $old => $map ) {
			$updated = $wpdb->update( $wpdb->posts, array( 'post_type' => $map[0] ), array( 'post_type' => $old ), array( '%s' ), array( '%s' ) );
			$stats[ $map[1] ] = (int) $updated;
		}
		CVLMS_Install::normalize_enrollment_statuses();

		// 2. Taxonomies.
		$wpdb->update( $wpdb->term_taxonomy, array( 'taxonomy' => 'cvlms_course_cat' ), array( 'taxonomy' => 'course-category' ), array( '%s' ), array( '%s' ) );
		$wpdb->update( $wpdb->term_taxonomy, array( 'taxonomy' => 'cvlms_course_tag' ), array( 'taxonomy' => 'course-tag' ), array( '%s' ), array( '%s' ) );

		// 3. Post meta.
		$meta_map = array(
			'_tutor_course_product_id'        => '_cvlms_legacy_wc_product_id',
			'_cartvai_course_product_id'      => '_cvlms_product_id',
			'_tutor_course_price_type'        => '_cvlms_price_type',
			'_tutor_course_level'             => '_cvlms_level',
			'_course_duration'                => '_cvlms_duration',
			'_tutor_course_benefits'          => '_cvlms_benefits',
			'_tutor_course_requirements'      => '_cvlms_requirements',
			'_tutor_course_material_includes' => '_cvlms_materials',
			'_tutor_is_public_course'         => '_cvlms_is_public',
			'_tutor_attachments'              => '_cvlms_attachments',
			'_video'                          => '_cvlms_video',
			'_is_preview'                     => '_cvlms_is_preview',
			'tutor_quiz_option'               => '_cvlms_quiz_options',
			'_tutor_enrolled_by_order_id'     => '_cvlms_legacy_order_id',
			'_tutor_enrolled_by_product_id'   => '_cvlms_legacy_product_id',
			'_cartvai_enrolled_by_order_id'   => '_cvlms_order_id',
			'_cartvai_enrolled_by_product_id' => '_cvlms_product_id',
		);
		foreach ( $meta_map as $old => $new ) {
			$wpdb->update( $wpdb->postmeta, array( 'meta_key' => $new ), array( 'meta_key' => $old ), array( '%s' ), array( '%s' ) );
		}

		// Link CartVai products by legacy WooCommerce product slug.
		$courses = get_posts(
			array(
				'post_type'      => 'cvlms_course',
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);
		foreach ( $courses as $course_id ) {
			if ( get_post_meta( $course_id, '_cvlms_product_id', true ) ) {
				continue;
			}
			$wc_id   = (int) get_post_meta( $course_id, '_cvlms_legacy_wc_product_id', true );
			$wc_post = $wc_id ? get_post( $wc_id ) : null;
			if ( $wc_post ) {
				$cv_prod = get_page_by_path( $wc_post->post_name, OBJECT, 'cartvai_product' );
				if ( $cv_prod ) {
					update_post_meta( $course_id, '_cvlms_product_id', (int) $cv_prod->ID );
				}
			}
		}

		// 4. FV Player videos.
		$fv_players = ( $wpdb->prefix . 'fv_player_players' );
		$fv_videos  = ( $wpdb->prefix . 'fv_player_videos' );
		$cv_videos  = CVLMS_Install::table_name( 'videos' );
		if ( self::table_exists( $fv_players ) && self::table_exists( $fv_videos ) && 0 === self::count( $cv_videos ) ) {
			foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT id, videos, player_name FROM %i', $fv_players ) ) ?: array() as $pl ) {
				$vids = array_values( array_filter( array_map( 'absint', explode( ',', (string) $pl->videos ) ) ) );
				$vrow = $vids ? $wpdb->get_row( $wpdb->prepare( 'SELECT src, src1, src2, splash, title FROM %i WHERE id = %d', $fv_videos, $vids[0] ) ) : null;
				$url  = $vrow ? (string) ( $vrow->src ?: ( $vrow->src1 ?: $vrow->src2 ) ) : '';
				if ( '' === $url ) {
					continue;
				}
				$wpdb->insert(
					$cv_videos,
					array(
						'legacy_player_id' => (int) $pl->id,
						'title'            => (string) ( $vrow->title ?: $pl->player_name ),
						'video_url'        => esc_url_raw( $url ),
						'poster_url'       => esc_url_raw( (string) ( $vrow->splash ?? '' ) ),
						'source_type'      => CVLMS_Video_Player::detect_source_type( $url ),
					),
					array( '%d', '%s', '%s', '%s', '%s' )
				);
				++$stats['videos'];
			}
		}
		if ( self::count( $cv_videos ) > 0 ) {
			update_option( 'cvlms_has_legacy_videos', 1 );
		}

		// 5. Quiz tables.
		$old_q   = ( $wpdb->prefix . 'tutor_quiz_questions' );
		$old_a   = ( $wpdb->prefix . 'tutor_quiz_question_answers' );
		$old_att = ( $wpdb->prefix . 'tutor_quiz_attempts' );
		$old_aa  = ( $wpdb->prefix . 'tutor_quiz_attempt_answers' );
		$new_q   = CVLMS_Install::table_name( 'quiz_questions' );
		$new_a   = CVLMS_Install::table_name( 'quiz_answers' );
		$new_att = CVLMS_Install::table_name( 'quiz_attempts' );
		$new_aa  = CVLMS_Install::table_name( 'quiz_attempt_answers' );

		if ( self::table_exists( $old_q ) && 0 === self::count( $new_q ) ) {
			$wpdb->query( $wpdb->prepare( "INSERT INTO %i (question_id, quiz_id, question_title, question_description, answer_explanation, question_type, question_mark, question_settings, question_order) SELECT question_id, COALESCE(quiz_id, 0), COALESCE(question_title, ''), question_description, answer_explanation, COALESCE(question_type, 'single_choice'), COALESCE(question_mark, 1.00), question_settings, COALESCE(question_order, 0) FROM %i", $new_q, $old_q ) );
			$stats['questions'] = self::count( $new_q );
		}
		if ( self::table_exists( $old_a ) && 0 === self::count( $new_a ) ) {
			// Tutor keeps the answers of a question's earlier type (belongs_question_type) and hides them; skip those.
			$wpdb->query( $wpdb->prepare( "INSERT INTO %i (answer_id, question_id, answer_title, is_correct, answer_order) SELECT a.answer_id, COALESCE(a.belongs_question_id, 0), COALESCE(a.answer_title, ''), COALESCE(a.is_correct, 0), COALESCE(a.answer_order, 0) FROM %i a LEFT JOIN %i q ON q.question_id = a.belongs_question_id WHERE a.belongs_question_type IS NULL OR a.belongs_question_type = '' OR q.question_type IS NULL OR a.belongs_question_type = q.question_type", $new_a, $old_a, $old_q ) );
			$stats['answers'] = self::count( $new_a );
			self::normalize_single_answer_multiple_choice();
		}
		if ( self::table_exists( $old_att ) && 0 === self::count( $new_att ) ) {
			$wpdb->query( $wpdb->prepare( "INSERT INTO %i (attempt_id, course_id, quiz_id, user_id, total_questions, total_answered, total_marks, earned_marks, passing_grade, result, attempt_ip, is_manually_reviewed, reviewed_at, started_at, ended_at) SELECT attempt_id, COALESCE(course_id, 0), COALESCE(quiz_id, 0), COALESCE(user_id, 0), COALESCE(total_questions, 0), COALESCE(total_answered_questions, 0), COALESCE(total_marks, 0), COALESCE(earned_marks, 0), 80.00, COALESCE(result, 'fail'), COALESCE(attempt_ip, ''), COALESCE(is_manually_reviewed, 0), manually_reviewed_at, COALESCE(attempt_started_at, NOW()), COALESCE(attempt_ended_at, NOW()) FROM %i", $new_att, $old_att ) );
			$stats['attempts'] = self::count( $new_att );
			self::backfill_attempt_metadata();
		}
		if ( self::table_exists( $old_aa ) && 0 === self::count( $new_aa ) ) {
			$wpdb->query( $wpdb->prepare( 'INSERT INTO %i (id, attempt_id, user_id, quiz_id, question_id, given_answer, question_mark, achieved_mark, is_correct) SELECT attempt_answer_id, COALESCE(quiz_attempt_id, 0), COALESCE(user_id, 0), COALESCE(quiz_id, 0), COALESCE(question_id, 0), given_answer, COALESCE(question_mark, 1.00), COALESCE(achieved_mark, 0.00), COALESCE(is_correct, 0) FROM %i', $new_aa, $old_aa ) );
		}

		// 6. Certificates.
		$cert_tbl = CVLMS_Install::table_name( 'certificates' );
		foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT user_id, meta_value FROM %i WHERE meta_key = %s', $wpdb->usermeta, 'tutor_certificate_generated' ) ) ?: array() as $cu ) {
			$cid = absint( $cu->meta_value );
			$uid = absint( $cu->user_id );
			if ( $cid > 0 && $uid > 0 && ! CVLMS_Certificates::get( $uid, $cid ) ) {
				$ok = $wpdb->insert(
					$cert_tbl,
					array(
						'user_id'   => $uid,
						'course_id' => $cid,
						'cert_code' => 'CV-' . strtoupper( wp_generate_password( 10, false ) ),
					),
					array( '%d', '%d', '%s' )
				);
				$stats['certificates'] += $ok ? 1 : 0;
			}
		}

		// 7. Ratings.
		$stats['ratings'] = (int) $wpdb->update( $wpdb->comments, array( 'comment_type' => 'cvlms_course_rating' ), array( 'comment_type' => 'tutor_course_rating' ), array( '%s' ), array( '%s' ) );
		$wpdb->update( $wpdb->commentmeta, array( 'meta_key' => 'cvlms_rating' ), array( 'meta_key' => 'tutor_rating' ), array( '%s' ), array( '%s' ) );
		$wpdb->update( $wpdb->comments, array( 'comment_approved' => '1' ), array( 'comment_approved' => 'approved' ), array( '%s' ), array( '%s' ) );

		// 8. Q&A.
		$qa_tbl  = CVLMS_Install::table_name( 'qa' );
		$qa_rows = $wpdb->get_results( $wpdb->prepare( 'SELECT comment_ID, comment_post_ID, user_id, comment_parent, comment_content, comment_date FROM %i WHERE comment_type = %s ORDER BY comment_ID ASC', $wpdb->comments, 'tutor_q_and_a' ) );
		if ( ! empty( $qa_rows ) && 0 === self::count( $qa_tbl ) ) {
			$id_map = array();
			foreach ( $qa_rows as $qr ) {
				$parent = absint( $qr->comment_parent );
				$wpdb->insert(
					$qa_tbl,
					array(
						'course_id'  => absint( $qr->comment_post_ID ),
						'user_id'    => absint( $qr->user_id ),
						'parent_id'  => $parent ? (int) ( $id_map[ $parent ] ?? 0 ) : 0,
						'content'    => sanitize_textarea_field( (string) $qr->comment_content ),
						'status'     => 'open',
						'created_at' => (string) $qr->comment_date,
					),
					array( '%d', '%d', '%d', '%s', '%s', '%s' )
				);
				$id_map[ (int) $qr->comment_ID ] = (int) $wpdb->insert_id;
				++$stats['qa'];
			}
		}

		// 9. Lesson completion → progress table.
		$progress_tbl = CVLMS_Install::table_name( 'progress' );
		$completions  = $wpdb->get_results( $wpdb->prepare( 'SELECT user_id, meta_key, meta_value FROM %i WHERE meta_key LIKE %s', $wpdb->usermeta, $wpdb->esc_like( '_tutor_completed_lesson_id_' ) . '%' ) );
		foreach ( $completions ?: array() as $row ) {
			$lesson_id = absint( substr( (string) $row->meta_key, strlen( '_tutor_completed_lesson_id_' ) ) );
			$uid       = absint( $row->user_id );
			$course_id = CVLMS_Helpers::get_course_id_for_content( $lesson_id );
			if ( ! $lesson_id || ! $uid || ! $course_id ) {
				continue;
			}
			$exists = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE user_id = %d AND item_id = %d', $progress_tbl, $uid, $lesson_id ) );
			if ( $exists ) {
				continue;
			}
			$ts = is_numeric( $row->meta_value ) && (int) $row->meta_value > 0 ? (int) $row->meta_value : time();
			$wpdb->insert(
				$progress_tbl,
				array(
					'user_id'      => $uid,
					'course_id'    => $course_id,
					'item_id'      => $lesson_id,
					'item_type'    => 'lesson',
					'completed_at' => wp_date( 'Y-m-d H:i:s', $ts ),
				),
				array( '%d', '%d', '%d', '%s', '%s' )
			);
			++$stats['progress'];
		}

		// 10. Legacy shortcodes in pages.
		foreach ( array( '[tutor_login]' => '[cartvai_lms_login]', '[tutor_dashboard]' => '[cartvai_lms_my_courses]' ) as $old_code => $new_code ) {
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET post_content = REPLACE(post_content, %s, %s) WHERE post_type = %s AND post_content LIKE %s', $wpdb->posts, $old_code, $new_code, 'page', '%' . $wpdb->esc_like( $old_code ) . '%' ) );
		}
		// phpcs:enable

		update_option( 'cvlms_migrated_at', current_time( 'mysql' ), false );
		update_option( 'cvlms_last_migration', $stats, false );
		update_option( 'cvlms_flush_rewrite', 1, false );
		CVLMS_Helpers::flush_cache();

		return $stats;
	}

	/**
	 * Tutor shows a "multiple choice" question with its "multiple correct answers"
	 * switch off as radio buttons. Store those as single choice so students get
	 * radio buttons (not "Select all that apply") here too.
	 */
	public static function normalize_single_answer_multiple_choice(): int {
		global $wpdb;
		$q_tbl = CVLMS_Install::table_name( 'quiz_questions' );
		$a_tbl = CVLMS_Install::table_name( 'quiz_answers' );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT q.question_id, q.question_settings FROM %i q WHERE q.question_type = 'multiple_choice' AND ( SELECT COUNT(*) FROM %i a WHERE a.question_id = q.question_id AND a.is_correct = 1 ) = 1", $q_tbl, $a_tbl ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$done  = 0;
		foreach ( (array) $rows as $row ) {
			$settings = maybe_unserialize( $row->question_settings );
			if ( is_array( $settings ) && ! empty( $settings['has_multiple_correct_answer'] ) ) {
				continue;
			}
			if ( is_array( $settings ) ) {
				$settings['question_type'] = 'single_choice';
			}
			$done += (int) $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$q_tbl,
				array(
					'question_type'     => 'single_choice',
					'question_settings' => is_array( $settings ) ? maybe_serialize( $settings ) : $row->question_settings,
				),
				array( 'question_id' => (int) $row->question_id )
			);
		}
		return $done;
	}

	/**
	 * Backfill passing grade, time limit and feedback from Tutor attempt_info.
	 */
	public static function backfill_attempt_metadata(): int {
		global $wpdb;
		$old_att = ( $wpdb->prefix . 'tutor_quiz_attempts' );
		$new_att = CVLMS_Install::table_name( 'quiz_attempts' );
		if ( ! self::table_exists( $old_att ) ) {
			return 0;
		}
		$updated = 0;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT attempt_id, attempt_info, is_manually_reviewed, manually_reviewed_at FROM %i WHERE attempt_info IS NOT NULL AND attempt_info <> ''", $old_att ) );
		foreach ( $rows ?: array() as $row ) {
			$info = is_serialized( $row->attempt_info ) ? @unserialize( $row->attempt_info, array( 'allowed_classes' => false ) ) : null; // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize
			if ( ! is_array( $info ) ) {
				continue;
			}
			$feedback = isset( $info['instructor_feedback'] ) ? sanitize_textarea_field( wp_strip_all_tags( (string) $info['instructor_feedback'] ) ) : '';
			$wpdb->update(
				$new_att,
				array(
					'passing_grade'        => isset( $info['passing_grade'] ) && is_numeric( $info['passing_grade'] ) ? (float) $info['passing_grade'] : 80.0,
					'quiz_time_seconds'    => absint( $info['time_limit']['time_limit_seconds'] ?? 0 ),
					'instructor_feedback'  => $feedback,
					'is_manually_reviewed' => ( ! empty( $row->is_manually_reviewed ) || '' !== $feedback ) ? 1 : 0,
					'reviewed_at'          => ! empty( $row->manually_reviewed_at ) ? (string) $row->manually_reviewed_at : null,
				),
				array( 'attempt_id' => (int) $row->attempt_id ),
				array( '%f', '%d', '%s', '%d', '%s' ),
				array( '%d' )
			);
			++$updated;
		}
		// phpcs:enable
		return $updated;
	}
}
