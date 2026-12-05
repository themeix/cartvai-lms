<?php
/**
 * Issued certificates.
 *
 * @package CartVai_LMS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cvlms_course_id = absint( CVLMS_Admin::get_arg( 'course_id' ) );
$cvlms_search    = CVLMS_Admin::get_arg( 's' );
$cvlms_res       = CVLMS_Certificates::query(
	array(
		'course_id' => $cvlms_course_id,
		'search'    => $cvlms_search,
		'per_page'  => CVLMS_Admin::PER_PAGE,
		'paged'     => CVLMS_Admin::paged(),
	)
);

CVLMS_Admin::header(
	__( 'Certificates', 'cartvai-lms' ),
	__( 'Certificates earned by students. Each one has a public verification ID.', 'cartvai-lms' ),
	'dashicons-awards',
	array(
		array(
			'label' => __( 'Design settings', 'cartvai-lms' ),
			'url'   => CVLMS_Admin::url( 'cvlms-settings', array( 'tab' => 'certificates' ) ),
			'icon'  => 'dashicons-admin-appearance',
		),
	)
);

if ( ! CVLMS_Settings::get( 'cert_enabled' ) ) {
	echo '<div class="cv:flex cv:items-center cv:gap-2.5 cv:px-3.5 cv:py-2.5 cv:rounded-lg cv:border cv:bg-amber-50 cv:border-amber-200/80 cv:text-amber-900 cv:text-xs"><span class="dashicons dashicons-info cv:text-sm"></span>' . esc_html__( 'Certificates are disabled in Settings. Existing certificates stay valid.', 'cartvai-lms' ) . '</div>';
}
?>
<div class="cv-card">
	<form method="get" class="cv:flex cv:flex-wrap cv:items-center cv:gap-2 cv:px-4 cv:py-3 cv:border-b cv:border-slate-100">
		<input type="hidden" name="page" value="cvlms-certificates" />
		<?php CVLMS_Admin::course_select( $cvlms_course_id ); ?>
		<label class="screen-reader-text" for="cvlms-cert-search"><?php esc_html_e( 'Search', 'cartvai-lms' ); ?></label>
		<input id="cvlms-cert-search" type="search" name="s" value="<?php echo esc_attr( $cvlms_search ); ?>" class="cv-input cv:w-60!" placeholder="<?php esc_attr_e( 'ID, student or course…', 'cartvai-lms' ); ?>" />
		<button type="submit" class="cv-btn cv-btn-secondary cv-btn-sm"><?php esc_html_e( 'Filter', 'cartvai-lms' ); ?></button>
	</form>
	<div class="cv-table-wrapper cv:border-0! cv:rounded-none! cv:shadow-none!">
		<table class="cv-table">
			<thead><tr><th><?php esc_html_e( 'Student', 'cartvai-lms' ); ?></th><th><?php esc_html_e( 'Course', 'cartvai-lms' ); ?></th><th><?php esc_html_e( 'Verification ID', 'cartvai-lms' ); ?></th><th><?php esc_html_e( 'Issued', 'cartvai-lms' ); ?></th><th></th></tr></thead>
			<tbody>
			<?php if ( empty( $cvlms_res['rows'] ) ) : ?>
				<?php CVLMS_Admin::empty_row( __( 'No certificates issued yet.', 'cartvai-lms' ), 'dashicons-awards', 5 ); ?>
			<?php endif; ?>
			<?php foreach ( $cvlms_res['rows'] as $cvlms_c ) : ?>
				<tr>
					<td><?php CVLMS_Admin::user_cell( (int) $cvlms_c->user_id, (string) $cvlms_c->display_name, (string) $cvlms_c->user_email, CVLMS_Admin::url( 'cvlms-students', array( 'student' => $cvlms_c->user_id ) ) ); ?></td>
					<td class="cv:text-sm cv:text-slate-700"><?php echo esc_html( (string) $cvlms_c->course_title ); ?></td>
					<td><code class="cv:text-xs cv:bg-slate-100 cv:px-2 cv:py-1 cv:rounded"><?php echo esc_html( (string) $cvlms_c->cert_code ); ?></code></td>
					<td class="cv:text-xs cv:text-slate-500"><?php echo esc_html( CVLMS_Helpers::date( (string) $cvlms_c->issued_at ) ); ?></td>
					<td class="cv:text-right cv:whitespace-nowrap">
						<a class="cv-btn cv-btn-secondary cv-btn-xs" target="_blank" rel="noopener" href="<?php echo esc_url( CVLMS_Certificates::view_url( (string) $cvlms_c->cert_code ) ); ?>"><?php esc_html_e( 'View', 'cartvai-lms' ); ?></a>
						<a class="cv-btn cv-btn-ghost cv-btn-xs cv:text-red-600!" data-cvlms-confirm="<?php esc_attr_e( 'Revoke this certificate? The verification ID will stop working.', 'cartvai-lms' ); ?>" href="<?php echo esc_url( CVLMS_Admin::action_url( 'cert_revoke', array( 'id' => $cvlms_c->id ) ) ); ?>"><?php esc_html_e( 'Revoke', 'cartvai-lms' ); ?></a>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<?php CVLMS_Admin::pagination( $cvlms_res['total'] ); ?>
</div>
<?php
CVLMS_Admin::footer();
