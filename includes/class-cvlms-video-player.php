<?php
/**
 * Course video player (YouTube with custom controls, Vimeo, self-hosted/HTML5).
 *
 * @package CartVai_LMS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Video player renderer.
 */
class CVLMS_Video_Player {

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register_shortcodes' ), 20 );
		// Before do_shortcode() (priority 11) so old shortcode tags still render.
		add_filter( 'the_content', array( __CLASS__, 'map_legacy_shortcodes' ), 9 );
	}

	/**
	 * Shortcodes.
	 */
	public static function register_shortcodes(): void {
		add_shortcode( 'cartvai_lms_video', array( __CLASS__, 'shortcode_video' ) );
		add_shortcode( 'cartvai_lms_fvplayer', array( __CLASS__, 'shortcode_legacy_player' ) );
	}

	/**
	 * Old shortcode tags => current tags. [fvplayer] comes from sites migrated
	 * from FV Player; the others are names used before version 2.0.
	 *
	 * @return array<string, string>
	 */
	private static function legacy_shortcodes(): array {
		return array(
			'fvplayer'           => 'cartvai_lms_fvplayer',
			'cartvai_courses'    => 'cartvai_lms_courses',
			'cartvai_my_courses' => 'cartvai_lms_my_courses',
			'cartvai_video'      => 'cartvai_lms_video',
		);
	}

	/**
	 * Point old shortcode tags in post content at the current ones, unless
	 * another plugin (e.g. FV Player) has registered the old tag itself.
	 *
	 * @param string $content Post content.
	 */
	public static function map_legacy_shortcodes( $content ) {
		if ( ! is_string( $content ) || false === strpos( $content, '[' ) ) {
			return $content;
		}
		foreach ( self::legacy_shortcodes() as $old => $new ) {
			if ( false !== stripos( $content, '[' . $old ) && ! shortcode_exists( $old ) ) {
				$content = (string) preg_replace( '/\[(\/?)' . preg_quote( $old, '/' ) . '(?=[\s\]\/])/i', '[$1' . $new, $content );
			}
		}
		return $content;
	}

	/**
	 * Tags and attributes the player markup uses, for wp_kses() at output.
	 *
	 * @return array<string, array<string, bool>>
	 */
	public static function allowed_html(): array {
		return array(
			'div'    => array(
				'class'          => true,
				'data-provider'  => true,
				'data-video-id'  => true,
				'data-item-id'   => true,
				'data-custom'    => true,
				'data-speed'     => true,
				'data-poster'    => true,
			),
			'button' => array(
				'type'       => true,
				'class'      => true,
				'aria-label' => true,
			),
			'img'    => array(
				'src'      => true,
				'alt'      => true,
				'loading'  => true,
				'decoding' => true,
			),
			'span'   => array(
				'class'       => true,
				'aria-hidden' => true,
			),
			'svg'    => array(
				'viewbox' => true,
				'width'   => true,
				'height'  => true,
				'fill'    => true,
			),
			'path'   => array( 'd' => true ),
			'iframe' => array(
				'src'             => true,
				'title'           => true,
				'allow'           => true,
				'allowfullscreen' => true,
				'loading'         => true,
			),
			'video'  => array(
				'controls'                => true,
				'playsinline'             => true,
				'preload'                 => true,
				'poster'                  => true,
				'controlslist'            => true,
				'disablepictureinpicture' => true,
			),
			'source' => array( 'src' => true ),
		);
	}

	/**
	 * Echo player HTML, escaped.
	 *
	 * @param string $html Output of render_player().
	 */
	public static function output( string $html ): void {
		echo wp_kses( $html, self::allowed_html() );
	}

	/**
	 * Detect source type from a URL.
	 *
	 * @param string $url URL.
	 */
	public static function detect_source_type( string $url ): string {
		if ( '' !== self::extract_youtube_id( $url ) ) {
			return 'youtube';
		}
		if ( '' !== self::extract_vimeo_id( $url ) ) {
			return 'vimeo';
		}
		return 'html5';
	}

	/**
	 * [cartvai_lms_video id="" url="" poster=""].
	 *
	 * @param array|string $atts Attributes.
	 */
	public static function shortcode_video( $atts ): string {
		$atts   = shortcode_atts(
			array(
				'id'     => 0,
				'url'    => '',
				'poster' => '',
			),
			$atts,
			'cartvai_lms_video'
		);
		$url    = trim( (string) $atts['url'] );
		$poster = trim( (string) $atts['poster'] );
		if ( '' === $url && (int) $atts['id'] > 0 ) {
			$row = self::get_video_by_id( (int) $atts['id'] );
			if ( $row ) {
				$url    = (string) $row->video_url;
				$poster = $poster ?: (string) $row->poster_url;
			}
		}
		CVLMS_Frontend::enqueue_assets();
		return wp_kses( self::render_player( $url, $poster ), self::allowed_html() );
	}

	/**
	 * Legacy [fvplayer id=""] from the migrated videos table.
	 *
	 * @param array|string $atts Attributes.
	 */
	public static function shortcode_legacy_player( $atts ): string {
		$atts   = shortcode_atts(
			array(
				'id'     => 0,
				'src'    => '',
				'splash' => '',
			),
			$atts,
			'cartvai_lms_fvplayer'
		);
		$url    = trim( (string) $atts['src'] );
		$poster = trim( (string) $atts['splash'] );
		if ( '' === $url && (int) $atts['id'] > 0 ) {
			$row = self::get_video_by_id( (int) $atts['id'], true );
			if ( $row ) {
				$url    = (string) $row->video_url;
				$poster = $poster ?: (string) $row->poster_url;
			}
		}
		CVLMS_Frontend::enqueue_assets();
		return wp_kses( self::render_player( $url, $poster ), self::allowed_html() );
	}

	/**
	 * Resolve the video URL saved on a course/lesson.
	 *
	 * @param int $post_id Post ID.
	 * @return array{url: string, poster: string}
	 */
	public static function get_post_video( int $post_id ): array {
		$meta = get_post_meta( $post_id, '_cvlms_video', true );
		$out  = array(
			'url'    => '',
			'poster' => '',
		);
		if ( ! is_array( $meta ) || empty( $meta ) || '-1' === (string) ( $meta['source'] ?? '' ) ) {
			return $out;
		}
		$out['poster'] = (string) ( $meta['poster_url'] ?? $meta['poster'] ?? '' );

		if ( ! empty( $meta['attachment_id'] ) ) {
			$out['url'] = (string) wp_get_attachment_url( (int) $meta['attachment_id'] );
		} elseif ( ! empty( $meta['url'] ) ) {
			$out['url'] = (string) $meta['url'];
		} elseif ( ! empty( $meta['video_id'] ) ) {
			$row        = self::get_video_by_id( (int) $meta['video_id'] );
			$out['url'] = $row ? (string) $row->video_url : '';
		} elseif ( ! empty( $meta['source_shortcode'] ) && preg_match( '/\[(cartvai_lms_video|cartvai_video|fvplayer)[^\]]*\bid=["\']?(\d+)/i', (string) $meta['source_shortcode'], $m ) ) {
			$is_fv = 'fvplayer' === strtolower( $m[1] );
			$row   = self::get_video_by_id( (int) $m[2], $is_fv );
			if ( ! $row && $is_fv ) {
				$row = self::import_fv_player( (int) $m[2] );
			}
			$out['url'] = $row ? (string) $row->video_url : '';
			if ( $row && '' === $out['poster'] ) {
				$out['poster'] = (string) $row->poster_url;
			}
		}

		// Imported (Tutor LMS) sources; also the fallback when a shortcode cannot be resolved.
		if ( '' === $out['url'] ) {
			foreach ( array( 'source_youtube', 'source_vimeo', 'source_external_url' ) as $key ) {
				if ( ! empty( $meta[ $key ] ) ) {
					$out['url'] = (string) $meta[ $key ];
					break;
				}
			}
			if ( '' === $out['url'] && ! empty( $meta['source_video_id'] ) ) {
				$out['url'] = (string) wp_get_attachment_url( (int) $meta['source_video_id'] );
			}
			if ( '' === $out['url'] && ! empty( $meta['source_embedded'] ) && preg_match( '/src=["\']([^"\']+)["\']/i', (string) $meta['source_embedded'], $m ) ) {
				$out['url'] = $m[1];
			}
		}
		return $out;
	}

	/**
	 * Player HTML for a course/lesson.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function get_post_video_html( int $post_id ): string {
		$video = self::get_post_video( $post_id );
		$track = 'cvlms_lesson' === get_post_type( $post_id ) ? $post_id : 0;
		return self::render_player( $video['url'], $video['poster'], $track );
	}

	/**
	 * Row from the videos table.
	 *
	 * @param int  $id           ID.
	 * @param bool $by_legacy_id Match legacy player ID.
	 */
	public static function get_video_by_id( int $id, bool $by_legacy_id = false ): ?object {
		global $wpdb;
		$tbl = CVLMS_Install::table_name( 'videos' );
		$sql = $by_legacy_id
			? "SELECT * FROM {$tbl} WHERE legacy_player_id = %d LIMIT 1"
			: "SELECT * FROM {$tbl} WHERE id = %d LIMIT 1";
		return $wpdb->get_row( $wpdb->prepare( $sql, $id ) ) ?: null; // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * Copy one FV Player player into the videos table, if FV Player's tables exist on this site.
	 *
	 * @param int $player_id FV Player player ID (the id in [fvplayer id="…"]).
	 */
	public static function import_fv_player( int $player_id ): ?object {
		global $wpdb;
		$players = $wpdb->prefix . 'fv_player_players';
		$videos  = $wpdb->prefix . 'fv_player_videos';
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- read-only lookup in FV Player's own tables ($wpdb->prefix names).
		if ( $players !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $players ) ) || $videos !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $videos ) ) ) {
			return null;
		}
		$pl = $wpdb->get_row( $wpdb->prepare( "SELECT id, videos, player_name FROM {$players} WHERE id = %d", $player_id ) );
		if ( ! $pl ) {
			return null;
		}
		$ids  = array_values( array_filter( array_map( 'absint', explode( ',', (string) $pl->videos ) ) ) );
		$vrow = $ids ? $wpdb->get_row( $wpdb->prepare( "SELECT src, src1, src2, splash, title FROM {$videos} WHERE id = %d", $ids[0] ) ) : null;
		// phpcs:enable
		$url = $vrow ? (string) ( $vrow->src ?: ( $vrow->src1 ?: $vrow->src2 ) ) : '';
		if ( '' === $url ) {
			return null;
		}
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			CVLMS_Install::table_name( 'videos' ),
			array(
				'legacy_player_id' => $player_id,
				'title'            => (string) ( $vrow->title ?: $pl->player_name ),
				'video_url'        => esc_url_raw( $url ),
				'poster_url'       => esc_url_raw( (string) $vrow->splash ),
				'source_type'      => self::detect_source_type( $url ),
			),
			array( '%d', '%s', '%s', '%s', '%s' )
		);
		return self::get_video_by_id( $player_id, true );
	}

	/**
	 * 11-char YouTube ID from any YouTube URL.
	 *
	 * @param string $url URL.
	 */
	public static function extract_youtube_id( string $url ): string {
		if ( preg_match( '~(?:youtu\.be/|youtube(?:-nocookie)?\.com/(?:embed/|v/|shorts/|live/|watch\?(?:.*&)?v=))([A-Za-z0-9_-]{11})~', $url, $m ) ) {
			return $m[1];
		}
		return '';
	}

	/**
	 * Numeric Vimeo ID.
	 *
	 * @param string $url URL.
	 */
	public static function extract_vimeo_id( string $url ): string {
		if ( preg_match( '~vimeo\.com/(?:video/|channels/[^/]+/|groups/[^/]+/videos/)?(\d+)~', $url, $m ) ) {
			return $m[1];
		}
		return '';
	}

	/**
	 * Render player markup (behaviour is attached by assets/js/player.js).
	 *
	 * @param string $url     Video URL.
	 * @param string $poster  Poster URL.
	 * @param int    $item_id Lesson ID for progress tracking (0 = none).
	 */
	public static function render_player( string $url, string $poster = '', int $item_id = 0 ): string {
		$url = trim( $url );
		if ( '' === $url ) {
			return '';
		}
		$custom = (bool) CVLMS_Settings::get( 'player_custom_controls' );
		$speed  = (bool) CVLMS_Settings::get( 'player_speed_control' );

		$yt_id = self::extract_youtube_id( $url );
		if ( '' !== $yt_id ) {
			$thumb = $poster ?: sprintf( 'https://i.ytimg.com/vi/%s/hqdefault.jpg', $yt_id );
			ob_start();
			?>
			<div class="cvlms-player" data-provider="youtube" data-video-id="<?php echo esc_attr( $yt_id ); ?>" data-item-id="<?php echo esc_attr( (string) $item_id ); ?>" data-custom="<?php echo $custom ? '1' : '0'; ?>" data-speed="<?php echo $speed ? '1' : '0'; ?>" data-poster="<?php echo esc_url( $thumb ); ?>">
				<div class="cvlms-player__ratio">
					<button type="button" class="cvlms-player__facade" aria-label="<?php esc_attr_e( 'Play video', 'cartvai-lms' ); ?>">
						<img src="<?php echo esc_url( $thumb ); ?>" alt="" loading="lazy" decoding="async" />
						<span class="cvlms-player__bigplay" aria-hidden="true"><svg viewBox="0 0 24 24" width="30" height="30" fill="currentColor"><path d="M8 5v14l11-7z"/></svg></span>
					</button>
				</div>
			</div>
			<?php
			return (string) ob_get_clean();
		}

		$vimeo_id = self::extract_vimeo_id( $url );
		if ( '' !== $vimeo_id ) {
			$embed = add_query_arg(
				array(
					'dnt'      => 1,
					'title'    => 0,
					'byline'   => 0,
					'portrait' => 0,
				),
				'https://player.vimeo.com/video/' . $vimeo_id
			);
			return '<div class="cvlms-player" data-provider="vimeo" data-item-id="' . esc_attr( (string) $item_id ) . '"><div class="cvlms-player__ratio"><iframe src="' . esc_url( $embed ) . '" title="' . esc_attr__( 'Lesson video', 'cartvai-lms' ) . '" allow="autoplay; fullscreen; picture-in-picture" allowfullscreen loading="lazy"></iframe></div></div>';
		}

		$attrs = 'controls playsinline preload="metadata"';
		if ( CVLMS_Settings::get( 'player_disable_download' ) ) {
			$attrs .= ' controlsList="nodownload" disablePictureInPicture';
		}
		if ( $poster ) {
			$attrs .= ' poster="' . esc_url( $poster ) . '"';
		}
		return '<div class="cvlms-player" data-provider="html5" data-item-id="' . esc_attr( (string) $item_id ) . '"><div class="cvlms-player__ratio"><video ' . $attrs . '><source src="' . esc_url( $url ) . '" /></video></div></div>';
	}
}
