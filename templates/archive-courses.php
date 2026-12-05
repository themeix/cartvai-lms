<?php
/**
 * Course catalog.
 *
 * Override: yourtheme/cartvai-lms/archive-courses.php
 *
 * @package CartVai_LMS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

CVLMS_Frontend::get_header();

$cvlms_terms  = get_terms(
	array(
		'taxonomy'   => 'cvlms_course_cat',
		'hide_empty' => true,
	)
);
$cvlms_search = isset( $_GET['course_search'] ) ? sanitize_text_field( wp_unslash( $_GET['course_search'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$cvlms_level  = isset( $_GET['level'] ) ? sanitize_key( wp_unslash( $_GET['level'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$cvlms_term   = is_tax() ? get_queried_object() : null;
$cvlms_base   = (string) get_post_type_archive_link( 'cvlms_course' );
?>
<div class="cvlms cvlms-archive">
	<header class="cvlms-archive-header">
		<div class="cvlms-container">
			<h1><?php echo $cvlms_term ? esc_html( $cvlms_term->name ) : esc_html__( 'Courses', 'cartvai-lms' ); ?></h1>
			<?php if ( $cvlms_term && $cvlms_term->description ) : ?>
				<p class="cvlms-muted"><?php echo esc_html( $cvlms_term->description ); ?></p>
			<?php else : ?>
				<p class="cvlms-muted"><?php esc_html_e( 'Learn new skills at your own pace.', 'cartvai-lms' ); ?></p>
			<?php endif; ?>

			<form class="cvlms-filter-bar" method="get" action="<?php echo esc_url( $cvlms_term ? (string) get_term_link( $cvlms_term ) : $cvlms_base ); ?>">
				<label class="screen-reader-text" for="cvlms-course-search"><?php esc_html_e( 'Search courses', 'cartvai-lms' ); ?></label>
				<input id="cvlms-course-search" type="search" name="course_search" value="<?php echo esc_attr( $cvlms_search ); ?>" placeholder="<?php esc_attr_e( 'Search courses…', 'cartvai-lms' ); ?>" />
				<label class="screen-reader-text" for="cvlms-course-level"><?php esc_html_e( 'Level', 'cartvai-lms' ); ?></label>
				<select id="cvlms-course-level" name="level">
					<option value=""><?php esc_html_e( 'Any level', 'cartvai-lms' ); ?></option>
					<?php foreach ( CVLMS_Frontend::levels() as $cvlms_key => $cvlms_label ) : ?>
						<option value="<?php echo esc_attr( $cvlms_key ); ?>" <?php selected( $cvlms_level, $cvlms_key ); ?>><?php echo esc_html( $cvlms_label ); ?></option>
					<?php endforeach; ?>
				</select>
				<button type="submit" class="cvlms-btn cvlms-btn-primary"><?php esc_html_e( 'Filter', 'cartvai-lms' ); ?></button>
			</form>

			<?php if ( ! is_wp_error( $cvlms_terms ) && ! empty( $cvlms_terms ) ) : ?>
				<nav class="cvlms-tab-pills" aria-label="<?php esc_attr_e( 'Categories', 'cartvai-lms' ); ?>">
					<a class="cvlms-pill<?php echo $cvlms_term ? '' : ' is-active'; ?>" href="<?php echo esc_url( $cvlms_base ); ?>"><?php esc_html_e( 'All', 'cartvai-lms' ); ?></a>
					<?php foreach ( $cvlms_terms as $cvlms_t ) : ?>
						<a class="cvlms-pill<?php echo ( $cvlms_term && (int) $cvlms_term->term_id === (int) $cvlms_t->term_id ) ? ' is-active' : ''; ?>" href="<?php echo esc_url( (string) get_term_link( $cvlms_t ) ); ?>"><?php echo esc_html( $cvlms_t->name ); ?> <span><?php echo esc_html( number_format_i18n( $cvlms_t->count ) ); ?></span></a>
					<?php endforeach; ?>
				</nav>
			<?php endif; ?>
		</div>
	</header>

	<div class="cvlms-container">
		<?php if ( have_posts() ) : ?>
			<div class="cvlms-grid cvlms-grid-3">
				<?php
				while ( have_posts() ) :
					the_post();
					CVLMS_Frontend::render_course_card( get_post() );
				endwhile;
				?>
			</div>
			<div class="cvlms-pagination">
				<?php
				the_posts_pagination(
					array(
						'prev_text' => '&larr;',
						'next_text' => '&rarr;',
					)
				);
				?>
			</div>
		<?php else : ?>
			<div class="cvlms-empty-box"><p><?php esc_html_e( 'No courses match your filters.', 'cartvai-lms' ); ?></p></div>
		<?php endif; ?>
	</div>
</div>
<?php
CVLMS_Frontend::get_footer();
