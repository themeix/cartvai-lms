<?php
/**
 * LMS dashboard.
 *
 * @package CartVai_LMS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cvlms_scope    = CVLMS_Permissions::managed_course_ids();
$cvlms_kpi      = CVLMS_Admin_Reports::kpis( $cvlms_scope );
$cvlms_series   = CVLMS_Admin_Reports::enrollment_series( $cvlms_scope, 30 );
$cvlms_top      = CVLMS_Admin_Reports::top_courses( $cvlms_scope, 6 );
$cvlms_activity = CVLMS_Admin_Reports::activity( $cvlms_scope, 8 );
$cvlms_open_qa  = CVLMS_Settings::get( 'qa_enabled' ) ? CVLMS_Engagement::count_unanswered( $cvlms_scope ) : 0;
$cvlms_pending  = CVLMS_Engagement::query_reviews(
	array(
		'course_ids' => $cvlms_scope,
		'status'     => 'pending',
		'per_page'   => 1,
	)
)['total'];

$cvlms_actions = array(
	array(
		'label' => __( 'View catalog', 'cartvai-lms' ),
		'url'   => (string) get_post_type_archive_link( 'cvlms_course' ),
		'icon'  => 'dashicons-external',
		'target' => true,
	),
);
if ( current_user_can( 'edit_cvlms_courses' ) ) {
	$cvlms_actions[] = array(
		'label'   => __( 'New course', 'cartvai-lms' ),
		'url'     => admin_url( 'post-new.php?post_type=cvlms_course' ),
		'icon'    => 'dashicons-plus-alt2',
		'primary' => true,
	);
}

CVLMS_Admin::header(
	__( 'LMS Dashboard', 'cartvai-lms' ),
	null === $cvlms_scope ? __( 'An overview of your courses, students and learning activity.', 'cartvai-lms' ) : __( 'An overview of your own courses and students.', 'cartvai-lms' ),
	'dashicons-welcome-learn-more',
	$cvlms_actions
);

$cvlms_cards = array(
	array( __( 'Active students', 'cartvai-lms' ), number_format_i18n( $cvlms_kpi['students'] ), 'dashicons-groups', 'cv:bg-blue-50 cv:text-blue-600', sprintf( /* translators: %s: number of learners */ __( '%s active in last 7 days', 'cartvai-lms' ), number_format_i18n( $cvlms_kpi['active_7'] ) ), 'neutral' ),
	array( __( 'New enrollments', 'cartvai-lms' ), number_format_i18n( $cvlms_kpi['new_30'] ), 'dashicons-chart-line', 'cv:bg-emerald-50 cv:text-emerald-600', sprintf( /* translators: %s: percent change */ __( '%s vs previous 30 days', 'cartvai-lms' ), ( $cvlms_kpi['trend'] >= 0 ? '+' : '' ) . $cvlms_kpi['trend'] . '%' ), $cvlms_kpi['trend'] >= 0 ? 'success' : 'danger' ),
	array( __( 'Published courses', 'cartvai-lms' ), number_format_i18n( $cvlms_kpi['courses'] ), 'dashicons-book-alt', 'cv:bg-violet-50 cv:text-violet-600', __( 'Live in your catalog', 'cartvai-lms' ), 'neutral' ),
	array( __( 'Certificates issued', 'cartvai-lms' ), number_format_i18n( $cvlms_kpi['certs'] ), 'dashicons-awards', 'cv:bg-amber-50 cv:text-amber-600', sprintf( /* translators: %s: pass rate */ __( '%s quiz pass rate', 'cartvai-lms' ), $cvlms_kpi['pass_rate'] . '%' ), 'info' ),
);
?>
<div class="cv:grid cv:grid-cols-1 cv:sm:grid-cols-2 cv:xl:grid-cols-4 cv:gap-4">
	<?php foreach ( $cvlms_cards as $cvlms_card ) : ?>
		<div class="cv-card cv:p-4.5 cv:flex cv:flex-col cv:gap-3">
			<div class="cv:flex cv:items-start cv:justify-between cv:gap-3">
				<div>
					<p class="cv:text-[11px] cv:font-semibold cv:uppercase cv:tracking-wider cv:text-slate-500 cv:m-0"><?php echo esc_html( $cvlms_card[0] ); ?></p>
					<p class="cv:text-2xl cv:font-bold cv:text-slate-900 cv:mt-1 cv:m-0"><?php echo esc_html( $cvlms_card[1] ); ?></p>
				</div>
				<span class="cv:w-10 cv:h-10 cv:rounded-xl <?php echo esc_attr( $cvlms_card[3] ); ?> cv:flex cv:items-center cv:justify-center cv:shrink-0"><span class="dashicons <?php echo esc_attr( $cvlms_card[2] ); ?>"></span></span>
			</div>
			<div><?php echo wp_kses_post( CVLMS_Admin::badge( $cvlms_card[4], $cvlms_card[5] ) ); ?></div>
		</div>
	<?php endforeach; ?>
