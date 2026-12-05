<?php
/**
 * Capability and ownership checks.
 *
 * - `cvlms_manage`: full LMS management (administrators).
 * - `cvlms_teach`:  instructor features, scoped to courses the user authored.
 *
 * @package CartVai_LMS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Permission helpers.
 */
class CVLMS_Permissions {

	/**
	 * Whether the user can manage the whole LMS.
	 *
	 * @param int $user_id User ID (0 = current).
	 */
	public static function is_manager( int $user_id = 0 ): bool {
		$user_id = $user_id ?: get_current_user_id();
		return $user_id > 0 && ( user_can( $user_id, 'cvlms_manage' ) || user_can( $user_id, 'manage_options' ) );
	}

	/**
	 * Whether the user is an instructor or manager.
	 *
	 * @param int $user_id User ID (0 = current).
	 */
	public static function is_instructor( int $user_id = 0 ): bool {
		$user_id = $user_id ?: get_current_user_id();
		return $user_id > 0 && ( self::is_manager( $user_id ) || user_can( $user_id, 'cvlms_teach' ) );
	}

	/**
	 * Whether the user can manage a specific course (manager, or instructor who authored it).
	 *
	 * @param int $course_id Course ID.
	 * @param int $user_id   User ID (0 = current).
	 */
	public static function can_manage_course( int $course_id, int $user_id = 0 ): bool {
		$user_id = $user_id ?: get_current_user_id();
		if ( $user_id <= 0 || $course_id <= 0 || 'cvlms_course' !== get_post_type( $course_id ) ) {
			return false;
		}
		if ( self::is_manager( $user_id ) ) {
			return true;
		}
		return user_can( $user_id, 'cvlms_teach' ) && (int) get_post_field( 'post_author', $course_id ) === $user_id;
	}

	/**
	 * Course IDs a user may manage. `null` means every course (manager).
	 *
	 * @param int $user_id User ID (0 = current).
	 * @return int[]|null
	 */
	public static function managed_course_ids( int $user_id = 0 ): ?array {
		$user_id = $user_id ?: get_current_user_id();
		if ( self::is_manager( $user_id ) ) {
			return null;
		}
		if ( ! self::is_instructor( $user_id ) ) {
			return array();
		}
		$ids = get_posts(
			array(
				'post_type'      => 'cvlms_course',
				'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'author'         => $user_id,
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);
		return array_map( 'absint', $ids );
	}

	/**
	 * Whether the user may edit an LMS content post (course, topic, lesson, quiz).
	 *
	 * @param int $post_id Post ID.
	 */
	public static function can_edit_content( int $post_id ): bool {
		return $post_id > 0
			&& in_array( get_post_type( $post_id ), array( 'cvlms_course', 'cvlms_topic', 'cvlms_lesson', 'cvlms_quiz' ), true )
			&& current_user_can( 'edit_post', $post_id );
	}

	/**
	 * Post status to use for content created by the current user.
	 */
	public static function creatable_status(): string {
		return current_user_can( 'publish_cvlms_courses' ) ? 'publish' : 'draft';
	}
}
