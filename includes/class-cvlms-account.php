<?php
/**
 * CartVai "My Account" LMS tabs and account shortcodes.
 *
 * @package CartVai_LMS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Account integration.
 */
class CVLMS_Account {

	const PER_PAGE = 10;

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register_tabs' ), 20 );
		add_action( 'init', array( __CLASS__, 'register_shortcodes' ), 20 );
		add_action( 'wp_ajax_cvlms_save_instructor_profile', array( __CLASS__, 'ajax_save_instructor_profile' ) );
	}

	/**
	 * Shortcodes.
	 */
	public static function register_shortcodes(): void {
		add_shortcode( 'cartvai_lms_my_courses', array( __CLASS__, 'shortcode_my_courses' ) );
		add_shortcode( 'cartvai_lms_login', array( __CLASS__, 'shortcode_login' ) );
		add_shortcode( 'cartvai_lms_instructor', array( __CLASS__, 'shortcode_instructor' ) );
	}

	/**
	 * Account tab URL.
	 *
	 * @param string $tab  Tab slug.
	 * @param array  $args Extra query args.
	 */
	public static function tab_url( string $tab, array $args = array() ): string {
		if ( class_exists( 'CARTVAI_Account' ) && method_exists( 'CARTVAI_Account', 'get_account_page_url' ) ) {
			return (string) CARTVAI_Account::get_account_page_url( $tab, $args );
		}
		return add_query_arg( array_merge( array( 'tab' => $tab ), $args ), home_url( '/my-account/' ) );
	}

	/**
	 * Current page number for account lists.
	 */
	private static function paged(): int {
		return max( 1, absint( $_GET['cvlms_page'] ?? 1 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * User ID from the callback argument.
	 *
	 * @param mixed $user WP_User or null.
	 */
	private static function uid( $user ): int {
		return is_object( $user ) && isset( $user->ID ) ? (int) $user->ID : get_current_user_id();
	}

	/**
	 * Register CartVai account tabs.
	 */
	public static function register_tabs(): void {
		if ( ! class_exists( 'CARTVAI_Account' ) || ! method_exists( 'CARTVAI_Account', 'register_tab' ) ) {
			return;
		}
		$tabs = array(
			'courses'       => array( __( 'My Courses', 'cartvai-lms' ), 'dashicons-welcome-learn-more', 15, 'render_courses_tab' ),
			'quiz-attempts' => array( __( 'Quiz Results', 'cartvai-lms' ), 'dashicons-clipboard', 16, 'render_attempts_tab' ),
			'certificates'  => array( __( 'Certificates', 'cartvai-lms' ), 'dashicons-awards', 17, 'render_certificates_tab' ),
			'lms-qa'        => array( __( 'Course Q&A', 'cartvai-lms' ), 'dashicons-format-chat', 18, 'render_qa_tab' ),
			'lms-reviews'   => array( __( 'Course Reviews', 'cartvai-lms' ), 'dashicons-star-filled', 19, 'render_reviews_tab' ),
		);
		if ( ! CVLMS_Settings::get( 'qa_enabled' ) ) {
			unset( $tabs['lms-qa'] );
		}
		if ( ! CVLMS_Settings::get( 'reviews_enabled' ) ) {
			unset( $tabs['lms-reviews'] );
		}
		if ( ! CVLMS_Settings::get( 'cert_enabled' ) ) {
			unset( $tabs['certificates'] );
		}
		foreach ( $tabs as $slug => $t ) {
			$args = array(
				'label'    => $t[0],
				'icon'     => $t[1],
				'priority' => $t[2],
				'callback' => array( __CLASS__, $t[3] ),
			);
			if ( 'courses' === $slug ) {
				$args['badge'] = static function ( $user ) {
					return count( CVLMS_Enrollment::get_user_course_ids( self::uid( $user ) ) );
				};
			}
			CARTVAI_Account::register_tab( $slug, $args );
		}

		if ( is_user_logged_in() && CVLMS_Permissions::is_instructor() ) {
			CARTVAI_Account::register_tab(
				'instructor-hub',
				array(
					'label'    => CVLMS_Permissions::is_manager() ? __( 'LMS Management', 'cartvai-lms' ) : __( 'Instructor Hub', 'cartvai-lms' ),
					'icon'     => 'dashicons-businessman',
					'priority' => 20,
					'callback' => array( __CLASS__, 'render_instructor_tab' ),
				)
			);
		}
	}

	/**
	 * Section heading.
	 *
	 * @param string $title    Title.
	 * @param string $subtitle Subtitle.
	 */
	private static function heading( string $title, string $subtitle = '' ): void {
		echo '<div class="cvlms-section-head"><h3 class="cvlms-section-title">' . esc_html( $title ) . '</h3>';
		if ( '' !== $subtitle ) {
			echo '<p class="cvlms-muted">' . esc_html( $subtitle ) . '</p>';
		}
		echo '</div>';
	}

	/**
	 * Empty state.
	 *
	 * @param string $message Message.
	 * @param string $icon    Icon.
	 * @param array  $button  label/url.
	 */
	private static function empty_state( string $message, string $icon = 'book', array $button = array() ): void {
		echo '<div class="cvlms-empty-box"><span class="cvlms-empty-icon">';
		CVLMS_Frontend::the_icon( $icon, 28 );
		echo '</span><p>' . esc_html( $message ) . '</p>';
		if ( ! empty( $button['url'] ) ) {
			echo '<a class="cvlms-btn cvlms-btn-primary" href="' . esc_url( $button['url'] ) . '">' . esc_html( $button['label'] ) . '</a>';
		}
		echo '</div>';
	}

	/**
	 * Catalog URL.
	 */
	private static function catalog_url(): string {
		return (string) ( get_post_type_archive_link( 'cvlms_course' ) ?: home_url( '/courses/' ) );
	}

	/* ------------------------------------------------------------ My Courses */

	/**
	 * "My Courses" tab with progress.
	 *
	 * @param mixed $user User.
	 */
	public static function render_courses_tab( $user = null ): void {
		CVLMS_Frontend::enqueue_assets();
		$uid        = self::uid( $user );
		$course_ids = CVLMS_Enrollment::get_user_course_ids( $uid );
		$filter     = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : 'all'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		echo '<div class="cvlms cvlms-account">';
		self::heading( __( 'My Courses', 'cartvai-lms' ), __( 'Pick up where you left off.', 'cartvai-lms' ) );

		if ( empty( $course_ids ) ) {
			self::empty_state(
				__( 'You have not enrolled in any course yet.', 'cartvai-lms' ),
				'book',
				array(
					'label' => __( 'Browse courses', 'cartvai-lms' ),
					'url'   => self::catalog_url(),
				)
			);
			echo '</div>';
			return;
		}

		$rows   = array();
		$counts = array(
			'all'         => 0,
			'in-progress' => 0,
			'completed'   => 0,
		);
		foreach ( $course_ids as $cid ) {
			$p      = CVLMS_Progress::get_course_progress( $cid, $uid );
			$status = $p['total'] > 0 && $p['percent'] >= 100 ? 'completed' : 'in-progress';
			++$counts['all'];
			++$counts[ $status ];
			if ( 'all' === $filter || $filter === $status ) {
				$rows[] = array( $cid, $p, $status );
			}
		}

		$labels = array(
			'all'         => __( 'All', 'cartvai-lms' ),
			'in-progress' => __( 'In progress', 'cartvai-lms' ),
			'completed'   => __( 'Completed', 'cartvai-lms' ),
		);
		echo '<div class="cvlms-tab-pills" role="tablist">';
		foreach ( $labels as $key => $label ) {
			printf(
				'<a href="%1$s" class="cvlms-pill%2$s">%3$s <span>%4$d</span></a>',
				esc_url( add_query_arg( 'status', $key, self::tab_url( 'courses' ) ) ),
				$filter === $key ? ' is-active' : '',
				esc_html( $label ),
				(int) $counts[ $key ]
			);
		}
		echo '</div>';

		self::render_recent_announcements( $course_ids );

		if ( empty( $rows ) ) {
			echo '<p class="cvlms-muted">' . esc_html__( 'Nothing here yet.', 'cartvai-lms' ) . '</p></div>';
			return;
		}

		echo '<div class="cvlms-grid cvlms-grid-2">';
		foreach ( $rows as $row ) {
			list( $cid, $p, $status ) = $row;
			$thumb                    = get_the_post_thumbnail_url( $cid, 'medium_large' );
			$cert                     = CVLMS_Certificates::get_view_url_for( $uid, $cid );
			?>
			<article class="cvlms-card cvlms-card--progress">
				<a href="<?php echo esc_url( get_permalink( $cid ) ); ?>" class="cvlms-card-thumb">
					<?php if ( $thumb ) : ?>
						<img src="<?php echo esc_url( $thumb ); ?>" alt="" loading="lazy" />
					<?php else : ?>
						<span class="cvlms-card-placeholder"><?php echo esc_html( mb_substr( get_the_title( $cid ), 0, 1 ) ); ?></span>
					<?php endif; ?>
					<?php if ( 'completed' === $status ) : ?>
						<span class="cvlms-badge cvlms-badge-success"><?php esc_html_e( 'Completed', 'cartvai-lms' ); ?></span>
					<?php endif; ?>
				</a>
				<div class="cvlms-card-body">
					<h4 class="cvlms-card-title"><a href="<?php echo esc_url( get_permalink( $cid ) ); ?>"><?php echo esc_html( get_the_title( $cid ) ); ?></a></h4>
					<div class="cvlms-card-meta">
						<span>
						<?php
						/* translators: 1: completed items, 2: total items. */
						echo esc_html( sprintf( __( '%1$d of %2$d items', 'cartvai-lms' ), $p['completed'], $p['total'] ) );
						?>
						</span>
					</div>
					<?php echo wp_kses_post( CVLMS_Frontend::progress_bar( $p['percent'] ) ); ?>
					<div class="cvlms-card-actions">
						<a href="<?php echo esc_url( CVLMS_Progress::get_resume_url( $cid, $uid ) ); ?>" class="cvlms-btn cvlms-btn-primary cvlms-btn-full">
							<?php echo 0 === $p['completed'] ? esc_html__( 'Start learning', 'cartvai-lms' ) : ( 'completed' === $status ? esc_html__( 'Review course', 'cartvai-lms' ) : esc_html__( 'Continue learning', 'cartvai-lms' ) ); ?>
						</a>
						<?php if ( $cert ) : ?>
							<a href="<?php echo esc_url( $cert ); ?>" class="cvlms-btn cvlms-btn-outline cvlms-btn-full" target="_blank" rel="noopener"><?php esc_html_e( 'View certificate', 'cartvai-lms' ); ?></a>
						<?php elseif ( 'completed' === $status && CVLMS_Certificates::enabled_for( $cid ) ) : ?>
							<button type="button" class="cvlms-btn cvlms-btn-outline cvlms-btn-full" data-cvlms-issue-cert="<?php echo esc_attr( (string) $cid ); ?>"><?php esc_html_e( 'Get certificate', 'cartvai-lms' ); ?></button>
						<?php endif; ?>
					</div>
				</div>
			</article>
			<?php
		}
		echo '</div></div>';
	}

	/**
	 * Latest announcements from the user's courses.
	 *
	 * @param int[] $course_ids Courses.
	 */
	private static function render_recent_announcements( array $course_ids ): void {
		$res = CVLMS_Announcements::query(
			array(
				'course_ids' => $course_ids,
				'per_page'   => 3,
			)
		);
		if ( empty( $res['rows'] ) ) {
			return;
		}
		echo '<div class="cvlms-announce-list cvlms-announce-list--compact">';
		foreach ( $res['rows'] as $a ) {
			echo '<details class="cvlms-announce"><summary>';
			CVLMS_Frontend::the_icon( 'megaphone', 16 );
			echo '<strong>' . esc_html( (string) $a->title ) . '</strong><span class="cvlms-muted">' . esc_html( (string) $a->course_title ) . ' · ' . esc_html( CVLMS_Helpers::date( (string) $a->created_at ) ) . '</span></summary>';
			echo '<div class="cvlms-prose">' . wp_kses_post( wpautop( (string) $a->content ) ) . '</div></details>';
		}
		echo '</div>';
	}

	/* -------------------------------------------------------- Quiz attempts */

	/**
	 * Quiz attempts tab.
	 *
	 * @param mixed $user User.
	 */
	public static function render_attempts_tab( $user = null ): void {
		CVLMS_Frontend::enqueue_assets();
		$uid   = self::uid( $user );
		$paged = self::paged();
		$res   = CVLMS_Quizzes::query_attempts(
			array(
				'user_id'  => $uid,
				'per_page' => self::PER_PAGE,
				'paged'    => $paged,
			)
		);

		echo '<div class="cvlms cvlms-account">';
		self::heading( __( 'Quiz Results', 'cartvai-lms' ), __( 'Your quiz attempts and scores.', 'cartvai-lms' ) );
		if ( empty( $res['rows'] ) ) {
			self::empty_state( __( 'You have not taken any quiz yet.', 'cartvai-lms' ), 'quiz' );
			echo '</div>';
			return;
		}
		?>
		<div class="cvlms-table-wrap">
			<table class="cvlms-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Quiz', 'cartvai-lms' ); ?></th>
						<th><?php esc_html_e( 'Date', 'cartvai-lms' ); ?></th>
						<th><?php esc_html_e( 'Score', 'cartvai-lms' ); ?></th>
						<th><?php esc_html_e( 'Result', 'cartvai-lms' ); ?></th>
						<th><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'cartvai-lms' ); ?></span></th>
					</tr>
				</thead>
				<tbody>
				<?php foreach ( $res['rows'] as $a ) : ?>
					<?php $pct = (float) $a->total_marks > 0 ? round( ( (float) $a->earned_marks / (float) $a->total_marks ) * 100 ) : 0; ?>
					<tr>
						<td>
							<strong><?php echo esc_html( (string) $a->quiz_title ); ?></strong>
							<div class="cvlms-muted"><?php echo esc_html( (string) $a->course_title ); ?></div>
						</td>
						<td><?php echo esc_html( CVLMS_Helpers::date( (string) $a->ended_at, true ) ); ?></td>
						<td><?php echo esc_html( number_format_i18n( (float) $a->earned_marks, 1 ) . ' / ' . number_format_i18n( (float) $a->total_marks, 1 ) . ' (' . $pct . '%)' ); ?></td>
						<td>
							<span class="cvlms-badge <?php echo 'pass' === $a->result ? 'cvlms-badge-success' : 'cvlms-badge-danger'; ?>"><?php echo 'pass' === $a->result ? esc_html__( 'Passed', 'cartvai-lms' ) : esc_html__( 'Failed', 'cartvai-lms' ); ?></span>
							<?php if ( ! empty( $a->instructor_feedback ) ) : ?>
								<span class="cvlms-badge cvlms-badge-info"><?php esc_html_e( 'Feedback', 'cartvai-lms' ); ?></span>
							<?php endif; ?>
						</td>
						<td class="cvlms-td-actions"><button type="button" class="cvlms-btn cvlms-btn-outline cvlms-btn-sm" data-cvlms-attempt="<?php echo esc_attr( (string) $a->attempt_id ); ?>"><?php esc_html_e( 'Details', 'cartvai-lms' ); ?></button></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
		CVLMS_Frontend::pagination( $res['total'], self::PER_PAGE, $paged );
		echo '</div>';
	}

	/* --------------------------------------------------------- Certificates */

	/**
	 * Certificates tab.
	 *
	 * @param mixed $user User.
	 */
	public static function render_certificates_tab( $user = null ): void {
		CVLMS_Frontend::enqueue_assets();
		$uid   = self::uid( $user );
		$certs = CVLMS_Certificates::get_user_certificates( $uid );

		echo '<div class="cvlms cvlms-account">';
		self::heading( __( 'Certificates', 'cartvai-lms' ), __( 'Certificates you have earned by completing courses.', 'cartvai-lms' ) );
		if ( empty( $certs ) ) {
			self::empty_state( __( 'Complete a course to earn your first certificate.', 'cartvai-lms' ), 'award' );
			echo '</div>';
			return;
		}
		echo '<div class="cvlms-grid cvlms-grid-2">';
		foreach ( $certs as $c ) {
			?>
			<article class="cvlms-cert-card">
				<span class="cvlms-cert-card__icon"><?php CVLMS_Frontend::the_icon( 'award', 26 ); ?></span>
				<div class="cvlms-cert-card__body">
					<h4><?php echo esc_html( (string) $c->course_title ); ?></h4>
					<p class="cvlms-muted">
						<?php
						/* translators: 1: issue date, 2: verification ID. */
						echo esc_html( sprintf( __( 'Issued %1$s · ID %2$s', 'cartvai-lms' ), CVLMS_Helpers::date( (string) $c->issued_at ), $c->cert_code ) );
						?>
					</p>
					<a class="cvlms-btn cvlms-btn-primary cvlms-btn-sm" href="<?php echo esc_url( CVLMS_Certificates::view_url( (string) $c->cert_code ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'View & print', 'cartvai-lms' ); ?></a>
				</div>
			</article>
			<?php
		}
		echo '</div></div>';
	}

	/* ------------------------------------------------------------------ Q&A */

	/**
	 * Q&A thread list (shared by the student tab and the instructor hub).
	 *
	 * @param array $rows       Threads.
	 * @param int   $uid        Viewer.
	 */
	public static function render_qa_threads( array $rows, int $uid ): void {
		foreach ( $rows as $q ) {
			$is_staff = CVLMS_Permissions::can_manage_course( (int) $q->course_id, $uid );
			?>
			<article class="cvlms-qa-card" data-qa-id="<?php echo esc_attr( (string) $q->id ); ?>">
				<header class="cvlms-qa-head">
					<?php echo get_avatar( (int) $q->user_id, 36 ); ?>
					<div>
						<strong><?php echo esc_html( (string) ( $q->display_name ?: __( 'Student', 'cartvai-lms' ) ) ); ?></strong>
						<div class="cvlms-muted">
							<?php echo esc_html( (string) $q->course_title ); ?>
							<?php if ( ! empty( $q->lesson_title ) ) : ?>
								· <?php echo esc_html( (string) $q->lesson_title ); ?>
							<?php endif; ?>
							· <?php echo esc_html( CVLMS_Helpers::date( (string) $q->created_at, true ) ); ?>
						</div>
					</div>
					<span class="cvlms-badge <?php echo 'resolved' === $q->status ? 'cvlms-badge-success' : 'cvlms-badge-warning'; ?>"><?php echo 'resolved' === $q->status ? esc_html__( 'Resolved', 'cartvai-lms' ) : esc_html__( 'Open', 'cartvai-lms' ); ?></span>
				</header>
				<?php if ( ! empty( $q->title ) ) : ?>
					<h4 class="cvlms-qa-title"><?php echo esc_html( (string) $q->title ); ?></h4>
				<?php endif; ?>
				<div class="cvlms-qa-content"><?php echo wp_kses_post( wpautop( esc_html( (string) $q->content ) ) ); ?></div>

				<?php foreach ( $q->replies as $r ) : ?>
					<?php $staff_reply = CVLMS_Permissions::can_manage_course( (int) $q->course_id, (int) $r->user_id ); ?>
					<div class="cvlms-qa-reply<?php echo $staff_reply ? ' is-staff' : ''; ?>">
						<div class="cvlms-qa-reply-meta">
							<strong><?php echo esc_html( (string) ( $r->display_name ?: __( 'User', 'cartvai-lms' ) ) ); ?></strong>
							<?php if ( $staff_reply ) : ?>
								<span class="cvlms-badge cvlms-badge-info"><?php esc_html_e( 'Instructor', 'cartvai-lms' ); ?></span>
							<?php endif; ?>
							<span class="cvlms-muted"><?php echo esc_html( CVLMS_Helpers::date( (string) $r->created_at, true ) ); ?></span>
						</div>
						<?php echo wp_kses_post( wpautop( esc_html( (string) $r->content ) ) ); ?>
					</div>
				<?php endforeach; ?>

				<form class="cvlms-qa-reply-form" data-cvlms-qa-form>
					<input type="hidden" name="parent_id" value="<?php echo esc_attr( (string) $q->id ); ?>" />
					<label class="screen-reader-text" for="cvlms-reply-<?php echo esc_attr( (string) $q->id ); ?>"><?php esc_html_e( 'Write a reply', 'cartvai-lms' ); ?></label>
					<textarea id="cvlms-reply-<?php echo esc_attr( (string) $q->id ); ?>" name="content" rows="2" placeholder="<?php esc_attr_e( 'Write a reply…', 'cartvai-lms' ); ?>" required></textarea>
					<div class="cvlms-qa-actions">
						<button type="submit" class="cvlms-btn cvlms-btn-primary cvlms-btn-sm"><?php esc_html_e( 'Reply', 'cartvai-lms' ); ?></button>
						<?php if ( $is_staff ) : ?>
							<button type="button" class="cvlms-btn cvlms-btn-outline cvlms-btn-sm" data-cvlms-qa-toggle="<?php echo esc_attr( (string) $q->id ); ?>"><?php echo 'resolved' === $q->status ? esc_html__( 'Reopen', 'cartvai-lms' ) : esc_html__( 'Mark resolved', 'cartvai-lms' ); ?></button>
						<?php endif; ?>
						<?php if ( CVLMS_Engagement::can_delete_qa( $q, $uid ) ) : ?>
							<button type="button" class="cvlms-btn cvlms-btn-ghost cvlms-btn-sm is-danger" data-cvlms-qa-delete="<?php echo esc_attr( (string) $q->id ); ?>"><?php esc_html_e( 'Delete', 'cartvai-lms' ); ?></button>
						<?php endif; ?>
					</div>
				</form>
			</article>
			<?php
		}
	}

	/**
	 * Student Q&A tab.
	 *
	 * @param mixed $user User.
	 */
	public static function render_qa_tab( $user = null ): void {
		CVLMS_Frontend::enqueue_assets();
		$uid   = self::uid( $user );
		$paged = self::paged();
		$res   = CVLMS_Engagement::query_qa(
			array(
				'user_id'  => $uid,
				'per_page' => self::PER_PAGE,
				'paged'    => $paged,
			)
		);
		echo '<div class="cvlms cvlms-account">';
		self::heading( __( 'Course Q&A', 'cartvai-lms' ), __( 'Questions you asked and the answers you received.', 'cartvai-lms' ) );
		if ( empty( $res['rows'] ) ) {
			self::empty_state( __( 'You have not asked any question yet. Use the Q&A section inside a lesson to ask one.', 'cartvai-lms' ), 'chat' );
		} else {
			self::render_qa_threads( $res['rows'], $uid );
			CVLMS_Frontend::pagination( $res['total'], self::PER_PAGE, $paged );
		}
		echo '</div>';
	}

	/* -------------------------------------------------------------- Reviews */

	/**
	 * Reviews tab: review form per enrolled course.
	 *
	 * @param mixed $user User.
	 */
	public static function render_reviews_tab( $user = null ): void {
		CVLMS_Frontend::enqueue_assets();
		$uid        = self::uid( $user );
		$course_ids = CVLMS_Enrollment::get_user_course_ids( $uid );
		$focus      = absint( $_GET['review_course'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		echo '<div class="cvlms cvlms-account">';
		self::heading( __( 'Course Reviews', 'cartvai-lms' ), __( 'Share your experience to help other students.', 'cartvai-lms' ) );
		if ( empty( $course_ids ) ) {
			self::empty_state( __( 'Enroll in a course to leave a review.', 'cartvai-lms' ), 'star' );
			echo '</div>';
			return;
		}
		foreach ( $course_ids as $cid ) {
			$review = CVLMS_Engagement::get_user_review( $cid, $uid );
			$rating = $review ? max( 1, (int) get_comment_meta( (int) $review->comment_ID, 'cvlms_rating', true ) ) : 5;
			?>
			<details class="cvlms-review-box" <?php echo ( $focus === $cid ) ? 'open' : ''; ?>>
				<summary>
					<span class="cvlms-review-box__title"><?php echo esc_html( get_the_title( $cid ) ); ?></span>
					<?php if ( $review ) : ?>
						<span class="cvlms-stars" aria-label="<?php echo esc_attr( sprintf( /* translators: %d: rating */ __( 'Rated %d out of 5', 'cartvai-lms' ), $rating ) ); ?>"><?php echo esc_html( CVLMS_Helpers::stars( $rating ) ); ?></span>
						<?php if ( '0' === (string) $review->comment_approved ) : ?>
							<span class="cvlms-badge cvlms-badge-warning"><?php esc_html_e( 'Pending approval', 'cartvai-lms' ); ?></span>
						<?php endif; ?>
					<?php else : ?>
						<span class="cvlms-badge cvlms-badge-neutral"><?php esc_html_e( 'Not reviewed', 'cartvai-lms' ); ?></span>
					<?php endif; ?>
				</summary>
				<form class="cvlms-review-form" data-cvlms-review-form>
					<input type="hidden" name="course_id" value="<?php echo esc_attr( (string) $cid ); ?>" />
					<fieldset class="cvlms-rating-input">
						<legend><?php esc_html_e( 'Your rating', 'cartvai-lms' ); ?></legend>
						<?php for ( $i = 5; $i >= 1; $i-- ) : ?>
							<input type="radio" id="cvlms-r-<?php echo esc_attr( $cid . '-' . $i ); ?>" name="rating" value="<?php echo esc_attr( (string) $i ); ?>" <?php checked( $rating, $i ); ?> />
							<label for="cvlms-r-<?php echo esc_attr( $cid . '-' . $i ); ?>" title="<?php echo esc_attr( (string) $i ); ?>">★</label>
						<?php endfor; ?>
					</fieldset>
					<label class="screen-reader-text" for="cvlms-review-<?php echo esc_attr( (string) $cid ); ?>"><?php esc_html_e( 'Your review', 'cartvai-lms' ); ?></label>
					<textarea id="cvlms-review-<?php echo esc_attr( (string) $cid ); ?>" name="review" rows="4" required placeholder="<?php esc_attr_e( 'What did you like about this course?', 'cartvai-lms' ); ?>"><?php echo esc_textarea( $review ? (string) $review->comment_content : '' ); ?></textarea>
					<button type="submit" class="cvlms-btn cvlms-btn-primary"><?php echo $review ? esc_html__( 'Update review', 'cartvai-lms' ) : esc_html__( 'Submit review', 'cartvai-lms' ); ?></button>
				</form>
			</details>
			<?php
		}
		echo '</div>';
	}

	/* -------------------------------------------------------- Instructor hub */

	/**
	 * Instructor hub (scoped to own courses; managers see everything).
	 *
	 * @param mixed $user User.
	 */
	public static function render_instructor_tab( $user = null ): void {
		$uid = self::uid( $user );
		if ( ! CVLMS_Permissions::is_instructor( $uid ) ) {
			return;
		}
		CVLMS_Frontend::enqueue_assets();
		$scope    = CVLMS_Permissions::managed_course_ids( $uid );
		$courses  = get_posts(
			array(
				'post_type'      => 'cvlms_course',
				'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
				'posts_per_page' => 50,
				'author'         => null === $scope ? 0 : $uid,
			)
		);
		$students = 0;
		foreach ( $courses as $c ) {
			$students += CVLMS_Enrollment::get_course_student_count( (int) $c->ID );
		}
		$open_qa = CVLMS_Engagement::count_unanswered( $scope );
		$qa      = CVLMS_Engagement::query_qa(
			array(
				'course_ids' => $scope,
				'status'     => 'unanswered',
				'per_page'   => 5,
			)
		);
		$title   = (string) get_user_meta( $uid, '_cvlms_instructor_title', true );
		$bio     = (string) get_user_meta( $uid, '_cvlms_instructor_bio', true );

		echo '<div class="cvlms cvlms-account cvlms-hub">';
		self::heading( CVLMS_Permissions::is_manager( $uid ) ? __( 'LMS Management', 'cartvai-lms' ) : __( 'Instructor Hub', 'cartvai-lms' ), __( 'A quick overview of your teaching.', 'cartvai-lms' ) );
		?>
		<div class="cvlms-stats-grid">
			<div class="cvlms-stat"><span class="cvlms-stat__icon"><?php CVLMS_Frontend::the_icon( 'book' ); ?></span><strong><?php echo esc_html( number_format_i18n( count( $courses ) ) ); ?></strong><span><?php esc_html_e( 'Courses', 'cartvai-lms' ); ?></span></div>
			<div class="cvlms-stat"><span class="cvlms-stat__icon"><?php CVLMS_Frontend::the_icon( 'users' ); ?></span><strong><?php echo esc_html( number_format_i18n( $students ) ); ?></strong><span><?php esc_html_e( 'Enrollments', 'cartvai-lms' ); ?></span></div>
			<div class="cvlms-stat"><span class="cvlms-stat__icon"><?php CVLMS_Frontend::the_icon( 'chat' ); ?></span><strong><?php echo esc_html( number_format_i18n( $open_qa ) ); ?></strong><span><?php esc_html_e( 'Unanswered questions', 'cartvai-lms' ); ?></span></div>
		</div>

		<div class="cvlms-hub-actions">
			<a class="cvlms-btn cvlms-btn-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=cartvai-lms' ) ); ?>"><?php esc_html_e( 'Open LMS dashboard', 'cartvai-lms' ); ?></a>
			<?php if ( current_user_can( 'edit_cvlms_courses' ) ) : ?>
				<a class="cvlms-btn cvlms-btn-outline" href="<?php echo esc_url( admin_url( 'post-new.php?post_type=cvlms_course' ) ); ?>"><?php esc_html_e( 'Create a course', 'cartvai-lms' ); ?></a>
			<?php endif; ?>
		</div>

		<h4 class="cvlms-subtitle"><?php esc_html_e( 'Your courses', 'cartvai-lms' ); ?></h4>
		<?php if ( empty( $courses ) ) : ?>
			<p class="cvlms-muted"><?php esc_html_e( 'You have not created any course yet.', 'cartvai-lms' ); ?></p>
		<?php else : ?>
			<div class="cvlms-table-wrap">
				<table class="cvlms-table">
					<thead><tr><th><?php esc_html_e( 'Course', 'cartvai-lms' ); ?></th><th><?php esc_html_e( 'Status', 'cartvai-lms' ); ?></th><th><?php esc_html_e( 'Students', 'cartvai-lms' ); ?></th><th><?php esc_html_e( 'Rating', 'cartvai-lms' ); ?></th><th></th></tr></thead>
					<tbody>
					<?php foreach ( $courses as $c ) : ?>
						<?php $r = CVLMS_Helpers::get_course_rating( (int) $c->ID ); ?>
						<tr>
							<td><a href="<?php echo esc_url( get_permalink( $c ) ); ?>"><?php echo esc_html( get_the_title( $c ) ); ?></a></td>
							<td><span class="cvlms-badge <?php echo 'publish' === $c->post_status ? 'cvlms-badge-success' : 'cvlms-badge-neutral'; ?>"><?php echo esc_html( (string) get_post_status_object( $c->post_status )->label ); ?></span></td>
							<td><?php echo esc_html( number_format_i18n( CVLMS_Enrollment::get_course_student_count( (int) $c->ID ) ) ); ?></td>
							<td><?php echo $r['count'] > 0 ? esc_html( '★ ' . number_format_i18n( $r['average'], 1 ) . ' (' . $r['count'] . ')' ) : '—'; ?></td>
							<td class="cvlms-td-actions">
								<?php if ( current_user_can( 'edit_post', $c->ID ) ) : ?>
									<a class="cvlms-btn cvlms-btn-outline cvlms-btn-sm" href="<?php echo esc_url( (string) get_edit_post_link( $c->ID ) ); ?>"><?php esc_html_e( 'Edit', 'cartvai-lms' ); ?></a>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php endif; ?>

		<?php if ( CVLMS_Settings::get( 'qa_enabled' ) && ! empty( $qa['rows'] ) ) : ?>
			<h4 class="cvlms-subtitle"><?php esc_html_e( 'Questions waiting for an answer', 'cartvai-lms' ); ?></h4>
			<?php self::render_qa_threads( $qa['rows'], $uid ); ?>
		<?php endif; ?>

		<h4 class="cvlms-subtitle"><?php esc_html_e( 'Public instructor profile', 'cartvai-lms' ); ?></h4>
		<form class="cvlms-box cvlms-form" data-cvlms-profile-form>
			<p class="cvlms-form-row">
				<label for="cvlms-ins-title"><?php esc_html_e( 'Headline', 'cartvai-lms' ); ?></label>
				<input id="cvlms-ins-title" type="text" name="title" maxlength="120" value="<?php echo esc_attr( $title ); ?>" placeholder="<?php esc_attr_e( 'e.g. Senior Web Developer', 'cartvai-lms' ); ?>" />
			</p>
			<p class="cvlms-form-row">
				<label for="cvlms-ins-bio"><?php esc_html_e( 'Short bio', 'cartvai-lms' ); ?></label>
				<textarea id="cvlms-ins-bio" name="bio" rows="4" maxlength="1500"><?php echo esc_textarea( $bio ); ?></textarea>
			</p>
			<button type="submit" class="cvlms-btn cvlms-btn-primary"><?php esc_html_e( 'Save profile', 'cartvai-lms' ); ?></button>
		</form>
		<?php
		echo '</div>';
	}

	/**
	 * AJAX: save instructor profile fields.
	 */
	public static function ajax_save_instructor_profile(): void {
		check_ajax_referer( 'cvlms_front', 'nonce' );
		$uid = get_current_user_id();
		if ( ! $uid || ! CVLMS_Permissions::is_instructor( $uid ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'cartvai-lms' ) ), 403 );
		}
		update_user_meta( $uid, '_cvlms_instructor_title', mb_substr( sanitize_text_field( wp_unslash( $_POST['title'] ?? '' ) ), 0, 120 ) );
		update_user_meta( $uid, '_cvlms_instructor_bio', mb_substr( sanitize_textarea_field( wp_unslash( $_POST['bio'] ?? '' ) ), 0, 1500 ) );
		wp_send_json_success( array( 'message' => __( 'Profile saved.', 'cartvai-lms' ) ) );
	}

	/* ----------------------------------------------------------- Shortcodes */

	/**
	 * [cartvai_lms_my_courses].
	 */
	public static function shortcode_my_courses(): string {
		if ( ! is_user_logged_in() ) {
			return self::shortcode_login();
		}
		ob_start();
		self::render_courses_tab( wp_get_current_user() );
		return (string) ob_get_clean();
	}

	/**
	 * [cartvai_lms_login] — CartVai account UI or the core login form.
	 */
	public static function shortcode_login(): string {
		if ( shortcode_exists( 'cartvai_account' ) ) {
			return do_shortcode( '[cartvai_account]' );
		}
		return wp_login_form( array( 'echo' => false ) );
	}

	/**
	 * [cartvai_lms_instructor id="12"] — public profile; only instructors are shown.
	 *
	 * @param array|string $atts Attributes.
	 */
	public static function shortcode_instructor( $atts ): string {
		$atts = shortcode_atts( array( 'id' => 0 ), $atts, 'cartvai_lms_instructor' );
		$uid  = absint( $atts['id'] ) ?: absint( $_GET['instructor'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$user = $uid ? get_userdata( $uid ) : null;
		if ( ! $user || ! user_can( $user, 'cvlms_teach' ) ) {
			return '';
		}
		CVLMS_Frontend::enqueue_assets();
		$title   = (string) get_user_meta( $uid, '_cvlms_instructor_title', true );
		$bio     = (string) get_user_meta( $uid, '_cvlms_instructor_bio', true );
		$courses = get_posts(
			array(
				'post_type'      => 'cvlms_course',
				'post_status'    => 'publish',
				'author'         => $uid,
				'posts_per_page' => 12,
			)
		);
		ob_start();
		?>
		<div class="cvlms cvlms-instructor">
			<div class="cvlms-instructor-header">
				<?php echo get_avatar( $uid, 88 ); ?>
				<div>
					<h2><?php echo esc_html( $user->display_name ); ?></h2>
					<?php if ( $title ) : ?>
						<p class="cvlms-muted"><?php echo esc_html( $title ); ?></p>
					<?php endif; ?>
					<?php if ( $bio ) : ?>
						<div class="cvlms-prose"><?php echo wp_kses_post( wpautop( esc_html( $bio ) ) ); ?></div>
					<?php endif; ?>
				</div>
			</div>
			<?php if ( ! empty( $courses ) ) : ?>
				<h3 class="cvlms-subtitle"><?php esc_html_e( 'Courses by this instructor', 'cartvai-lms' ); ?></h3>
				<div class="cvlms-grid cvlms-grid-3">
					<?php
					foreach ( $courses as $c ) {
						CVLMS_Frontend::render_course_card( $c );
					}
					?>
				</div>
			<?php endif; ?>
		</div>
		<?php
		return (string) ob_get_clean();
	}
}