</div>

<?php if ( $cvlms_open_qa > 0 || $cvlms_pending > 0 ) : ?>
	<div class="cv:flex cv:flex-wrap cv:gap-3">
		<?php if ( $cvlms_open_qa > 0 ) : ?>
			<a href="<?php echo esc_url( CVLMS_Admin::url( 'cvlms-qa', array( 'status' => 'unanswered' ) ) ); ?>" class="cv:flex cv:items-center cv:gap-2 cv:px-3.5 cv:py-2.5 cv:rounded-lg cv:border cv:border-amber-200 cv:bg-amber-50 cv:text-amber-900 cv:text-xs cv:font-semibold">
				<span class="dashicons dashicons-format-chat cv:text-sm"></span>
				<?php
				/* translators: %s: number of questions. */
				echo esc_html( sprintf( _n( '%s question waiting for an answer', '%s questions waiting for an answer', $cvlms_open_qa, 'cartvai-lms' ), number_format_i18n( $cvlms_open_qa ) ) );
				?>
			</a>
		<?php endif; ?>
		<?php if ( $cvlms_pending > 0 ) : ?>
			<a href="<?php echo esc_url( CVLMS_Admin::url( 'cvlms-reviews', array( 'status' => 'pending' ) ) ); ?>" class="cv:flex cv:items-center cv:gap-2 cv:px-3.5 cv:py-2.5 cv:rounded-lg cv:border cv:border-blue-200 cv:bg-blue-50 cv:text-blue-900 cv:text-xs cv:font-semibold">
				<span class="dashicons dashicons-star-half cv:text-sm"></span>
				<?php
				/* translators: %s: number of reviews. */
				echo esc_html( sprintf( _n( '%s review pending approval', '%s reviews pending approval', $cvlms_pending, 'cartvai-lms' ), number_format_i18n( $cvlms_pending ) ) );
				?>
			</a>
		<?php endif; ?>
	</div>
<?php endif; ?>

