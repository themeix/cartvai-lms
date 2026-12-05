<?php
/**
 * Shared CartVai LMS helpers for curriculum, pricing, ratings, and metadata.
 *
 * @package CartVai_LMS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CBLMS_Helpers {

	/** @var array<int, array> */
	private static array $curriculum_cache = array();

	/**
	 * Resolve parent course ID from a course, topic, lesson, or quiz ID.
	 */
	public static function get_course_id_for_content( int $post_id ): int {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return 0;
		}
		if ( 'cv_course' === $post->post_type ) {
			return (int) $post->ID;
		}
		if ( 'cv_topic' === $post->post_type ) {
			return (int) $post->post_parent;
		}
		if ( in_array( $post->post_type, array( 'cv_lesson', 'cv_quiz' ), true ) ) {
			$topic_id = (int) $post->post_parent;
			$topic    = $topic_id ? get_post( $topic_id ) : null;
			if ( $topic && 'cv_topic' === $topic->post_type ) {
				return (int) $topic->post_parent;
			}
			return (int) get_post_meta( $post_id, '_cblms_course_id', true );
		}
		return 0;
	}

	/**
	 * Return ordered topics with ordered lessons and quizzes for a course.
	 *
	 * @return array<int, array{topic: WP_Post, items: WP_Post[]}>
	 */
	public static function get_course_curriculum( int $course_id ): array {
		if ( isset( self::$curriculum_cache[ $course_id ] ) ) {
			return self::$curriculum_cache[ $course_id ];
		}

		$topics = get_posts(
			array(
				'post_type'      => 'cv_topic',
				'post_status'    => 'publish',
				'post_parent'    => $course_id,
				'posts_per_page' => -1,
				'orderby'        => array( 'menu_order' => 'ASC', 'ID' => 'ASC' ),
			)
		);

		$curriculum = array();
		foreach ( $topics as $topic ) {
			$items        = get_posts(
				array(
					'post_type'      => array( 'cv_lesson', 'cv_quiz' ),
					'post_status'    => 'publish',
					'post_parent'    => $topic->ID,
					'posts_per_page' => -1,
					'orderby'        => array( 'menu_order' => 'ASC', 'ID' => 'ASC' ),
				)
			);
			$curriculum[] = array(
				'topic' => $topic,
				'items' => $items,
			);
		}

		self::$curriculum_cache[ $course_id ] = $curriculum;
		return $curriculum;
	}

	/**
	 * Flatten ordered lessons and quizzes for a course.
	 *
	 * @return WP_Post[]
	 */
	public static function get_flat_curriculum_items( int $course_id ): array {
		$flat = array();
		foreach ( self::get_course_curriculum( $course_id ) as $section ) {
			foreach ( $section['items'] as $item ) {
				$flat[] = $item;
			}
		}
		return $flat;
	}

	/**
	 * Compute previous and next lesson/quiz items.
	 *
	 * @return array{prev: WP_Post|null, next: WP_Post|null, index: int, total: int}
	 */
	public static function get_prev_next_items( int $course_id, int $current_id ): array {
		$items = self::get_flat_curriculum_items( $course_id );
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
	 * Get the first lesson or quiz permalink for a course.
	 */
	public static function get_first_item_url( int $course_id ): string {
		$items = self::get_flat_curriculum_items( $course_id );
		if ( ! empty( $items ) ) {
			return (string) get_permalink( $items[0]->ID );
		}
		return (string) get_permalink( $course_id );
	}

	/**
	 * Check whether a lesson is marked as free preview.
	 */
	public static function is_lesson_preview( int $lesson_id ): bool {
		return (bool) get_post_meta( $lesson_id, '_cblms_is_preview', true );
	}

	/**
	 * Resolve linked CartVai product ID for a course.
	 */
	public static function get_course_product_id( int $course_id ): int {
		$cv_id = (int) get_post_meta( $course_id, '_cblms_product_id', true );
		if ( $cv_id > 0 && 'cartvai_product' === get_post_type( $cv_id ) ) {
			return $cv_id;
		}
		return 0;
	}

	/**
	 * Return structured pricing for a course using CartVai Products.
	 *
	 * @return array{is_paid: bool, product_id: int, price: float, regular_price: float, sale_price: float, price_html: string}
	 */
	public static function get_course_pricing( int $course_id ): array {
		$product_id = self::get_course_product_id( $course_id );
		$price_type = (string) get_post_meta( $course_id, '_cblms_price_type', true );

		if ( 'free' === $price_type || $product_id <= 0 ) {
			return array(
				'is_paid'       => false,
				'product_id'    => 0,
				'price'         => 0.0,
				'regular_price' => 0.0,
				'sale_price'    => 0.0,
				'price_html'    => '<span class="cblms-price-free">' . esc_html__( 'ফ্রি কোর্স', 'cartvai-lms' ) . '</span>',
			);
		}

		$reg  = (float) get_post_meta( $product_id, '_cartvai_price', true );
		$sale = (float) get_post_meta( $product_id, '_cartvai_sale_price', true );

		if ( $reg <= 0 && class_exists( 'CARTVAI_Products' ) ) {
			$prod = CARTVAI_Products::get( $product_id );
			if ( $prod ) {
				$reg  = (float) ( $prod->regular_price ?? $prod->price ?? 0 );
				$sale = (float) ( $prod->sale_price ?? 0 );
			}
		}

		$effective = ( $sale > 0 && $sale < $reg ) ? $sale : $reg;
		$fmt       = static function ( float $amount ): string {
			if ( class_exists( 'CARTVAI_Settings' ) ) {
				return CARTVAI_Settings::format_price( $amount );
			}
			return '৳ ' . number_format_i18n( $amount, 0 );
		};

		if ( $effective <= 0 ) {
			$html = '<span class="cblms-price-free">' . esc_html__( 'ফ্রি', 'cartvai-lms' ) . '</span>';
		} elseif ( $sale > 0 && $sale < $reg ) {
			$html = '<span class="cblms-price-sale">' . esc_html( $fmt( $sale ) ) . '</span> <del class="cblms-price-regular">' . esc_html( $fmt( $reg ) ) . '</del>';
		} else {
			$html = '<span class="cblms-price-sale">' . esc_html( $fmt( $effective ) ) . '</span>';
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
	 * Summarize lesson count, quiz count, and formatted duration for a course.
	 *
	 * @return array{lessons: int, quizzes: int, duration: string}
	 */
	public static function get_course_stats( int $course_id ): array {
		$lessons = 0;
		$quizzes = 0;
		foreach ( self::get_flat_curriculum_items( $course_id ) as $item ) {
			if ( 'cv_lesson' === $item->post_type ) {
				$lessons++;
			} elseif ( 'cv_quiz' === $item->post_type ) {
				$quizzes++;
			}
		}

		$dur   = get_post_meta( $course_id, '_cblms_duration', true );
		$parts = array();
		if ( is_array( $dur ) ) {
			$h = (int) ( $dur['hours'] ?? 0 );
			$m = (int) ( $dur['minutes'] ?? 0 );
			if ( $h > 0 ) {
				$parts[] = $h . ' ঘণ্টা';
			}
			if ( $m > 0 ) {
				$parts[] = $m . ' মিনিট';
			}
		}

		return array(
			'lessons'  => $lessons,
			'quizzes'  => $quizzes,
			'duration' => implode( ' ', $parts ),
		);
	}

	/**
	 * Format lesson runtime metadata.
	 */
	public static function get_lesson_duration_text( int $lesson_id ): string {
		$video = get_post_meta( $lesson_id, '_cblms_video', true );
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
			if ( $h + $m + $s === 0 ) {
				return '';
			}
			return $h > 0
				? sprintf( '%d:%02d:%02d', $h, $m, $s )
				: sprintf( '%d:%02d', $m, $s );
		}
		return '';
	}

	/**
	 * Fetch course rating summary (`cblms_course_rating`).
	 *
	 * @return array{average: float, count: int}
	 */
	public static function get_course_rating( int $course_id ): array {
		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COUNT(c.comment_ID) AS cnt, AVG(CAST(cm.meta_value AS DECIMAL(3,2))) AS avg_rating
				 FROM {$wpdb->comments} c
				 JOIN {$wpdb->commentmeta} cm ON cm.comment_id = c.comment_ID AND cm.meta_key = 'cblms_rating'
				 WHERE c.comment_post_ID = %d AND c.comment_approved IN ('1', 'approved') AND c.comment_type = 'cblms_course_rating'",
				$course_id
			)
		);
		return array(
			'average' => $row && $row->avg_rating ? round( (float) $row->avg_rating, 1 ) : 0.0,
			'count'   => $row ? (int) $row->cnt : 0,
		);
	}

	/**
	 * Fetch latest course reviews.
	 */
	public static function get_course_reviews( int $course_id, int $limit = 10 ): array {
		global $wpdb;
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT c.comment_ID, c.user_id, c.comment_author, c.comment_content, c.comment_date, cm.meta_value AS rating
				 FROM {$wpdb->comments} c
				 LEFT JOIN {$wpdb->commentmeta} cm ON cm.comment_id = c.comment_ID AND cm.meta_key = 'cblms_rating'
				 WHERE c.comment_post_ID = %d AND c.comment_approved IN ('1', 'approved') AND c.comment_type = 'cblms_course_rating'
				 ORDER BY c.comment_date DESC LIMIT %d",
				$course_id,
				$limit
			)
		) ?: array();
	}

	/**
	 * Parse multiline meta text (benefits, requirements, material includes).
	 *
	 * @return string[]
	 */
	public static function parse_lines( string $raw ): array {
		if ( '' === trim( $raw ) ) {
			return array();
		}
		$lines = preg_split( '/\r\n|\r|\n/', $raw );
		$out   = array();
		foreach ( $lines as $line ) {
			$clean = trim( explode( '|', $line )[0] );
			if ( '' !== $clean ) {
				$out[] = $clean;
			}
		}
		return $out;
	}

	/**
	 * Check if a user has instructor or administrator privileges for CartVai LMS.
	 */
	public static function is_instructor( int $user_id = 0 ): bool {
		if ( ! $user_id ) {
			$user_id = get_current_user_id();
		}
		if ( $user_id <= 0 ) {
			return false;
		}
		return user_can( $user_id, 'manage_options' ) || user_can( $user_id, 'cblms_instructor' );
	}
}
