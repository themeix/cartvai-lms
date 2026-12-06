<?php
/**
 * LMS settings.
 *
 * @package CartVai_LMS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cvlms_s    = CVLMS_Settings::all();
$cvlms_tabs = array(
	'general'      => array( __( 'General', 'cartvai-lms' ), 'dashicons-admin-generic' ),
	'learning'     => array( __( 'Learning', 'cartvai-lms' ), 'dashicons-welcome-learn-more' ),
	'player'       => array( __( 'Video player', 'cartvai-lms' ), 'dashicons-video-alt3' ),
	'certificates' => array( __( 'Certificates', 'cartvai-lms' ), 'dashicons-awards' ),
	'emails'       => array( __( 'Emails', 'cartvai-lms' ), 'dashicons-email-alt' ),
	'tools'        => array( __( 'Tools', 'cartvai-lms' ), 'dashicons-admin-tools' ),
);
$cvlms_tab  = sanitize_key( CVLMS_Admin::get_arg( 'tab' ) );
$cvlms_tab  = isset( $cvlms_tabs[ $cvlms_tab ] ) ? $cvlms_tab : 'general';

/**
 * Toggle row.
 *
 * @param string $key   Setting key.
 * @param string $title Title.
 * @param string $desc  Description.
 * @param array  $s     Settings.
 */
$cvlms_toggle = static function ( string $key, string $title, string $desc, array $s ): void {
	?>
	<div class="cv:flex cv:items-start cv:justify-between cv:gap-6 cv:py-4 cv:border-b cv:border-slate-100 cv:last:border-0">
		<div>
			<label for="cvlms-<?php echo esc_attr( $key ); ?>" class="cv:text-sm cv:font-semibold cv:text-slate-900"><?php echo esc_html( $title ); ?></label>
			<?php if ( $desc ) : ?>
				<p class="cv:text-xs cv:text-slate-500 cv:m-0 cv:mt-0.5"><?php echo esc_html( $desc ); ?></p>
			<?php endif; ?>
		</div>
		<label class="cv-toggle cv:shrink-0">
			<input type="hidden" name="cvlms[<?php echo esc_attr( $key ); ?>]" value="0" />
			<input type="checkbox" id="cvlms-<?php echo esc_attr( $key ); ?>" name="cvlms[<?php echo esc_attr( $key ); ?>]" value="1" <?php checked( ! empty( $s[ $key ] ) ); ?> />
			<span class="cv-toggle-slider"></span>
		</label>
	</div>
	<?php
};

/**
 * Field row wrapper.
 *
 * @param string $label Label.
 * @param string $for   Input ID.
 * @param string $help  Help text.
 * @param callable $field Field renderer.
 */
$cvlms_row = static function ( string $label, string $for, string $help, callable $field ): void {
	?>
	<div class="cv:grid cv:grid-cols-1 cv:md:grid-cols-3 cv:gap-2 cv:md:gap-6 cv:py-4 cv:border-b cv:border-slate-100">
		<div>
			<label for="<?php echo esc_attr( $for ); ?>" class="cv:text-sm cv:font-semibold cv:text-slate-900"><?php echo esc_html( $label ); ?></label>
			<?php if ( $help ) : ?>
				<p class="cv:text-xs cv:text-slate-500 cv:m-0 cv:mt-0.5"><?php echo esc_html( $help ); ?></p>
			<?php endif; ?>
		</div>
		<div class="cv:md:col-span-2"><?php $field(); ?></div>
	</div>
	<?php
};

