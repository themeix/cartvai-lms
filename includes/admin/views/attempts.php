<?php
/**
 * Quiz attempts list and review.
 *
 * @package CartVai_LMS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cvlms_scope   = CVLMS_Permissions::managed_course_ids();
$cvlms_attempt = absint( CVLMS_Admin::get_arg( 'attempt' ) );

/* ------------------------------------------------------------- review view */
if ( $cvlms_attempt ) {
	$cvlms_data = CVLMS_Quizzes::get_attempt_details( $cvlms_attempt );
	if ( empty( $cvlms_data ) || ! CVLMS_Permissions::can_manage_course( (int) $cvlms_data['summary']['course_id'] ) ) {
		CVLMS_Admin::header( __( 'Quiz attempt', 'cartvai-lms' ), '', 'dashicons-clipboard' );
		echo '<div class="cv-card cv:p-6 cv:text-sm cv:text-slate-600">' . esc_html__( 'Attempt not found.', 'cartvai-lms' ) . '</div>';
		CVLMS_Admin::footer();
		return;
	}
	$cvlms_s = $cvlms_data['summary'];
	CVLMS_Admin::header(
		$cvlms_s['quiz_title'],
		sprintf( /* translators: 1: student, 2: course */ __( 'Attempt by %1$s · %2$s', 'cartvai-lms' ), $cvlms_s['student_name'], $cvlms_s['course_title'] ),
		'dashicons-clipboard',
		array(
			array(
				'label' => __( 'All attempts', 'cartvai-lms' ),
				'url'   => CVLMS_Admin::url( 'cvlms-attempts' ),
				'icon'  => 'dashicons-arrow-left-alt2',
			),
		)
	);
	$cvlms_stats = array(
		array( __( 'Result', 'cartvai-lms' ), 'pass' === $cvlms_s['result'] ? __( 'Passed', 'cartvai-lms' ) : __( 'Failed', 'cartvai-lms' ), 'pass' === $cvlms_s['result'] ? 'cv:text-emerald-600' : 'cv:text-red-600' ),
		array( __( 'Score', 'cartvai-lms' ), $cvlms_s['percentage'] . '%', 'cv:text-slate-900' ),
		array( __( 'Marks', 'cartvai-lms' ), $cvlms_s['earned_marks'] . ' / ' . $cvlms_s['total_marks'], 'cv:text-slate-900' ),
		array( __( 'Passing grade', 'cartvai-lms' ), $cvlms_s['passing_grade'] . '%', 'cv:text-slate-900' ),
		array( __( 'Correct', 'cartvai-lms' ), $cvlms_s['correct_count'] . ' / ' . $cvlms_s['total_questions'], 'cv:text-slate-900' ),
		array( __( 'Time taken', 'cartvai-lms' ), $cvlms_s['attempt_time_formatted'], 'cv:text-slate-900' ),
	);
	?>
	<div class="cv:grid cv:grid-cols-2 cv:md:grid-cols-3 cv:xl:grid-cols-6 cv:gap-3" data-cvlms-attempt-summary>
		<?php foreach ( $cvlms_stats as $cvlms_i => $cvlms_stat ) : ?>
			<div class="cv-card cv:p-4">
				<p class="cv:text-[11px] cv:font-semibold cv:uppercase cv:tracking-wider cv:text-slate-500 cv:m-0"><?php echo esc_html( $cvlms_stat[0] ); ?></p>
				<p class="cv:text-lg cv:font-bold <?php echo esc_attr( $cvlms_stat[2] ); ?> cv:mt-1 cv:m-0" data-cvlms-stat="<?php echo esc_attr( (string) $cvlms_i ); ?>"><?php echo esc_html( (string) $cvlms_stat[1] ); ?></p>
			</div>
		<?php endforeach; ?>
	</div>

	<div class="cv:grid cv:grid-cols-1 cv:xl:grid-cols-3 cv:gap-4 cv:items-start">
		<div class="cv-card cv:xl:col-span-2">
			<div class="cartvai-card__header">
				<h2 class="cv:text-sm cv:font-semibold cv:text-slate-900 cv:m-0"><?php esc_html_e( 'Answers', 'cartvai-lms' ); ?></h2>
				<span class="cv:text-xs cv:text-slate-500"><?php esc_html_e( 'Override a grade if an answer was marked incorrectly.', 'cartvai-lms' ); ?></span>
			</div>
			<div class="cv:divide-y cv:divide-slate-100">
				<?php foreach ( $cvlms_data['items'] as $cvlms_n => $cvlms_item ) : ?>
					<div class="cv:px-5 cv:py-4 cv:flex cv:gap-3" data-cvlms-answer-row="<?php echo esc_attr( (string) $cvlms_item['answer_row_id'] ); ?>">
						<span class="cv:w-7 cv:h-7 cv:rounded-full cv:flex cv:items-center cv:justify-center cv:shrink-0 cv:text-xs cv:font-bold <?php echo $cvlms_item['is_correct'] ? 'cv:bg-emerald-50 cv:text-emerald-600' : 'cv:bg-red-50 cv:text-red-600'; ?>"><?php echo esc_html( (string) ( $cvlms_n + 1 ) ); ?></span>
						<div class="cv:flex-1 cv:min-w-0 cv:space-y-1.5">
							<p class="cv:text-sm cv:font-semibold cv:text-slate-900 cv:m-0"><?php echo esc_html( $cvlms_item['question_title'] ); ?></p>
							<p class="cv:text-xs cv:text-slate-600 cv:m-0"><span class="cv:font-semibold"><?php esc_html_e( 'Answer:', 'cartvai-lms' ); ?></span> <?php echo esc_html( $cvlms_item['chosen'] ); ?></p>
							<p class="cv:text-xs cv:text-emerald-700 cv:m-0"><span class="cv:font-semibold"><?php esc_html_e( 'Correct:', 'cartvai-lms' ); ?></span> <?php echo esc_html( $cvlms_item['correct'] ); ?></p>
						</div>
						<div class="cv:flex cv:flex-col cv:items-end cv:gap-1.5 cv:shrink-0">
							<?php echo wp_kses_post( CVLMS_Admin::badge( $cvlms_item['is_correct'] ? __( 'Correct', 'cartvai-lms' ) : __( 'Incorrect', 'cartvai-lms' ), $cvlms_item['is_correct'] ? 'success' : 'danger' ) ); ?>
							<span class="cv:text-[11px] cv:text-slate-400"><?php echo esc_html( number_format_i18n( $cvlms_item['achieved_mark'], 1 ) . ' / ' . number_format_i18n( $cvlms_item['question_mark'], 1 ) ); ?></span>
							<button type="button" class="cv-btn cv-btn-secondary cv-btn-xs" data-cvlms-override="<?php echo esc_attr( (string) $cvlms_item['answer_row_id'] ); ?>" data-attempt="<?php echo esc_attr( (string) $cvlms_attempt ); ?>" data-mark="<?php echo $cvlms_item['is_correct'] ? '0' : '1'; ?>">
								<?php echo $cvlms_item['is_correct'] ? esc_html__( 'Mark incorrect', 'cartvai-lms' ) : esc_html__( 'Mark correct', 'cartvai-lms' ); ?>
							</button>
						</div>
					</div>
				<?php endforeach; ?>
			</div>
		</div>

		<div class="cv:space-y-4">
			<div class="cv-card cv:p-5 cv:space-y-3">
				<?php CVLMS_Admin::user_cell( (int) $cvlms_s['user_id'], $cvlms_s['student_name'], $cvlms_s['student_email'], CVLMS_Admin::url( 'cvlms-students', array( 'student' => $cvlms_s['user_id'] ) ) ); ?>
				<dl class="cv:grid cv:grid-cols-2 cv:gap-y-1.5 cv:text-xs cv:m-0">
					<dt class="cv:text-slate-500"><?php esc_html_e( 'Submitted', 'cartvai-lms' ); ?></dt><dd class="cv:m-0 cv:text-slate-800 cv:text-right"><?php echo esc_html( $cvlms_s['date_formatted'] ); ?></dd>
					<dt class="cv:text-slate-500"><?php esc_html_e( 'Time limit', 'cartvai-lms' ); ?></dt><dd class="cv:m-0 cv:text-slate-800 cv:text-right"><?php echo esc_html( $cvlms_s['quiz_time_formatted'] ); ?></dd>
					<dt class="cv:text-slate-500"><?php esc_html_e( 'Attempts by student', 'cartvai-lms' ); ?></dt><dd class="cv:m-0 cv:text-slate-800 cv:text-right"><?php echo esc_html( number_format_i18n( $cvlms_s['student_attempt_count'] ) ); ?></dd>
				</dl>
			</div>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cv-card cv:p-5 cv:space-y-3">
				<?php CVLMS_Admin::form_fields( 'attempt_feedback' ); ?>
				<input type="hidden" name="id" value="<?php echo esc_attr( (string) $cvlms_attempt ); ?>" />
				<label class="cv-label" for="cvlms-feedback"><?php esc_html_e( 'Feedback for the student', 'cartvai-lms' ); ?></label>
				<textarea id="cvlms-feedback" name="feedback" rows="5" class="cv-textarea"><?php echo esc_textarea( $cvlms_s['instructor_feedback'] ); ?></textarea>
				<div class="cv:flex cv:justify-between cv:gap-2">
					<a class="cv-btn cv-btn-ghost cv-btn-sm cv:text-red-600!" data-cvlms-confirm="<?php esc_attr_e( 'Delete this attempt permanently?', 'cartvai-lms' ); ?>" href="<?php echo esc_url( CVLMS_Admin::action_url( 'attempt_delete', array( 'id' => $cvlms_attempt ) ) ); ?>"><?php esc_html_e( 'Delete attempt', 'cartvai-lms' ); ?></a>
					<button type="submit" class="cv-btn cv-btn-primary cv-btn-sm"><?php esc_html_e( 'Save feedback', 'cartvai-lms' ); ?></button>
				</div>
			</form>
		</div>
	</div>
	<?php
	CVLMS_Admin::footer();
	return;
}

