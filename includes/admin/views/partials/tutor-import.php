<?php
/**
 * Settings → Tools: import a Tutor LMS export file.
 *
 * @package CartVai_LMS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cvlms_job   = CVLMS_Tutor_Import::job();
$cvlms_error = CVLMS_Tutor_Import::pop_error();
$cvlms_max   = size_format( wp_max_upload_size() );
$cvlms_lbl   = array(
	'courses'            => __( 'Courses', 'cartvai-lms' ),
	'topics'             => __( 'Topics', 'cartvai-lms' ),
	'lessons'            => __( 'Lessons', 'cartvai-lms' ),
	'quizzes'            => __( 'Quizzes', 'cartvai-lms' ),
	'questions'          => __( 'Questions', 'cartvai-lms' ),
	'students_created'   => __( 'New student accounts', 'cartvai-lms' ),
	'students_matched'   => __( 'Existing accounts matched', 'cartvai-lms' ),
	'enrollments'        => __( 'Enrollments', 'cartvai-lms' ),
	'lesson_progress'    => __( 'Completed lessons', 'cartvai-lms' ),
	'attempts'           => __( 'Quiz attempts', 'cartvai-lms' ),
	'reviews'            => __( 'Reviews', 'cartvai-lms' ),
	'certificates'       => __( 'Certificates', 'cartvai-lms' ),
	'skipped_questions'  => __( 'Ungradable questions (hidden)', 'cartvai-lms' ),
	'skipped_existing'   => __( 'Courses already imported', 'cartvai-lms' ),
	'skipped_no_student' => __( 'Rows without a student account', 'cartvai-lms' ),
);
?>
<div class="cv-card" data-cvlms-import>
	<div class="cartvai-card__header">
		<div>
			<h2 class="cv:text-sm cv:font-semibold cv:text-slate-900 cv:m-0"><?php esc_html_e( 'Import a Tutor LMS export file', 'cartvai-lms' ); ?></h2>
			<p class="cv:text-xs cv:text-slate-500 cv:m-0"><?php esc_html_e( 'Move courses, students, enrollments, progress, quiz attempts, reviews and certificates from another site. On the old site use Tutor LMS → Tools → Export with "Keep user data" enabled.', 'cartvai-lms' ); ?></p>
		</div>
	</div>
	<div class="cartvai-card__body cv:space-y-4">
		<?php if ( '' !== $cvlms_error ) : ?>
			<div class="cv:flex cv:items-center cv:gap-2.5 cv:px-3.5 cv:py-2.5 cv:rounded-lg cv:border cv:bg-red-50 cv:border-red-200/80 cv:text-red-900 cv:text-xs" role="alert"><span class="dashicons dashicons-warning cv:text-sm"></span><?php echo esc_html( $cvlms_error ); ?></div>
		<?php endif; ?>

		<?php if ( ! $cvlms_job ) : ?>
			<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cv:flex cv:flex-wrap cv:items-end cv:gap-3">
				<input type="hidden" name="action" value="cvlms_tutor_upload" />
				<?php wp_nonce_field( 'cvlms_tutor_upload' ); ?>
				<div class="cv-form-group cv:m-0!">
					<label class="cv-label" for="cvlms-export-file"><?php esc_html_e( 'Export file (.zip)', 'cartvai-lms' ); ?></label>
					<input id="cvlms-export-file" type="file" name="cvlms_export" accept=".zip,application/zip" required class="cv:text-xs" />
					<p class="cv-form-help">
						<?php
						/* translators: %s: max upload size */
						echo esc_html( sprintf( __( 'Maximum upload size: %s.', 'cartvai-lms' ), $cvlms_max ) );
						?>
					</p>
				</div>
				<button type="submit" class="cv-btn cv-btn-primary"><span class="dashicons dashicons-upload cv:text-sm"></span><?php esc_html_e( 'Upload & check', 'cartvai-lms' ); ?></button>
			</form>

		<?php else : ?>
			<?php
			$cvlms_tot = array(
				'lessons'     => 0,
				'quizzes'     => 0,
				'questions'   => 0,
				'enrollments' => 0,
				'attempts'    => 0,
				'reviews'     => 0,
				'completions' => 0,
				'fv_videos'   => 0,
			);
			foreach ( $cvlms_job['courses'] as $cvlms_c ) {
				foreach ( $cvlms_tot as $cvlms_k => $cvlms_v ) {
					$cvlms_tot[ $cvlms_k ] += (int) ( $cvlms_c[ $cvlms_k ] ?? 0 );
				}
			}
			?>
			<div class="cv:flex cv:flex-wrap cv:items-center cv:justify-between cv:gap-2 cv:px-3.5 cv:py-2.5 cv:rounded-lg cv:bg-slate-50 cv:text-xs cv:text-slate-700">
				<span><span class="dashicons dashicons-media-archive cv:text-sm"></span> <strong><?php echo esc_html( (string) $cvlms_job['file'] ); ?></strong> · <?php echo esc_html( (string) $cvlms_job['site'] ); ?></span>
				<?php if ( 'running' !== $cvlms_job['status'] ) : ?>
					<a class="cv:text-red-600! cv:font-semibold" data-cvlms-confirm="<?php esc_attr_e( 'Remove this uploaded file?', 'cartvai-lms' ); ?>" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=cvlms_tutor_discard' ), 'cvlms_tutor_discard' ) ); ?>"><?php echo 'done' === $cvlms_job['status'] ? esc_html__( 'Clear & import another file', 'cartvai-lms' ) : esc_html__( 'Discard file', 'cartvai-lms' ); ?></a>
				<?php endif; ?>
			</div>

			<?php if ( 'ready' === $cvlms_job['status'] ) : ?>
				<div class="cv-table-wrapper">
					<table class="cv-table">
						<thead><tr>
							<th class="cv:w-8"><input type="checkbox" checked data-cvlms-check-all aria-label="<?php esc_attr_e( 'Select all', 'cartvai-lms' ); ?>" /></th>
							<th><?php esc_html_e( 'Course', 'cartvai-lms' ); ?></th>
							<th><?php esc_html_e( 'Content', 'cartvai-lms' ); ?></th>
							<th><?php esc_html_e( 'Enrollments', 'cartvai-lms' ); ?></th>
							<th><?php esc_html_e( 'Attempts', 'cartvai-lms' ); ?></th>
							<th><?php esc_html_e( 'Reviews', 'cartvai-lms' ); ?></th>
							<th><?php esc_html_e( 'Completions', 'cartvai-lms' ); ?></th>
						</tr></thead>
						<tbody>
						<?php foreach ( $cvlms_job['courses'] as $cvlms_src => $cvlms_c ) : ?>
							<tr>
								<td><input type="checkbox" value="<?php echo esc_attr( (string) $cvlms_src ); ?>" checked data-cvlms-import-course aria-label="<?php echo esc_attr( $cvlms_c['title'] ); ?>" /></td>
								<td><span class="cv:text-sm cv:font-medium cv:text-slate-900"><?php echo esc_html( $cvlms_c['title'] ); ?></span> <?php echo wp_kses_post( CVLMS_Admin::badge( $cvlms_c['status'], 'publish' === $cvlms_c['status'] ? 'success' : 'neutral' ) ); ?></td>
								<td class="cv:text-xs cv:text-slate-600">
									<?php
									/* translators: 1: topics, 2: lessons, 3: quizzes, 4: questions */
									echo esc_html( sprintf( __( '%1$d topics · %2$d lessons · %3$d quizzes · %4$d questions', 'cartvai-lms' ), $cvlms_c['topics'], $cvlms_c['lessons'], $cvlms_c['quizzes'], $cvlms_c['questions'] ) );
									?>
								</td>
								<td class="cv:text-sm"><?php echo esc_html( number_format_i18n( $cvlms_c['enrollments'] ) ); ?></td>
								<td class="cv:text-sm"><?php echo esc_html( number_format_i18n( $cvlms_c['attempts'] ) ); ?></td>
								<td class="cv:text-sm"><?php echo esc_html( number_format_i18n( $cvlms_c['reviews'] ) ); ?></td>
								<td class="cv:text-sm"><?php echo esc_html( number_format_i18n( $cvlms_c['completions'] ) ); ?></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				</div>

				<?php if ( $cvlms_tot['fv_videos'] > 0 ) : ?>
					<div class="cv:flex cv:items-start cv:gap-2.5 cv:px-3.5 cv:py-3 cv:rounded-lg cv:border cv:bg-amber-50 cv:border-amber-200/80 cv:text-amber-900 cv:text-xs">
						<span class="dashicons dashicons-video-alt3 cv:text-sm"></span>
						<span>
							<?php
							/* translators: %d: number of lessons */
							echo esc_html( sprintf( __( '%d lessons use FV Player videos. Tutor\'s export only contains the FV Player ID, not the video address, so these lessons will be imported without a playable video. Add the video URLs in each lesson afterwards.', 'cartvai-lms' ), $cvlms_tot['fv_videos'] ) );
							?>
						</span>
					</div>
				<?php endif; ?>

				<div class="cv:grid cv:grid-cols-1 cv:md:grid-cols-2 cv:gap-2">
					<?php
					$cvlms_opts = array(
						'students'     => array( __( 'Students & enrollments', 'cartvai-lms' ), __( 'Matches existing accounts by email; creates the rest with the "customer" role. No emails are sent.', 'cartvai-lms' ), true ),
						'passwords'    => array( __( 'Keep students\' passwords', 'cartvai-lms' ), __( 'Students log in with the same password as on the old site. Turn off to make them reset it.', 'cartvai-lms' ), true ),
						'progress'     => array( __( 'Lesson progress & quiz attempts', 'cartvai-lms' ), __( 'Completed lessons, quiz scores and answers.', 'cartvai-lms' ), true ),
						'reviews'      => array( __( 'Reviews', 'cartvai-lms' ), __( 'Course ratings and review text.', 'cartvai-lms' ), true ),
						'certificates' => array( __( 'Certificates', 'cartvai-lms' ), __( 'One certificate per completed course; the Tutor certificate ID is kept.', 'cartvai-lms' ), true ),
						'images'       => array( __( 'Download course images', 'cartvai-lms' ), __( 'Copies featured images from the old site into your media library.', 'cartvai-lms' ), true ),
					);
					foreach ( $cvlms_opts as $cvlms_k => $cvlms_o ) :
						?>
						<label class="cv:flex cv:items-start cv:gap-2.5 cv:p-3 cv:rounded-lg cv:border cv:border-slate-200 cv:cursor-pointer">
							<input type="checkbox" class="cv:mt-0.5" data-cvlms-import-opt="<?php echo esc_attr( $cvlms_k ); ?>" <?php checked( $cvlms_o[2] ); ?> />
							<span><span class="cv:block cv:text-xs cv:font-semibold cv:text-slate-900"><?php echo esc_html( $cvlms_o[0] ); ?></span><span class="cv:block cv:text-[11px] cv:text-slate-500"><?php echo esc_html( $cvlms_o[1] ); ?></span></span>
						</label>
					<?php endforeach; ?>
				</div>

				<div class="cv:flex cv:items-start cv:gap-2.5 cv:px-3.5 cv:py-3 cv:rounded-lg cv:border cv:bg-blue-50 cv:border-blue-200/80 cv:text-blue-900 cv:text-xs">
					<span class="dashicons dashicons-info cv:text-sm"></span>
					<span><?php esc_html_e( 'Paid courses are imported without a product, so they show "Enrollment is not open yet" until you link a CartVai product in each course. Imported students keep their access. Running the import again skips anything already imported.', 'cartvai-lms' ); ?></span>
				</div>
				<label class="cv:flex cv:items-center cv:gap-2 cv:text-xs cv:text-slate-700"><input type="checkbox" data-cvlms-import-backup /> <?php esc_html_e( 'I have a recent backup of this site.', 'cartvai-lms' ); ?></label>
				<button type="button" class="cv-btn cv-btn-primary" data-cvlms-import-start disabled><span class="dashicons dashicons-migrate cv:text-sm"></span><?php esc_html_e( 'Start import', 'cartvai-lms' ); ?></button>
			<?php endif; ?>

			<div class="cv:space-y-3" data-cvlms-import-progress <?php echo 'ready' === $cvlms_job['status'] ? 'hidden' : ''; ?> data-status="<?php echo esc_attr( (string) $cvlms_job['status'] ); ?>">
				<div class="cv:flex cv:items-center cv:justify-between cv:text-xs">
					<span class="cv:font-semibold cv:text-slate-800" data-cvlms-import-current><?php echo 'done' === $cvlms_job['status'] ? esc_html__( 'Import finished.', 'cartvai-lms' ) : esc_html__( 'Importing…', 'cartvai-lms' ); ?></span>
					<span class="cv:text-slate-500" data-cvlms-import-percent><?php echo 'done' === $cvlms_job['status'] ? '100%' : ''; ?></span>
				</div>
				<div class="cv:h-2 cv:rounded-full cv:bg-slate-100 cv:overflow-hidden"><div class="cv:h-full cv:bg-cartvai-primary cv:transition-all" style="width:<?php echo 'done' === $cvlms_job['status'] ? '100' : '0'; ?>%" data-cvlms-import-bar></div></div>
				<p class="cv:text-xs cv:text-amber-700 cv:m-0" data-cvlms-import-keepopen <?php echo 'done' === $cvlms_job['status'] ? 'hidden' : ''; ?>><?php esc_html_e( 'Keep this page open until the import finishes. If it stops, reload the page and press Resume.', 'cartvai-lms' ); ?></p>
				<?php if ( 'running' === $cvlms_job['status'] ) : ?>
					<button type="button" class="cv-btn cv-btn-secondary cv-btn-sm" data-cvlms-import-resume><?php esc_html_e( 'Resume', 'cartvai-lms' ); ?></button>
				<?php endif; ?>
				<div class="cv:grid cv:grid-cols-2 cv:sm:grid-cols-3 cv:lg:grid-cols-5 cv:gap-2" data-cvlms-import-stats>
					<?php foreach ( (array) ( $cvlms_job['stats'] ?? array() ) as $cvlms_k => $cvlms_v ) : ?>
						<div class="cv:rounded-lg cv:bg-slate-50 cv:px-3 cv:py-2" data-stat="<?php echo esc_attr( $cvlms_k ); ?>"><p class="cv:text-[11px] cv:text-slate-500 cv:m-0"><?php echo esc_html( $cvlms_lbl[ $cvlms_k ] ?? $cvlms_k ); ?></p><p class="cv:text-sm cv:font-bold cv:text-slate-900 cv:m-0"><?php echo esc_html( number_format_i18n( (int) $cvlms_v ) ); ?></p></div>
					<?php endforeach; ?>
				</div>
				<ul class="cv:text-[11px] cv:text-slate-500 cv:space-y-0.5 cv:m-0 cv:p-0 cv:list-none" data-cvlms-import-log>
					<?php foreach ( array_slice( (array) ( $cvlms_job['log'] ?? array() ), -8 ) as $cvlms_line ) : ?>
						<li><?php echo esc_html( $cvlms_line ); ?></li>
					<?php endforeach; ?>
				</ul>
			</div>
			<script type="application/json" data-cvlms-import-labels><?php echo wp_json_encode( $cvlms_lbl ); ?></script>
		<?php endif; ?>
	</div>
</div>