CVLMS_Admin::header( __( 'LMS Settings', 'cartvai-lms' ), __( 'Configure enrollment, learning rules, the player, certificates and emails.', 'cartvai-lms' ), 'dashicons-admin-settings' );
?>
<div class="cv:grid cv:grid-cols-1 cv:lg:grid-cols-[220px_1fr] cv:gap-4 cv:items-start">
	<nav class="cv-card cv:p-2 cv:flex cv:lg:flex-col cv:gap-0.5 cv:overflow-x-auto" aria-label="<?php esc_attr_e( 'Settings sections', 'cartvai-lms' ); ?>">
		<?php foreach ( $cvlms_tabs as $cvlms_key => $cvlms_t ) : ?>
			<a href="<?php echo esc_url( CVLMS_Admin::url( 'cvlms-settings', array( 'tab' => $cvlms_key ) ) ); ?>" class="cv:flex cv:items-center cv:gap-2.5 cv:px-3 cv:py-2 cv:rounded-lg cv:text-xs cv:whitespace-nowrap <?php echo $cvlms_tab === $cvlms_key ? 'cv:bg-blue-50 cv:text-cartvai-primary! cv:font-semibold' : 'cv:text-slate-600 cv:font-medium cv:hover:bg-slate-50 cv:hover:text-slate-900'; ?>" <?php echo $cvlms_tab === $cvlms_key ? 'aria-current="page"' : ''; ?>>
				<span class="dashicons <?php echo esc_attr( $cvlms_t[1] ); ?> cv:text-base"></span><?php echo esc_html( $cvlms_t[0] ); ?>
			</a>
		<?php endforeach; ?>
	</nav>

	<div class="cv:min-w-0">
	<?php if ( 'tools' === $cvlms_tab ) : ?>
		<?php require __DIR__ . '/partials/lms-transfer.php'; ?>
		<?php require __DIR__ . '/partials/tutor-import.php'; ?>
		<?php
		$cvlms_has_legacy = CVLMS_Migrator::has_legacy_data();
		$cvlms_last       = get_option( 'cvlms_last_migration' );
		?>
		<div class="cv-card">
			<div class="cartvai-card__header">
				<div>
					<h2 class="cv:text-sm cv:font-semibold cv:text-slate-900 cv:m-0"><?php esc_html_e( 'Convert Tutor LMS data on this site', 'cartvai-lms' ); ?></h2>
					<p class="cv:text-xs cv:text-slate-500 cv:m-0"><?php esc_html_e( 'Moves courses, topics, lessons, quizzes, enrollments, attempts, ratings, Q&A and lesson progress into CartVai LMS. Post IDs and URLs are kept.', 'cartvai-lms' ); ?></p>
				</div>
			</div>
			<div class="cartvai-card__body cv:space-y-4">
				<?php if ( get_option( 'cvlms_migrated_at' ) ) : ?>
					<div class="cv:flex cv:items-center cv:gap-2.5 cv:px-3.5 cv:py-2.5 cv:rounded-lg cv:border cv:bg-emerald-50 cv:border-emerald-200/80 cv:text-emerald-900 cv:text-xs">
						<span class="dashicons dashicons-yes-alt cv:text-sm cv:text-emerald-600"></span>
						<?php echo esc_html( sprintf( /* translators: %s: date */ __( 'Last migration ran on %s.', 'cartvai-lms' ), CVLMS_Helpers::date( (string) get_option( 'cvlms_migrated_at' ), true ) ) ); ?>
					</div>
				<?php endif; ?>
				<?php if ( is_array( $cvlms_last ) ) : ?>
					<div class="cv:grid cv:grid-cols-2 cv:sm:grid-cols-4 cv:gap-2">
						<?php foreach ( $cvlms_last as $cvlms_k => $cvlms_v ) : ?>
							<div class="cv:rounded-lg cv:bg-slate-50 cv:px-3 cv:py-2"><p class="cv:text-[11px] cv:uppercase cv:tracking-wider cv:text-slate-500 cv:m-0"><?php echo esc_html( str_replace( '_', ' ', (string) $cvlms_k ) ); ?></p><p class="cv:text-sm cv:font-bold cv:text-slate-900 cv:m-0"><?php echo esc_html( number_format_i18n( (int) $cvlms_v ) ); ?></p></div>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>
				<?php if ( $cvlms_has_legacy ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cv:space-y-3">
						<?php CVLMS_Admin::form_fields( 'run_migration' ); ?>
						<div class="cv:flex cv:items-start cv:gap-2.5 cv:px-3.5 cv:py-3 cv:rounded-lg cv:border cv:bg-amber-50 cv:border-amber-200/80 cv:text-amber-900 cv:text-xs">
							<span class="dashicons dashicons-warning cv:text-sm"></span>
							<span><?php esc_html_e( 'The migration changes post types and meta keys in place. Tutor LMS will no longer see these courses afterwards. Make a full database backup first.', 'cartvai-lms' ); ?></span>
						</div>
						<label class="cv:flex cv:items-center cv:gap-2 cv:text-xs cv:text-slate-700"><input type="checkbox" name="confirm_backup" value="1" required /> <?php esc_html_e( 'I have a recent backup of this site.', 'cartvai-lms' ); ?></label>
						<button type="submit" class="cv-btn cv-btn-primary"><span class="dashicons dashicons-migrate cv:text-sm"></span><?php esc_html_e( 'Run migration', 'cartvai-lms' ); ?></button>
					</form>
				<?php else : ?>
					<p class="cv:text-sm cv:text-slate-500 cv:m-0"><?php esc_html_e( 'No Tutor LMS data was found on this site.', 'cartvai-lms' ); ?></p>
				<?php endif; ?>
			</div>
		</div>

		<div class="cv-card">
			<div class="cartvai-card__header"><h2 class="cv:text-sm cv:font-semibold cv:text-slate-900 cv:m-0"><?php esc_html_e( 'Shortcodes', 'cartvai-lms' ); ?></h2></div>
			<div class="cartvai-card__body">
				<table class="cv-table">
					<tbody>
						<?php
						$cvlms_codes = array(
							'[cartvai_lms_courses limit="12" columns="3"]' => __( 'Course grid. Optional: category="slug", orderby="title".', 'cartvai-lms' ),
							'[cartvai_lms_my_courses]'                     => __( 'The logged-in student\'s courses with progress.', 'cartvai-lms' ),
							'[cartvai_lms_login]'                      => __( 'Login / register form.', 'cartvai-lms' ),
							'[cartvai_lms_instructor id="12"]'         => __( 'Public instructor profile with their courses.', 'cartvai-lms' ),
							'[cartvai_lms_certificate_verify]'         => __( 'Certificate verification form.', 'cartvai-lms' ),
							'[cartvai_lms_video url="https://…"]'          => __( 'Stand-alone video player.', 'cartvai-lms' ),
						);
						foreach ( $cvlms_codes as $cvlms_code => $cvlms_desc ) :
							?>
							<tr><td class="cv:w-1/2"><code class="cv:text-xs cv:bg-slate-100 cv:px-2 cv:py-1 cv:rounded cv:select-all"><?php echo esc_html( $cvlms_code ); ?></code></td><td class="cv:text-xs cv:text-slate-600"><?php echo esc_html( $cvlms_desc ); ?></td></tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		</div>
	<?php else : ?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cv-card">
		<?php CVLMS_Admin::form_fields( 'save_settings' ); ?>
		<div class="cartvai-card__header">
			<h2 class="cv:text-sm cv:font-semibold cv:text-slate-900 cv:m-0"><?php echo esc_html( $cvlms_tabs[ $cvlms_tab ][0] ); ?></h2>
		</div>
		<div class="cv:px-5">
		<?php if ( 'general' === $cvlms_tab ) : ?>
			<?php
			$cvlms_order_statuses = class_exists( 'CARTVAI_Orders' ) && method_exists( 'CARTVAI_Orders', 'get_statuses' ) ? (array) CARTVAI_Orders::get_statuses() : array(
				'confirmed'  => __( 'Confirmed', 'cartvai-lms' ),
				'processing' => __( 'Processing', 'cartvai-lms' ),
				'delivered'  => __( 'Delivered', 'cartvai-lms' ),
			);
			$cvlms_row(
				__( 'Grant access when an order is', 'cartvai-lms' ),
				'cvlms-enroll-statuses',
				__( 'Students get course access as soon as their CartVai order reaches one of these statuses. Cancelled, returned and refunded orders remove access.', 'cartvai-lms' ),
				static function () use ( $cvlms_order_statuses, $cvlms_s ) {
					echo '<input type="hidden" name="cvlms[enroll_statuses][]" value="" />';
					echo '<div class="cv:flex cv:flex-wrap cv:gap-2" id="cvlms-enroll-statuses">';
					foreach ( $cvlms_order_statuses as $cvlms_k => $cvlms_label ) {
						$cvlms_on = in_array( (string) $cvlms_k, (array) $cvlms_s['enroll_statuses'], true );
						echo '<label class="cv:inline-flex cv:items-center cv:gap-1.5 cv:px-2.5 cv:py-1.5 cv:rounded-lg cv:border cv:text-xs cv:cursor-pointer ' . ( $cvlms_on ? 'cv:border-blue-200 cv:bg-blue-50 cv:text-blue-800' : 'cv:border-slate-200 cv:text-slate-600' ) . '"><input type="checkbox" name="cvlms[enroll_statuses][]" value="' . esc_attr( (string) $cvlms_k ) . '" ' . checked( $cvlms_on, true, false ) . ' />' . esc_html( (string) $cvlms_label ) . '</label>';
					}
					echo '</div>';
				}
			);
			$cvlms_toggle( 'qa_enabled', __( 'Course Q&A', 'cartvai-lms' ), __( 'Let enrolled students ask questions inside lessons.', 'cartvai-lms' ), $cvlms_s );
			$cvlms_toggle( 'reviews_enabled', __( 'Course reviews', 'cartvai-lms' ), __( 'Let enrolled students rate and review courses.', 'cartvai-lms' ), $cvlms_s );
			$cvlms_toggle( 'reviews_show_date', __( 'Show review dates', 'cartvai-lms' ), __( 'Show when each review was posted on the course page.', 'cartvai-lms' ), $cvlms_s );
			$cvlms_toggle( 'reviews_moderation', __( 'Hold reviews for approval', 'cartvai-lms' ), __( 'New and edited reviews stay hidden until approved.', 'cartvai-lms' ), $cvlms_s );
			$cvlms_toggle( 'delete_data_on_uninstall', __( 'Delete all data on uninstall', 'cartvai-lms' ), __( 'Removes courses, enrollments, progress, quizzes and settings when the plugin is deleted. This cannot be undone.', 'cartvai-lms' ), $cvlms_s );
			?>
		<?php elseif ( 'learning' === $cvlms_tab ) : ?>
			<?php
			$cvlms_row(
				__( 'Auto-complete lessons at', 'cartvai-lms' ),
				'cvlms-auto-complete',
				__( 'Mark a video lesson complete after the student has watched this share of it. Set 0 to require the "Mark as complete" button.', 'cartvai-lms' ),
				static function () use ( $cvlms_s ) {
					echo '<div class="cv:flex cv:items-center cv:gap-2"><input id="cvlms-auto-complete" type="number" min="0" max="100" step="5" name="cvlms[auto_complete_video]" value="' . esc_attr( (string) $cvlms_s['auto_complete_video'] ) . '" class="cv-input cv:w-24!" /><span class="cv:text-sm cv:text-slate-500">%</span></div>';
				}
			);
			$cvlms_toggle( 'require_quizzes_pass', __( 'Quizzes must be passed', 'cartvai-lms' ), __( 'A quiz only counts as completed once the student reaches the passing grade.', 'cartvai-lms' ), $cvlms_s );
			?>
			<p class="cv:text-xs cv:text-slate-500 cv:py-4 cv:m-0"><?php esc_html_e( 'Sequential learning and drip schedules are set per course and per lesson in the course editor.', 'cartvai-lms' ); ?></p>
		<?php elseif ( 'player' === $cvlms_tab ) : ?>
			<?php
			$cvlms_toggle( 'player_custom_controls', __( 'Custom YouTube controls', 'cartvai-lms' ), __( 'Use the CartVai control bar and hide YouTube\'s title bar, share buttons and end-screen suggestions as far as YouTube allows.', 'cartvai-lms' ), $cvlms_s );
			$cvlms_toggle( 'player_speed_control', __( 'Playback speed menu', 'cartvai-lms' ), __( 'Show 0.5×–2× speed options.', 'cartvai-lms' ), $cvlms_s );
			$cvlms_toggle( 'player_disable_download', __( 'Discourage downloads', 'cartvai-lms' ), __( 'Hide the download button and right-click menu on self-hosted videos.', 'cartvai-lms' ), $cvlms_s );
			?>
			<div class="cv:flex cv:items-start cv:gap-2.5 cv:my-4 cv:px-3.5 cv:py-3 cv:rounded-lg cv:border cv:bg-blue-50 cv:border-blue-200/80 cv:text-blue-900 cv:text-xs">
				<span class="dashicons dashicons-info cv:text-sm"></span>
				<span><?php esc_html_e( 'YouTube videos are embedded from youtube-nocookie.com. YouTube\'s terms do not allow removing its branding entirely, so a small YouTube watermark can still appear briefly when a video starts. For full control, upload videos to your media library or use a private video host.', 'cartvai-lms' ); ?></span>
			</div>
		<?php elseif ( 'certificates' === $cvlms_tab ) : ?>
			<?php
			$cvlms_toggle( 'cert_enabled', __( 'Enable certificates', 'cartvai-lms' ), __( 'Students who complete 100% of a course can get a certificate.', 'cartvai-lms' ), $cvlms_s );
			$cvlms_toggle( 'cert_auto_issue', __( 'Issue automatically', 'cartvai-lms' ), __( 'Create the certificate the moment a student finishes the course.', 'cartvai-lms' ), $cvlms_s );
			$cvlms_row(
				__( 'Template', 'cartvai-lms' ),
				'cvlms-cert-template',
				'',
				static function () use ( $cvlms_s ) {
					$cvlms_tpls = array(
						'classic' => __( 'Classic', 'cartvai-lms' ),
						'modern'  => __( 'Modern', 'cartvai-lms' ),
						'minimal' => __( 'Minimal', 'cartvai-lms' ),
					);
					echo '<div class="cv:grid cv:grid-cols-3 cv:gap-3" id="cvlms-cert-template">';
					foreach ( $cvlms_tpls as $cvlms_k => $cvlms_label ) {
						$cvlms_on = $cvlms_s['cert_template'] === $cvlms_k;
						echo '<label class="cv:flex cv:flex-col cv:items-center cv:gap-2 cv:p-3 cv:rounded-xl cv:border-2 cv:cursor-pointer ' . ( $cvlms_on ? 'cv:border-cartvai-primary cv:bg-blue-50/50' : 'cv:border-slate-200 cv:hover:border-slate-300' ) . '">';
						echo '<span class="cvlms-tpl-thumb cvlms-tpl-thumb--' . esc_attr( $cvlms_k ) . ' cv:w-full cv:aspect-[297/210] cv:rounded-md cv:bg-white cv:border cv:border-slate-200 cv:relative cv:overflow-hidden"></span>';
						echo '<span class="cv:flex cv:items-center cv:gap-1.5 cv:text-xs cv:font-semibold cv:text-slate-800"><input type="radio" name="cvlms[cert_template]" value="' . esc_attr( $cvlms_k ) . '" ' . checked( $cvlms_on, true, false ) . ' />' . esc_html( $cvlms_label ) . '</span></label>';
					}
					echo '</div>';
				}
			);
			$cvlms_row(
				__( 'Title', 'cartvai-lms' ),
				'cvlms-cert-title',
				'',
				static function () use ( $cvlms_s ) {
					echo '<input id="cvlms-cert-title" type="text" name="cvlms[cert_title]" class="cv-input" value="' . esc_attr( (string) $cvlms_s['cert_title'] ) . '" placeholder="' . esc_attr__( 'Certificate of Completion', 'cartvai-lms' ) . '" />';
				}
			);
			$cvlms_row(
				__( 'Body text', 'cartvai-lms' ),
				'cvlms-cert-body',
				__( 'Shown between the student name and the course title. Placeholders: {student}, {course}, {date}, {site}.', 'cartvai-lms' ),
				static function () use ( $cvlms_s ) {
					echo '<textarea id="cvlms-cert-body" name="cvlms[cert_body]" rows="2" class="cv-textarea" placeholder="' . esc_attr__( 'has successfully completed the course', 'cartvai-lms' ) . '">' . esc_textarea( (string) $cvlms_s['cert_body'] ) . '</textarea>';
				}
			);
			$cvlms_row(
				__( 'Accent colour', 'cartvai-lms' ),
				'cvlms-cert-accent',
				'',
				static function () use ( $cvlms_s ) {
					echo '<input id="cvlms-cert-accent" type="color" name="cvlms[cert_accent]" value="' . esc_attr( (string) $cvlms_s['cert_accent'] ) . '" class="cv:h-9 cv:w-16 cv:rounded-lg cv:border cv:border-slate-300 cv:p-1 cv:cursor-pointer" />';
				}
			);
			foreach ( array(
				'cert_logo_id'      => __( 'Logo', 'cartvai-lms' ),
				'cert_signature_id' => __( 'Signature image', 'cartvai-lms' ),
			) as $cvlms_key => $cvlms_label ) {
				$cvlms_row(
					$cvlms_label,
					'cvlms-' . $cvlms_key,
					'',
					static function () use ( $cvlms_s, $cvlms_key ) {
						$cvlms_id  = (int) $cvlms_s[ $cvlms_key ];
						$cvlms_src = $cvlms_id ? (string) wp_get_attachment_image_url( $cvlms_id, 'medium' ) : '';
						echo '<div class="cv:flex cv:items-center cv:gap-3" data-cvlms-media>';
						echo '<input type="hidden" id="cvlms-' . esc_attr( $cvlms_key ) . '" name="cvlms[' . esc_attr( $cvlms_key ) . ']" value="' . esc_attr( (string) $cvlms_id ) . '" data-cvlms-media-input />';
						echo '<span class="cv:w-28 cv:h-14 cv:rounded-lg cv:border cv:border-dashed cv:border-slate-300 cv:bg-slate-50 cv:flex cv:items-center cv:justify-center cv:overflow-hidden" data-cvlms-media-preview>' . ( $cvlms_src ? '<img src="' . esc_url( $cvlms_src ) . '" alt="" class="cv:max-h-full cv:max-w-full" />' : '' ) . '</span>';
						echo '<button type="button" class="cv-btn cv-btn-secondary cv-btn-sm" data-cvlms-media-pick>' . esc_html__( 'Choose image', 'cartvai-lms' ) . '</button>';
						echo '<button type="button" class="cv-btn cv-btn-ghost cv-btn-sm" data-cvlms-media-clear>' . esc_html__( 'Remove', 'cartvai-lms' ) . '</button>';
						echo '</div>';
					}
				);
			}
			$cvlms_row(
				__( 'Signer', 'cartvai-lms' ),
				'cvlms-cert-sign-name',
				__( 'Leave empty to use the course instructor\'s name.', 'cartvai-lms' ),
				static function () use ( $cvlms_s ) {
					echo '<div class="cv:grid cv:grid-cols-2 cv:gap-2"><input id="cvlms-cert-sign-name" type="text" name="cvlms[cert_signature_name]" class="cv-input" value="' . esc_attr( (string) $cvlms_s['cert_signature_name'] ) . '" placeholder="' . esc_attr__( 'Name', 'cartvai-lms' ) . '" /><input type="text" name="cvlms[cert_signature_title]" class="cv-input" aria-label="' . esc_attr__( 'Signer title', 'cartvai-lms' ) . '" value="' . esc_attr( (string) $cvlms_s['cert_signature_title'] ) . '" placeholder="' . esc_attr__( 'Instructor', 'cartvai-lms' ) . '" /></div>';
				}
			);
			?>
		<?php elseif ( 'emails' === $cvlms_tab ) : ?>
			<?php
			$cvlms_toggle( 'email_enrollment', __( 'Enrollment confirmation', 'cartvai-lms' ), __( 'Email students when they get access to a course.', 'cartvai-lms' ), $cvlms_s );
			$cvlms_toggle( 'email_certificate', __( 'Certificate earned', 'cartvai-lms' ), __( 'Email students a link to their new certificate.', 'cartvai-lms' ), $cvlms_s );
			$cvlms_toggle( 'email_announcement', __( 'Announcements', 'cartvai-lms' ), __( 'Allow announcements to be emailed to enrolled students (sent in small batches).', 'cartvai-lms' ), $cvlms_s );
			?>
			<p class="cv:text-xs cv:text-slate-500 cv:py-4 cv:m-0"><?php esc_html_e( 'Emails are sent with wp_mail() using your site name and the certificate accent colour. Use an SMTP plugin for reliable delivery.', 'cartvai-lms' ); ?></p>
		<?php endif; ?>
		</div>
		<div class="cv:flex cv:justify-end cv:px-5 cv:py-3 cv:border-t cv:border-slate-100 cv:bg-slate-50/50 cv:rounded-b-xl">
			<button type="submit" class="cv-btn cv-btn-primary"><span class="dashicons dashicons-saved cv:text-sm"></span><?php esc_html_e( 'Save changes', 'cartvai-lms' ); ?></button>
		</div>
	</form>
	<?php endif; ?>
	</div>
</div>
<?php
CVLMS_Admin::footer();
