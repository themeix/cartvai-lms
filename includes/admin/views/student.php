<?php
/**
 * Student detail (included from students.php).
 *
 * Variables: $cvlms_student, $cvlms_scope.
 *
 * @package CartVai_LMS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cvlms_user = get_userdata( $cvlms_student );
$cvlms_rows = CVLMS_Admin_Reports::enrollments(
	array(
		'scope'    => $cvlms_scope,
		'user_id'  => $cvlms_student,
		'per_page' => 200,
	)
)['rows'];

// Instructors may only open students of their own courses.
if ( ! $cvlms_user || ( null !== $cvlms_scope && empty( $cvlms_rows ) ) ) {
	CVLMS_Admin::header( __( 'Student', 'cartvai-lms' ), '', 'dashicons-admin-users' );
	echo '<div class="cv-card cv:p-6 cv:text-sm cv:text-slate-600">' . esc_html__( 'Student not found.', 'cartvai-lms' ) . '</div>';
	CVLMS_Admin::footer();
	return;
}

$cvlms_is_manager = CVLMS_Permissions::is_manager();
$cvlms_attempts   = CVLMS_Quizzes::query_attempts(
	array(
		'user_id'    => $cvlms_student,
		'course_ids' => $cvlms_scope,
		'per_page'   => 10,
	)
);
$cvlms_actions    = array(
	array(
		'label' => __( 'All students', 'cartvai-lms' ),
		'url'   => CVLMS_Admin::url( 'cvlms-students' ),
		'icon'  => 'dashicons-arrow-left-alt2',
	),
);
if ( current_user_can( 'edit_user', $cvlms_student ) ) {
	$cvlms_actions[] = array(
		'label' => __( 'Edit user', 'cartvai-lms' ),
		'url'   => get_edit_user_link( $cvlms_student ),
		'icon'  => 'dashicons-edit',
	);
}

CVLMS_Admin::header( $cvlms_user->display_name ?: $cvlms_user->user_login, __( 'Student profile and learning progress', 'cartvai-lms' ), 'dashicons-admin-users', $cvlms_actions );
?>
<div class="cv:grid cv:grid-cols-1 cv:xl:grid-cols-3 cv:gap-4">
	<div class="cv-card cv:p-5 cv:flex cv:flex-col cv:items-center cv:text-center cv:gap-2">
		<?php echo get_avatar( $cvlms_student, 72, '', '', array( 'class' => 'cv:rounded-full' ) ); ?>
		<h2 class="cv:text-base cv:font-bold cv:text-slate-900 cv:m-0"><?php echo esc_html( $cvlms_user->display_name ); ?></h2>
		<p class="cv:text-xs cv:text-slate-500 cv:m-0"><?php echo esc_html( $cvlms_user->user_email ); ?></p>
		<p class="cv:text-xs cv:text-slate-400 cv:m-0"><?php echo esc_html( sprintf( /* translators: %s: date */ __( 'Member since %s', 'cartvai-lms' ), CVLMS_Helpers::date( (string) $cvlms_user->user_registered ) ) ); ?></p>
		<div class="cv:grid cv:grid-cols-2 cv:gap-2 cv:w-full cv:mt-3">
			<div class="cv:rounded-lg cv:bg-slate-50 cv:p-3"><p class="cv:text-lg cv:font-bold cv:text-slate-900 cv:m-0"><?php echo esc_html( number_format_i18n( count( $cvlms_rows ) ) ); ?></p><p class="cv:text-[11px] cv:text-slate-500 cv:m-0"><?php esc_html_e( 'Courses', 'cartvai-lms' ); ?></p></div>
			<div class="cv:rounded-lg cv:bg-slate-50 cv:p-3"><p class="cv:text-lg cv:font-bold cv:text-slate-900 cv:m-0"><?php echo esc_html( number_format_i18n( $cvlms_attempts['total'] ) ); ?></p><p class="cv:text-[11px] cv:text-slate-500 cv:m-0"><?php esc_html_e( 'Quiz attempts', 'cartvai-lms' ); ?></p></div>
		</div>
		<?php if ( $cvlms_is_manager ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cv:w-full cv:mt-3 cv:pt-3 cv:border-t cv:border-slate-100 cv:space-y-2 cv:text-left">
				<?php CVLMS_Admin::form_fields( 'enroll_add' ); ?>
				<input type="hidden" name="user" value="<?php echo esc_attr( (string) $cvlms_student ); ?>" />
				<label class="cv-label" for="cvlms-course_id"><?php esc_html_e( 'Enroll in another course', 'cartvai-lms' ); ?></label>
				<div class="cv:flex cv:gap-2">
					<?php CVLMS_Admin::course_select( 0, 'course_id', false ); ?>
					<button type="submit" class="cv-btn cv-btn-primary cv-btn-sm"><?php esc_html_e( 'Enroll', 'cartvai-lms' ); ?></button>
				</div>
			</form>
		<?php endif; ?>
	</div>

	<div class="cv-card cv:xl:col-span-2">
		<div class="cartvai-card__header"><h2 class="cv:text-sm cv:font-semibold cv:text-slate-900 cv:m-0"><?php esc_html_e( 'Courses', 'cartvai-lms' ); ?></h2></div>
		<div class="cv-table-wrapper cv:border-0! cv:rounded-none! cv:shadow-none!">
			<table class="cv-table">
				<thead><tr><th><?php esc_html_e( 'Course', 'cartvai-lms' ); ?></th><th><?php esc_html_e( 'Progress', 'cartvai-lms' ); ?></th><th><?php esc_html_e( 'Status', 'cartvai-lms' ); ?></th><th><?php esc_html_e( 'Certificate', 'cartvai-lms' ); ?></th><th></th></tr></thead>
				<tbody>
				<?php foreach ( $cvlms_rows as $cvlms_row ) : ?>
					<?php
					$cvlms_cid  = (int) $cvlms_row->course_id;
					$cvlms_p    = CVLMS_Progress::get_course_progress( $cvlms_cid, $cvlms_student );
					$cvlms_cert = CVLMS_Certificates::get( $cvlms_student, $cvlms_cid );
					?>
					<tr>
						<td>
							<a class="cv:text-sm cv:font-semibold cv:text-slate-900 cv:hover:text-cartvai-primary" href="<?php echo esc_url( (string) get_edit_post_link( $cvlms_cid ) ); ?>"><?php echo esc_html( (string) $cvlms_row->course_title ); ?></a>
							<div class="cv:text-[11px] cv:text-slate-400"><?php echo esc_html( sprintf( /* translators: %s: date */ __( 'Enrolled %s', 'cartvai-lms' ), CVLMS_Helpers::date( (string) $cvlms_row->post_date ) ) ); ?></div>
						</td>
						<td class="cv:min-w-40">
							<div class="cv:flex cv:items-center cv:gap-2">
								<div class="cv:flex-1 cv:h-1.5 cv:rounded-full cv:bg-slate-100 cv:overflow-hidden"><div class="cv:h-full cv:rounded-full <?php echo $cvlms_p['percent'] >= 100 ? 'cv:bg-emerald-500' : 'cv:bg-cartvai-primary'; ?>" style="width: <?php echo esc_attr( (string) $cvlms_p['percent'] ); ?>%"></div></div>
								<span class="cv:text-xs cv:font-semibold cv:text-slate-700"><?php echo esc_html( $cvlms_p['percent'] . '%' ); ?></span>
							</div>
						</td>
						<td><?php echo wp_kses_post( CVLMS_Admin::badge( CVLMS_Post_Types::enrollment_statuses()[ $cvlms_row->post_status ] ?? $cvlms_row->post_status, 'cvlms-active' === $cvlms_row->post_status ? 'success' : ( 'cvlms-pending' === $cvlms_row->post_status ? 'warning' : 'neutral' ) ) ); ?></td>
						<td>
							<?php if ( $cvlms_cert ) : ?>
								<a class="cv:text-xs cv:font-semibold cv:text-cartvai-primary!" target="_blank" rel="noopener" href="<?php echo esc_url( CVLMS_Certificates::view_url( (string) $cvlms_cert->cert_code ) ); ?>"><?php echo esc_html( (string) $cvlms_cert->cert_code ); ?></a>
							<?php elseif ( $cvlms_is_manager ) : ?>
								<a class="cv-btn cv-btn-secondary cv-btn-xs" href="<?php echo esc_url( CVLMS_Admin::action_url( 'cert_issue', array( 'user_id' => $cvlms_student, 'course_id' => $cvlms_cid, 'force' => 1 ) ) ); ?>"><?php esc_html_e( 'Issue', 'cartvai-lms' ); ?></a>
							<?php else : ?>
								<span class="cv:text-xs cv:text-slate-400">—</span>
							<?php endif; ?>
						</td>
						<td class="cv:text-right cv:whitespace-nowrap">
							<?php if ( $cvlms_is_manager ) : ?>
								<?php if ( 'cvlms-active' === $cvlms_row->post_status ) : ?>
									<a class="cv-btn cv-btn-ghost cv-btn-xs" href="<?php echo esc_url( CVLMS_Admin::action_url( 'enroll_status', array( 'id' => $cvlms_row->ID, 'status' => 'cvlms-cancelled' ) ) ); ?>"><?php esc_html_e( 'Cancel', 'cartvai-lms' ); ?></a>
								<?php else : ?>
									<a class="cv-btn cv-btn-ghost cv-btn-xs" href="<?php echo esc_url( CVLMS_Admin::action_url( 'enroll_status', array( 'id' => $cvlms_row->ID, 'status' => 'cvlms-active' ) ) ); ?>"><?php esc_html_e( 'Activate', 'cartvai-lms' ); ?></a>
								<?php endif; ?>
								<a class="cv-btn cv-btn-ghost cv-btn-xs" data-cvlms-confirm="<?php esc_attr_e( 'Reset all progress for this course?', 'cartvai-lms' ); ?>" href="<?php echo esc_url( CVLMS_Admin::action_url( 'progress_reset', array( 'user_id' => $cvlms_student, 'course_id' => $cvlms_cid ) ) ); ?>"><?php esc_html_e( 'Reset progress', 'cartvai-lms' ); ?></a>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	</div>
</div>

<div class="cv-card">
	<div class="cartvai-card__header">
		<h2 class="cv:text-sm cv:font-semibold cv:text-slate-900 cv:m-0"><?php esc_html_e( 'Recent quiz attempts', 'cartvai-lms' ); ?></h2>
		<a class="cv:text-xs cv:font-semibold cv:text-cartvai-primary!" href="<?php echo esc_url( CVLMS_Admin::url( 'cvlms-attempts', array( 'user_id' => $cvlms_student ) ) ); ?>"><?php esc_html_e( 'View all', 'cartvai-lms' ); ?> &rarr;</a>
	</div>
	<div class="cv-table-wrapper cv:border-0! cv:rounded-none! cv:shadow-none!">
		<table class="cv-table">
			<thead><tr><th><?php esc_html_e( 'Quiz', 'cartvai-lms' ); ?></th><th><?php esc_html_e( 'Score', 'cartvai-lms' ); ?></th><th><?php esc_html_e( 'Result', 'cartvai-lms' ); ?></th><th><?php esc_html_e( 'Date', 'cartvai-lms' ); ?></th><th></th></tr></thead>
			<tbody>
			<?php if ( empty( $cvlms_attempts['rows'] ) ) : ?>
				<?php CVLMS_Admin::empty_row( __( 'No quiz attempts yet.', 'cartvai-lms' ), 'dashicons-clipboard', 5 ); ?>
			<?php endif; ?>
			<?php foreach ( $cvlms_attempts['rows'] as $cvlms_a ) : ?>
				<?php $cvlms_pct = (float) $cvlms_a->total_marks > 0 ? round( ( (float) $cvlms_a->earned_marks / (float) $cvlms_a->total_marks ) * 100 ) : 0; ?>
				<tr>
					<td><span class="cv:text-sm cv:font-medium cv:text-slate-900"><?php echo esc_html( (string) $cvlms_a->quiz_title ); ?></span><div class="cv:text-[11px] cv:text-slate-400"><?php echo esc_html( (string) $cvlms_a->course_title ); ?></div></td>
					<td class="cv:text-sm"><?php echo esc_html( $cvlms_pct . '%' ); ?></td>
					<td><?php echo wp_kses_post( CVLMS_Admin::badge( 'pass' === $cvlms_a->result ? __( 'Passed', 'cartvai-lms' ) : __( 'Failed', 'cartvai-lms' ), 'pass' === $cvlms_a->result ? 'success' : 'danger' ) ); ?></td>
					<td class="cv:text-xs cv:text-slate-500"><?php echo esc_html( CVLMS_Helpers::date( (string) $cvlms_a->ended_at, true ) ); ?></td>
					<td class="cv:text-right"><a class="cv-btn cv-btn-secondary cv-btn-xs" href="<?php echo esc_url( CVLMS_Admin::url( 'cvlms-attempts', array( 'attempt' => $cvlms_a->attempt_id ) ) ); ?>"><?php esc_html_e( 'Review', 'cartvai-lms' ); ?></a></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	</div>
</div>
<?php
CVLMS_Admin::footer();
