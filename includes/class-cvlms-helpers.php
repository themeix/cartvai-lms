<?php
/**
 * Shared helpers: curriculum, pricing, ratings, formatting.
 *
 * @package CartVai_LMS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Helper functions.
 */
class CVLMS_Helpers {

	/** @var array<int,array> */
	private static array $curriculum_cache = array();

	/**
	 * Clear the per-request curriculum cache (after builder changes).
	 */
	public static function flush_cache(): void {
		self::$curriculum_cache = array();
	}

	/**
	 * Resolve the parent course of a course, topic, lesson or quiz.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function get_course_id_for_content( int $post_id ): int {
		$post = $post_id ? get_post( $post_id ) : null;
		if ( ! $post ) {
			return 0;
		}
		if ( 'cvlms_course' === $post->post_type ) {
			return (int) $post->ID;
		}
		if ( 'cvlms_topic' === $post->post_type ) {
			return (int) $post->post_parent;
		}
		if ( in_array( $post->post_type, array( 'cvlms_lesson', 'cvlms_quiz' ), true ) ) {
			$topic = $post->post_parent ? get_post( (int) $post->post_parent ) : null;
			if ( $topic && 'cvlms_topic' === $topic->post_type ) {
				return (int) $topic->post_parent;
			}
			return (int) get_post_meta( $post_id, '_cvlms_course_id', true );
		}
		return 0;
	}

	/**
	 * Ordered topics with ordered lessons/quizzes.
	 *
	 * @param int  $course_id      Course ID.
	 * @param bool $include_drafts Include non-published items (builder).
	 * @return array<int, array{topic: WP_Post, items: WP_Post[]}>
	 */
	public static function get_course_curriculum( int $course_id, bool $include_drafts = false ): array {
		$key = $course_id . ( $include_drafts ? ':all' : '' );
		if ( isset( self::$curriculum_cache[ $key ] ) ) {
			return self::$curriculum_cache[ $key ];
		}
		$statuses = $include_drafts ? array( 'publish', 'draft', 'pending', 'private', 'future' ) : array( 'publish' );

		$topics = $course_id > 0 ? get_posts(
			array(
				'post_type'      => 'cvlms_topic',
				'post_status'    => $statuses,
				'post_parent'    => $course_id,
				'posts_per_page' => -1,
				'orderby'        => array(
					'menu_order' => 'ASC',
					'ID'         => 'ASC',
				),
			)
		) : array();

		$curriculum = array();
		foreach ( $topics as $topic ) {
			$curriculum[] = array(
				'topic' => $topic,
				'items' => get_posts(
					array(
						'post_type'      => array( 'cvlms_lesson', 'cvlms_quiz' ),
						'post_status'    => $statuses,
						'post_parent'    => $topic->ID,
						'posts_per_page' => -1,
						'orderby'        => array(
							'menu_order' => 'ASC',
							'ID'         => 'ASC',
						),
					)
				),
			);
		}

		self::$curriculum_cache[ $key ] = $curriculum;
		return $curriculum;
	}

	/**
	 * Flat ordered list of published lessons and quizzes.
	 *
	 * @param int $course_id Course ID.
	 * @return WP_Post[]
	 */
	public static function get_flat_items( int $course_id ): array {
		$flat = array();
		foreach ( self::get_course_curriculum( $course_id ) as $section ) {
			foreach ( $section['items'] as $item ) {
				$flat[] = $item;
			}
		}
		return $flat;
	}

	/**
	 * Previous/next item around the current one.
	 *
	 * @param int $course_id  Course ID.
	 * @param int $current_id Current item ID.
	 * @return array{prev: ?WP_Post, next: ?WP_Post, index: int, total: int}
	 */
	public static function get_prev_next_items( int $course_id, int $current_id ): array {
		$items = self::get_flat_items( $course_id );
		$total = count( $items );
		foreach ( $items as $i => $item ) {
			if ( (int) $item->ID === $current_id ) {
				return array(
					'prev'  => $i > 0 ? $items[ $i - 1 ] : null,
					'next'  => $i + 1 < $total ? $items[ $i + 1 ] : null,
					'index' => $i + 1,
					'total' => $total,
				);
			}
		}
		return array(
			'prev'  => null,
			'next'  => null,
			'index' => 0,
			'total' => $total,
		);
	}

