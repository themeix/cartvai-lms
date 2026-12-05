<?php
/**
 * Course reviews moderation.
 *
 * @package CartVai_LMS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cvlms_scope     = CVLMS_Permissions::managed_course_ids();
$cvlms_status    = sanitize_key( CVLMS_Admin::get_arg( 'status' ) ) ?: 'all';
$cvlms_course_id = absint( CVLMS_Admin::get_arg( 'course_id' ) );
$cvlms_rating    = absint( CVLMS_Admin::get_arg( 'rating' ) );
$cvlms_search    = CVLMS_Admin::get_arg( 's' );
$cvlms_res       = CVLMS_Engagement::query_reviews(
	array(
		'course_ids' => $cvlms_scope,
		'course_id'  => $cvlms_course_id,
		'status'     => $cvlms_status,
		'rating'     => $cvlms_rating,
		'search'     => $cvlms_search,
		'per_page'   => CVLMS_Admin::PER_PAGE,
		'paged'      => CVLMS_Admin::paged(),
	)
);

CVLMS_Admin::header( __( 'Reviews', 'cartvai-lms' ), __( 'Approve, hide or remove course reviews.', 'cartvai-lms' ), 'dashicons-star-filled' );
?>
<div class="cv-card">
	<div class="cv:flex cv:flex-wrap cv:items-center cv:justify-between cv:gap-3 cv:px-4 cv:py-3 cv:border-b cv:border-slate-100">
		<div class="cv:inline-flex cv:p-0.5 cv:bg-slate-100 cv:rounded-lg">
			<?php
			foreach ( array(
				'all'      => __( 'All', 'cartvai-lms' ),
				'approved' => __( 'Approved', 'cartvai-lms' ),
				'pending'  => __( 'Pending', 'cartvai-lms' ),
			) as $cvlms_key => $cvlms_label ) :
				$cvlms_on = $cvlms_status === $cvlms_key;
				?>
				<a href="<?php echo esc_url( CVLMS_Admin::url( 'cvlms-reviews', array_filter( array( 'status' => $cvlms_key, 'course_id' => $cvlms_course_id ) ) ) ); ?>" class="cv:px-3 cv:py-1.5 cv:text-xs cv:rounded-md <?php echo $cvlms_on ? 'cv:bg-white cv:text-cartvai-primary! cv:font-semibold cv:shadow-xs' : 'cv:text-slate-600 cv:font-medium cv:hover:text-slate-900'; ?>"><?php echo esc_html( $cvlms_label ); ?></a>
			<?php endforeach; ?>
		</div>
		<form method="get" class="cv:flex cv:flex-wrap cv:items-center cv:gap-2">
			<input type="hidden" name="page" value="cvlms-reviews" />
			<input type="hidden" name="status" value="<?php echo esc_attr( $cvlms_status ); ?>" />
			<?php CVLMS_Admin::course_select( $cvlms_course_id ); ?>
			<label class="screen-reader-text" for="cvlms-rev-rating"><?php esc_html_e( 'Rating', 'cartvai-lms' ); ?></label>
			<select id="cvlms-rev-rating" name="rating" class="cv-select cv:w-auto!">
				<option value="0"><?php esc_html_e( 'Any rating', 'cartvai-lms' ); ?></option>
				<?php for ( $cvlms_i = 5; $cvlms_i >= 1; $cvlms_i-- ) : ?>
					<option value="<?php echo esc_attr( (string) $cvlms_i ); ?>" <?php selected( $cvlms_rating, $cvlms_i ); ?>><?php echo esc_html( str_repeat( '★', $cvlms_i ) ); ?></option>
				<?php endfor; ?>
			</select>
			<label class="screen-reader-text" for="cvlms-rev-search"><?php esc_html_e( 'Search', 'cartvai-lms' ); ?></label>
			<input id="cvlms-rev-search" type="search" name="s" value="<?php echo esc_attr( $cvlms_search ); ?>" class="cv-input cv:w-48!" placeholder="<?php esc_attr_e( 'Search…', 'cartvai-lms' ); ?>" />
			<button type="submit" class="cv-btn cv-btn-secondary cv-btn-sm"><?php esc_html_e( 'Filter', 'cartvai-lms' ); ?></button>
		</form>
	</div>
	<div class="cv-table-wrapper cv:border-0! cv:rounded-none! cv:shadow-none!">
		<table class="cv-table">
			<thead><tr><th><?php esc_html_e( 'Student', 'cartvai-lms' ); ?></th><th><?php esc_html_e( 'Review', 'cartvai-lms' ); ?></th><th><?php esc_html_e( 'Course', 'cartvai-lms' ); ?></th><th><?php esc_html_e( 'Status', 'cartvai-lms' ); ?></th><th></th></tr></thead>
			<tbody>
			<?php if ( empty( $cvlms_res['rows'] ) ) : ?>
				<?php CVLMS_Admin::empty_row( __( 'No reviews found.', 'cartvai-lms' ), 'dashicons-star-empty', 5 ); ?>
			<?php endif; ?>
			<?php foreach ( $cvlms_res['rows'] as $cvlms_r ) : ?>
				<?php $cvlms_ok = '1' === (string) $cvlms_r->comment_approved; ?>
				<tr>
					<td class="cv:align-top!"><?php CVLMS_Admin::user_cell( (int) $cvlms_r->user_id, (string) $cvlms_r->comment_author, (string) $cvlms_r->comment_author_email ); ?></td>
					<td class="cv:max-w-md">
						<div class="cv:text-amber-500 cv:text-sm cv:tracking-wider"><?php echo esc_html( CVLMS_Helpers::stars( (int) $cvlms_r->rating ) ); ?></div>
						<p class="cv:text-sm cv:text-slate-700 cv:m-0 cv:mt-1"><?php echo esc_html( wp_trim_words( (string) $cvlms_r->comment_content, 40 ) ); ?></p>
						<span class="cv:text-[11px] cv:text-slate-400"><?php echo esc_html( CVLMS_Helpers::date( (string) $cvlms_r->comment_date ) ); ?></span>
					</td>
					<td class="cv:text-sm cv:text-slate-700"><?php echo esc_html( (string) $cvlms_r->course_title ); ?></td>
					<td><?php echo wp_kses_post( CVLMS_Admin::badge( $cvlms_ok ? __( 'Approved', 'cartvai-lms' ) : __( 'Pending', 'cartvai-lms' ), $cvlms_ok ? 'success' : 'warning' ) ); ?></td>
					<td class="cv:text-right cv:whitespace-nowrap">
						<a class="cv-btn cv-btn-secondary cv-btn-xs" href="<?php echo esc_url( CVLMS_Admin::action_url( 'review_moderate', array( 'id' => $cvlms_r->comment_ID, 'op' => $cvlms_ok ? 'unapprove' : 'approve' ) ) ); ?>"><?php echo $cvlms_ok ? esc_html__( 'Unapprove', 'cartvai-lms' ) : esc_html__( 'Approve', 'cartvai-lms' ); ?></a>
						<a class="cv-btn cv-btn-ghost cv-btn-xs cv:text-red-600!" data-cvlms-confirm="<?php esc_attr_e( 'Delete this review permanently?', 'cartvai-lms' ); ?>" href="<?php echo esc_url( CVLMS_Admin::action_url( 'review_moderate', array( 'id' => $cvlms_r->comment_ID, 'op' => 'delete' ) ) ); ?>"><?php esc_html_e( 'Delete', 'cartvai-lms' ); ?></a>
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
