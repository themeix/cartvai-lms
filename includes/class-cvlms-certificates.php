<?php
/**
 * Certificates: eligibility, issuing, verification and printable view.
 *
 * @package CartVai_LMS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Certificate service.
 */
class CVLMS_Certificates {

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register_shortcodes' ), 20 );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_render' ), 5 );
		add_action( 'wp_ajax_cvlms_issue_certificate', array( __CLASS__, 'ajax_issue' ) );
		add_action( 'cvlms_course_completed', array( __CLASS__, 'on_course_completed' ), 10, 2 );
	}

	/**
	 * Shortcodes.
	 */
	public static function register_shortcodes(): void {
		add_shortcode( 'cartvai_lms_certificate_verify', array( __CLASS__, 'shortcode_verify' ) );
	}

	/**
	 * Whether certificates are enabled for a course.
	 *
	 * @param int $course_id Course ID.
	 */
	public static function enabled_for( int $course_id ): bool {
		return (bool) CVLMS_Settings::get( 'cert_enabled' ) && ! get_post_meta( $course_id, '_cvlms_cert_disabled', true );
	}

	/**
	 * Whether the user has earned a certificate.
	 *
	 * @param int $user_id   User ID.
	 * @param int $course_id Course ID.
	 */
	public static function is_eligible( int $user_id, int $course_id ): bool {
		return self::enabled_for( $course_id )
			&& CVLMS_Enrollment::is_enrolled( $course_id, $user_id )
			&& CVLMS_Progress::is_course_complete( $course_id, $user_id );
	}

	/**
	 * Existing certificate.
	 *
	 * @param int $user_id   User ID.
	 * @param int $course_id Course ID.
	 */
	public static function get( int $user_id, int $course_id ): ?object {
		global $wpdb;
		$tbl = CVLMS_Install::table_name( 'certificates' );
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tbl} WHERE user_id = %d AND course_id = %d LIMIT 1", $user_id, $course_id ) ) ?: null; // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Issue (or return the existing) certificate.
	 *
	 * @param int  $user_id   User ID.
	 * @param int  $course_id Course ID.
	 * @param bool $force     Skip eligibility (manual issue by admin).
	 */
	public static function issue( int $user_id, int $course_id, bool $force = false ): ?object {
		if ( $user_id <= 0 || 'cvlms_course' !== get_post_type( $course_id ) ) {
			return null;
		}
		$existing = self::get( $user_id, $course_id );
		if ( $existing ) {
			return $existing;
		}
		if ( ! $force && ! self::is_eligible( $user_id, $course_id ) ) {
			return null;
		}

		global $wpdb;
		$tbl = CVLMS_Install::table_name( 'certificates' );
		for ( $i = 0; $i < 5; $i++ ) {
			$code = 'CV-' . strtoupper( wp_generate_password( 10, false ) );
			$ok   = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$tbl,
				array(
					'user_id'   => $user_id,
					'course_id' => $course_id,
					'cert_code' => $code,
					'issued_at' => current_time( 'mysql' ),
				),
				array( '%d', '%d', '%s', '%s' )
			);
			if ( $ok ) {
				break;
			}
		}

		$cert = self::get( $user_id, $course_id );
		if ( $cert ) {
			do_action( 'cvlms_certificate_issued', $user_id, $course_id, $cert );
			self::send_email( $cert );
		}
		return $cert;
	}

	/**
	 * Revoke a certificate.
	 *
	 * @param int $cert_id Certificate row ID.
	 */
	public static function revoke( int $cert_id ): bool {
		global $wpdb;
		return (bool) $wpdb->delete( CVLMS_Install::table_name( 'certificates' ), array( 'id' => $cert_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Lookup by verification code.
	 *
	 * @param string $code Code.
	 */
	public static function get_by_code( string $code ): ?object {
		global $wpdb;
		$tbl  = CVLMS_Install::table_name( 'certificates' );
		$code = strtoupper( preg_replace( '/[^A-Za-z0-9\-]/', '', $code ) );
		if ( '' === $code ) {
			return null;
		}
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT c.*, u.display_name AS student_name, p.post_title AS course_title
				 FROM {$tbl} c
				 LEFT JOIN {$wpdb->users} u ON u.ID = c.user_id
				 LEFT JOIN {$wpdb->posts} p ON p.ID = c.course_id
				 WHERE c.cert_code = %s LIMIT 1",
				$code
			)
		) ?: null;
		// phpcs:enable
	}

	/**
	 * All certificates of a user.
	 *
	 * @param int $user_id User ID.
	 */
	public static function get_user_certificates( int $user_id ): array {
		global $wpdb;
		$tbl = CVLMS_Install::table_name( 'certificates' );
		return $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT c.*, p.post_title AS course_title FROM {$tbl} c LEFT JOIN {$wpdb->posts} p ON p.ID = c.course_id WHERE c.user_id = %d ORDER BY c.id DESC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$user_id
			)
		) ?: array();
	}

	/**
	 * Admin list.
	 *
	 * @param array $args search, course_id, course_ids, per_page, paged.
	 * @return array{rows: array, total: int}
	 */
	public static function query( array $args = array() ): array {
		global $wpdb;
		$tbl  = CVLMS_Install::table_name( 'certificates' );
		$args = wp_parse_args(
			$args,
			array(
				'search'     => '',
				'course_id'  => 0,
				'course_ids' => null,
				'per_page'   => 25,
				'paged'      => 1,
			)
		);

		$where  = array( '1=1' );
		$params = array();
		$in     = CVLMS_Helpers::int_list( $args['course_ids'] );
		if ( null !== $in ) {
			$where[] = "c.course_id IN ({$in})";
		}
		if ( absint( $args['course_id'] ) > 0 ) {
			$where[]  = 'c.course_id = %d';
			$params[] = absint( $args['course_id'] );
		}
		if ( '' !== trim( (string) $args['search'] ) ) {
			$like    = '%' . $wpdb->esc_like( trim( (string) $args['search'] ) ) . '%';
			$where[] = '(c.cert_code LIKE %s OR u.display_name LIKE %s OR u.user_email LIKE %s OR p.post_title LIKE %s)';
			$params  = array_merge( $params, array( $like, $like, $like, $like ) );
		}
		$where_sql = implode( ' AND ', $where );
		$join      = "LEFT JOIN {$wpdb->users} u ON u.ID = c.user_id LEFT JOIN {$wpdb->posts} p ON p.ID = c.course_id";
		$per_page  = max( 1, absint( $args['per_page'] ) );
		$offset    = ( max( 1, absint( $args['paged'] ) ) - 1 ) * $per_page;

		// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table names come from CVLMS_Install::table_name(); WHERE fragments are fixed strings, placeholders or absint() ID lists.
		$count_sql = "SELECT COUNT(*) FROM {$tbl} c {$join} WHERE {$where_sql}";
		$total     = (int) ( $params ? $wpdb->get_var( $wpdb->prepare( $count_sql, $params ) ) : $wpdb->get_var( $count_sql ) );
		$rows      = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT c.*, u.display_name, u.user_email, p.post_title AS course_title FROM {$tbl} c {$join} WHERE {$where_sql} ORDER BY c.id DESC LIMIT %d OFFSET %d",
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
	 * Public view URL for a certificate code.
	 *
	 * @param string $code Code.
	 */
	public static function view_url( string $code ): string {
		return add_query_arg( 'cvlms_cert', rawurlencode( $code ), home_url( '/' ) );
	}

	/**
	 * View URL for a user's course certificate, or '' when not issued.
	 *
	 * @param int $user_id   User ID.
	 * @param int $course_id Course ID.
	 */
	public static function get_view_url_for( int $user_id, int $course_id ): string {
		$cert = self::get( $user_id, $course_id );
		return $cert ? self::view_url( $cert->cert_code ) : '';
	}

	/**
	 * Auto-issue after completion.
	 *
	 * @param int $user_id   User ID.
	 * @param int $course_id Course ID.
	 */
	public static function on_course_completed( $user_id, $course_id ): void {
		if ( CVLMS_Settings::get( 'cert_auto_issue' ) ) {
			self::issue( (int) $user_id, (int) $course_id );
		}
	}

	/**
	 * Email the student their certificate link.
	 *
	 * @param object $cert Certificate row.
	 */
	private static function send_email( object $cert ): void {
		if ( ! CVLMS_Settings::get( 'email_certificate' ) ) {
			return;
		}
		$user = get_userdata( (int) $cert->user_id );
		if ( ! $user ) {
			return;
		}
		$title = get_the_title( (int) $cert->course_id );
		CVLMS_Emails::send(
			$user->user_email,
			/* translators: %s: course title. */
			sprintf( __( 'Your certificate for %s', 'cartvai-lms' ), $title ),
			__( 'Congratulations on completing your course!', 'cartvai-lms' ),
			'<p>' . sprintf(
				/* translators: 1: course title, 2: certificate code. */
				esc_html__( 'You have earned a certificate for %1$s. Verification ID: %2$s', 'cartvai-lms' ),
				'<strong>' . esc_html( $title ) . '</strong>',
				'<code>' . esc_html( $cert->cert_code ) . '</code>'
			) . '</p>',
			array(
				'label' => __( 'View certificate', 'cartvai-lms' ),
				'url'   => self::view_url( $cert->cert_code ),
			)
		);
	}

	/**
	 * AJAX: issue certificate for the current student when eligible.
	 */
	public static function ajax_issue(): void {
		check_ajax_referer( 'cvlms_front', 'nonce' );
		$user_id   = get_current_user_id();
		$course_id = absint( $_POST['course_id'] ?? 0 );
		if ( ! $user_id ) {
			wp_send_json_error( array( 'message' => __( 'Please log in.', 'cartvai-lms' ) ), 401 );
		}
		$cert = self::issue( $user_id, $course_id );
		if ( ! $cert ) {
			$p = CVLMS_Progress::get_course_progress( $course_id, $user_id );
			wp_send_json_error(
				array(
					'message' => sprintf(
						/* translators: %d: progress percentage. */
						__( 'Complete the whole course to get your certificate. Your progress: %d%%.', 'cartvai-lms' ),
						$p['percent']
					),
				),
				403
			);
		}
		wp_send_json_success(
			array(
				'cert_code' => $cert->cert_code,
				'view_url'  => self::view_url( $cert->cert_code ),
			)
		);
	}

	/**
	 * Render the standalone printable certificate at `?cvlms_cert=CODE`.
	 */
	public static function maybe_render(): void {
		if ( empty( $_GET['cvlms_cert'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$cert = self::get_by_code( sanitize_text_field( wp_unslash( $_GET['cvlms_cert'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! $cert ) {
			wp_die( esc_html__( 'This certificate could not be found. Please check the verification ID.', 'cartvai-lms' ), esc_html__( 'Certificate not found', 'cartvai-lms' ), array( 'response' => 404 ) );
		}

		$settings   = CVLMS_Settings::all();
		$template   = in_array( $settings['cert_template'], array( 'classic', 'modern', 'minimal' ), true ) ? $settings['cert_template'] : 'classic';
		$logo_url   = $settings['cert_logo_id'] ? wp_get_attachment_image_url( (int) $settings['cert_logo_id'], 'medium' ) : '';
		$sign_url   = $settings['cert_signature_id'] ? wp_get_attachment_image_url( (int) $settings['cert_signature_id'], 'medium' ) : '';
		$author_id  = (int) get_post_field( 'post_author', (int) $cert->course_id );
		$instructor = $author_id ? CVLMS_Helpers::user_name( $author_id ) : '';

		$data = array(
			'cert'          => $cert,
			'template'      => $template,
			'accent'        => (string) $settings['cert_accent'],
			'title'         => CVLMS_Settings::cert_title(),
			'body'          => CVLMS_Settings::cert_body(),
			'logo_url'      => $logo_url ?: '',
			'sign_url'      => $sign_url ?: '',
			'sign_name'     => (string) ( $settings['cert_signature_name'] ?: $instructor ),
			'sign_title'    => (string) ( $settings['cert_signature_title'] ?: __( 'Instructor', 'cartvai-lms' ) ),
			'site_name'     => get_bloginfo( 'name' ),
			'issued'        => CVLMS_Helpers::date( (string) $cert->issued_at ),
			'verify_url'    => self::view_url( $cert->cert_code ),
			'student_name'  => (string) ( $cert->student_name ?: __( 'Student', 'cartvai-lms' ) ),
			'course_title'  => (string) ( $cert->course_title ?: '' ),
		);

		wp_enqueue_style( 'cvlms-certificate', CARTVAI_LMS_URL . 'assets/css/certificate.css', array(), CARTVAI_LMS_VERSION );
		wp_add_inline_style( 'cvlms-certificate', ':root{--cvlms-cert-accent:' . ( sanitize_hex_color( $data['accent'] ) ?: '#2563eb' ) . ';}' );
		wp_enqueue_script( 'cvlms-certificate', CARTVAI_LMS_URL . 'assets/js/certificate.js', array(), CARTVAI_LMS_VERSION, true );

		$file = CVLMS_Frontend::locate_template( 'certificate.php' );
		if ( $file ) {
			include $file;
		}
		exit;
	}

	/**
	 * [cartvai_lms_certificate_verify] form + result.
	 */
	public static function shortcode_verify(): string {
		CVLMS_Frontend::enqueue_assets();
		$code = isset( $_GET['cert_code'] ) ? sanitize_text_field( wp_unslash( $_GET['cert_code'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$cert = '' !== $code ? self::get_by_code( $code ) : null;
		ob_start();
		?>
		<div class="cvlms-box cvlms-verify">
			<h2><?php esc_html_e( 'Verify a certificate', 'cartvai-lms' ); ?></h2>
			<form method="get" class="cvlms-inline-form">
				<label class="screen-reader-text" for="cvlms-cert-code"><?php esc_html_e( 'Verification ID', 'cartvai-lms' ); ?></label>
				<input id="cvlms-cert-code" type="text" name="cert_code" value="<?php echo esc_attr( $code ); ?>" placeholder="CV-XXXXXXXXXX" required />
				<button type="submit" class="cvlms-btn cvlms-btn-primary"><?php esc_html_e( 'Verify', 'cartvai-lms' ); ?></button>
			</form>
			<?php if ( '' !== $code ) : ?>
				<?php if ( $cert ) : ?>
					<div class="cvlms-notice is-success">
						<strong><?php esc_html_e( 'Valid certificate', 'cartvai-lms' ); ?></strong>
						<span>
						<?php
						printf(
							/* translators: 1: student name, 2: course title, 3: issue date. */
							esc_html__( 'Student: %1$s · Course: %2$s · Issued: %3$s', 'cartvai-lms' ),
							esc_html( (string) $cert->student_name ),
							esc_html( (string) $cert->course_title ),
							esc_html( CVLMS_Helpers::date( (string) $cert->issued_at ) )
						);
						?>
						</span>
						<a href="<?php echo esc_url( self::view_url( $cert->cert_code ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'View certificate', 'cartvai-lms' ); ?></a>
					</div>
				<?php else : ?>
					<div class="cvlms-notice is-error"><?php esc_html_e( 'No certificate matches this verification ID.', 'cartvai-lms' ); ?></div>
				<?php endif; ?>
			<?php endif; ?>
		</div>
		<?php
		return (string) ob_get_clean();
	}
}