	/**
	 * First lesson/quiz URL (falls back to course URL).
	 *
	 * @param int $course_id Course ID.
	 */
	public static function get_first_item_url( int $course_id ): string {
		$items = self::get_flat_items( $course_id );
		return (string) get_permalink( ! empty( $items ) ? $items[0]->ID : $course_id );
	}

	/**
	 * Whether a lesson is a free preview.
	 *
	 * @param int $lesson_id Lesson ID.
	 */
	public static function is_lesson_preview( int $lesson_id ): bool {
		return 'cvlms_lesson' === get_post_type( $lesson_id ) && (bool) get_post_meta( $lesson_id, '_cvlms_is_preview', true );
	}

	/**
	 * Linked CartVai product ID.
	 *
	 * @param int $course_id Course ID.
	 */
	public static function get_course_product_id( int $course_id ): int {
		$id = (int) get_post_meta( $course_id, '_cvlms_product_id', true );
		return ( $id > 0 && 'cartvai_product' === get_post_type( $id ) ) ? $id : 0;
	}

	/**
	 * Format a price using CartVai settings when available.
	 *
	 * @param float $amount Amount.
	 */
	public static function format_price( float $amount ): string {
		if ( class_exists( 'CARTVAI_Settings' ) && method_exists( 'CARTVAI_Settings', 'format_price' ) ) {
			return (string) CARTVAI_Settings::format_price( $amount );
		}
		return number_format_i18n( $amount, 2 );
	}

	/**
	 * Structured pricing for a course.
	 *
	 * @param int $course_id Course ID.
	 * @return array{is_paid: bool, product_id: int, price: float, regular_price: float, sale_price: float, price_html: string}
	 */
	public static function get_course_pricing( int $course_id ): array {
		$product_id = self::get_course_product_id( $course_id );
		$price_type = (string) get_post_meta( $course_id, '_cvlms_price_type', true );
		$free_html  = '<span class="cvlms-price-free">' . esc_html__( 'Free', 'cartvai-lms' ) . '</span>';

		// A paid course without a linked product (e.g. just imported) must not become free.
		if ( 'paid' === $price_type && $product_id <= 0 ) {
			return array(
				'is_paid'       => true,
				'unavailable'   => true,
				'product_id'    => 0,
				'price'         => 0.0,
				'regular_price' => 0.0,
				'sale_price'    => 0.0,
				'price_html'    => '<span class="cvlms-price-unavailable">' . esc_html__( 'Not available', 'cartvai-lms' ) . '</span>',
			);
		}

		if ( 'free' === $price_type || $product_id <= 0 ) {
			return array(
				'is_paid'       => false,
				'product_id'    => 0,
				'price'         => 0.0,
				'regular_price' => 0.0,
				'sale_price'    => 0.0,
				'price_html'    => $free_html,
			);
		}

		$reg  = (float) get_post_meta( $product_id, '_cartvai_price', true );
		$sale = (float) get_post_meta( $product_id, '_cartvai_sale_price', true );
		if ( $reg <= 0 && class_exists( 'CARTVAI_Products' ) && method_exists( 'CARTVAI_Products', 'get' ) ) {
			$prod = CARTVAI_Products::get( $product_id );
			if ( $prod ) {
				$reg  = (float) ( $prod->regular_price ?? $prod->price ?? 0 );
				$sale = (float) ( $prod->sale_price ?? 0 );
			}
		}

		$on_sale   = $sale > 0 && $sale < $reg;
		$effective = $on_sale ? $sale : $reg;

		if ( $effective <= 0 ) {
			$html = $free_html;
		} elseif ( $on_sale ) {
			$html = '<span class="cvlms-price-sale">' . esc_html( self::format_price( $sale ) ) . '</span> <del class="cvlms-price-regular">' . esc_html( self::format_price( $reg ) ) . '</del>';
		} else {
			$html = '<span class="cvlms-price-sale">' . esc_html( self::format_price( $effective ) ) . '</span>';
		}

		return array(
			'is_paid'       => $effective > 0,
			'product_id'    => $product_id,
			'price'         => $effective,
			'regular_price' => $reg,
			'sale_price'    => $sale,
			'price_html'    => $html,
		);
	}

