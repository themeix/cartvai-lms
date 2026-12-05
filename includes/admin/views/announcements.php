<?php
/**
 * Course announcements.
 *
 * @package CartVai_LMS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cvlms_scope     = CVLMS_Permissions::managed_course_ids();
$cvlms_course_id = absint( CVLMS_Admin::get_arg( 'course_id' ) );
$cvlms_res       = CVLMS_Announcements::query(
	array(
		'course_ids' => $cvlms_scope,
		'course_id'  => $cvlms_course_id,
		'per_page'   => CVLMS_Admin::PER_PAGE,
		'paged'      => CVLMS_Admin::paged(),
	)
);

CVLMS_Admin::header( __( 'Announcements', 'cartvai-lms' ), __( 'Post updates to everyone enrolled in a course.', 'cartvai-lms' ), 'dashicons-megaphone' );
?>
<div class="cv:grid cv:grid-cols-1 cv:xl:grid-cols-5 cv:gap-4 cv:items-start">
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cv-card cv:xl:col-span-2">
		<?php CVLMS_Admin::form_fields( 'announce_create' ); ?>
		<div class="cartvai-card__header"><h2 class="cv:text-sm cv:font-semibold cv:text-slate-900 cv:m-0"><?php esc_html_e( 'New announcement', 'cartvai-lms' ); ?></h2></div>
		<div class="cartvai-card__body cv:space-y-4">
			<div class="cv-form-group cv:m-0!">
				<label class="cv-label" for="cvlms-course_id"><?php esc_html_e( 'Course', 'cartvai-lms' ); ?></label>
				<?php CVLMS_Admin::course_select( $cvlms_course_id, 'course_id', false ); ?>
			</div>
			<div class="cv-form-group cv:m-0!">
				<label class="cv-label" for="cvlms-ann-title"><?php esc_html_e( 'Title', 'cartvai-lms' ); ?></label>
				<input id="cvlms-ann-title" type="text" name="title" class="cv-input" required maxlength="200" />
			</div>
			<div class="cv-form-group cv:m-0!">
				<label class="cv-label" for="cvlms-ann-content"><?php esc_html_e( 'Message', 'cartvai-lms' ); ?></label>
				<textarea id="cvlms-ann-content" name="content" rows="7" class="cv-textarea" required></textarea>
				<p class="cv-form-help"><?php esc_html_e( 'Basic HTML such as links and bold text is allowed.', 'cartvai-lms' ); ?></p>
			</div>
			<label class="cv:flex cv:items-center cv:gap-3">
				<label class="cv-toggle"><input type="checkbox" name="send_email" value="1" <?php checked( (bool) CVLMS_Settings::get( 'email_announcement' ) ); ?> <?php disabled( ! CVLMS_Settings::get( 'email_announcement' ) ); ?> /><span class="cv-toggle-slider"></span></label>
				<span class="cv:text-xs cv:text-slate-700"><?php esc_html_e( 'Also email enrolled students', 'cartvai-lms' ); ?></span>
			</label>
			<button type="submit" class="cv-btn cv-btn-primary cv:w-full"><span class="dashicons dashicons-megaphone cv:text-sm"></span><?php esc_html_e( 'Publish announcement', 'cartvai-lms' ); ?></button>
		</div>
	</form>

	<div class="cv-card cv:xl:col-span-3">
		<div class="cartvai-card__header">
			<h2 class="cv:text-sm cv:font-semibold cv:text-slate-900 cv:m-0"><?php esc_html_e( 'Published', 'cartvai-lms' ); ?></h2>
			<form method="get" class="cv:flex cv:items-center cv:gap-2">
				<input type="hidden" name="page" value="cvlms-announcements" />
				<?php CVLMS_Admin::course_select( $cvlms_course_id, 'course_id' ); ?>
				<button type="submit" class="cv-btn cv-btn-secondary cv-btn-sm"><?php esc_html_e( 'Filter', 'cartvai-lms' ); ?></button>
			</form>
		</div>
		<div class="cv:divide-y cv:divide-slate-100">
			<?php if ( empty( $cvlms_res['rows'] ) ) : ?>
				<p class="cv:px-5 cv:py-10 cv:text-center cv:text-sm cv:text-slate-500 cv:m-0"><?php esc_html_e( 'No announcements yet.', 'cartvai-lms' ); ?></p>
			<?php endif; ?>
			<?php foreach ( $cvlms_res['rows'] as $cvlms_a ) : ?>
				<div class="cv:px-5 cv:py-4">
					<div class="cv:flex cv:items-start cv:justify-between cv:gap-3">
						<div class="cv:min-w-0">
							<p class="cv:text-sm cv:font-semibold cv:text-slate-900 cv:m-0"><?php echo esc_html( (string) $cvlms_a->title ); ?></p>
							<p class="cv:text-xs cv:text-slate-500 cv:m-0 cv:mt-0.5">
								<?php echo esc_html( (string) $cvlms_a->course_title ); ?> · <?php echo esc_html( CVLMS_Helpers::date( (string) $cvlms_a->created_at, true ) ); ?> · <?php echo esc_html( (string) $cvlms_a->display_name ); ?>
							</p>
						</div>
						<div class="cv:flex cv:items-center cv:gap-2 cv:shrink-0">
							<?php if ( (int) $cvlms_a->emailed > 0 ) : ?>
								<?php echo wp_kses_post( CVLMS_Admin::badge( sprintf( /* translators: %s: number of emails */ __( '%s emailed', 'cartvai-lms' ), number_format_i18n( (int) $cvlms_a->emailed ) ), 'info' ) ); ?>
							<?php endif; ?>
							<a class="cv-btn cv-btn-ghost cv-btn-xs cv:text-red-600!" data-cvlms-confirm="<?php esc_attr_e( 'Delete this announcement?', 'cartvai-lms' ); ?>" href="<?php echo esc_url( CVLMS_Admin::action_url( 'announce_delete', array( 'id' => $cvlms_a->id ) ) ); ?>"><?php esc_html_e( 'Delete', 'cartvai-lms' ); ?></a>
						</div>
					</div>
					<div class="cv:text-sm cv:text-slate-700 cv:mt-2 cv:leading-relaxed"><?php echo wp_kses_post( wpautop( (string) $cvlms_a->content ) ); ?></div>
				</div>
			<?php endforeach; ?>
		</div>
		<?php CVLMS_Admin::pagination( $cvlms_res['total'] ); ?>
	</div>
</div>
<?php
CVLMS_Admin::footer();
