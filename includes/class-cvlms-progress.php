<?php
/**
 * Learning progress, resume, drip and sequential access rules.
 *
 * @package CartVai_LMS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Progress service.
 */
class CVLMS_Progress {

	/** @var array<string,int[]> */
	private static array $completed_cache = array();

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_action( 'wp_ajax_cvlms_mark_complete', array( __CLASS__, 'ajax_mark_complete' ) );
		add_action( 'wp_ajax_cvlms_video_progress', array( __CLASS__, 'ajax_video_progress' ) );
		add_action( 'template_redirect', array( __CLASS__, 'track_last_item' ), 20 );
	}

	/**
	 * Whether the current (or given) user can open a lesson/quiz right now.
	 *
	 * @param int $item_id Lesson/quiz ID.
	 * @param int $user_id User ID (0 = current).
	 */
	public static function can_view_item( int $item_id, int $user_id = 0 ): bool {
		$user_id = $user_id ?: get_current_user_id();
		if ( 'publish' !== get_post_status( $item_id ) && ! ( $user_id && user_can( $user_id, 'edit_post', $item_id ) ) ) {
			return false;
		}
		if ( CVLMS_Helpers::is_lesson_preview( $item_id ) ) {
			return true;
		}
		$course_id = CVLMS_Helpers::get_course_id_for_content( $item_id );
		if ( ! CVLMS_Enrollment::is_enrolled( $course_id, $user_id ) ) {
			return false;
		}
		return null === self::get_item_lock( $item_id, $user_id );
	}

	/**
	 * Lock reason for an enrolled user, or null when unlocked.
	 *
	 * @param int $item_id Lesson/quiz ID.
	 * @param int $user_id User ID (0 = current).
	 * @return array{reason: string, available_at?: int, prev_id?: int}|null
	 */
	public static function get_item_lock( int $item_id, int $user_id = 0 ): ?array {
		$user_id   = $user_id ?: get_current_user_id();
		$course_id = CVLMS_Helpers::get_course_id_for_content( $item_id );
		if ( $course_id <= 0 || CVLMS_Permissions::can_manage_course( $course_id, $user_id ) ) {
			return null;
		}

		$drip_days = absint( get_post_meta( $item_id, '_cvlms_drip_days', true ) );
		if ( $drip_days > 0 ) {
			$enrolled_at = CVLMS_Enrollment::get_enrolled_timestamp( $course_id, $user_id );
			$available   = $enrolled_at + $drip_days * DAY_IN_SECONDS;
			if ( $enrolled_at > 0 && $available > time() ) {
				return array(
					'reason'       => 'drip',
					'available_at' => $available,
				);
			}
		}

		if ( get_post_meta( $course_id, '_cvlms_sequential', true ) ) {
			$nav = CVLMS_Helpers::get_prev_next_items( $course_id, $item_id );
			if ( $nav['prev'] && ! self::is_completed( (int) $nav['prev']->ID, $user_id ) ) {
				return array(
					'reason'  => 'sequential',
					'prev_id' => (int) $nav['prev']->ID,
				);
			}
		}

		return null;
	}

	/**
	 * Human message for a lock.
	 *
	 * @param array $lock Lock data.
	 */
	public static function lock_message( array $lock ): string {
		if ( 'drip' === $lock['reason'] ) {
			return sprintf(
				/* translators: %s: date the content unlocks. */
				__( 'This content unlocks on %s.', 'cartvai-lms' ),
				wp_date( get_option( 'date_format', 'F j, Y' ), (int) $lock['available_at'] )
			);
		}
		return sprintf(
			/* translators: %s: previous lesson title. */
			__( 'Complete "%s" first to unlock this content.', 'cartvai-lms' ),
			get_the_title( (int) ( $lock['prev_id'] ?? 0 ) )
		);
	}

	/**
	 * Clear the per-request completion cache.
	 */
	public static function flush_cache(): void {
		self::$completed_cache = array();
	}

	/**
	 * Completed item IDs for a course.
	 *
	 * @param int $course_id Course ID.
	 * @param int $user_id   User ID.
	 * @return int[]
	 */
	public static function get_completed_ids( int $course_id, int $user_id ): array {
		$key = $course_id . ':' . $user_id;
		if ( ! isset( self::$completed_cache[ $key ] ) ) {
			global $wpdb;
			$tbl                            = CVLMS_Install::table_name( 'progress' );
			self::$completed_cache[ $key ] = array_map(
				'absint',
				$wpdb->get_col( $wpdb->prepare( "SELECT item_id FROM {$tbl} WHERE user_id = %d AND course_id = %d", $user_id, $course_id ) ) // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			);
		}
		return self::$completed_cache[ $key ];
	}

	/**
	 * Whether an item is completed.
	 *
	 * @param int $item_id Item ID.
	 * @param int $user_id User ID.
	 */
	public static function is_completed( int $item_id, int $user_id ): bool {
		$course_id = CVLMS_Helpers::get_course_id_for_content( $item_id );
		return in_array( $item_id, self::get_completed_ids( $course_id, $user_id ), true );
	}

	/**
	 * Progress summary.
	 *
	 * @param int $course_id Course ID.
	 * @param int $user_id   User ID.
	 * @return array{completed: int, total: int, percent: int}
	 */
	public static function get_course_progress( int $course_id, int $user_id ): array {
		$item_ids  = wp_list_pluck( CVLMS_Helpers::get_flat_items( $course_id ), 'ID' );
		$item_ids  = array_map( 'intval', $item_ids );
		$total     = count( $item_ids );
		$completed = count( array_intersect( $item_ids, self::get_completed_ids( $course_id, $user_id ) ) );
		return array(
			'completed' => $completed,
			'total'     => $total,
			'percent'   => $total > 0 ? (int) floor( ( $completed / $total ) * 100 ) : 0,
		);
	}

	/**
	 * Whether a user finished every item in a course.
	 *
	 * @param int $course_id Course ID.
	 * @param int $user_id   User ID.
	 */
	public static function is_course_complete( int $course_id, int $user_id ): bool {
		$p = self::get_course_progress( $course_id, $user_id );
		return $p['total'] > 0 && $p['completed'] >= $p['total'];
	}

	/**
	 * Mark a lesson/quiz complete.
	 *
	 * @param int  $item_id Item ID.
	 * @param int  $user_id User ID.
	 * @param bool $force   Skip access checks (system use, e.g. quiz pass).
	 */
	public static function mark_complete( int $item_id, int $user_id, bool $force = false ): bool {
		$type = get_post_type( $item_id );
		if ( $user_id <= 0 || ! in_array( $type, array( 'cvlms_lesson', 'cvlms_quiz' ), true ) ) {
			return false;
		}
		$course_id = CVLMS_Helpers::get_course_id_for_content( $item_id );
		if ( $course_id <= 0 ) {
			return false;
		}
		if ( ! $force && ( ! CVLMS_Enrollment::is_enrolled( $course_id, $user_id ) || null !== self::get_item_lock( $item_id, $user_id ) ) ) {
			return false;
		}
		if ( self::is_completed( $item_id, $user_id ) ) {
			return true;
		}

		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			CVLMS_Install::table_name( 'progress' ),
			array(
				'user_id'      => $user_id,
				'course_id'    => $course_id,
				'item_id'      => $item_id,
				'item_type'    => 'cvlms_quiz' === $type ? 'quiz' : 'lesson',
				'completed_at' => current_time( 'mysql' ),
			),
			array( '%d', '%d', '%d', '%s', '%s' )
		);
		unset( self::$completed_cache[ $course_id . ':' . $user_id ] );

		do_action( 'cvlms_item_completed', $user_id, $item_id, $course_id );

		if ( self::is_course_complete( $course_id, $user_id ) && ! get_user_meta( $user_id, '_cvlms_course_completed_' . $course_id, true ) ) {
			update_user_meta( $user_id, '_cvlms_course_completed_' . $course_id, current_time( 'mysql' ) );
			/**
			 * Fires once when a student completes every item of a course.
			 *
			 * @param int $user_id   User ID.
			 * @param int $course_id Course ID.
			 */
			do_action( 'cvlms_course_completed', $user_id, $course_id );
		}
		return true;
	}

	/**
	 * Remove completion for one item.
	 *
	 * @param int $item_id Item ID.
	 * @param int $user_id User ID.
	 */
	public static function mark_incomplete( int $item_id, int $user_id ): void {
		global $wpdb;
		$course_id = CVLMS_Helpers::get_course_id_for_content( $item_id );
		$wpdb->delete( CVLMS_Install::table_name( 'progress' ), array( 'user_id' => $user_id, 'item_id' => $item_id ), array( '%d', '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		delete_user_meta( $user_id, '_cvlms_course_completed_' . $course_id );
		unset( self::$completed_cache[ $course_id . ':' . $user_id ] );
	}

	/**
	 * Reset all progress of a user in a course.
	 *
	 * @param int $course_id Course ID.
	 * @param int $user_id   User ID.
	 */
	public static function reset( int $course_id, int $user_id ): void {
		global $wpdb;
		$wpdb->delete( CVLMS_Install::table_name( 'progress' ), array( 'user_id' => $user_id, 'course_id' => $course_id ), array( '%d', '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		delete_user_meta( $user_id, '_cvlms_course_completed_' . $course_id );
		unset( self::$completed_cache[ $course_id . ':' . $user_id ] );
		do_action( 'cvlms_progress_reset', $user_id, $course_id );
	}

	/**
	 * Remember the last opened lesson/quiz for "Continue learning".
	 */
	public static function track_last_item(): void {
		if ( ! is_user_logged_in() || ! is_singular( array( 'cvlms_lesson', 'cvlms_quiz' ) ) ) {
			return;
		}
		$item_id = (int) get_queried_object_id();
		if ( ! self::can_view_item( $item_id ) ) {
			return;
		}
		$course_id = CVLMS_Helpers::get_course_id_for_content( $item_id );
		$user_id   = get_current_user_id();
		$last      = get_user_meta( $user_id, '_cvlms_last_item', true );
		$last      = is_array( $last ) ? $last : array();
		if ( ( $last[ $course_id ] ?? 0 ) !== $item_id ) {
			$last[ $course_id ] = $item_id;
			update_user_meta( $user_id, '_cvlms_last_item', $last );
		}
	}

	/**
	 * "Continue learning" URL: last opened item, else first incomplete, else first item.
	 *
	 * @param int $course_id Course ID.
	 * @param int $user_id   User ID (0 = current).
	 */
	public static function get_resume_url( int $course_id, int $user_id = 0 ): string {
		$user_id = $user_id ?: get_current_user_id();
		$items   = CVLMS_Helpers::get_flat_items( $course_id );
		if ( empty( $items ) ) {
			return (string) get_permalink( $course_id );
		}
		$ids  = array_map( 'intval', wp_list_pluck( $items, 'ID' ) );
		$last = $user_id ? get_user_meta( $user_id, '_cvlms_last_item', true ) : array();
		$last = is_array( $last ) ? (int) ( $last[ $course_id ] ?? 0 ) : 0;

		if ( $last && in_array( $last, $ids, true ) && ! self::is_completed( $last, $user_id ) ) {
			return (string) get_permalink( $last );
		}
		$done = self::get_completed_ids( $course_id, $user_id );
		foreach ( $ids as $id ) {
			if ( ! in_array( $id, $done, true ) ) {
				return (string) get_permalink( $id );
			}
		}
		return (string) get_permalink( $last && in_array( $last, $ids, true ) ? $last : $ids[0] );
	}

	/**
	 * AJAX: toggle completion of a lesson.
	 */
	public static function ajax_mark_complete(): void {
		check_ajax_referer( 'cvlms_front', 'nonce' );
		$user_id = get_current_user_id();
		$item_id = absint( $_POST['item_id'] ?? 0 );
		$undo    = ! empty( $_POST['undo'] );

		if ( ! $user_id || 'cvlms_lesson' !== get_post_type( $item_id ) || ! self::can_view_item( $item_id, $user_id ) ) {
			wp_send_json_error( array( 'message' => __( 'You cannot complete this lesson.', 'cartvai-lms' ) ), 403 );
		}
		$course_id = CVLMS_Helpers::get_course_id_for_content( $item_id );
		if ( ! CVLMS_Enrollment::is_enrolled( $course_id, $user_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Enroll in this course to track your progress.', 'cartvai-lms' ) ), 403 );
		}

		if ( $undo ) {
			self::mark_incomplete( $item_id, $user_id );
		} else {
			self::mark_complete( $item_id, $user_id );
		}

		$nav = CVLMS_Helpers::get_prev_next_items( $course_id, $item_id );
		wp_send_json_success(
			array(
				'completed' => ! $undo,
				'progress'  => self::get_course_progress( $course_id, $user_id ),
				'next_url'  => $nav['next'] ? get_permalink( $nav['next']->ID ) : '',
				'cert_url'  => CVLMS_Certificates::get_view_url_for( $user_id, $course_id ),
			)
		);
	}

	/**
	 * AJAX: video watch percentage; completes the lesson past the configured threshold.
	 */
	public static function ajax_video_progress(): void {
		check_ajax_referer( 'cvlms_front', 'nonce' );
		$threshold = (int) CVLMS_Settings::get( 'auto_complete_video', 90 );
		$user_id   = get_current_user_id();
		$item_id   = absint( $_POST['item_id'] ?? 0 );
		$percent   = min( 100, absint( $_POST['percent'] ?? 0 ) );

		if ( $threshold <= 0 || ! $user_id || 'cvlms_lesson' !== get_post_type( $item_id ) || $percent < $threshold ) {
			wp_send_json_success( array( 'completed' => false ) );
		}
		$done      = self::mark_complete( $item_id, $user_id );
		$course_id = CVLMS_Helpers::get_course_id_for_content( $item_id );
		wp_send_json_success(
			array(
				'completed' => $done,
				'progress'  => self::get_course_progress( $course_id, $user_id ),
			)
		);
	}
}
