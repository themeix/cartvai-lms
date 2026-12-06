<?php
/**
 * Plugin settings stored in a single `cvlms_settings` option.
 *
 * @package CartVai_LMS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings registry.
 */
class CVLMS_Settings {

	const OPTION = 'cvlms_settings';

	/** @var array|null */
	private static ?array $cache = null;

	/**
	 * Default values.
	 */
	public static function defaults(): array {
		return array(
			// General.
			'enroll_statuses'           => array( 'confirmed', 'processing', 'delivered' ),
			'qa_enabled'                => 1,
			'reviews_enabled'           => 1,
			'reviews_moderation'        => 0,
			'reviews_show_date'         => 1,
			// Learning.
			'auto_complete_video'       => 90,
			'require_quizzes_pass'      => 1,
			// Player.
			'player_custom_controls'    => 1,
			'player_speed_control'      => 1,
			'player_disable_download'   => 1,
			// Certificates.
			'cert_enabled'              => 1,
			'cert_auto_issue'           => 1,
			'cert_template'             => 'classic',
			'cert_title'                => '',
			'cert_body'                 => '',
			'cert_accent'               => '#2563eb',
			'cert_logo_id'              => 0,
			'cert_signature_id'         => 0,
			'cert_signature_name'       => '',
			'cert_signature_title'      => '',
			// Emails.
			'email_enrollment'          => 1,
			'email_certificate'         => 1,
			'email_announcement'        => 1,
			// Advanced.
			'delete_data_on_uninstall'  => 0,
		);
	}

	/**
	 * Full settings array merged with defaults.
	 */
	public static function all(): array {
		if ( null === self::$cache ) {
			$saved       = get_option( self::OPTION, array() );
			self::$cache = wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
		}
		return self::$cache;
	}

	/**
	 * Get a single setting.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Fallback.
	 * @return mixed
	 */
	public static function get( string $key, $default = null ) {
		$all = self::all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $default;
	}

	/**
	 * Sanitize and persist a partial settings array (only known keys are kept).
	 *
	 * @param array $input Raw input (already unslashed).
	 */
	public static function save( array $input ): void {
		$current  = self::all();
		$defaults = self::defaults();

		foreach ( $input as $key => $value ) {
			if ( ! array_key_exists( $key, $defaults ) ) {
				continue;
			}
			$default = $defaults[ $key ];
			if ( 'enroll_statuses' === $key ) {
				$current[ $key ] = array_values( array_filter( array_map( 'sanitize_key', (array) $value ) ) );
			} elseif ( 'cert_accent' === $key ) {
				$current[ $key ] = sanitize_hex_color( (string) $value ) ?: '#2563eb';
			} elseif ( 'cert_template' === $key ) {
				$current[ $key ] = in_array( $value, array( 'classic', 'modern', 'minimal' ), true ) ? $value : 'classic';
			} elseif ( 'cert_body' === $key ) {
				$current[ $key ] = sanitize_textarea_field( (string) $value );
			} elseif ( 'auto_complete_video' === $key ) {
				$current[ $key ] = min( 100, max( 0, absint( $value ) ) );
			} elseif ( is_int( $default ) ) {
				$current[ $key ] = absint( $value );
			} else {
				$current[ $key ] = sanitize_text_field( (string) $value );
			}
		}

		update_option( self::OPTION, $current );
		self::$cache = null;
	}

	/**
	 * Certificate title with translatable fallback.
	 */
	public static function cert_title(): string {
		$title = (string) self::get( 'cert_title', '' );
		return '' !== $title ? $title : __( 'Certificate of Completion', 'cartvai-lms' );
	}

	/**
	 * Certificate body line with translatable fallback.
	 */
	public static function cert_body(): string {
		$body = (string) self::get( 'cert_body', '' );
		return '' !== $body ? $body : __( 'has successfully completed the course', 'cartvai-lms' );
	}
}
