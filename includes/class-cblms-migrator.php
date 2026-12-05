<?php
/**
 * One-time white-label migrator into pure CartVai LMS CPTs, meta, and database tables.
 *
 * @package CartVai_LMS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CBLMS_Migrator {

	/**
	 * Run full idempotent migration into `cv_*` CPTs, `_cblms_*` meta, and `cartvai_lms_*` tables.
	 *
	 * @return array<string, int> Summary counts of migrated records.
	 */
	public static function run(): array {
		global $wpdb;

		CBLMS_Database::create_tables();
		CBLMS_Post_Types::register_all();

		$stats = array(
			'courses'      => 0,
			'topics'       => 0,
			'lessons'      => 0,
			'quizzes'      => 0,
			'enrollments'  => 0,
			'videos'       => 0,
			'questions'    => 0,
			'answers'      => 0,
			'attempts'     => 0,
			'certificates' => 0,
			'ratings'      => 0,
			'qa'           => 0,
		);

		// 1. Migrate post types in place (preserves all post IDs, URLs, thumbnails, comments, and parent hierarchy).
		$pt_map = array(
			'courses'        => 'cv_course',
			'topics'         => 'cv_topic',
			'lesson'         => 'cv_lesson',
			'tutor_quiz'     => 'cv_quiz',
			'tutor_enrolled' => 'cv_enrollment',
		);

		foreach ( $pt_map as $old_pt => $new_pt ) {
			$updated = $wpdb->update( $wpdb->posts, array( 'post_type' => $new_pt ), array( 'post_type' => $old_pt ), array( '%s' ), array( '%s' ) );
			if ( false !== $updated ) {
				$key           = str_replace( array( 'cv_', 's' ), array( '', '' ), $new_pt );
				$stats_key_map = array(
					'cv_course'     => 'courses',
					'cv_topic'      => 'topics',
					'cv_lesson'     => 'lessons',
					'cv_quiz'       => 'quizzes',
					'cv_enrollment' => 'enrollments',
				);
				$stats[ $stats_key_map[ $new_pt ] ] = (int) $updated;
			}
		}

		// 2. Migrate taxonomies cleanly.
		$wpdb->update( $wpdb->term_taxonomy, array( 'taxonomy' => 'cv_course_cat' ), array( 'taxonomy' => 'course-category' ), array( '%s' ), array( '%s' ) );
		$wpdb->update( $wpdb->term_taxonomy, array( 'taxonomy' => 'cv_course_tag' ), array( 'taxonomy' => 'course-tag' ), array( '%s' ), array( '%s' ) );

		// 3. Migrate postmeta keys to `_cblms_*`.
		$meta_map = array(
			'_tutor_course_product_id'         => '_cblms_legacy_wc_product_id',
			'_cartvai_course_product_id'       => '_cblms_product_id',
			'_tutor_course_price_type'         => '_cblms_price_type',
			'_tutor_course_level'              => '_cblms_level',
			'_course_duration'                 => '_cblms_duration',
			'_tutor_course_benefits'           => '_cblms_benefits',
			'_tutor_course_requirements'       => '_cblms_requirements',
			'_tutor_course_material_includes'  => '_cblms_materials',
			'_tutor_is_public_course'          => '_cblms_is_public',
			'_tutor_attachments'               => '_cblms_attachments',
			'_video'                           => '_cblms_video',
			'_is_preview'                      => '_cblms_is_preview',
			'tutor_quiz_option'                => '_cblms_quiz_options',
			'_tutor_enrolled_by_order_id'      => '_cblms_legacy_order_id',
			'_tutor_enrolled_by_product_id'    => '_cblms_legacy_product_id',
			'_cartvai_enrolled_by_order_id'    => '_cblms_order_id',
			'_cartvai_enrolled_by_product_id'  => '_cblms_product_id',
		);

		foreach ( $meta_map as $old_key => $new_key ) {
			$wpdb->query(
				$wpdb->prepare(
					"UPDATE IGNORE {$wpdb->postmeta} SET meta_key = %s WHERE meta_key = %s",
					$new_key,
					$old_key
				)
			);
		}

		// Ensure `_cblms_product_id` is populated on courses from legacy WC product slug if missing.
		$courses = get_posts( array( 'post_type' => 'cv_course', 'post_status' => 'any', 'posts_per_page' => -1 ) );
		foreach ( $courses as $course ) {
			if ( ! get_post_meta( $course->ID, '_cblms_product_id', true ) ) {
				$wc_id = (int) get_post_meta( $course->ID, '_cblms_legacy_wc_product_id', true );
				if ( $wc_id > 0 ) {
					$wc_post = get_post( $wc_id );
					if ( $wc_post ) {
						$cv_prod = get_page_by_path( $wc_post->post_name, OBJECT, 'cartvai_product' );
						if ( $cv_prod ) {
							update_post_meta( $course->ID, '_cblms_product_id', (int) $cv_prod->ID );
						}
					}
				}
			}
		}

		// 4. Migrate FV Player videos into `cartvai_lms_videos`.
		$fv_players = $wpdb->prefix . 'fv_player_players';
		$fv_videos  = $wpdb->prefix . 'fv_player_videos';
		$cv_videos  = CBLMS_Database::table( 'videos' );

		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $fv_players ) ) === $fv_players ) {
			$existing_v = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$cv_videos}" );
			if ( 0 === $existing_v ) {
				$players = $wpdb->get_results( "SELECT id, videos, player_name FROM {$fv_players}" );
				foreach ( $players as $pl ) {
					$vids = array_filter( array_map( 'absint', explode( ',', (string) $pl->videos ) ) );
					if ( empty( $vids ) ) {
						continue;
					}
					$vrow = $wpdb->get_row( $wpdb->prepare( "SELECT src, src1, src2, splash, title FROM {$fv_videos} WHERE id = %d", $vids[0] ) );
					if ( ! $vrow ) {
						continue;
					}
					$url = (string) ( $vrow->src ?: ( $vrow->src1 ?: $vrow->src2 ) );
					if ( '' === $url ) {
						continue;
					}
					$type = CBLMS_Video_Player::detect_source_type( $url );
					$wpdb->insert(
						$cv_videos,
						array(
							'legacy_player_id' => (int) $pl->id,
							'title'            => (string) ( $vrow->title ?: $pl->player_name ),
							'video_url'        => $url,
							'poster_url'       => (string) ( $vrow->splash ?? '' ),
							'source_type'      => $type,
						),
						array( '%d', '%s', '%s', '%s', '%s' )
					);
					$stats['videos']++;
				}
			}
		}

		// 5. Migrate Quiz Questions, Answers, Attempts, and Attempt Answers into `cartvai_lms_quiz_*`.
		$old_q   = $wpdb->prefix . 'tutor_quiz_questions';
		$old_a   = $wpdb->prefix . 'tutor_quiz_question_answers';
		$old_att = $wpdb->prefix . 'tutor_quiz_attempts';
		$old_aa  = $wpdb->prefix . 'tutor_quiz_attempt_answers';

		$new_q   = CBLMS_Database::table( 'quiz_questions' );
		$new_a   = CBLMS_Database::table( 'quiz_answers' );
		$new_att = CBLMS_Database::table( 'quiz_attempts' );
		$new_aa  = CBLMS_Database::table( 'quiz_attempt_answers' );

		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $old_q ) ) === $old_q && 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$new_q}" ) ) {
			$wpdb->query(
				"INSERT INTO {$new_q} (question_id, quiz_id, question_title, question_description, answer_explanation, question_type, question_mark, question_settings, question_order)
				 SELECT question_id, COALESCE(quiz_id, 0), COALESCE(question_title, ''), question_description, answer_explanation, COALESCE(question_type, 'single_choice'), COALESCE(question_mark, 1.00), question_settings, COALESCE(question_order, 0)
				 FROM {$old_q}"
			);
			$stats['questions'] = (int) $wpdb->rows_affected;
		}

		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $old_a ) ) === $old_a && 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$new_a}" ) ) {
			$wpdb->query(
				"INSERT INTO {$new_a} (answer_id, question_id, answer_title, is_correct, answer_order)
				 SELECT answer_id, COALESCE(belongs_question_id, 0), COALESCE(answer_title, ''), COALESCE(is_correct, 0), COALESCE(answer_order, 0)
				 FROM {$old_a}"
			);
			$stats['answers'] = (int) $wpdb->rows_affected;
		}

		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $old_att ) ) === $old_att && 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$new_att}" ) ) {
			$wpdb->query(
				"INSERT INTO {$new_att} (attempt_id, course_id, quiz_id, user_id, total_questions, total_answered, total_marks, earned_marks, passing_grade, result, attempt_ip, is_manually_reviewed, reviewed_at, started_at, ended_at)
				 SELECT attempt_id, COALESCE(course_id, 0), COALESCE(quiz_id, 0), COALESCE(user_id, 0), COALESCE(total_questions, 0), COALESCE(total_answered_questions, 0), COALESCE(total_marks, 0), COALESCE(earned_marks, 0), 80.00, COALESCE(result, 'fail'), COALESCE(attempt_ip, ''), COALESCE(is_manually_reviewed, 0), manually_reviewed_at, COALESCE(attempt_started_at, NOW()), COALESCE(attempt_ended_at, NOW())
				 FROM {$old_att}"
			);
			$stats['attempts'] = (int) $wpdb->rows_affected;
		}
		self::backfill_attempt_metadata();

		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $old_aa ) ) === $old_aa && 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$new_aa}" ) ) {
			$wpdb->query(
				"INSERT INTO {$new_aa} (id, attempt_id, user_id, quiz_id, question_id, given_answer, question_mark, achieved_mark, is_correct)
				 SELECT attempt_answer_id, COALESCE(quiz_attempt_id, 0), COALESCE(user_id, 0), COALESCE(quiz_id, 0), COALESCE(question_id, 0), given_answer, COALESCE(question_mark, 1.00), COALESCE(achieved_mark, 0.00), COALESCE(is_correct, 0)
				 FROM {$old_aa}"
			);
		}

		// 6. Migrate generated certificates into `cartvai_lms_certificates`.
		$cv_cert  = CBLMS_Database::table( 'certificates' );
		$cert_ums = $wpdb->get_results( "SELECT user_id, meta_value FROM {$wpdb->usermeta} WHERE meta_key = 'tutor_certificate_generated'" );
		foreach ( $cert_ums as $cu ) {
			$cid = absint( $cu->meta_value );
			$uid = absint( $cu->user_id );
			if ( $cid > 0 && $uid > 0 ) {
				$code = strtoupper( 'CV-' . substr( md5( $uid . ':' . $cid . ':cartvai_lms' ), 0, 10 ) );
				$wpdb->query(
					$wpdb->prepare(
						"INSERT IGNORE INTO {$cv_cert} (user_id, course_id, cert_code) VALUES (%d, %d, %s)",
						$uid,
						$cid,
						$code
					)
				);
				if ( $wpdb->rows_affected > 0 ) {
					$stats['certificates']++;
				}
			}
		}

		// 7. Migrate course ratings comments (`tutor_course_rating` -> `cblms_course_rating`, `tutor_rating` -> `cblms_rating`).
		$wpdb->update( $wpdb->comments, array( 'comment_type' => 'cblms_course_rating' ), array( 'comment_type' => 'tutor_course_rating' ), array( '%s' ), array( '%s' ) );
		$stats['ratings'] = (int) $wpdb->rows_affected;
		$wpdb->update( $wpdb->commentmeta, array( 'meta_key' => 'cblms_rating' ), array( 'meta_key' => 'tutor_rating' ), array( '%s' ), array( '%s' ) );

		// 8. Migrate Q&A comments into `cartvai_lms_qa`.
		$cv_qa   = CBLMS_Database::table( 'qa' );
		$qa_rows = $wpdb->get_results( "SELECT comment_ID, comment_post_ID, user_id, comment_parent, comment_content, comment_date FROM {$wpdb->comments} WHERE comment_type = 'tutor_q_and_a'" );
		if ( ! empty( $qa_rows ) && 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$cv_qa}" ) ) {
			foreach ( $qa_rows as $qr ) {
				$wpdb->insert(
					$cv_qa,
					array(
						'course_id'  => absint( $qr->comment_post_ID ),
						'user_id'    => absint( $qr->user_id ),
						'parent_id'  => absint( $qr->comment_parent ),
						'content'    => (string) $qr->comment_content,
						'status'     => 'open',
						'created_at' => (string) $qr->comment_date,
					),
					array( '%d', '%d', '%d', '%s', '%s', '%s' )
				);
				$stats['qa']++;
			}
		}

		// 9. Replace legacy shortcodes in pages with pure CartVai LMS shortcodes.
		$wpdb->query(
			"UPDATE {$wpdb->posts} SET post_content = REPLACE(post_content, '[tutor_login]', '[cartvai_lms_login]') WHERE post_type = 'page' AND post_content LIKE '%[tutor_login]%'"
		);
		$wpdb->query(
			"UPDATE {$wpdb->posts} SET post_content = REPLACE(post_content, '[tutor_dashboard]', '[cartvai_my_courses]') WHERE post_type = 'page' AND post_content LIKE '%[tutor_dashboard]%'"
		);

		// 10. Purge legacy lesson completion usermeta rows (`_tutor_completed_lesson_id_*`) as requested.
		$wpdb->query( "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE '_tutor_completed_lesson_id_%'" );

		update_option( 'cblms_migrated_at', current_time( 'mysql' ) );
		flush_rewrite_rules();

		return $stats;
	}

	/**
	 * Backfill quiz time limit, passing grade, and instructor feedback from historical attempt_info & quiz options.
	 */
	public static function backfill_attempt_metadata(): int {
		global $wpdb;
		$old_att = $wpdb->prefix . 'tutor_quiz_attempts';
		$new_att = CBLMS_Database::table( 'quiz_attempts' );
		$updated = 0;

		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $old_att ) ) !== $old_att ) {
			return 0;
		}

		$rows = $wpdb->get_results( "SELECT attempt_id, quiz_id, attempt_info, is_manually_reviewed, manually_reviewed_at FROM {$old_att} WHERE attempt_info IS NOT NULL AND attempt_info != ''" );
		foreach ( $rows ?: array() as $row ) {
			$info = maybe_unserialize( $row->attempt_info );
			if ( ! is_array( $info ) ) {
				continue;
			}
			$time_sec = isset( $info['time_limit']['time_limit_seconds'] ) ? absint( $info['time_limit']['time_limit_seconds'] ) : 0;
			$pass     = isset( $info['passing_grade'] ) && is_numeric( $info['passing_grade'] ) ? (float) $info['passing_grade'] : 80.0;
			$feedback = isset( $info['instructor_feedback'] ) ? wp_kses_post( (string) $info['instructor_feedback'] ) : '';
			$reviewed = ! empty( $row->is_manually_reviewed ) || '' !== trim( wp_strip_all_tags( $feedback ) ) ? 1 : 0;
			$rev_at   = ! empty( $row->manually_reviewed_at ) ? (string) $row->manually_reviewed_at : null;

			$wpdb->update(
				$new_att,
				array(
					'passing_grade'        => $pass,
					'quiz_time_seconds'    => $time_sec,
					'instructor_feedback'  => $feedback,
					'is_manually_reviewed' => $reviewed,
					'reviewed_at'          => $rev_at,
				),
				array( 'attempt_id' => (int) $row->attempt_id ),
				array( '%f', '%d', '%s', '%d', '%s' ),
				array( '%d' )
			);
			$updated++;
		}
		return $updated;
	}
}
