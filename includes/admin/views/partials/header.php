<?php
/**
 * Admin page header (matches the CartVai Ecommerce admin design).
 *
 * Variables: $title, $description, $icon, $actions.
 *
 * @package CartVai_LMS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="cartvai-admin-notices-holder cv:w-full cv:max-w-[1600px]">
	<hr class="wp-header-end" style="display:none;margin:0;border:0;" />
</div>
<div class="cartvai-wrap cvlms-wrap cv:w-full cv:max-w-[1600px] cv:space-y-4 cv:pt-2">
	<div class="cv:flex cv:flex-col cv:sm:flex-row cv:items-start cv:sm:items-center cv:justify-between cv:gap-3 cv:pb-3 cv:border-b cv:border-slate-200">
		<div class="cv:flex cv:items-center cv:gap-3">
			<div class="cv:w-10 cv:h-10 cv:rounded-xl cv:bg-blue-50 cv:text-blue-600 cv:flex cv:items-center cv:justify-center cv:shrink-0 cv:border cv:border-blue-100/80 cv:shadow-2xs">
				<span class="dashicons <?php echo esc_attr( $icon ); ?> cv:text-lg"></span>
			</div>
			<div>
				<h1 class="cv:text-lg! cv:font-bold! cv:text-slate-900 cv:tracking-tight! cv:m-0 cv:p-0!"><?php echo esc_html( $title ); ?></h1>
				<?php if ( '' !== $description ) : ?>
					<p class="cv:text-xs cv:text-slate-500 cv:mt-0.5 cv:m-0"><?php echo esc_html( $description ); ?></p>
				<?php endif; ?>
			</div>
		</div>
		<?php if ( ! empty( $actions ) ) : ?>
			<div class="cv:flex cv:items-center cv:gap-2 cv:flex-wrap cv:shrink-0">
				<?php foreach ( $actions as $cvlms_action ) : ?>
					<a href="<?php echo esc_url( $cvlms_action['url'] ); ?>" class="cv-btn <?php echo ! empty( $cvlms_action['primary'] ) ? 'cv-btn-primary' : 'cv-btn-secondary'; ?> cv-btn-sm"<?php echo ! empty( $cvlms_action['target'] ) ? ' target="_blank" rel="noopener"' : ''; ?>>
						<?php if ( ! empty( $cvlms_action['icon'] ) ) : ?>
							<span class="dashicons <?php echo esc_attr( $cvlms_action['icon'] ); ?> cv:text-sm"></span>
						<?php endif; ?>
						<span><?php echo esc_html( $cvlms_action['label'] ); ?></span>
					</a>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
	</div>
	<?php CVLMS_Admin::notice(); ?>
	<div class="cvlms-page-content cv:space-y-4">