<div class="cv-card">
	<div class="cartvai-card__header">
		<div>
			<h2 class="cv:text-sm cv:font-semibold cv:text-slate-900 cv:m-0"><?php esc_html_e( 'Enrollments', 'cartvai-lms' ); ?></h2>
			<p class="cv:text-xs cv:text-slate-500 cv:m-0"><?php esc_html_e( 'New enrollments per day, last 30 days', 'cartvai-lms' ); ?></p>
		</div>
		<span class="cv:text-xs cv:font-semibold cv:text-slate-700"><?php echo esc_html( sprintf( /* translators: %s: total */ __( 'Total: %s', 'cartvai-lms' ), number_format_i18n( array_sum( $cvlms_series ) ) ) ); ?></span>
	</div>
	<div class="cartvai-card__body">
		<?php
		$cvlms_max  = max( 1, max( $cvlms_series ) );
		$cvlms_w    = 900;
		$cvlms_h    = 180;
		$cvlms_bw   = $cvlms_w / count( $cvlms_series );
		$cvlms_i    = 0;
		$cvlms_ticks = array( 0, (int) ceil( $cvlms_max / 2 ), $cvlms_max );
		?>
		<div class="cv:flex cv:gap-2">
			<div class="cv:flex cv:flex-col cv:justify-between cv:text-[10px] cv:text-slate-400 cv:text-right cv:pb-5 cv:w-6" aria-hidden="true">
				<?php foreach ( array_reverse( $cvlms_ticks ) as $cvlms_tick ) : ?>
					<span><?php echo esc_html( number_format_i18n( $cvlms_tick ) ); ?></span>
				<?php endforeach; ?>
			</div>
			<div class="cv:flex-1 cv:min-w-0">
				<svg viewBox="0 0 <?php echo (int) $cvlms_w; ?> <?php echo (int) $cvlms_h; ?>" preserveAspectRatio="none" class="cv:w-full cv:h-44 cv:block" role="img" aria-label="<?php esc_attr_e( 'Enrollments per day', 'cartvai-lms' ); ?>">
					<line x1="0" y1="<?php echo (int) ( $cvlms_h / 2 ); ?>" x2="<?php echo (int) $cvlms_w; ?>" y2="<?php echo (int) ( $cvlms_h / 2 ); ?>" stroke="#f1f5f9" stroke-width="1" />
					<line x1="0" y1="<?php echo (int) $cvlms_h - 1; ?>" x2="<?php echo (int) $cvlms_w; ?>" y2="<?php echo (int) $cvlms_h - 1; ?>" stroke="#e2e8f0" stroke-width="1" />
					<?php foreach ( $cvlms_series as $cvlms_day => $cvlms_val ) : ?>
						<?php
						$cvlms_bh = $cvlms_val > 0 ? max( 3, ( $cvlms_val / $cvlms_max ) * ( $cvlms_h - 8 ) ) : 0;
						$cvlms_x  = $cvlms_i * $cvlms_bw + $cvlms_bw * 0.18;
						++$cvlms_i;
						?>
						<rect x="<?php echo esc_attr( (string) round( $cvlms_x, 2 ) ); ?>" y="<?php echo esc_attr( (string) round( $cvlms_h - $cvlms_bh, 2 ) ); ?>" width="<?php echo esc_attr( (string) round( $cvlms_bw * 0.64, 2 ) ); ?>" height="<?php echo esc_attr( (string) round( $cvlms_bh, 2 ) ); ?>" rx="3" fill="#2563eb" opacity="<?php echo $cvlms_val > 0 ? '0.9' : '0'; ?>"><title><?php echo esc_html( wp_date( get_option( 'date_format' ), strtotime( $cvlms_day . ' 12:00:00 UTC' ) ) . ': ' . number_format_i18n( $cvlms_val ) ); ?></title></rect>
					<?php endforeach; ?>
				</svg>
				<div class="cv:flex cv:justify-between cv:text-[10px] cv:text-slate-400 cv:mt-1.5">
					<?php
					$cvlms_keys = array_keys( $cvlms_series );
					foreach ( array( $cvlms_keys[0], $cvlms_keys[ (int) floor( count( $cvlms_keys ) / 2 ) ], end( $cvlms_keys ) ) as $cvlms_label_day ) :
						?>
						<span><?php echo esc_html( wp_date( 'M j', strtotime( $cvlms_label_day . ' 12:00:00 UTC' ) ) ); ?></span>
					<?php endforeach; ?>
				</div>
			</div>
		</div>
	</div>
</div>

