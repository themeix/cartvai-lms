<?php
/**
 * Quiz screen. Questions are loaded over AJAX when the student presses Start,
 * so the server-side timer starts before the questions are visible.
 *
 * Override: yourtheme/cartvai-lms/single-quiz.php
 *
 * @package CartVai_LMS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

CVLMS_Frontend::get_header();

while ( have_posts() ) :
	the_post();
	$cvlms_quiz_id   = get_the_ID();
	$cvlms_course_id = CVLMS_Helpers::get_course_id_for_content( $cvlms_quiz_id );
	$cvlms_uid       = get_current_user_id();
	$cvlms_enrolled  = $cvlms_uid && CVLMS_Enrollment::is_enrolled( $cvlms_course_id, $cvlms_uid );
	$cvlms_can_view  = $cvlms_enrolled && CVLMS_Progress::can_view_item( $cvlms_quiz_id, $cvlms_uid );
	$cvlms_opts      = CVLMS_Quizzes::get_quiz_options( $cvlms_quiz_id );
	$cvlms_q_count   = CVLMS_Quizzes::count_questions( $cvlms_quiz_id );
	$cvlms_attempts  = $cvlms_uid ? CVLMS_Quizzes::count_user_attempts( $cvlms_quiz_id, $cvlms_uid ) : 0;
	$cvlms_remaining = $cvlms_uid ? CVLMS_Quizzes::remaining_attempts( $cvlms_quiz_id, $cvlms_uid ) : null;
	$cvlms_passed    = $cvlms_uid && CVLMS_Quizzes::has_passed( $cvlms_quiz_id, $cvlms_uid );
	$cvlms_is_staff  = CVLMS_Permissions::can_manage_course( $cvlms_course_id, $cvlms_uid );
	$cvlms_blocked   = null !== $cvlms_remaining && 0 === $cvlms_remaining && ! $cvlms_is_staff;
	$cvlms_limit_min = absint( $cvlms_opts['time_limit_min'] );
	$cvlms_nav       = CVLMS_Helpers::get_prev_next_items( $cvlms_course_id, $cvlms_quiz_id );
	$cvlms_history   = $cvlms_uid ? CVLMS_Quizzes::query_attempts(
		array(
			'quiz_id'  => $cvlms_quiz_id,
			'user_id'  => $cvlms_uid,
			'per_page' => 5,
		)
	)['rows'] : array();
	?>
	<div class="cvlms cvlms-workspace" data-course-id="<?php echo esc_attr( (string) $cvlms_course_id ); ?>">
		<?php
		CVLMS_Frontend::partial(
			'partials/curriculum-sidebar.php',
			array(
				'course_id'  => $cvlms_course_id,
				'current_id' => $cvlms_quiz_id,
			)
		);
		?>

		<main class="cvlms-stage">
			<div class="cvlms-stage-topbar">
				<button type="button" class="cvlms-btn cvlms-btn-outline cvlms-btn-sm cvlms-sidebar-toggle" data-cvlms-sidebar-open aria-controls="cvlms-sidebar">
					<?php CVLMS_Frontend::the_icon( 'menu', 16 ); ?> <span><?php esc_html_e( 'Course content', 'cartvai-lms' ); ?></span>
				</button>
				<span class="cvlms-quiz-timer" data-cvlms-timer hidden aria-live="polite"><?php CVLMS_Frontend::the_icon( 'clock', 16 ); ?> <span>--:--</span></span>
			</div>

			<?php if ( ! $cvlms_can_view ) : ?>
				<?php
				CVLMS_Frontend::partial(
					'partials/locked.php',
					array(
						'course_id' => $cvlms_course_id,
						'item_id'   => $cvlms_quiz_id,
					)
				);
				?>
			<?php else : ?>
				<div class="cvlms-quiz" data-quiz-id="<?php echo esc_attr( (string) $cvlms_quiz_id ); ?>">
					<section class="cvlms-quiz-intro" data-cvlms-quiz-intro>
						<span class="cvlms-quiz-intro__icon"><?php CVLMS_Frontend::the_icon( 'quiz', 26 ); ?></span>
						<h1 class="cvlms-lesson-title"><?php the_title(); ?></h1>
						<div class="cvlms-prose"><?php the_content(); ?></div>

						<dl class="cvlms-quiz-facts">
							<div><dt><?php esc_html_e( 'Questions', 'cartvai-lms' ); ?></dt><dd><?php echo esc_html( number_format_i18n( $cvlms_q_count ) ); ?></dd></div>
							<div><dt><?php esc_html_e( 'Time limit', 'cartvai-lms' ); ?></dt><dd><?php echo $cvlms_limit_min > 0 ? esc_html( sprintf( /* translators: %d: number of minutes. */ _n( '%d minute', '%d minutes', $cvlms_limit_min, 'cartvai-lms' ), $cvlms_limit_min ) ) : esc_html__( 'None', 'cartvai-lms' ); ?></dd></div>
							<div><dt><?php esc_html_e( 'Passing grade', 'cartvai-lms' ); ?></dt><dd><?php echo esc_html( (float) $cvlms_opts['passing_grade'] . '%' ); ?></dd></div>
							<div><dt><?php esc_html_e( 'Attempts', 'cartvai-lms' ); ?></dt><dd>
							<?php
							echo null === $cvlms_remaining
								? esc_html( sprintf( /* translators: %d: attempts used */ __( '%d used · unlimited', 'cartvai-lms' ), $cvlms_attempts ) )
								: esc_html( sprintf( /* translators: 1: used, 2: allowed */ __( '%1$d of %2$d used', 'cartvai-lms' ), $cvlms_attempts, absint( $cvlms_opts['attempts_allowed'] ) ) );
							?>
							</dd></div>
						</dl>

						<?php if ( $cvlms_passed ) : ?>
							<p class="cvlms-notice is-success"><?php esc_html_e( 'You have already passed this quiz.', 'cartvai-lms' ); ?></p>
						<?php endif; ?>

						<?php if ( 0 === $cvlms_q_count ) : ?>
							<p class="cvlms-notice is-info"><?php esc_html_e( 'This quiz has no questions yet.', 'cartvai-lms' ); ?></p>
						<?php elseif ( $cvlms_blocked ) : ?>
							<p class="cvlms-notice is-error"><?php esc_html_e( 'You have used all attempts for this quiz.', 'cartvai-lms' ); ?></p>
						<?php else : ?>
							<button type="button" class="cvlms-btn cvlms-btn-primary cvlms-btn-lg" data-cvlms-quiz-start>
								<?php echo $cvlms_attempts > 0 ? esc_html__( 'Retake quiz', 'cartvai-lms' ) : esc_html__( 'Start quiz', 'cartvai-lms' ); ?>
							</button>
							<?php if ( $cvlms_limit_min > 0 ) : ?>
								<p class="cvlms-muted cvlms-small"><?php esc_html_e( 'The timer starts when you press Start and keeps running if you leave the page.', 'cartvai-lms' ); ?></p>
							<?php endif; ?>
						<?php endif; ?>

						<?php if ( ! empty( $cvlms_history ) ) : ?>
							<div class="cvlms-quiz-history">
								<h2><?php esc_html_e( 'Previous attempts', 'cartvai-lms' ); ?></h2>
								<ul>
									<?php foreach ( $cvlms_history as $cvlms_att ) : ?>
										<?php $cvlms_pct = (float) $cvlms_att->total_marks > 0 ? round( ( (float) $cvlms_att->earned_marks / (float) $cvlms_att->total_marks ) * 100 ) : 0; ?>
										<li>
											<span><?php echo esc_html( CVLMS_Helpers::date( (string) $cvlms_att->ended_at, true ) ); ?></span>
											<strong><?php echo esc_html( $cvlms_pct . '%' ); ?></strong>
											<span class="cvlms-badge <?php echo 'pass' === $cvlms_att->result ? 'cvlms-badge-success' : 'cvlms-badge-danger'; ?>"><?php echo 'pass' === $cvlms_att->result ? esc_html__( 'Passed', 'cartvai-lms' ) : esc_html__( 'Failed', 'cartvai-lms' ); ?></span>
											<button type="button" class="cvlms-link-btn" data-cvlms-attempt="<?php echo esc_attr( (string) $cvlms_att->attempt_id ); ?>"><?php esc_html_e( 'Details', 'cartvai-lms' ); ?></button>
										</li>
									<?php endforeach; ?>
								</ul>
							</div>
						<?php endif; ?>
					</section>

					<form class="cvlms-quiz-form" data-cvlms-quiz-form hidden novalidate>
						<div class="cvlms-quiz-progress"><span data-cvlms-quiz-answered>0</span> / <span data-cvlms-quiz-total><?php echo esc_html( (string) $cvlms_q_count ); ?></span> <?php esc_html_e( 'answered', 'cartvai-lms' ); ?></div>
						<div class="cvlms-quiz-questions" data-cvlms-quiz-questions></div>
						<div class="cvlms-quiz-submit">
							<button type="submit" class="cvlms-btn cvlms-btn-primary cvlms-btn-lg"><?php esc_html_e( 'Submit quiz', 'cartvai-lms' ); ?></button>
						</div>
					</form>

					<section class="cvlms-quiz-result" data-cvlms-quiz-result hidden aria-live="polite"></section>
				</div>
			<?php endif; ?>

			<nav class="cvlms-lesson-nav" aria-label="<?php esc_attr_e( 'Lesson navigation', 'cartvai-lms' ); ?>">
				<div>
					<?php if ( $cvlms_nav['prev'] ) : ?>
						<a href="<?php echo esc_url( get_permalink( $cvlms_nav['prev'] ) ); ?>" class="cvlms-btn cvlms-btn-outline"><?php CVLMS_Frontend::the_icon( 'left', 16 ); ?> <?php esc_html_e( 'Previous', 'cartvai-lms' ); ?></a>
					<?php endif; ?>
				</div>
				<div>
					<?php if ( $cvlms_nav['next'] ) : ?>
						<a href="<?php echo esc_url( get_permalink( $cvlms_nav['next'] ) ); ?>" class="cvlms-btn cvlms-btn-primary"><?php esc_html_e( 'Next', 'cartvai-lms' ); ?> <?php CVLMS_Frontend::the_icon( 'right', 16 ); ?></a>
					<?php endif; ?>
				</div>
			</nav>
		</main>
	</div>
	<?php
endwhile;

CVLMS_Frontend::get_footer();
