<?php
/**
 * Curriculum sidebar for the learning workspace.
 *
 * Override: yourtheme/cartvai-lms/partials/curriculum-sidebar.php
 * Variables: $course_id (int), $current_id (int).
 *
 * @package CartVai_LMS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cvlms_uid        = get_current_user_id();
$cvlms_enrolled   = $cvlms_uid && CVLMS_Enrollment::is_enrolled( $course_id, $cvlms_uid );
$cvlms_curriculum = CVLMS_Helpers::get_course_curriculum( $course_id );
$cvlms_done_ids   = $cvlms_enrolled ? CVLMS_Progress::get_completed_ids( $course_id, $cvlms_uid ) : array();
$cvlms_progress   = $cvlms_enrolled ? CVLMS_Progress::get_course_progress( $course_id, $cvlms_uid ) : null;
?>
<aside class="cvlms-sidebar" id="cvlms-sidebar" aria-label="<?php esc_attr_e( 'Course content', 'cartvai-lms' ); ?>">
	<div class="cvlms-sidebar-head">
		<a href="<?php echo esc_url( get_permalink( $course_id ) ); ?>" class="cvlms-back-course">
			<?php CVLMS_Frontend::the_icon( 'left', 16 ); ?>
			<span><?php echo esc_html( get_the_title( $course_id ) ); ?></span>
		</a>
		<button type="button" class="cvlms-sidebar-close" data-cvlms-sidebar-close aria-label="<?php esc_attr_e( 'Close course content', 'cartvai-lms' ); ?>"><?php CVLMS_Frontend::the_icon( 'x', 18 ); ?></button>
	</div>
	<?php if ( $cvlms_progress ) : ?>
		<div class="cvlms-sidebar-progress" data-cvlms-progress>
			<?php echo wp_kses_post( CVLMS_Frontend::progress_bar( $cvlms_progress['percent'] ) ); ?>
		</div>
	<?php endif; ?>
	<div class="cvlms-sidebar-topics">
		<?php foreach ( $cvlms_curriculum as $cvlms_idx => $cvlms_sec ) : ?>
			<?php
			$cvlms_items      = $cvlms_sec['items'];
			$cvlms_has_active = in_array( (int) $current_id, array_map( 'intval', wp_list_pluck( $cvlms_items, 'ID' ) ), true );
			$cvlms_sec_done   = count( array_intersect( array_map( 'intval', wp_list_pluck( $cvlms_items, 'ID' ) ), $cvlms_done_ids ) );
			?>
			<details class="cvlms-topic-group" <?php echo ( $cvlms_has_active || ( 0 === $cvlms_idx && ! $current_id ) ) ? 'open' : ''; ?>>
				<summary class="cvlms-topic-title">
					<span><?php echo esc_html( $cvlms_sec['topic']->post_title ); ?></span>
					<small><?php echo esc_html( $cvlms_sec_done . '/' . count( $cvlms_items ) ); ?></small>
				</summary>
				<ul class="cvlms-topic-items">
					<?php foreach ( $cvlms_items as $cvlms_item ) : ?>
						<?php
						$cvlms_iid      = (int) $cvlms_item->ID;
						$cvlms_is_quiz  = 'cvlms_quiz' === $cvlms_item->post_type;
						$cvlms_preview  = ! $cvlms_is_quiz && CVLMS_Helpers::is_lesson_preview( $cvlms_iid );
						$cvlms_can_open = $cvlms_preview || ( $cvlms_enrolled && CVLMS_Progress::can_view_item( $cvlms_iid, $cvlms_uid ) );
						$cvlms_done     = in_array( $cvlms_iid, $cvlms_done_ids, true );
						$cvlms_dur      = $cvlms_is_quiz ? __( 'Quiz', 'cartvai-lms' ) : CVLMS_Helpers::get_lesson_duration_text( $cvlms_iid );
						$cvlms_classes  = 'cvlms-topic-item';
						$cvlms_classes .= $cvlms_iid === (int) $current_id ? ' is-active' : '';
						$cvlms_classes .= $cvlms_done ? ' is-done' : '';
						$cvlms_classes .= $cvlms_can_open ? '' : ' is-locked';
						?>
						<li class="<?php echo esc_attr( $cvlms_classes ); ?>" data-item-id="<?php echo esc_attr( (string) $cvlms_iid ); ?>">
							<?php if ( $cvlms_can_open ) : ?>
								<a href="<?php echo esc_url( get_permalink( $cvlms_iid ) ); ?>" <?php echo $cvlms_iid === (int) $current_id ? 'aria-current="page"' : ''; ?>>
							<?php else : ?>
								<span class="cvlms-item-row">
							<?php endif; ?>
								<span class="cvlms-item-icon"><?php CVLMS_Frontend::the_icon( $cvlms_done ? 'check' : ( $cvlms_can_open ? ( $cvlms_is_quiz ? 'quiz' : 'play' ) : 'lock' ), 14 ); ?></span>
								<span class="cvlms-item-name"><?php echo esc_html( $cvlms_item->post_title ); ?></span>
								<?php if ( $cvlms_dur ) : ?>
									<span class="cvlms-item-dur"><?php echo esc_html( $cvlms_dur ); ?></span>
								<?php endif; ?>
							<?php echo $cvlms_can_open ? '</a>' : '</span>'; ?>
						</li>
					<?php endforeach; ?>
				</ul>
			</details>
		<?php endforeach; ?>
	</div>
</aside>
<div class="cvlms-sidebar-backdrop" data-cvlms-sidebar-close hidden></div>