<div class="cv:grid cv:grid-cols-1 cv:xl:grid-cols-2 cv:gap-4">
	<div class="cv-card">
		<div class="cartvai-card__header">
			<h2 class="cv:text-sm cv:font-semibold cv:text-slate-900 cv:m-0"><?php esc_html_e( 'Top courses', 'cartvai-lms' ); ?></h2>
			<a class="cv:text-xs cv:font-semibold cv:text-cartvai-primary!" href="<?php echo esc_url( admin_url( 'edit.php?post_type=cvlms_course' ) ); ?>"><?php esc_html_e( 'All courses', 'cartvai-lms' ); ?> &rarr;</a>
		</div>
		<div class="cartvai-card__body cv:space-y-3.5">
			<?php if ( empty( $cvlms_top ) ) : ?>
				<p class="cv:text-sm cv:text-slate-500 cv:m-0"><?php esc_html_e( 'No published courses yet.', 'cartvai-lms' ); ?></p>
			<?php endif; ?>
			<?php
			$cvlms_top_max = max( 1, (int) ( $cvlms_top[0]->students ?? 1 ) );
			foreach ( $cvlms_top as $cvlms_c ) :
				$cvlms_rating = CVLMS_Helpers::get_course_rating( (int) $cvlms_c->ID );
				?>
				<div>
					<div class="cv:flex cv:items-center cv:justify-between cv:gap-3 cv:mb-1.5">
						<a href="<?php echo esc_url( CVLMS_Admin::url( 'cvlms-students', array( 'course_id' => $cvlms_c->ID ) ) ); ?>" class="cv:text-sm cv:font-medium cv:text-slate-800 cv:truncate cv:hover:text-cartvai-primary"><?php echo esc_html( (string) $cvlms_c->post_title ); ?></a>
						<span class="cv:text-xs cv:text-slate-500 cv:whitespace-nowrap">
							<?php if ( $cvlms_rating['count'] > 0 ) : ?>
								<span class="cv:text-amber-500">★</span> <?php echo esc_html( number_format_i18n( $cvlms_rating['average'], 1 ) ); ?> ·
							<?php endif; ?>
							<?php
							/* translators: %s: number of students. */
							echo esc_html( sprintf( _n( '%s student', '%s students', (int) $cvlms_c->students, 'cartvai-lms' ), number_format_i18n( (int) $cvlms_c->students ) ) );
							?>
						</span>
					</div>
					<div class="cv:h-1.5 cv:rounded-full cv:bg-slate-100 cv:overflow-hidden"><div class="cv:h-full cv:rounded-full cv:bg-cartvai-primary" style="width: <?php echo esc_attr( (string) round( ( (int) $cvlms_c->students / $cvlms_top_max ) * 100 ) ); ?>%"></div></div>
				</div>
			<?php endforeach; ?>
		</div>
	</div>

	<div class="cv-card">
		<div class="cartvai-card__header">
			<h2 class="cv:text-sm cv:font-semibold cv:text-slate-900 cv:m-0"><?php esc_html_e( 'Recent activity', 'cartvai-lms' ); ?></h2>
		</div>
		<ul class="cv:divide-y cv:divide-slate-100 cv:m-0 cv:p-0 cv:list-none">
			<?php if ( empty( $cvlms_activity ) ) : ?>
				<li class="cv:px-5 cv:py-6 cv:text-sm cv:text-slate-500"><?php esc_html_e( 'No activity yet.', 'cartvai-lms' ); ?></li>
			<?php endif; ?>
			<?php
			$cvlms_types = array(
				'enroll'    => array( 'dashicons-plus-alt', 'cv:bg-blue-50 cv:text-blue-600', __( 'enrolled in', 'cartvai-lms' ) ),
				'quiz_pass' => array( 'dashicons-yes', 'cv:bg-emerald-50 cv:text-emerald-600', __( 'passed', 'cartvai-lms' ) ),
				'quiz_fail' => array( 'dashicons-no-alt', 'cv:bg-red-50 cv:text-red-600', __( 'failed', 'cartvai-lms' ) ),
				'cert'      => array( 'dashicons-awards', 'cv:bg-amber-50 cv:text-amber-600', __( 'earned a certificate for', 'cartvai-lms' ) ),
			);
			foreach ( $cvlms_activity as $cvlms_ev ) :
				$cvlms_t = $cvlms_types[ $cvlms_ev['type'] ];
				?>
				<li class="cv:flex cv:items-center cv:gap-3 cv:px-5 cv:py-3 cv:m-0">
					<span class="cv:w-8 cv:h-8 cv:rounded-lg <?php echo esc_attr( $cvlms_t[1] ); ?> cv:flex cv:items-center cv:justify-center cv:shrink-0"><span class="dashicons <?php echo esc_attr( $cvlms_t[0] ); ?> cv:text-base"></span></span>
					<p class="cv:text-xs cv:text-slate-600 cv:m-0 cv:flex-1 cv:min-w-0">
						<a class="cv:font-semibold cv:text-slate-900" href="<?php echo esc_url( CVLMS_Admin::url( 'cvlms-students', array( 'student' => $cvlms_ev['uid'] ) ) ); ?>"><?php echo esc_html( $cvlms_ev['user'] ?: CVLMS_Helpers::user_name( $cvlms_ev['uid'] ) ); ?></a>
						<?php echo esc_html( $cvlms_t[2] ); ?>
						<span class="cv:font-medium cv:text-slate-800"><?php echo esc_html( $cvlms_ev['course'] ); ?></span>
					</p>
					<span class="cv:text-[11px] cv:text-slate-400 cv:whitespace-nowrap">
					<?php
					/* translators: %s: human time difference. */
					echo esc_html( sprintf( __( '%s ago', 'cartvai-lms' ), human_time_diff( (int) $cvlms_ev['time'], (int) current_time( 'timestamp' ) ) ) ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- compared with local MySQL times.
					?>
					</span>
				</li>
			<?php endforeach; ?>
		</ul>
	</div>
</div>
<?php
CVLMS_Admin::footer();
