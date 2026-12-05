<?php
/**
 * Shared Course Curriculum Sidebar for Lessons and Quizzes.
 *
 * Expects: $course_id (int), $current_id (int), $enrolled (bool).
 *
 * @package CartVai_LMS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$curriculum = CBLMS_Helpers::get_course_curriculum( $course_id );
?>
<aside class="cblms-sidebar" id="cblms-sidebar">
	<div class="cblms-sidebar-head">
		<a href="<?php echo esc_url( get_permalink( $course_id ) ); ?>" class="cblms-back-course">
			← <?php echo esc_html( get_the_title( $course_id ) ); ?>
		</a>
		<button type="button" class="cblms-sidebar-close" id="cblms-sidebar-close" aria-label="<?php esc_attr_e( 'Close menu', 'cartvai-lms' ); ?>">✕</button>
	</div>
	<div class="cblms-sidebar-topics">
		<?php foreach ( $curriculum as $idx => $sec ) :
			$topic      = $sec['topic'];
			$items      = $sec['items'];
			$has_active = false;
			foreach ( $items as $it ) {
				if ( (int) $it->ID === $current_id ) {
					$has_active = true;
					break;
				}
			}
			?>
			<details class="cblms-topic-group" <?php echo ( $has_active || 0 === $idx ) ? 'open' : ''; ?>>
				<summary class="cblms-topic-title">
					<span><?php echo esc_html( $topic->post_title ); ?></span>
					<small><?php echo esc_html( count( $items ) ); ?></small>
				</summary>
				<ul class="cblms-topic-items">
					<?php foreach ( $items as $item ) :
						$is_active  = (int) $item->ID === $current_id;
						$is_quiz    = 'cv_quiz' === $item->post_type;
						$is_preview = ! $is_quiz && CBLMS_Helpers::is_lesson_preview( $item->ID );
						$can_access = $enrolled || $is_preview;
						$dur        = $is_quiz ? 'কুইজ' : CBLMS_Helpers::get_lesson_duration_text( $item->ID );
						?>
						<li class="cblms-topic-item <?php echo $is_active ? 'is-active' : ''; ?> <?php echo $can_access ? '' : 'is-locked'; ?>">
							<?php if ( $can_access ) : ?>
								<a href="<?php echo esc_url( get_permalink( $item->ID ) ); ?>">
									<span class="cblms-item-icon"><?php echo $is_quiz ? '📝' : '▶'; ?></span>
									<span class="cblms-item-name"><?php echo esc_html( $item->post_title ); ?></span>
									<?php if ( $dur ) : ?>
										<span class="cblms-item-dur"><?php echo esc_html( $dur ); ?></span>
									<?php endif; ?>
								</a>
							<?php else : ?>
								<span class="cblms-item-locked-row">
									<span class="cblms-item-icon">🔒</span>
									<span class="cblms-item-name"><?php echo esc_html( $item->post_title ); ?></span>
									<?php if ( $dur ) : ?>
										<span class="cblms-item-dur"><?php echo esc_html( $dur ); ?></span>
									<?php endif; ?>
								</span>
							<?php endif; ?>
						</li>
					<?php endforeach; ?>
				</ul>
			</details>
		<?php endforeach; ?>
	</div>
</aside>
