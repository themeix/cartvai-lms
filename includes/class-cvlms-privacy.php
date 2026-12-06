<?php
/**
 * Personal data export/erase (Tools → Export/Erase Personal Data).
 *
 * @package CartVai_LMS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Privacy integration.
 */
class CVLMS_Privacy {

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
		add_action( 'admin_init', array( __CLASS__, 'privacy_policy_content' ) );
	}

	/**
	 * Suggested privacy policy text.
	 */
	public static function privacy_policy_content(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		wp_add_privacy_policy_content(
			__( 'CartVai LMS', 'cartvai-lms' ),
			'<p>' . esc_html__( 'When you enroll in a course we store your enrollments, lesson progress, quiz attempts (including the IP address used), course questions, reviews and certificates. Certificate verification pages show your display name and course title to anyone with the verification ID.', 'cartvai-lms' ) . '</p>'
		);
	}

	/**
	 * Register exporter.
	 *
	 * @param array $exporters Exporters.
	 */
	public static function register_exporter( array $exporters ): array {
		$exporters['cartvai-lms'] = array(
			'exporter_friendly_name' => __( 'CartVai LMS', 'cartvai-lms' ),
			'callback'               => array( __CLASS__, 'export' ),
		);
		return $exporters;
	}

	/**
	 * Register eraser.
	 *
	 * @param array $erasers Erasers.
	 */
	public static function register_eraser( array $erasers ): array {
		$erasers['cartvai-lms'] = array(
			'eraser_friendly_name' => __( 'CartVai LMS', 'cartvai-lms' ),
			'callback'             => array( __CLASS__, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * Export LMS data for an email address.
	 *
	 * @param string $email Email.
	 */
	public static function export( string $email ): array {
		$user = get_user_by( 'email', $email );
		$data = array();
		if ( ! $user ) {
			return array(
				'data' => $data,
				'done' => true,
			);
		}
		$uid = (int) $user->ID;

		foreach ( CVLMS_Enrollment::get_user_course_ids( $uid ) as $course_id ) {
			$p      = CVLMS_Progress::get_course_progress( $course_id, $uid );
			$data[] = array(
				'group_id'    => 'cvlms-enrollments',
				'group_label' => __( 'Course enrollments', 'cartvai-lms' ),
				'item_id'     => 'cvlms-enrollment-' . $course_id,
				'data'        => array(
					array(
						'name'  => __( 'Course', 'cartvai-lms' ),
						'value' => get_the_title( $course_id ),
					),
					array(
						'name'  => __( 'Progress', 'cartvai-lms' ),
						'value' => $p['percent'] . '%',
					),
				),
			);
		}

		$attempts = CVLMS_Quizzes::query_attempts(
			array(
				'user_id'  => $uid,
				'per_page' => 500,
			)
		);
		foreach ( $attempts['rows'] as $row ) {
			$data[] = array(
				'group_id'    => 'cvlms-quiz-attempts',
				'group_label' => __( 'Quiz attempts', 'cartvai-lms' ),
				'item_id'     => 'cvlms-attempt-' . $row->attempt_id,
				'data'        => array(
					array(
						'name'  => __( 'Quiz', 'cartvai-lms' ),
						'value' => (string) $row->quiz_title,
					),
					array(
						'name'  => __( 'Score', 'cartvai-lms' ),
						'value' => $row->earned_marks . ' / ' . $row->total_marks,
					),
					array(
						'name'  => __( 'Date', 'cartvai-lms' ),
						'value' => (string) $row->ended_at,
					),
					array(
						'name'  => __( 'IP address', 'cartvai-lms' ),
						'value' => (string) $row->attempt_ip,
					),
				),
			);
		}

		foreach ( CVLMS_Certificates::get_user_certificates( $uid ) as $cert ) {
			$data[] = array(
				'group_id'    => 'cvlms-certificates',
				'group_label' => __( 'Certificates', 'cartvai-lms' ),
				'item_id'     => 'cvlms-cert-' . $cert->id,
				'data'        => array(
					array(
						'name'  => __( 'Course', 'cartvai-lms' ),
						'value' => (string) $cert->course_title,
					),
					array(
						'name'  => __( 'Verification ID', 'cartvai-lms' ),
						'value' => (string) $cert->cert_code,
					),
				),
			);
		}

		$qa = CVLMS_Engagement::query_qa(
			array(
				'user_id'  => $uid,
				'per_page' => 500,
			)
		);
		foreach ( $qa['rows'] as $row ) {
			$data[] = array(
				'group_id'    => 'cvlms-qa',
				'group_label' => __( 'Course questions', 'cartvai-lms' ),
				'item_id'     => 'cvlms-qa-' . $row->id,
				'data'        => array(
					array(
						'name'  => __( 'Question', 'cartvai-lms' ),
						'value' => (string) $row->content,
					),
				),
			);
		}

		return array(
			'data' => $data,
			'done' => true,
		);
	}

	/**
	 * Erase LMS personal data. Enrollments are kept (they are purchase records)
	 * but progress, attempts, Q&A and certificates are removed.
	 *
	 * @param string $email Email.
	 */
	public static function erase( string $email ): array {
		$user = get_user_by( 'email', $email );
		if ( ! $user ) {
			return array(
				'items_removed'  => false,
				'items_retained' => false,
				'messages'       => array(),
				'done'           => true,
			);
		}
		global $wpdb;
		$uid     = (int) $user->ID;
		$removed = 0;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$removed += (int) $wpdb->delete( CVLMS_Install::table_name( 'progress' ), array( 'user_id' => $uid ), array( '%d' ) );
		CVLMS_Progress::flush_cache();
		$removed += (int) $wpdb->delete( CVLMS_Install::table_name( 'quiz_attempt_answers' ), array( 'user_id' => $uid ), array( '%d' ) );
		$removed += (int) $wpdb->delete( CVLMS_Install::table_name( 'quiz_attempts' ), array( 'user_id' => $uid ), array( '%d' ) );
		$removed += (int) $wpdb->delete( CVLMS_Install::table_name( 'qa' ), array( 'user_id' => $uid ), array( '%d' ) );
		$removed += (int) $wpdb->delete( CVLMS_Install::table_name( 'certificates' ), array( 'user_id' => $uid ), array( '%d' ) );
		// phpcs:enable
		delete_user_meta( $uid, '_cvlms_last_item' );

		return array(
			'items_removed'  => $removed > 0,
			'items_retained' => true,
			'messages'       => array( __( 'Course enrollments were kept because they are linked to orders.', 'cartvai-lms' ) ),
			'done'           => true,
		);
	}
}
