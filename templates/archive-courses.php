<?php
/**
 * Courses Archive Template.
 *
 * @package CartVai_LMS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();
?>
<main class="cblms-container cblms-archive">
	<header class="cblms-archive-header">
		<h1><?php echo is_tax() ? esc_html( single_term_title( '', false ) ) : esc_html__( 'সকল কোর্সসমূহ', 'cartvai-lms' ); ?></h1>
		<p><?php esc_html_e( 'দক্ষতা অর্জন ও হালালভাবে ক্যারিয়ার গড়ার জন্য আমাদের প্রফেশনাল কোর্সগুলো বেছে নিন।', 'cartvai-lms' ); ?></p>
	</header>

	<?php if ( have_posts() ) : ?>
		<div class="cblms-grid cblms-grid-3">
			<?php
			while ( have_posts() ) :
				the_post();
				CBLMS_CartVai_Integration::render_course_card( get_post() );
			endwhile;
			?>
		</div>
		<div class="cblms-pagination">
			<?php the_posts_pagination(); ?>
		</div>
	<?php else : ?>
		<p class="cblms-empty"><?php esc_html_e( 'বর্তমানে কোনো কোর্স পাওয়া যায়নি।', 'cartvai-lms' ); ?></p>
	<?php endif; ?>
</main>
<?php
get_footer();
