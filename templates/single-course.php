<?php
/**
 * Single course page.
 *
 * Override: yourtheme/cartvai-lms/single-course.php
 *
 * @package CartVai_LMS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

CVLMS_Frontend::get_header();

while ( have_posts() ) :
	the_post();
	$cvlms_course_id  = get_the_ID();
	$cvlms_uid        = get_current_user_id();
	$cvlms_stats      = CVLMS_Helpers::get_course_stats( $cvlms_course_id );
	$cvlms_pricing    = CVLMS_Helpers::get_course_pricing( $cvlms_course_id );
	$cvlms_rating     = CVLMS_Helpers::get_course_rating( $cvlms_course_id );
	$cvlms_enrolled   = $cvlms_uid && CVLMS_Enrollment::is_enrolled( $cvlms_course_id, $cvlms_uid );
	$cvlms_progress   = $cvlms_enrolled ? CVLMS_Progress::get_course_progress( $cvlms_course_id, $cvlms_uid ) : null;
	$cvlms_completed  = $cvlms_enrolled ? CVLMS_Progress::get_completed_ids( $cvlms_course_id, $cvlms_uid ) : array();
	$cvlms_curriculum = CVLMS_Helpers::get_course_curriculum( $cvlms_course_id );
	$cvlms_intro      = CVLMS_Video_Player::get_post_video_html( $cvlms_course_id );
	$cvlms_thumb      = get_the_post_thumbnail_url( $cvlms_course_id, 'large' );
	$cvlms_benefits   = CVLMS_Helpers::parse_lines( (string) get_post_meta( $cvlms_course_id, '_cvlms_benefits', true ) );
	$cvlms_reqs       = CVLMS_Helpers::parse_lines( (string) get_post_meta( $cvlms_course_id, '_cvlms_requirements', true ) );
	$cvlms_materials  = CVLMS_Helpers::parse_lines( (string) get_post_meta( $cvlms_course_id, '_cvlms_materials', true ) );
	$cvlms_cta        = CVLMS_Frontend::course_cta( $cvlms_course_id );
	$cvlms_author_id  = (int) get_post_field( 'post_author', $cvlms_course_id );
	$cvlms_ins_title  = (string) get_user_meta( $cvlms_author_id, '_cvlms_instructor_title', true );
	$cvlms_ins_bio    = (string) get_user_meta( $cvlms_author_id, '_cvlms_instructor_bio', true );
	$cvlms_students   = CVLMS_Enrollment::get_course_student_count( $cvlms_course_id );
	$cvlms_level      = CVLMS_Frontend::level_label( $cvlms_course_id );
	$cvlms_cert_url   = $cvlms_enrolled ? CVLMS_Certificates::get_view_url_for( $cvlms_uid, $cvlms_course_id ) : '';
	$cvlms_announce   = $cvlms_enrolled ? CVLMS_Announcements::query(
		array(
			'course_id' => $cvlms_course_id,
			'per_page'  => 5,
		)
	)['rows'] : array();
	$cvlms_reviews_on = (bool) CVLMS_Settings::get( 'reviews_enabled' );
	$cvlms_rev_dates  = (bool) CVLMS_Settings::get( 'reviews_show_date' );
	$cvlms_reviews    = $cvlms_reviews_on ? CVLMS_Helpers::get_course_reviews( $cvlms_course_id, 20 ) : array();
	$cvlms_cats       = get_the_terms( $cvlms_course_id, 'cvlms_course_cat' );
	?>
	<div class="cvlms cvlms-course">
		<section class="cvlms-course-hero">
			<div class="cvlms-container cvlms-hero-inner">
				<div class="cvlms-hero-text">
					<?php if ( $cvlms_cats && ! is_wp_error( $cvlms_cats ) ) : ?>
						<div class="cvlms-hero-cats">
							<?php foreach ( $cvlms_cats as $cvlms_cat ) : ?>
								<a href="<?php echo esc_url( (string) get_term_link( $cvlms_cat ) ); ?>"><?php echo esc_html( $cvlms_cat->name ); ?></a>
							<?php endforeach; ?>
						</div>
					<?php endif; ?>
					<h1><?php the_title(); ?></h1>
					<?php if ( has_excerpt() ) : ?>
						<p class="cvlms-hero-excerpt"><?php echo esc_html( get_the_excerpt() ); ?></p>
					<?php endif; ?>
					<div class="cvlms-hero-meta">
						<?php if ( $cvlms_rating['count'] > 0 ) : ?>
							<span class="cvlms-hero-rating"><?php CVLMS_Frontend::the_icon( 'star', 15 ); ?> <?php echo esc_html( number_format_i18n( $cvlms_rating['average'], 1 ) ); ?>
							<?php
							/* translators: %s: number of reviews. */
							echo esc_html( sprintf( _n( '(%s review)', '(%s reviews)', $cvlms_rating['count'], 'cartvai-lms' ), number_format_i18n( $cvlms_rating['count'] ) ) );
							?>
							</span>
						<?php endif; ?>
						<?php if ( $cvlms_students > 0 ) : ?>
							<span><?php CVLMS_Frontend::the_icon( 'users', 15 ); ?>
							<?php
							/* translators: %s: number of students. */
							echo esc_html( sprintf( _n( '%s student', '%s students', $cvlms_students, 'cartvai-lms' ), number_format_i18n( $cvlms_students ) ) );
							?>
							</span>
						<?php endif; ?>
						<?php if ( $cvlms_level ) : ?>
							<span><?php CVLMS_Frontend::the_icon( 'bar', 15 ); ?> <?php echo esc_html( $cvlms_level ); ?></span>
						<?php endif; ?>
						<span><?php CVLMS_Frontend::the_icon( 'clock', 15 ); ?> <?php echo esc_html( sprintf( /* translators: %s: date */ __( 'Updated %s', 'cartvai-lms' ), get_the_modified_date() ) ); ?></span>
					</div>
					<div class="cvlms-hero-author">
						<?php echo get_avatar( $cvlms_author_id, 32 ); ?>
						<span><?php echo esc_html( sprintf( /* translators: %s: instructor name */ __( 'Created by %s', 'cartvai-lms' ), CVLMS_Helpers::user_name( $cvlms_author_id ) ) ); ?></span>
					</div>
				</div>
			</div>
		</section>

		<div class="cvlms-container cvlms-course-layout">
			<main class="cvlms-course-main">
				<nav class="cvlms-course-tabs" role="tablist" aria-label="<?php esc_attr_e( 'Course sections', 'cartvai-lms' ); ?>">
					<button type="button" role="tab" class="is-active" aria-selected="true" aria-controls="cvlms-panel-overview" id="cvlms-tab-overview"><?php esc_html_e( 'Overview', 'cartvai-lms' ); ?></button>
					<button type="button" role="tab" aria-selected="false" aria-controls="cvlms-panel-curriculum" id="cvlms-tab-curriculum" tabindex="-1"><?php esc_html_e( 'Curriculum', 'cartvai-lms' ); ?></button>
					<?php if ( ! empty( $cvlms_announce ) ) : ?>
						<button type="button" role="tab" aria-selected="false" aria-controls="cvlms-panel-announcements" id="cvlms-tab-announcements" tabindex="-1"><?php esc_html_e( 'Announcements', 'cartvai-lms' ); ?> <span class="cvlms-count"><?php echo esc_html( (string) count( $cvlms_announce ) ); ?></span></button>
					<?php endif; ?>
					<?php if ( $cvlms_reviews_on ) : ?>
						<button type="button" role="tab" aria-selected="false" aria-controls="cvlms-panel-reviews" id="cvlms-tab-reviews" tabindex="-1"><?php esc_html_e( 'Reviews', 'cartvai-lms' ); ?></button>
					<?php endif; ?>
				</nav>

				<section class="cvlms-tab-panel" role="tabpanel" id="cvlms-panel-overview" aria-labelledby="cvlms-tab-overview">
					<?php if ( ! empty( $cvlms_benefits ) ) : ?>
						<div class="cvlms-box cvlms-benefits">
							<h2><?php esc_html_e( 'What you will learn', 'cartvai-lms' ); ?></h2>
							<ul class="cvlms-check-list cvlms-check-list--2col">
								<?php foreach ( $cvlms_benefits as $cvlms_line ) : ?>
									<li><?php CVLMS_Frontend::the_icon( 'check', 16 ); ?><span><?php echo esc_html( $cvlms_line ); ?></span></li>
								<?php endforeach; ?>
							</ul>
						</div>
					<?php endif; ?>

					<div class="cvlms-prose cvlms-course-description">
						<h2><?php esc_html_e( 'About this course', 'cartvai-lms' ); ?></h2>
						<?php the_content(); ?>
					</div>

					<?php if ( ! empty( $cvlms_reqs ) ) : ?>
						<div class="cvlms-course-block">
							<h2><?php esc_html_e( 'Requirements', 'cartvai-lms' ); ?></h2>
							<ul class="cvlms-dot-list">
								<?php foreach ( $cvlms_reqs as $cvlms_line ) : ?>
									<li><?php echo esc_html( $cvlms_line ); ?></li>
								<?php endforeach; ?>
							</ul>
						</div>
					<?php endif; ?>

					<div class="cvlms-course-block cvlms-instructor-card">
						<h2><?php esc_html_e( 'Your instructor', 'cartvai-lms' ); ?></h2>
						<div class="cvlms-instructor-header">
							<?php echo get_avatar( $cvlms_author_id, 64 ); ?>
							<div>
								<strong><?php echo esc_html( CVLMS_Helpers::user_name( $cvlms_author_id ) ); ?></strong>
								<?php if ( $cvlms_ins_title ) : ?>
									<div class="cvlms-muted"><?php echo esc_html( $cvlms_ins_title ); ?></div>
								<?php endif; ?>
								<?php if ( $cvlms_ins_bio ) : ?>
									<div class="cvlms-prose"><?php echo wp_kses_post( wpautop( esc_html( $cvlms_ins_bio ) ) ); ?></div>
								<?php endif; ?>
							</div>
						</div>
					</div>
				</section>

				<section class="cvlms-tab-panel" role="tabpanel" id="cvlms-panel-curriculum" aria-labelledby="cvlms-tab-curriculum" hidden>
					<div class="cvlms-curriculum-head">
						<h2><?php esc_html_e( 'Course content', 'cartvai-lms' ); ?></h2>
						<span class="cvlms-muted">
							<?php
							/* translators: 1: sections, 2: lessons, 3: quizzes. */
							echo esc_html( sprintf( __( '%1$d sections · %2$d lessons · %3$d quizzes', 'cartvai-lms' ), count( $cvlms_curriculum ), $cvlms_stats['lessons'], $cvlms_stats['quizzes'] ) );
							?>
						</span>
					</div>
					<?php if ( empty( $cvlms_curriculum ) ) : ?>
						<p class="cvlms-muted"><?php esc_html_e( 'The curriculum is being prepared.', 'cartvai-lms' ); ?></p>
					<?php endif; ?>
					<div class="cvlms-curriculum">
						<?php foreach ( $cvlms_curriculum as $cvlms_idx => $cvlms_sec ) : ?>
							<details class="cvlms-topic-group" <?php echo 0 === $cvlms_idx ? 'open' : ''; ?>>
								<summary class="cvlms-topic-title">
									<span><?php echo esc_html( $cvlms_sec['topic']->post_title ); ?></span>
									<small>
									<?php
									/* translators: %d: number of items. */
									echo esc_html( sprintf( _n( '%d item', '%d items', count( $cvlms_sec['items'] ), 'cartvai-lms' ), count( $cvlms_sec['items'] ) ) );
									?>
									</small>
								</summary>
								<ul class="cvlms-topic-items">
									<?php foreach ( $cvlms_sec['items'] as $cvlms_item ) : ?>
										<?php
										$cvlms_is_quiz  = 'cvlms_quiz' === $cvlms_item->post_type;
										$cvlms_preview  = ! $cvlms_is_quiz && CVLMS_Helpers::is_lesson_preview( (int) $cvlms_item->ID );
										$cvlms_can_open = $cvlms_preview || ( $cvlms_enrolled && CVLMS_Progress::can_view_item( (int) $cvlms_item->ID, $cvlms_uid ) );
										$cvlms_done     = in_array( (int) $cvlms_item->ID, $cvlms_completed, true );
										$cvlms_dur      = $cvlms_is_quiz ? '' : CVLMS_Helpers::get_lesson_duration_text( (int) $cvlms_item->ID );
										?>
										<li class="cvlms-topic-item<?php echo $cvlms_done ? ' is-done' : ''; ?><?php echo $cvlms_can_open ? '' : ' is-locked'; ?>">
											<?php if ( $cvlms_can_open ) : ?>
												<a href="<?php echo esc_url( get_permalink( $cvlms_item ) ); ?>">
											<?php else : ?>
												<span class="cvlms-item-row">
											<?php endif; ?>
												<span class="cvlms-item-icon"><?php CVLMS_Frontend::the_icon( $cvlms_done ? 'check' : ( $cvlms_can_open ? ( $cvlms_is_quiz ? 'quiz' : 'play' ) : 'lock' ), 15 ); ?></span>
												<span class="cvlms-item-name"><?php echo esc_html( $cvlms_item->post_title ); ?></span>
												<?php if ( $cvlms_preview && ! $cvlms_enrolled ) : ?>
													<span class="cvlms-badge cvlms-badge-info"><?php esc_html_e( 'Preview', 'cartvai-lms' ); ?></span>
												<?php endif; ?>
												<?php if ( $cvlms_is_quiz ) : ?>
													<span class="cvlms-item-dur"><?php esc_html_e( 'Quiz', 'cartvai-lms' ); ?></span>
												<?php elseif ( $cvlms_dur ) : ?>
													<span class="cvlms-item-dur"><?php echo esc_html( $cvlms_dur ); ?></span>
												<?php endif; ?>
											<?php echo $cvlms_can_open ? '</a>' : '</span>'; ?>
										</li>
									<?php endforeach; ?>
								</ul>
							</details>
						<?php endforeach; ?>
					</div>
				</section>

				<?php if ( ! empty( $cvlms_announce ) ) : ?>
					<section class="cvlms-tab-panel" role="tabpanel" id="cvlms-panel-announcements" aria-labelledby="cvlms-tab-announcements" hidden>
						<div class="cvlms-announce-list">
							<?php foreach ( $cvlms_announce as $cvlms_a ) : ?>
								<article class="cvlms-announce is-open">
									<header>
										<?php CVLMS_Frontend::the_icon( 'megaphone', 16 ); ?>
										<strong><?php echo esc_html( (string) $cvlms_a->title ); ?></strong>
										<span class="cvlms-muted"><?php echo esc_html( CVLMS_Helpers::date( (string) $cvlms_a->created_at ) ); ?></span>
									</header>
									<div class="cvlms-prose"><?php echo wp_kses_post( wpautop( (string) $cvlms_a->content ) ); ?></div>
								</article>
							<?php endforeach; ?>
						</div>
					</section>
				<?php endif; ?>

				<?php if ( $cvlms_reviews_on ) : ?>
					<section class="cvlms-tab-panel" role="tabpanel" id="cvlms-panel-reviews" aria-labelledby="cvlms-tab-reviews" hidden>
						<div class="cvlms-reviews-summary">
							<div class="cvlms-reviews-score">
								<strong><?php echo esc_html( number_format_i18n( $cvlms_rating['average'], 1 ) ); ?></strong>
								<span class="cvlms-stars"><?php echo esc_html( CVLMS_Helpers::stars( (int) round( $cvlms_rating['average'] ) ) ); ?></span>
								<span class="cvlms-muted">
								<?php
								/* translators: %s: number of reviews. */
								echo esc_html( sprintf( _n( '%s review', '%s reviews', $cvlms_rating['count'], 'cartvai-lms' ), number_format_i18n( $cvlms_rating['count'] ) ) );
								?>
								</span>
							</div>
							<?php if ( $cvlms_enrolled && class_exists( 'CVLMS_Account' ) ) : ?>
								<a class="cvlms-btn cvlms-btn-outline" href="<?php echo esc_url( CVLMS_Account::tab_url( 'lms-reviews', array( 'review_course' => $cvlms_course_id ) ) ); ?>"><?php esc_html_e( 'Write a review', 'cartvai-lms' ); ?></a>
							<?php endif; ?>
						</div>
						<?php if ( empty( $cvlms_reviews ) ) : ?>
							<p class="cvlms-muted"><?php esc_html_e( 'No reviews yet.', 'cartvai-lms' ); ?></p>
						<?php endif; ?>
						<?php foreach ( $cvlms_reviews as $cvlms_rev ) : ?>
							<article class="cvlms-review-item">
								<?php echo get_avatar( (int) $cvlms_rev->user_id, 40 ); ?>
								<div>
									<div class="cvlms-review-head">
										<strong><?php echo esc_html( CVLMS_Helpers::public_name( (int) $cvlms_rev->user_id, (string) $cvlms_rev->comment_author ) ); ?></strong>
										<span class="cvlms-stars"><?php echo esc_html( CVLMS_Helpers::stars( (int) ( $cvlms_rev->rating ?: 5 ) ) ); ?></span>
										<?php if ( $cvlms_rev_dates ) : ?>
											<span class="cvlms-muted"><?php echo esc_html( CVLMS_Helpers::date( (string) $cvlms_rev->comment_date ) ); ?></span>
										<?php endif; ?>
									</div>
									<p class="cvlms-review-text"><?php echo esc_html( (string) $cvlms_rev->comment_content ); ?></p>
								</div>
							</article>
						<?php endforeach; ?>
					</section>
				<?php endif; ?>
			</main>

			<aside class="cvlms-course-aside">
				<div class="cvlms-enroll-card">
					<?php if ( $cvlms_intro ) : ?>
						<div class="cvlms-enroll-media"><?php CVLMS_Video_Player::output( $cvlms_intro ); ?></div>
					<?php elseif ( $cvlms_thumb ) : ?>
						<img class="cvlms-enroll-media" src="<?php echo esc_url( $cvlms_thumb ); ?>" alt="" />
					<?php endif; ?>
					<div class="cvlms-enroll-body">
						<?php if ( $cvlms_enrolled && $cvlms_progress ) : ?>
							<div class="cvlms-enroll-progress">
								<strong><?php esc_html_e( 'Your progress', 'cartvai-lms' ); ?></strong>
								<?php echo wp_kses_post( CVLMS_Frontend::progress_bar( $cvlms_progress['percent'] ) ); ?>
							</div>
						<?php else : ?>
							<div class="cvlms-enroll-price"><?php echo wp_kses_post( $cvlms_pricing['price_html'] ); ?></div>
						<?php endif; ?>

						<a href="<?php echo esc_url( $cvlms_cta['url'] ); ?>" class="cvlms-btn cvlms-btn-<?php echo esc_attr( $cvlms_cta['style'] ); ?> cvlms-btn-lg cvlms-btn-full"><?php echo esc_html( $cvlms_cta['label'] ); ?></a>

						<?php if ( $cvlms_cert_url ) : ?>
							<a href="<?php echo esc_url( $cvlms_cert_url ); ?>" class="cvlms-btn cvlms-btn-outline cvlms-btn-full" target="_blank" rel="noopener"><?php CVLMS_Frontend::the_icon( 'award', 16 ); ?> <?php esc_html_e( 'View certificate', 'cartvai-lms' ); ?></a>
						<?php endif; ?>

						<ul class="cvlms-includes-list">
							<li><?php CVLMS_Frontend::the_icon( 'play', 15 ); ?>
							<?php
							/* translators: %d: number of lessons. */
							echo esc_html( sprintf( _n( '%d lesson', '%d lessons', $cvlms_stats['lessons'], 'cartvai-lms' ), $cvlms_stats['lessons'] ) );
							?>
							</li>
							<?php if ( $cvlms_stats['quizzes'] > 0 ) : ?>
								<li><?php CVLMS_Frontend::the_icon( 'quiz', 15 ); ?>
								<?php
								/* translators: %d: number of quizzes. */
								echo esc_html( sprintf( _n( '%d quiz', '%d quizzes', $cvlms_stats['quizzes'], 'cartvai-lms' ), $cvlms_stats['quizzes'] ) );
								?>
								</li>
							<?php endif; ?>
							<?php if ( $cvlms_stats['duration'] ) : ?>
								<li><?php CVLMS_Frontend::the_icon( 'clock', 15 ); ?> <?php echo esc_html( $cvlms_stats['duration'] ); ?></li>
							<?php endif; ?>
							<?php if ( CVLMS_Certificates::enabled_for( $cvlms_course_id ) ) : ?>
								<li><?php CVLMS_Frontend::the_icon( 'award', 15 ); ?> <?php esc_html_e( 'Certificate of completion', 'cartvai-lms' ); ?></li>
							<?php endif; ?>
							<?php foreach ( $cvlms_materials as $cvlms_line ) : ?>
								<li><?php CVLMS_Frontend::the_icon( 'file', 15 ); ?> <?php echo esc_html( $cvlms_line ); ?></li>
							<?php endforeach; ?>
						</ul>
					</div>
				</div>
			</aside>
		</div>
	</div>
	<?php
endwhile;

CVLMS_Frontend::get_footer();
