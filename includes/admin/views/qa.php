<?php
/**
 * Course Q&A inbox.
 *
 * @package CartVai_LMS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cvlms_scope     = CVLMS_Permissions::managed_course_ids();
$cvlms_status    = sanitize_key( CVLMS_Admin::get_arg( 'status' ) ) ?: 'all';
$cvlms_course_id = absint( CVLMS_Admin::get_arg( 'course_id' ) );
$cvlms_res       = CVLMS_Engagement::query_qa(
	array(
		'course_ids' => $cvlms_scope,
		'course_id'  => $cvlms_course_id,
		'status'     => $cvlms_status,
		'per_page'   => 10,
		'paged'      => CVLMS_Admin::paged(),
	)
);

CVLMS_Admin::header( __( 'Q&A', 'cartvai-lms' ), __( 'Answer questions students ask inside lessons.', 'cartvai-lms' ), 'dashicons-format-chat' );

if ( ! CVLMS_Settings::get( 'qa_enabled' ) ) {
	echo '<div class="cv:flex cv:items-center cv:gap-2.5 cv:px-3.5 cv:py-2.5 cv:rounded-lg cv:border cv:bg-amber-50 cv:border-amber-200/80 cv:text-amber-900 cv:text-xs"><span class="dashicons dashicons-info cv:text-sm"></span>' . esc_html__( 'Q&A is turned off in Settings, so students cannot ask new questions.', 'cartvai-lms' ) . '</div>';
}
?>
<div class="cv:flex cv:flex-wrap cv:items-center cv:justify-between cv:gap-3">
	<div class="cv:inline-flex cv:p-0.5 cv:bg-slate-100 cv:rounded-lg">
		<?php
		foreach ( array(
			'all'        => __( 'All', 'cartvai-lms' ),
			'unanswered' => __( 'Unanswered', 'cartvai-lms' ),
			'open'       => __( 'Open', 'cartvai-lms' ),
			'resolved'   => __( 'Resolved', 'cartvai-lms' ),
		) as $cvlms_key => $cvlms_label ) :
			$cvlms_on = $cvlms_status === $cvlms_key;
			?>
			<a href="<?php echo esc_url( CVLMS_Admin::url( 'cvlms-qa', array_filter( array( 'status' => $cvlms_key, 'course_id' => $cvlms_course_id ) ) ) ); ?>" class="cv:px-3 cv:py-1.5 cv:text-xs cv:rounded-md <?php echo $cvlms_on ? 'cv:bg-white cv:text-cartvai-primary! cv:font-semibold cv:shadow-xs' : 'cv:text-slate-600 cv:font-medium cv:hover:text-slate-900'; ?>"><?php echo esc_html( $cvlms_label ); ?></a>
		<?php endforeach; ?>
	</div>
	<form method="get" class="cv:flex cv:items-center cv:gap-2">
		<input type="hidden" name="page" value="cvlms-qa" />
		<input type="hidden" name="status" value="<?php echo esc_attr( $cvlms_status ); ?>" />
		<?php CVLMS_Admin::course_select( $cvlms_course_id ); ?>
		<button type="submit" class="cv-btn cv-btn-secondary cv-btn-sm"><?php esc_html_e( 'Filter', 'cartvai-lms' ); ?></button>
	</form>
</div>

<?php if ( empty( $cvlms_res['rows'] ) ) : ?>
	<div class="cv-card cv:py-14 cv:flex cv:flex-col cv:items-center cv:gap-2">
		<span class="cv:w-12 cv:h-12 cv:rounded-full cv:bg-slate-100 cv:text-slate-400 cv:flex cv:items-center cv:justify-center"><span class="dashicons dashicons-format-chat"></span></span>
		<p class="cv:text-sm cv:text-slate-500 cv:m-0"><?php esc_html_e( 'No questions here. Nice work!', 'cartvai-lms' ); ?></p>
	</div>
<?php endif; ?>

<?php foreach ( $cvlms_res['rows'] as $cvlms_q ) : ?>
	<div class="cv-card">
		<div class="cv:flex cv:items-start cv:gap-3 cv:px-5 cv:py-4">
			<?php echo get_avatar( (int) $cvlms_q->user_id, 36, '', '', array( 'class' => 'cv:rounded-full cv:shrink-0' ) ); ?>
			<div class="cv:flex-1 cv:min-w-0">
				<div class="cv:flex cv:flex-wrap cv:items-center cv:gap-x-2 cv:gap-y-1">
					<a class="cv:text-sm cv:font-semibold cv:text-slate-900" href="<?php echo esc_url( CVLMS_Admin::url( 'cvlms-students', array( 'student' => $cvlms_q->user_id ) ) ); ?>"><?php echo esc_html( (string) ( $cvlms_q->display_name ?: CVLMS_Helpers::user_name( (int) $cvlms_q->user_id ) ) ); ?></a>
					<span class="cv:text-xs cv:text-slate-400">·</span>
					<span class="cv:text-xs cv:text-slate-500"><?php echo esc_html( (string) $cvlms_q->course_title ); ?><?php echo $cvlms_q->lesson_title ? ' › ' . esc_html( (string) $cvlms_q->lesson_title ) : ''; ?></span>
					<span class="cv:text-xs cv:text-slate-400">· <?php echo esc_html( CVLMS_Helpers::date( (string) $cvlms_q->created_at, true ) ); ?></span>
				</div>
				<?php if ( $cvlms_q->title ) : ?>
					<p class="cv:text-sm cv:font-semibold cv:text-slate-900 cv:mt-1.5 cv:m-0"><?php echo esc_html( (string) $cvlms_q->title ); ?></p>
				<?php endif; ?>
				<div class="cv:text-sm cv:text-slate-700 cv:mt-1 cv:leading-relaxed"><?php echo wp_kses_post( wpautop( esc_html( (string) $cvlms_q->content ) ) ); ?></div>
			</div>
			<div class="cv:flex cv:items-center cv:gap-1.5 cv:shrink-0">
				<?php echo wp_kses_post( CVLMS_Admin::badge( 'resolved' === $cvlms_q->status ? __( 'Resolved', 'cartvai-lms' ) : ( empty( $cvlms_q->replies ) ? __( 'Unanswered', 'cartvai-lms' ) : __( 'Open', 'cartvai-lms' ) ), 'resolved' === $cvlms_q->status ? 'success' : ( empty( $cvlms_q->replies ) ? 'warning' : 'info' ) ) ); ?>
			</div>
		</div>

		<?php if ( ! empty( $cvlms_q->replies ) ) : ?>
			<div class="cv:px-5 cv:pb-2 cv:space-y-2 cv:ml-12">
				<?php foreach ( $cvlms_q->replies as $cvlms_r ) : ?>
					<div class="cv:rounded-lg cv:px-3.5 cv:py-2.5 <?php echo CVLMS_Permissions::can_manage_course( (int) $cvlms_q->course_id, (int) $cvlms_r->user_id ) ? 'cv:bg-blue-50/70' : 'cv:bg-slate-50'; ?>">
						<div class="cv:flex cv:items-center cv:justify-between cv:gap-2">
							<span class="cv:text-xs cv:font-semibold cv:text-slate-900"><?php echo esc_html( (string) ( $cvlms_r->display_name ?: CVLMS_Helpers::user_name( (int) $cvlms_r->user_id ) ) ); ?> <span class="cv:font-normal cv:text-slate-400">· <?php echo esc_html( CVLMS_Helpers::date( (string) $cvlms_r->created_at, true ) ); ?></span></span>
							<a class="cv:text-[11px] cv:text-red-600!" data-cvlms-confirm="<?php esc_attr_e( 'Delete this reply?', 'cartvai-lms' ); ?>" href="<?php echo esc_url( CVLMS_Admin::action_url( 'qa_delete', array( 'id' => $cvlms_r->id ) ) ); ?>"><?php esc_html_e( 'Delete', 'cartvai-lms' ); ?></a>
						</div>
						<div class="cv:text-sm cv:text-slate-700 cv:mt-1"><?php echo wp_kses_post( wpautop( esc_html( (string) $cvlms_r->content ) ) ); ?></div>
					</div>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cv:px-5 cv:py-3 cv:border-t cv:border-slate-100 cv:bg-slate-50/50 cv:space-y-2">
			<?php CVLMS_Admin::form_fields( 'qa_reply' ); ?>
			<input type="hidden" name="parent_id" value="<?php echo esc_attr( (string) $cvlms_q->id ); ?>" />
			<label class="screen-reader-text" for="cvlms-reply-<?php echo esc_attr( (string) $cvlms_q->id ); ?>"><?php esc_html_e( 'Reply', 'cartvai-lms' ); ?></label>
			<textarea id="cvlms-reply-<?php echo esc_attr( (string) $cvlms_q->id ); ?>" name="content" rows="2" class="cv-textarea" required placeholder="<?php esc_attr_e( 'Write your answer…', 'cartvai-lms' ); ?>"></textarea>
			<div class="cv:flex cv:flex-wrap cv:items-center cv:justify-between cv:gap-2">
				<label class="cv:inline-flex cv:items-center cv:gap-2 cv:text-xs cv:text-slate-600">
					<input type="checkbox" name="resolve" value="1" checked /> <?php esc_html_e( 'Mark as resolved', 'cartvai-lms' ); ?>
				</label>
				<div class="cv:flex cv:gap-2">
					<a class="cv-btn cv-btn-ghost cv-btn-sm" href="<?php echo esc_url( CVLMS_Admin::action_url( 'qa_toggle', array( 'id' => $cvlms_q->id ) ) ); ?>"><?php echo 'resolved' === $cvlms_q->status ? esc_html__( 'Reopen', 'cartvai-lms' ) : esc_html__( 'Resolve', 'cartvai-lms' ); ?></a>
					<a class="cv-btn cv-btn-ghost cv-btn-sm cv:text-red-600!" data-cvlms-confirm="<?php esc_attr_e( 'Delete this question and all replies?', 'cartvai-lms' ); ?>" href="<?php echo esc_url( CVLMS_Admin::action_url( 'qa_delete', array( 'id' => $cvlms_q->id ) ) ); ?>"><?php esc_html_e( 'Delete', 'cartvai-lms' ); ?></a>
					<button type="submit" class="cv-btn cv-btn-primary cv-btn-sm"><?php esc_html_e( 'Reply', 'cartvai-lms' ); ?></button>
				</div>
			</div>
		</form>
	</div>
<?php endforeach; ?>

<?php if ( $cvlms_res['total'] > 10 ) : ?>
	<div class="cv-card"><?php CVLMS_Admin::pagination( $cvlms_res['total'], 10 ); ?></div>
<?php endif; ?>
<?php
CVLMS_Admin::footer();
