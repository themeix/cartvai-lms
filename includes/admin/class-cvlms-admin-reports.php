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
	 * SQL restriction on a course column.
	 *
	 * @param int[]|null $scope  Scope.
	 * @param string     $column Column.
	 */
	private static function scope_sql( ?array $scope, string $column ): string {
		$in = CVLMS_Helpers::int_list( $scope );
		return null === $in ? '' : " AND {$column} IN ({$in})";
	}

	/**
	 * Headline numbers.
	 *
	 * @param int[]|null $scope Scope.
	 */
	public static function kpis( ?array $scope ): array {
		global $wpdb;
		$cs  = self::scope_sql( $scope, 'p.post_parent' );
		$cs2 = self::scope_sql( $scope, 'course_id' );
		$cs3 = self::scope_sql( $scope, 'ID' );
		$since_30 = gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS );
		$since_60 = gmdate( 'Y-m-d H:i:s', time() - 60 * DAY_IN_SECONDS );
		$prog_tbl = CVLMS_Install::table_name( 'progress' );
		$cert_tbl = CVLMS_Install::table_name( 'certificates' );
		$att_tbl  = CVLMS_Install::table_name( 'quiz_attempts' );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table names come from CVLMS_Install::table_name(); WHERE fragments are fixed strings, placeholders or absint() ID lists.
		$courses  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'cvlms_course' AND post_status = 'publish'{$cs3}" );
		$students = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT p.post_author) FROM {$wpdb->posts} p WHERE p.post_type = 'cvlms_enrollment' AND p.post_status = 'cvlms-active'{$cs}" );
		$new_30   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} p WHERE p.post_type = 'cvlms_enrollment' AND p.post_status = 'cvlms-active' AND p.post_date_gmt >= %s{$cs}", $since_30 ) );
		$prev_30  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} p WHERE p.post_type = 'cvlms_enrollment' AND p.post_status = 'cvlms-active' AND p.post_date_gmt >= %s AND p.post_date_gmt < %s{$cs}", $since_60, $since_30 ) );
		$certs    = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$cert_tbl} WHERE 1=1{$cs2}" );
		$attempts = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$att_tbl} WHERE 1=1{$cs2}" );
		$passed   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$att_tbl} WHERE result = 'pass'{$cs2}" );
		$active_7 = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT user_id) FROM {$prog_tbl} WHERE completed_at >= %s{$cs2}", gmdate( 'Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS ) ) );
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
		$cs    = self::scope_sql( $scope, 'p.post_parent' );
		$since = gmdate( 'Y-m-d 00:00:00', time() - ( $days - 1 ) * DAY_IN_SECONDS );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $cs is an absint() ID list from scope_sql().
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT SUBSTR(p.post_date_gmt, 1, 10) AS d, COUNT(*) AS c FROM {$wpdb->posts} p WHERE p.post_type = 'cvlms_enrollment' AND p.post_date_gmt >= %s{$cs} GROUP BY SUBSTR(p.post_date_gmt, 1, 10)", $since ) );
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
		$cs = self::scope_sql( $scope, 'c.ID' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $cs is an absint() ID list from scope_sql().
		return $wpdb->get_results( $wpdb->prepare( "SELECT c.ID, c.post_title, COUNT(DISTINCT e.post_author) AS students FROM {$wpdb->posts} c LEFT JOIN {$wpdb->posts} e ON e.post_parent = c.ID AND e.post_type = 'cvlms_enrollment' AND e.post_status = 'cvlms-active' WHERE c.post_type = 'cvlms_course' AND c.post_status = 'publish'{$cs} GROUP BY c.ID, c.post_title ORDER BY students DESC, c.ID DESC LIMIT %d", $limit ) ) ?: array();
	}

	/**
	 * Enrollment list.
	 *
	 * @param array $args scope, course_id, user_id, status, search, per_page, paged.
	 * @return array{rows: array, total: int}
	 */
	public static function enrollments( array $args ): array {
		global $wpdb;
		$args   = wp_parse_args(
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
		$where  = array( "e.post_type = 'cvlms_enrollment'", "e.post_status <> 'trash'", "e.post_status <> 'auto-draft'" );
		$params = array();
		$in     = CVLMS_Helpers::int_list( $args['scope'] );
		if ( null !== $in ) {
			$where[] = "e.post_parent IN ({$in})";
		}
		if ( absint( $args['course_id'] ) ) {
			$where[]  = 'e.post_parent = %d';
			$params[] = absint( $args['course_id'] );
		}
		if ( absint( $args['user_id'] ) ) {
			$where[]  = 'e.post_author = %d';
			$params[] = absint( $args['user_id'] );
		}
		if ( array_key_exists( $args['status'], CVLMS_Post_Types::enrollment_statuses() ) ) {
			$where[]  = 'e.post_status = %s';
			$params[] = $args['status'];
		}
		if ( '' !== trim( (string) $args['search'] ) ) {
			$like     = '%' . $wpdb->esc_like( trim( (string) $args['search'] ) ) . '%';
			$where[]  = '(u.user_email LIKE %s OR u.display_name LIKE %s OR u.user_login LIKE %s OR c.post_title LIKE %s)';
			$params   = array_merge( $params, array( $like, $like, $like, $like ) );
		}
		$w        = implode( ' AND ', $where );
		$join     = "LEFT JOIN {$wpdb->users} u ON u.ID = e.post_author LEFT JOIN {$wpdb->posts} c ON c.ID = e.post_parent";
		$per_page = max( 1, absint( $args['per_page'] ) );
		$offset   = ( max( 1, absint( $args['paged'] ) ) - 1 ) * $per_page;

		// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table names come from CVLMS_Install::table_name(); WHERE fragments are fixed strings, placeholders or absint() ID lists.
		$count_sql = "SELECT COUNT(*) FROM {$wpdb->posts} e {$join} WHERE {$w}";
		$total     = (int) ( $params ? $wpdb->get_var( $wpdb->prepare( $count_sql, $params ) ) : $wpdb->get_var( $count_sql ) );
		$rows      = $wpdb->get_results( $wpdb->prepare( "SELECT e.ID, e.post_status, e.post_date, e.post_author AS user_id, e.post_parent AS course_id, u.display_name, u.user_email, c.post_title AS course_title FROM {$wpdb->posts} e {$join} WHERE {$w} ORDER BY e.ID DESC LIMIT %d OFFSET %d", array_merge( $params, array( $per_page, $offset ) ) ) );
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
		$args   = wp_parse_args(
			$args,
			array(
				'scope'    => null,
				'search'   => '',
				'per_page' => 20,
				'paged'    => 1,
			)
		);
		$where  = array( "e.post_type = 'cvlms_enrollment'", "e.post_status <> 'trash'" );
		$params = array();
		$in     = CVLMS_Helpers::int_list( $args['scope'] );
		if ( null !== $in ) {
			$where[] = "e.post_parent IN ({$in})";
		}
		if ( '' !== trim( (string) $args['search'] ) ) {
			$like    = '%' . $wpdb->esc_like( trim( (string) $args['search'] ) ) . '%';
			$where[] = '(u.user_email LIKE %s OR u.display_name LIKE %s OR u.user_login LIKE %s)';
			$params  = array_merge( $params, array( $like, $like, $like ) );
		}
		$w        = implode( ' AND ', $where );
		$per_page = max( 1, absint( $args['per_page'] ) );
		$offset   = ( max( 1, absint( $args['paged'] ) ) - 1 ) * $per_page;

		// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table names come from CVLMS_Install::table_name(); WHERE fragments are fixed strings, placeholders or absint() ID lists.
		$base      = "FROM {$wpdb->posts} e JOIN {$wpdb->users} u ON u.ID = e.post_author WHERE {$w}";
		$count_sql = "SELECT COUNT(DISTINCT e.post_author) {$base}";
		$total     = (int) ( $params ? $wpdb->get_var( $wpdb->prepare( $count_sql, $params ) ) : $wpdb->get_var( $count_sql ) );
		$rows      = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT u.ID, u.display_name, u.user_email, u.user_registered,
					SUM(CASE WHEN e.post_status = 'cvlms-active' THEN 1 ELSE 0 END) AS active_courses,
					COUNT(e.ID) AS total_enrollments, MAX(e.post_date) AS last_enrolled
				 {$base} GROUP BY u.ID, u.display_name, u.user_email, u.user_registered ORDER BY last_enrolled DESC LIMIT %d OFFSET %d",
				array_merge( $params, array( $per_page, $offset ) )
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
