<?php
/**
 * CartVai Ecommerce Account Dashboard LMS Tabs, Shortcodes & Frontend Instructor/Student Hub.
 *
 * @package CartVai_LMS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CBLMS_CartVai_Integration {

	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register_account_tabs' ), 20 );
		add_action( 'init', array( __CLASS__, 'register_shortcodes' ), 25 );
		add_action( 'wp_ajax_cblms_save_frontend_profile', array( __CLASS__, 'ajax_save_frontend_profile' ) );
		add_action( 'wp_ajax_cblms_create_frontend_course', array( __CLASS__, 'ajax_create_frontend_course' ) );
	}

	/**
	 * Register student, instructor, and admin tabs inside CartVai My Account.
	 */
	public static function register_account_tabs(): void {
		if ( ! class_exists( 'CARTVAI_Account' ) || ! method_exists( 'CARTVAI_Account', 'register_tab' ) ) {
			return;
		}

		CARTVAI_Account::register_tab(
			'courses',
			array(
				'label'    => __( 'আমার কোর্সসমূহ', 'cartvai-lms' ),
				'icon'     => 'dashicons-welcome-learn-more',
				'priority' => 15,
				'badge'    => static function ( $user ) {
					$uid = is_object( $user ) ? (int) $user->ID : get_current_user_id();
					return count( CBLMS_Enrollment::get_user_course_ids( $uid ) );
				},
				'callback' => array( __CLASS__, 'render_my_courses_tab' ),
			)
		);

		CARTVAI_Account::register_tab(
			'quiz-attempts',
			array(
				'label'    => __( 'কুইজ ফলাফল', 'cartvai-lms' ),
				'icon'     => 'dashicons-clipboard',
				'priority' => 16,
				'callback' => array( __CLASS__, 'render_quiz_attempts_tab' ),
			)
		);

		CARTVAI_Account::register_tab(
			'certificates',
			array(
				'label'    => __( 'সার্টিফিকেট', 'cartvai-lms' ),
				'icon'     => 'dashicons-awards',
				'priority' => 17,
				'callback' => array( __CLASS__, 'render_certificates_tab' ),
			)
		);

		CARTVAI_Account::register_tab(
			'lms-qa',
			array(
				'label'    => __( 'কোর্স প্রশ্নোত্তর', 'cartvai-lms' ),
				'icon'     => 'dashicons-format-chat',
				'priority' => 18,
				'callback' => array( __CLASS__, 'render_qa_tab' ),
			)
		);

		CARTVAI_Account::register_tab(
			'lms-reviews',
			array(
				'label'    => __( 'কোর্স রিভিউ', 'cartvai-lms' ),
				'icon'     => 'dashicons-star-filled',
				'priority' => 19,
				'callback' => array( __CLASS__, 'render_reviews_tab' ),
			)
		);

		CARTVAI_Account::register_tab(
			'instructor-hub',
			array(
				'label'    => current_user_can( 'manage_options' ) ? __( 'LMS ম্যানেজমেন্ট', 'cartvai-lms' ) : __( 'ইনস্ট্রাক্টর প্যানেল', 'cartvai-lms' ),
				'icon'     => 'dashicons-businessman',
				'priority' => 20,
				'callback' => array( __CLASS__, 'render_instructor_admin_tab' ),
			)
		);
	}

	/**
	 * Register pure CartVai LMS shortcodes.
	 */
	public static function register_shortcodes(): void {
		add_shortcode( 'cartvai_courses', array( __CLASS__, 'shortcode_courses_grid' ) );
		add_shortcode( 'cartvai_my_courses', array( __CLASS__, 'shortcode_my_courses' ) );
		add_shortcode( 'cartvai_lms_login', array( __CLASS__, 'shortcode_login' ) );
		add_shortcode( 'cartvai_lms_instructor', array( __CLASS__, 'shortcode_instructor_profile' ) );
	}

	/**
	 * Render My Courses tab inside CartVai Account.
	 */
	public static function render_my_courses_tab( $current_user = null ): void {
		$user_id    = is_object( $current_user ) ? (int) $current_user->ID : get_current_user_id();
		$course_ids = CBLMS_Enrollment::get_user_course_ids( $user_id );

		CartVai_LMS::enqueue_frontend_assets();

		echo '<div class="cblms-account-courses">';
		echo '<h3 class="cblms-section-title">' . esc_html__( 'আপনার এনরোল করা কোর্সসমূহ', 'cartvai-lms' ) . '</h3>';

		if ( empty( $course_ids ) ) {
			echo '<div class="cblms-empty-box">';
			echo '<p>' . esc_html__( 'আপনি এখনো কোনো কোর্সে এনরোল করেননি।', 'cartvai-lms' ) . '</p>';
			echo '<a class="cblms-btn cblms-btn-primary" href="' . esc_url( get_post_type_archive_link( 'cv_course' ) ?: home_url( '/courses/' ) ) . '">' . esc_html__( 'কোর্সসমূহ দেখুন', 'cartvai-lms' ) . '</a>';
			echo '</div></div>';
			return;
		}

		echo '<div class="cblms-grid cblms-grid-2">';
		foreach ( $course_ids as $cid ) {
			$course = get_post( $cid );
			if ( ! $course ) {
				continue;
			}
			$stats     = CBLMS_Helpers::get_course_stats( $cid );
			$thumb     = get_the_post_thumbnail_url( $cid, 'medium_large' );
			$start_url = CBLMS_Helpers::get_first_item_url( $cid );
			?>
			<article class="cblms-card">
				<?php if ( $thumb ) : ?>
					<a href="<?php echo esc_url( $start_url ); ?>" class="cblms-card-thumb">
						<img src="<?php echo esc_url( $thumb ); ?>" alt="<?php echo esc_attr( $course->post_title ); ?>" loading="lazy" />
					</a>
				<?php endif; ?>
				<div class="cblms-card-body">
					<h4 class="cblms-card-title"><a href="<?php echo esc_url( get_permalink( $cid ) ); ?>"><?php echo esc_html( $course->post_title ); ?></a></h4>
					<div class="cblms-card-meta">
						<span><?php echo esc_html( $stats['lessons'] . ' টি লেসন' ); ?></span>
						<?php if ( $stats['quizzes'] > 0 ) : ?>
							<span><?php echo esc_html( $stats['quizzes'] . ' টি কুইজ' ); ?></span>
						<?php endif; ?>
					</div>
					<div class="cblms-card-actions">
						<a href="<?php echo esc_url( $start_url ); ?>" class="cblms-btn cblms-btn-primary cblms-btn-full">
							<?php esc_html_e( 'ক্লাস শুরু করুন →', 'cartvai-lms' ); ?>
						</a>
						<a href="<?php echo esc_url( add_query_arg( array( 'tab' => 'lms-reviews', 'review_course' => $cid ), remove_query_arg( array( 'view', 'cblms_page' ) ) ) ); ?>" class="cblms-btn cblms-btn-outline cblms-btn-full">
							<?php esc_html_e( 'রিভিউ দিন / আপডেট করুন', 'cartvai-lms' ); ?>
						</a>
						<button type="button" class="cblms-btn cblms-btn-outline cblms-btn-full cblms-issue-cert-btn" data-course-id="<?php echo esc_attr( (string) $cid ); ?>">
							<?php esc_html_e( 'সার্টিফিকেট নিন', 'cartvai-lms' ); ?>
						</button>
					</div>
				</div>
			</article>
			<?php
		}
		echo '</div></div>';
	}

	/**
	 * Render Quiz Attempts tab inside CartVai My Account (with pagination & detail view).
	 */
	public static function render_quiz_attempts_tab( $current_user = null ): void {
		$uid       = is_object( $current_user ) ? (int) $current_user->ID : get_current_user_id();
		$is_staff  = CBLMS_Helpers::is_instructor( $uid );
		$view_all  = $is_staff && ! empty( $_GET['view'] ) && 'all' === sanitize_key( wp_unslash( $_GET['view'] ) );
		$paged     = max( 1, absint( $_GET['cblms_page'] ?? 1 ) );
		$res_flt   = isset( $_GET['res'] ) ? sanitize_key( wp_unslash( $_GET['res'] ) ) : '';
		$per_page  = 15;

		CartVai_LMS::enqueue_frontend_assets();

		$data = CBLMS_Quizzes::query_attempts(
			array(
				'user_id'  => $view_all ? 0 : $uid,
				'result'   => $res_flt,
				'per_page' => $per_page,
				'paged'    => $paged,
			)
		);
		?>
		<div class="cblms-account-panel">
			<div class="cblms-panel-head">
				<h3 class="cblms-section-title"><?php esc_html_e( 'কুইজ ফলাফল ও অ্যাটেম্পটস', 'cartvai-lms' ); ?></h3>
				<?php if ( $is_staff ) : ?>
					<div class="cblms-tab-pills">
						<a class="cblms-btn <?php echo ! $view_all ? 'cblms-btn-primary' : 'cblms-btn-outline'; ?>" href="<?php echo esc_url( remove_query_arg( array( 'view', 'cblms_page' ) ) ); ?>"><?php esc_html_e( 'আমার কুইজ', 'cartvai-lms' ); ?></a>
						<a class="cblms-btn <?php echo $view_all ? 'cblms-btn-primary' : 'cblms-btn-outline'; ?>" href="<?php echo esc_url( add_query_arg( array( 'view' => 'all', 'cblms_page' => 1 ) ) ); ?>"><?php esc_html_e( 'সকল শিক্ষার্থীর ফলাফল', 'cartvai-lms' ); ?></a>
					</div>
				<?php endif; ?>
			</div>

			<?php if ( empty( $data['rows'] ) ) : ?>
				<div class="cblms-empty-box"><p><?php esc_html_e( 'এখনো কোনো কুইজ অ্যাটেম্পট পাওয়া যায়নি।', 'cartvai-lms' ); ?></p></div>
			<?php else : ?>
				<div class="cblms-table-wrap">
					<table class="cblms-table">
						<thead>
							<tr>
								<th><?php esc_html_e( 'কুইজ', 'cartvai-lms' ); ?></th>
								<?php if ( $view_all ) : ?>
									<th><?php esc_html_e( 'শিক্ষার্থী', 'cartvai-lms' ); ?></th>
								<?php endif; ?>
								<th><?php esc_html_e( 'অ্যাটেম্পট', 'cartvai-lms' ); ?></th>
								<th><?php esc_html_e( 'নম্বর', 'cartvai-lms' ); ?></th>
								<th><?php esc_html_e( 'ফলাফল', 'cartvai-lms' ); ?></th>
								<th><?php esc_html_e( 'তারিখ', 'cartvai-lms' ); ?></th>
								<th><?php esc_html_e( 'বিস্তারিত', 'cartvai-lms' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $data['rows'] as $row ) : ?>
								<tr>
									<td>
										<strong><?php echo esc_html( $row->quiz_title ?: '#' . $row->quiz_id ); ?></strong>
										<?php if ( $row->course_title ) : ?>
											<br /><small class="cblms-muted"><?php echo esc_html( $row->course_title ); ?></small>
										<?php endif; ?>
									</td>
									<?php if ( $view_all ) : ?>
										<td><?php echo esc_html( ( $row->display_name ?: 'User #' . $row->user_id ) ); ?></td>
									<?php endif; ?>
									<td><span class="cblms-count-badge"><?php echo esc_html( $row->student_attempt_count . ' বার' ); ?></span></td>
									<td>
										<?php echo esc_html( $row->earned_marks . ' / ' . $row->total_marks ); ?>
										<?php if ( '' !== trim( wp_strip_all_tags( (string) ( $row->instructor_feedback ?? '' ) ) ) ) : ?>
											<br /><span class="cblms-feedback-chip"><?php esc_html_e( 'ইনস্ট্রাক্টর ফিডব্যাক রয়েছে', 'cartvai-lms' ); ?></span>
										<?php endif; ?>
									</td>
									<td><span class="cblms-pill <?php echo 'pass' === $row->result ? 'is-pass' : 'is-fail'; ?>"><?php echo 'pass' === $row->result ? esc_html__( 'পাস', 'cartvai-lms' ) : esc_html__( 'ফেল', 'cartvai-lms' ); ?></span></td>
									<td><?php echo esc_html( mysql2date( 'd M Y', $row->ended_at ) ); ?></td>
									<td><button type="button" class="cblms-btn cblms-btn-outline cblms-attempt-detail-btn" data-attempt-id="<?php echo esc_attr( (string) $row->attempt_id ); ?>"><?php esc_html_e( 'দেখুন', 'cartvai-lms' ); ?></button></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>

				<?php self::render_frontend_pagination( $data['total'], $per_page, $paged ); ?>
			<?php endif; ?>
		</div>
		<div id="cblms-attempt-modal" class="cblms-modal" hidden>
			<div class="cblms-modal-card cblms-modal-card-wide">
				<div class="cblms-modal-head">
					<h3><?php esc_html_e( 'কুইজ ফলাফল ও পর্যালোচনা', 'cartvai-lms' ); ?></h3>
					<button type="button" class="cblms-modal-close" id="cblms-modal-close">✕</button>
				</div>
				<div id="cblms-modal-body" class="cblms-modal-body"></div>
			</div>
		</div>
		<?php
	}

	/**
	 * Render Certificates tab inside CartVai My Account.
	 */
	public static function render_certificates_tab( $current_user = null ): void {
		$uid   = is_object( $current_user ) ? (int) $current_user->ID : get_current_user_id();
		$certs = CBLMS_Engagement::get_user_certificates( $uid );
		CartVai_LMS::enqueue_frontend_assets();
		?>
		<div class="cblms-account-panel">
			<h3 class="cblms-section-title"><?php esc_html_e( 'আমার সার্টিফিকেটসমূহ', 'cartvai-lms' ); ?></h3>
			<?php if ( empty( $certs ) ) : ?>
				<div class="cblms-empty-box"><p><?php esc_html_e( 'আপনার কোনো সার্টিফিকেট এখনো ইস্যু হয়নি। "আমার কোর্সসমূহ" থেকে সার্টিফিকেট জেনারেট করতে পারবেন।', 'cartvai-lms' ); ?></p></div>
			<?php else : ?>
				<div class="cblms-table-wrap">
					<table class="cblms-table">
						<thead>
							<tr>
								<th><?php esc_html_e( 'কোর্স', 'cartvai-lms' ); ?></th>
								<th><?php esc_html_e( 'কোড', 'cartvai-lms' ); ?></th>
								<th><?php esc_html_e( 'তারিখ', 'cartvai-lms' ); ?></th>
								<th><?php esc_html_e( 'অ্যাকশন', 'cartvai-lms' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $certs as $c ) : ?>
								<tr>
									<td><strong><?php echo esc_html( $c->course_title ?: '#' . $c->course_id ); ?></strong></td>
									<td><code><?php echo esc_html( $c->cert_code ); ?></code></td>
									<td><?php echo esc_html( mysql2date( 'd M Y', $c->issued_at ) ); ?></td>
									<td>
										<a target="_blank" class="cblms-btn cblms-btn-primary" href="<?php echo esc_url( add_query_arg( 'cblms_cert', $c->cert_code, home_url( '/' ) ) ); ?>">
											<?php esc_html_e( 'দেখুন / প্রিন্ট', 'cartvai-lms' ); ?>
										</a>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Render Course Q&A tab inside CartVai My Account.
	 */
	public static function render_qa_tab( $current_user = null ): void {
		$uid      = is_object( $current_user ) ? (int) $current_user->ID : get_current_user_id();
		$is_staff = CBLMS_Helpers::is_instructor( $uid );
		$paged    = max( 1, absint( $_GET['cblms_page'] ?? 1 ) );
		$cids     = CBLMS_Enrollment::get_user_course_ids( $uid );
		$qa       = CBLMS_Engagement::query_qa(
			array(
				'user_id'  => $is_staff ? 0 : $uid,
				'per_page' => 10,
				'paged'    => $paged,
			)
		);
		CartVai_LMS::enqueue_frontend_assets();
		?>
		<div class="cblms-account-panel">
			<h3 class="cblms-section-title"><?php esc_html_e( 'কোর্স প্রশ্নোত্তর (Q&A)', 'cartvai-lms' ); ?></h3>
			<?php if ( ! empty( $cids ) ) : ?>
				<form class="cblms-qa-form cblms-box" id="cblms-qa-form">
					<h4><?php esc_html_e( 'নতুন প্রশ্ন করুন', 'cartvai-lms' ); ?></h4>
					<div class="cblms-form-row">
						<select name="course_id" required>
							<?php foreach ( $cids as $cid ) : ?>
								<option value="<?php echo esc_attr( (string) $cid ); ?>"><?php echo esc_html( get_the_title( $cid ) ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
					<div class="cblms-form-row">
						<input type="text" name="title" placeholder="<?php esc_attr_e( 'প্রশ্নের শিরোনাম', 'cartvai-lms' ); ?>" required />
					</div>
					<div class="cblms-form-row">
						<textarea name="content" rows="3" placeholder="<?php esc_attr_e( 'বিস্তারিত লিখুন...', 'cartvai-lms' ); ?>" required></textarea>
					</div>
					<button type="submit" class="cblms-btn cblms-btn-primary"><?php esc_html_e( 'প্রশ্ন পাঠান', 'cartvai-lms' ); ?></button>
				</form>
			<?php endif; ?>

			<?php if ( empty( $qa['rows'] ) ) : ?>
				<p><?php esc_html_e( 'কোনো প্রশ্ন পাওয়া যায়নি।', 'cartvai-lms' ); ?></p>
			<?php else : ?>
				<?php foreach ( $qa['rows'] as $q ) : ?>
					<div class="cblms-qa-card">
						<div class="cblms-qa-meta">
							<strong><?php echo esc_html( $q->title ?: $q->course_title ); ?></strong>
							<span><?php echo esc_html( ( $q->display_name ?: 'Student' ) . ' • ' . mysql2date( 'd M Y', $q->created_at ) ); ?></span>
						</div>
						<p><?php echo esc_html( $q->content ); ?></p>
						<?php foreach ( $q->replies as $r ) : ?>
							<div class="cblms-qa-reply">
								<strong><?php echo esc_html( $r->display_name ?: 'Instructor' ); ?>:</strong>
								<span><?php echo esc_html( $r->content ); ?></span>
							</div>
						<?php endforeach; ?>
						<?php if ( $is_staff ) : ?>
							<form class="cblms-qa-reply-form" data-parent-id="<?php echo esc_attr( (string) $q->id ); ?>">
								<input type="text" name="content" placeholder="<?php esc_attr_e( 'উত্তর লিখুন...', 'cartvai-lms' ); ?>" required />
								<button type="submit" class="cblms-btn cblms-btn-outline"><?php esc_html_e( 'রিপ্লাই', 'cartvai-lms' ); ?></button>
							</form>
						<?php endif; ?>
					</div>
				<?php endforeach; ?>
				<?php self::render_frontend_pagination( $qa['total'], 10, $paged ); ?>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Render Course Reviews tab (Student submit/edit + Staff/Admin review moderation) inside CartVai Account.
	 */
	public static function render_reviews_tab( $current_user = null ): void {
		$uid           = is_object( $current_user ) ? (int) $current_user->ID : get_current_user_id();
		$is_staff      = CBLMS_Helpers::is_instructor( $uid );
		$manage_mode   = $is_staff && ! empty( $_GET['view'] ) && 'manage' === sanitize_key( wp_unslash( $_GET['view'] ) );
		$paged         = max( 1, absint( $_GET['cblms_page'] ?? 1 ) );
		$filter_cid    = absint( $_GET['rcourse'] ?? 0 );
		$filter_status = isset( $_GET['rstatus'] ) ? sanitize_key( wp_unslash( $_GET['rstatus'] ) ) : 'all';
		$review_course = absint( $_GET['review_course'] ?? 0 );
		$per_page      = 15;

		CartVai_LMS::enqueue_frontend_assets();

		$enrolled_ids = CBLMS_Enrollment::get_user_course_ids( $uid );
		$all_courses  = get_posts( array( 'post_type' => 'cv_course', 'post_status' => 'publish', 'posts_per_page' => -1 ) );
		$data         = CBLMS_Engagement::query_reviews(
			array(
				'user_id'            => $manage_mode ? 0 : $uid,
				'course_id'          => $manage_mode ? $filter_cid : 0,
				'status'             => $manage_mode ? $filter_status : 'all',
				'only_valid_courses' => $manage_mode,
				'per_page'           => $per_page,
				'paged'              => $paged,
			)
		);
		?>
		<div class="cblms-account-panel">
			<div class="cblms-panel-head">
				<h3 class="cblms-section-title"><?php esc_html_e( 'কোর্স রিভিউ ও রেটিং', 'cartvai-lms' ); ?></h3>
				<?php if ( $is_staff ) : ?>
					<div class="cblms-tab-pills">
						<a class="cblms-btn <?php echo ! $manage_mode ? 'cblms-btn-primary' : 'cblms-btn-outline'; ?>" href="<?php echo esc_url( remove_query_arg( array( 'view', 'cblms_page', 'rcourse', 'rstatus' ) ) ); ?>"><?php esc_html_e( 'আমার রিভিউ', 'cartvai-lms' ); ?></a>
						<a class="cblms-btn <?php echo $manage_mode ? 'cblms-btn-primary' : 'cblms-btn-outline'; ?>" href="<?php echo esc_url( add_query_arg( array( 'view' => 'manage', 'cblms_page' => 1 ) ) ); ?>"><?php esc_html_e( 'রিভিউ ম্যানেজমেন্ট', 'cartvai-lms' ); ?></a>
					</div>
				<?php endif; ?>
			</div>

			<?php if ( ! $manage_mode ) : ?>
				<div class="cblms-box">
					<h4><?php esc_html_e( 'কোর্স সম্পর্কে রিভিউ দিন বা আপডেট করুন', 'cartvai-lms' ); ?></h4>
					<?php if ( empty( $enrolled_ids ) && ! $is_staff ) : ?>
						<p class="cblms-muted"><?php esc_html_e( 'রিভিউ দেওয়ার জন্য অন্তত একটি কোর্সে এনরোল থাকতে হবে।', 'cartvai-lms' ); ?></p>
					<?php else :
						$course_choices = $is_staff ? $all_courses : get_posts(
							array(
								'post_type'      => 'cv_course',
								'post__in'       => $enrolled_ids ?: array( 0 ),
								'posts_per_page' => -1,
							)
						);
						?>
						<form id="cblms-dashboard-review-form" class="cblms-review-form">
							<div class="cblms-form-row">
								<label><?php esc_html_e( 'কোর্স নির্বাচন করুন', 'cartvai-lms' ); ?></label>
								<select name="course_id" required>
									<?php foreach ( $course_choices as $cc ) : ?>
										<option value="<?php echo esc_attr( (string) $cc->ID ); ?>" <?php selected( $review_course, $cc->ID ); ?>><?php echo esc_html( $cc->post_title ); ?></option>
									<?php endforeach; ?>
								</select>
							</div>
							<div class="cblms-form-row">
								<label><?php esc_html_e( 'রেটিং', 'cartvai-lms' ); ?></label>
								<select name="rating">
									<option value="5">★★★★★ (5.0)</option>
									<option value="4">★★★★☆ (4.0)</option>
									<option value="3">★★★☆☆ (3.0)</option>
									<option value="2">★★☆☆☆ (2.0)</option>
									<option value="1">★☆☆☆☆ (1.0)</option>
								</select>
							</div>
							<div class="cblms-form-row">
								<label><?php esc_html_e( 'আপনার রিভিউ', 'cartvai-lms' ); ?></label>
								<textarea name="review" rows="3" placeholder="<?php esc_attr_e( 'কোর্সটি আপনার কেমন লেগেছে তা লিখুন...', 'cartvai-lms' ); ?>" required></textarea>
							</div>
							<button type="submit" class="cblms-btn cblms-btn-primary"><?php esc_html_e( 'রিভিউ জমা দিন', 'cartvai-lms' ); ?></button>
						</form>
					<?php endif; ?>
				</div>
			<?php else : ?>
				<form method="get" class="cblms-inline-form" style="margin-bottom:16px;">
					<?php if ( ! empty( $_GET['tab'] ) ) : ?>
						<input type="hidden" name="tab" value="<?php echo esc_attr( sanitize_key( wp_unslash( $_GET['tab'] ) ) ); ?>" />
					<?php endif; ?>
					<input type="hidden" name="view" value="manage" />
					<select name="rcourse">
						<option value="0"><?php esc_html_e( 'সকল কোর্স', 'cartvai-lms' ); ?></option>
						<?php foreach ( $all_courses as $ac ) : ?>
							<option value="<?php echo esc_attr( (string) $ac->ID ); ?>" <?php selected( $filter_cid, $ac->ID ); ?>><?php echo esc_html( $ac->post_title ); ?></option>
						<?php endforeach; ?>
					</select>
					<select name="rstatus">
						<option value="all" <?php selected( $filter_status, 'all' ); ?>><?php esc_html_e( 'সকল স্ট্যাটাস', 'cartvai-lms' ); ?></option>
						<option value="approved" <?php selected( $filter_status, 'approved' ); ?>><?php esc_html_e( 'অনুমোদিত', 'cartvai-lms' ); ?></option>
						<option value="pending" <?php selected( $filter_status, 'pending' ); ?>><?php esc_html_e( 'অপেক্ষমান / হাইড', 'cartvai-lms' ); ?></option>
					</select>
					<button type="submit" class="cblms-btn cblms-btn-outline"><?php esc_html_e( 'ফিল্টার', 'cartvai-lms' ); ?></button>
				</form>
			<?php endif; ?>

			<?php if ( empty( $data['rows'] ) ) : ?>
				<div class="cblms-empty-box"><p><?php esc_html_e( 'কোনো রিভিউ পাওয়া যায়নি।', 'cartvai-lms' ); ?></p></div>
			<?php else : ?>
				<div class="cblms-reviews-manage-list">
					<?php foreach ( $data['rows'] as $rev ) :
						$stars       = max( 1, min( 5, absint( $rev->rating ) ) );
						$is_approved = in_array( (string) $rev->comment_approved, array( '1', 'approved' ), true );
						$course_url  = 'cv_course' === $rev->post_type ? get_permalink( (int) $rev->comment_post_ID ) : '';
						?>
						<div class="cblms-qa-card cblms-review-manage-card" data-comment-id="<?php echo esc_attr( (string) $rev->comment_ID ); ?>">
							<div class="cblms-qa-meta">
								<div>
									<strong>
										<?php if ( $course_url ) : ?>
											<a href="<?php echo esc_url( $course_url ); ?>"><?php echo esc_html( $rev->course_title ); ?></a>
										<?php else : ?>
											<?php echo esc_html( $rev->course_title ?: ( 'Course #' . $rev->comment_post_ID ) ); ?>
										<?php endif; ?>
									</strong>
									<span class="cblms-rating" style="margin-left:8px;"><?php echo esc_html( str_repeat( '★', $stars ) . str_repeat( '☆', 5 - $stars ) . ' (' . $stars . '.0)' ); ?></span>
								</div>
								<div>
									<span class="cblms-pill <?php echo $is_approved ? 'is-pass' : 'is-fail'; ?>">
										<?php echo $is_approved ? esc_html__( 'অনুমোদিত', 'cartvai-lms' ) : esc_html__( 'অপেক্ষমান', 'cartvai-lms' ); ?>
									</span>
									<small class="cblms-muted" style="margin-left:8px;"><?php echo esc_html( $rev->comment_author . ' • ' . mysql2date( 'd M Y', $rev->comment_date ) ); ?></small>
								</div>
							</div>
							<p class="cblms-review-text"><?php echo esc_html( $rev->comment_content ); ?></p>

							<div class="cblms-review-card-actions">
								<button type="button" class="cblms-btn cblms-btn-outline cblms-toggle-edit-review" data-comment-id="<?php echo esc_attr( (string) $rev->comment_ID ); ?>"><?php esc_html_e( 'এডিট', 'cartvai-lms' ); ?></button>
								<?php if ( $manage_mode && $is_staff ) : ?>
									<?php if ( $is_approved ) : ?>
										<button type="button" class="cblms-btn cblms-btn-outline cblms-rev-mod-btn" data-comment-id="<?php echo esc_attr( (string) $rev->comment_ID ); ?>" data-op="unapprove"><?php esc_html_e( 'হাইড করুন', 'cartvai-lms' ); ?></button>
									<?php else : ?>
										<button type="button" class="cblms-btn cblms-btn-primary cblms-rev-mod-btn" data-comment-id="<?php echo esc_attr( (string) $rev->comment_ID ); ?>" data-op="approve"><?php esc_html_e( 'অনুমোদন দিন', 'cartvai-lms' ); ?></button>
									<?php endif; ?>
								<?php endif; ?>
								<button type="button" class="cblms-btn cblms-btn-outline cblms-rev-mod-btn" data-comment-id="<?php echo esc_attr( (string) $rev->comment_ID ); ?>" data-op="delete"><?php esc_html_e( 'মুছুন', 'cartvai-lms' ); ?></button>
							</div>

							<form class="cblms-inline-edit-review" data-comment-id="<?php echo esc_attr( (string) $rev->comment_ID ); ?>" hidden>
								<div class="cblms-form-row" style="margin-top:10px;">
									<select name="rating">
										<?php for ( $r = 5; $r >= 1; $r-- ) : ?>
											<option value="<?php echo esc_attr( (string) $r ); ?>" <?php selected( $stars, $r ); ?>><?php echo esc_html( str_repeat( '★', $r ) . ' (' . $r . '.0)' ); ?></option>
										<?php endfor; ?>
									</select>
								</div>
								<div class="cblms-form-row">
									<textarea name="review" rows="2" required><?php echo esc_textarea( $rev->comment_content ); ?></textarea>
								</div>
								<button type="submit" class="cblms-btn cblms-btn-primary"><?php esc_html_e( 'পরিবর্তন সেভ করুন', 'cartvai-lms' ); ?></button>
							</form>
						</div>
					<?php endforeach; ?>
				</div>

				<?php self::render_frontend_pagination( $data['total'], $per_page, $paged ); ?>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Render Frontend Instructor & Admin Hub inside CartVai My Account.
	 */
	public static function render_instructor_admin_tab( $current_user = null ): void {
		$uid = is_object( $current_user ) ? (int) $current_user->ID : get_current_user_id();
		if ( ! CBLMS_Helpers::is_instructor( $uid ) ) {
			echo '<div class="cblms-empty-box"><p>' . esc_html__( 'এই সেকশনটি শুধুমাত্র ইনস্ট্রাক্টর ও অ্যাডমিনের জন্য।', 'cartvai-lms' ) . '</p></div>';
			return;
		}

		CartVai_LMS::enqueue_frontend_assets();
		global $wpdb;

		$is_admin     = user_can( $uid, 'manage_options' );
		$course_args  = array(
			'post_type'      => 'cv_course',
			'post_status'    => array( 'publish', 'draft' ),
			'posts_per_page' => 20,
		);
		if ( ! $is_admin ) {
			$course_args['author'] = $uid;
		}
		$courses      = get_posts( $course_args );
		$total_enr    = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type='cv_enrollment' AND post_status='completed'" );
		$att_tbl      = CBLMS_Database::table( 'quiz_attempts' );
		$total_att    = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$att_tbl}" );
		$rev_res      = CBLMS_Engagement::query_reviews( array( 'only_valid_courses' => true, 'per_page' => 1 ) );
		$total_rev    = (int) $rev_res['total'];
		$inst_title   = (string) get_user_meta( $uid, '_cblms_instructor_title', true );
		$inst_bio     = (string) get_user_meta( $uid, '_cblms_instructor_bio', true );
		$cv_prods     = get_posts( array( 'post_type' => 'cartvai_product', 'post_status' => 'publish', 'posts_per_page' => -1 ) );
		?>
		<div class="cblms-account-panel">
			<h3 class="cblms-section-title">
				<?php echo $is_admin ? esc_html__( 'অ্যাডমিন ও ইনস্ট্রাক্টর ফ্রন্টএন্ড হাব', 'cartvai-lms' ) : esc_html__( 'ইনস্ট্রাক্টর ড্যাশবোর্ড', 'cartvai-lms' ); ?>
			</h3>

			<div class="cblms-stats-grid">
				<div class="cblms-stat-box"><span><?php echo esc_html( (string) count( $courses ) ); ?></span><small><?php esc_html_e( 'কোর্স', 'cartvai-lms' ); ?></small></div>
				<div class="cblms-stat-box"><span><?php echo esc_html( number_format_i18n( $total_enr ) ); ?></span><small><?php esc_html_e( 'মোট এনরোলমেন্ট', 'cartvai-lms' ); ?></small></div>
				<div class="cblms-stat-box"><span><?php echo esc_html( number_format_i18n( $total_att ) ); ?></span><small><?php esc_html_e( 'কুইজ অ্যাটেম্পট', 'cartvai-lms' ); ?></small></div>
				<div class="cblms-stat-box"><span><?php echo esc_html( number_format_i18n( $total_rev ) ); ?></span><small><a href="<?php echo esc_url( add_query_arg( array( 'tab' => 'lms-reviews', 'view' => 'manage' ), remove_query_arg( array( 'cblms_page', 'rcourse', 'rstatus' ) ) ) ); ?>"><?php esc_html_e( 'কোর্স রিভিউ ম্যানেজ', 'cartvai-lms' ); ?></a></small></div>
			</div>

			<div class="cblms-box" style="margin-top:20px;">
				<h4><?php esc_html_e( 'ইনস্ট্রাক্টর / অ্যাডমিন পাবলিক প্রোফাইল', 'cartvai-lms' ); ?></h4>
				<form id="cblms-profile-form">
					<div class="cblms-form-row">
						<label><?php esc_html_e( 'পদবী / টাইটেল', 'cartvai-lms' ); ?></label>
						<input type="text" name="instructor_title" value="<?php echo esc_attr( $inst_title ); ?>" placeholder="<?php esc_attr_e( 'যেমন: সিনিয়র ডিজিটাল মার্কেটিং মেন্টর', 'cartvai-lms' ); ?>" />
					</div>
					<div class="cblms-form-row">
						<label><?php esc_html_e( 'বায়ো / পরিচিতি', 'cartvai-lms' ); ?></label>
						<textarea name="instructor_bio" rows="3"><?php echo esc_textarea( $inst_bio ); ?></textarea>
					</div>
					<button type="submit" class="cblms-btn cblms-btn-primary"><?php esc_html_e( 'প্রোফাইল সেভ করুন', 'cartvai-lms' ); ?></button>
				</form>
			</div>

			<div class="cblms-box">
				<h4><?php esc_html_e( 'নতুন কোর্স তৈরি করুন (ফ্রন্টএন্ড)', 'cartvai-lms' ); ?></h4>
				<form id="cblms-quick-course-form">
					<div class="cblms-form-row">
						<input type="text" name="course_title" placeholder="<?php esc_attr_e( 'কোর্সের নাম লিখুন', 'cartvai-lms' ); ?>" required />
					</div>
					<div class="cblms-form-row">
						<select name="product_id">
							<option value="0"><?php esc_html_e( 'ফ্রি কোর্স (কোনো প্রোডাক্ট নয়)', 'cartvai-lms' ); ?></option>
							<?php foreach ( $cv_prods as $prod ) : ?>
								<option value="<?php echo esc_attr( (string) $prod->ID ); ?>"><?php echo esc_html( $prod->post_title ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
					<div class="cblms-form-row">
						<textarea name="course_desc" rows="3" placeholder="<?php esc_attr_e( 'সংক্ষিপ্ত বিবরণ...', 'cartvai-lms' ); ?>"></textarea>
					</div>
					<button type="submit" class="cblms-btn cblms-btn-primary"><?php esc_html_e( 'কোর্স তৈরি করুন', 'cartvai-lms' ); ?></button>
				</form>
			</div>

			<div class="cblms-box">
				<h4><?php esc_html_e( 'আপনার কোর্সসমূহ', 'cartvai-lms' ); ?></h4>
				<table class="cblms-table">
					<thead>
						<tr>
							<th><?php esc_html_e( 'কোর্স', 'cartvai-lms' ); ?></th>
							<th><?php esc_html_e( 'শিক্ষার্থী', 'cartvai-lms' ); ?></th>
							<th><?php esc_html_e( 'স্ট্যাটাস', 'cartvai-lms' ); ?></th>
							<th><?php esc_html_e( 'অ্যাকশন', 'cartvai-lms' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $courses as $c ) : ?>
							<tr>
								<td><a href="<?php echo esc_url( get_permalink( $c->ID ) ); ?>"><?php echo esc_html( $c->post_title ); ?></a></td>
								<td><?php echo esc_html( (string) CBLMS_Enrollment::get_course_student_count( $c->ID ) ); ?></td>
								<td><?php echo esc_html( $c->post_status ); ?></td>
								<td><a class="cblms-btn cblms-btn-outline" href="<?php echo esc_url( get_edit_post_link( $c->ID ) ?: get_permalink( $c->ID ) ); ?>"><?php esc_html_e( 'এডিট', 'cartvai-lms' ); ?></a></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		</div>
		<?php
	}

	/**
	 * AJAX: Save Instructor/Admin profile metadata from frontend hub.
	 */
	public static function ajax_save_frontend_profile(): void {
		check_ajax_referer( 'cblms_nonce', 'nonce' );
		$uid = get_current_user_id();
		if ( ! CBLMS_Helpers::is_instructor( $uid ) ) {
			wp_send_json_error( array( 'message' => __( 'অনুমোদিত নয়।', 'cartvai-lms' ) ), 403 );
		}
		update_user_meta( $uid, '_cblms_instructor_title', sanitize_text_field( wp_unslash( $_POST['instructor_title'] ?? '' ) ) );
		update_user_meta( $uid, '_cblms_instructor_bio', sanitize_textarea_field( wp_unslash( $_POST['instructor_bio'] ?? '' ) ) );
		wp_send_json_success( array( 'message' => __( 'প্রোফাইল আপডেট হয়েছে।', 'cartvai-lms' ) ) );
	}

	/**
	 * AJAX: Create a new course directly from the frontend hub.
	 */
	public static function ajax_create_frontend_course(): void {
		check_ajax_referer( 'cblms_nonce', 'nonce' );
		$uid = get_current_user_id();
		if ( ! CBLMS_Helpers::is_instructor( $uid ) ) {
			wp_send_json_error( array( 'message' => __( 'অনুমোদিত নয়।', 'cartvai-lms' ) ), 403 );
		}
		$title      = sanitize_text_field( wp_unslash( $_POST['course_title'] ?? '' ) );
		$desc       = wp_kses_post( wp_unslash( $_POST['course_desc'] ?? '' ) );
		$product_id = absint( $_POST['product_id'] ?? 0 );

		if ( '' === $title ) {
			wp_send_json_error( array( 'message' => __( 'কোর্সের নাম দিন।', 'cartvai-lms' ) ), 400 );
		}

		$cid = wp_insert_post(
			array(
				'post_type'    => 'cv_course',
				'post_title'   => $title,
				'post_content' => $desc,
				'post_status'  => 'publish',
				'post_author'  => $uid,
			)
		);
		if ( is_wp_error( $cid ) || ! $cid ) {
			wp_send_json_error( array( 'message' => __( 'কোর্স তৈরি করা যায়নি।', 'cartvai-lms' ) ), 500 );
		}

		update_post_meta( $cid, '_cblms_price_type', $product_id > 0 ? 'paid' : 'free' );
		update_post_meta( $cid, '_cblms_product_id', $product_id );

		wp_send_json_success(
			array(
				'message'  => __( 'নতুন কোর্স তৈরি হয়েছে!', 'cartvai-lms' ),
				'edit_url' => get_edit_post_link( $cid, 'raw' ),
			)
		);
	}

	/**
	 * Reusable frontend pagination helper.
	 */
	private static function render_frontend_pagination( int $total, int $per_page, int $paged ): void {
		$total_pages = (int) ceil( $total / max( 1, $per_page ) );
		if ( $total_pages <= 1 ) {
			return;
		}
		$links = paginate_links(
			array(
				'base'      => esc_url_raw( add_query_arg( 'cblms_page', '%#%' ) ),
				'format'    => '',
				'current'   => $paged,
				'total'     => $total_pages,
				'prev_text' => '←',
				'next_text' => '→',
			)
		);
		if ( $links ) {
			echo '<div class="cblms-pagination">' . wp_kses_post( $links ) . '</div>';
		}
	}

	/**
	 * Render [cartvai_courses] course catalog grid.
	 */
	public static function shortcode_courses_grid( $atts ): string {
		$atts = shortcode_atts(
			array(
				'limit'   => 12,
				'columns' => 3,
			),
			$atts,
			'cartvai_courses'
		);

		CartVai_LMS::enqueue_frontend_assets();

		$courses = get_posts(
			array(
				'post_type'      => 'cv_course',
				'post_status'    => 'publish',
				'posts_per_page' => (int) $atts['limit'],
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);

		if ( empty( $courses ) ) {
			return '<p class="cblms-empty">' . esc_html__( 'কোনো কোর্স পাওয়া যায়নি।', 'cartvai-lms' ) . '</p>';
		}

		$cols = max( 1, min( 4, (int) $atts['columns'] ) );
		ob_start();
		echo '<div class="cblms-grid cblms-grid-' . esc_attr( (string) $cols ) . '">';
		foreach ( $courses as $course ) {
			self::render_course_card( $course );
		}
		echo '</div>';
		return (string) ob_get_clean();
	}

	/**
	 * Render a reusable course card.
	 */
	public static function render_course_card( WP_Post $course ): void {
		$cid      = (int) $course->ID;
		$thumb    = get_the_post_thumbnail_url( $cid, 'medium_large' );
		$stats    = CBLMS_Helpers::get_course_stats( $cid );
		$pricing  = CBLMS_Helpers::get_course_pricing( $cid );
		$rating   = CBLMS_Helpers::get_course_rating( $cid );
		$enrolled = CBLMS_Enrollment::is_enrolled( $cid );
		$author   = get_userdata( (int) $course->post_author );
		?>
		<article class="cblms-card">
			<a href="<?php echo esc_url( get_permalink( $cid ) ); ?>" class="cblms-card-thumb">
				<?php if ( $thumb ) : ?>
					<img src="<?php echo esc_url( $thumb ); ?>" alt="<?php echo esc_attr( $course->post_title ); ?>" loading="lazy" />
				<?php else : ?>
					<div class="cblms-card-placeholder"><?php echo esc_html( mb_substr( $course->post_title, 0, 1 ) ); ?></div>
				<?php endif; ?>
				<?php if ( $enrolled ) : ?>
					<span class="cblms-badge-enrolled"><?php esc_html_e( 'Enrolled', 'cartvai-lms' ); ?></span>
				<?php endif; ?>
			</a>
			<div class="cblms-card-body">
				<?php if ( $rating['count'] > 0 ) : ?>
					<div class="cblms-rating">★ <?php echo esc_html( number_format_i18n( $rating['average'], 1 ) ); ?> <span>(<?php echo esc_html( (string) $rating['count'] ); ?>)</span></div>
				<?php endif; ?>
				<h3 class="cblms-card-title">
					<a href="<?php echo esc_url( get_permalink( $cid ) ); ?>"><?php echo esc_html( $course->post_title ); ?></a>
				</h3>
				<div class="cblms-card-meta">
					<span><?php echo esc_html( $stats['lessons'] . ' টি লেসন' ); ?></span>
					<?php if ( $stats['duration'] ) : ?>
						<span><?php echo esc_html( $stats['duration'] ); ?></span>
					<?php endif; ?>
					<?php if ( $author ) : ?>
						<span><?php echo esc_html( $author->display_name ); ?></span>
					<?php endif; ?>
				</div>
				<div class="cblms-card-footer">
					<div class="cblms-card-price"><?php echo wp_kses_post( $pricing['price_html'] ); ?></div>
					<?php if ( $enrolled ) : ?>
						<a href="<?php echo esc_url( CBLMS_Helpers::get_first_item_url( $cid ) ); ?>" class="cblms-btn cblms-btn-primary">
							<?php esc_html_e( 'ক্লাস করুন', 'cartvai-lms' ); ?>
						</a>
					<?php else : ?>
						<a href="<?php echo esc_url( get_permalink( $cid ) ); ?>" class="cblms-btn cblms-btn-outline">
							<?php esc_html_e( 'বিস্তারিত', 'cartvai-lms' ); ?>
						</a>
					<?php endif; ?>
				</div>
			</div>
		</article>
		<?php
	}

	/**
	 * Render [cartvai_my_courses].
	 */
	public static function shortcode_my_courses(): string {
		if ( ! is_user_logged_in() ) {
			return self::shortcode_login();
		}
		ob_start();
		self::render_my_courses_tab( wp_get_current_user() );
		return (string) ob_get_clean();
	}

	/**
	 * Render [cartvai_lms_login] via CartVai Account login UI.
	 */
	public static function shortcode_login(): string {
		if ( shortcode_exists( 'cartvai_account' ) ) {
			return do_shortcode( '[cartvai_account]' );
		}
		return wp_login_form( array( 'echo' => false ) );
	}

	/**
	 * Render public instructor profile via [cartvai_lms_instructor id="..."].
	 */
	public static function shortcode_instructor_profile( $atts ): string {
		$atts = shortcode_atts( array( 'id' => 0 ), $atts, 'cartvai_lms_instructor' );
		$uid  = absint( $atts['id'] ) ?: absint( $_GET['cblms_instructor'] ?? 0 );
		$user = $uid ? get_userdata( $uid ) : null;
		if ( ! $user ) {
			return '';
		}
		CartVai_LMS::enqueue_frontend_assets();
		$title   = (string) get_user_meta( $uid, '_cblms_instructor_title', true );
		$bio     = (string) get_user_meta( $uid, '_cblms_instructor_bio', true );
		$courses = get_posts(
			array(
				'post_type'      => 'cv_course',
				'post_status'    => 'publish',
				'author'         => $uid,
				'posts_per_page' => 12,
			)
		);
		ob_start();
		?>
		<div class="cblms-box">
			<div class="cblms-instructor-header">
				<?php echo get_avatar( $uid, 80 ); ?>
				<div>
					<h2 style="margin:0;"><?php echo esc_html( $user->display_name ); ?></h2>
					<?php if ( $title ) : ?>
						<p class="cblms-muted" style="margin:4px 0;"><?php echo esc_html( $title ); ?></p>
					<?php endif; ?>
					<?php if ( $bio ) : ?>
						<p style="margin:8px 0 0;"><?php echo esc_html( $bio ); ?></p>
					<?php endif; ?>
				</div>
			</div>
			<?php if ( ! empty( $courses ) ) : ?>
				<h3 style="margin-top:24px;"><?php esc_html_e( 'ইনস্ট্রাক্টরের কোর্সসমূহ', 'cartvai-lms' ); ?></h3>
				<div class="cblms-grid cblms-grid-3">
					<?php foreach ( $courses as $c ) : self::render_course_card( $c ); endforeach; ?>
				</div>
			<?php endif; ?>
		</div>
		<?php
		return (string) ob_get_clean();
	}
}