	/**
	 * Lesson count, quiz count and formatted duration.
	 *
	 * @param int $course_id Course ID.
	 * @return array{lessons: int, quizzes: int, duration: string}
	 */
	public static function get_course_stats( int $course_id ): array {
		$lessons = 0;
		$quizzes = 0;
		foreach ( self::get_flat_items( $course_id ) as $item ) {
			if ( 'cvlms_lesson' === $item->post_type ) {
				++$lessons;
			} else {
				++$quizzes;
			}
		}

		$dur   = get_post_meta( $course_id, '_cvlms_duration', true );
		$parts = array();
		if ( is_array( $dur ) ) {
			$h = (int) ( $dur['hours'] ?? 0 );
			$m = (int) ( $dur['minutes'] ?? 0 );
			if ( $h > 0 ) {
				/* translators: %d: number of hours. */
				$parts[] = sprintf( _n( '%d hour', '%d hours', $h, 'cartvai-lms' ), $h );
			}
			if ( $m > 0 ) {
				/* translators: %d: number of minutes. */
				$parts[] = sprintf( _n( '%d minute', '%d minutes', $m, 'cartvai-lms' ), $m );
			}
		}

		return array(
			'lessons'  => $lessons,
			'quizzes'  => $quizzes,
			'duration' => implode( ' ', $parts ),
		);
	}

	/**
	 * Human lesson duration ("5:30").
	 *
	 * @param int $lesson_id Lesson ID.
	 */
	public static function get_lesson_duration_text( int $lesson_id ): string {
		$video = get_post_meta( $lesson_id, '_cvlms_video', true );
		if ( ! is_array( $video ) ) {
			return '';
		}
		if ( ! empty( $video['playtime'] ) ) {
			return (string) $video['playtime'];
		}
		if ( ! empty( $video['runtime'] ) && is_array( $video['runtime'] ) ) {
			$h = (int) ( $video['runtime']['hours'] ?? 0 );
			$m = (int) ( $video['runtime']['minutes'] ?? 0 );
			$s = (int) ( $video['runtime']['seconds'] ?? 0 );
			if ( 0 === $h + $m + $s ) {
				return '';
			}
			return $h > 0 ? sprintf( '%d:%02d:%02d', $h, $m, $s ) : sprintf( '%d:%02d', $m, $s );
		}
		return '';
	}

