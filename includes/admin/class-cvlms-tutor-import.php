<?php
/**
 * Import a Tutor LMS export file (Tutor LMS → Tools → Export, .zip of JSON).
 *
 * Flow: upload → scan & preview → run in small AJAX steps → summary.
 * Source IDs are mapped to new IDs in a persistent option so the import can
 * be resumed or re-run without creating duplicates.
 *
 * @package CartVai_LMS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tutor LMS export importer.
 */
class CVLMS_Tutor_Import {

	const JOB_OPTION = 'cvlms_tutor_import';
	const MAP_PREFIX = 'cvlms_tutor_import_map_';
	const TIME_LIMIT = 12; // Seconds of work per AJAX request.

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_action( 'admin_post_cvlms_tutor_upload', array( __CLASS__, 'handle_upload' ) );
		add_action( 'admin_post_cvlms_tutor_discard', array( __CLASS__, 'handle_discard' ) );
		add_action( 'wp_ajax_cvlms_tutor_import_step', array( __CLASS__, 'ajax_step' ) );
		add_action( 'cvlms_tutor_import_cleanup', array( __CLASS__, 'cleanup' ) );
	}

	/**
	 * Remove an uploaded export that was left unused for a day (it contains
	 * personal data such as emails and password hashes).
	 */
	public static function cleanup(): void {
		$job = self::job();
		if ( ! $job || 'running' === $job['status'] ) {
			return;
		}
		if ( ! empty( $job['root'] ) && is_dir( (string) $job['root'] ) ) {
			self::remove_dir( (string) $job['root'] );
		}
		if ( 'ready' === $job['status'] ) {
			delete_option( self::JOB_OPTION );
		}
	}

	/* ================================================================ job */

	/**
	 * Current job or null.
	 */
	public static function job(): ?array {
		$job = get_option( self::JOB_OPTION );
		return is_array( $job ) && ! empty( $job['id'] ) ? $job : null;
	}

	/**
	 * Save job.
	 *
	 * @param array $job Job.
	 */
	private static function save_job( array $job ): void {
		update_option( self::JOB_OPTION, $job, false );
	}

	/**
	 * Base folder for uploaded exports (blocked from web access).
	 */
	private static function base_dir(): string {
		$up   = wp_upload_dir();
		$base = trailingslashit( $up['basedir'] ) . 'cvlms-import';
		if ( ! is_dir( $base ) ) {
			wp_mkdir_p( $base );
		}
		if ( ! file_exists( $base . '/index.php' ) ) {
			file_put_contents( $base . '/index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
		if ( ! file_exists( $base . '/.htaccess' ) ) {
			file_put_contents( $base . '/.htaccess', "Require all denied\nDeny from all\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
		return $base;
	}

	/**
	 * Remove a job folder.
	 *
	 * @param string $dir Folder inside base_dir().
	 */
	private static function remove_dir( string $dir ): void {
		$base = realpath( self::base_dir() );
		$real = realpath( $dir );
		if ( ! $base || ! $real || 0 !== strpos( $real, $base . DIRECTORY_SEPARATOR ) ) {
			return;
		}
		$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $real, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
		foreach ( $it as $file ) {
			$file->isDir() ? rmdir( $file->getPathname() ) : wp_delete_file( $file->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
		}
		rmdir( $real ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
	}

	/**
	 * Read and decode a JSON file of the job; returns the inner `data[0].data` payload.
	 *
	 * @param array  $job  Job.
	 * @param string $rel  Path relative to the job folder.
	 */
	private static function read( array $job, string $rel ): array {
		$path = $job['dir'] . '/' . ltrim( $rel, '/' );
		if ( ! is_readable( $path ) ) {
			return array();
		}
		$json = json_decode( (string) file_get_contents( $path ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( ! is_array( $json ) || empty( $json['data'][0]['data'] ) || ! is_array( $json['data'][0]['data'] ) ) {
			return array();
		}
		return $json['data'][0]['data'];
	}

	/* =========================================================== handlers */

	/**
	 * Redirect back to the Tools tab.
	 *
	 * @param string $msg Message key.
	 */
	private static function back( string $msg ): void {
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'      => 'cvlms-settings',
					'tab'       => 'tools',
					'cvlms_msg' => $msg,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Remember an error to show on the Tools tab.
	 *
	 * @param string $message Message.
	 */
	private static function fail( string $message ): void {
		set_transient( 'cvlms_import_error_' . get_current_user_id(), $message, 10 * MINUTE_IN_SECONDS );
		self::back( 'import_failed' );
	}

	/**
	 * Last error for the current user (read once).
	 */
	public static function pop_error(): string {
		$key = 'cvlms_import_error_' . get_current_user_id();
		$msg = (string) get_transient( $key );
		delete_transient( $key );
		return $msg;
	}

	/**
	 * Upload, extract and scan an export zip.
	 */
	public static function handle_upload(): void {
		check_admin_referer( 'cvlms_tutor_upload' );
		if ( ! current_user_can( 'cvlms_manage' ) || ! current_user_can( 'upload_files' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'cartvai-lms' ), 403 );
		}
		$existing = self::job();
		if ( $existing && 'running' === $existing['status'] ) {
			self::fail( __( 'An import is already in progress. Finish or discard it first.', 'cartvai-lms' ) );
		}

		$file = isset( $_FILES['cvlms_export'] ) && is_array( $_FILES['cvlms_export'] ) ? $_FILES['cvlms_export'] : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated below.
		if ( ! $file || UPLOAD_ERR_OK !== (int) ( $file['error'] ?? UPLOAD_ERR_NO_FILE ) || empty( $file['tmp_name'] ) || ! is_uploaded_file( $file['tmp_name'] ) ) {
			self::fail( __( 'The file could not be uploaded. Check the server upload size limit and try again.', 'cartvai-lms' ) );
		}
		$name = sanitize_file_name( (string) $file['name'] );
		if ( 'zip' !== strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ) ) {
			self::fail( __( 'Please upload the .zip file created by Tutor LMS → Tools → Export.', 'cartvai-lms' ) );
		}

		if ( $existing ) {
			self::remove_dir( (string) $existing['dir'] );
			delete_option( self::JOB_OPTION );
		}

		$id  = strtolower( wp_generate_password( 20, false ) );
		$dir = self::base_dir() . '/' . $id;
		wp_mkdir_p( $dir );
		$zip = $dir . '/export.zip';
		if ( ! move_uploaded_file( $file['tmp_name'], $zip ) ) { // phpcs:ignore Generic.PHP.ForbiddenFunctions.Found -- standard upload handling into a protected folder.
			self::remove_dir( $dir );
			self::fail( __( 'The uploaded file could not be saved.', 'cartvai-lms' ) );
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		WP_Filesystem();
		$unzipped = unzip_file( $zip, $dir . '/data' );
		wp_delete_file( $zip );
		if ( is_wp_error( $unzipped ) ) {
			self::remove_dir( $dir );
			self::fail( $unzipped->get_error_message() );
		}

		// Keep only JSON files; anything else in the archive is discarded.
		$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir . '/data', FilesystemIterator::SKIP_DOTS ) );
		foreach ( $it as $f ) {
			if ( $f->isFile() && 'json' !== strtolower( $f->getExtension() ) ) {
				wp_delete_file( $f->getPathname() );
			}
		}

		$job = array(
			'id'      => $id,
			'dir'     => $dir . '/data',
			'root'    => $dir,
			'file'    => $name,
			'status'  => 'ready',
			'created' => time(),
			'user'    => get_current_user_id(),
		);
		$scan = self::scan( $job );
		if ( empty( $scan['courses'] ) ) {
			self::remove_dir( $dir );
			self::fail( __( 'No Tutor LMS courses were found in this file. Make sure it is a Tutor LMS export (.zip).', 'cartvai-lms' ) );
		}
		self::save_job( array_merge( $job, $scan ) );
		wp_clear_scheduled_hook( 'cvlms_tutor_import_cleanup' );
		wp_schedule_single_event( time() + DAY_IN_SECONDS, 'cvlms_tutor_import_cleanup' );
		self::back( 'import_ready' );
	}

	/**
	 * Discard the current job.
	 */
	public static function handle_discard(): void {
		check_admin_referer( 'cvlms_tutor_discard' );
		if ( ! current_user_can( 'cvlms_manage' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'cartvai-lms' ), 403 );
		}
		$job = self::job();
		if ( $job ) {
			self::remove_dir( (string) $job['root'] );
		}
		delete_option( self::JOB_OPTION );
		self::back( 'import_discarded' );
	}

	/* ================================================================ scan */

	/**
	 * Count what an export contains.
	 *
	 * @param array $job Job (dir set).
	 */
	private static function scan( array $job ): array {
		$courses = array();
		$site    = '';
		foreach ( (array) glob( $job['dir'] . '/courses/*', GLOB_ONLYDIR ) as $folder ) {
			$src = basename( $folder );
			if ( ! ctype_digit( $src ) ) {
				continue;
			}
			$data   = self::read( $job, "courses/{$src}/{$src}.json" );
			$course = $data['course'] ?? null;
			if ( ! is_array( $course ) || empty( $course['ID'] ) ) {
				continue;
			}
			if ( '' === $site && ! empty( $course['guid'] ) ) {
				$site = (string) wp_parse_url( html_entity_decode( (string) $course['guid'] ), PHP_URL_HOST );
			}
			$row = array(
				'src'         => (int) $course['ID'],
				'title'       => sanitize_text_field( (string) $course['post_title'] ),
				'status'      => sanitize_key( (string) $course['post_status'] ),
				'topics'      => 0,
				'lessons'     => 0,
				'quizzes'     => 0,
				'questions'   => 0,
				'fv_videos'   => 0,
				'enrollments' => 0,
				'attempts'    => 0,
				'reviews'     => 0,
				'completions' => 0,
			);
			foreach ( (array) ( $course['contents'] ?? array() ) as $topic ) {
				++$row['topics'];
				foreach ( (array) ( $topic['children'] ?? array() ) as $item ) {
					if ( 'lesson' === ( $item['post_type'] ?? '' ) ) {
						++$row['lessons'];
						$video = $item['meta']['_video'][0] ?? array();
						if ( is_array( $video ) && false !== stripos( (string) ( $video['source_shortcode'] ?? '' ), 'fvplayer' ) ) {
							++$row['fv_videos'];
						}
					} elseif ( 'tutor_quiz' === ( $item['post_type'] ?? '' ) ) {
						++$row['quizzes'];
						$row['questions'] += count( (array) ( $item['question_answer'] ?? array() ) );
					}
				}
			}
			$row['enrollments'] = count( (array) ( self::read( $job, "courses/{$src}/enrollments.json" )['enrollments'] ?? array() ) );
			$progress           = self::read( $job, "courses/{$src}/progress.json" )['progress'] ?? array();
			$row['attempts']    = count( (array) ( $progress['quiz_attempts_and_answers'] ?? array() ) );
			$row['completions'] = count( (array) ( $progress['course_completion'] ?? array() ) );
			$row['reviews']     = count( (array) ( self::read( $job, "courses/{$src}/reviews.json" )['reviews'] ?? array() ) );
			$courses[ $src ]    = $row;
		}
		return array(
			'site'    => $site ?: 'tutor-export',
			'courses' => $courses,
		);
	}

	/* ================================================================ map */

	/**
	 * Persistent ID map for the source site.
	 *
	 * @param string $site Source host.
	 */
	private static function map( string $site ): array {
		$map = get_option( self::MAP_PREFIX . md5( $site ) );
		return is_array( $map ) ? $map + array(
			'posts'     => array(),
			'questions' => array(),
			'answers'   => array(),
			'users'     => array(),
		) : array(
			'posts'     => array(),
			'questions' => array(),
			'answers'   => array(),
			'users'     => array(),
		);
	}

	/**
	 * Save map.
	 *
	 * @param string $site Source host.
	 * @param array  $map  Map.
	 */
	private static function save_map( string $site, array $map ): void {
		update_option( self::MAP_PREFIX . md5( $site ), $map, false );
	}

	/* =============================================================== runner */

	/**
	 * Build the step queue when the import starts.
	 *
	 * @param array $job     Job.
	 * @param array $options Chosen options.
	 * @param int[] $courses Selected source course IDs.
	 */
	private static function start( array $job, array $options, array $courses ): array {
		$queue = array();
		foreach ( $courses as $src ) {
			$queue[] = array( 'content', $src );
		}
		if ( $options['students'] ) {
			foreach ( $courses as $src ) {
				$queue[] = array( 'enrollments', $src );
			}
			if ( $options['progress'] ) {
				foreach ( $courses as $src ) {
					$queue[] = array( 'attempts', $src );
				}
			}
			if ( $options['reviews'] ) {
				foreach ( $courses as $src ) {
					$queue[] = array( 'reviews', $src );
				}
			}
			if ( $options['certificates'] ) {
				foreach ( $courses as $src ) {
					$queue[] = array( 'certificates', $src );
				}
			}
		}
		$job['status']   = 'running';
		$job['options']  = $options;
		$job['selected'] = $courses;
		$job['queue']    = $queue;
		$job['pos']      = 0;
		$job['offset']   = 0;
		$job['stats']    = array_fill_keys( array( 'courses', 'topics', 'lessons', 'quizzes', 'questions', 'skipped_questions', 'students_created', 'students_matched', 'enrollments', 'lesson_progress', 'attempts', 'reviews', 'certificates', 'skipped_existing', 'skipped_no_student' ), 0 );
		$job['log']      = array();
		return $job;
	}

	/**
	 * AJAX: run import steps for a few seconds.
	 */
	public static function ajax_step(): void {
		check_ajax_referer( 'cvlms_admin', 'nonce' );
		if ( ! current_user_can( 'cvlms_manage' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'cartvai-lms' ) ), 403 );
		}
		$job = self::job();
		if ( ! $job ) {
			wp_send_json_error( array( 'message' => __( 'No import is waiting. Upload the export file again.', 'cartvai-lms' ) ), 404 );
		}

		if ( 'ready' === $job['status'] ) {
			// phpcs:disable WordPress.Security.NonceVerification.Missing -- nonce checked above.
			$opts     = array(
				'students'     => ! empty( $_POST['students'] ),
				'passwords'    => ! empty( $_POST['passwords'] ),
				'progress'     => ! empty( $_POST['progress'] ),
				'reviews'      => ! empty( $_POST['reviews'] ),
				'certificates' => ! empty( $_POST['certificates'] ),
				'images'       => ! empty( $_POST['images'] ),
			);
			$selected = isset( $_POST['courses'] ) ? array_map( 'absint', explode( ',', sanitize_text_field( wp_unslash( $_POST['courses'] ) ) ) ) : array();
			// phpcs:enable
			$selected = array_values( array_intersect( $selected, array_map( 'intval', array_keys( $job['courses'] ) ) ) );
			if ( empty( $selected ) ) {
				wp_send_json_error( array( 'message' => __( 'Select at least one course.', 'cartvai-lms' ) ), 400 );
			}
			$job = self::start( $job, $opts, $selected );
			self::save_job( $job );
		}

		if ( 'running' === $job['status'] ) {
			wp_raise_memory_limit( 'admin' );
			wp_defer_term_counting( true );
			wp_suspend_cache_invalidation( true );
			$start = microtime( true );
			$map   = self::map( (string) $job['site'] );

			while ( $job['pos'] < count( $job['queue'] ) && ( microtime( true ) - $start ) < self::TIME_LIMIT ) {
				list( $type, $src ) = $job['queue'][ $job['pos'] ];
				$finished           = self::run_step( $type, (int) $src, $job, $map, $start );
				if ( $finished ) {
					++$job['pos'];
					$job['offset'] = 0;
				}
				self::save_map( (string) $job['site'], $map );
				self::save_job( $job );
			}

			wp_suspend_cache_invalidation( false );
			wp_defer_term_counting( false );

			if ( $job['pos'] >= count( $job['queue'] ) ) {
				$job['status']   = 'done';
				$job['finished'] = time();
				self::remove_dir( (string) $job['root'] );
				unset( $job['queue'] );
				update_option( 'cvlms_flush_rewrite', 1, false );
				update_option( 'cvlms_migrated_at', current_time( 'mysql' ), false );
				CVLMS_Helpers::flush_cache();
				self::save_job( $job );
			}
		}

		$total = max( 1, count( $job['queue'] ?? array() ) );
		wp_send_json_success(
			array(
				'status'  => $job['status'],
				'percent' => 'done' === $job['status'] ? 100 : (int) floor( ( $job['pos'] / $total ) * 100 ),
				'current' => 'done' === $job['status'] ? '' : self::step_label( $job ),
				'stats'   => $job['stats'],
				'log'     => array_slice( (array) $job['log'], -8 ),
			)
		);
	}

	/**
	 * Human label for the running step.
	 *
	 * @param array $job Job.
	 */
	private static function step_label( array $job ): string {
		if ( empty( $job['queue'][ $job['pos'] ] ) ) {
			return '';
		}
		list( $type, $src ) = $job['queue'][ $job['pos'] ];
		$labels             = array(
			'content'      => __( 'Course content', 'cartvai-lms' ),
			'enrollments'  => __( 'Students & enrollments', 'cartvai-lms' ),
			'attempts'     => __( 'Quiz attempts', 'cartvai-lms' ),
			'reviews'      => __( 'Reviews', 'cartvai-lms' ),
			'certificates' => __( 'Certificates', 'cartvai-lms' ),
		);
		$title              = $job['courses'][ $src ]['title'] ?? '#' . $src;
		return ( $labels[ $type ] ?? $type ) . ' — ' . $title . ( $job['offset'] ? ' (' . number_format_i18n( (int) $job['offset'] ) . ')' : '' );
	}

	/**
	 * Run (part of) one step. Returns true when the step is finished.
	 *
	 * @param string $type  Step type.
	 * @param int    $src   Source course ID.
	 * @param array  $job   Job (by reference).
	 * @param array  $map   Map (by reference).
	 * @param float  $start Request start time.
	 */
	private static function run_step( string $type, int $src, array &$job, array &$map, float $start ): bool {
		switch ( $type ) {
			case 'content':
				self::import_content( $src, $job, $map );
				return true;
			case 'enrollments':
				return self::import_enrollments( $src, $job, $map, $start );
			case 'attempts':
				return self::import_attempts( $src, $job, $map, $start );
			case 'reviews':
				self::import_reviews( $src, $job, $map );
				return true;
			case 'certificates':
				self::import_certificates( $src, $job, $map );
				return true;
		}
		return true;
	}

	/**
	 * Out of time?
	 *
	 * @param float $start Start time.
	 */
	private static function out_of_time( float $start ): bool {
		return ( microtime( true ) - $start ) >= self::TIME_LIMIT;
	}

	/**
	 * Add a log line.
	 *
	 * @param array  $job  Job.
	 * @param string $line Message.
	 */
	private static function log( array &$job, string $line ): void {
		$job['log'][] = $line;
		if ( count( $job['log'] ) > 60 ) {
			$job['log'] = array_slice( $job['log'], -60 );
		}
	}

	/* ============================================================= content */

	/**
	 * Find a previously imported post (or the map entry).
	 *
	 * @param array $map Map.
	 * @param int   $src Source ID.
	 */
	private static function mapped_post( array $map, int $src ): int {
		$id = (int) ( $map['posts'][ $src ] ?? 0 );
		return $id && get_post( $id ) ? $id : 0;
	}

	/**
	 * Clean post fields from the export.
	 *
	 * @param array  $p         Source post.
	 * @param string $post_type Target post type.
	 * @param int    $parent    Parent ID.
	 */
	private static function post_args( array $p, string $post_type, int $parent ): array {
		$status = sanitize_key( (string) ( $p['post_status'] ?? 'draft' ) );
		return array(
			'post_type'     => $post_type,
			'post_title'    => wp_strip_all_tags( (string) ( $p['post_title'] ?? '' ) ),
			'post_content'  => wp_kses_post( (string) ( $p['post_content'] ?? '' ) ),
			'post_excerpt'  => sanitize_textarea_field( (string) ( $p['post_excerpt'] ?? '' ) ),
			'post_status'   => in_array( $status, array( 'publish', 'draft', 'pending', 'private', 'future' ), true ) ? $status : 'draft',
			'post_name'     => sanitize_title( (string) ( $p['post_name'] ?? '' ) ),
			'post_parent'   => $parent,
			'menu_order'    => (int) ( $p['menu_order'] ?? 0 ),
			'post_date'     => self::mysql_date( (string) ( $p['post_date'] ?? '' ) ),
			'post_author'   => get_current_user_id(),
			'comment_status' => 'closed',
		);
	}

	/**
	 * Validate a MySQL datetime string.
	 *
	 * @param string $date Date.
	 */
	private static function mysql_date( string $date ): string {
		return preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $date ) && '0000-00-00 00:00:00' !== $date ? $date : current_time( 'mysql' );
	}

	/**
	 * First value of an exported meta array.
	 *
	 * @param array  $meta Meta.
	 * @param string $key  Key.
	 */
	private static function meta( array $meta, string $key ) {
		$v = $meta[ $key ] ?? null;
		return is_array( $v ) && array_key_exists( 0, $v ) ? $v[0] : $v;
	}

	/**
	 * Sanitize Tutor's video meta.
	 *
	 * @param mixed $video Raw.
	 */
	private static function clean_video( $video ): array {
		if ( ! is_array( $video ) ) {
			return array();
		}
		$out = array();
		foreach ( array( 'source', 'source_video_id', 'poster', 'source_external_url', 'source_shortcode', 'source_youtube', 'source_vimeo' ) as $k ) {
			if ( isset( $video[ $k ] ) && '' !== (string) $video[ $k ] ) {
				$out[ $k ] = in_array( $k, array( 'source_external_url', 'source_youtube', 'source_vimeo', 'poster' ), true ) ? esc_url_raw( (string) $video[ $k ] ) : sanitize_text_field( (string) $video[ $k ] );
			}
		}
		if ( isset( $video['runtime'] ) && is_array( $video['runtime'] ) ) {
			$r               = array_map( 'absint', $video['runtime'] );
			$out['runtime']  = $r;
			$secs            = ( $r['hours'] ?? 0 ) * 3600 + ( $r['minutes'] ?? 0 ) * 60 + ( $r['seconds'] ?? 0 );
			$out['playtime'] = $secs > 0 ? ( $secs >= 3600 ? gmdate( 'G:i:s', $secs ) : gmdate( 'i:s', $secs ) ) : '';
		}
		if ( '-1' === ( $out['source'] ?? '' ) || 1 === count( $out ) && isset( $out['source'] ) ) {
			return array();
		}
		return $out;
	}

	/**
	 * Import course, topics, lessons, quizzes and questions.
	 *
	 * @param int   $src Source course ID.
	 * @param array $job Job.
	 * @param array $map Map.
	 */
	private static function import_content( int $src, array &$job, array &$map ): void {
		$course = self::read( $job, "courses/{$src}/{$src}.json" )['course'] ?? null;
		if ( ! is_array( $course ) ) {
			self::log( $job, sprintf( /* translators: %d: course ID */ __( 'Course #%d could not be read.', 'cartvai-lms' ), $src ) );
			return;
		}
		$site = (string) $job['site'];
		$cid  = self::mapped_post( $map, $src );
		if ( $cid ) {
			++$job['stats']['skipped_existing'];
			self::log( $job, sprintf( /* translators: %s: course title */ __( '"%s" was already imported — content skipped.', 'cartvai-lms' ), get_post_field( 'post_title', $cid ) ) );
			return;
		}

		$meta = (array) ( $course['meta'] ?? array() );
		$cid  = wp_insert_post( self::post_args( $course, 'cvlms_course', 0 ), true );
		if ( is_wp_error( $cid ) ) {
			self::log( $job, $cid->get_error_message() );
			return;
		}
		$map['posts'][ $src ] = $cid;
		update_post_meta( $cid, '_cvlms_import_src', $site . ':' . $src );
		++$job['stats']['courses'];

		// Course meta.
		$level = sanitize_key( (string) self::meta( $meta, '_tutor_course_level' ) );
		update_post_meta( $cid, '_cvlms_level', array_key_exists( $level, CVLMS_Frontend::levels() ) ? $level : 'all_levels' );
		$dur = self::meta( $meta, '_course_duration' );
		if ( is_array( $dur ) ) {
			update_post_meta(
				$cid,
				'_cvlms_duration',
				array(
					'hours'   => absint( $dur['hours'] ?? 0 ),
					'minutes' => min( 59, absint( $dur['minutes'] ?? 0 ) ),
				)
			);
		}
		foreach ( array(
			'_tutor_course_benefits'          => '_cvlms_benefits',
			'_tutor_course_requirements'      => '_cvlms_requirements',
			'_tutor_course_material_includes' => '_cvlms_materials',
		) as $from => $to ) {
			$text = (string) self::meta( $meta, $from );
			if ( '' !== trim( $text ) ) {
				// Tutor stores "Label|icon-class" lines in some themes: keep the label.
				$lines = array_map(
					static function ( $line ) {
						return trim( explode( '|', $line )[0] );
					},
					preg_split( '/\r\n|\r|\n/', $text )
				);
				update_post_meta( $cid, $to, sanitize_textarea_field( implode( "\n", array_filter( $lines ) ) ) );
			}
		}
		$price_type = 'paid' === self::meta( $meta, '_tutor_course_price_type' ) ? 'paid' : 'free';
		update_post_meta( $cid, '_cvlms_price_type', $price_type );
		$wc_product = absint( self::meta( $meta, '_tutor_course_product_id' ) );
		if ( $wc_product ) {
			update_post_meta( $cid, '_cvlms_legacy_wc_product_id', $wc_product );
		}
		$settings = self::meta( $meta, '_tutor_course_settings' );
		if ( is_array( $settings ) && ! empty( $settings['enable_content_drip'] ) && 'unlock_sequentially' === ( $settings['content_drip_type'] ?? '' ) ) {
			update_post_meta( $cid, '_cvlms_sequential', 1 );
		}
		$video = self::clean_video( self::meta( $meta, '_video' ) );
		if ( $video ) {
			update_post_meta( $cid, '_cvlms_video', $video );
		}

		// Categories and tags.
		foreach ( array(
			'categories' => 'cvlms_course_cat',
			'tags'       => 'cvlms_course_tag',
		) as $key => $tax ) {
			$term_ids = array();
			foreach ( (array) ( $course['taxonomies'][ $key ] ?? array() ) as $term ) {
				$slug = sanitize_title( (string) ( $term['slug'] ?? '' ) );
				$name = sanitize_text_field( html_entity_decode( (string) ( $term['name'] ?? '' ) ) );
				if ( '' === $slug || '' === $name ) {
					continue;
				}
				$existing = get_term_by( 'slug', $slug, $tax );
				if ( $existing ) {
					$term_ids[] = (int) $existing->term_id;
				} else {
					$made = wp_insert_term( $name, $tax, array( 'slug' => $slug ) );
					if ( ! is_wp_error( $made ) ) {
						$term_ids[] = (int) $made['term_id'];
					}
				}
			}
			if ( $term_ids ) {
				wp_set_object_terms( $cid, $term_ids, $tax );
			}
		}

		// Featured image.
		if ( ! empty( $job['options']['images'] ) && ! empty( $course['thumbnail_url'] ) && wp_http_validate_url( (string) $course['thumbnail_url'] ) ) {
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
			$att = media_sideload_image( esc_url_raw( (string) $course['thumbnail_url'] ), $cid, null, 'id' );
			if ( is_wp_error( $att ) ) {
				self::log( $job, sprintf( /* translators: 1: course, 2: error */ __( 'Image for "%1$s" was not downloaded: %2$s', 'cartvai-lms' ), get_post_field( 'post_title', $cid ), $att->get_error_message() ) );
			} else {
				set_post_thumbnail( $cid, (int) $att );
			}
		}

		// Curriculum.
		foreach ( (array) ( $course['contents'] ?? array() ) as $t_index => $topic ) {
			if ( 'topics' !== ( $topic['post_type'] ?? '' ) ) {
				continue;
			}
			$targs               = self::post_args( $topic, 'cvlms_topic', $cid );
			$targs['post_status'] = 'publish';
			$targs['menu_order']  = (int) ( $topic['menu_order'] ?? $t_index );
			$tid                  = wp_insert_post( $targs, true );
			if ( is_wp_error( $tid ) ) {
				continue;
			}
			$map['posts'][ (int) $topic['ID'] ] = $tid;
			++$job['stats']['topics'];

			foreach ( (array) ( $topic['children'] ?? array() ) as $item ) {
				$ptype = (string) ( $item['post_type'] ?? '' );
				if ( 'lesson' === $ptype ) {
					self::import_lesson( $item, $tid, $cid, $job, $map );
				} elseif ( 'tutor_quiz' === $ptype ) {
					self::import_quiz( $item, $tid, $cid, $job, $map );
				}
			}
		}
		self::log( $job, sprintf( /* translators: %s: course title */ __( 'Imported course "%s".', 'cartvai-lms' ), get_post_field( 'post_title', $cid ) ) );
	}

	/**
	 * Import a lesson.
	 *
	 * @param array $item Source lesson.
	 * @param int   $tid  Topic ID.
	 * @param int   $cid  Course ID.
	 * @param array $job  Job.
	 * @param array $map  Map.
	 */
	private static function import_lesson( array $item, int $tid, int $cid, array &$job, array &$map ): void {
		$lid = wp_insert_post( self::post_args( $item, 'cvlms_lesson', $tid ), true );
		if ( is_wp_error( $lid ) ) {
			return;
		}
		$map['posts'][ (int) $item['ID'] ] = $lid;
		++$job['stats']['lessons'];
		$meta = (array) ( $item['meta'] ?? array() );
		update_post_meta( $lid, '_cvlms_course_id', $cid );
		$video = self::clean_video( self::meta( $meta, '_video' ) );
		if ( $video ) {
			update_post_meta( $lid, '_cvlms_video', $video );
		}
		if ( in_array( (string) self::meta( $meta, '_is_preview' ), array( '1', 'yes', 'on' ), true ) ) {
			update_post_meta( $lid, '_cvlms_is_preview', 1 );
		}
	}

	/**
	 * Import a quiz with questions and answers.
	 *
	 * @param array $item Source quiz.
	 * @param int   $tid  Topic ID.
	 * @param int   $cid  Course ID.
	 * @param array $job  Job.
	 * @param array $map  Map.
	 */
	private static function import_quiz( array $item, int $tid, int $cid, array &$job, array &$map ): void {
		global $wpdb;
		$qid = wp_insert_post( self::post_args( $item, 'cvlms_quiz', $tid ), true );
		if ( is_wp_error( $qid ) ) {
			return;
		}
		$map['posts'][ (int) $item['ID'] ] = $qid;
		++$job['stats']['quizzes'];
		update_post_meta( $qid, '_cvlms_course_id', $cid );

		$opt = self::meta( (array) ( $item['meta'] ?? array() ), 'tutor_quiz_option' );
		$opt = is_array( $opt ) ? $opt : array();
		update_post_meta(
			$qid,
			'_cvlms_quiz_options',
			array(
				'attempts_allowed'  => absint( $opt['attempts_allowed'] ?? 10 ),
				'passing_grade'     => min( 100, max( 0, (float) ( $opt['passing_grade'] ?? 80 ) ) ),
				'time_limit'        => array(
					'time_value' => absint( $opt['time_limit']['time_value'] ?? 0 ),
					'time_type'  => sanitize_key( (string) ( $opt['time_limit']['time_type'] ?? 'minutes' ) ),
				),
				'reveal_answers'    => 'pass_or_final',
				'shuffle_questions' => 'rand' === ( $opt['questions_order'] ?? '' ) ? 1 : 0,
				'shuffle_answers'   => 0,
			)
		);

		$q_tbl = CVLMS_Install::table_name( 'quiz_questions' );
		$a_tbl = CVLMS_Install::table_name( 'quiz_answers' );
		foreach ( (array) ( $item['question_answer'] ?? array() ) as $order => $qa ) {
			$q    = (array) ( $qa['question'] ?? array() );
			$type = sanitize_key( (string) ( $q['question_type'] ?? '' ) );
			if ( ! in_array( $type, CVLMS_Quizzes::TYPES, true ) ) {
				++$job['stats']['skipped_questions'];
			}
			// phpcs:disable WordPress.DB.DirectDatabaseQuery
			$wpdb->insert(
				$q_tbl,
				array(
					'quiz_id'              => $qid,
					'question_title'       => sanitize_text_field( (string) ( $q['question_title'] ?? '' ) ),
					'question_description' => wp_kses_post( (string) ( $q['question_description'] ?? '' ) ),
					'answer_explanation'   => wp_kses_post( (string) ( $q['answer_explanation'] ?? '' ) ),
					'question_type'        => $type ?: 'single_choice',
					'question_mark'        => max( 0, (float) ( $q['question_mark'] ?? 1 ) ),
					'question_order'       => absint( $q['question_order'] ?? $order + 1 ),
				),
				array( '%d', '%s', '%s', '%s', '%s', '%f', '%d' )
			);
			$new_q = (int) $wpdb->insert_id;
			if ( ! $new_q ) {
				continue;
			}
			$map['questions'][ (int) ( $q['question_id'] ?? 0 ) ] = $new_q;
			++$job['stats']['questions'];
			foreach ( (array) ( $qa['answers'] ?? array() ) as $a_index => $a ) {
				$wpdb->insert(
					$a_tbl,
					array(
						'question_id'  => $new_q,
						'answer_title' => sanitize_text_field( (string) ( $a['answer_title'] ?? '' ) ),
						'is_correct'   => empty( $a['is_correct'] ) ? 0 : 1,
						'answer_order' => absint( $a['answer_order'] ?? 0 ) ?: $a_index + 1,
					),
					array( '%d', '%s', '%d', '%d' )
				);
				if ( $wpdb->insert_id ) {
					$map['answers'][ (int) ( $a['answer_id'] ?? 0 ) ] = (int) $wpdb->insert_id;
				}
			}
			// phpcs:enable
		}
	}

	/* =========================================================== students */

	/**
	 * Find or create the local account for an exported student.
	 *
	 * New accounts only ever get the "customer" (or "subscriber") role: roles
	 * in the file are ignored so an export cannot grant admin access.
	 *
	 * @param array $student Exported WP_User.
	 * @param array $meta    Exported user meta.
	 * @param array $job     Job.
	 * @param array $map     Map.
	 */
	private static function ensure_user( array $student, array $meta, array &$job, array &$map ): int {
		$src = absint( $student['ID'] ?? ( $student['data']['ID'] ?? 0 ) );
		if ( ! $src ) {
			return 0;
		}
		if ( ! empty( $map['users'][ $src ] ) && get_userdata( (int) $map['users'][ $src ] ) ) {
			return (int) $map['users'][ $src ];
		}
		$data  = (array) ( $student['data'] ?? array() );
		$email = sanitize_email( (string) ( $data['user_email'] ?? '' ) );
		if ( ! is_email( $email ) ) {
			return 0;
		}
		$existing = get_user_by( 'email', $email );
		if ( $existing ) {
			$map['users'][ $src ] = (int) $existing->ID;
			++$job['stats']['students_matched'];
			return (int) $existing->ID;
		}

		$login = sanitize_user( (string) ( $data['user_login'] ?? '' ), true );
		if ( '' === $login || username_exists( $login ) ) {
			$base  = sanitize_user( strstr( $email, '@', true ), true ) ?: 'student';
			$login = $base;
			$n     = 1;
			while ( username_exists( $login ) ) {
				$login = $base . ++$n;
			}
		}
		$first = sanitize_text_field( (string) self::meta( $meta, 'first_name' ) );
		$last  = sanitize_text_field( (string) self::meta( $meta, 'last_name' ) );
		$uid   = wp_insert_user(
			array(
				'user_login'      => $login,
				'user_email'      => $email,
				'user_pass'       => wp_generate_password( 24 ),
				'display_name'    => sanitize_text_field( (string) ( $data['display_name'] ?? $login ) ),
				'first_name'      => $first,
				'last_name'       => $last,
				'user_registered' => self::mysql_date( (string) ( $data['user_registered'] ?? '' ) ),
				'role'            => get_role( 'customer' ) ? 'customer' : 'subscriber',
			)
		);
		if ( is_wp_error( $uid ) ) {
			return 0;
		}

		// Keep the student's existing password: copy the stored hash as-is.
		$hash = (string) ( $data['user_pass'] ?? '' );
		if ( ! empty( $job['options']['passwords'] ) && preg_match( '#^(\$wp\$2y\$|\$P\$|\$H\$|\$2y\$|\$argon2id?\$)[./0-9A-Za-z$=,+]{20,}$#', $hash ) ) {
			global $wpdb;
			$wpdb->update( $wpdb->users, array( 'user_pass' => $hash ), array( 'ID' => $uid ), array( '%s' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			clean_user_cache( $uid );
		}

		$phone = sanitize_text_field( (string) self::meta( $meta, 'billing_phone' ) );
		if ( '' !== $phone ) {
			update_user_meta( $uid, 'billing_phone', $phone );
		}
		update_user_meta( $uid, '_cvlms_import_src', $job['site'] . ':' . $src );
		$map['users'][ $src ] = $uid;
		++$job['stats']['students_created'];
		return (int) $uid;
	}

	/**
	 * Map Tutor enrollment statuses.
	 *
	 * @param string $status Tutor status.
	 */
	private static function enrollment_status( string $status ): string {
		$status = strtolower( $status );
		if ( in_array( $status, array( 'completed', 'complete', 'processing', 'approved', 'publish' ), true ) ) {
			return 'cvlms-active';
		}
		if ( in_array( $status, array( 'pending', 'on-hold', 'on_hold' ), true ) ) {
			return 'cvlms-pending';
		}
		return 'cvlms-cancelled';
	}

	/**
	 * Import enrollments (and students, and lesson progress) in batches.
	 *
	 * @param int   $src   Source course ID.
	 * @param array $job   Job.
	 * @param array $map   Map.
	 * @param float $start Start time.
	 */
	private static function import_enrollments( int $src, array &$job, array &$map, float $start ): bool {
		global $wpdb;
		$cid = self::mapped_post( $map, $src );
		if ( ! $cid ) {
			return true;
		}
		$rows     = (array) ( self::read( $job, "courses/{$src}/enrollments.json" )['enrollments'] ?? array() );
		$total    = count( $rows );
		$prog_tbl = CVLMS_Install::table_name( 'progress' );

		for ( $i = (int) $job['offset']; $i < $total; $i++ ) {
			if ( self::out_of_time( $start ) ) {
				$job['offset'] = $i;
				return false;
			}
			$row     = (array) $rows[ $i ];
			$student = $row['student'] ?? null;
			if ( ! is_array( $student ) ) {
				++$job['stats']['skipped_no_student'];
				continue;
			}
			$meta = is_array( $row['student_meta'] ?? null ) ? $row['student_meta'] : array();
			$uid  = self::ensure_user( $student, $meta, $job, $map );
			if ( ! $uid ) {
				++$job['stats']['skipped_no_student'];
				continue;
			}

			$enr    = (array) ( $row['enrollment'] ?? array() );
			$status = self::enrollment_status( (string) ( $enr['post_status'] ?? '' ) );
			$exists = CVLMS_Enrollment::get_enrollment( $cid, $uid );
			if ( ! $exists ) {
				$eid = wp_insert_post(
					array(
						'post_type'   => 'cvlms_enrollment',
						/* translators: 1: user ID, 2: course ID. */
						'post_title'  => sprintf( __( 'Enrollment – User #%1$d – Course #%2$d', 'cartvai-lms' ), $uid, $cid ),
						'post_status' => $status,
						'post_author' => $uid,
						'post_parent' => $cid,
						'post_date'   => self::mysql_date( (string) ( $enr['post_date'] ?? '' ) ),
					),
					true
				);
				if ( ! is_wp_error( $eid ) && $eid ) {
					++$job['stats']['enrollments'];
					$order = absint( self::meta( (array) ( $row['enrollment_meta'] ?? array() ), '_tutor_enrolled_by_order_id' ) );
					if ( $order ) {
						update_post_meta( $eid, '_cvlms_legacy_order_id', $order );
					}
				}
			} elseif ( 'cvlms-active' === $status && 'cvlms-active' !== $exists->post_status ) {
				wp_update_post(
					array(
						'ID'          => $exists->ID,
						'post_status' => 'cvlms-active',
					)
				);
			}

			// Lesson completion stored by Tutor as user meta `_tutor_completed_lesson_id_{lesson}`.
			if ( ! empty( $job['options']['progress'] ) ) {
				foreach ( $meta as $key => $value ) {
					if ( 0 !== strpos( (string) $key, '_tutor_completed_lesson_id_' ) ) {
						continue;
					}
					$lesson = (int) ( $map['posts'][ absint( substr( (string) $key, 27 ) ) ] ?? 0 );
					if ( ! $lesson || CVLMS_Helpers::get_course_id_for_content( $lesson ) !== $cid ) {
						continue;
					}
					$ts   = absint( is_array( $value ) ? ( $value[0] ?? 0 ) : $value );
					$done = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
						$wpdb->prepare(
							"INSERT IGNORE INTO {$prog_tbl} (user_id, course_id, item_id, item_type, completed_at) VALUES (%d, %d, %d, 'lesson', %s)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
							$uid,
							$cid,
							$lesson,
							$ts ? get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $ts ) ) : current_time( 'mysql' )
						)
					);
					$job['stats']['lesson_progress'] += (int) $done;
				}
			}
		}
		return true;
	}

	/* ============================================================ attempts */

	/**
	 * Import quiz attempts in batches.
	 *
	 * @param int   $src   Source course ID.
	 * @param array $job   Job.
	 * @param array $map   Map.
	 * @param float $start Start time.
	 */
	private static function import_attempts( int $src, array &$job, array &$map, float $start ): bool {
		global $wpdb;
		$cid = self::mapped_post( $map, $src );
		if ( ! $cid ) {
			return true;
		}
		$rows     = (array) ( self::read( $job, "courses/{$src}/progress.json" )['progress']['quiz_attempts_and_answers'] ?? array() );
		$total    = count( $rows );
		$att_tbl  = CVLMS_Install::table_name( 'quiz_attempts' );
		$aa_tbl   = CVLMS_Install::table_name( 'quiz_attempt_answers' );
		$prog_tbl = CVLMS_Install::table_name( 'progress' );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		for ( $i = (int) $job['offset']; $i < $total; $i++ ) {
			if ( self::out_of_time( $start ) ) {
				$job['offset'] = $i;
				return false;
			}
			$a    = (array) $rows[ $i ];
			$uid  = (int) ( $map['users'][ absint( $a['user_id'] ?? 0 ) ] ?? 0 );
			$quiz = (int) ( $map['posts'][ absint( $a['quiz_id'] ?? 0 ) ] ?? 0 );
			if ( ! $uid || ! $quiz ) {
				++$job['stats']['skipped_no_student'];
				continue;
			}
			$started = self::mysql_date( (string) ( $a['attempt_started_at'] ?? '' ) );
			$dupe    = $wpdb->get_var( $wpdb->prepare( "SELECT attempt_id FROM {$att_tbl} WHERE user_id = %d AND quiz_id = %d AND started_at = %s LIMIT 1", $uid, $quiz, $started ) );
			if ( $dupe ) {
				continue;
			}
			$info    = (array) ( $a['attempt_info'] ?? array() );
			$total_m = (float) ( $a['total_marks'] ?? 0 );
			$earned  = (float) ( $a['earned_marks'] ?? 0 );
			$pass_g  = (float) ( $info['passing_grade'] ?? 80 );
			$result  = sanitize_key( (string) ( $a['result'] ?? '' ) );
			if ( ! in_array( $result, array( 'pass', 'fail' ), true ) ) {
				$result = $total_m > 0 && ( $earned / $total_m ) * 100 >= $pass_g ? 'pass' : 'fail';
			}
			$wpdb->insert(
				$att_tbl,
				array(
					'course_id'            => $cid,
					'quiz_id'              => $quiz,
					'user_id'              => $uid,
					'total_questions'      => absint( $a['total_questions'] ?? 0 ),
					'total_answered'       => absint( $a['total_answered_questions'] ?? 0 ),
					'total_marks'          => $total_m,
					'earned_marks'         => $earned,
					'passing_grade'        => $pass_g,
					'quiz_time_seconds'    => absint( $info['time_limit']['time_limit_seconds'] ?? 0 ),
					'result'               => $result,
					'attempt_ip'           => sanitize_text_field( (string) ( $a['attempt_ip'] ?? '' ) ),
					'is_manually_reviewed' => empty( $a['is_manually_reviewed'] ) ? 0 : 1,
					'started_at'           => $started,
					'ended_at'             => self::mysql_date( (string) ( $a['attempt_ended_at'] ?? $started ) ),
				),
				array( '%d', '%d', '%d', '%d', '%d', '%f', '%f', '%f', '%d', '%s', '%s', '%d', '%s', '%s' )
			);
			$attempt_id = (int) $wpdb->insert_id;
			if ( ! $attempt_id ) {
				continue;
			}
			++$job['stats']['attempts'];

			foreach ( (array) ( $a['quiz_attempt_answers'] ?? array() ) as $ans ) {
				$given = $ans['given_answer'] ?? array();
				$given = is_array( $given ) ? $given : ( is_string( $given ) && is_serialized( $given ) ? array() : array( $given ) );
				$ids   = array();
				foreach ( $given as $g ) {
					$new = (int) ( $map['answers'][ absint( $g ) ] ?? 0 );
					if ( $new ) {
						$ids[] = $new;
					}
				}
				$wpdb->insert(
					$aa_tbl,
					array(
						'attempt_id'    => $attempt_id,
						'user_id'       => $uid,
						'quiz_id'       => $quiz,
						'question_id'   => (int) ( $map['questions'][ absint( $ans['question_id'] ?? 0 ) ] ?? 0 ),
						'given_answer'  => wp_json_encode( $ids ),
						'question_mark' => (float) ( $ans['question_mark'] ?? 1 ),
						'achieved_mark' => (float) ( $ans['achieved_mark'] ?? 0 ),
						'is_correct'    => empty( $ans['is_correct'] ) ? 0 : 1,
					),
					array( '%d', '%d', '%d', '%d', '%s', '%f', '%f', '%d' )
				);
			}

			if ( 'pass' === $result ) {
				$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$prog_tbl} (user_id, course_id, item_id, item_type, completed_at) VALUES (%d, %d, %d, 'quiz', %s)", $uid, $cid, $quiz, self::mysql_date( (string) ( $a['attempt_ended_at'] ?? '' ) ) ) );
			}
		}
		// phpcs:enable
		return true;
	}

	/* ===================================================== reviews & certs */

	/**
	 * Import ratings/reviews.
	 *
	 * @param int   $src Source course ID.
	 * @param array $job Job.
	 * @param array $map Map.
	 */
	private static function import_reviews( int $src, array &$job, array &$map ): void {
		$cid = self::mapped_post( $map, $src );
		if ( ! $cid ) {
			return;
		}
		foreach ( (array) ( self::read( $job, "courses/{$src}/reviews.json" )['reviews'] ?? array() ) as $row ) {
			$r   = (array) ( $row['review'] ?? array() );
			$uid = (int) ( $map['users'][ absint( $r['user_id'] ?? 0 ) ] ?? 0 );
			$key = $job['site'] . ':' . absint( $r['comment_ID'] ?? 0 );
			if ( ! $uid ) {
				++$job['stats']['skipped_no_student'];
				continue;
			}
			$dupe = get_comments(
				array(
					'meta_key'   => '_cvlms_import_src', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- small, one-off admin import.
					'meta_value' => $key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
					'count'      => true,
					'type'       => 'cvlms_course_rating',
					'status'     => 'all',
				)
			);
			if ( $dupe ) {
				continue;
			}
			$user = get_userdata( $uid );
			$id   = wp_insert_comment(
				array(
					'comment_post_ID'      => $cid,
					'comment_author'       => $user ? $user->display_name : '',
					'comment_author_email' => $user ? $user->user_email : '',
					'comment_content'      => sanitize_textarea_field( (string) ( $r['comment_content'] ?? '' ) ),
					'comment_type'         => 'cvlms_course_rating',
					'comment_approved'     => in_array( (string) ( $r['comment_approved'] ?? '' ), array( '1', 'approved' ), true ) ? 1 : 0,
					'comment_date'         => self::mysql_date( (string) ( $r['comment_date'] ?? '' ) ),
					'user_id'              => $uid,
				)
			);
			if ( $id ) {
				$rating = min( 5, max( 1, absint( self::meta( (array) ( $row['review_meta'] ?? array() ), 'tutor_rating' ) ) ) );
				update_comment_meta( $id, 'cvlms_rating', $rating );
				update_comment_meta( $id, '_cvlms_import_src', $key );
				++$job['stats']['reviews'];
			}
		}
	}

	/**
	 * Turn Tutor course completions into certificates.
	 *
	 * @param int   $src Source course ID.
	 * @param array $job Job.
	 * @param array $map Map.
	 */
	private static function import_certificates( int $src, array &$job, array &$map ): void {
		global $wpdb;
		$cid = self::mapped_post( $map, $src );
		if ( ! $cid ) {
			return;
		}
		$tbl  = CVLMS_Install::table_name( 'certificates' );
		$rows = (array) ( self::read( $job, "courses/{$src}/progress.json" )['progress']['course_completion'] ?? array() );
		foreach ( $rows as $row ) {
			$c   = (array) ( $row['completion'] ?? array() );
			$uid = (int) ( $map['users'][ absint( $c['user_id'] ?? 0 ) ] ?? 0 );
			if ( ! $uid ) {
				++$job['stats']['skipped_no_student'];
				continue;
			}
			// Keep the Tutor certificate hash so old IDs still verify.
			$code = strtoupper( preg_replace( '/[^A-Za-z0-9-]/', '', (string) ( $c['comment_content'] ?? '' ) ) );
			if ( strlen( $code ) < 8 || CVLMS_Certificates::get_by_code( $code ) ) {
				$code = 'CV-' . strtoupper( wp_generate_password( 10, false ) );
			}
			$ok = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->prepare(
					"INSERT IGNORE INTO {$tbl} (user_id, course_id, cert_code, issued_at) VALUES (%d, %d, %s, %s)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$uid,
					$cid,
					$code,
					self::mysql_date( (string) ( $c['comment_date'] ?? '' ) )
				)
			);
			$job['stats']['certificates'] += (int) $ok;
		}
	}
}
