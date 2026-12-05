<?php
/**
 * Single Course Landing Page Template (with Curriculum, Reviews, Q&A, and CartVai Checkout).
 *
 * @package CartVai_LMS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();

while ( have_posts() ) :
	the_post();
	$course_id   = get_the_ID();
	$stats       = CBLMS_Helpers::get_course_stats( $course_id );
	$pricing     = CBLMS_Helpers::get_course_pricing( $course_id );
	$rating      = CBLMS_Helpers::get_course_rating( $course_id );
	$reviews     = CBLMS_Helpers::get_course_reviews( $course_id, 20 );
	$enrolled    = CBLMS_Enrollment::is_enrolled( $course_id );
	$curriculum  = CBLMS_Helpers::get_course_curriculum( $course_id );
	$intro_video = CBLMS_Video_Player::get_post_video_html( $course_id );
	$thumb_url   = get_the_post_thumbnail_url( $course_id, 'large' );
	$benefits    = CBLMS_Helpers::parse_lines( (string) get_post_meta( $course_id, '_cblms_benefits', true ) );
	$materials   = CBLMS_Helpers::parse_lines( (string) get_post_meta( $course_id, '_cblms_materials', true ) );
	$enroll_url  = CBLMS_Enrollment::get_enroll_action_url( $course_id );
	$start_url   = CBLMS_Helpers::get_first_item_url( $course_id );
	$author_id   = (int) get_post_field( 'post_author', $course_id );
	$author      = get_userdata( $author_id );
	$inst_title  = (string) get_user_meta( $author_id, '_cblms_instructor_title', true );
	$students    = CBLMS_Enrollment::get_course_student_count( $course_id );
	?>
	<div class="cblms-course-hero">
		<div class="cblms-container cblms-hero-inner">
			<div class="cblms-hero-text">
				<?php if ( $rating['count'] > 0 ) : ?>
					<div class="cblms-hero-rating">★ <?php echo esc_html( number_format_i18n( $rating['average'], 1 ) ); ?> (<?php echo esc_html( $rating['count'] . ' টি রিভিউ' ); ?>)</div>
				<?php endif; ?>
				<h1><?php the_title(); ?></h1>
				<?php if ( has_excerpt() ) : ?>
					<p class="cblms-hero-excerpt"><?php echo esc_html( get_the_excerpt() ); ?></p>
				<?php endif; ?>
				<div class="cblms-hero-meta">
					<span>📚 <?php echo esc_html( $stats['lessons'] . ' টি লেসন' ); ?></span>
					<?php if ( $stats['quizzes'] > 0 ) : ?>
						<span>📝 <?php echo esc_html( $stats['quizzes'] . ' টি কুইজ' ); ?></span>
					<?php endif; ?>
					<?php if ( $stats['duration'] ) : ?>
						<span>⏱ <?php echo esc_html( $stats['duration'] ); ?></span>
					<?php endif; ?>
					<?php if ( $students > 0 ) : ?>
						<span>👥 <?php echo esc_html( number_format_i18n( $students ) . ' জন শিক্ষার্থী' ); ?></span>
					<?php endif; ?>
				</div>
			</div>
		</div>
	</div>

	<main class="cblms-container cblms-course-layout">
		<div class="cblms-course-main">
			<?php if ( $intro_video ) : ?>
				<section class="cblms-box">
					<?php echo $intro_video; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</section>
			<?php elseif ( $thumb_url ) : ?>
				<section class="cblms-box">
					<img class="cblms-course-banner" src="<?php echo esc_url( $thumb_url ); ?>" alt="<?php the_title_attribute(); ?>" />
				</section>
			<?php endif; ?>

			<?php if ( ! empty( $benefits ) ) : ?>
				<section class="cblms-box">
					<h2><?php esc_html_e( 'এই কোর্স থেকে যা শিখবেন', 'cartvai-lms' ); ?></h2>
					<ul class="cblms-check-list">
						<?php foreach ( $benefits as $b ) : ?>
							<li>✓ <?php echo esc_html( $b ); ?></li>
						<?php endforeach; ?>
					</ul>
				</section>
			<?php endif; ?>

			<?php if ( '' !== trim( get_the_content() ) ) : ?>
				<section class="cblms-box cblms-prose">
					<h2><?php esc_html_e( 'কোর্সের বিস্তারিত', 'cartvai-lms' ); ?></h2>
					<?php the_content(); ?>
				</section>
			<?php endif; ?>

			<section class="cblms-box">
				<h2><?php esc_html_e( 'কোর্স কারিকুলাম', 'cartvai-lms' ); ?></h2>
				<div class="cblms-curriculum-accordion">
					<?php foreach ( $curriculum as $idx => $sec ) : ?>
						<details class="cblms-topic-group" <?php echo 0 === $idx ? 'open' : ''; ?>>
							<summary class="cblms-topic-title">
								<span><?php echo esc_html( $sec['topic']->post_title ); ?></span>
								<small><?php echo esc_html( count( $sec['items'] ) . ' টি কনটেন্ট' ); ?></small>
							</summary>
							<ul class="cblms-topic-items">
								<?php foreach ( $sec['items'] as $item ) :
									$is_quiz    = 'cv_quiz' === $item->post_type;
									$is_preview = ! $is_quiz && CBLMS_Helpers::is_lesson_preview( $item->ID );
									$can_open   = $enrolled || $is_preview;
									$dur        = $is_quiz ? 'কুইজ' : CBLMS_Helpers::get_lesson_duration_text( $item->ID );
									?>
									<li class="cblms-topic-item">
										<?php if ( $can_open ) : ?>
											<a href="<?php echo esc_url( get_permalink( $item->ID ) ); ?>">
												<span class="cblms-item-icon"><?php echo $is_quiz ? '📝' : '▶'; ?></span>
												<span class="cblms-item-name"><?php echo esc_html( $item->post_title ); ?></span>
												<?php if ( $is_preview && ! $enrolled ) : ?>
													<span class="cblms-preview-pill"><?php esc_html_e( 'ফ্রি প্রিভিউ', 'cartvai-lms' ); ?></span>
												<?php endif; ?>
												<?php if ( $dur ) : ?>
													<span class="cblms-item-dur"><?php echo esc_html( $dur ); ?></span>
												<?php endif; ?>
											</a>
										<?php else : ?>
											<span class="cblms-item-locked-row">
												<span class="cblms-item-icon">🔒</span>
												<span class="cblms-item-name"><?php echo esc_html( $item->post_title ); ?></span>
												<?php if ( $dur ) : ?>
													<span class="cblms-item-dur"><?php echo esc_html( $dur ); ?></span>
												<?php endif; ?>
											</span>
										<?php endif; ?>
									</li>
								<?php endforeach; ?>
							</ul>
						</details>
					<?php endforeach; ?>
				</div>
			</section>

			<?php if ( $author ) : ?>
				<section class="cblms-box">
					<h2><?php esc_html_e( 'কোর্স ইনস্ট্রাক্টর', 'cartvai-lms' ); ?></h2>
					<div class="cblms-instructor-header">
						<?php echo get_avatar( $author_id, 64 ); ?>
						<div>
							<strong style="font-size:17px;"><?php echo esc_html( $author->display_name ); ?></strong>
							<?php if ( $inst_title ) : ?>
								<div class="cblms-muted"><?php echo esc_html( $inst_title ); ?></div>
							<?php endif; ?>
						</div>
					</div>
				</section>
			<?php endif; ?>

			<?php if ( ! empty( $reviews ) || $enrolled ) : ?>
				<section class="cblms-box">
					<h2><?php esc_html_e( 'শিক্ষার্থীদের রিভিউ', 'cartvai-lms' ); ?></h2>
					<?php if ( $enrolled ) : ?>
						<form id="cblms-review-form" class="cblms-review-form" data-course-id="<?php echo esc_attr( (string) $course_id ); ?>">
							<div class="cblms-form-row">
								<select name="rating">
									<option value="5">★★★★★ (5)</option>
									<option value="4">★★★★☆ (4)</option>
									<option value="3">★★★☆☆ (3)</option>
									<option value="2">★★☆☆☆ (2)</option>
									<option value="1">★☆☆☆☆ (1)</option>
								</select>
							</div>
							<div class="cblms-form-row">
								<textarea name="review" rows="2" placeholder="<?php esc_attr_e( 'এই কোর্স সম্পর্কে আপনার মতামত লিখুন...', 'cartvai-lms' ); ?>" required></textarea>
							</div>
							<button type="submit" class="cblms-btn cblms-btn-outline"><?php esc_html_e( 'রিভিউ জমা দিন', 'cartvai-lms' ); ?></button>
						</form>
					<?php endif; ?>
					<?php foreach ( $reviews as $rev ) :
						$stars = max( 1, min( 5, absint( $rev->rating ?: 5 ) ) );
						?>
						<div class="cblms-review-item">
							<div class="cblms-review-head">
								<div>
									<strong><?php echo esc_html( $rev->comment_author ); ?></strong>
									<small class="cblms-muted" style="margin-left:8px;"><?php echo esc_html( mysql2date( 'd M Y', $rev->comment_date ) ); ?></small>
								</div>
								<span class="cblms-rating"><?php echo esc_html( str_repeat( '★', $stars ) . str_repeat( '☆', 5 - $stars ) . ' (' . $stars . '.0)' ); ?></span>
							</div>
							<p style="margin:6px 0 0;"><?php echo esc_html( $rev->comment_content ); ?></p>
						</div>
					<?php endforeach; ?>
				</section>
			<?php endif; ?>
		</div>

		<aside class="cblms-course-aside">
			<div class="cblms-enroll-card">
				<div class="cblms-enroll-price"><?php echo wp_kses_post( $pricing['price_html'] ); ?></div>
				<?php if ( $enrolled ) : ?>
					<a href="<?php echo esc_url( $start_url ); ?>" class="cblms-btn cblms-btn-primary cblms-btn-lg cblms-btn-full">
						<?php esc_html_e( 'ক্লাস শুরু করুন →', 'cartvai-lms' ); ?>
					</a>
				<?php else : ?>
					<a href="<?php echo esc_url( $enroll_url ); ?>" class="cblms-btn cblms-btn-primary cblms-btn-lg cblms-btn-full">
						<?php echo $pricing['is_paid'] ? esc_html__( 'এখনই ভর্তি হোন', 'cartvai-lms' ) : esc_html__( 'ফ্রিতে এনরোল করুন', 'cartvai-lms' ); ?>
					</a>
				<?php endif; ?>

				<?php if ( ! empty( $materials ) ) : ?>
					<ul class="cblms-includes-list">
						<?php foreach ( $materials as $m ) : ?>
							<li>• <?php echo esc_html( $m ); ?></li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			</div>
		</aside>
	</main>
	<?php
endwhile;

get_footer();
