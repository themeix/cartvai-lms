<?php
/**
 * CartVai LMS Custom Database Schema.
 *
 * @package CartVai_LMS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CBLMS_Database {

	const DB_VERSION = '1.2.0';

	/**
	 * Ensure tables exist and are up to date.
	 */
	public static function maybe_upgrade(): void {
		if ( get_option( 'cblms_db_version', '' ) === self::DB_VERSION ) {
			return;
		}
		self::create_tables();
		update_option( 'cblms_db_version', self::DB_VERSION );
	}

	/**
	 * Helper to get prefixed CartVai LMS table name.
	 */
	public static function table( string $slug ): string {
		global $wpdb;
		return $wpdb->prefix . 'cartvai_lms_' . $slug;
	}

	/**
	 * Create all CartVai LMS database tables via dbDelta.
	 */
	public static function create_tables(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();

		$sql = array();

		$t_videos = self::table( 'videos' );
		$sql[]    = "CREATE TABLE {$t_videos} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			legacy_player_id bigint(20) unsigned NOT NULL DEFAULT 0,
			title varchar(255) NOT NULL DEFAULT '',
			video_url text NOT NULL,
			poster_url text NOT NULL,
			source_type varchar(32) NOT NULL DEFAULT 'youtube',
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY legacy_player_id (legacy_player_id)
		) {$charset};";

		$t_q = self::table( 'quiz_questions' );
		$sql[] = "CREATE TABLE {$t_q} (
			question_id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			quiz_id bigint(20) unsigned NOT NULL,
			question_title text NOT NULL,
			question_description longtext NULL,
			answer_explanation longtext NULL,
			question_type varchar(40) NOT NULL DEFAULT 'single_choice',
			question_mark decimal(9,2) NOT NULL DEFAULT 1.00,
			question_settings longtext NULL,
			question_order int(11) NOT NULL DEFAULT 0,
			PRIMARY KEY  (question_id),
			KEY quiz_id (quiz_id)
		) {$charset};";

		$t_a = self::table( 'quiz_answers' );
		$sql[] = "CREATE TABLE {$t_a} (
			answer_id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			question_id bigint(20) unsigned NOT NULL,
			answer_title text NOT NULL,
			is_correct tinyint(1) NOT NULL DEFAULT 0,
			answer_order int(11) NOT NULL DEFAULT 0,
			PRIMARY KEY  (answer_id),
			KEY question_id (question_id)
		) {$charset};";

		$t_att = self::table( 'quiz_attempts' );
		$sql[] = "CREATE TABLE {$t_att} (
			attempt_id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			course_id bigint(20) unsigned NOT NULL DEFAULT 0,
			quiz_id bigint(20) unsigned NOT NULL,
			user_id bigint(20) unsigned NOT NULL,
			total_questions int(11) NOT NULL DEFAULT 0,
			total_answered int(11) NOT NULL DEFAULT 0,
			total_marks decimal(9,2) NOT NULL DEFAULT 0.00,
			earned_marks decimal(9,2) NOT NULL DEFAULT 0.00,
			passing_grade decimal(5,2) NOT NULL DEFAULT 80.00,
			quiz_time_seconds int(11) NOT NULL DEFAULT 0,
			result varchar(16) NOT NULL DEFAULT 'fail',
			attempt_ip varchar(64) NOT NULL DEFAULT '',
			instructor_feedback longtext NULL,
			is_manually_reviewed tinyint(1) NOT NULL DEFAULT 0,
			reviewed_at datetime NULL,
			started_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			ended_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (attempt_id),
			KEY course_id (course_id),
			KEY quiz_id (quiz_id),
			KEY user_id (user_id),
			KEY result (result)
		) {$charset};";

		$t_aa = self::table( 'quiz_attempt_answers' );
		$sql[] = "CREATE TABLE {$t_aa} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			attempt_id bigint(20) unsigned NOT NULL,
			user_id bigint(20) unsigned NOT NULL,
			quiz_id bigint(20) unsigned NOT NULL,
			question_id bigint(20) unsigned NOT NULL,
			given_answer longtext NULL,
			question_mark decimal(9,2) NOT NULL DEFAULT 1.00,
			achieved_mark decimal(9,2) NOT NULL DEFAULT 0.00,
			is_correct tinyint(1) NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			KEY attempt_id (attempt_id),
			KEY user_id (user_id),
			KEY quiz_id (quiz_id)
		) {$charset};";

		$t_qa = self::table( 'qa' );
		$sql[] = "CREATE TABLE {$t_qa} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			course_id bigint(20) unsigned NOT NULL,
			lesson_id bigint(20) unsigned NOT NULL DEFAULT 0,
			user_id bigint(20) unsigned NOT NULL,
			parent_id bigint(20) unsigned NOT NULL DEFAULT 0,
			title varchar(255) NOT NULL DEFAULT '',
			content longtext NOT NULL,
			status varchar(20) NOT NULL DEFAULT 'open',
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY course_id (course_id),
			KEY parent_id (parent_id),
			KEY user_id (user_id)
		) {$charset};";

		$t_cert = self::table( 'certificates' );
		$sql[]  = "CREATE TABLE {$t_cert} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL,
			course_id bigint(20) unsigned NOT NULL,
			cert_code varchar(64) NOT NULL,
			issued_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY cert_code (cert_code),
			UNIQUE KEY user_course (user_id, course_id)
		) {$charset};";

		foreach ( $sql as $query ) {
			dbDelta( $query );
		}
	}
}
