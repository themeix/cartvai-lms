<?php
/**
 * Single Lesson Learning Workspace Template.
 *
 * @package CartVai_LMS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();

while ( have_posts() ) :
	the_post();
	$lesson_id  = get_the_ID();
	$course_id  = CBLMS_Helpers::get_course_id_for_content( $lesson_id );
	$enrolled   = CBLMS_Enrollment::is_enrolled( $course_id );
	$is_preview = CBLMS_Helpers::is_lesson_preview( $lesson_id );
	$can_view   = $enrolled || $is_preview;
	$nav        = CBLMS_Helpers::get_prev_next_items( $course_id, $lesson_id );
	$video_html = $can_view ? CBLMS_Video_Player::get_post_video_html( $lesson_id ) : '';
	?>
	<div class="cblms-workspace">
		<?php
		$current_id = $lesson_id;
		include CARTVAI_LMS_DIR . 'templates/partials/curriculum-sidebar.php';
		?>

		<main class="cblms-stage">
			<div class="cblms-stage-topbar">
				<button type="button" class="cblms-btn cblms-btn-outline cblms-sidebar-toggle" id="cblms-sidebar-open">
					☰ <?php esc_html_e( 'কোর্স সূচি', 'cartvai-lms' ); ?>
				</button>
				<div class="cblms-stage-progress">
					<?php if ( $nav['total'] > 0 ) : ?>
						<span><?php echo esc_html( sprintf( 'কনটেন্ট %d / %d', $nav['index'], $nav['total'] ) ); ?></span>
					<?php endif; ?>
				</div>
			</div>

			<?php if ( ! $can_view ) : ?>
				<div class="cblms-locked-notice">
					<h2><?php esc_html_e( 'এই লেসনটি দেখতে কোর্সে এনরোল করুন', 'cartvai-lms' ); ?></h2>
					<p><?php esc_html_e( 'আপনি যদি ইতিমধ্যে ভর্তি হয়ে থাকেন, তবে অনুগ্রহ করে লগইন করুন।', 'cartvai-lms' ); ?></p>
					<div class="cblms-locked-actions">
						<a href="<?php echo esc_url( CBLMS_Enrollment::get_login_url( get_permalink( $lesson_id ) ) ); ?>" class="cblms-btn cblms-btn-outline">
							<?php esc_html_e( 'লগইন করুন', 'cartvai-lms' ); ?>
						</a>
						<a href="<?php echo esc_url( get_permalink( $course_id ) ); ?>" class="cblms-btn cblms-btn-primary">
							<?php esc_html_e( 'কোর্সে ভর্তি হোন', 'cartvai-lms' ); ?>
						</a>
					</div>
				</div>
			<?php else : ?>
				<?php if ( $video_html ) : ?>
					<div class="cblms-stage-player">
						<?php echo $video_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					</div>
				<?php endif; ?>

				<article class="cblms-stage-content">
					<h1 class="cblms-lesson-title"><?php the_title(); ?></h1>
					<div class="cblms-prose">
						<?php the_content(); ?>
					</div>
				</article>
			<?php endif; ?>

			<nav class="cblms-lesson-nav" aria-label="Lesson navigation">
				<div>
					<?php if ( $nav['prev'] ) : ?>
						<a href="<?php echo esc_url( get_permalink( $nav['prev']->ID ) ); ?>" class="cblms-btn cblms-btn-outline">
							← <?php esc_html_e( 'পূর্ববর্তী', 'cartvai-lms' ); ?>
						</a>
					<?php endif; ?>
				</div>
				<div>
					<?php if ( $nav['next'] ) : ?>
						<a href="<?php echo esc_url( get_permalink( $nav['next']->ID ) ); ?>" class="cblms-btn cblms-btn-primary">
							<?php esc_html_e( 'পরবর্তী', 'cartvai-lms' ); ?> →
						</a>
					<?php endif; ?>
				</div>
			</nav>
		</main>
	</div>
	<?php
endwhile;

get_footer();
