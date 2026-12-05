<?php
/**
 * Locked content notice.
 *
 * Variables: $course_id (int), $item_id (int).
 *
 * @package CartVai_LMS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cvlms_uid      = get_current_user_id();
$cvlms_enrolled = $cvlms_uid && CVLMS_Enrollment::is_enrolled( $course_id, $cvlms_uid );
$cvlms_lock     = $cvlms_enrolled ? CVLMS_Progress::get_item_lock( $item_id, $cvlms_uid ) : null;
?>
<div class="cvlms-locked">
	<span class="cvlms-locked__icon"><?php CVLMS_Frontend::the_icon( 'lock', 30 ); ?></span>
	<?php if ( $cvlms_lock ) : ?>
		<h2><?php esc_html_e( 'This content is not available yet', 'cartvai-lms' ); ?></h2>
		<p><?php echo esc_html( CVLMS_Progress::lock_message( $cvlms_lock ) ); ?></p>
		<?php if ( ! empty( $cvlms_lock['prev_id'] ) ) : ?>
			<div class="cvlms-locked__actions">
				<a class="cvlms-btn cvlms-btn-primary" href="<?php echo esc_url( get_permalink( (int) $cvlms_lock['prev_id'] ) ); ?>"><?php esc_html_e( 'Go to previous lesson', 'cartvai-lms' ); ?></a>
			</div>
		<?php endif; ?>
	<?php else : ?>
		<h2><?php esc_html_e( 'Enroll to unlock this lesson', 'cartvai-lms' ); ?></h2>
		<p>
			<?php
			echo is_user_logged_in()
				? esc_html__( 'Join the course to get full access to every lesson and quiz.', 'cartvai-lms' )
				: esc_html__( 'Already enrolled? Log in to continue learning.', 'cartvai-lms' );
			?>
		</p>
		<div class="cvlms-locked__actions">
			<?php if ( ! is_user_logged_in() ) : ?>
				<a href="<?php echo esc_url( CVLMS_Enrollment::get_login_url( (string) get_permalink( $item_id ) ) ); ?>" class="cvlms-btn cvlms-btn-outline"><?php esc_html_e( 'Log in', 'cartvai-lms' ); ?></a>
			<?php endif; ?>
			<a href="<?php echo esc_url( get_permalink( $course_id ) ); ?>" class="cvlms-btn cvlms-btn-primary"><?php esc_html_e( 'View course', 'cartvai-lms' ); ?></a>
		</div>
	<?php endif; ?>
</div>
