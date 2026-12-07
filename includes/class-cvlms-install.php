<?php
/**
 * Installation, database schema, roles/capabilities and version upgrades.
 *
 * @package CartVai_LMS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Installer and upgrader.
 */
class CVLMS_Install {

	const DB_VERSION = '2.0.0';

	/**
	 * Hook upgrade checks.
	 */
	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'maybe_upgrade' ), 0 );
		add_action( 'init', array( __CLASS__, 'maybe_flush_rewrites' ), 99 );
	}

	/**
	 * Activation: create tables, roles, capabilities; schedule a rewrite flush.
	 */
	public static function activate(): void {
		self::create_tables();
		self::install_roles();
		self::upgrade_from_v1();
		update_option( 'cvlms_db_version', self::DB_VERSION, false );
		update_option( 'cvlms_flush_rewrite', 1, false );
	}

	/**
	 * Deactivation: clear scheduled events and rewrite rules.
	 */
	public static function deactivate(): void {
		wp_clear_scheduled_hook( 'cvlms_send_announcement_batch' );
		wp_clear_scheduled_hook( 'cvlms_tutor_import_cleanup' );
		wp_clear_scheduled_hook( 'cvlms_transfer_cleanup' );
		flush_rewrite_rules();
	}

	/**
	 * Run schema and data upgrades when the stored version is outdated.
	 */
	public static function maybe_upgrade(): void {
		if ( get_option( 'cvlms_db_version' ) === self::DB_VERSION ) {
			return;
		}
		self::create_tables();
		self::install_roles();
		self::upgrade_from_v1();
		update_option( 'cvlms_db_version', self::DB_VERSION, false );
		update_option( 'cvlms_flush_rewrite', 1, false );
	}

	/**
	 * Flush rewrite rules once after post types are registered.
	 */
	public static function maybe_flush_rewrites(): void {
		if ( get_option( 'cvlms_flush_rewrite' ) ) {
			delete_option( 'cvlms_flush_rewrite' );
			flush_rewrite_rules();
		}
	}

	/**
	 * Prefixed custom table name.
	 *
	 * @param string $slug Table slug.
	 */
	public static function table_name( string $slug ): string {
		global $wpdb;
		return $wpdb->prefix . 'cartvai_lms_' . $slug;
	}

	/**
	 * Create or update all custom tables via dbDelta.
	 */
	public static function create_tables(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		$t       = array(
			'videos'        => self::table_name( 'videos' ),
			'questions'     => self::table_name( 'quiz_questions' ),
			'answers'       => self::table_name( 'quiz_answers' ),
			'attempts'      => self::table_name( 'quiz_attempts' ),
			'attempt_ans'   => self::table_name( 'quiz_attempt_answers' ),
			'qa'            => self::table_name( 'qa' ),
			'certificates'  => self::table_name( 'certificates' ),
			'progress'      => self::table_name( 'progress' ),
			'announcements' => self::table_name( 'announcements' ),
		);

		$sql = array();

		$sql[] = "CREATE TABLE {$t['videos']} (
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

		$sql[] = "CREATE TABLE {$t['questions']} (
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

		$sql[] = "CREATE TABLE {$t['answers']} (
			answer_id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			question_id bigint(20) unsigned NOT NULL,
			answer_title text NOT NULL,
			is_correct tinyint(1) NOT NULL DEFAULT 0,
			answer_order int(11) NOT NULL DEFAULT 0,
			PRIMARY KEY  (answer_id),
			KEY question_id (question_id)
		) {$charset};";

		$sql[] = "CREATE TABLE {$t['attempts']} (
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

		$sql[] = "CREATE TABLE {$t['attempt_ans']} (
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

		$sql[] = "CREATE TABLE {$t['qa']} (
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

		$sql[] = "CREATE TABLE {$t['certificates']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL,
			course_id bigint(20) unsigned NOT NULL,
			cert_code varchar(64) NOT NULL,
			issued_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY cert_code (cert_code),
			UNIQUE KEY user_course (user_id,course_id)
		) {$charset};";

		$sql[] = "CREATE TABLE {$t['progress']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL,
			course_id bigint(20) unsigned NOT NULL,
			item_id bigint(20) unsigned NOT NULL,
			item_type varchar(20) NOT NULL DEFAULT 'lesson',
			completed_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY user_item (user_id,item_id),
			KEY user_course (user_id,course_id),
			KEY course_id (course_id)
		) {$charset};";

		$sql[] = "CREATE TABLE {$t['announcements']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			course_id bigint(20) unsigned NOT NULL,
			author_id bigint(20) unsigned NOT NULL,
			title varchar(255) NOT NULL DEFAULT '',
			content longtext NOT NULL,
			emailed int(11) NOT NULL DEFAULT 0,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY course_id (course_id)
		) {$charset};";

		foreach ( $sql as $query ) {
			dbDelta( $query );
		}
	}

	/**
	 * Primitive capabilities for LMS content (courses, topics, lessons, quizzes).
	 *
	 * @return string[]
	 */
	public static function content_caps(): array {
		return array(
			'edit_cvlms_courses',
			'edit_others_cvlms_courses',
			'edit_private_cvlms_courses',
			'edit_published_cvlms_courses',
			'publish_cvlms_courses',
			'read_private_cvlms_courses',
			'delete_cvlms_courses',
			'delete_others_cvlms_courses',
			'delete_private_cvlms_courses',
			'delete_published_cvlms_courses',
		);
	}

	/**
	 * Install the instructor role and grant capabilities to administrators.
	 */
	public static function install_roles(): void {
		$admin = get_role( 'administrator' );
		if ( $admin ) {
			$admin->add_cap( 'cvlms_manage' );
			$admin->add_cap( 'cvlms_teach' );
			foreach ( self::content_caps() as $cap ) {
				$admin->add_cap( $cap );
			}
		}

		$instructor_caps = array(
			'read'                           => true,
			'upload_files'                   => true,
			'cvlms_teach'                    => true,
			'edit_cvlms_courses'             => true,
			'edit_published_cvlms_courses'   => true,
			'publish_cvlms_courses'          => true,
			'delete_cvlms_courses'           => true,
			'delete_published_cvlms_courses' => true,
		);

		$role = get_role( 'cvlms_instructor' );
		if ( ! $role ) {
			add_role( 'cvlms_instructor', __( 'LMS Instructor', 'cartvai-lms' ), $instructor_caps );
		} else {
			foreach ( $instructor_caps as $cap => $grant ) {
				$role->add_cap( $cap, $grant );
			}
		}
	}

	/**
	 * Remove LMS roles and capabilities (used by uninstall).
	 */
	public static function remove_roles(): void {
		foreach ( array( 'administrator', 'editor' ) as $role_name ) {
			$role = get_role( $role_name );
			if ( ! $role ) {
				continue;
			}
			$role->remove_cap( 'cvlms_manage' );
			$role->remove_cap( 'cvlms_teach' );
			foreach ( self::content_caps() as $cap ) {
				$role->remove_cap( $cap );
			}
		}
		remove_role( 'cvlms_instructor' );
	}

	/**
	 * Upgrade CartVai LMS 1.x data (`cv_*` post types, `_cblms_*` meta) to 2.x (`cvlms_*`).
	 * Idempotent: every step only matches legacy identifiers.
	 */
	public static function upgrade_from_v1(): void {
		global $wpdb;

		// Fresh installs (and sites already upgraded) have nothing to convert: touch nothing.
		if ( ! self::has_v1_data() ) {
			return;
		}

		$pt_map = array(
			'cv_course'     => 'cvlms_course',
			'cv_topic'      => 'cvlms_topic',
			'cv_lesson'     => 'cvlms_lesson',
			'cv_quiz'       => 'cvlms_quiz',
			'cv_enrollment' => 'cvlms_enrollment',
		);
		foreach ( $pt_map as $old => $new ) {
			$wpdb->update( $wpdb->posts, array( 'post_type' => $new ), array( 'post_type' => $old ), array( '%s' ), array( '%s' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}

		self::normalize_enrollment_statuses();

		$wpdb->update( $wpdb->term_taxonomy, array( 'taxonomy' => 'cvlms_course_cat' ), array( 'taxonomy' => 'cv_course_cat' ), array( '%s' ), array( '%s' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->update( $wpdb->term_taxonomy, array( 'taxonomy' => 'cvlms_course_tag' ), array( 'taxonomy' => 'cv_course_tag' ), array( '%s' ), array( '%s' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		self::rename_meta_prefix( $wpdb->postmeta, '_cblms_', '_cvlms_' );
		self::rename_meta_prefix( $wpdb->usermeta, '_cblms_', '_cvlms_' );

		$wpdb->update( $wpdb->comments, array( 'comment_type' => 'cvlms_course_rating' ), array( 'comment_type' => 'cblms_course_rating' ), array( '%s' ), array( '%s' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->update( $wpdb->commentmeta, array( 'meta_key' => 'cvlms_rating' ), array( 'meta_key' => 'cblms_rating' ), array( '%s' ), array( '%s' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery
		// v1 stored its own reviews with the status "approved"; fix only those, never other plugins' comments.
		$wpdb->update( $wpdb->comments, array( 'comment_approved' => '1' ), array( 'comment_approved' => 'approved', 'comment_type' => 'cvlms_course_rating' ), array( '%s' ), array( '%s', '%s' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		$legacy_statuses = get_option( 'cblms_enroll_statuses' );
		if ( is_array( $legacy_statuses ) ) {
			$settings                    = get_option( 'cvlms_settings', array() );
			$settings                    = is_array( $settings ) ? $settings : array();
			$settings['enroll_statuses'] = array_map( 'sanitize_key', $legacy_statuses );
			update_option( 'cvlms_settings', $settings );
			delete_option( 'cblms_enroll_statuses' );
		}
		$legacy_migrated = get_option( 'cblms_migrated_at' );
		if ( $legacy_migrated ) {
			update_option( 'cvlms_migrated_at', $legacy_migrated, false );
			delete_option( 'cblms_migrated_at' );
		}
		delete_option( 'cblms_db_version' );

		$legacy_role = get_role( 'cblms_instructor' );
		if ( $legacy_role ) {
			$users = get_users(
				array(
					'role'   => 'cblms_instructor',
					'fields' => 'ID',
				)
			);
			foreach ( $users as $uid ) {
				$user = new WP_User( (int) $uid );
				$user->remove_role( 'cblms_instructor' );
				$user->add_role( 'cvlms_instructor' );
			}
			remove_role( 'cblms_instructor' );
		}
	}

	/**
	 * Whether data from CartVai LMS v1 (cv_* post types, cblms_* options, meta, reviews or role) is present.
	 */
	private static function has_v1_data(): bool {
		global $wpdb;
		foreach ( array( 'cblms_db_version', 'cblms_enroll_statuses', 'cblms_migrated_at' ) as $option ) {
			if ( false !== get_option( $option ) ) {
				return true;
			}
		}
		if ( get_role( 'cblms_instructor' ) ) {
			return true;
		}
		$like = $wpdb->esc_like( '_cblms_' ) . '%';
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		return (bool) (
			$wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM %i WHERE post_type IN (%s, %s, %s, %s, %s) LIMIT 1', $wpdb->posts, 'cv_course', 'cv_topic', 'cv_lesson', 'cv_quiz', 'cv_enrollment' ) )
			|| $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM %i WHERE taxonomy IN (%s, %s) LIMIT 1', $wpdb->term_taxonomy, 'cv_course_cat', 'cv_course_tag' ) )
			|| $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM %i WHERE comment_type = %s LIMIT 1', $wpdb->comments, 'cblms_course_rating' ) )
			|| $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM %i WHERE meta_key LIKE %s LIMIT 1', $wpdb->postmeta, $like ) )
			|| $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM %i WHERE meta_key LIKE %s LIMIT 1', $wpdb->usermeta, $like ) )
		);
		// phpcs:enable
	}

	/**
	 * Map legacy enrollment post statuses to registered `cvlms-*` statuses.
	 */
	public static function normalize_enrollment_statuses(): void {
		global $wpdb;
		$map = array(
			'completed' => 'cvlms-active',
			'publish'   => 'cvlms-active',
			'cancelled' => 'cvlms-cancelled',
			'canceled'  => 'cvlms-cancelled',
			'cancel'    => 'cvlms-cancelled',
			'pending'   => 'cvlms-pending',
			'on-hold'   => 'cvlms-pending',
			'draft'     => 'cvlms-pending',
		);
		foreach ( $map as $old => $new ) {
			$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->posts,
				array( 'post_status' => $new ),
				array(
					'post_type'   => 'cvlms_enrollment',
					'post_status' => $old,
				),
				array( '%s' ),
				array( '%s', '%s' )
			);
		}
	}

	/**
	 * Rename every meta key starting with $old_prefix to start with $new_prefix.
	 *
	 * @param string $table      Meta table name.
	 * @param string $old_prefix Old prefix.
	 * @param string $new_prefix New prefix.
	 */
	private static function rename_meta_prefix( string $table, string $old_prefix, string $new_prefix ): void {
		global $wpdb;
		$keys = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				'SELECT DISTINCT meta_key FROM %i WHERE meta_key LIKE %s',
				$table,
				$wpdb->esc_like( $old_prefix ) . '%'
			)
		);
		foreach ( (array) $keys as $key ) {
			$wpdb->update( $table, array( 'meta_key' => $new_prefix . substr( $key, strlen( $old_prefix ) ) ), array( 'meta_key' => $key ), array( '%s' ), array( '%s' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery
		}
	}
}
