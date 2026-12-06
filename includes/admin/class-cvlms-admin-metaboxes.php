<?php
/**
 * Course, lesson and quiz editor meta boxes.
 *
 * @package CartVai_LMS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Meta boxes.
 */
class CVLMS_Admin_Metaboxes {

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_action( 'add_meta_boxes', array( __CLASS__, 'register' ) );
		add_action( 'save_post_cvlms_course', array( __CLASS__, 'save_course' ), 10, 2 );
		add_action( 'save_post_cvlms_lesson', array( __CLASS__, 'save_lesson' ), 10, 2 );
		add_action( 'save_post_cvlms_quiz', array( __CLASS__, 'save_quiz' ), 10, 2 );
		add_filter( 'wp_insert_post_data', array( __CLASS__, 'set_item_parent' ), 10, 2 );
		add_filter( 'postbox_classes_cvlms_course_cvlms_curriculum', array( __CLASS__, 'postbox_class' ) );
		add_filter( 'postbox_classes_cvlms_course_cvlms_course_settings', array( __CLASS__, 'postbox_class' ) );
		add_filter( 'postbox_classes_cvlms_lesson_cvlms_lesson_settings', array( __CLASS__, 'postbox_class' ) );
		add_filter( 'postbox_classes_cvlms_quiz_cvlms_quiz_settings', array( __CLASS__, 'postbox_class' ) );
		add_filter( 'postbox_classes_cvlms_quiz_cvlms_quiz_questions', array( __CLASS__, 'postbox_class' ) );
	}

	/**
	 * Extra class on LMS boxes.
	 *
	 * @param string[] $classes Classes.
	 */
	public static function postbox_class( array $classes ): array {
		$classes[] = 'cvlms-postbox';
		return $classes;
	}

	/**
	 * Register boxes.
	 */
	public static function register(): void {
		add_meta_box( 'cvlms_curriculum', __( 'Curriculum', 'cartvai-lms' ), array( __CLASS__, 'render_curriculum' ), 'cvlms_course', 'normal', 'high' );
		add_meta_box( 'cvlms_course_settings', __( 'Course settings', 'cartvai-lms' ), array( __CLASS__, 'render_course' ), 'cvlms_course', 'normal', 'high' );
		add_meta_box( 'cvlms_lesson_settings', __( 'Lesson settings', 'cartvai-lms' ), array( __CLASS__, 'render_lesson' ), 'cvlms_lesson', 'normal', 'high' );
		add_meta_box( 'cvlms_quiz_questions', __( 'Questions', 'cartvai-lms' ), array( __CLASS__, 'render_questions' ), 'cvlms_quiz', 'normal', 'high' );
		add_meta_box( 'cvlms_quiz_settings', __( 'Quiz settings', 'cartvai-lms' ), array( __CLASS__, 'render_quiz' ), 'cvlms_quiz', 'normal', 'high' );
	}

	/* --------------------------------------------------------------- helpers */

	/**
	 * Labelled field wrapper.
	 *
	 * @param string   $label Label.
	 * @param string   $for   Input ID.
	 * @param callable $field Renderer.
	 * @param string   $help  Help text.
	 */
	private static function field( string $label, string $for, callable $field, string $help = '' ): void {
		echo '<div class="cv-form-group cv:m-0!">';
		echo '<label class="cv-label" for="' . esc_attr( $for ) . '">' . esc_html( $label ) . '</label>';
		$field();
		if ( '' !== $help ) {
			echo '<p class="cv-form-help">' . esc_html( $help ) . '</p>';
		}
		echo '</div>';
	}

	/**
	 * Toggle with label.
	 *
	 * @param string $name  Field name.
	 * @param bool   $on    Checked.
	 * @param string $title Title.
	 * @param string $desc  Description.
	 */
	private static function toggle( string $name, bool $on, string $title, string $desc = '' ): void {
		$id = 'cvlms-' . sanitize_key( $name );
		echo '<div class="cv:flex cv:items-start cv:justify-between cv:gap-4 cv:p-3.5 cv:rounded-lg cv:border cv:border-slate-200">';
		echo '<div><label for="' . esc_attr( $id ) . '" class="cv:text-sm cv:font-semibold cv:text-slate-900">' . esc_html( $title ) . '</label>';
		if ( $desc ) {
			echo '<p class="cv:text-xs cv:text-slate-500 cv:m-0 cv:mt-0.5">' . esc_html( $desc ) . '</p>';
		}
		echo '</div><label class="cv-toggle cv:shrink-0"><input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="1" ' . checked( $on, true, false ) . ' /><span class="cv-toggle-slider"></span></label></div>';
	}

	/**
	 * Tab navigation inside a box.
	 *
	 * @param array<string,string> $tabs Tabs.
	 */
	private static function tabs( array $tabs ): void {
		echo '<div class="cv:inline-flex cv:p-0.5 cv:bg-slate-100 cv:rounded-lg cv:mb-4 cv:flex-wrap" role="tablist">';
		$first = true;
		foreach ( $tabs as $key => $label ) {
			echo '<button type="button" role="tab" data-cvlms-tab="' . esc_attr( $key ) . '" aria-selected="' . ( $first ? 'true' : 'false' ) . '" class="cvlms-tab-btn cv:px-3 cv:py-1.5 cv:text-xs cv:rounded-md cv:border-0 cv:cursor-pointer ' . ( $first ? 'is-active cv:bg-white cv:text-cartvai-primary! cv:font-semibold cv:shadow-xs' : 'cv:bg-transparent cv:text-slate-600 cv:font-medium' ) . '">' . esc_html( $label ) . '</button>';
			$first = false;
		}
		echo '</div>';
	}

	/**
	 * Video source fields shared by courses (intro) and lessons.
	 *
	 * @param int $post_id Post ID.
	 */
	private static function video_fields( int $post_id ): void {
		$video     = get_post_meta( $post_id, '_cvlms_video', true );
		$video     = is_array( $video ) ? $video : array();
		$src       = CVLMS_Video_Player::get_post_video( $post_id );
		$att_id    = absint( $video['attachment_id'] ?? 0 );
		$url       = $att_id ? '' : $src['url'];
		$shortcode = (string) ( $video['source_shortcode'] ?? '' );
		?>
		<div class="cv:grid cv:grid-cols-1 cv:md:grid-cols-2 cv:gap-4" data-cvlms-video>
			<?php
			self::field(
				__( 'Video URL', 'cartvai-lms' ),
				'cvlms-video-url',
				static function () use ( $url, $att_id, $shortcode ) {
					echo '<div class="cv:flex cv:gap-2">';
					echo '<input type="url" id="cvlms-video-url" name="cvlms_video[url]" class="cv-input" value="' . esc_attr( $url ) . '" placeholder="https://www.youtube.com/watch?v=…" />';
					echo '<input type="hidden" name="cvlms_video[attachment_id]" value="' . esc_attr( (string) $att_id ) . '" data-cvlms-video-att />';
					echo '<button type="button" class="cv-btn cv-btn-secondary cv-btn-sm" data-cvlms-video-pick>' . esc_html__( 'Upload', 'cartvai-lms' ) . '</button>';
					echo '</div>';
					echo '<p class="cv-form-help" data-cvlms-video-file>' . ( $att_id ? esc_html( sprintf( /* translators: %s: file name */ __( 'Media file: %s', 'cartvai-lms' ), wp_basename( (string) get_attached_file( $att_id ) ) ) ) : esc_html__( 'YouTube, Vimeo or a direct .mp4 link.', 'cartvai-lms' ) ) . '</p>';
					if ( $shortcode && '' === $url && ! $att_id ) {
						echo '<p class="cv-form-help cv:text-amber-700">' . esc_html( sprintf( /* translators: %s: shortcode, e.g. [fvplayer id="4"] */ __( 'Imported video %s was not found on this site. Paste the video URL here, or import FV Player\'s data, to show it.', 'cartvai-lms' ), $shortcode ) ) . '</p>';
					} elseif ( $shortcode ) {
						echo '<p class="cv-form-help">' . esc_html( sprintf( /* translators: %s: shortcode, e.g. [fvplayer id="4"] */ __( 'Imported from %s.', 'cartvai-lms' ), $shortcode ) ) . '</p>';
					}
				}
			);
			self::field(
				__( 'Poster image URL', 'cartvai-lms' ),
				'cvlms-video-poster',
				static function () use ( $src ) {
					echo '<input type="url" id="cvlms-video-poster" name="cvlms_video[poster_url]" class="cv-input" value="' . esc_attr( $src['poster'] ) . '" placeholder="' . esc_attr__( 'Optional — YouTube thumbnail is used by default', 'cartvai-lms' ) . '" />';
				}
			);
			?>
		</div>
		<?php
	}

	/**
	 * Save video meta from the shared fields.
	 *
	 * @param int $post_id Post ID.
	 */
	private static function save_video( int $post_id ): void {
		if ( ! isset( $_POST['cvlms_video'] ) || ! is_array( $_POST['cvlms_video'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified by caller.
			return;
		}
		$in       = wp_unslash( $_POST['cvlms_video'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized below.
		$existing = get_post_meta( $post_id, '_cvlms_video', true );
		$existing = is_array( $existing ) ? $existing : array();
		$att_id   = absint( $in['attachment_id'] ?? 0 );
		$url      = esc_url_raw( trim( (string) ( $in['url'] ?? '' ) ) );
		if ( $att_id && ( 'attachment' !== get_post_type( $att_id ) || ! current_user_can( 'edit_post', $att_id ) ) ) {
			$att_id = 0;
		}
		$video = array(
			'source'        => $att_id ? 'attachment' : ( $url ? 'url' : '' ),
			'url'           => $att_id ? '' : $url,
			'attachment_id' => $att_id,
			'poster_url'    => esc_url_raw( trim( (string) ( $in['poster_url'] ?? '' ) ) ),
			'playtime'      => preg_replace( '/[^0-9:]/', '', (string) ( $in['playtime'] ?? ( $existing['playtime'] ?? '' ) ) ),
		);
		// Keep sources from an import (FV Player shortcode, Tutor LMS fields) so an empty URL field never erases them.
		foreach ( array( 'source_shortcode', 'source_youtube', 'source_vimeo', 'source_external_url', 'source_video_id', 'source_embedded', 'runtime' ) as $key ) {
			if ( isset( $existing[ $key ] ) && '' !== $existing[ $key ] && array() !== $existing[ $key ] ) {
				$video[ $key ] = $existing[ $key ];
			}
		}
		if ( '' === $video['source'] && '' === $video['playtime'] && empty( $video['source_shortcode'] ) && empty( $video['source_youtube'] ) && empty( $video['source_vimeo'] ) && empty( $video['source_external_url'] ) && empty( $video['source_video_id'] ) && empty( $video['source_embedded'] ) ) {
			delete_post_meta( $post_id, '_cvlms_video' );
			return;
		}
		update_post_meta( $post_id, '_cvlms_video', $video );
	}

	/**
	 * Common save guard.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $nonce   Nonce action/field.
	 */
	private static function can_save( int $post_id, string $nonce ): bool {
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) ) {
			return false;
		}
		if ( ! isset( $_POST[ $nonce ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ $nonce ] ) ), $nonce ) ) {
			return false;
		}
		return current_user_can( 'edit_post', $post_id );
	}

	/* --------------------------------------------------------------- course */

	/**
	 * Curriculum builder root (rendered by admin.js).
	 *
	 * @param WP_Post $post Course.
	 */
	public static function render_curriculum( WP_Post $post ): void {
		echo '<div class="cartvai-wrap">';
		if ( 'auto-draft' === $post->post_status ) {
			echo '<p class="cv:text-sm cv:text-slate-500 cv:m-0 cv:py-2">' . esc_html__( 'Save the course as a draft to start building the curriculum.', 'cartvai-lms' ) . '</p></div>';
			return;
		}
		echo '<div class="cvlms-builder" data-cvlms-builder="' . esc_attr( (string) $post->ID ) . '"><p class="cv:text-sm cv:text-slate-400 cv:m-0 cv:py-4">' . esc_html__( 'Loading…', 'cartvai-lms' ) . '</p></div>';
		echo '</div>';
	}

	/**
	 * Course settings box.
	 *
	 * @param WP_Post $post Course.
	 */
	public static function render_course( WP_Post $post ): void {
		wp_nonce_field( 'cvlms_course_meta', 'cvlms_course_meta' );
		$id       = (int) $post->ID;
		$duration = get_post_meta( $id, '_cvlms_duration', true );
		$duration = is_array( $duration ) ? $duration : array();
		$product  = (int) get_post_meta( $id, '_cvlms_product_id', true );
		$ptype    = (string) get_post_meta( $id, '_cvlms_price_type', true ) ?: ( $product ? 'paid' : 'free' );
		echo '<div class="cartvai-wrap" data-cvlms-tabs>';
		self::tabs(
			array(
				'general' => __( 'General', 'cartvai-lms' ),
				'pricing' => __( 'Pricing', 'cartvai-lms' ),
				'media'   => __( 'Intro video', 'cartvai-lms' ),
				'access'  => __( 'Access & completion', 'cartvai-lms' ),
			)
		);
		?>
		<div data-cvlms-panel="general" class="cv:space-y-4">
			<div class="cv:grid cv:grid-cols-1 cv:md:grid-cols-3 cv:gap-4">
				<?php
				self::field(
					__( 'Level', 'cartvai-lms' ),
					'cvlms-level',
					static function () use ( $id ) {
						$cur = (string) get_post_meta( $id, '_cvlms_level', true );
						echo '<select id="cvlms-level" name="cvlms_level" class="cv-select">';
						foreach ( CVLMS_Frontend::levels() as $k => $label ) {
							echo '<option value="' . esc_attr( $k ) . '"' . selected( $cur, $k, false ) . '>' . esc_html( $label ) . '</option>';
						}
						echo '</select>';
					}
				);
				self::field(
					__( 'Duration — hours', 'cartvai-lms' ),
					'cvlms-dur-h',
					static function () use ( $duration ) {
						echo '<input id="cvlms-dur-h" type="number" min="0" max="999" name="cvlms_duration[hours]" class="cv-input" value="' . esc_attr( (string) absint( $duration['hours'] ?? 0 ) ) . '" />';
					}
				);
				self::field(
					__( 'Duration — minutes', 'cartvai-lms' ),
					'cvlms-dur-m',
					static function () use ( $duration ) {
						echo '<input id="cvlms-dur-m" type="number" min="0" max="59" name="cvlms_duration[minutes]" class="cv-input" value="' . esc_attr( (string) absint( $duration['minutes'] ?? 0 ) ) . '" />';
					}
				);
				?>
			</div>
			<?php
			$lists = array(
				'benefits'     => array( __( 'What students will learn', 'cartvai-lms' ), __( 'One point per line.', 'cartvai-lms' ) ),
				'requirements' => array( __( 'Requirements', 'cartvai-lms' ), __( 'One requirement per line.', 'cartvai-lms' ) ),
				'materials'    => array( __( 'This course includes', 'cartvai-lms' ), __( 'e.g. "Downloadable resources" — one per line.', 'cartvai-lms' ) ),
			);
			echo '<div class="cv:grid cv:grid-cols-1 cv:md:grid-cols-3 cv:gap-4">';
			foreach ( $lists as $key => $l ) {
				self::field(
					$l[0],
					'cvlms-' . $key,
					static function () use ( $id, $key ) {
						echo '<textarea id="cvlms-' . esc_attr( $key ) . '" name="cvlms_' . esc_attr( $key ) . '" rows="6" class="cv-textarea">' . esc_textarea( (string) get_post_meta( $id, '_cvlms_' . $key, true ) ) . '</textarea>';
					},
					$l[1]
				);
			}
			echo '</div>';
			?>
		</div>

		<div data-cvlms-panel="pricing" class="cv:space-y-4" hidden>
			<div class="cv:grid cv:grid-cols-2 cv:gap-3 cv:max-w-xl">
				<?php
				foreach ( array(
					'free' => array( __( 'Free', 'cartvai-lms' ), __( 'Anyone logged in can enroll.', 'cartvai-lms' ), 'dashicons-unlock' ),
					'paid' => array( __( 'Paid', 'cartvai-lms' ), __( 'Sold through a CartVai product.', 'cartvai-lms' ), 'dashicons-cart' ),
				) as $k => $p ) :
					?>
					<label class="cv:flex cv:items-start cv:gap-3 cv:p-3.5 cv:rounded-xl cv:border-2 cv:cursor-pointer <?php echo $ptype === $k ? 'cv:border-cartvai-primary cv:bg-blue-50/50' : 'cv:border-slate-200'; ?>" data-cvlms-choice>
						<input type="radio" name="cvlms_price_type" value="<?php echo esc_attr( $k ); ?>" <?php checked( $ptype, $k ); ?> class="cv:mt-1" />
						<span><span class="cv:flex cv:items-center cv:gap-1.5 cv:text-sm cv:font-semibold cv:text-slate-900"><span class="dashicons <?php echo esc_attr( $p[2] ); ?> cv:text-base"></span><?php echo esc_html( $p[0] ); ?></span><span class="cv:block cv:text-xs cv:text-slate-500 cv:mt-0.5"><?php echo esc_html( $p[1] ); ?></span></span>
					</label>
				<?php endforeach; ?>
			</div>
			<div data-cvlms-paid class="cv:max-w-xl" <?php echo 'paid' === $ptype ? '' : 'hidden'; ?>>
				<?php
				self::field(
					__( 'CartVai product', 'cartvai-lms' ),
					'cvlms-product',
					static function () use ( $product ) {
						$args = array(
							'post_type'      => 'cartvai_product',
							'post_status'    => array( 'publish', 'private', 'draft' ),
							'posts_per_page' => 300,
							'orderby'        => 'title',
							'order'          => 'ASC',
						);
						if ( ! CVLMS_Permissions::is_manager() ) {
							$args['author'] = get_current_user_id();
						}
						$products = post_type_exists( 'cartvai_product' ) ? get_posts( $args ) : array();
						echo '<select id="cvlms-product" name="cvlms_product_id" class="cv-select"><option value="0">' . esc_html__( '— Select a product —', 'cartvai-lms' ) . '</option>';
						foreach ( $products as $p ) {
							$price = (float) get_post_meta( $p->ID, '_cartvai_price', true );
							echo '<option value="' . esc_attr( (string) $p->ID ) . '"' . selected( $product, (int) $p->ID, false ) . '>' . esc_html( get_the_title( $p ) . ( $price > 0 ? ' — ' . CVLMS_Helpers::format_price( $price ) : '' ) ) . '</option>';
						}
						echo '</select>';
					},
					__( 'Students who buy this product are enrolled automatically when the order reaches an access status.', 'cartvai-lms' )
				);
				if ( current_user_can( 'edit_posts' ) && post_type_exists( 'cartvai_product' ) ) {
					echo '<a class="cv:inline-flex cv:items-center cv:gap-1 cv:text-xs cv:font-semibold cv:text-cartvai-primary! cv:mt-2" href="' . esc_url( admin_url( 'post-new.php?post_type=cartvai_product' ) ) . '" target="_blank" rel="noopener"><span class="dashicons dashicons-plus-alt2 cv:text-sm"></span>' . esc_html__( 'Create a new product', 'cartvai-lms' ) . '</a>';
				}
				?>
			</div>
		</div>

		<div data-cvlms-panel="media" hidden>
			<?php self::video_fields( $id ); ?>
			<p class="cv-form-help cv:mt-3"><?php esc_html_e( 'Shown on the course page above the enroll button. Falls back to the featured image.', 'cartvai-lms' ); ?></p>
		</div>

		<div data-cvlms-panel="access" class="cv:space-y-3 cv:max-w-2xl" hidden>
			<?php
			self::toggle( 'cvlms_sequential', (bool) get_post_meta( $id, '_cvlms_sequential', true ), __( 'Sequential learning', 'cartvai-lms' ), __( 'Students must complete each lesson before the next one unlocks.', 'cartvai-lms' ) );
			self::toggle( 'cvlms_cert_enabled', ! get_post_meta( $id, '_cvlms_cert_disabled', true ), __( 'Certificate of completion', 'cartvai-lms' ), __( 'Award a certificate when the course is 100% complete.', 'cartvai-lms' ) );
			?>
			<p class="cv-form-help"><?php esc_html_e( 'Drip schedules are set on each lesson ("Unlock after N days").', 'cartvai-lms' ); ?></p>
		</div>
		<?php
		echo '</div>';
	}

	/**
	 * Save course meta.
	 *
	 * @param int     $post_id Course ID.
	 * @param WP_Post $post    Post.
	 */
	public static function save_course( $post_id, $post ): void {
		if ( ! self::can_save( (int) $post_id, 'cvlms_course_meta' ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in can_save().
		$level = sanitize_key( wp_unslash( $_POST['cvlms_level'] ?? '' ) );
		update_post_meta( $post_id, '_cvlms_level', array_key_exists( $level, CVLMS_Frontend::levels() ) ? $level : 'all_levels' );

		$dur = isset( $_POST['cvlms_duration'] ) && is_array( $_POST['cvlms_duration'] ) ? wp_unslash( $_POST['cvlms_duration'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		update_post_meta(
			$post_id,
			'_cvlms_duration',
			array(
				'hours'   => min( 999, absint( $dur['hours'] ?? 0 ) ),
				'minutes' => min( 59, absint( $dur['minutes'] ?? 0 ) ),
			)
		);

		foreach ( array( 'benefits', 'requirements', 'materials' ) as $key ) {
			if ( isset( $_POST[ 'cvlms_' . $key ] ) ) {
				update_post_meta( $post_id, '_cvlms_' . $key, sanitize_textarea_field( wp_unslash( $_POST[ 'cvlms_' . $key ] ) ) );
			}
		}

		$ptype = 'paid' === sanitize_key( wp_unslash( $_POST['cvlms_price_type'] ?? '' ) ) ? 'paid' : 'free';
		update_post_meta( $post_id, '_cvlms_price_type', $ptype );
		$product = absint( $_POST['cvlms_product_id'] ?? 0 );
		$allowed = $product && 'cartvai_product' === get_post_type( $product ) && ( CVLMS_Permissions::is_manager() || current_user_can( 'edit_post', $product ) || (int) get_post_field( 'post_author', $product ) === get_current_user_id() );
		if ( 'paid' === $ptype && $allowed ) {
			update_post_meta( $post_id, '_cvlms_product_id', $product );
		} elseif ( 'free' === $ptype || 0 === $product ) {
			delete_post_meta( $post_id, '_cvlms_product_id' );
		}

		if ( ! empty( $_POST['cvlms_sequential'] ) ) {
			update_post_meta( $post_id, '_cvlms_sequential', 1 );
		} else {
			delete_post_meta( $post_id, '_cvlms_sequential' );
		}
		if ( empty( $_POST['cvlms_cert_enabled'] ) ) {
			update_post_meta( $post_id, '_cvlms_cert_disabled', 1 );
		} else {
			delete_post_meta( $post_id, '_cvlms_cert_disabled' );
		}
		// phpcs:enable
		self::save_video( (int) $post_id );
		CVLMS_Helpers::flush_cache();
	}

	/* ------------------------------------------------------- lesson / quiz */

	/**
	 * Course → topic select for lessons and quizzes.
	 *
	 * @param WP_Post $post Item.
	 */
	private static function topic_select( WP_Post $post ): void {
		$current = (int) $post->post_parent;
		$scope   = CVLMS_Permissions::managed_course_ids();
		$args    = array(
			'post_type'      => 'cvlms_course',
			'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
			'posts_per_page' => 500,
			'orderby'        => 'title',
			'order'          => 'ASC',
		);
		if ( null !== $scope ) {
			$args['post__in'] = $scope ?: array( 0 );
		}
		self::field(
			__( 'Course & topic', 'cartvai-lms' ),
			'cvlms-topic',
			static function () use ( $args, $current ) {
				echo '<select id="cvlms-topic" name="cvlms_topic_id" class="cv-select"><option value="0">' . esc_html__( '— Not assigned —', 'cartvai-lms' ) . '</option>';
				foreach ( get_posts( $args ) as $course ) {
					$topics = get_posts(
						array(
							'post_type'      => 'cvlms_topic',
							'post_status'    => 'any',
							'post_parent'    => $course->ID,
							'posts_per_page' => -1,
							'orderby'        => 'menu_order',
							'order'          => 'ASC',
						)
					);
					if ( empty( $topics ) ) {
						continue;
					}
					echo '<optgroup label="' . esc_attr( get_the_title( $course ) ) . '">';
					foreach ( $topics as $t ) {
						echo '<option value="' . esc_attr( (string) $t->ID ) . '"' . selected( $current, (int) $t->ID, false ) . '>' . esc_html( $t->post_title ) . '</option>';
					}
					echo '</optgroup>';
				}
				echo '</select>';
			},
			__( 'Tip: you can also add and arrange lessons from the course\'s curriculum builder.', 'cartvai-lms' )
		);
	}

	/**
	 * Place lessons/quizzes under the chosen topic (permission checked).
	 *
	 * @param array $data    Post data.
	 * @param array $postarr Raw post array.
	 */
	public static function set_item_parent( $data, $postarr ) {
		if ( ! in_array( $data['post_type'], array( 'cvlms_lesson', 'cvlms_quiz' ), true ) || ! isset( $_POST['cvlms_topic_id'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return $data;
		}
		$nonce = 'cvlms_lesson' === $data['post_type'] ? 'cvlms_lesson_meta' : 'cvlms_quiz_meta';
		if ( ! isset( $_POST[ $nonce ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ $nonce ] ) ), $nonce ) ) {
			return $data;
		}
		$topic_id = absint( $_POST['cvlms_topic_id'] );
		if ( 0 === $topic_id ) {
			$data['post_parent'] = 0;
			return $data;
		}
		if ( 'cvlms_topic' !== get_post_type( $topic_id ) || ! CVLMS_Permissions::can_manage_course( (int) get_post_field( 'post_parent', $topic_id ) ) ) {
			return $data;
		}
		if ( (int) $data['post_parent'] !== $topic_id ) {
			$data['post_parent'] = $topic_id;
			$siblings            = get_posts(
				array(
					'post_type'      => array( 'cvlms_lesson', 'cvlms_quiz' ),
					'post_status'    => 'any',
					'post_parent'    => $topic_id,
					'posts_per_page' => 1,
					'orderby'        => 'menu_order',
					'order'          => 'DESC',
				)
			);
			$data['menu_order']  = $siblings ? (int) $siblings[0]->menu_order + 1 : 0;
		}
		return $data;
	}

	/**
	 * Lesson box.
	 *
	 * @param WP_Post $post Lesson.
	 */
	public static function render_lesson( WP_Post $post ): void {
		wp_nonce_field( 'cvlms_lesson_meta', 'cvlms_lesson_meta' );
		$id      = (int) $post->ID;
		$video   = get_post_meta( $id, '_cvlms_video', true );
		$video   = is_array( $video ) ? $video : array();
		$files   = array_filter( array_map( 'absint', (array) get_post_meta( $id, '_cvlms_attachments', true ) ) );
		echo '<div class="cartvai-wrap cv:space-y-5">';
		echo '<div class="cv:grid cv:grid-cols-1 cv:md:grid-cols-2 cv:gap-4">';
		self::topic_select( $post );
		self::field(
			__( 'Unlock after (days)', 'cartvai-lms' ),
			'cvlms-drip',
			static function () use ( $id ) {
				echo '<input id="cvlms-drip" type="number" min="0" max="3650" name="cvlms_drip_days" class="cv-input cv:w-32!" value="' . esc_attr( (string) absint( get_post_meta( $id, '_cvlms_drip_days', true ) ) ) . '" />';
			},
			__( 'Drip content: days after enrollment before this lesson opens. 0 = immediately.', 'cartvai-lms' )
		);
		echo '</div>';

		echo '<div class="cv:pt-4 cv:border-t cv:border-slate-100"><h3 class="cv:text-sm cv:font-semibold cv:text-slate-900 cv:mb-3">' . esc_html__( 'Video', 'cartvai-lms' ) . '</h3>';
		self::video_fields( $id );
		echo '<div class="cv:mt-4 cv:max-w-xs">';
		self::field(
			__( 'Video length', 'cartvai-lms' ),
			'cvlms-playtime',
			static function () use ( $video ) {
				echo '<input id="cvlms-playtime" type="text" name="cvlms_video[playtime]" class="cv-input" pattern="[0-9:]*" value="' . esc_attr( (string) ( $video['playtime'] ?? '' ) ) . '" placeholder="12:30" />';
			},
			__( 'Shown in the curriculum, e.g. 12:30.', 'cartvai-lms' )
		);
		echo '</div></div>';

		echo '<div class="cv:pt-4 cv:border-t cv:border-slate-100 cv:space-y-3">';
		self::toggle( 'cvlms_is_preview', CVLMS_Helpers::is_lesson_preview( $id ), __( 'Free preview', 'cartvai-lms' ), __( 'Anyone can watch this lesson without enrolling.', 'cartvai-lms' ) );
		echo '</div>';

		echo '<div class="cv:pt-4 cv:border-t cv:border-slate-100" data-cvlms-files>';
		echo '<h3 class="cv:text-sm cv:font-semibold cv:text-slate-900 cv:mb-1">' . esc_html__( 'Resources', 'cartvai-lms' ) . '</h3>';
		echo '<p class="cv-form-help cv:mb-3">' . esc_html__( 'Downloadable files shown below the lesson for enrolled students.', 'cartvai-lms' ) . '</p>';
		echo '<ul class="cv:space-y-1.5 cv:m-0 cv:mb-3 cv:p-0 cv:list-none" data-cvlms-files-list>';
		foreach ( $files as $fid ) {
			echo '<li class="cv:flex cv:items-center cv:justify-between cv:gap-2 cv:px-3 cv:py-2 cv:rounded-lg cv:bg-slate-50 cv:text-xs cv:m-0"><span class="cv:flex cv:items-center cv:gap-2"><span class="dashicons dashicons-media-default cv:text-sm"></span>' . esc_html( get_the_title( $fid ) ?: wp_basename( (string) get_attached_file( $fid ) ) ) . '</span><input type="hidden" name="cvlms_attachments[]" value="' . esc_attr( (string) $fid ) . '" /><button type="button" class="cv-btn cv-btn-ghost cv-btn-xs" data-cvlms-file-remove>' . esc_html__( 'Remove', 'cartvai-lms' ) . '</button></li>';
		}
		echo '</ul><button type="button" class="cv-btn cv-btn-secondary cv-btn-sm" data-cvlms-files-add><span class="dashicons dashicons-paperclip cv:text-sm"></span>' . esc_html__( 'Add files', 'cartvai-lms' ) . '</button>';
		echo '</div>';
		echo '</div>';
	}

	/**
	 * Save lesson meta.
	 *
	 * @param int     $post_id Lesson ID.
	 * @param WP_Post $post    Post.
	 */
	public static function save_lesson( $post_id, $post ): void {
		if ( ! self::can_save( (int) $post_id, 'cvlms_lesson_meta' ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in can_save().
		update_post_meta( $post_id, '_cvlms_drip_days', min( 3650, absint( $_POST['cvlms_drip_days'] ?? 0 ) ) );
		if ( ! empty( $_POST['cvlms_is_preview'] ) ) {
			update_post_meta( $post_id, '_cvlms_is_preview', 1 );
		} else {
			delete_post_meta( $post_id, '_cvlms_is_preview' );
		}
		$files = isset( $_POST['cvlms_attachments'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['cvlms_attachments'] ) ) : array();
		$files = array_values(
			array_filter(
				array_unique( $files ),
				static function ( $fid ) {
					return 'attachment' === get_post_type( $fid ) && current_user_can( 'edit_post', $fid );
				}
			)
		);
		// phpcs:enable
		if ( $files ) {
			update_post_meta( $post_id, '_cvlms_attachments', $files );
		} else {
			delete_post_meta( $post_id, '_cvlms_attachments' );
		}
		self::save_video( (int) $post_id );
		CVLMS_Helpers::flush_cache();
	}

	/**
	 * Quiz questions root (rendered by admin.js).
	 *
	 * @param WP_Post $post Quiz.
	 */
	public static function render_questions( WP_Post $post ): void {
		echo '<div class="cartvai-wrap">';
		if ( 'auto-draft' === $post->post_status ) {
			echo '<p class="cv:text-sm cv:text-slate-500 cv:m-0 cv:py-2">' . esc_html__( 'Save the quiz as a draft to start adding questions.', 'cartvai-lms' ) . '</p></div>';
			return;
		}
		echo '<div class="cvlms-qeditor" data-cvlms-questions="' . esc_attr( (string) $post->ID ) . '"><p class="cv:text-sm cv:text-slate-400 cv:m-0 cv:py-4">' . esc_html__( 'Loading…', 'cartvai-lms' ) . '</p></div>';
		echo '</div>';
	}

	/**
	 * Quiz settings box.
	 *
	 * @param WP_Post $post Quiz.
	 */
	public static function render_quiz( WP_Post $post ): void {
		wp_nonce_field( 'cvlms_quiz_meta', 'cvlms_quiz_meta' );
		$o = CVLMS_Quizzes::get_quiz_options( (int) $post->ID );
		echo '<div class="cartvai-wrap cv:space-y-5">';
		echo '<div class="cv:grid cv:grid-cols-1 cv:md:grid-cols-2 cv:gap-4">';
		self::topic_select( $post );
		self::field(
			__( 'Show correct answers', 'cartvai-lms' ),
			'cvlms-reveal',
			static function () use ( $o ) {
				$opts = array(
					'pass_or_final' => __( 'After passing or using all attempts (recommended)', 'cartvai-lms' ),
					'always'        => __( 'Always, right after each attempt', 'cartvai-lms' ),
					'never'         => __( 'Never', 'cartvai-lms' ),
				);
				echo '<select id="cvlms-reveal" name="cvlms_quiz[reveal_answers]" class="cv-select">';
				foreach ( $opts as $k => $label ) {
					echo '<option value="' . esc_attr( $k ) . '"' . selected( (string) $o['reveal_answers'], $k, false ) . '>' . esc_html( $label ) . '</option>';
				}
				echo '</select>';
			},
			__( 'Hiding answers until the last attempt prevents students from simply retrying with the right answers.', 'cartvai-lms' )
		);
		echo '</div><div class="cv:grid cv:grid-cols-1 cv:md:grid-cols-3 cv:gap-4">';
		self::field(
			__( 'Passing grade (%)', 'cartvai-lms' ),
			'cvlms-pass',
			static function () use ( $o ) {
				echo '<input id="cvlms-pass" type="number" min="0" max="100" name="cvlms_quiz[passing_grade]" class="cv-input" value="' . esc_attr( (string) (float) $o['passing_grade'] ) . '" />';
			}
		);
		self::field(
			__( 'Attempts allowed', 'cartvai-lms' ),
			'cvlms-attempts',
			static function () use ( $o ) {
				echo '<input id="cvlms-attempts" type="number" min="0" max="1000" name="cvlms_quiz[attempts_allowed]" class="cv-input" value="' . esc_attr( (string) absint( $o['attempts_allowed'] ) ) . '" />';
			},
			__( '0 = unlimited', 'cartvai-lms' )
		);
		self::field(
			__( 'Time limit (minutes)', 'cartvai-lms' ),
			'cvlms-time',
			static function () use ( $o ) {
				echo '<input id="cvlms-time" type="number" min="0" max="1440" name="cvlms_quiz[time_limit_min]" class="cv-input" value="' . esc_attr( (string) absint( $o['time_limit_min'] ) ) . '" />';
			},
			__( '0 = no limit. Enforced on the server.', 'cartvai-lms' )
		);
		echo '</div><div class="cv:grid cv:grid-cols-1 cv:md:grid-cols-2 cv:gap-3">';
		self::toggle( 'cvlms_quiz[shuffle_questions]', ! empty( $o['shuffle_questions'] ), __( 'Shuffle questions', 'cartvai-lms' ) );
		self::toggle( 'cvlms_quiz[shuffle_answers]', ! empty( $o['shuffle_answers'] ), __( 'Shuffle answers', 'cartvai-lms' ) );
		echo '</div></div>';
	}

	/**
	 * Save quiz meta.
	 *
	 * @param int     $post_id Quiz ID.
	 * @param WP_Post $post    Post.
	 */
	public static function save_quiz( $post_id, $post ): void {
		if ( ! self::can_save( (int) $post_id, 'cvlms_quiz_meta' ) ) {
			return;
		}
		$in   = isset( $_POST['cvlms_quiz'] ) && is_array( $_POST['cvlms_quiz'] ) ? wp_unslash( $_POST['cvlms_quiz'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce in can_save(); sanitized below.
		$opts = CVLMS_Quizzes::get_quiz_options( (int) $post_id );
		unset( $opts['time_limit'] );
		$opts['passing_grade']     = min( 100, max( 0, round( (float) ( $in['passing_grade'] ?? 80 ), 2 ) ) );
		$opts['attempts_allowed']  = min( 1000, absint( $in['attempts_allowed'] ?? 0 ) );
		$opts['time_limit_min']    = min( 1440, absint( $in['time_limit_min'] ?? 0 ) );
		$opts['reveal_answers']    = in_array( $in['reveal_answers'] ?? '', array( 'pass_or_final', 'always', 'never' ), true ) ? $in['reveal_answers'] : 'pass_or_final';
		$opts['shuffle_questions'] = empty( $in['shuffle_questions'] ) ? 0 : 1;
		$opts['shuffle_answers']   = empty( $in['shuffle_answers'] ) ? 0 : 1;
		update_post_meta( $post_id, '_cvlms_quiz_options', $opts );
		CVLMS_Helpers::flush_cache();
	}
}
