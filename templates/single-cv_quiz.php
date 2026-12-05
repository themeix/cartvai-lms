<?php
/**
 * Single Quiz Workspace Template.
 *
 * @package CartVai_LMS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();

while ( have_posts() ) :
	the_post();
	$quiz_id    = get_the_ID();
	$course_id  = CBLMS_Helpers::get_course_id_for_content( $quiz_id );
	$enrolled   = CBLMS_Enrollment::is_enrolled( $course_id );
	$nav        = CBLMS_Helpers::get_prev_next_items( $course_id, $quiz_id );
	$questions  = $enrolled ? CBLMS_Quizzes::get_quiz_questions( $quiz_id ) : array();
	$options    = CBLMS_Quizzes::get_quiz_options( $quiz_id );
	$attempts   = $enrolled ? CBLMS_Quizzes::get_user_attempts( $quiz_id, get_current_user_id() ) : array();
	?>
	<div class="cblms-workspace">
		<?php
		$current_id = $quiz_id;
		include CARTVAI_LMS_DIR . 'templates/partials/curriculum-sidebar.php';
		?>

		<main class="cblms-stage">
			<div class="cblms-stage-topbar">
				<button type="button" class="cblms-btn cblms-btn-outline cblms-sidebar-toggle" id="cblms-sidebar-open">
					☰ <?php esc_html_e( 'কোর্স সূচি', 'cartvai-lms' ); ?>
				</button>
				<div class="cblms-stage-progress">
					<span><?php echo esc_html( sprintf( 'পাস মার্ক: %s%%', $options['passing_grade'] ) ); ?></span>
				</div>
			</div>

			<?php if ( ! $enrolled ) : ?>
				<div class="cblms-locked-notice">
					<h2><?php esc_html_e( 'কুইজে অংশ নিতে কোর্সে এনরোল করুন', 'cartvai-lms' ); ?></h2>
					<div class="cblms-locked-actions">
						<a href="<?php echo esc_url( CBLMS_Enrollment::get_login_url( get_permalink( $quiz_id ) ) ); ?>" class="cblms-btn cblms-btn-outline"><?php esc_html_e( 'লগইন', 'cartvai-lms' ); ?></a>
						<a href="<?php echo esc_url( get_permalink( $course_id ) ); ?>" class="cblms-btn cblms-btn-primary"><?php esc_html_e( 'কোর্স দেখুন', 'cartvai-lms' ); ?></a>
					</div>
				</div>
			<?php else : ?>
				<div class="cblms-quiz-box">
					<h1 class="cblms-lesson-title"><?php the_title(); ?></h1>
					<?php if ( '' !== trim( get_the_content() ) ) : ?>
						<div class="cblms-prose"><?php the_content(); ?></div>
					<?php endif; ?>

					<div id="cblms-quiz-result" class="cblms-quiz-result" hidden></div>

					<?php if ( empty( $questions ) ) : ?>
						<p><?php esc_html_e( 'এই কুইজে কোনো প্রশ্ন পাওয়া যায়নি।', 'cartvai-lms' ); ?></p>
					<?php else : ?>
						<form id="cblms-quiz-form" data-quiz-id="<?php echo esc_attr( (string) $quiz_id ); ?>">
							<input type="hidden" name="started_at_ts" value="<?php echo esc_attr( (string) current_time( 'timestamp' ) ); ?>" />
							<?php foreach ( $questions as $q_idx => $entry ) :
								$q     = $entry['question'];
								$is_mc = 'multiple_choice' === $q->question_type;
								$itype = $is_mc ? 'checkbox' : 'radio';
								?>
								<div class="cblms-question-card" data-question-id="<?php echo esc_attr( (string) $q->question_id ); ?>">
									<h3><?php echo esc_html( ( $q_idx + 1 ) . '. ' . $q->question_title ); ?></h3>
									<?php if ( ! empty( $q->question_description ) ) : ?>
										<div class="cblms-q-desc"><?php echo wp_kses_post( $q->question_description ); ?></div>
									<?php endif; ?>
									<div class="cblms-q-options">
										<?php foreach ( $entry['answers'] as $ans ) : ?>
											<label class="cblms-q-option" data-answer-id="<?php echo esc_attr( (string) $ans->answer_id ); ?>">
												<input type="<?php echo esc_attr( $itype ); ?>" name="answers[<?php echo esc_attr( (string) $q->question_id ); ?>][]" value="<?php echo esc_attr( (string) $ans->answer_id ); ?>" />
												<span><?php echo esc_html( $ans->answer_title ); ?></span>
											</label>
										<?php endforeach; ?>
									</div>
								</div>
							<?php endforeach; ?>

							<button type="submit" class="cblms-btn cblms-btn-primary cblms-btn-lg" id="cblms-quiz-submit">
								<?php esc_html_e( 'উত্তর জমা দিন', 'cartvai-lms' ); ?>
							</button>
						</form>
					<?php endif; ?>

					<?php if ( ! empty( $attempts ) ) : ?>
						<div class="cblms-attempts-history">
							<h3><?php esc_html_e( 'পূর্ববর্তী ফলাফল', 'cartvai-lms' ); ?></h3>
							<table class="cblms-table">
								<thead>
									<tr>
										<th><?php esc_html_e( 'তারিখ', 'cartvai-lms' ); ?></th>
										<th><?php esc_html_e( 'নম্বর', 'cartvai-lms' ); ?></th>
										<th><?php esc_html_e( 'ফলাফল', 'cartvai-lms' ); ?></th>
										<th><?php esc_html_e( 'ইনস্ট্রাক্টর ফিডব্যাক', 'cartvai-lms' ); ?></th>
									</tr>
								</thead>
								<tbody>
									<?php foreach ( $attempts as $att ) :
										$fb_text = trim( wp_strip_all_tags( (string) ( $att->instructor_feedback ?? '' ) ) );
										?>
										<tr>
											<td><?php echo esc_html( $att->ended_at ); ?></td>
											<td><?php echo esc_html( $att->earned_marks . ' / ' . $att->total_marks ); ?></td>
											<td><span class="cblms-pill <?php echo 'pass' === $att->result ? 'is-pass' : 'is-fail'; ?>"><?php echo 'pass' === $att->result ? esc_html__( 'পাস', 'cartvai-lms' ) : esc_html__( 'ফেল', 'cartvai-lms' ); ?></span></td>
											<td><?php echo '' !== $fb_text ? esc_html( $fb_text ) : '—'; ?></td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
						</div>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<nav class="cblms-lesson-nav" aria-label="Lesson navigation">
				<div>
					<?php if ( $nav['prev'] ) : ?>
						<a href="<?php echo esc_url( get_permalink( $nav['prev']->ID ) ); ?>" class="cblms-btn cblms-btn-outline">← <?php esc_html_e( 'পূর্ববর্তী', 'cartvai-lms' ); ?></a>
					<?php endif; ?>
				</div>
				<div>
					<?php if ( $nav['next'] ) : ?>
						<a href="<?php echo esc_url( get_permalink( $nav['next']->ID ) ); ?>" class="cblms-btn cblms-btn-primary"><?php esc_html_e( 'পরবর্তী', 'cartvai-lms' ); ?> →</a>
					<?php endif; ?>
				</div>
			</nav>
		</main>
	</div>
	<?php
endwhile;

get_footer();
