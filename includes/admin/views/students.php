<?php
/**
 * Students list, course roster and student detail.
 *
 * @package CartVai_LMS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cvlms_scope     = CVLMS_Permissions::managed_course_ids();
$cvlms_student   = absint( CVLMS_Admin::get_arg( 'student' ) );
$cvlms_course_id = absint( CVLMS_Admin::get_arg( 'course_id' ) );
$cvlms_search    = CVLMS_Admin::get_arg( 's' );

if ( $cvlms_course_id && ! CVLMS_Permissions::can_manage_course( $cvlms_course_id ) ) {
	$cvlms_course_id = 0;
}

/* ------------------------------------------------------------ detail view */
if ( $cvlms_student ) {
	include __DIR__ . '/student.php';
	return;
}

CVLMS_Admin::header(
	__( 'Students', 'cartvai-lms' ),
	$cvlms_course_id ? sprintf( /* translators: %s: course title */ __( 'Students enrolled in %s', 'cartvai-lms' ), get_the_title( $cvlms_course_id ) ) : __( 'Everyone enrolled in your courses.', 'cartvai-lms' ),
	'dashicons-groups'
);
?>
<div class="cv-card">
	<form method="get" class="cv:flex cv:flex-wrap cv:items-center cv:gap-2 cv:px-4 cv:py-3 cv:border-b cv:border-slate-100">
		<input type="hidden" name="page" value="cvlms-students" />
		<?php CVLMS_Admin::course_select( $cvlms_course_id ); ?>
		<label class="screen-reader-text" for="cvlms-student-search"><?php esc_html_e( 'Search students', 'cartvai-lms' ); ?></label>
		<input id="cvlms-student-search" type="search" name="s" value="<?php echo esc_attr( $cvlms_search ); ?>" class="cv-input cv:w-64!" placeholder="<?php esc_attr_e( 'Search name or email…', 'cartvai-lms' ); ?>" />
		<button type="submit" class="cv-btn cv-btn-secondary cv-btn-sm"><?php esc_html_e( 'Filter', 'cartvai-lms' ); ?></button>
	</form>

	<div class="cv-table-wrapper cv:border-0! cv:rounded-none! cv:shadow-none!">
		<table class="cv-table">
			<?php if ( $cvlms_course_id ) : ?>
				<?php
				$cvlms_res = CVLMS_Admin_Reports::enrollments(
					array(
						'scope'     => $cvlms_scope,
						'course_id' => $cvlms_course_id,
						'search'    => $cvlms_search,
						'per_page'  => CVLMS_Admin::PER_PAGE,
						'paged'     => CVLMS_Admin::paged(),
					)
				);
				?>
				<thead><tr><th><?php esc_html_e( 'Student', 'cartvai-lms' ); ?></th><th><?php esc_html_e( 'Progress', 'cartvai-lms' ); ?></th><th><?php esc_html_e( 'Status', 'cartvai-lms' ); ?></th><th><?php esc_html_e( 'Enrolled', 'cartvai-lms' ); ?></th><th></th></tr></thead>
				<tbody>
				<?php if ( empty( $cvlms_res['rows'] ) ) : ?>
					<?php CVLMS_Admin::empty_row( __( 'No students found.', 'cartvai-lms' ), 'dashicons-groups', 5 ); ?>
				<?php endif; ?>
				<?php foreach ( $cvlms_res['rows'] as $cvlms_row ) : ?>
					<?php $cvlms_p = CVLMS_Progress::get_course_progress( (int) $cvlms_row->course_id, (int) $cvlms_row->user_id ); ?>
					<tr>
						<td><?php CVLMS_Admin::user_cell( (int) $cvlms_row->user_id, (string) $cvlms_row->display_name, (string) $cvlms_row->user_email, CVLMS_Admin::url( 'cvlms-students', array( 'student' => $cvlms_row->user_id ) ) ); ?></td>
						<td class="cv:min-w-44">
							<div class="cv:flex cv:items-center cv:gap-2">
								<div class="cv:flex-1 cv:h-1.5 cv:rounded-full cv:bg-slate-100 cv:overflow-hidden"><div class="cv:h-full cv:rounded-full <?php echo $cvlms_p['percent'] >= 100 ? 'cv:bg-emerald-500' : 'cv:bg-cartvai-primary'; ?>" style="width: <?php echo esc_attr( (string) $cvlms_p['percent'] ); ?>%"></div></div>
								<span class="cv:text-xs cv:font-semibold cv:text-slate-700 cv:w-9 cv:text-right"><?php echo esc_html( $cvlms_p['percent'] . '%' ); ?></span>
							</div>
							<div class="cv:text-[11px] cv:text-slate-400 cv:mt-0.5"><?php echo esc_html( sprintf( /* translators: 1: completed items, 2: total items. */ __( '%1$d of %2$d items', 'cartvai-lms' ), $cvlms_p['completed'], $cvlms_p['total'] ) ); ?></div>
						</td>
						<td><?php echo wp_kses_post( CVLMS_Admin::badge( CVLMS_Post_Types::enrollment_statuses()[ $cvlms_row->post_status ] ?? $cvlms_row->post_status, 'cvlms-active' === $cvlms_row->post_status ? 'success' : ( 'cvlms-pending' === $cvlms_row->post_status ? 'warning' : 'neutral' ) ) ); ?></td>
						<td class="cv:text-xs cv:text-slate-500"><?php echo esc_html( CVLMS_Helpers::date( (string) $cvlms_row->post_date ) ); ?></td>
						<td class="cv:text-right"><a class="cv-btn cv-btn-secondary cv-btn-xs" href="<?php echo esc_url( CVLMS_Admin::url( 'cvlms-students', array( 'student' => $cvlms_row->user_id ) ) ); ?>"><?php esc_html_e( 'View', 'cartvai-lms' ); ?></a></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			<?php else : ?>
				<?php
				$cvlms_res = CVLMS_Admin_Reports::students(
					array(
						'scope'    => $cvlms_scope,
						'search'   => $cvlms_search,
						'per_page' => CVLMS_Admin::PER_PAGE,
						'paged'    => CVLMS_Admin::paged(),
					)
				);
				?>
				<thead><tr><th><?php esc_html_e( 'Student', 'cartvai-lms' ); ?></th><th><?php esc_html_e( 'Active courses', 'cartvai-lms' ); ?></th><th><?php esc_html_e( 'Enrollments', 'cartvai-lms' ); ?></th><th><?php esc_html_e( 'Last enrolled', 'cartvai-lms' ); ?></th><th><?php esc_html_e( 'Registered', 'cartvai-lms' ); ?></th><th></th></tr></thead>
				<tbody>
				<?php if ( empty( $cvlms_res['rows'] ) ) : ?>
					<?php CVLMS_Admin::empty_row( __( 'No students yet.', 'cartvai-lms' ), 'dashicons-groups', 6 ); ?>
				<?php endif; ?>
				<?php foreach ( $cvlms_res['rows'] as $cvlms_row ) : ?>
					<tr>
						<td><?php CVLMS_Admin::user_cell( (int) $cvlms_row->ID, (string) $cvlms_row->display_name, (string) $cvlms_row->user_email, CVLMS_Admin::url( 'cvlms-students', array( 'student' => $cvlms_row->ID ) ) ); ?></td>
						<td><span class="cv:text-sm cv:font-semibold cv:text-slate-800"><?php echo esc_html( number_format_i18n( (int) $cvlms_row->active_courses ) ); ?></span></td>
						<td class="cv:text-sm cv:text-slate-600"><?php echo esc_html( number_format_i18n( (int) $cvlms_row->total_enrollments ) ); ?></td>
						<td class="cv:text-xs cv:text-slate-500"><?php echo esc_html( CVLMS_Helpers::date( (string) $cvlms_row->last_enrolled ) ); ?></td>
						<td class="cv:text-xs cv:text-slate-500"><?php echo esc_html( CVLMS_Helpers::date( (string) $cvlms_row->user_registered ) ); ?></td>
						<td class="cv:text-right"><a class="cv-btn cv-btn-secondary cv-btn-xs" href="<?php echo esc_url( CVLMS_Admin::url( 'cvlms-students', array( 'student' => $cvlms_row->ID ) ) ); ?>"><?php esc_html_e( 'View', 'cartvai-lms' ); ?></a></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			<?php endif; ?>
		</table>
	</div>
	<?php CVLMS_Admin::pagination( $cvlms_res['total'] ); ?>
</div>
<?php
CVLMS_Admin::footer();
