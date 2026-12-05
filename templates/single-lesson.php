<?php
/**
 * Lesson learning workspace.
 *
 * Override: yourtheme/cartvai-lms/single-lesson.php
 *
 * @package CartVai_LMS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

CVLMS_Frontend::get_header();

while ( have_posts() ) :
	the_post();
	$cvlms_lesson_id = get_the_ID();
	$cvlms_course_id = CVLMS_Helpers::get_course_id_for_content( $cvlms_lesson_id );
	$cvlms_uid       = get_current_user_id();
	$cvlms_enrolled  = $cvlms_uid && CVLMS_Enrollment::is_enrolled( $cvlms_course_id, $cvlms_uid );
	$cvlms_can_view  = CVLMS_Progress::can_view_item( $cvlms_lesson_id, $cvlms_uid );
	$cvlms_done      = $cvlms_enrolled && CVLMS_Progress::is_completed( $cvlms_lesson_id, $cvlms_uid );
	$cvlms_nav       = CVLMS_Helpers::get_prev_next_items( $cvlms_course_id, $cvlms_lesson_id );
	$cvlms_video     = $cvlms_can_view ? CVLMS_Video_Player::get_post_video_html( $cvlms_lesson_id ) : '';
	$cvlms_files     = $cvlms_can_view ? array_filter( array_map( 'absint', (array) get_post_meta( $cvlms_lesson_id, '_cvlms_attachments', true ) ) ) : array();
	$cvlms_qa_on     = $cvlms_enrolled && CVLMS_Settings::get( 'qa_enabled' );
	?>
	<div class="cvlms cvlms-workspace" data-course-id="<?php echo esc_attr( (string) $cvlms_course_id ); ?>">
		<?php
		CVLMS_Frontend::partial(
			'partials/curriculum-sidebar.php',
			array(
				'course_id'  => $cvlms_course_id,
				'current_id' => $cvlms_lesson_id,
			)
		);
		?>

		<main class="cvlms-stage">
			<div class="cvlms-stage-topbar">
				<button type="button" class="cvlms-btn cvlms-btn-outline cvlms-btn-sm cvlms-sidebar-toggle" data-cvlms-sidebar-open aria-controls="cvlms-sidebar">
					<?php CVLMS_Frontend::the_icon( 'menu', 16 ); ?> <span><?php esc_html_e( 'Course content', 'cartvai-lms' ); ?></span>
				</button>
				<?php if ( $cvlms_nav['total'] > 0 && $cvlms_nav['index'] > 0 ) : ?>
					<span class="cvlms-stage-count">
					<?php
					/* translators: 1: current item number, 2: total items. */
					echo esc_html( sprintf( __( 'Item %1$d of %2$d', 'cartvai-lms' ), $cvlms_nav['index'], $cvlms_nav['total'] ) );
					?>
					</span>
				<?php endif; ?>
				<?php if ( $cvlms_enrolled && $cvlms_can_view ) : ?>
					<button type="button" class="cvlms-btn cvlms-btn-sm cvlms-complete-btn<?php echo $cvlms_done ? ' is-done' : ''; ?>" data-cvlms-complete="<?php echo esc_attr( (string) $cvlms_lesson_id ); ?>" aria-pressed="<?php echo $cvlms_done ? 'true' : 'false'; ?>">
						<?php CVLMS_Frontend::the_icon( 'check', 16 ); ?>
						<span><?php echo $cvlms_done ? esc_html__( 'Completed', 'cartvai-lms' ) : esc_html__( 'Mark as complete', 'cartvai-lms' ); ?></span>
					</button>
				<?php endif; ?>
			</div>

			<?php if ( ! $cvlms_can_view ) : ?>
				<?php
				CVLMS_Frontend::partial(
					'partials/locked.php',
					array(
						'course_id' => $cvlms_course_id,
						'item_id'   => $cvlms_lesson_id,
					)
				);
				?>
			<?php else : ?>
				<?php if ( $cvlms_video ) : ?>
					<div class="cvlms-stage-player"><?php echo $cvlms_video; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in CVLMS_Video_Player::render_player(). ?></div>
				<?php endif; ?>

				<article class="cvlms-stage-content">
					<h1 class="cvlms-lesson-title"><?php the_title(); ?></h1>
					<div class="cvlms-prose"><?php the_content(); ?></div>

					<?php if ( ! empty( $cvlms_files ) ) : ?>
						<div class="cvlms-attachments">
							<h2><?php esc_html_e( 'Resources', 'cartvai-lms' ); ?></h2>
							<ul>
								<?php foreach ( $cvlms_files as $cvlms_file_id ) : ?>
									<?php $cvlms_file_url = wp_get_attachment_url( $cvlms_file_id ); ?>
									<?php if ( $cvlms_file_url ) : ?>
										<li><a href="<?php echo esc_url( $cvlms_file_url ); ?>" target="_blank" rel="noopener"><?php CVLMS_Frontend::the_icon( 'file', 16 ); ?> <?php echo esc_html( get_the_title( $cvlms_file_id ) ?: wp_basename( $cvlms_file_url ) ); ?></a></li>
									<?php endif; ?>
								<?php endforeach; ?>
							</ul>
						</div>
					<?php endif; ?>
				</article>

				<?php if ( $cvlms_qa_on ) : ?>
					<?php
					$cvlms_qa = CVLMS_Engagement::query_qa(
						array(
							'course_id' => $cvlms_course_id,
							'lesson_id' => $cvlms_lesson_id,
							'per_page'  => 20,
						)
					);
					?>
					<section class="cvlms-lesson-qa" aria-labelledby="cvlms-qa-heading">
						<h2 id="cvlms-qa-heading"><?php CVLMS_Frontend::the_icon( 'chat', 18 ); ?> <?php esc_html_e( 'Questions about this lesson', 'cartvai-lms' ); ?></h2>
						<form class="cvlms-box cvlms-qa-ask" data-cvlms-qa-form>
							<input type="hidden" name="course_id" value="<?php echo esc_attr( (string) $cvlms_course_id ); ?>" />
							<input type="hidden" name="lesson_id" value="<?php echo esc_attr( (string) $cvlms_lesson_id ); ?>" />
							<label class="screen-reader-text" for="cvlms-qa-title"><?php esc_html_e( 'Question title', 'cartvai-lms' ); ?></label>
							<input id="cvlms-qa-title" type="text" name="title" maxlength="250" placeholder="<?php esc_attr_e( 'Question title (optional)', 'cartvai-lms' ); ?>" />
							<label class="screen-reader-text" for="cvlms-qa-content"><?php esc_html_e( 'Your question', 'cartvai-lms' ); ?></label>
							<textarea id="cvlms-qa-content" name="content" rows="3" required placeholder="<?php esc_attr_e( 'Ask the instructor about this lesson…', 'cartvai-lms' ); ?>"></textarea>
							<button type="submit" class="cvlms-btn cvlms-btn-primary"><?php esc_html_e( 'Ask question', 'cartvai-lms' ); ?></button>
						</form>
						<?php CVLMS_Account::render_qa_threads( $cvlms_qa['rows'], $cvlms_uid ); ?>
					</section>
				<?php endif; ?>
			<?php endif; ?>

			<nav class="cvlms-lesson-nav" aria-label="<?php esc_attr_e( 'Lesson navigation', 'cartvai-lms' ); ?>">
				<div>
					<?php if ( $cvlms_nav['prev'] ) : ?>
						<a href="<?php echo esc_url( get_permalink( $cvlms_nav['prev'] ) ); ?>" class="cvlms-btn cvlms-btn-outline"><?php CVLMS_Frontend::the_icon( 'left', 16 ); ?> <?php esc_html_e( 'Previous', 'cartvai-lms' ); ?></a>
					<?php endif; ?>
				</div>
				<div>
					<?php if ( $cvlms_nav['next'] ) : ?>
						<a href="<?php echo esc_url( get_permalink( $cvlms_nav['next'] ) ); ?>" class="cvlms-btn cvlms-btn-primary" data-cvlms-next><?php esc_html_e( 'Next', 'cartvai-lms' ); ?> <?php CVLMS_Frontend::the_icon( 'right', 16 ); ?></a>
					<?php endif; ?>
				</div>
			</nav>
		</main>
	</div>
	<?php
endwhile;

CVLMS_Frontend::get_footer();
