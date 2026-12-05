<?php
/**
 * Enrollment management & CartVai Ecommerce checkout/order sync.
 *
 * Pure CartVai LMS (`cv_enrollment`) with zero legacy lesson-completion bloat.
 *
 * @package CartVai_LMS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CBLMS_Enrollment {

	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'handle_enroll_request' ) );
		add_action( 'cartvai_after_order_created', array( __CLASS__, 'on_order_created' ), 10, 2 );
		add_action( 'cartvai_after_status_change', array( __CLASS__, 'on_order_status_change' ), 10, 3 );
	}

	/**
	 * Order statuses that grant course access.
	 *
	 * @return string[]
	 */
	public static function get_enroll_statuses(): array {
		$saved = get_option( 'cblms_enroll_statuses', array( 'confirmed', 'processing', 'delivered' ) );
		return is_array( $saved ) && ! empty( $saved ) ? $saved : array( 'confirmed', 'processing', 'delivered' );
	}

	/**
	 * Order statuses that revoke order-linked course access.
	 *
	 * @return string[]
	 */
	public static function get_revoke_statuses(): array {
		return array( 'cancelled', 'returned', 'fraud' );
	}

	/**
	 * Check if a user is enrolled in a course (or is site admin).
	 */
	public static function is_enrolled( int $course_id, int $user_id = 0 ): bool {
		if ( ! $user_id ) {
			$user_id = get_current_user_id();
		}
		if ( $user_id <= 0 || $course_id <= 0 ) {
			return false;
		}
		if ( user_can( $user_id, 'manage_options' ) ) {
			return true;
		}

		global $wpdb;
		$found = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts}
				 WHERE post_type = 'cv_enrollment'
				   AND post_parent = %d
				   AND post_author = %d
				   AND post_status = 'completed'
				 LIMIT 1",
				$course_id,
				$user_id
			)
		);

		return ! empty( $found );
	}

	/**
	 * Return all active enrolled course IDs for a user.
	 *
	 * @return int[]
	 */
	public static function get_user_course_ids( int $user_id ): array {
		if ( $user_id <= 0 ) {
			return array();
		}
		global $wpdb;
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT p.post_parent
				 FROM {$wpdb->posts} p
				 JOIN {$wpdb->posts} c ON c.ID = p.post_parent AND c.post_type = 'cv_course' AND c.post_status = 'publish'
				 WHERE p.post_type = 'cv_enrollment'
				   AND p.post_author = %d
				   AND p.post_status = 'completed'
				 ORDER BY p.ID DESC",
				$user_id
			)
		);
		return array_map( 'absint', $ids );
	}

	/**
	 * Count active enrolled students for a course.
	 */
	public static function get_course_student_count( int $course_id ): int {
		global $wpdb;
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(DISTINCT post_author) FROM {$wpdb->posts}
				 WHERE post_type = 'cv_enrollment' AND post_parent = %d AND post_status = 'completed'",
				$course_id
			)
		);
	}

	/**
	 * Enroll a user in a course (idempotent).
	 */
	public static function enroll_user( int $course_id, int $user_id, int $order_id = 0, int $product_id = 0 ): int {
		if ( $course_id <= 0 || $user_id <= 0 || 'cv_course' !== get_post_type( $course_id ) ) {
			return 0;
		}

		global $wpdb;
		$existing_id = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts}
				 WHERE post_type = 'cv_enrollment'
				   AND post_parent = %d
				   AND post_author = %d
				 ORDER BY ID DESC LIMIT 1",
				$course_id,
				$user_id
			)
		);

		if ( $existing_id > 0 ) {
			if ( 'completed' !== get_post_status( $existing_id ) ) {
				wp_update_post( array( 'ID' => $existing_id, 'post_status' => 'completed' ) );
			}
			if ( $order_id > 0 ) {
				update_post_meta( $existing_id, '_cblms_order_id', $order_id );
			}
			if ( $product_id > 0 ) {
				update_post_meta( $existing_id, '_cblms_product_id', $product_id );
			}
			return $existing_id;
		}

		$enroll_id = wp_insert_post(
			array(
				'post_type'   => 'cv_enrollment',
				'post_title'  => sprintf( 'Enrollment - User #%d - Course #%d', $user_id, $course_id ),
				'post_status' => 'completed',
				'post_author' => $user_id,
				'post_parent' => $course_id,
			)
		);

		if ( is_wp_error( $enroll_id ) || ! $enroll_id ) {
			return 0;
		}

		if ( $order_id > 0 ) {
			update_post_meta( $enroll_id, '_cblms_order_id', $order_id );
		}
		if ( $product_id > 0 ) {
			update_post_meta( $enroll_id, '_cblms_product_id', $product_id );
		}

		return (int) $enroll_id;
	}

	/**
	 * Cancel an enrollment record.
	 */
	public static function cancel_enrollment( int $enrollment_id ): bool {
		if ( $enrollment_id <= 0 || 'cv_enrollment' !== get_post_type( $enrollment_id ) ) {
			return false;
		}
		$res = wp_update_post( array( 'ID' => $enrollment_id, 'post_status' => 'cancelled' ) );
		return ! is_wp_error( $res ) && $res > 0;
	}

	/**
	 * Handle frontend "Enroll / Buy Course" request (`?cblms_enroll=<course_id>`).
	 */
	public static function handle_enroll_request(): void {
		if ( empty( $_GET['cblms_enroll'] ) ) {
			return;
		}
		$course_id = absint( wp_unslash( $_GET['cblms_enroll'] ) );
		if ( $course_id <= 0 || 'cv_course' !== get_post_type( $course_id ) ) {
			return;
		}

		$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, 'cblms_enroll_' . $course_id ) ) {
			return;
		}

		if ( is_user_logged_in() && self::is_enrolled( $course_id ) ) {
			wp_safe_redirect( CBLMS_Helpers::get_first_item_url( $course_id ) );
			exit;
		}

		$pricing = CBLMS_Helpers::get_course_pricing( $course_id );
		if ( ! $pricing['is_paid'] ) {
			if ( ! is_user_logged_in() ) {
				wp_safe_redirect( self::get_login_url( get_permalink( $course_id ) ) );
				exit;
			}
			self::enroll_user( $course_id, get_current_user_id() );
			wp_safe_redirect( CBLMS_Helpers::get_first_item_url( $course_id ) );
			exit;
		}

		if ( class_exists( 'CARTVAI_Cart' ) && $pricing['product_id'] > 0 ) {
			CARTVAI_Cart::maybe_set_cart_cookie();
			CARTVAI_Cart::add_item( $pricing['product_id'], 1 );
			wp_safe_redirect( self::get_checkout_url() );
			exit;
		}
	}

	/**
	 * React to newly created CartVai orders if status already qualifies for enrollment.
	 */
	public static function on_order_created( int $order_id, $order ): void {
		$status = is_object( $order ) && isset( $order->status ) ? (string) $order->status : '';
		if ( in_array( $status, self::get_enroll_statuses(), true ) ) {
			self::process_order_enrollment( $order_id );
		}
	}

	/**
	 * Sync course enrollment when a CartVai order status changes.
	 */
	public static function on_order_status_change( int $order_id, string $old_status, string $new_status ): void {
		if ( in_array( $new_status, self::get_enroll_statuses(), true ) ) {
			self::process_order_enrollment( $order_id );
			return;
		}
		if ( in_array( $new_status, self::get_revoke_statuses(), true ) ) {
			self::revoke_order_enrollments( $order_id );
		}
	}

	/**
	 * Enroll order customer into courses linked to ordered CartVai products.
	 */
	public static function process_order_enrollment( int $order_id ): void {
		if ( ! class_exists( 'CARTVAI_Orders' ) ) {
			return;
		}
		$order = CARTVAI_Orders::get( $order_id );
		if ( ! $order || empty( $order->items ) ) {
			return;
		}

		$user_id = self::resolve_order_user_id( $order );
		if ( $user_id <= 0 ) {
			return;
		}

		foreach ( $order->items as $item ) {
			$product_id = absint( $item->product_id ?? 0 );
			if ( $product_id <= 0 ) {
				continue;
			}
			foreach ( self::get_courses_by_product_id( $product_id ) as $course_id ) {
				self::enroll_user( $course_id, $user_id, $order_id, $product_id );
			}
		}
	}

	/**
	 * Cancel enrollments created by a refunded/cancelled CartVai order.
	 */
	public static function revoke_order_enrollments( int $order_id ): void {
		$enrollments = get_posts(
			array(
				'post_type'      => 'cv_enrollment',
				'post_status'    => 'completed',
				'posts_per_page' => -1,
				'meta_key'       => '_cblms_order_id',
				'meta_value'     => $order_id,
				'fields'         => 'ids',
			)
		);

		foreach ( $enrollments as $enroll_id ) {
			self::cancel_enrollment( (int) $enroll_id );
		}
	}

	/**
	 * Find or create a WordPress user for a CartVai order.
	 */
	private static function resolve_order_user_id( object $order ): int {
		if ( ! empty( $order->customer_id ) && get_userdata( (int) $order->customer_id ) ) {
			return (int) $order->customer_id;
		}

		$email = sanitize_email( (string) ( $order->email ?? '' ) );
		if ( '' !== $email && is_email( $email ) ) {
			$user = get_user_by( 'email', $email );
			if ( $user ) {
				return (int) $user->ID;
			}

			$username = sanitize_user( current( explode( '@', $email ) ), true );
			if ( '' === $username || username_exists( $username ) ) {
				$username = 'student_' . substr( md5( $email . wp_rand() ), 0, 8 );
			}
			$user_id = wp_insert_user(
				array(
					'user_login'   => $username,
					'user_email'   => $email,
					'user_pass'    => wp_generate_password( 16, true ),
					'display_name' => sanitize_text_field( (string) ( $order->customer_name ?? $username ) ),
					'role'         => get_role( 'customer' ) ? 'customer' : 'subscriber',
				)
			);
			if ( ! is_wp_error( $user_id ) ) {
				return (int) $user_id;
			}
		}

		return 0;
	}

	/**
	 * Find all course IDs linked to a CartVai product ID.
	 *
	 * @return int[]
	 */
	public static function get_courses_by_product_id( int $product_id ): array {
		$ids = get_posts(
			array(
				'post_type'      => 'cv_course',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_key'       => '_cblms_product_id',
				'meta_value'     => $product_id,
			)
		);
		return array_map( 'absint', $ids );
	}

	/**
	 * Resolve CartVai Checkout URL.
	 */
	public static function get_checkout_url(): string {
		if ( class_exists( 'CARTVAI_Settings' ) ) {
			$checkout_id = (int) CARTVAI_Settings::get( 'checkout_page_id', 0 );
			if ( $checkout_id > 0 ) {
				$url = get_permalink( $checkout_id );
				if ( $url ) {
					return $url;
				}
			}
		}
		return home_url( '/checkout/' );
	}

	/**
	 * Resolve CartVai Account / Login URL.
	 */
	public static function get_login_url( string $redirect_to = '' ): string {
		$url = '';
		if ( class_exists( 'CARTVAI_Account' ) && method_exists( 'CARTVAI_Account', 'get_page_url' ) ) {
			$url = (string) CARTVAI_Account::get_page_url();
		} elseif ( class_exists( 'CARTVAI_Settings' ) ) {
			$account_id = (int) CARTVAI_Settings::get( 'account_page_id', 0 );
			if ( $account_id > 0 ) {
				$url = (string) get_permalink( $account_id );
			}
		}
		if ( '' === $url ) {
			$url = wp_login_url( $redirect_to );
		} elseif ( '' !== $redirect_to ) {
			$url = add_query_arg( 'redirect_to', rawurlencode( $redirect_to ), $url );
		}
		return $url;
	}

	/**
	 * Build direct enroll / buy URL for a course.
	 */
	public static function get_enroll_action_url( int $course_id ): string {
		return wp_nonce_url(
			add_query_arg( 'cblms_enroll', $course_id, get_permalink( $course_id ) ),
			'cblms_enroll_' . $course_id
		);
	}
}
