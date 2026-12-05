<?php
/**
 * Built-in Video Player engine backed by `cartvai_lms_videos` and `_cblms_video` meta.
 *
 * @package CartVai_LMS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CBLMS_Video_Player {

	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register_shortcodes' ), 20 );
	}

	public static function register_shortcodes(): void {
		add_shortcode( 'cartvai_video', array( __CLASS__, 'shortcode_video' ) );
		if ( ! shortcode_exists( 'fvplayer' ) ) {
			add_shortcode( 'fvplayer', array( __CLASS__, 'shortcode_legacy_player' ) );
		}
	}

	/**
	 * Detect video source type from URL.
	 */
	public static function detect_source_type( string $url ): string {
		if ( '' !== self::extract_youtube_id( $url ) ) {
			return 'youtube';
		}
		if ( false !== stripos( $url, 'vimeo.com' ) ) {
			return 'vimeo';
		}
		return 'html5';
	}

	/**
	 * Render [cartvai_video id="..." url="..." poster="..."].
	 *
	 * @param array $atts Shortcode attributes.
	 */
	public static function shortcode_video( $atts ): string {
		$atts = shortcode_atts(
			array(
				'id'     => 0,
				'url'    => '',
				'poster' => '',
			),
			$atts,
			'cartvai_video'
		);

		$url    = trim( (string) $atts['url'] );
		$poster = trim( (string) $atts['poster'] );

		if ( '' === $url && (int) $atts['id'] > 0 ) {
			$row = self::get_video_by_id( (int) $atts['id'], false );
			if ( $row ) {
				$url    = (string) $row->video_url;
				$poster = $poster ?: (string) $row->poster_url;
			}
		}

		return self::render_player( $url, $poster );
	}

	/**
	 * Render legacy player shortcodes from migrated `cartvai_lms_videos` table.
	 *
	 * @param array $atts Shortcode attributes.
	 */
	public static function shortcode_legacy_player( $atts ): string {
		$atts = shortcode_atts(
			array(
				'id'     => 0,
				'src'    => '',
				'splash' => '',
			),
			$atts,
			'fvplayer'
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

		return self::render_player( $url, $poster );
	}

	/**
	 * Resolve video HTML for a course or lesson from `_cblms_video` postmeta.
	 */
	public static function get_post_video_html( int $post_id ): string {
		$meta = get_post_meta( $post_id, '_cblms_video', true );
		if ( ! is_array( $meta ) || empty( $meta ) ) {
			return '';
		}

		$source = (string) ( $meta['source'] ?? '' );
		if ( '-1' === $source ) {
			return '';
		}

		$poster = (string) ( $meta['poster_url'] ?? $meta['poster'] ?? '' );

		if ( ! empty( $meta['video_id'] ) ) {
			$row = self::get_video_by_id( (int) $meta['video_id'], false );
			if ( $row && ! empty( $row->video_url ) ) {
				return self::render_player( $row->video_url, $poster ?: $row->poster_url );
			}
		}

		if ( ! empty( $meta['source_shortcode'] ) ) {
			if ( preg_match( '/\[(?:cartvai_video|fvplayer)[^\]]*id=["\']?(\d+)["\']?/i', (string) $meta['source_shortcode'], $m ) ) {
				$is_legacy = false !== stripos( (string) $meta['source_shortcode'], 'fvplayer' );
				$row       = self::get_video_by_id( (int) $m[1], $is_legacy );
				if ( $row && ! empty( $row->video_url ) ) {
					return self::render_player( $row->video_url, $poster ?: $row->poster_url );
				}
			}
		}

		foreach ( array( 'source_youtube', 'source_vimeo', 'source_external_url' ) as $key ) {
			if ( ! empty( $meta[ $key ] ) ) {
				return self::render_player( (string) $meta[ $key ], $poster );
			}
		}

		if ( ! empty( $meta['source_embedded'] ) && preg_match( '/src=["\']([^"\']+)["\']/i', (string) $meta['source_embedded'], $m ) ) {
			return self::render_player( $m[1], $poster );
		}

		if ( ! empty( $meta['source_video_id'] ) ) {
			$att_url = wp_get_attachment_url( (int) $meta['source_video_id'] );
			if ( $att_url ) {
				return self::render_player( $att_url, $poster );
			}
		}

		return '';
	}

	/**
	 * Query `cartvai_lms_videos` by primary ID or migrated legacy player ID.
	 */
	public static function get_video_by_id( int $id, bool $by_legacy_id = false ) {
		global $wpdb;
		$tbl = CBLMS_Database::table( 'videos' );
		$col = $by_legacy_id ? 'legacy_player_id' : 'id';

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $tbl and $col are safe internal identifiers.
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tbl} WHERE {$col} = %d LIMIT 1", $id ) );
	}

	/**
	 * Extract a YouTube 11-char video ID from any YouTube URL format.
	 */
	public static function extract_youtube_id( string $url ): string {
		if ( preg_match( '/(?:youtu\.be\/|youtube(?:-nocookie)?\.com\/(?:embed\/|v\/|shorts\/|live\/|watch\?(?:.*&)?v=))([A-Za-z0-9_-]{11})/', $url, $m ) ) {
			return $m[1];
		}
		return '';
	}

	/**
	 * Render responsive custom player markup (no inline scripts/event handlers).
	 */
	public static function render_player( string $url, string $poster = '' ): string {
		$url = trim( $url );
		if ( '' === $url ) {
			return '';
		}

		$yt_id = self::extract_youtube_id( $url );
		if ( '' !== $yt_id ) {
			$thumb = $poster ?: sprintf( 'https://i.ytimg.com/vi/%s/hqdefault.jpg', $yt_id );
			ob_start();
			?>
			<div class="cblms-player-wrap" data-cblms-player="youtube" data-yt-id="<?php echo esc_attr( $yt_id ); ?>">
				<div class="cblms-player-ratio">
					<button type="button" class="cblms-yt-facade" aria-label="<?php esc_attr_e( 'ভিডিও চালু করুন', 'cartvai-lms' ); ?>">
						<img src="<?php echo esc_url( $thumb ); ?>" alt="" loading="lazy" />
						<span class="cblms-play-btn" aria-hidden="true">
							<svg viewBox="0 0 24 24" width="32" height="32" fill="currentColor"><path d="M8 5v14l11-7z"/></svg>
						</span>
					</button>
					<div class="cblms-yt-mount" hidden></div>
				</div>
			</div>
			<?php
			return (string) ob_get_clean();
		}

		if ( preg_match( '/vimeo\.com\/(?:video\/)?(\d+)/', $url, $vm ) ) {
			$embed = sprintf( 'https://player.vimeo.com/video/%s?dnt=1', $vm[1] );
			return '<div class="cblms-player-wrap" data-cblms-player="vimeo"><div class="cblms-player-ratio"><iframe src="' . esc_url( $embed ) . '" allow="autoplay; fullscreen; picture-in-picture" allowfullscreen loading="lazy"></iframe></div></div>';
		}

		$poster_attr = $poster ? ' poster="' . esc_url( $poster ) . '"' : '';
		return '<div class="cblms-player-wrap" data-cblms-player="html5"><div class="cblms-player-ratio"><video controls controlsList="nodownload" playsinline preload="metadata"' . $poster_attr . '><source src="' . esc_url( $url ) . '"></video></div></div>';
	}
}
