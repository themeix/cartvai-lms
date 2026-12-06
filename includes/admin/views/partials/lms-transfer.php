<?php
/**
 * Settings → Tools: export LMS data to a file / import it on another site.
 *
 * @package CartVai_LMS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cvlms_tjob    = CVLMS_Transfer::job();
$cvlms_terr    = CVLMS_Transfer::pop_error();
$cvlms_courses = CVLMS_Transfer::export_courses();
$cvlms_files   = CVLMS_Transfer::server_files();
$cvlms_up      = wp_upload_dir( null, false );
$cvlms_tlbl    = array(
	'courses'       => __( 'Courses', 'cartvai-lms' ),
	'topics'        => __( 'Topics', 'cartvai-lms' ),
	'lessons'       => __( 'Lessons', 'cartvai-lms' ),
	'quizzes'       => __( 'Quizzes', 'cartvai-lms' ),
	'questions'     => __( 'Questions', 'cartvai-lms' ),
	'updated'       => __( 'Updated items', 'cartvai-lms' ),
	'media'         => __( 'Media files', 'cartvai-lms' ),
	'users_created' => __( 'New accounts', 'cartvai-lms' ),
	'users_matched' => __( 'Existing accounts matched', 'cartvai-lms' ),
	'enrollments'   => __( 'Enrollments', 'cartvai-lms' ),
	'progress'      => __( 'Completed lessons', 'cartvai-lms' ),
	'attempts'      => __( 'Quiz attempts', 'cartvai-lms' ),
	'certificates'  => __( 'Certificates', 'cartvai-lms' ),
	'reviews'       => __( 'Reviews', 'cartvai-lms' ),
	'qa'            => __( 'Q&A', 'cartvai-lms' ),
	'announcements' => __( 'Announcements', 'cartvai-lms' ),
	'skipped'       => __( 'Already enrolled / skipped', 'cartvai-lms' ),
);
$cvlms_count_lbl = array(
	'posts'         => __( 'Courses, topics, lessons & quizzes', 'cartvai-lms' ),
	'questions'     => __( 'Questions', 'cartvai-lms' ),
	'videos'        => __( 'Videos', 'cartvai-lms' ),
	'media'         => __( 'Media files', 'cartvai-lms' ),
	'users'         => __( 'Users', 'cartvai-lms' ),
	'enrollments'   => __( 'Enrollments', 'cartvai-lms' ),
	'progress'      => __( 'Completed lessons', 'cartvai-lms' ),
	'attempts'      => __( 'Quiz attempts', 'cartvai-lms' ),
	'certificates'  => __( 'Certificates', 'cartvai-lms' ),
	'comments'      => __( 'Reviews', 'cartvai-lms' ),
	'qa'            => __( 'Q&A', 'cartvai-lms' ),
	'announcements' => __( 'Announcements', 'cartvai-lms' ),
);
?>
<div id="cvlms-transfer" class="cv-card">
	<div class="cartvai-card__header">
		<div>
			<h2 class="cv:text-sm cv:font-semibold cv:text-slate-900 cv:m-0"><?php esc_html_e( 'Export LMS data', 'cartvai-lms' ); ?></h2>
			<p class="cv:text-xs cv:text-slate-500 cv:m-0"><?php esc_html_e( 'Download courses and everything that belongs to them as one .zip file, then import it on another site with CartVai LMS (for example from your local site to the live site).', 'cartvai-lms' ); ?></p>
		</div>
	</div>
	<div class="cartvai-card__body">
		<?php if ( ! $cvlms_courses ) : ?>
			<p class="cv:text-sm cv:text-slate-500 cv:m-0"><?php esc_html_e( 'There are no courses to export yet.', 'cartvai-lms' ); ?></p>
		<?php else : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cv:space-y-4">
				<?php CVLMS_Admin::form_fields( 'lms_export' ); ?>
				<fieldset class="cv:m-0 cv:p-0 cv:border-0">
					<legend class="cv-label"><?php esc_html_e( 'Courses', 'cartvai-lms' ); ?></legend>
					<div class="cv:grid cv:grid-cols-1 cv:md:grid-cols-2 cv:gap-1.5">
						<?php foreach ( $cvlms_courses as $cvlms_c ) : ?>
							<label class="cv:flex cv:items-center cv:gap-2 cv:text-xs cv:text-slate-700">
								<input type="checkbox" name="courses[]" value="<?php echo esc_attr( (string) $cvlms_c->ID ); ?>" checked />
								<span><?php echo esc_html( get_the_title( $cvlms_c ) ); ?></span>
								<?php echo 'publish' !== $cvlms_c->post_status ? wp_kses_post( CVLMS_Admin::badge( $cvlms_c->post_status, 'neutral' ) ) : ''; ?>
							</label>
						<?php endforeach; ?>
					</div>
				</fieldset>
				<div class="cv:grid cv:grid-cols-1 cv:md:grid-cols-3 cv:gap-2">
					<?php
					$cvlms_eopts = array(
						'students' => array( __( 'Students & their data', 'cartvai-lms' ), __( 'Accounts, enrollments, progress, quiz attempts, certificates, reviews, Q&A and announcements.', 'cartvai-lms' ), current_user_can( 'list_users' ) ),
						'media'    => array( __( 'Media files', 'cartvai-lms' ), __( 'Course images, lesson downloads and uploaded videos. Makes the file bigger.', 'cartvai-lms' ), true ),
						'settings' => array( __( 'LMS settings', 'cartvai-lms' ), __( 'Settings from LMS → Settings, including the certificate design.', 'cartvai-lms' ), false ),
					);
					foreach ( $cvlms_eopts as $cvlms_k => $cvlms_o ) :
						?>
						<label class="cv:flex cv:items-start cv:gap-2.5 cv:p-3 cv:rounded-lg cv:border cv:border-slate-200 cv:cursor-pointer">
							<input type="checkbox" class="cv:mt-0.5" name="<?php echo esc_attr( $cvlms_k ); ?>" value="1" <?php checked( $cvlms_o[2] ); ?> <?php disabled( 'students' === $cvlms_k && ! current_user_can( 'list_users' ) ); ?> />
							<span><span class="cv:block cv:text-xs cv:font-semibold cv:text-slate-900"><?php echo esc_html( $cvlms_o[0] ); ?></span><span class="cv:block cv:text-[11px] cv:text-slate-500"><?php echo esc_html( $cvlms_o[1] ); ?></span></span>
						</label>
					<?php endforeach; ?>
				</div>
				<div class="cv:flex cv:items-start cv:gap-2.5 cv:px-3.5 cv:py-3 cv:rounded-lg cv:border cv:bg-amber-50 cv:border-amber-200/80 cv:text-amber-900 cv:text-xs">
					<span class="dashicons dashicons-lock cv:text-sm"></span>
					<span><?php esc_html_e( 'With students included, the file contains personal data: names, email addresses, phone numbers and password hashes. Keep it private and delete it after the import.', 'cartvai-lms' ); ?></span>
				</div>
				<button type="submit" class="cv-btn cv-btn-primary"><span class="dashicons dashicons-download cv:text-sm"></span><?php esc_html_e( 'Download export file', 'cartvai-lms' ); ?></button>
			</form>
		<?php endif; ?>
	</div>
</div>

<div class="cv-card" data-cvlms-import="lms_import_step">
	<div class="cartvai-card__header">
		<div>
			<h2 class="cv:text-sm cv:font-semibold cv:text-slate-900 cv:m-0"><?php esc_html_e( 'Import LMS data', 'cartvai-lms' ); ?></h2>
			<p class="cv:text-xs cv:text-slate-500 cv:m-0"><?php esc_html_e( 'Import a file made with "Export LMS data" on another site. Links between courses, lessons, quizzes, questions and students are rebuilt. Importing a newer file from the same site updates what was imported before instead of making copies.', 'cartvai-lms' ); ?></p>
		</div>
	</div>
	<div class="cartvai-card__body cv:space-y-4">
		<?php if ( '' !== $cvlms_terr ) : ?>
			<div class="cv:flex cv:items-center cv:gap-2.5 cv:px-3.5 cv:py-2.5 cv:rounded-lg cv:border cv:bg-red-50 cv:border-red-200/80 cv:text-red-900 cv:text-xs" role="alert"><span class="dashicons dashicons-warning cv:text-sm"></span><?php echo esc_html( $cvlms_terr ); ?></div>
		<?php endif; ?>

		<?php if ( ! $cvlms_tjob ) : ?>
			<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cv:flex cv:flex-wrap cv:items-end cv:gap-3">
				<?php CVLMS_Admin::form_fields( 'lms_upload' ); ?>
				<div class="cv-form-group cv:m-0!">
					<label class="cv-label" for="cvlms-lms-file"><?php esc_html_e( 'Export file (.zip)', 'cartvai-lms' ); ?></label>
					<input id="cvlms-lms-file" type="file" name="cvlms_lms_file" accept=".zip,application/zip" required class="cv:text-xs" />
					<p class="cv-form-help">
						<?php
						/* translators: %s: max upload size */
						echo esc_html( sprintf( __( 'Maximum upload size: %s.', 'cartvai-lms' ), size_format( wp_max_upload_size() ) ) );
						?>
					</p>
				</div>
				<button type="submit" class="cv-btn cv-btn-primary"><span class="dashicons dashicons-upload cv:text-sm"></span><?php esc_html_e( 'Upload & check', 'cartvai-lms' ); ?></button>
			</form>

			<div class="cv:rounded-lg cv:bg-slate-50 cv:px-3.5 cv:py-3 cv:text-xs cv:text-slate-600 cv:space-y-2">
				<p class="cv:m-0">
					<?php
					echo esc_html(
						sprintf(
							/* translators: %s: folder path */
							__( 'File too big to upload? Copy it by FTP or your hosting file manager into %s and reload this page.', 'cartvai-lms' ),
							str_replace( ABSPATH, '/', trailingslashit( $cvlms_up['basedir'] ) ) . 'cvlms-import/'
						)
					);
					?>
				</p>
				<?php if ( $cvlms_files ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cv:flex cv:flex-wrap cv:items-center cv:gap-2">
						<?php CVLMS_Admin::form_fields( 'lms_upload' ); ?>
						<label class="screen-reader-text" for="cvlms-server-file"><?php esc_html_e( 'File on the server', 'cartvai-lms' ); ?></label>
						<select id="cvlms-server-file" name="server_file" class="cv-select cv:max-w-xs">
							<?php foreach ( $cvlms_files as $cvlms_f ) : ?>
								<option value="<?php echo esc_attr( $cvlms_f ); ?>"><?php echo esc_html( $cvlms_f ); ?></option>
							<?php endforeach; ?>
						</select>
						<button type="submit" class="cv-btn cv-btn-secondary cv-btn-sm"><?php esc_html_e( 'Use this file', 'cartvai-lms' ); ?></button>
					</form>
				<?php endif; ?>
			</div>

		<?php else : ?>
			<?php
			$cvlms_m    = (array) $cvlms_tjob['manifest'];
			$cvlms_has  = (array) ( $cvlms_m['options'] ?? array() );
			$cvlms_cnt  = (array) ( $cvlms_m['counts'] ?? array() );
			$cvlms_from = (string) wp_parse_url( (string) ( $cvlms_m['site_url'] ?? '' ), PHP_URL_HOST );
			?>
			<div class="cv:flex cv:flex-wrap cv:items-center cv:justify-between cv:gap-2 cv:px-3.5 cv:py-2.5 cv:rounded-lg cv:bg-slate-50 cv:text-xs cv:text-slate-700">
				<span><span class="dashicons dashicons-media-archive cv:text-sm"></span> <strong><?php echo esc_html( (string) $cvlms_tjob['file'] ); ?></strong> · <?php echo esc_html( $cvlms_from ); ?> · <?php echo esc_html( CVLMS_Helpers::date( get_date_from_gmt( (string) ( $cvlms_m['exported_at'] ?? '' ) ), true ) ); ?></span>
				<?php if ( 'running' !== $cvlms_tjob['status'] ) : ?>
					<a class="cv:text-red-600! cv:font-semibold" data-cvlms-confirm="<?php esc_attr_e( 'Remove this uploaded file?', 'cartvai-lms' ); ?>" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=cvlms_lms_discard' ), 'cvlms_lms_discard' ) ); ?>"><?php echo 'done' === $cvlms_tjob['status'] ? esc_html__( 'Clear & import another file', 'cartvai-lms' ) : esc_html__( 'Discard file', 'cartvai-lms' ); ?></a>
				<?php endif; ?>
			</div>

			<?php if ( 'ready' === $cvlms_tjob['status'] ) : ?>
				<div>
					<p class="cv-label"><?php esc_html_e( 'Courses in this file', 'cartvai-lms' ); ?></p>
					<p class="cv:text-sm cv:text-slate-800 cv:m-0"><?php echo esc_html( implode( ', ', wp_list_pluck( (array) ( $cvlms_m['courses'] ?? array() ), 'title' ) ) ); ?></p>
				</div>
				<div class="cv:grid cv:grid-cols-2 cv:sm:grid-cols-3 cv:lg:grid-cols-6 cv:gap-2">
					<?php foreach ( $cvlms_count_lbl as $cvlms_k => $cvlms_l ) : ?>
						<?php if ( isset( $cvlms_cnt[ $cvlms_k ] ) ) : ?>
							<div class="cv:rounded-lg cv:bg-slate-50 cv:px-3 cv:py-2"><p class="cv:text-[11px] cv:text-slate-500 cv:m-0"><?php echo esc_html( $cvlms_l ); ?></p><p class="cv:text-sm cv:font-bold cv:text-slate-900 cv:m-0"><?php echo esc_html( number_format_i18n( (int) $cvlms_cnt[ $cvlms_k ] ) ); ?></p></div>
						<?php endif; ?>
					<?php endforeach; ?>
				</div>

				<?php if ( ! empty( $cvlms_tjob['clash'] ) ) : ?>
					<div class="cv:flex cv:items-start cv:gap-2.5 cv:px-3.5 cv:py-3 cv:rounded-lg cv:border cv:bg-amber-50 cv:border-amber-200/80 cv:text-amber-900 cv:text-xs">
						<span class="dashicons dashicons-warning cv:text-sm"></span>
						<span>
							<?php
							echo esc_html(
								sprintf(
									/* translators: %s: course titles */
									__( 'This site already has courses with the same address: %s. They were not imported from this file before, so the import will add second copies. Delete or rename the existing courses first if you do not want that.', 'cartvai-lms' ),
									implode( ', ', (array) $cvlms_tjob['clash'] )
								)
							);
							?>
						</span>
					</div>
				<?php endif; ?>

				<div class="cv:grid cv:grid-cols-1 cv:md:grid-cols-2 cv:gap-2">
					<?php
					$cvlms_iopts = array();
					if ( ! empty( $cvlms_tjob['reimport'] ) ) {
						$cvlms_iopts['update'] = array( __( 'Update content imported before', 'cartvai-lms' ), __( 'Courses, lessons, quizzes and questions already imported from this site are overwritten with the versions in this file.', 'cartvai-lms' ), true );
					}
					if ( ! empty( $cvlms_has['students'] ) ) {
						$cvlms_iopts['students']  = array( __( 'Students & enrollments', 'cartvai-lms' ), __( 'Matches existing accounts by email; creates the rest as customers (instructors keep the instructor role). No emails are sent.', 'cartvai-lms' ), current_user_can( 'create_users' ) );
						$cvlms_iopts['passwords'] = array( __( 'Keep students\' passwords', 'cartvai-lms' ), __( 'New accounts log in with the same password as on the old site.', 'cartvai-lms' ), true );
						$cvlms_iopts['progress']  = array( __( 'Progress, quiz attempts & certificates', 'cartvai-lms' ), __( 'Completed lessons, quiz scores and answers, and certificates with their original codes.', 'cartvai-lms' ), true );
						$cvlms_iopts['reviews']   = array( __( 'Reviews, Q&A & announcements', 'cartvai-lms' ), __( 'Announcements are not emailed again.', 'cartvai-lms' ), true );
					}
					if ( ! empty( $cvlms_has['settings'] ) && current_user_can( 'manage_options' ) ) {
						$cvlms_iopts['settings'] = array( __( 'LMS settings', 'cartvai-lms' ), __( 'Overwrites this site\'s LMS settings with the ones in the file.', 'cartvai-lms' ), false );
					}
					foreach ( $cvlms_iopts as $cvlms_k => $cvlms_o ) :
						?>
						<label class="cv:flex cv:items-start cv:gap-2.5 cv:p-3 cv:rounded-lg cv:border cv:border-slate-200 cv:cursor-pointer">
							<input type="checkbox" class="cv:mt-0.5" data-cvlms-import-opt="<?php echo esc_attr( $cvlms_k ); ?>" <?php checked( $cvlms_o[2] ); ?> <?php disabled( 'students' === $cvlms_k && ! current_user_can( 'create_users' ) ); ?> />
							<span><span class="cv:block cv:text-xs cv:font-semibold cv:text-slate-900"><?php echo esc_html( $cvlms_o[0] ); ?></span><span class="cv:block cv:text-[11px] cv:text-slate-500"><?php echo esc_html( $cvlms_o[1] ); ?></span></span>
						</label>
					<?php endforeach; ?>
				</div>

				<div class="cv:flex cv:items-start cv:gap-2.5 cv:px-3.5 cv:py-3 cv:rounded-lg cv:border cv:bg-blue-50 cv:border-blue-200/80 cv:text-blue-900 cv:text-xs">
					<span class="dashicons dashicons-info cv:text-sm"></span>
					<span><?php esc_html_e( 'Paid courses are linked to the CartVai product with the same URL slug on this site. Orders are not moved: imported students keep their access, and the old order number is kept on the enrollment for reference.', 'cartvai-lms' ); ?></span>
				</div>
				<label class="cv:flex cv:items-center cv:gap-2 cv:text-xs cv:text-slate-700"><input type="checkbox" data-cvlms-import-backup /> <?php esc_html_e( 'I have a recent backup of this site.', 'cartvai-lms' ); ?></label>
				<button type="button" class="cv-btn cv-btn-primary" data-cvlms-import-start disabled><span class="dashicons dashicons-migrate cv:text-sm"></span><?php esc_html_e( 'Start import', 'cartvai-lms' ); ?></button>
			<?php endif; ?>

			<div class="cv:space-y-3" data-cvlms-import-progress <?php echo 'ready' === $cvlms_tjob['status'] ? 'hidden' : ''; ?> data-status="<?php echo esc_attr( (string) $cvlms_tjob['status'] ); ?>">
				<div class="cv:flex cv:items-center cv:justify-between cv:text-xs">
					<span class="cv:font-semibold cv:text-slate-800" data-cvlms-import-current><?php echo 'done' === $cvlms_tjob['status'] ? esc_html__( 'Import finished.', 'cartvai-lms' ) : esc_html__( 'Importing…', 'cartvai-lms' ); ?></span>
					<span class="cv:text-slate-500" data-cvlms-import-percent><?php echo 'done' === $cvlms_tjob['status'] ? '100%' : ''; ?></span>
				</div>
				<div class="cv:h-2 cv:rounded-full cv:bg-slate-100 cv:overflow-hidden"><div class="cv:h-full cv:bg-cartvai-primary cv:transition-all" style="width:<?php echo 'done' === $cvlms_tjob['status'] ? '100' : '0'; ?>%" data-cvlms-import-bar></div></div>
				<p class="cv:text-xs cv:text-amber-700 cv:m-0" data-cvlms-import-keepopen <?php echo 'done' === $cvlms_tjob['status'] ? 'hidden' : ''; ?>><?php esc_html_e( 'Keep this page open until the import finishes. If it stops, reload the page and press Resume.', 'cartvai-lms' ); ?></p>
				<?php if ( 'running' === $cvlms_tjob['status'] ) : ?>
					<button type="button" class="cv-btn cv-btn-secondary cv-btn-sm" data-cvlms-import-resume><?php esc_html_e( 'Resume', 'cartvai-lms' ); ?></button>
				<?php endif; ?>
				<div class="cv:grid cv:grid-cols-2 cv:sm:grid-cols-3 cv:lg:grid-cols-5 cv:gap-2" data-cvlms-import-stats>
					<?php foreach ( (array) ( $cvlms_tjob['stats'] ?? array() ) as $cvlms_k => $cvlms_v ) : ?>
						<div class="cv:rounded-lg cv:bg-slate-50 cv:px-3 cv:py-2"><p class="cv:text-[11px] cv:text-slate-500 cv:m-0"><?php echo esc_html( $cvlms_tlbl[ $cvlms_k ] ?? $cvlms_k ); ?></p><p class="cv:text-sm cv:font-bold cv:text-slate-900 cv:m-0"><?php echo esc_html( number_format_i18n( (int) $cvlms_v ) ); ?></p></div>
					<?php endforeach; ?>
				</div>
				<ul class="cv:text-[11px] cv:text-slate-500 cv:space-y-0.5 cv:m-0 cv:p-0 cv:list-none" data-cvlms-import-log>
					<?php foreach ( array_slice( (array) ( $cvlms_tjob['log'] ?? array() ), -8 ) as $cvlms_line ) : ?>
						<li><?php echo esc_html( $cvlms_line ); ?></li>
					<?php endforeach; ?>
				</ul>
			</div>
			<script type="application/json" data-cvlms-import-labels><?php echo wp_json_encode( $cvlms_tlbl ); ?></script>
		<?php endif; ?>
	</div>
</div>
