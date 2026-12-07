<?php
/**
 * Course announcements with batched email delivery.
 *
 * @package CartVai_LMS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Announcement service.
 */
class CVLMS_Announcements {

	const BATCH = 40;

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_action( 'cvlms_send_announcement_batch', array( __CLASS__, 'send_batch' ), 10, 2 );
	}

	/**
	 * Create an announcement (caller verifies permission).
	 *
	 * @param int    $course_id  Course ID.
	 * @param string $title      Title.
	 * @param string $content    Content (HTML allowed via wp_kses_post).
	 * @param bool   $send_email Email enrolled students.
	 */
	public static function create( int $course_id, string $title, string $content, bool $send_email ): int {
		global $wpdb;
		$title   = sanitize_text_field( $title );
		$content = wp_kses_post( $content );
		if ( 'cvlms_course' !== get_post_type( $course_id ) || '' === $title || '' === trim( wp_strip_all_tags( $content ) ) ) {
			return 0;
		}
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			CVLMS_Install::table_name( 'announcements' ),
			array(
				'course_id'  => $course_id,
				'author_id'  => get_current_user_id(),
				'title'      => $title,
				'content'    => $content,
				'emailed'    => 0,
				'created_at' => current_time( 'mysql' ),
			),
			array( '%d', '%d', '%s', '%s', '%d', '%s' )
		);
		$id = (int) $wpdb->insert_id;
		if ( $id && $send_email && CVLMS_Settings::get( 'email_announcement' ) ) {
			wp_schedule_single_event( time() + 5, 'cvlms_send_announcement_batch', array( $id, 0 ) );
		}
		do_action( 'cvlms_announcement_created', $id, $course_id );
		return $id;
	}

	/**
	 * Get one announcement.
	 *
	 * @param int $id ID.
	 */
	public static function get( int $id ): ?object {
		global $wpdb;
		$tbl = CVLMS_Install::table_name( 'announcements' );
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $tbl, $id ) ) ?: null; // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Delete one announcement.
	 *
	 * @param int $id ID.
	 */
	public static function delete( int $id ): void {
		global $wpdb;
		$wpdb->delete( CVLMS_Install::table_name( 'announcements' ), array( 'id' => $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * List announcements.
	 *
	 * @param array $args course_id, course_ids, per_page, paged.
	 * @return array{rows: array, total: int}
	 */
	public static function query( array $args = array() ): array {
		global $wpdb;
		$tbl  = CVLMS_Install::table_name( 'announcements' );
		$args = wp_parse_args(
			$args,
			array(
				'course_id'  => 0,
				'course_ids' => null,
				'per_page'   => 20,
				'paged'      => 1,
			)
		);
		$scope_ids = CVLMS_Helpers::id_list( (array) $args['course_ids'] );
		$sa        = array_merge( array( null === $args['course_ids'] ? 1 : 0 ), $scope_ids );
		$course_id = absint( $args['course_id'] );
		$per_page  = max( 1, absint( $args['per_page'] ) );
		$offset    = ( max( 1, absint( $args['paged'] ) ) - 1 ) * $per_page;
		// Every filter is always present; a 0 value switches it off.
		$values = array_merge( $sa, array( $course_id, $course_id ) );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- The IN() list gets one %d per ID (array_fill); the IDs are passed as an array, which the sniff cannot count.
		$total = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i a WHERE ( %d = 1 OR a.course_id IN (" . implode( ', ', array_fill( 0, count( $scope_ids ), '%d' ) ) . ") ) AND ( %d = 0 OR a.course_id = %d )",
				array_merge( array( $tbl ), $values )
			)
		);
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT a.*, u.display_name, p.post_title AS course_title FROM %i a
				 LEFT JOIN %i u ON u.ID = a.author_id
				 LEFT JOIN %i p ON p.ID = a.course_id
				 WHERE ( %d = 1 OR a.course_id IN (" . implode( ', ', array_fill( 0, count( $scope_ids ), '%d' ) ) . ") ) AND ( %d = 0 OR a.course_id = %d )
				 ORDER BY a.id DESC LIMIT %d OFFSET %d",
				array_merge( array( $tbl, $wpdb->users, $wpdb->posts ), $values, array( $per_page, $offset ) )
			)
		);
		// phpcs:enable
		return array(
			'rows'  => $rows ?: array(),
			'total' => $total,
		);
	}

	/**
	 * Cron: email the next batch of enrolled students.
	 *
	 * @param int $id     Announcement ID.
	 * @param int $offset Student offset.
	 */
	public static function send_batch( $id, $offset = 0 ): void {
		$ann = self::get( (int) $id );
		if ( ! $ann ) {
			return;
		}
		$students = array_slice( CVLMS_Enrollment::get_course_student_ids( (int) $ann->course_id ), (int) $offset, self::BATCH );
		$course   = get_the_title( (int) $ann->course_id );
		$sent     = 0;

		foreach ( $students as $uid ) {
			$user = get_userdata( $uid );
			if ( ! $user ) {
				continue;
			}
			$ok = CVLMS_Emails::send(
				$user->user_email,
				/* translators: 1: course title, 2: announcement title. */
				sprintf( __( '[%1$s] %2$s', 'cartvai-lms' ), $course, $ann->title ),
				(string) $ann->title,
				wpautop( (string) $ann->content ),
				array(
					'label' => __( 'Open course', 'cartvai-lms' ),
					'url'   => (string) get_permalink( (int) $ann->course_id ),
				)
			);
			$sent += $ok ? 1 : 0;
		}

		global $wpdb;
		$tbl = CVLMS_Install::table_name( 'announcements' );
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET emailed = emailed + %d WHERE id = %d', $tbl, $sent, (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		if ( count( $students ) === self::BATCH ) {
			wp_schedule_single_event( time() + 30, 'cvlms_send_announcement_batch', array( (int) $id, (int) $offset + self::BATCH ) );
		}
	}
}
