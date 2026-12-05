<?php
/**
 * Transactional emails (enrollment, certificate, announcements).
 *
 * @package CartVai_LMS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Email sender with a simple branded HTML layout.
 */
class CVLMS_Emails {

	/**
	 * Send an HTML email.
	 *
	 * @param string $to        Recipient.
	 * @param string $subject   Subject.
	 * @param string $heading   Heading.
	 * @param string $body_html Body (sanitized with wp_kses_post).
	 * @param array  $button    Optional ['label' => '', 'url' => ''].
	 */
	public static function send( string $to, string $subject, string $heading, string $body_html, array $button = array() ): bool {
		if ( ! is_email( $to ) ) {
			return false;
		}
		$html = self::wrap( $heading, $body_html, $button );
		return (bool) wp_mail( $to, wp_strip_all_tags( $subject ), $html, array( 'Content-Type: text/html; charset=UTF-8' ) );
	}

	/**
	 * Wrap content in the email layout.
	 *
	 * @param string $heading   Heading.
	 * @param string $body_html Body.
	 * @param array  $button    Button.
	 */
	public static function wrap( string $heading, string $body_html, array $button = array() ): string {
		$site   = get_bloginfo( 'name' );
		$accent = (string) CVLMS_Settings::get( 'cert_accent', '#2563eb' );
		$btn    = '';
		if ( ! empty( $button['url'] ) && ! empty( $button['label'] ) ) {
			$btn = '<p style="margin:24px 0 0;"><a href="' . esc_url( $button['url'] ) . '" style="display:inline-block;background:' . esc_attr( $accent ) . ';color:#ffffff;text-decoration:none;font-weight:600;padding:12px 22px;border-radius:8px;">' . esc_html( $button['label'] ) . '</a></p>';
		}

		return '<!doctype html><html><body style="margin:0;padding:0;background:#f1f5f9;font-family:-apple-system,BlinkMacSystemFont,Segoe UI,Roboto,Helvetica,Arial,sans-serif;">'
			. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f1f5f9;padding:32px 12px;"><tr><td align="center">'
			. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border:1px solid #e2e8f0;border-radius:12px;">'
			. '<tr><td style="padding:20px 28px;border-bottom:1px solid #e2e8f0;font-weight:700;color:#0f172a;font-size:15px;">' . esc_html( $site ) . '</td></tr>'
			. '<tr><td style="padding:28px;color:#334155;font-size:15px;line-height:1.6;">'
			. '<h1 style="margin:0 0 14px;font-size:20px;color:#0f172a;">' . esc_html( $heading ) . '</h1>'
			. wp_kses_post( $body_html ) . $btn
			. '</td></tr></table>'
			. '<p style="color:#94a3b8;font-size:12px;margin:16px 0 0;">' . esc_html( $site ) . '</p>'
			. '</td></tr></table></body></html>';
	}

	/**
	 * Enrollment confirmation.
	 *
	 * @param int $user_id   User ID.
	 * @param int $course_id Course ID.
	 */
	public static function enrollment( int $user_id, int $course_id ): void {
		if ( ! CVLMS_Settings::get( 'email_enrollment' ) ) {
			return;
		}
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return;
		}
		$title = get_the_title( $course_id );
		self::send(
			$user->user_email,
			/* translators: %s: course title. */
			sprintf( __( 'You are enrolled in %s', 'cartvai-lms' ), $title ),
			__( 'Welcome to your new course!', 'cartvai-lms' ),
			'<p>' . sprintf(
				/* translators: 1: student name, 2: course title. */
				esc_html__( 'Hi %1$s, you now have access to %2$s. Start learning whenever you are ready.', 'cartvai-lms' ),
				esc_html( $user->display_name ),
				'<strong>' . esc_html( $title ) . '</strong>'
			) . '</p>',
			array(
				'label' => __( 'Start learning', 'cartvai-lms' ),
				'url'   => CVLMS_Helpers::get_first_item_url( $course_id ),
			)
		);
	}
}