	/**
	 * Rating summary.
	 *
	 * @param int $course_id Course ID.
	 * @return array{average: float, count: int}
	 */
	public static function get_course_rating( int $course_id ): array {
		global $wpdb;
		$row = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT COUNT(c.comment_ID) AS cnt, AVG(CAST(cm.meta_value AS DECIMAL(3,2))) AS avg_rating
				 FROM %i c
				 JOIN %i cm ON cm.comment_id = c.comment_ID AND cm.meta_key = 'cvlms_rating'
				 WHERE c.comment_post_ID = %d AND c.comment_approved = '1' AND c.comment_type = 'cvlms_course_rating'",
				$wpdb->comments,
				$wpdb->commentmeta,
				$course_id
			)
		);
		return array(
			'average' => ( $row && $row->avg_rating ) ? round( (float) $row->avg_rating, 1 ) : 0.0,
			'count'   => $row ? (int) $row->cnt : 0,
		);
	}

	/**
	 * Latest approved reviews.
	 *
	 * @param int $course_id Course ID.
	 * @param int $limit     Limit.
	 */
	public static function get_course_reviews( int $course_id, int $limit = 10 ): array {
		global $wpdb;
		return $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT c.comment_ID, c.user_id, c.comment_author, c.comment_content, c.comment_date, cm.meta_value AS rating
				 FROM %i c
				 LEFT JOIN %i cm ON cm.comment_id = c.comment_ID AND cm.meta_key = 'cvlms_rating'
				 WHERE c.comment_post_ID = %d AND c.comment_approved = '1' AND c.comment_type = 'cvlms_course_rating'
				 ORDER BY c.comment_date DESC LIMIT %d",
				$wpdb->comments,
				$wpdb->commentmeta,
				$course_id,
				$limit
			)
		) ?: array();
	}

	/**
	 * Split multiline meta text into clean lines.
	 *
	 * @param string $raw Raw text.
	 * @return string[]
	 */
	public static function parse_lines( string $raw ): array {
		$out = array();
		foreach ( preg_split( '/\r\n|\r|\n/', $raw ) ?: array() as $line ) {
			$clean = trim( explode( '|', $line )[0] );
			if ( '' !== $clean ) {
				$out[] = $clean;
			}
		}
		return $out;
	}

	/**
	 * Star string "★★★★☆".
	 *
	 * @param int $stars 1-5.
	 */
	public static function stars( int $stars ): string {
		$stars = max( 0, min( 5, $stars ) );
		return str_repeat( '★', $stars ) . str_repeat( '☆', 5 - $stars );
	}

	/**
	 * Format seconds as "Xm Ys".
	 *
	 * @param int $seconds Seconds.
	 */
	public static function format_duration( int $seconds ): string {
		$seconds = max( 0, $seconds );
		/* translators: 1: minutes, 2: seconds. */
		return sprintf( __( '%1$dm %2$ds', 'cartvai-lms' ), (int) floor( $seconds / 60 ), $seconds % 60 );
	}

	/**
	 * Localized date from a MySQL datetime.
	 *
	 * @param string $mysql  MySQL datetime.
	 * @param bool   $time   Include time.
	 */
	public static function date( string $mysql, bool $time = false ): string {
		if ( '' === $mysql || '0000-00-00 00:00:00' === $mysql ) {
			return '—';
		}
		$format = get_option( 'date_format', 'F j, Y' ) . ( $time ? ' ' . get_option( 'time_format', 'g:i a' ) : '' );
		return (string) mysql2date( $format, $mysql );
	}

	/**
	 * Display name with fallback.
	 *
	 * @param int $user_id User ID.
	 */
	public static function user_name( int $user_id ): string {
		$user = $user_id ? get_userdata( $user_id ) : false;
		if ( ! $user ) {
			/* translators: %d: user ID. */
			return sprintf( __( 'User #%d', 'cartvai-lms' ), $user_id );
		}
		return $user->display_name ?: $user->user_login;
	}

	/**
	 * Name safe to show publicly (reviews, Q&A): never an email address.
	 *
	 * Imported accounts often have the email as display name or login, so fall back
	 * to first/last name and finally to a masked email ("aziz***").
	 *
	 * @param int    $user_id  User ID (0 for guests).
	 * @param string $fallback Stored author name, e.g. comment_author.
	 */
	public static function public_name( int $user_id, string $fallback = '' ): string {
		$user       = $user_id ? get_userdata( $user_id ) : false;
		$candidates = array();
		if ( $user ) {
			$candidates[] = trim( $user->first_name . ' ' . $user->last_name );
			$candidates[] = (string) $user->display_name;
			$candidates[] = (string) $user->nickname;
			$candidates[] = (string) $user->user_login;
		}
		$candidates[] = $fallback;

		foreach ( $candidates as $name ) {
			$name = trim( $name );
			if ( '' !== $name && ! is_email( $name ) ) {
				return $name;
			}
		}

		$email = $user ? (string) $user->user_email : $fallback;
		$local = (string) strstr( $email, '@', true );
		$local = '' !== $local ? $local : $email;
		return '' !== $local ? mb_substr( $local, 0, 4 ) . '***' : __( 'Student', 'cartvai-lms' );
	}

	/**
	 * Normalise a list of IDs for an SQL "IN (...)" clause: positive integers only,
	 * never empty (an empty list becomes array( 0 ), which matches nothing).
	 *
	 * @param array $ids IDs.
	 * @return int[]
	 */
	public static function id_list( array $ids ): array {
		$ids = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
		return $ids ? $ids : array( 0 );
	}

	/**
	 * Whether a file path from an uploaded archive is safe to write to disk.
	 *
	 * Rejects hidden files/folders, unusual characters and any name that carries an
	 * executable or server-config extension anywhere in it (e.g. "shell.php.jpg").
	 *
	 * @param string $path Relative path ("media/2024/05/photo.jpg").
	 */
	public static function is_safe_archive_path( string $path ): bool {
		$path = str_replace( '\\', '/', $path );
		if ( '' === $path || '/' === $path[0] || false !== strpos( $path, "\0" ) || preg_match( '#^[a-z]:#i', $path ) ) {
			return false;
		}
		$blocked = '/^(php\d*|phtml|pht|phar|phps|pgif|inc|cgi|fcgi|pl|py|rb|sh|bash|asp|aspx|ascx|ashx|asmx|cer|jsp|jspx|exe|bat|cmd|dll|so|htaccess|htpasswd|ini|shtml|shtm|stm|html?|xhtml|xht|svg|svgz|js|mjs|swf|xml)$/i';
		foreach ( explode( '/', $path ) as $segment ) {
			if ( '' === $segment || '.' === $segment[0] || '..' === $segment ) {
				return false;
			}
			if ( ! preg_match( '/^[\p{L}\p{M}\p{N} _\-\.\(\)\[\]@+~,]+$/u', $segment ) ) {
				return false;
			}
		}
		$parts = explode( '.', basename( $path ) );
		array_shift( $parts ); // File name before the first dot.
		foreach ( $parts as $ext ) {
			if ( preg_match( $blocked, $ext ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Save an uploaded .zip into a folder with WordPress' own uploader (wp_handle_upload()).
	 *
	 * @param array  $file $_FILES entry.
	 * @param string $dir  Absolute target folder inside the uploads directory.
	 * @return string|WP_Error Absolute path of the saved file.
	 */
	public static function handle_zip_upload( array $file, string $dir ) {
		if ( ! function_exists( 'wp_handle_upload' ) ) {
			return new WP_Error( 'cvlms_upload', __( 'The file uploader is not available on this request.', 'cartvai-lms' ) );
		}
		wp_mkdir_p( $dir );
		$set_dir = static function ( $uploads ) use ( $dir ) {
			$uploads['path']   = $dir;
			$uploads['url']    = '';
			$uploads['subdir'] = '';
			return $uploads;
		};
		add_filter( 'upload_dir', $set_dir );
		$result = wp_handle_upload(
			$file,
			array(
				'test_form' => false,
				'mimes'     => array( 'zip' => 'application/zip' ),
			)
		);
		remove_filter( 'upload_dir', $set_dir );

		if ( empty( $result['file'] ) || ! empty( $result['error'] ) ) {
			return new WP_Error( 'cvlms_upload', (string) ( $result['error'] ?? __( 'The uploaded file could not be saved.', 'cartvai-lms' ) ) );
		}
		return (string) $result['file'];
	}

	/**
	 * Extract only approved entries of a .zip. Every entry name is checked before
	 * anything is written, so unwanted files (e.g. PHP) never reach the disk.
	 *
	 * @param string   $zip   Archive path.
	 * @param string   $dest  Destination folder.
	 * @param callable $allow Receives the normalised entry path ("data/posts.jsonl"); return true to extract it.
	 * @return int|WP_Error Number of extracted files.
	 */
	public static function extract_zip( string $zip, string $dest, callable $allow ) {
		if ( ! class_exists( 'ZipArchive' ) ) {
			return new WP_Error( 'cvlms_zip', __( 'The PHP Zip extension is required to import this file. Please ask your host to enable it.', 'cartvai-lms' ) );
		}
		$archive = new ZipArchive();
		if ( true !== $archive->open( $zip ) ) {
			return new WP_Error( 'cvlms_zip', __( 'The file is not a valid .zip archive.', 'cartvai-lms' ) );
		}

		$keep = array();
		for ( $i = 0; $i < $archive->numFiles; $i++ ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			$name = (string) $archive->getNameIndex( $i );
			$path = str_replace( '\\', '/', $name );
			if ( '' === $path || '/' === substr( $path, -1 ) ) {
				continue; // Folder entry.
			}
			// Reject absolute paths, drive letters, parent-folder segments and null bytes (zip slip).
			if ( '/' === $path[0] || preg_match( '#^[a-z]:#i', $path ) || preg_match( '#(^|/)\.\.(/|$)#', $path ) || false !== strpos( $path, "\0" ) ) {
				continue;
			}
			if ( ! self::is_safe_archive_path( $path ) ) {
				continue; // Hidden, oddly named or executable (also as an inner extension, e.g. "x.php.jpg").
			}
			if ( $allow( $path ) ) {
				$keep[] = $name;
			}
		}

		if ( empty( $keep ) ) {
			$archive->close();
			return 0;
		}
		wp_mkdir_p( $dest );
		$ok = $archive->extractTo( $dest, $keep );
		$archive->close();
		return $ok ? count( $keep ) : new WP_Error( 'cvlms_zip', __( 'The archive could not be extracted.', 'cartvai-lms' ) );
	}
}
