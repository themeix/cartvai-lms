<?php
/**
 * Enrollments management (managers).
 *
 * @package CartVai_LMS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cvlms_status    = sanitize_key( CVLMS_Admin::get_arg( 'status' ) );
$cvlms_course_id = absint( CVLMS_Admin::get_arg( 'course_id' ) );
$cvlms_search    = CVLMS_Admin::get_arg( 's' );
$cvlms_statuses  = CVLMS_Post_Types::enrollment_statuses();
$cvlms_res       = CVLMS_Admin_Reports::enrollments(
	array(
		'course_id' => $cvlms_course_id,
		'status'    => $cvlms_status,
		'search'    => $cvlms_search,
		'per_page'  => CVLMS_Admin::PER_PAGE,
		'paged'     => CVLMS_Admin::paged(),
	)
);

CVLMS_Admin::header( __( 'Enrollments', 'cartvai-lms' ), __( 'Manage who has access to which course.', 'cartvai-lms' ), 'dashicons-id-alt' );
?>
<div class="cv-card">
	<div class="cartvai-card__header">
		<div>
			<h2 class="cv:text-sm cv:font-semibold cv:text-slate-900 cv:m-0"><?php esc_html_e( 'Enroll a student manually', 'cartvai-lms' ); ?></h2>
			<p class="cv:text-xs cv:text-slate-500 cv:m-0"><?php esc_html_e( 'Use a user ID, username or email address of an existing account.', 'cartvai-lms' ); ?></p>
		</div>
	</div>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cartvai-card__body cv:flex cv:flex-wrap cv:items-end cv:gap-3">
		<?php CVLMS_Admin::form_fields( 'enroll_add' ); ?>
		<div class="cv-form-group cv:m-0!">
			<label class="cv-label" for="cvlms-enroll-user"><?php esc_html_e( 'Student', 'cartvai-lms' ); ?></label>
			<input id="cvlms-enroll-user" type="text" name="user" class="cv-input cv:w-72!" required placeholder="student@example.com" data-cvlms-user-search />
		</div>
		<div class="cv-form-group cv:m-0!">
			<label class="cv-label" for="cvlms-course_id"><?php esc_html_e( 'Course', 'cartvai-lms' ); ?></label>
			<?php CVLMS_Admin::course_select( 0, 'course_id', false ); ?>
		</div>
		<button type="submit" class="cv-btn cv-btn-primary"><span class="dashicons dashicons-plus-alt2 cv:text-sm"></span><?php esc_html_e( 'Enroll', 'cartvai-lms' ); ?></button>
	</form>
</div>

<div class="cv-card">
	<div class="cv:flex cv:flex-wrap cv:items-center cv:justify-between cv:gap-3 cv:px-4 cv:py-3 cv:border-b cv:border-slate-100">
		<div class="cv:inline-flex cv:p-0.5 cv:bg-slate-100 cv:rounded-lg">
			<?php
			$cvlms_tabs = array_merge( array( '' => __( 'All', 'cartvai-lms' ) ), $cvlms_statuses );
			foreach ( $cvlms_tabs as $cvlms_key => $cvlms_label ) :
				$cvlms_on = $cvlms_status === $cvlms_key;
				?>
				<a href="<?php echo esc_url( CVLMS_Admin::url( 'cvlms-enrollments', array_filter( array( 'status' => $cvlms_key, 'course_id' => $cvlms_course_id ) ) ) ); ?>" class="cv:px-3 cv:py-1.5 cv:text-xs cv:rounded-md <?php echo $cvlms_on ? 'cv:bg-white cv:text-cartvai-primary! cv:font-semibold cv:shadow-xs' : 'cv:text-slate-600 cv:font-medium cv:hover:text-slate-900'; ?>"><?php echo esc_html( $cvlms_label ); ?></a>
			<?php endforeach; ?>
		</div>
		<form method="get" class="cv:flex cv:flex-wrap cv:items-center cv:gap-2">
			<input type="hidden" name="page" value="cvlms-enrollments" />
			<?php if ( $cvlms_status ) : ?>
				<input type="hidden" name="status" value="<?php echo esc_attr( $cvlms_status ); ?>" />
			<?php endif; ?>
			<?php CVLMS_Admin::course_select( $cvlms_course_id ); ?>
			<label class="screen-reader-text" for="cvlms-enroll-search"><?php esc_html_e( 'Search', 'cartvai-lms' ); ?></label>
			<input id="cvlms-enroll-search" type="search" name="s" value="<?php echo esc_attr( $cvlms_search ); ?>" class="cv-input cv:w-56!" placeholder="<?php esc_attr_e( 'Search student or course…', 'cartvai-lms' ); ?>" />
			<button type="submit" class="cv-btn cv-btn-secondary cv-btn-sm"><?php esc_html_e( 'Filter', 'cartvai-lms' ); ?></button>
		</form>
	</div>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<?php CVLMS_Admin::form_fields( 'enroll_status' ); ?>
		<div class="cv-table-wrapper cv:border-0! cv:rounded-none! cv:shadow-none!">
			<table class="cv-table">
				<thead>
					<tr>
						<th class="cv:w-8"><input type="checkbox" data-cvlms-check-all aria-label="<?php esc_attr_e( 'Select all', 'cartvai-lms' ); ?>" /></th>
						<th><?php esc_html_e( 'Student', 'cartvai-lms' ); ?></th>
						<th><?php esc_html_e( 'Course', 'cartvai-lms' ); ?></th>
						<th><?php esc_html_e( 'Status', 'cartvai-lms' ); ?></th>
						<th><?php esc_html_e( 'Order', 'cartvai-lms' ); ?></th>
						<th><?php esc_html_e( 'Date', 'cartvai-lms' ); ?></th>
						<th></th>
					</tr>
				</thead>
				<tbody>
				<?php if ( empty( $cvlms_res['rows'] ) ) : ?>
					<?php CVLMS_Admin::empty_row( __( 'No enrollments found.', 'cartvai-lms' ), 'dashicons-id-alt', 7 ); ?>
				<?php endif; ?>
				<?php foreach ( $cvlms_res['rows'] as $cvlms_row ) : ?>
					<?php $cvlms_order = (int) get_post_meta( (int) $cvlms_row->ID, '_cvlms_order_id', true ); ?>
					<tr>
						<td><input type="checkbox" name="ids[]" value="<?php echo esc_attr( (string) $cvlms_row->ID ); ?>" aria-label="<?php esc_attr_e( 'Select', 'cartvai-lms' ); ?>" /></td>
						<td><?php CVLMS_Admin::user_cell( (int) $cvlms_row->user_id, (string) $cvlms_row->display_name, (string) $cvlms_row->user_email, CVLMS_Admin::url( 'cvlms-students', array( 'student' => $cvlms_row->user_id ) ) ); ?></td>
						<td class="cv:text-sm cv:text-slate-800"><?php echo esc_html( (string) $cvlms_row->course_title ); ?></td>
						<td><?php echo wp_kses_post( CVLMS_Admin::badge( $cvlms_statuses[ $cvlms_row->post_status ] ?? $cvlms_row->post_status, 'cvlms-active' === $cvlms_row->post_status ? 'success' : ( 'cvlms-pending' === $cvlms_row->post_status ? 'warning' : 'neutral' ) ) ); ?></td>
						<td class="cv:text-xs cv:text-slate-600"><?php echo $cvlms_order ? esc_html( '#' . $cvlms_order ) : '<span class="cv:text-slate-400">' . esc_html__( 'Manual', 'cartvai-lms' ) . '</span>'; ?></td>
						<td class="cv:text-xs cv:text-slate-500"><?php echo esc_html( CVLMS_Helpers::date( (string) $cvlms_row->post_date, true ) ); ?></td>
						<td class="cv:text-right cv:whitespace-nowrap">
							<a class="cv-btn cv-btn-ghost cv-btn-xs cv:text-red-600!" data-cvlms-confirm="<?php esc_attr_e( 'Delete this enrollment permanently?', 'cartvai-lms' ); ?>" href="<?php echo esc_url( CVLMS_Admin::action_url( 'enroll_delete', array( 'id' => $cvlms_row->ID ) ) ); ?>"><?php esc_html_e( 'Delete', 'cartvai-lms' ); ?></a>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<div class="cv:flex cv:items-center cv:gap-2 cv:px-4 cv:py-3 cv:border-t cv:border-slate-100">
			<label class="screen-reader-text" for="cvlms-bulk-status"><?php esc_html_e( 'Change status to', 'cartvai-lms' ); ?></label>
			<select id="cvlms-bulk-status" name="status" class="cv-select cv:w-auto!">
				<?php foreach ( $cvlms_statuses as $cvlms_key => $cvlms_label ) : ?>
					<option value="<?php echo esc_attr( $cvlms_key ); ?>"><?php echo esc_html( sprintf( /* translators: %s: status */ __( 'Set to: %s', 'cartvai-lms' ), $cvlms_label ) ); ?></option>
				<?php endforeach; ?>
			</select>
			<button type="submit" class="cv-btn cv-btn-secondary cv-btn-sm"><?php esc_html_e( 'Apply to selected', 'cartvai-lms' ); ?></button>
		</div>
	</form>
	<?php CVLMS_Admin::pagination( $cvlms_res['total'] ); ?>
</div>
<?php
CVLMS_Admin::footer();
