<?php
/**
 * Course card.
 *
 * Override: yourtheme/cartvai-lms/partials/course-card.php
 * Variables: $course (WP_Post).
 *
 * @package CartVai_LMS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cvlms_cid      = (int) $course->ID;
$cvlms_thumb    = get_the_post_thumbnail_url( $cvlms_cid, 'medium_large' );
$cvlms_stats    = CVLMS_Helpers::get_course_stats( $cvlms_cid );
$cvlms_pricing  = CVLMS_Helpers::get_course_pricing( $cvlms_cid );
$cvlms_rating   = CVLMS_Helpers::get_course_rating( $cvlms_cid );
$cvlms_enrolled = is_user_logged_in() && CVLMS_Enrollment::is_enrolled( $cvlms_cid );
$cvlms_level    = CVLMS_Frontend::level_label( $cvlms_cid );
$cvlms_link     = get_permalink( $cvlms_cid );
?>
<article class="cvlms-card">
	<a href="<?php echo esc_url( $cvlms_link ); ?>" class="cvlms-card-thumb" tabindex="-1" aria-hidden="true">
		<?php if ( $cvlms_thumb ) : ?>
			<img src="<?php echo esc_url( $cvlms_thumb ); ?>" alt="" loading="lazy" decoding="async" />
		<?php else : ?>
			<span class="cvlms-card-placeholder"><?php echo esc_html( mb_substr( get_the_title( $cvlms_cid ), 0, 1 ) ); ?></span>
		<?php endif; ?>
		<?php if ( $cvlms_enrolled ) : ?>
			<span class="cvlms-badge cvlms-badge-success"><?php esc_html_e( 'Enrolled', 'cartvai-lms' ); ?></span>
		<?php elseif ( $cvlms_level ) : ?>
			<span class="cvlms-badge cvlms-badge-neutral"><?php echo esc_html( $cvlms_level ); ?></span>
		<?php endif; ?>
	</a>
	<div class="cvlms-card-body">
		<?php if ( $cvlms_rating['count'] > 0 ) : ?>
			<div class="cvlms-rating"><?php CVLMS_Frontend::the_icon( 'star', 14 ); ?> <?php echo esc_html( number_format_i18n( $cvlms_rating['average'], 1 ) ); ?> <span>(<?php echo esc_html( number_format_i18n( $cvlms_rating['count'] ) ); ?>)</span></div>
		<?php endif; ?>
		<h3 class="cvlms-card-title"><a href="<?php echo esc_url( $cvlms_link ); ?>"><?php echo esc_html( get_the_title( $cvlms_cid ) ); ?></a></h3>
		<div class="cvlms-card-meta">
			<span><?php CVLMS_Frontend::the_icon( 'play', 13 ); ?>
			<?php
			/* translators: %d: number of lessons. */
			echo esc_html( sprintf( _n( '%d lesson', '%d lessons', $cvlms_stats['lessons'], 'cartvai-lms' ), $cvlms_stats['lessons'] ) );
			?>
			</span>
			<?php if ( $cvlms_stats['duration'] ) : ?>
				<span><?php CVLMS_Frontend::the_icon( 'clock', 13 ); ?> <?php echo esc_html( $cvlms_stats['duration'] ); ?></span>
			<?php endif; ?>
		</div>
		<div class="cvlms-card-author"><?php echo get_avatar( (int) $course->post_author, 22 ); ?> <?php echo esc_html( CVLMS_Helpers::user_name( (int) $course->post_author ) ); ?></div>
		<div class="cvlms-card-footer">
			<div class="cvlms-card-price"><?php echo wp_kses_post( $cvlms_pricing['price_html'] ); ?></div>
			<?php if ( $cvlms_enrolled ) : ?>
				<a href="<?php echo esc_url( CVLMS_Progress::get_resume_url( $cvlms_cid ) ); ?>" class="cvlms-btn cvlms-btn-primary cvlms-btn-sm"><?php esc_html_e( 'Continue', 'cartvai-lms' ); ?></a>
			<?php else : ?>
				<a href="<?php echo esc_url( $cvlms_link ); ?>" class="cvlms-btn cvlms-btn-outline cvlms-btn-sm"><?php esc_html_e( 'Details', 'cartvai-lms' ); ?></a>
			<?php endif; ?>
		</div>
	</div>
</article>