/* -------------------------------------------------------------- list view */
$cvlms_result    = sanitize_key( CVLMS_Admin::get_arg( 'result' ) );
$cvlms_course_id = absint( CVLMS_Admin::get_arg( 'course_id' ) );
$cvlms_user_id   = absint( CVLMS_Admin::get_arg( 'user_id' ) );
$cvlms_search    = CVLMS_Admin::get_arg( 's' );
$cvlms_res       = CVLMS_Quizzes::query_attempts(
	array(
		'course_ids' => $cvlms_scope,
		'course_id'  => $cvlms_course_id,
		'user_id'    => $cvlms_user_id,
		'result'     => $cvlms_result,
		'search'     => $cvlms_search,
		'per_page'   => CVLMS_Admin::PER_PAGE,
		'paged'      => CVLMS_Admin::paged(),
	)
);

CVLMS_Admin::header( __( 'Quiz Attempts', 'cartvai-lms' ), __( 'Review submissions, adjust grades and leave feedback.', 'cartvai-lms' ), 'dashicons-clipboard' );
?>
<div class="cv-card">
	<div class="cv:flex cv:flex-wrap cv:items-center cv:justify-between cv:gap-3 cv:px-4 cv:py-3 cv:border-b cv:border-slate-100">
		<div class="cv:inline-flex cv:p-0.5 cv:bg-slate-100 cv:rounded-lg">
			<?php
			foreach ( array(
				''     => __( 'All', 'cartvai-lms' ),
				'pass' => __( 'Passed', 'cartvai-lms' ),
				'fail' => __( 'Failed', 'cartvai-lms' ),
			) as $cvlms_key => $cvlms_label ) :
				$cvlms_on = $cvlms_result === $cvlms_key;
				?>
				<a href="<?php echo esc_url( CVLMS_Admin::url( 'cvlms-attempts', array_filter( array( 'result' => $cvlms_key, 'course_id' => $cvlms_course_id, 'user_id' => $cvlms_user_id ) ) ) ); ?>" class="cv:px-3 cv:py-1.5 cv:text-xs cv:rounded-md <?php echo $cvlms_on ? 'cv:bg-white cv:text-cartvai-primary! cv:font-semibold cv:shadow-xs' : 'cv:text-slate-600 cv:font-medium cv:hover:text-slate-900'; ?>"><?php echo esc_html( $cvlms_label ); ?></a>
			<?php endforeach; ?>
		</div>
		<form method="get" class="cv:flex cv:flex-wrap cv:items-center cv:gap-2">
			<input type="hidden" name="page" value="cvlms-attempts" />
			<?php if ( $cvlms_result ) : ?>
				<input type="hidden" name="result" value="<?php echo esc_attr( $cvlms_result ); ?>" />
			<?php endif; ?>
			<?php CVLMS_Admin::course_select( $cvlms_course_id ); ?>
			<label class="screen-reader-text" for="cvlms-att-search"><?php esc_html_e( 'Search', 'cartvai-lms' ); ?></label>
			<input id="cvlms-att-search" type="search" name="s" value="<?php echo esc_attr( $cvlms_search ); ?>" class="cv-input cv:w-56!" placeholder="<?php esc_attr_e( 'Student or quiz…', 'cartvai-lms' ); ?>" />
			<button type="submit" class="cv-btn cv-btn-secondary cv-btn-sm"><?php esc_html_e( 'Filter', 'cartvai-lms' ); ?></button>
		</form>
	</div>
	<div class="cv-table-wrapper cv:border-0! cv:rounded-none! cv:shadow-none!">
		<table class="cv-table">
			<thead><tr><th><?php esc_html_e( 'Student', 'cartvai-lms' ); ?></th><th><?php esc_html_e( 'Quiz', 'cartvai-lms' ); ?></th><th><?php esc_html_e( 'Score', 'cartvai-lms' ); ?></th><th><?php esc_html_e( 'Result', 'cartvai-lms' ); ?></th><th><?php esc_html_e( 'Date', 'cartvai-lms' ); ?></th><th></th></tr></thead>
			<tbody>
			<?php if ( empty( $cvlms_res['rows'] ) ) : ?>
				<?php CVLMS_Admin::empty_row( __( 'No quiz attempts found.', 'cartvai-lms' ), 'dashicons-clipboard', 6 ); ?>
			<?php endif; ?>
			<?php foreach ( $cvlms_res['rows'] as $cvlms_a ) : ?>
				<?php $cvlms_pct = (float) $cvlms_a->total_marks > 0 ? round( ( (float) $cvlms_a->earned_marks / (float) $cvlms_a->total_marks ) * 100 ) : 0; ?>
				<tr>
					<td><?php CVLMS_Admin::user_cell( (int) $cvlms_a->user_id, (string) $cvlms_a->display_name, (string) $cvlms_a->user_email ); ?></td>
					<td><span class="cv:text-sm cv:font-medium cv:text-slate-900"><?php echo esc_html( (string) $cvlms_a->quiz_title ); ?></span><div class="cv:text-[11px] cv:text-slate-400"><?php echo esc_html( (string) $cvlms_a->course_title ); ?></div></td>
					<td>
						<span class="cv:text-sm cv:font-semibold cv:text-slate-800"><?php echo esc_html( $cvlms_pct . '%' ); ?></span>
						<div class="cv:text-[11px] cv:text-slate-400"><?php echo esc_html( number_format_i18n( (float) $cvlms_a->earned_marks, 1 ) . ' / ' . number_format_i18n( (float) $cvlms_a->total_marks, 1 ) ); ?></div>
					</td>
					<td>
						<?php echo wp_kses_post( CVLMS_Admin::badge( 'pass' === $cvlms_a->result ? __( 'Passed', 'cartvai-lms' ) : __( 'Failed', 'cartvai-lms' ), 'pass' === $cvlms_a->result ? 'success' : 'danger' ) ); ?>
						<?php if ( ! empty( $cvlms_a->is_manually_reviewed ) ) : ?>
							<?php echo wp_kses_post( CVLMS_Admin::badge( __( 'Reviewed', 'cartvai-lms' ), 'info' ) ); ?>
						<?php endif; ?>
					</td>
					<td class="cv:text-xs cv:text-slate-500"><?php echo esc_html( CVLMS_Helpers::date( (string) $cvlms_a->ended_at, true ) ); ?></td>
					<td class="cv:text-right"><a class="cv-btn cv-btn-secondary cv-btn-xs" href="<?php echo esc_url( CVLMS_Admin::url( 'cvlms-attempts', array( 'attempt' => $cvlms_a->attempt_id ) ) ); ?>"><?php esc_html_e( 'Review', 'cartvai-lms' ); ?></a></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<?php CVLMS_Admin::pagination( $cvlms_res['total'] ); ?>
</div>
<?php
CVLMS_Admin::footer();
