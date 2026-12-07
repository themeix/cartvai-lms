<?php
/**
 * Admin data queries (dashboard KPIs, students, enrollments).
 * Every query accepts a course scope: null = all courses, int[] = only these.
 *
 * @package CartVai_LMS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reports.
 */
class CVLMS_Admin_Reports {

	/**
	 * Headline numbers.
	 *
	 * @param int[]|null $scope Scope.
	 */
	public static function kpis( ?array $scope ): array {
		global $wpdb;
		$scope_ids = CVLMS_Helpers::id_list( (array) $scope );
		$sa        = array_merge( array( null === $scope ? 1 : 0 ), $scope_ids );
		$since_30 = gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS );
		$since_60 = gmdate( 'Y-m-d H:i:s', time() - 60 * DAY_IN_SECONDS );
		$since_7  = gmdate( 'Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS );
		$prog_tbl = CVLMS_Install::table_name( 'progress' );
		$cert_tbl = CVLMS_Install::table_name( 'certificates' );
		$att_tbl  = CVLMS_Install::table_name( 'quiz_attempts' );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- The IN() list gets one %d per ID (array_fill); the IDs are passed as an array, which the sniff cannot count.
		$courses  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE post_type = 'cvlms_course' AND post_status = 'publish' AND ( %d = 1 OR ID IN (" . implode( ', ', array_fill( 0, count( $scope_ids ), '%d' ) ) . ") )", $wpdb->posts, ...$sa ) );
		$students = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT p.post_author) FROM %i p WHERE p.post_type = 'cvlms_enrollment' AND p.post_status = 'cvlms-active' AND ( %d = 1 OR p.post_parent IN (" . implode( ', ', array_fill( 0, count( $scope_ids ), '%d' ) ) . ") )", $wpdb->posts, ...$sa ) );
		$new_30   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i p WHERE p.post_type = 'cvlms_enrollment' AND p.post_status = 'cvlms-active' AND p.post_date_gmt >= %s AND ( %d = 1 OR p.post_parent IN (" . implode( ', ', array_fill( 0, count( $scope_ids ), '%d' ) ) . ") )", $wpdb->posts, $since_30, ...$sa ) );
		$prev_30  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i p WHERE p.post_type = 'cvlms_enrollment' AND p.post_status = 'cvlms-active' AND p.post_date_gmt >= %s AND p.post_date_gmt < %s AND ( %d = 1 OR p.post_parent IN (" . implode( ', ', array_fill( 0, count( $scope_ids ), '%d' ) ) . ") )", $wpdb->posts, $since_60, $since_30, ...$sa ) );
		$certs    = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE ( %d = 1 OR course_id IN (" . implode( ', ', array_fill( 0, count( $scope_ids ), '%d' ) ) . ") )", $cert_tbl, ...$sa ) );
		$attempts = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE ( %d = 1 OR course_id IN (" . implode( ', ', array_fill( 0, count( $scope_ids ), '%d' ) ) . ") )", $att_tbl, ...$sa ) );
		$passed   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE result = 'pass' AND ( %d = 1 OR course_id IN (" . implode( ', ', array_fill( 0, count( $scope_ids ), '%d' ) ) . ") )", $att_tbl, ...$sa ) );
		$active_7 = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT user_id) FROM %i WHERE completed_at >= %s AND ( %d = 1 OR course_id IN (" . implode( ', ', array_fill( 0, count( $scope_ids ), '%d' ) ) . ") )", $prog_tbl, $since_7, ...$sa ) );
		// phpcs:enable

		return array(
			'courses'   => $courses,
			'students'  => $students,
			'new_30'    => $new_30,
			'trend'     => $prev_30 > 0 ? (int) round( ( ( $new_30 - $prev_30 ) / $prev_30 ) * 100 ) : ( $new_30 > 0 ? 100 : 0 ),
			'certs'     => $certs,
			'attempts'  => $attempts,
			'pass_rate' => $attempts > 0 ? (int) round( ( $passed / $attempts ) * 100 ) : 0,
			'active_7'  => $active_7,
		);
	}

	/**
	 * Daily new enrollments for the last N days.
	 *
	 * @param int[]|null $scope Scope.
	 * @param int        $days  Days.
	 * @return array<string,int> Y-m-d => count.
	 */
	public static function enrollment_series( ?array $scope, int $days = 30 ): array {
		global $wpdb;
		$scope_ids = CVLMS_Helpers::id_list( (array) $scope );
		$since = gmdate( 'Y-m-d 00:00:00', time() - ( $days - 1 ) * DAY_IN_SECONDS );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- The IN() list gets one %d per ID (array_fill); the IDs are passed as an array, which the sniff cannot count.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT SUBSTR(p.post_date_gmt, 1, 10) AS d, COUNT(*) AS c FROM %i p WHERE p.post_type = 'cvlms_enrollment' AND p.post_date_gmt >= %s AND ( %d = 1 OR p.post_parent IN (" . implode( ', ', array_fill( 0, count( $scope_ids ), '%d' ) ) . ') ) GROUP BY SUBSTR(p.post_date_gmt, 1, 10)', $wpdb->posts, $since, null === $scope ? 1 : 0, ...$scope_ids ) );
		$map  = array();
		foreach ( $rows ?: array() as $r ) {
			$map[ (string) $r->d ] = (int) $r->c;
		}
		$out = array();
		for ( $i = $days - 1; $i >= 0; $i-- ) {
			$d         = gmdate( 'Y-m-d', time() - $i * DAY_IN_SECONDS );
			$out[ $d ] = $map[ $d ] ?? 0;
		}
		return $out;
	}

	/**
	 * Courses ranked by active students.
	 *
	 * @param int[]|null $scope Scope.
	 * @param int        $limit Limit.
	 */
	public static function top_courses( ?array $scope, int $limit = 5 ): array {
		global $wpdb;
		$scope_ids = CVLMS_Helpers::id_list( (array) $scope );
		$sa        = array_merge( array( null === $scope ? 1 : 0 ), $scope_ids );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- The IN() list gets one %d per ID (array_fill); the IDs are passed as an array, which the sniff cannot count.
		return $wpdb->get_results( $wpdb->prepare( "SELECT c.ID, c.post_title, COUNT(DISTINCT e.post_author) AS students FROM %i c LEFT JOIN %i e ON e.post_parent = c.ID AND e.post_type = 'cvlms_enrollment' AND e.post_status = 'cvlms-active' WHERE c.post_type = 'cvlms_course' AND c.post_status = 'publish' AND ( %d = 1 OR c.ID IN (" . implode( ', ', array_fill( 0, count( $scope_ids ), '%d' ) ) . ") ) GROUP BY c.ID, c.post_title ORDER BY students DESC, c.ID DESC LIMIT %d", $wpdb->posts, $wpdb->posts, ...array_merge( $sa, array( $limit ) ) ) ) ?: array();
	}

	/**
	 * Enrollment list.
	 *
	 * @param array $args scope, course_id, user_id, status, search, per_page, paged.
	 * @return array{rows: array, total: int}
	 */
	public static function enrollments( array $args ): array {
		global $wpdb;
		$args = wp_parse_args(
			$args,
			array(
				'scope'     => null,
				'course_id' => 0,
				'user_id'   => 0,
				'status'    => '',
				'search'    => '',
				'per_page'  => 20,
				'paged'     => 1,
			)
		);
		$scope_ids = CVLMS_Helpers::id_list( (array) $args['scope'] );
		$sa        = array_merge( array( null === $args['scope'] ? 1 : 0 ), $scope_ids );
		$course_id = absint( $args['course_id'] );
		$user_id   = absint( $args['user_id'] );
		$status    = array_key_exists( $args['status'], CVLMS_Post_Types::enrollment_statuses() ) ? (string) $args['status'] : '';
		$search    = trim( (string) $args['search'] );
		$like      = '%' . $wpdb->esc_like( $search ) . '%';
		$per_page  = max( 1, absint( $args['per_page'] ) );
		$offset    = ( max( 1, absint( $args['paged'] ) ) - 1 ) * $per_page;

		// Every filter is always present; a 0 / empty value switches it off.
		$values = array_merge(
			array( $wpdb->posts, $wpdb->users, $wpdb->posts ),
			$sa,
			array( $course_id, $course_id, $user_id, $user_id, $status, $status, $search, $like, $like, $like, $like )
		);

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- The IN() list gets one %d per ID (array_fill); the IDs are passed as an array, which the sniff cannot count.
		$total = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i e LEFT JOIN %i u ON u.ID = e.post_author LEFT JOIN %i c ON c.ID = e.post_parent
				 WHERE e.post_type = 'cvlms_enrollment' AND e.post_status NOT IN ('trash', 'auto-draft')
				 AND ( %d = 1 OR e.post_parent IN (" . implode( ', ', array_fill( 0, count( $scope_ids ), '%d' ) ) . ") )
				 AND ( %d = 0 OR e.post_parent = %d )
				 AND ( %d = 0 OR e.post_author = %d )
				 AND ( %s = '' OR e.post_status = %s )
				 AND ( %s = '' OR u.user_email LIKE %s OR u.display_name LIKE %s OR u.user_login LIKE %s OR c.post_title LIKE %s )",
				$values
			)
		);
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT e.ID, e.post_status, e.post_date, e.post_author AS user_id, e.post_parent AS course_id, u.display_name, u.user_email, c.post_title AS course_title
				 FROM %i e LEFT JOIN %i u ON u.ID = e.post_author LEFT JOIN %i c ON c.ID = e.post_parent
				 WHERE e.post_type = 'cvlms_enrollment' AND e.post_status NOT IN ('trash', 'auto-draft')
				 AND ( %d = 1 OR e.post_parent IN (" . implode( ', ', array_fill( 0, count( $scope_ids ), '%d' ) ) . ") )
				 AND ( %d = 0 OR e.post_parent = %d )
				 AND ( %d = 0 OR e.post_author = %d )
				 AND ( %s = '' OR e.post_status = %s )
				 AND ( %s = '' OR u.user_email LIKE %s OR u.display_name LIKE %s OR u.user_login LIKE %s OR c.post_title LIKE %s )
				 ORDER BY e.ID DESC LIMIT %d OFFSET %d",
				array_merge( $values, array( $per_page, $offset ) )
			)
		);
		// phpcs:enable
		return array(
			'rows'  => $rows ?: array(),
			'total' => $total,
		);
	}

	/**
	 * Students (users with at least one enrollment).
	 *
	 * @param array $args scope, search, per_page, paged.
	 * @return array{rows: array, total: int}
	 */
	public static function students( array $args ): array {
		global $wpdb;
		$args = wp_parse_args(
			$args,
			array(
				'scope'    => null,
				'search'   => '',
				'per_page' => 20,
				'paged'    => 1,
			)
		);
		$scope_ids = CVLMS_Helpers::id_list( (array) $args['scope'] );
		$sa        = array_merge( array( null === $args['scope'] ? 1 : 0 ), $scope_ids );
		$search   = trim( (string) $args['search'] );
		$like     = '%' . $wpdb->esc_like( $search ) . '%';
		$per_page = max( 1, absint( $args['per_page'] ) );
		$offset   = ( max( 1, absint( $args['paged'] ) ) - 1 ) * $per_page;

		$values = array_merge( array( $wpdb->posts, $wpdb->users ), $sa, array( $search, $like, $like, $like ) );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- The IN() list gets one %d per ID (array_fill); the IDs are passed as an array, which the sniff cannot count.
		$total = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(DISTINCT e.post_author) FROM %i e JOIN %i u ON u.ID = e.post_author
				 WHERE e.post_type = 'cvlms_enrollment' AND e.post_status <> 'trash'
				 AND ( %d = 1 OR e.post_parent IN (" . implode( ', ', array_fill( 0, count( $scope_ids ), '%d' ) ) . ") )
				 AND ( %s = '' OR u.user_email LIKE %s OR u.display_name LIKE %s OR u.user_login LIKE %s )",
				$values
			)
		);
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT u.ID, u.display_name, u.user_email, u.user_registered,
					SUM(CASE WHEN e.post_status = 'cvlms-active' THEN 1 ELSE 0 END) AS active_courses,
					COUNT(e.ID) AS total_enrollments, MAX(e.post_date) AS last_enrolled
				 FROM %i e JOIN %i u ON u.ID = e.post_author
				 WHERE e.post_type = 'cvlms_enrollment' AND e.post_status <> 'trash'
				 AND ( %d = 1 OR e.post_parent IN (" . implode( ', ', array_fill( 0, count( $scope_ids ), '%d' ) ) . ") )
				 AND ( %s = '' OR u.user_email LIKE %s OR u.display_name LIKE %s OR u.user_login LIKE %s )
				 GROUP BY u.ID, u.display_name, u.user_email, u.user_registered ORDER BY last_enrolled DESC LIMIT %d OFFSET %d",
				array_merge( $values, array( $per_page, $offset ) )
			)
		);
		// phpcs:enable
		return array(
			'rows'  => $rows ?: array(),
			'total' => $total,
		);
	}

	/**
	 * Recent activity feed: enrollments, completions, certificates, attempts.
	 *
	 * @param int[]|null $scope Scope.
	 * @param int        $limit Limit.
	 */
	public static function activity( ?array $scope, int $limit = 8 ): array {
		$items = array();
		foreach ( self::enrollments(
			array(
				'scope'    => $scope,
				'per_page' => $limit,
			)
		)['rows'] as $r ) {
			$items[] = array(
				'type'   => 'enroll',
				'time'   => strtotime( (string) $r->post_date ),
				'user'   => (string) $r->display_name,
				'uid'    => (int) $r->user_id,
				'course' => (string) $r->course_title,
			);
		}
		foreach ( CVLMS_Quizzes::query_attempts(
			array(
				'course_ids' => $scope,
				'per_page'   => $limit,
			)
		)['rows'] as $r ) {
			$items[] = array(
				'type'   => 'pass' === $r->result ? 'quiz_pass' : 'quiz_fail',
				'time'   => strtotime( (string) $r->ended_at ),
				'user'   => (string) $r->display_name,
				'uid'    => (int) $r->user_id,
				'course' => (string) $r->quiz_title,
			);
		}
		foreach ( CVLMS_Certificates::query(
			array(
				'course_ids' => $scope,
				'per_page'   => $limit,
			)
		)['rows'] as $r ) {
			$items[] = array(
				'type'   => 'cert',
				'time'   => strtotime( (string) $r->issued_at ),
				'user'   => (string) $r->display_name,
				'uid'    => (int) $r->user_id,
				'course' => (string) $r->course_title,
			);
		}
		usort(
			$items,
			static function ( $a, $b ) {
				return $b['time'] <=> $a['time'];
			}
		);
		return array_slice( $items, 0, $limit );
	}
}
