<?php
/**
 * Enrollments and CartVai Ecommerce order sync.
 *
 * Enrollments are `cvlms_enrollment` posts: post_author = student, post_parent = course,
 * post_status = cvlms-active | cvlms-pending | cvlms-cancelled.
 *
 * @package CartVai_LMS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Enrollment service.
 */
class CVLMS_Enrollment {

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_action( 'template_redirect', array( __CLASS__, 'handle_enroll_request' ) );
		add_action( 'cartvai_after_order_created', array( __CLASS__, 'on_order_created' ), 10, 2 );
		add_action( 'cartvai_after_status_change', array( __CLASS__, 'on_order_status_change' ), 10, 3 );
		add_filter( 'cartvai_product_needs_shipping', array( __CLASS__, 'course_product_needs_no_shipping' ), 10, 2 );
	}

	/**
	 * Course products are delivered online: CartVai checkout skips shipping for them.
	 *
	 * @param bool $needs      Whether the product needs shipping.
	 * @param int  $product_id Product ID.
	 * @return bool
	 */
	public static function course_product_needs_no_shipping( $needs, $product_id ) {
		static $cache = array();
		$product_id = absint( $product_id );
		if ( ! $needs || ! $product_id ) {
			return (bool) $needs;
		}
		if ( ! isset( $cache[ $product_id ] ) ) {
			$cache[ $product_id ] = ! empty( self::get_courses_by_product_id( $product_id ) );
		}
		return ! $cache[ $product_id ];
	}

	/**
	 * Order statuses that grant access.
	 *
	 * @return string[]
	 */
	public static function get_enroll_statuses(): array {
		$saved = CVLMS_Settings::get( 'enroll_statuses', array() );
		return is_array( $saved ) && ! empty( $saved ) ? $saved : array( 'confirmed', 'processing', 'delivered' );
	}

	/**
	 * Order statuses that revoke order-linked access.
	 *
	 * @return string[]
	 */
	public static function get_revoke_statuses(): array {
		return (array) apply_filters( 'cvlms_revoke_order_statuses', array( 'cancelled', 'returned', 'fraud', 'refunded' ) );
	}

	/**
	 * Whether a user can access a course's paid content.
	 * Managers and the course author always can; students need an active enrollment
	 * in a published course.
	 *
	 * @param int $course_id Course ID.
	 * @param int $user_id   User ID (0 = current).
	 */
	public static function is_enrolled( int $course_id, int $user_id = 0 ): bool {
		$user_id = $user_id ?: get_current_user_id();
		if ( $user_id <= 0 || $course_id <= 0 || 'cvlms_course' !== get_post_type( $course_id ) ) {
			return false;
		}
		if ( CVLMS_Permissions::can_manage_course( $course_id, $user_id ) ) {
			return true;
		}
		if ( 'publish' !== get_post_status( $course_id ) ) {
			return false;
		}
		$enrollment = self::get_enrollment( $course_id, $user_id );
		return $enrollment && 'cvlms-active' === $enrollment->post_status;
	}

	/**
	 * Latest enrollment record for a user/course pair.
	 *
	 * @param int $course_id Course ID.
	 * @param int $user_id   User ID.
	 */
	public static function get_enrollment( int $course_id, int $user_id ): ?WP_Post {
		global $wpdb;
		$id = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT ID FROM %i
				 WHERE post_type = 'cvlms_enrollment' AND post_parent = %d AND post_author = %d AND post_status <> 'trash'
				 ORDER BY ID DESC LIMIT 1",
				$wpdb->posts,
				$course_id,
				$user_id
			)
		);
		return $id ? get_post( $id ) : null;
	}

	/**
	 * Unix timestamp of enrollment (GMT), 0 when not enrolled.
	 *
	 * @param int $course_id Course ID.
	 * @param int $user_id   User ID.
	 */
	public static function get_enrolled_timestamp( int $course_id, int $user_id ): int {
		$enrollment = self::get_enrollment( $course_id, $user_id );
		if ( ! $enrollment ) {
			return 0;
		}
		$activated = (string) get_post_meta( $enrollment->ID, '_cvlms_activated_at', true );
		$date      = '' !== $activated ? $activated : $enrollment->post_date_gmt;
		return (int) strtotime( $date . ' UTC' );
	}

	/**
	 * Active enrolled course IDs (published courses only).
	 *
	 * @param int $user_id User ID.
	 * @return int[]
	 */
	public static function get_user_course_ids( int $user_id ): array {
		if ( $user_id <= 0 ) {
			return array();
		}
		global $wpdb;
		$ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT p.post_parent FROM %i p
				 JOIN %i c ON c.ID = p.post_parent AND c.post_type = 'cvlms_course' AND c.post_status = 'publish'
				 WHERE p.post_type = 'cvlms_enrollment' AND p.post_author = %d AND p.post_status = 'cvlms-active'
				 GROUP BY p.post_parent ORDER BY MAX(p.ID) DESC",
				$wpdb->posts,
				$wpdb->posts,
				$user_id
			)
		);
		return array_map( 'absint', $ids );
	}

	/**
	 * Active student count for a course.
	 *
	 * @param int $course_id Course ID.
	 */
	public static function get_course_student_count( int $course_id ): int {
		global $wpdb;
		return (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT COUNT(DISTINCT post_author) FROM %i
				 WHERE post_type = 'cvlms_enrollment' AND post_parent = %d AND post_status = 'cvlms-active'",
				$wpdb->posts,
				$course_id
			)
		);
	}

	/**
	 * Active student IDs for a course.
	 *
	 * @param int $course_id Course ID.
	 * @return int[]
	 */
	public static function get_course_student_ids( int $course_id ): array {
		global $wpdb;
		return array_map(
			'absint',
			$wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->prepare(
					"SELECT DISTINCT post_author FROM %i
					 WHERE post_type = 'cvlms_enrollment' AND post_parent = %d AND post_status = 'cvlms-active'",
					$wpdb->posts,
					$course_id
				)
			)
		);
	}

	/**
	 * Enroll (or re-activate) a user. Idempotent.
	 *
	 * @param int $course_id  Course ID.
	 * @param int $user_id    User ID.
	 * @param int $order_id   Linked order.
	 * @param int $product_id Linked product.
	 * @return int Enrollment ID, 0 on failure.
	 */
	public static function enroll_user( int $course_id, int $user_id, int $order_id = 0, int $product_id = 0 ): int {
		if ( $course_id <= 0 || $user_id <= 0 || 'cvlms_course' !== get_post_type( $course_id ) || ! get_userdata( $user_id ) ) {
			return 0;
		}

		$existing   = self::get_enrollment( $course_id, $user_id );
		$was_active = $existing && 'cvlms-active' === $existing->post_status;

		if ( $existing ) {
			$enroll_id = (int) $existing->ID;
			if ( ! $was_active ) {
				wp_update_post(
					array(
						'ID'          => $enroll_id,
						'post_status' => 'cvlms-active',
					)
				);
				update_post_meta( $enroll_id, '_cvlms_activated_at', gmdate( 'Y-m-d H:i:s' ) );
			}
		} else {
			$enroll_id = wp_insert_post(
				array(
					'post_type'   => 'cvlms_enrollment',
					/* translators: 1: user ID, 2: course ID. */
					'post_title'  => sprintf( __( 'Enrollment – User #%1$d – Course #%2$d', 'cartvai-lms' ), $user_id, $course_id ),
					'post_status' => 'cvlms-active',
					'post_author' => $user_id,
					'post_parent' => $course_id,
				),
				true
			);
			if ( is_wp_error( $enroll_id ) || ! $enroll_id ) {
				return 0;
			}
			$enroll_id = (int) $enroll_id;
		}

		if ( $order_id > 0 ) {
			update_post_meta( $enroll_id, '_cvlms_order_id', $order_id );
		}
		if ( $product_id > 0 ) {
			update_post_meta( $enroll_id, '_cvlms_product_id', $product_id );
		}

		if ( ! $was_active ) {
			/**
			 * Fires after a user gains access to a course.
			 *
			 * @param int $user_id   User ID.
			 * @param int $course_id Course ID.
			 * @param int $enroll_id Enrollment ID.
			 */
			do_action( 'cvlms_user_enrolled', $user_id, $course_id, $enroll_id );
			CVLMS_Emails::enrollment( $user_id, $course_id );
		}

		return $enroll_id;
	}

	/**
	 * Change an enrollment's status.
	 *
	 * @param int    $enrollment_id Enrollment ID.
	 * @param string $status        cvlms-active|cvlms-pending|cvlms-cancelled.
	 */
	public static function set_status( int $enrollment_id, string $status ): bool {
		if ( 'cvlms_enrollment' !== get_post_type( $enrollment_id ) || ! array_key_exists( $status, CVLMS_Post_Types::enrollment_statuses() ) ) {
			return false;
		}
		$post = get_post( $enrollment_id );
		if ( 'cvlms-active' === $status && $post && 'cvlms-active' !== $post->post_status ) {
			return self::enroll_user( (int) $post->post_parent, (int) $post->post_author ) > 0;
		}
		$res = wp_update_post(
			array(
				'ID'          => $enrollment_id,
				'post_status' => $status,
			)
		);
		if ( 'cvlms-cancelled' === $status && $post ) {
			do_action( 'cvlms_enrollment_cancelled', (int) $post->post_author, (int) $post->post_parent, $enrollment_id );
		}
		return ! is_wp_error( $res ) && $res > 0;
	}

	/**
	 * Delete an enrollment permanently.
	 *
	 * @param int $enrollment_id Enrollment ID.
	 */
	public static function delete( int $enrollment_id ): bool {
		if ( 'cvlms_enrollment' !== get_post_type( $enrollment_id ) ) {
			return false;
		}
		return (bool) wp_delete_post( $enrollment_id, true );
	}

	/**
	 * Front-end "Enroll / Buy" request (`?cvlms_enroll=<course_id>&_wpnonce=...`).
	 */
	public static function handle_enroll_request(): void {
		if ( empty( $_GET['cvlms_enroll'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$course_id = absint( wp_unslash( $_GET['cvlms_enroll'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'cvlms_course' !== get_post_type( $course_id ) || 'publish' !== get_post_status( $course_id ) ) {
			return;
		}
		$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'cvlms_enroll_' . $course_id ) ) {
			wp_safe_redirect( get_permalink( $course_id ) );
			exit;
		}

		if ( is_user_logged_in() && self::is_enrolled( $course_id ) ) {
			wp_safe_redirect( CVLMS_Progress::get_resume_url( $course_id ) );
			exit;
		}

		$pricing = CVLMS_Helpers::get_course_pricing( $course_id );
		if ( ! $pricing['is_paid'] ) {
			if ( ! is_user_logged_in() ) {
				wp_safe_redirect( self::get_login_url( (string) get_permalink( $course_id ) ) );
				exit;
			}
			self::enroll_user( $course_id, get_current_user_id() );
			wp_safe_redirect( CVLMS_Helpers::get_first_item_url( $course_id ) );
			exit;
		}

		if ( class_exists( 'CARTVAI_Cart' ) && $pricing['product_id'] > 0 ) {
			if ( method_exists( 'CARTVAI_Cart', 'maybe_set_cart_cookie' ) ) {
				CARTVAI_Cart::maybe_set_cart_cookie();
			}
			CARTVAI_Cart::add_item( $pricing['product_id'], 1 );
			wp_safe_redirect( self::get_checkout_url() );
			exit;
		}

		wp_safe_redirect( get_permalink( $course_id ) );
		exit;
	}

	/**
	 * New order created with an already-qualifying status.
	 *
	 * @param int   $order_id Order ID.
	 * @param mixed $order    Order object.
	 */
	public static function on_order_created( $order_id, $order = null ): void {
		$status = is_object( $order ) && isset( $order->status ) ? (string) $order->status : '';
		if ( in_array( $status, self::get_enroll_statuses(), true ) ) {
			self::process_order_enrollment( (int) $order_id );
		}
	}

	/**
	 * Order status changed.
	 *
	 * @param int    $order_id   Order ID.
	 * @param string $old_status Old status.
	 * @param string $new_status New status.
	 */
	public static function on_order_status_change( $order_id, $old_status = '', $new_status = '' ): void {
		$new_status = (string) $new_status;
		if ( in_array( $new_status, self::get_enroll_statuses(), true ) ) {
			self::process_order_enrollment( (int) $order_id );
		} elseif ( in_array( $new_status, self::get_revoke_statuses(), true ) ) {
			self::revoke_order_enrollments( (int) $order_id );
		}
	}

	/**
	 * Enroll the order customer into courses linked to ordered products.
	 *
	 * @param int $order_id Order ID.
	 */
	public static function process_order_enrollment( int $order_id ): void {
		if ( ! class_exists( 'CARTVAI_Orders' ) || ! method_exists( 'CARTVAI_Orders', 'get' ) ) {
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
		foreach ( (array) $order->items as $item ) {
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
	 * Cancel enrollments created by an order.
	 *
	 * @param int $order_id Order ID.
	 */
	public static function revoke_order_enrollments( int $order_id ): void {
		$ids = get_posts(
			array(
				'post_type'      => 'cvlms_enrollment',
				'post_status'    => 'cvlms-active',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_key'       => '_cvlms_order_id', // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'     => $order_id, // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
		foreach ( $ids as $id ) {
			self::set_status( (int) $id, 'cvlms-cancelled' );
		}
	}

	/**
	 * Find or create the WordPress user for an order.
	 *
	 * @param object $order Order.
	 */
	private static function resolve_order_user_id( object $order ): int {
		if ( ! empty( $order->customer_id ) && get_userdata( (int) $order->customer_id ) ) {
			return (int) $order->customer_id;
		}
		$email = sanitize_email( (string) ( $order->email ?? '' ) );
		if ( '' === $email || ! is_email( $email ) ) {
			return 0;
		}
		$user = get_user_by( 'email', $email );
		if ( $user ) {
			return (int) $user->ID;
		}

		$username = sanitize_user( current( explode( '@', $email ) ), true );
		if ( '' === $username || username_exists( $username ) ) {
			$username = 'student_' . strtolower( wp_generate_password( 8, false ) );
		}
		$user_id = wp_insert_user(
			array(
				'user_login'   => $username,
				'user_email'   => $email,
				'user_pass'    => wp_generate_password( 20, true, true ),
				'display_name' => sanitize_text_field( (string) ( $order->customer_name ?? $username ) ),
				'role'         => get_role( 'customer' ) ? 'customer' : get_option( 'default_role', 'subscriber' ),
			)
		);
		if ( is_wp_error( $user_id ) ) {
			return 0;
		}
		// Let the student set a password.
		wp_new_user_notification( (int) $user_id, null, 'user' );
		return (int) $user_id;
	}

	/**
	 * Course IDs linked to a CartVai product.
	 *
	 * @param int $product_id Product ID.
	 * @return int[]
	 */
	public static function get_courses_by_product_id( int $product_id ): array {
		$ids = get_posts(
			array(
				'post_type'      => 'cvlms_course',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_key'       => '_cvlms_product_id', // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'     => $product_id, // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
		return array_map( 'absint', $ids );
	}

	/**
	 * CartVai checkout URL.
	 */
	public static function get_checkout_url(): string {
		if ( class_exists( 'CARTVAI_Settings' ) && method_exists( 'CARTVAI_Settings', 'get' ) ) {
			$checkout_id = (int) CARTVAI_Settings::get( 'checkout_page_id', 0 );
			if ( $checkout_id > 0 && get_permalink( $checkout_id ) ) {
				return (string) get_permalink( $checkout_id );
			}
		}
		return home_url( '/checkout/' );
	}

	/**
	 * CartVai account / login URL.
	 *
	 * @param string $redirect_to Return URL.
	 */
	public static function get_login_url( string $redirect_to = '' ): string {
		$url = '';
		if ( class_exists( 'CARTVAI_Account' ) && method_exists( 'CARTVAI_Account', 'get_account_page_url' ) ) {
			$url = (string) CARTVAI_Account::get_account_page_url();
		} elseif ( class_exists( 'CARTVAI_Settings' ) && method_exists( 'CARTVAI_Settings', 'get' ) ) {
			$account_id = (int) CARTVAI_Settings::get( 'account_page_id', 0 );
			$url        = $account_id > 0 ? (string) get_permalink( $account_id ) : '';
		}
		if ( '' === $url ) {
			return wp_login_url( $redirect_to );
		}
		return '' !== $redirect_to ? add_query_arg( 'redirect_to', rawurlencode( $redirect_to ), $url ) : $url;
	}

	/**
	 * Nonced enroll/buy URL.
	 *
	 * @param int $course_id Course ID.
	 */
	public static function get_enroll_action_url( int $course_id ): string {
		return wp_nonce_url( add_query_arg( 'cvlms_enroll', $course_id, (string) get_permalink( $course_id ) ), 'cvlms_enroll_' . $course_id );
	}
}
