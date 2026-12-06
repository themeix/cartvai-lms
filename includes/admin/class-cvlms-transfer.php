<?php
/**
 * Move CartVai LMS data between sites: export to one .zip, import on another.
 *
 * The file holds courses, topics, lessons, quizzes, questions, videos, course
 * categories, media and (optionally) students with their enrollments,
 * progress, quiz attempts, certificates, reviews, Q&A and announcements.
 *
 * Every ID is remapped on import. The source → target ID map is kept per
 * source site, so importing a newer export from the same site updates the
 * content that was imported before instead of duplicating it.
 *
 * @package CartVai_LMS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * LMS export / import.
 */
class CVLMS_Transfer {

	const FORMAT     = 'cartvai-lms';
	const VERSION    = 1;
	const JOB_OPTION = 'cvlms_transfer_job';
	const MAP_PREFIX = 'cvlms_transfer_map_';
	const TIME_LIMIT = 12;
	const BATCH      = 400;

	/** Content post types, parents first. */
	const CONTENT_TYPES = array( 'cvlms_course', 'cvlms_topic', 'cvlms_lesson', 'cvlms_quiz' );

	/** Post statuses that are exported. */
	const STATUSES = array( 'publish', 'draft', 'pending', 'private', 'future' );

	/** Post meta that is never copied. */
	const SKIP_META = array( '_edit_lock', '_edit_last', '_wp_old_slug', '_wp_old_date', '_wp_desired_post_slug', '_wp_trash_meta_status', '_wp_trash_meta_time', '_thumbnail_id', '_cvlms_order_id', '_cvlms_import_src' );

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_action( 'admin_post_cvlms_lms_export', array( __CLASS__, 'handle_export' ) );
		add_action( 'admin_post_cvlms_lms_upload', array( __CLASS__, 'handle_upload' ) );
		add_action( 'admin_post_cvlms_lms_discard', array( __CLASS__, 'handle_discard' ) );
		add_action( 'wp_ajax_cvlms_lms_import_step', array( __CLASS__, 'ajax_step' ) );
		add_action( 'cvlms_transfer_cleanup', array( __CLASS__, 'cleanup' ) );
	}

	/* ============================================================ helpers */

	/**
	 * Protected working folder (shared with the Tutor importer).
	 */
	public static function base_dir(): string {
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
	 * Remove a folder inside base_dir().
	 *
	 * @param string $dir Folder.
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
	 * Stable ID of this site, used to recognise exports from it.
	 */
	private static function site_uid(): string {
		$uid = (string) get_option( 'cvlms_site_uid' );
		if ( '' === $uid ) {
			$uid = wp_generate_uuid4();
			update_option( 'cvlms_site_uid', $uid, false );
		}
		return $uid;
	}

	/**
	 * Redirect to the Tools tab.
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
			) . '#cvlms-transfer'
		);
		exit;
	}

	/**
	 * Store an error for the Tools tab and go back.
	 *
	 * @param string $message Message.
	 */
	private static function fail( string $message ): void {
		set_transient( 'cvlms_transfer_error_' . get_current_user_id(), $message, 10 * MINUTE_IN_SECONDS );
		self::back( 'transfer_failed' );
	}

	/**
	 * Last error (read once).
	 */
	public static function pop_error(): string {
		$key = 'cvlms_transfer_error_' . get_current_user_id();
		$msg = (string) get_transient( $key );
		delete_transient( $key );
		return $msg;
	}

	/**
	 * IDs as a safe SQL list.
	 *
	 * @param int[] $ids IDs.
	 */
	private static function in( array $ids ): string {
		$ids = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
		return $ids ? implode( ',', $ids ) : '0';
	}

	/* ============================================================= export */

	/**
	 * Courses that can be exported.
	 *
	 * @return WP_Post[]
	 */
	public static function export_courses(): array {
		return get_posts(
			array(
				'post_type'      => 'cvlms_course',
				'post_status'    => self::STATUSES,
				'posts_per_page' => -1,
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);
	}

	/**
	 * Build and download the export file.
	 */
	public static function handle_export(): void {
		check_admin_referer( 'cvlms_lms_export' );
		if ( ! current_user_can( 'cvlms_manage' ) || ! current_user_can( 'export' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'cartvai-lms' ), 403 );
		}
		if ( ! class_exists( 'ZipArchive' ) ) {
			self::fail( __( 'The PHP Zip extension is missing on this server, so the export file cannot be created.', 'cartvai-lms' ) );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- nonce checked above.
		$courses = isset( $_POST['courses'] ) && is_array( $_POST['courses'] ) ? array_map( 'absint', wp_unslash( $_POST['courses'] ) ) : array();
		$opts    = array(
			'students' => ! empty( $_POST['students'] ) && current_user_can( 'list_users' ),
			'media'    => ! empty( $_POST['media'] ),
			'settings' => ! empty( $_POST['settings'] ),
		);
		// phpcs:enable
		$courses = array_values(
			array_filter(
				$courses,
				static function ( $id ) {
					return 'cvlms_course' === get_post_type( $id );
				}
			)
		);
		if ( empty( $courses ) ) {
			self::fail( __( 'Select at least one course to export.', 'cartvai-lms' ) );
		}

		wp_raise_memory_limit( 'admin' );
		$dir = self::base_dir() . '/export-' . strtolower( wp_generate_password( 16, false ) );
		wp_mkdir_p( $dir . '/data' );

		try {
			$manifest = self::write_export( $dir, $courses, $opts );
		} catch ( Throwable $e ) {
			self::remove_dir( $dir );
			self::fail( $e->getMessage() );
		}

		$zip_path = $dir . '/export.zip';
		$zip      = new ZipArchive();
		if ( true !== $zip->open( $zip_path, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) {
			self::remove_dir( $dir );
			self::fail( __( 'The export file could not be created.', 'cartvai-lms' ) );
		}
		$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ) );
		foreach ( $it as $f ) {
			$path = $f->getPathname();
			if ( $f->isFile() && $path !== $zip_path ) {
				$zip->addFile( $path, ltrim( str_replace( '\\', '/', substr( $path, strlen( $dir ) ) ), '/' ) );
			}
		}
		$zip->close();

		$name = sanitize_file_name( 'cartvai-lms-' . wp_parse_url( home_url(), PHP_URL_HOST ) . '-' . gmdate( 'Y-m-d-His' ) . '.zip' );
		nocache_headers();
		header( 'Content-Type: application/zip' );
		header( 'Content-Disposition: attachment; filename="' . $name . '"' );
		header( 'Content-Length: ' . (string) filesize( $zip_path ) );
		while ( ob_get_level() ) {
			ob_end_clean();
		}
		readfile( $zip_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		self::remove_dir( $dir );
		unset( $manifest );
		exit;
	}

	/**
	 * Write all export files into $dir.
	 *
	 * @param string $dir     Folder.
	 * @param int[]  $courses Course IDs.
	 * @param array  $opts    Options.
	 * @return array Manifest.
	 * @throws RuntimeException When a file cannot be written.
	 */
	private static function write_export( string $dir, array $courses, array $opts ): array {
		global $wpdb;
		$counts = array();
		$users  = array();
		$media  = array();

		// Content IDs: topics under the courses, lessons/quizzes under the topics or linked to the courses.
		$topics = $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'cvlms_topic' AND post_parent IN (" . self::in( $courses ) . ')' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Own tables; ID lists are absint()-ed by self::in().
		$items  = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Own tables; ID lists are absint()-ed by self::in().
			"SELECT DISTINCT p.ID FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_cvlms_course_id'
			 WHERE p.post_type IN ('cvlms_lesson','cvlms_quiz') AND ( p.post_parent IN (" . self::in( $topics ) . ') OR m.meta_value IN (' . self::in( $courses ) . ') )' // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Own tables; ID lists are absint()-ed by self::in().
		);
		$quizzes = $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'cvlms_quiz' AND ID IN (" . self::in( $items ) . ')' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Own tables; ID lists are absint()-ed by self::in().
		$ids     = array_merge( $courses, $topics, $items );
		$status  = "'" . implode( "','", self::STATUSES ) . "'";

		// Posts.
		$fh = self::open( $dir . '/data/posts.jsonl' );
		$n  = 0;
		foreach ( self::CONTENT_TYPES as $type ) {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->posts} WHERE post_type = %s AND post_status IN ({$status}) AND ID IN (" . self::in( $ids ) . ') ORDER BY post_parent, menu_order, ID', $type ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Own tables; ID lists are absint()-ed by self::in().
			foreach ( $rows as $p ) {
				$row = self::export_post( $p, $media );
				$users[ (int) $p->post_author ] = true;
				fwrite( $fh, wp_json_encode( $row ) . "\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
				++$n;
			}
		}
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		$counts['posts'] = $n;

		// Course categories.
		$terms = array();
		foreach ( get_terms( array( 'taxonomy' => 'cvlms_course_cat', 'hide_empty' => false ) ) ?: array() as $t ) {
			if ( $t instanceof WP_Term ) {
				$parent  = $t->parent ? get_term( $t->parent, 'cvlms_course_cat' ) : null;
				$terms[] = array(
					'slug'        => $t->slug,
					'name'        => $t->name,
					'description' => $t->description,
					'parent'      => $parent instanceof WP_Term ? $parent->slug : '',
				);
			}
		}
		self::put( $dir . '/data/terms.json', $terms );

		// Videos table.
		$counts['videos'] = self::dump_table( $dir . '/data/videos.jsonl', 'SELECT * FROM ' . CVLMS_Install::table_name( 'videos' ) . ' WHERE 1=1', 'id' );

		// Questions with their answers.
		$q_tbl = CVLMS_Install::table_name( 'quiz_questions' );
		$a_tbl = CVLMS_Install::table_name( 'quiz_answers' );
		$fh    = self::open( $dir . '/data/questions.jsonl' );
		$n     = 0;
		$last  = 0;
		do {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$q_tbl} WHERE quiz_id IN (" . self::in( $quizzes ) . ') AND question_id > %d ORDER BY question_id LIMIT 500', $last ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Own tables; ID lists are absint()-ed by self::in().
			foreach ( $rows as $q ) {
				$q['answers'] = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$a_tbl} WHERE question_id = %d ORDER BY answer_order, answer_id", $q['question_id'] ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Own tables; ID lists are absint()-ed by self::in().
				fwrite( $fh, wp_json_encode( $q ) . "\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
				$last = (int) $q['question_id'];
				++$n;
			}
		} while ( count( $rows ) === 500 );
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		$counts['questions'] = $n;

		if ( $opts['students'] ) {
			$cin = self::in( $courses );
			$iin = self::in( $items );

			// Enrollments.
			$fh   = self::open( $dir . '/data/enrollments.jsonl' );
			$rows = $wpdb->get_results( "SELECT * FROM {$wpdb->posts} WHERE post_type = 'cvlms_enrollment' AND post_parent IN ({$cin}) ORDER BY ID" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Own tables; ID lists are absint()-ed by self::in().
			foreach ( $rows as $p ) {
				$users[ (int) $p->post_author ] = true;
				fwrite( $fh, wp_json_encode( self::export_post( $p, $media ) ) . "\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
			}
			fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			$counts['enrollments'] = count( $rows );

			// Plain tables.
			$counts['progress']      = self::dump_table( $dir . '/data/progress.jsonl', 'SELECT * FROM ' . CVLMS_Install::table_name( 'progress' ) . " WHERE course_id IN ({$cin})", 'id', $users );
			$counts['certificates']  = self::dump_table( $dir . '/data/certificates.jsonl', 'SELECT * FROM ' . CVLMS_Install::table_name( 'certificates' ) . " WHERE course_id IN ({$cin})", 'id', $users );
			$counts['qa']            = self::dump_table( $dir . '/data/qa.jsonl', 'SELECT * FROM ' . CVLMS_Install::table_name( 'qa' ) . " WHERE course_id IN ({$cin})", 'id', $users );
			$counts['announcements'] = self::dump_table( $dir . '/data/announcements.jsonl', 'SELECT * FROM ' . CVLMS_Install::table_name( 'announcements' ) . " WHERE course_id IN ({$cin})", 'id', $users, 'author_id' );

			// Attempts with their answers.
			$t_att = CVLMS_Install::table_name( 'quiz_attempts' );
			$t_aa  = CVLMS_Install::table_name( 'quiz_attempt_answers' );
			$fh    = self::open( $dir . '/data/attempts.jsonl' );
			$n     = 0;
			$last  = 0;
			do {
				$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t_att} WHERE quiz_id IN ({$iin}) AND attempt_id > %d ORDER BY attempt_id LIMIT 500", $last ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Own tables; ID lists are absint()-ed by self::in().
				$by   = array();
				if ( $rows ) {
					$aids = self::in( wp_list_pluck( $rows, 'attempt_id' ) );
					foreach ( $wpdb->get_results( "SELECT * FROM {$t_aa} WHERE attempt_id IN ({$aids}) ORDER BY id", ARRAY_A ) as $a ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Own tables; ID lists are absint()-ed by self::in().
						$by[ (int) $a['attempt_id'] ][] = $a;
					}
				}
				foreach ( $rows as $r ) {
					$r['answers']                 = $by[ (int) $r['attempt_id'] ] ?? array();
					$users[ (int) $r['user_id'] ] = true;
					fwrite( $fh, wp_json_encode( $r ) . "\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
					$last = (int) $r['attempt_id'];
					++$n;
				}
			} while ( count( $rows ) === 500 );
			fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			$counts['attempts'] = $n;

			// Reviews and other comments on the courses.
			$fh   = self::open( $dir . '/data/comments.jsonl' );
			$rows = $wpdb->get_results( "SELECT * FROM {$wpdb->comments} WHERE comment_post_ID IN ({$cin}) AND comment_approved IN ('0','1') ORDER BY comment_ID", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Own tables; ID lists are absint()-ed by self::in().
			foreach ( $rows as $c ) {
				$meta = array();
				foreach ( get_comment_meta( (int) $c['comment_ID'] ) as $k => $vals ) {
					if ( 0 === strpos( $k, 'cvlms_' ) || 'rating' === $k ) {
						$meta[ $k ] = array_map( 'maybe_unserialize', $vals );
					}
				}
				$c['meta'] = $meta;
				if ( $c['user_id'] ) {
					$users[ (int) $c['user_id'] ] = true;
				}
				fwrite( $fh, wp_json_encode( $c ) . "\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
			}
			fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			$counts['comments'] = count( $rows );
		}

		// Users: authors always, students only when chosen.
		unset( $users[0] );
		$fh = self::open( $dir . '/data/users.jsonl' );
		$n  = 0;
		foreach ( array_chunk( array_keys( $users ), 500 ) as $chunk ) {
			foreach ( $wpdb->get_results( 'SELECT * FROM ' . $wpdb->users . ' WHERE ID IN (' . self::in( $chunk ) . ')' ) as $u ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Own tables; ID lists are absint()-ed by self::in().
				$wpu  = new WP_User( $u );
				$meta = array();
				foreach ( get_user_meta( (int) $u->ID ) as $k => $vals ) {
					if ( 0 === strpos( $k, '_cvlms_' ) && 0 !== strpos( $k, '_cvlms_quiz_start_' ) ) {
						$meta[ $k ] = maybe_unserialize( $vals[0] );
					}
				}
				$row = array(
					'ID'              => (int) $u->ID,
					'user_login'      => $u->user_login,
					'user_email'      => $u->user_email,
					'display_name'    => $u->display_name,
					'user_registered' => $u->user_registered,
					'first_name'      => (string) get_user_meta( (int) $u->ID, 'first_name', true ),
					'last_name'       => (string) get_user_meta( (int) $u->ID, 'last_name', true ),
					'billing_phone'   => (string) get_user_meta( (int) $u->ID, 'billing_phone', true ),
					'roles'           => array_values( $wpu->roles ),
					'meta'            => $meta,
				);
				if ( $opts['students'] ) {
					$row['user_pass'] = $u->user_pass;
				}
				fwrite( $fh, wp_json_encode( $row ) . "\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
				++$n;
			}
		}
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		$counts['users'] = $n;

		// Settings.
		if ( $opts['settings'] ) {
			$settings = get_option( 'cvlms_settings', array() );
			foreach ( array( 'cert_logo_id', 'cert_signature_id' ) as $k ) {
				if ( ! empty( $settings[ $k ] ) ) {
					$media[ (int) $settings[ $k ] ] = true;
				}
			}
			self::put( $dir . '/data/settings.json', is_array( $settings ) ? $settings : array() );
		}

		// Media.
		$list = array();
		if ( $opts['media'] ) {
			foreach ( array_keys( $media ) as $att_id ) {
				$file = get_attached_file( (int) $att_id );
				$rel  = (string) get_post_meta( (int) $att_id, '_wp_attached_file', true );
				if ( ! $file || ! is_readable( $file ) || '' === $rel || false !== strpos( $rel, '..' ) ) {
					continue;
				}
				$target = $dir . '/media/' . $rel;
				wp_mkdir_p( dirname( $target ) );
				copy( $file, $target );
				$att    = get_post( (int) $att_id );
				$list[] = array(
					'id'      => (int) $att_id,
					'file'    => $rel,
					'title'   => $att ? $att->post_title : '',
					'caption' => $att ? $att->post_excerpt : '',
					'alt'     => (string) get_post_meta( (int) $att_id, '_wp_attachment_image_alt', true ),
					'mime'    => $att ? $att->post_mime_type : '',
				);
			}
		}
		self::put( $dir . '/data/media.json', $list );
		$counts['media'] = count( $list );

		$up       = wp_upload_dir();
		$manifest = array(
			'format'         => self::FORMAT,
			'version'        => self::VERSION,
			'plugin_version' => CARTVAI_LMS_VERSION,
			'site_uid'       => self::site_uid(),
			'site_url'       => home_url(),
			'uploads_url'    => $up['baseurl'],
			'exported_at'    => gmdate( 'Y-m-d H:i:s' ),
			'options'        => $opts,
			'courses'        => array_map(
				static function ( $id ) {
					return array(
						'id'    => (int) $id,
						'title' => get_the_title( $id ),
					);
				},
				$courses
			),
			'counts'         => $counts,
		);
		self::put( $dir . '/manifest.json', $manifest );
		return $manifest;
	}

	/**
	 * One post as an export row.
	 *
	 * @param object $p     Post row.
	 * @param array  $media Attachment IDs to include (by reference).
	 */
	private static function export_post( $p, array &$media ): array {
		$meta = array();
		foreach ( get_post_meta( (int) $p->ID ) as $k => $vals ) {
			if ( in_array( $k, self::SKIP_META, true ) || 0 === strpos( $k, '_tutor_' ) || 0 === strpos( $k, 'rank_math_internal' ) ) {
				continue;
			}
			$meta[ $k ] = array_map( 'maybe_unserialize', $vals );
		}
		$thumb = (int) get_post_thumbnail_id( (int) $p->ID );
		if ( $thumb ) {
			$media[ $thumb ] = true;
		}
		foreach ( (array) ( $meta['_cvlms_attachments'][0] ?? array() ) as $att ) {
			if ( absint( $att ) ) {
				$media[ absint( $att ) ] = true;
			}
		}
		$video = $meta['_cvlms_video'][0] ?? null;
		if ( is_array( $video ) && ! empty( $video['attachment_id'] ) ) {
			$media[ (int) $video['attachment_id'] ] = true;
		}
		if ( 'cvlms_enrollment' === $p->post_type ) {
			$order = (int) get_post_meta( (int) $p->ID, '_cvlms_order_id', true );
			if ( $order ) {
				$meta['_cvlms_source_order_id'] = array( $order );
			}
		}
		$product = null;
		if ( ! empty( $meta['_cvlms_product_id'][0] ) ) {
			$prod = get_post( (int) $meta['_cvlms_product_id'][0] );
			if ( $prod ) {
				$product = array(
					'id'    => (int) $prod->ID,
					'slug'  => $prod->post_name,
					'title' => $prod->post_title,
				);
			}
		}
		$terms = array();
		if ( 'cvlms_course' === $p->post_type ) {
			foreach ( array( 'cvlms_course_cat', 'cvlms_course_tag' ) as $tax ) {
				if ( taxonomy_exists( $tax ) ) {
					$slugs = wp_get_object_terms( (int) $p->ID, $tax, array( 'fields' => 'slugs' ) );
					if ( is_array( $slugs ) && $slugs ) {
						$terms[ $tax ] = $slugs;
					}
				}
			}
		}
		return array(
			'ID'             => (int) $p->ID,
			'post_type'      => $p->post_type,
			'post_title'     => $p->post_title,
			'post_content'   => $p->post_content,
			'post_excerpt'   => $p->post_excerpt,
			'post_status'    => $p->post_status,
			'post_name'      => $p->post_name,
			'post_parent'    => (int) $p->post_parent,
			'menu_order'     => (int) $p->menu_order,
			'post_date'      => $p->post_date,
			'post_date_gmt'  => $p->post_date_gmt,
			'post_author'    => (int) $p->post_author,
			'comment_status' => $p->comment_status,
			'thumbnail'      => $thumb,
			'product'        => $product,
			'terms'          => $terms,
			'meta'           => $meta,
		);
	}

	/**
	 * Dump a custom table query as JSON lines (batched by primary key).
	 *
	 * @param string $file   Target.
	 * @param string $sql    SELECT … WHERE … (no ORDER/LIMIT).
	 * @param string $pk     Primary key.
	 * @param array  $users  Referenced users (by reference), or null.
	 * @param string $ucol   User column.
	 */
	private static function dump_table( string $file, string $sql, string $pk, ?array &$users = null, string $ucol = 'user_id' ): int {
		global $wpdb;
		$fh   = self::open( $file );
		$n    = 0;
		$last = 0;
		do {
			$rows = $wpdb->get_results( $wpdb->prepare( $sql . " AND {$pk} > %d ORDER BY {$pk} LIMIT 2000", $last ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Own tables; ID lists are absint()-ed by self::in().
			foreach ( $rows as $r ) {
				if ( null !== $users && ! empty( $r[ $ucol ] ) ) {
					$users[ (int) $r[ $ucol ] ] = true;
				}
				fwrite( $fh, wp_json_encode( $r ) . "\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
				$last = (int) $r[ $pk ];
				++$n;
			}
		} while ( count( $rows ) === 2000 );
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		return $n;
	}

	/**
	 * Open a file for writing.
	 *
	 * @param string $file Path.
	 * @return resource
	 * @throws RuntimeException When it cannot be opened.
	 */
	private static function open( string $file ) {
		$fh = fopen( $file, 'wb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( ! $fh ) {
			throw new RuntimeException( esc_html__( 'The export file could not be created.', 'cartvai-lms' ) );
		}
		return $fh;
	}

	/**
	 * Write JSON.
	 *
	 * @param string $file Path.
	 * @param mixed  $data Data.
	 */
	private static function put( string $file, $data ): void {
		file_put_contents( $file, wp_json_encode( $data ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
	}

	/* ============================================================= import */

	/**
	 * Current import job.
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
	 * Zip files uploaded by FTP into the protected folder (for files too big for the browser upload).
	 *
	 * @return string[] File names.
	 */
	public static function server_files(): array {
		$out = array();
		foreach ( (array) glob( self::base_dir() . '/*.zip' ) as $f ) {
			$out[] = basename( (string) $f );
		}
		return $out;
	}

	/**
	 * Upload (or pick a server file), extract and check.
	 */
	public static function handle_upload(): void {
		check_admin_referer( 'cvlms_lms_upload' );
		if ( ! current_user_can( 'cvlms_manage' ) || ! current_user_can( 'upload_files' ) || ! current_user_can( 'import' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'cartvai-lms' ), 403 );
		}
		$existing = self::job();
		if ( $existing && 'running' === $existing['status'] ) {
			self::fail( __( 'An import is already in progress. Finish or discard it first.', 'cartvai-lms' ) );
		}

		$id  = strtolower( wp_generate_password( 20, false ) );
		$dir = self::base_dir() . '/job-' . $id;
		$zip = $dir . '/export.zip';

		$server = isset( $_POST['server_file'] ) ? sanitize_file_name( wp_unslash( $_POST['server_file'] ) ) : '';
		if ( '' !== $server ) {
			$src = self::base_dir() . '/' . $server;
			if ( ! in_array( $server, self::server_files(), true ) || ! is_file( $src ) ) {
				self::fail( __( 'That file was not found on the server.', 'cartvai-lms' ) );
			}
			$name = $server;
			wp_mkdir_p( $dir );
			if ( ! rename( $src, $zip ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
				self::remove_dir( $dir );
				self::fail( __( 'The file could not be read.', 'cartvai-lms' ) );
			}
		} else {
			$file = isset( $_FILES['cvlms_lms_file'] ) && is_array( $_FILES['cvlms_lms_file'] ) ? $_FILES['cvlms_lms_file'] : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated below.
			if ( ! $file || UPLOAD_ERR_OK !== (int) ( $file['error'] ?? UPLOAD_ERR_NO_FILE ) || empty( $file['tmp_name'] ) || ! is_uploaded_file( $file['tmp_name'] ) ) {
				self::fail( __( 'The file could not be uploaded. It may be larger than the server upload limit: upload it by FTP instead (see below).', 'cartvai-lms' ) );
			}
			$name = sanitize_file_name( (string) $file['name'] );
			if ( 'zip' !== strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ) ) {
				self::fail( __( 'Please upload the .zip file created by CartVai LMS → Tools → Export.', 'cartvai-lms' ) );
			}
			wp_mkdir_p( $dir );
			if ( ! move_uploaded_file( $file['tmp_name'], $zip ) ) { // phpcs:ignore Generic.PHP.ForbiddenFunctions.Found -- standard upload handling into a protected folder.
				self::remove_dir( $dir );
				self::fail( __( 'The uploaded file could not be saved.', 'cartvai-lms' ) );
			}
		}

		if ( $existing ) {
			self::remove_dir( (string) $existing['root'] );
			delete_option( self::JOB_OPTION );
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		WP_Filesystem();
		$unzipped = unzip_file( $zip, $dir . '/x' );
		wp_delete_file( $zip );
		if ( is_wp_error( $unzipped ) ) {
			self::remove_dir( $dir );
			self::fail( $unzipped->get_error_message() );
		}

		// Keep only the data files and media with an allowed file type.
		$root = $dir . '/x';
		$it   = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ) );
		foreach ( $it as $f ) {
			if ( ! $f->isFile() ) {
				continue;
			}
			$rel  = ltrim( str_replace( '\\', '/', substr( $f->getPathname(), strlen( $root ) ) ), '/' );
			$keep = 'manifest.json' === $rel
				|| ( 0 === strpos( $rel, 'data/' ) && preg_match( '#^data/[a-z_]+\.jsonl?$#', $rel ) )
				|| ( 0 === strpos( $rel, 'media/' ) && false === strpos( $rel, '..' ) && wp_check_filetype( $f->getFilename() )['ext'] );
			if ( ! $keep ) {
				wp_delete_file( $f->getPathname() );
			}
		}

		$manifest = json_decode( (string) @file_get_contents( $root . '/manifest.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents, WordPress.PHP.NoSilencedErrors
		if ( ! is_array( $manifest ) || self::FORMAT !== ( $manifest['format'] ?? '' ) ) {
			self::remove_dir( $dir );
			self::fail( __( 'This is not a CartVai LMS export file.', 'cartvai-lms' ) );
		}
		if ( (int) ( $manifest['version'] ?? 0 ) > self::VERSION ) {
			self::remove_dir( $dir );
			self::fail( __( 'This file was made by a newer version of CartVai LMS. Update the plugin on this site first.', 'cartvai-lms' ) );
		}
		if ( ( $manifest['site_uid'] ?? '' ) === self::site_uid() ) {
			self::remove_dir( $dir );
			self::fail( __( 'This file was exported from this same site. Import it on the other site.', 'cartvai-lms' ) );
		}

		// Courses already on this site with the same URL (not from an earlier import of this file's site).
		$map   = self::map( (string) $manifest['site_uid'] );
		$clash = array();
		foreach ( self::lines( $root . '/data/posts.jsonl', 0, PHP_INT_MAX ) as $p ) {
			if ( 'cvlms_course' !== ( $p['post_type'] ?? '' ) || ! empty( $map['posts'][ (int) $p['ID'] ] ) ) {
				continue;
			}
			$hit = get_page_by_path( (string) $p['post_name'], OBJECT, 'cvlms_course' );
			if ( $hit ) {
				$clash[] = (string) $p['post_title'];
			}
		}

		self::save_job(
			array(
				'id'       => $id,
				'root'     => $dir,
				'dir'      => $root,
				'file'     => $name,
				'status'   => 'ready',
				'created'  => time(),
				'manifest' => $manifest,
				'clash'    => $clash,
				'reimport' => ! empty( $map['posts'] ),
			)
		);
		wp_clear_scheduled_hook( 'cvlms_transfer_cleanup' );
		wp_schedule_single_event( time() + DAY_IN_SECONDS, 'cvlms_transfer_cleanup' );
		self::back( 'transfer_ready' );
	}

	/**
	 * Discard the import job.
	 */
	public static function handle_discard(): void {
		check_admin_referer( 'cvlms_lms_discard' );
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

	/**
	 * Remove an extracted file left unused for a day (it may contain personal data).
	 */
	public static function cleanup(): void {
		$job = self::job();
		if ( ! $job || 'running' === $job['status'] ) {
			return;
		}
		self::remove_dir( (string) $job['root'] );
		if ( 'ready' === $job['status'] ) {
			delete_option( self::JOB_OPTION );
		}
	}

	/**
	 * ID map for a source site.
	 *
	 * @param string $uid Source site UID.
	 */
	private static function map( string $uid ): array {
		$map = get_option( self::MAP_PREFIX . md5( $uid ) );
		$def = array_fill_keys( array( 'posts', 'users', 'media', 'videos', 'questions', 'answers', 'attempts', 'comments', 'qa', 'announcements' ), array() );
		return is_array( $map ) ? $map + $def : $def;
	}

	/**
	 * Save map.
	 *
	 * @param string $uid Source site UID.
	 * @param array  $map Map.
	 */
	private static function save_map( string $uid, array $map ): void {
		update_option( self::MAP_PREFIX . md5( $uid ), $map, false );
	}

	/**
	 * Read JSON lines from $offset, at most $limit.
	 *
	 * @param string $file   File.
	 * @param int    $offset First line.
	 * @param int    $limit  Max lines.
	 * @return Generator<int, array>
	 */
	private static function lines( string $file, int $offset, int $limit ): Generator {
		if ( ! is_readable( $file ) ) {
			return;
		}
		$f = new SplFileObject( $file, 'rb' );
		$f->seek( $offset );
		$n = 0;
		while ( ! $f->eof() && $n < $limit ) {
			$line = trim( (string) $f->current() );
			$f->next();
			++$n;
			if ( '' === $line ) {
				continue;
			}
			$row = json_decode( $line, true );
			if ( is_array( $row ) ) {
				yield $row;
			}
		}
	}

	/**
	 * Steps, in order. Each reads one data file.
	 */
	private static function steps( array $opts ): array {
		$steps = array( 'terms', 'users', 'media', 'videos', 'posts', 'questions' );
		if ( $opts['students'] ) {
			$steps = array_merge( $steps, array( 'enrollments', 'usermeta' ) );
			if ( $opts['progress'] ) {
				$steps = array_merge( $steps, array( 'progress', 'attempts', 'certificates' ) );
			}
			if ( $opts['reviews'] ) {
				$steps = array_merge( $steps, array( 'comments', 'qa', 'announcements' ) );
			}
		}
		if ( $opts['settings'] ) {
			$steps[] = 'settings';
		}
		return $steps;
	}

	/**
	 * AJAX: run import steps for a few seconds.
	 */
	public static function ajax_step(): void {
		check_ajax_referer( 'cvlms_admin', 'nonce' );
		if ( ! current_user_can( 'cvlms_manage' ) || ! current_user_can( 'import' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'cartvai-lms' ) ), 403 );
		}
		$job = self::job();
		if ( ! $job ) {
			wp_send_json_error( array( 'message' => __( 'No import is waiting. Upload the export file again.', 'cartvai-lms' ) ), 404 );
		}

		if ( 'ready' === $job['status'] ) {
			$has = (array) ( $job['manifest']['options'] ?? array() );
			// phpcs:disable WordPress.Security.NonceVerification.Missing -- nonce checked above.
			$opts = array(
				'students'  => ! empty( $_POST['students'] ) && ! empty( $has['students'] ) && current_user_can( 'create_users' ),
				'passwords' => ! empty( $_POST['passwords'] ),
				'progress'  => ! empty( $_POST['progress'] ),
				'reviews'   => ! empty( $_POST['reviews'] ),
				'settings'  => ! empty( $_POST['settings'] ) && ! empty( $has['settings'] ) && current_user_can( 'manage_options' ),
				'update'    => ! empty( $_POST['update'] ),
			);
			// phpcs:enable
			$job['status']  = 'running';
			$job['options'] = $opts;
			$job['steps']   = self::steps( $opts );
			$job['pos']     = 0;
			$job['offset']  = 0;
			$job['stats']   = array_fill_keys( array( 'courses', 'topics', 'lessons', 'quizzes', 'questions', 'updated', 'media', 'users_created', 'users_matched', 'enrollments', 'progress', 'attempts', 'certificates', 'reviews', 'qa', 'announcements', 'skipped' ), 0 );
			$job['log']     = array();
			self::save_job( $job );
		}

		if ( 'running' === $job['status'] ) {
			wp_raise_memory_limit( 'admin' );
			wp_defer_term_counting( true );
			wp_suspend_cache_invalidation( true );
			$start = microtime( true );
			$uid   = (string) $job['manifest']['site_uid'];
			$map   = self::map( $uid );

			while ( $job['pos'] < count( $job['steps'] ) && ( microtime( true ) - $start ) < self::TIME_LIMIT ) {
				$done = self::run_step( (string) $job['steps'][ $job['pos'] ], $job, $map, $start );
				if ( $done ) {
					++$job['pos'];
					$job['offset'] = 0;
				}
				self::save_map( $uid, $map );
				self::save_job( $job );
			}

			wp_suspend_cache_invalidation( false );
			wp_defer_term_counting( false );

			if ( $job['pos'] >= count( $job['steps'] ) ) {
				$job['status']   = 'done';
				$job['finished'] = time();
				self::remove_dir( (string) $job['root'] );
				update_option( 'cvlms_flush_rewrite', 1, false );
				CVLMS_Helpers::flush_cache();
				wp_cache_flush();
				self::save_job( $job );
			}
		}

		$total = max( 1, count( $job['steps'] ?? array() ) );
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
	 * Label for the running step.
	 *
	 * @param array $job Job.
	 */
	private static function step_label( array $job ): string {
		$labels = array(
			'terms'         => __( 'Categories', 'cartvai-lms' ),
			'users'         => __( 'Users', 'cartvai-lms' ),
			'media'         => __( 'Media files', 'cartvai-lms' ),
			'videos'        => __( 'Videos', 'cartvai-lms' ),
			'posts'         => __( 'Courses, topics, lessons and quizzes', 'cartvai-lms' ),
			'questions'     => __( 'Quiz questions', 'cartvai-lms' ),
			'enrollments'   => __( 'Enrollments', 'cartvai-lms' ),
			'usermeta'      => __( 'Course completions', 'cartvai-lms' ),
			'progress'      => __( 'Lesson progress', 'cartvai-lms' ),
			'attempts'      => __( 'Quiz attempts', 'cartvai-lms' ),
			'certificates'  => __( 'Certificates', 'cartvai-lms' ),
			'comments'      => __( 'Reviews', 'cartvai-lms' ),
			'qa'            => __( 'Q&A', 'cartvai-lms' ),
			'announcements' => __( 'Announcements', 'cartvai-lms' ),
			'settings'      => __( 'Settings', 'cartvai-lms' ),
		);
		$step   = (string) ( $job['steps'][ $job['pos'] ] ?? '' );
		return ( $labels[ $step ] ?? $step ) . ( $job['offset'] ? ' (' . number_format_i18n( (int) $job['offset'] ) . ')' : '' );
	}

	/**
	 * Add a log line.
	 *
	 * @param array  $job  Job.
	 * @param string $line Line.
	 */
	private static function log( array &$job, string $line ): void {
		$job['log'][] = $line;
		if ( count( $job['log'] ) > 60 ) {
			$job['log'] = array_slice( $job['log'], -60 );
		}
	}

	/**
	 * Run (part of) a step. Returns true when finished.
	 *
	 * @param string $step  Step.
	 * @param array  $job   Job.
	 * @param array  $map   Map.
	 * @param float  $start Start time.
	 */
	private static function run_step( string $step, array &$job, array &$map, float $start ): bool {
		$dir = (string) $job['dir'];
		switch ( $step ) {
			case 'terms':
				self::import_terms( $dir );
				return true;
			case 'media':
				return self::batch( $job, $start, self::media_rows( $dir ), array( __CLASS__, 'import_media' ), $map );
			case 'settings':
				self::import_settings( $dir, $map );
				return true;
			case 'usermeta':
				return self::batch( $job, $start, $dir . '/data/users.jsonl', array( __CLASS__, 'import_usermeta' ), $map );
		}
		$file = $dir . '/data/' . $step . '.jsonl';
		return self::batch( $job, $start, $file, array( __CLASS__, 'import_' . $step ), $map );
	}

	/**
	 * Run a row handler over a JSON-lines file (or array) from the job offset until time runs out.
	 *
	 * @param array          $job     Job.
	 * @param float          $start   Start.
	 * @param string|array   $source  File or rows.
	 * @param callable       $handler fn( array $row, array &$job, array &$map ).
	 * @param array          $map     Map.
	 */
	private static function batch( array &$job, float $start, $source, callable $handler, array &$map ): bool {
		$rows = is_array( $source ) ? array_slice( $source, (int) $job['offset'], self::BATCH ) : self::lines( $source, (int) $job['offset'], self::BATCH );
		$seen = 0;
		foreach ( $rows as $row ) {
			$handler( $row, $job, $map );
			++$seen;
			++$job['offset'];
			if ( ( microtime( true ) - $start ) >= self::TIME_LIMIT ) {
				return false;
			}
		}
		if ( is_array( $source ) ) {
			return (int) $job['offset'] >= count( $source );
		}
		// Generator: a short batch means end of file; a full one may have more.
		if ( $seen < self::BATCH ) {
			return true;
		}
		$more = false;
		foreach ( self::lines( $source, (int) $job['offset'], 1 ) as $unused ) {
			$more = true;
		}
		return ! $more;
	}

	/* ------------------------------------------------------------- remap */

	/**
	 * Target post ID for a source post ID (0 when unknown).
	 *
	 * @param array $map Map.
	 * @param mixed $src Source ID.
	 */
	private static function post_id( array $map, $src ): int {
		$id = (int) ( $map['posts'][ (int) $src ] ?? 0 );
		return $id && get_post( $id ) ? $id : 0;
	}

	/**
	 * Target user ID (0 when unknown).
	 *
	 * @param array $map Map.
	 * @param mixed $src Source ID.
	 */
	private static function user_id( array $map, $src ): int {
		return (int) ( $map['users'][ (int) $src ] ?? 0 );
	}

	/**
	 * Replace source site / uploads URLs in a string.
	 *
	 * @param string $text Text.
	 * @param array  $job  Job.
	 */
	private static function urls( string $text, array $job ): string {
		$m    = $job['manifest'];
		$up   = wp_upload_dir();
		$from = array();
		$to   = array();
		if ( ! empty( $m['uploads_url'] ) ) {
			$from[] = untrailingslashit( (string) $m['uploads_url'] );
			$to[]   = untrailingslashit( $up['baseurl'] );
		}
		if ( ! empty( $m['site_url'] ) ) {
			$from[] = untrailingslashit( (string) $m['site_url'] );
			$to[]   = untrailingslashit( home_url() );
		}
		return $from ? str_replace( $from, $to, $text ) : $text;
	}

	/* ------------------------------------------------------------- steps */

	/**
	 * Course categories (matched by slug).
	 *
	 * @param string $dir Data folder.
	 */
	private static function import_terms( string $dir ): void {
		$terms = json_decode( (string) @file_get_contents( $dir . '/data/terms.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents, WordPress.PHP.NoSilencedErrors
		if ( ! is_array( $terms ) ) {
			return;
		}
		// Two passes so parents exist before children.
		foreach ( array( false, true ) as $with_parent ) {
			foreach ( $terms as $t ) {
				$slug = sanitize_title( (string) ( $t['slug'] ?? '' ) );
				if ( '' === $slug || ( '' !== (string) ( $t['parent'] ?? '' ) ) !== $with_parent ) {
					continue;
				}
				$parent = 0;
				if ( $with_parent ) {
					$pt     = get_term_by( 'slug', sanitize_title( (string) $t['parent'] ), 'cvlms_course_cat' );
					$parent = $pt ? (int) $pt->term_id : 0;
				}
				if ( ! get_term_by( 'slug', $slug, 'cvlms_course_cat' ) ) {
					wp_insert_term(
						sanitize_text_field( (string) ( $t['name'] ?? $slug ) ),
						'cvlms_course_cat',
						array(
							'slug'        => $slug,
							'description' => wp_kses_post( (string) ( $t['description'] ?? '' ) ),
							'parent'      => $parent,
						)
					);
				}
			}
		}
	}

	/**
	 * Users: match by email, otherwise create. Roles from the file are never
	 * trusted: only "LMS Instructor" is kept, everyone else becomes a customer.
	 * Administrators and editors of the old site that do not exist here are
	 * mapped to the user running the import instead of being created.
	 *
	 * @param array $u   Row.
	 * @param array $job Job.
	 * @param array $map Map.
	 */
	private static function import_users( array $u, array &$job, array &$map ): void {
		$src = (int) ( $u['ID'] ?? 0 );
		if ( ! $src || ( ! empty( $map['users'][ $src ] ) && get_userdata( (int) $map['users'][ $src ] ) ) ) {
			return;
		}
		$email = sanitize_email( (string) ( $u['user_email'] ?? '' ) );
		$hit   = is_email( $email ) ? get_user_by( 'email', $email ) : false;
		if ( $hit ) {
			$map['users'][ $src ] = (int) $hit->ID;
			++$job['stats']['users_matched'];
			return;
		}
		$roles      = array_map( 'strval', (array) ( $u['roles'] ?? array() ) );
		$privileged = (bool) array_intersect( $roles, array( 'administrator', 'editor', 'shop_manager' ) );
		if ( $privileged || empty( $job['options']['students'] ) || ! is_email( $email ) ) {
			// Authors without an account here: credit the content to the importing user.
			$map['users'][ $src ] = get_current_user_id();
			return;
		}

		$login = sanitize_user( (string) ( $u['user_login'] ?? '' ), true );
		if ( '' === $login || username_exists( $login ) ) {
			$base  = sanitize_user( strstr( $email, '@', true ), true ) ?: 'student';
			$login = $base;
			$n     = 1;
			while ( username_exists( $login ) ) {
				$login = $base . ++$n;
			}
		}
		$role = in_array( 'cvlms_instructor', $roles, true ) && get_role( 'cvlms_instructor' ) ? 'cvlms_instructor' : ( get_role( 'customer' ) ? 'customer' : 'subscriber' );
		$date = (string) ( $u['user_registered'] ?? '' );
		$id   = wp_insert_user(
			array(
				'user_login'      => $login,
				'user_email'      => $email,
				'user_pass'       => wp_generate_password( 24 ),
				'display_name'    => sanitize_text_field( (string) ( $u['display_name'] ?? $login ) ),
				'first_name'      => sanitize_text_field( (string) ( $u['first_name'] ?? '' ) ),
				'last_name'       => sanitize_text_field( (string) ( $u['last_name'] ?? '' ) ),
				'user_registered' => preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $date ) ? $date : current_time( 'mysql', true ),
				'role'            => $role,
			)
		);
		if ( is_wp_error( $id ) ) {
			++$job['stats']['skipped'];
			return;
		}
		$hash = (string) ( $u['user_pass'] ?? '' );
		if ( ! empty( $job['options']['passwords'] ) && preg_match( '#^(\$wp\$2y\$|\$P\$|\$H\$|\$2y\$|\$argon2id?\$)[./0-9A-Za-z$=,+]{20,}$#', $hash ) ) {
			global $wpdb;
			$wpdb->update( $wpdb->users, array( 'user_pass' => $hash ), array( 'ID' => $id ), array( '%s' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Own tables; ID lists are absint()-ed by self::in().
			clean_user_cache( $id );
		}
		$phone = sanitize_text_field( (string) ( $u['billing_phone'] ?? '' ) );
		if ( '' !== $phone ) {
			update_user_meta( $id, 'billing_phone', $phone );
		}
		$map['users'][ $src ] = (int) $id;
		++$job['stats']['users_created'];
	}

	/**
	 * User LMS meta that holds post IDs (runs after posts).
	 *
	 * @param array $u   Row.
	 * @param array $job Job.
	 * @param array $map Map.
	 */
	private static function import_usermeta( array $u, array &$job, array &$map ): void {
		$uid = self::user_id( $map, $u['ID'] ?? 0 );
		if ( ! $uid || $uid === get_current_user_id() && ! get_user_by( 'email', (string) ( $u['user_email'] ?? '' ) ) ) {
			return;
		}
		foreach ( (array) ( $u['meta'] ?? array() ) as $key => $val ) {
			$key = (string) $key;
			if ( preg_match( '/^_cvlms_course_completed_(\d+)$/', $key, $m ) ) {
				$cid = self::post_id( $map, $m[1] );
				if ( $cid && ! get_user_meta( $uid, '_cvlms_course_completed_' . $cid, true ) ) {
					update_user_meta( $uid, '_cvlms_course_completed_' . $cid, sanitize_text_field( (string) $val ) );
				}
			} elseif ( '_cvlms_last_item' === $key && is_array( $val ) ) {
				$cur = get_user_meta( $uid, '_cvlms_last_item', true );
				$cur = is_array( $cur ) ? $cur : array();
				foreach ( $val as $c => $i ) {
					$cid = self::post_id( $map, $c );
					$iid = self::post_id( $map, $i );
					if ( $cid && $iid && ! isset( $cur[ $cid ] ) ) {
						$cur[ $cid ] = $iid;
					}
				}
				update_user_meta( $uid, '_cvlms_last_item', $cur );
			} elseif ( in_array( $key, array( '_cvlms_instructor_bio', '_cvlms_instructor_title' ), true ) && '' === (string) get_user_meta( $uid, $key, true ) ) {
				update_user_meta( $uid, $key, '_cvlms_instructor_bio' === $key ? wp_kses_post( (string) $val ) : sanitize_text_field( (string) $val ) );
			}
		}
	}

	/**
	 * Media rows from media.json.
	 *
	 * @param string $dir Data folder.
	 */
	private static function media_rows( string $dir ): array {
		$rows = json_decode( (string) @file_get_contents( $dir . '/data/media.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents, WordPress.PHP.NoSilencedErrors
		return is_array( $rows ) ? array_values( $rows ) : array();
	}

	/**
	 * Copy one media file into uploads (same relative path when free) and create the attachment.
	 *
	 * @param array $m   Row.
	 * @param array $job Job.
	 * @param array $map Map.
	 */
	private static function import_media( array $m, array &$job, array &$map ): void {
		$src = (int) ( $m['id'] ?? 0 );
		if ( ! $src || ( ! empty( $map['media'][ $src ] ) && get_post( (int) $map['media'][ $src ] ) ) ) {
			return;
		}
		$rel  = ltrim( (string) ( $m['file'] ?? '' ), '/' );
		$from = $job['dir'] . '/media/' . $rel;
		if ( '' === $rel || false !== strpos( $rel, '..' ) || ! is_file( $from ) ) {
			return;
		}
		$type = wp_check_filetype( basename( $rel ) );
		if ( ! $type['ext'] ) {
			return;
		}
		$up   = wp_upload_dir();
		$dest = trailingslashit( $up['basedir'] ) . $rel;
		if ( file_exists( $dest ) && md5_file( $dest ) !== md5_file( $from ) ) {
			$dest = trailingslashit( dirname( $dest ) ) . wp_unique_filename( dirname( $dest ), basename( $dest ) );
		}
		if ( ! file_exists( $dest ) ) {
			wp_mkdir_p( dirname( $dest ) );
			if ( ! copy( $from, $dest ) ) {
				return;
			}
		}
		// Reuse an attachment that already points at this file.
		$rel_new = ltrim( substr( $dest, strlen( trailingslashit( $up['basedir'] ) ) ), '/' );
		$found   = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'meta_key'       => '_wp_attached_file', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one lookup per imported file.
				'meta_value'     => $rel_new, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- one lookup per imported file.
				'fields'         => 'ids',
				'posts_per_page' => 1,
			)
		);
		if ( $found ) {
			$map['media'][ $src ] = (int) $found[0];
			return;
		}
		$att = wp_insert_attachment(
			array(
				'post_mime_type' => $type['type'],
				'post_title'     => sanitize_text_field( (string) ( $m['title'] ?? '' ) ),
				'post_excerpt'   => sanitize_text_field( (string) ( $m['caption'] ?? '' ) ),
				'post_status'    => 'inherit',
			),
			$dest
		);
		if ( ! $att || is_wp_error( $att ) ) {
			return;
		}
		require_once ABSPATH . 'wp-admin/includes/image.php';
		wp_update_attachment_metadata( $att, wp_generate_attachment_metadata( $att, $dest ) );
		if ( ! empty( $m['alt'] ) ) {
			update_post_meta( $att, '_wp_attachment_image_alt', sanitize_text_field( (string) $m['alt'] ) );
		}
		$map['media'][ $src ] = (int) $att;
		++$job['stats']['media'];
	}

	/**
	 * Videos table rows.
	 *
	 * @param array $v   Row.
	 * @param array $job Job.
	 * @param array $map Map.
	 */
	private static function import_videos( array $v, array &$job, array &$map ): void {
		global $wpdb;
		$src = (int) ( $v['id'] ?? 0 );
		if ( ! $src || ! empty( $map['videos'][ $src ] ) ) {
			return;
		}
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Own tables; ID lists are absint()-ed by self::in().
			CVLMS_Install::table_name( 'videos' ),
			array(
				'legacy_player_id' => absint( $v['legacy_player_id'] ?? 0 ),
				'title'            => sanitize_text_field( (string) ( $v['title'] ?? '' ) ),
				'video_url'        => esc_url_raw( self::urls( (string) ( $v['video_url'] ?? '' ), $job ) ),
				'poster_url'       => esc_url_raw( self::urls( (string) ( $v['poster_url'] ?? '' ), $job ) ),
				'source_type'      => sanitize_key( (string) ( $v['source_type'] ?? 'youtube' ) ),
			),
			array( '%d', '%s', '%s', '%s', '%s' )
		);
		$map['videos'][ $src ] = (int) $wpdb->insert_id;
	}

	/**
	 * Clean post fields.
	 *
	 * @param array $p   Row.
	 * @param array $job Job.
	 * @param array $map Map.
	 */
	private static function post_fields( array $p, array $job, array $map ): array {
		$status = sanitize_key( (string) ( $p['post_status'] ?? 'draft' ) );
		$date   = (string) ( $p['post_date'] ?? '' );
		$valid  = static function ( $d ) {
			return preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $d ) && '0000-00-00 00:00:00' !== $d;
		};
		$author = self::user_id( $map, $p['post_author'] ?? 0 );
		return array(
			'post_type'      => (string) $p['post_type'],
			'post_title'     => wp_strip_all_tags( (string) ( $p['post_title'] ?? '' ) ),
			'post_content'   => wp_kses_post( self::urls( (string) ( $p['post_content'] ?? '' ), $job ) ),
			'post_excerpt'   => wp_kses_post( self::urls( (string) ( $p['post_excerpt'] ?? '' ), $job ) ),
			'post_status'    => $status,
			'post_name'      => sanitize_title( (string) ( $p['post_name'] ?? '' ) ),
			'menu_order'     => (int) ( $p['menu_order'] ?? 0 ),
			'post_date'      => $valid( $date ) ? $date : current_time( 'mysql' ),
			'post_date_gmt'  => $valid( (string) ( $p['post_date_gmt'] ?? '' ) ) ? (string) $p['post_date_gmt'] : get_gmt_from_date( $valid( $date ) ? $date : current_time( 'mysql' ) ),
			'post_author'    => $author ? $author : get_current_user_id(),
			'comment_status' => 'open' === ( $p['comment_status'] ?? '' ) ? 'open' : 'closed',
		);
	}

	/**
	 * Remap and sanitize one meta value.
	 *
	 * @param string $key Meta key.
	 * @param mixed  $val Value.
	 * @param array  $job Job.
	 * @param array  $map Map.
	 * @return mixed|null Null to skip.
	 */
	private static function meta_value( string $key, $val, array $job, array $map ) {
		switch ( $key ) {
			case '_cvlms_course_id':
				$id = self::post_id( $map, $val );
				return $id ? $id : null;
			case '_cvlms_attachments':
				$out = array();
				foreach ( (array) $val as $a ) {
					if ( ! empty( $map['media'][ absint( $a ) ] ) ) {
						$out[] = (int) $map['media'][ absint( $a ) ];
					}
				}
				return $out ? $out : null;
			case '_cvlms_video':
				if ( ! is_array( $val ) ) {
					return null;
				}
				if ( ! empty( $val['attachment_id'] ) ) {
					$val['attachment_id'] = (int) ( $map['media'][ (int) $val['attachment_id'] ] ?? 0 );
				}
				if ( ! empty( $val['video_id'] ) ) {
					$val['video_id'] = (int) ( $map['videos'][ (int) $val['video_id'] ] ?? 0 );
				}
				foreach ( array( 'url', 'poster_url', 'poster', 'source_external_url' ) as $k ) {
					if ( ! empty( $val[ $k ] ) && is_string( $val[ $k ] ) ) {
						$val[ $k ] = esc_url_raw( self::urls( $val[ $k ], $job ) );
					}
				}
				return map_deep(
					$val,
					static function ( $v ) {
						return is_string( $v ) ? sanitize_text_field( $v ) : $v;
					}
				);
			case '_cvlms_product_id':
				return null; // Linked separately by product slug.
		}
		if ( is_string( $val ) ) {
			return 0 === strpos( $key, '_cvlms_' ) ? wp_kses_post( $val ) : sanitize_textarea_field( $val );
		}
		if ( is_array( $val ) ) {
			return map_deep(
				$val,
				static function ( $v ) {
					return is_string( $v ) ? sanitize_textarea_field( $v ) : $v;
				}
			);
		}
		return is_scalar( $val ) ? $val : null;
	}

	/**
	 * Courses, topics, lessons and quizzes.
	 *
	 * @param array $p   Row.
	 * @param array $job Job.
	 * @param array $map Map.
	 */
	private static function import_posts( array $p, array &$job, array &$map ): void {
		$src  = (int) ( $p['ID'] ?? 0 );
		$type = (string) ( $p['post_type'] ?? '' );
		if ( ! $src || ! in_array( $type, self::CONTENT_TYPES, true ) || ! in_array( (string) ( $p['post_status'] ?? '' ), self::STATUSES, true ) ) {
			return;
		}
		$fields                = self::post_fields( $p, $job, $map );
		$fields['post_parent'] = 'cvlms_course' === $type ? 0 : self::post_id( $map, $p['post_parent'] ?? 0 );

		$existing = self::post_id( $map, $src );
		if ( $existing ) {
			if ( empty( $job['options']['update'] ) ) {
				return;
			}
			$fields['ID'] = $existing;
			$id           = wp_update_post( wp_slash( $fields ), true );
			++$job['stats']['updated'];
		} else {
			$id = wp_insert_post( wp_slash( $fields ), true );
		}
		if ( is_wp_error( $id ) || ! $id ) {
			self::log( $job, sprintf( /* translators: %s: title */ __( 'Could not save "%s".', 'cartvai-lms' ), $fields['post_title'] ) );
			return;
		}
		$id                  = (int) $id;
		$map['posts'][ $src ] = $id;
		if ( ! $existing ) {
			$key = array(
				'cvlms_course' => 'courses',
				'cvlms_topic'  => 'topics',
				'cvlms_lesson' => 'lessons',
				'cvlms_quiz'   => 'quizzes',
			)[ $type ];
			++$job['stats'][ $key ];
		}

		foreach ( (array) ( $p['meta'] ?? array() ) as $key => $vals ) {
			$key = (string) $key;
			if ( in_array( $key, self::SKIP_META, true ) || ! preg_match( '/^[A-Za-z0-9_\-]+$/', $key ) ) {
				continue;
			}
			delete_post_meta( $id, $key );
			foreach ( (array) $vals as $val ) {
				$val = self::meta_value( $key, $val, $job, $map );
				if ( null !== $val ) {
					add_post_meta( $id, $key, wp_slash( $val ) );
				}
			}
		}
		update_post_meta( $id, '_cvlms_import_src', sanitize_text_field( (string) $job['manifest']['site_uid'] ) . ':' . $src );

		if ( ! empty( $p['thumbnail'] ) && ! empty( $map['media'][ (int) $p['thumbnail'] ] ) ) {
			set_post_thumbnail( $id, (int) $map['media'][ (int) $p['thumbnail'] ] );
		}
		foreach ( (array) ( $p['terms'] ?? array() ) as $tax => $slugs ) {
			if ( taxonomy_exists( (string) $tax ) && 0 === strpos( (string) $tax, 'cvlms_' ) ) {
				wp_set_object_terms( $id, array_map( 'sanitize_title', (array) $slugs ), (string) $tax );
			}
		}
		if ( 'cvlms_course' === $type && ! empty( $p['product']['slug'] ) ) {
			$prod = get_page_by_path( sanitize_title( (string) $p['product']['slug'] ), OBJECT, 'cartvai_product' );
			if ( $prod ) {
				update_post_meta( $id, '_cvlms_product_id', (int) $prod->ID );
			} elseif ( ! get_post_meta( $id, '_cvlms_product_id', true ) ) {
				self::log( $job, sprintf( /* translators: 1: course, 2: product */ __( '"%1$s": product "%2$s" does not exist on this site. Link a product in the course.', 'cartvai-lms' ), $fields['post_title'], sanitize_text_field( (string) $p['product']['title'] ) ) );
			}
		}
	}

	/**
	 * Quiz questions with their answers.
	 *
	 * @param array $q   Row.
	 * @param array $job Job.
	 * @param array $map Map.
	 */
	private static function import_questions( array $q, array &$job, array &$map ): void {
		global $wpdb;
		$src  = (int) ( $q['question_id'] ?? 0 );
		$quiz = self::post_id( $map, $q['quiz_id'] ?? 0 );
		if ( ! $src || ! $quiz ) {
			return;
		}
		$q_tbl    = CVLMS_Install::table_name( 'quiz_questions' );
		$a_tbl    = CVLMS_Install::table_name( 'quiz_answers' );
		$existing = (int) ( $map['questions'][ $src ] ?? 0 );
		if ( $existing && ! $wpdb->get_var( $wpdb->prepare( "SELECT question_id FROM {$q_tbl} WHERE question_id = %d", $existing ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Own tables; ID lists are absint()-ed by self::in().
			$existing = 0;
		}
		if ( $existing && empty( $job['options']['update'] ) ) {
			return;
		}
		$settings = $q['question_settings'] ?? '';
		$settings = is_serialized( (string) $settings ) ? @unserialize( (string) $settings, array( 'allowed_classes' => false ) ) : $settings; // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize
		$row      = array(
			'quiz_id'              => $quiz,
			'question_title'       => sanitize_text_field( (string) ( $q['question_title'] ?? '' ) ),
			'question_description' => wp_kses_post( self::urls( (string) ( $q['question_description'] ?? '' ), $job ) ),
			'answer_explanation'   => wp_kses_post( self::urls( (string) ( $q['answer_explanation'] ?? '' ), $job ) ),
			'question_type'        => sanitize_key( (string) ( $q['question_type'] ?? 'single_choice' ) ),
			'question_mark'        => (float) ( $q['question_mark'] ?? 1 ),
			'question_settings'    => is_array( $settings ) ? maybe_serialize( map_deep( $settings, 'sanitize_text_field' ) ) : '',
			'question_order'       => (int) ( $q['question_order'] ?? 0 ),
		);
		if ( $existing ) {
			$wpdb->update( $q_tbl, $row, array( 'question_id' => $existing ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Own tables; ID lists are absint()-ed by self::in().
			$qid = $existing;
		} else {
			$wpdb->insert( $q_tbl, $row ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Own tables; ID lists are absint()-ed by self::in().
			$qid = (int) $wpdb->insert_id;
			++$job['stats']['questions'];
		}
		$map['questions'][ $src ] = $qid;

		foreach ( (array) ( $q['answers'] ?? array() ) as $a ) {
			$asrc = (int) ( $a['answer_id'] ?? 0 );
			if ( ! $asrc ) {
				continue;
			}
			$arow = array(
				'question_id'  => $qid,
				'answer_title' => sanitize_text_field( (string) ( $a['answer_title'] ?? '' ) ),
				'is_correct'   => empty( $a['is_correct'] ) ? 0 : 1,
				'answer_order' => (int) ( $a['answer_order'] ?? 0 ),
			);
			$aid  = (int) ( $map['answers'][ $asrc ] ?? 0 );
			if ( $aid && $wpdb->get_var( $wpdb->prepare( "SELECT answer_id FROM {$a_tbl} WHERE answer_id = %d", $aid ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Own tables; ID lists are absint()-ed by self::in().
				$wpdb->update( $a_tbl, $arow, array( 'answer_id' => $aid ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Own tables; ID lists are absint()-ed by self::in().
			} else {
				$wpdb->insert( $a_tbl, $arow ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Own tables; ID lists are absint()-ed by self::in().
				$map['answers'][ $asrc ] = (int) $wpdb->insert_id;
			}
		}
	}

	/**
	 * Enrollments (skipped when the student already has one for the course).
	 *
	 * @param array $p   Row.
	 * @param array $job Job.
	 * @param array $map Map.
	 */
	private static function import_enrollments( array $p, array &$job, array &$map ): void {
		$src    = (int) ( $p['ID'] ?? 0 );
		$course = self::post_id( $map, $p['post_parent'] ?? 0 );
		$user   = self::user_id( $map, $p['post_author'] ?? 0 );
		if ( ! $src || ! $course || ! $user || self::post_id( $map, $src ) ) {
			return;
		}
		if ( CVLMS_Enrollment::get_enrollment( $course, $user ) ) {
			$map['posts'][ $src ] = (int) CVLMS_Enrollment::get_enrollment( $course, $user )->ID;
			++$job['stats']['skipped'];
			return;
		}
		$status = (string) ( $p['post_status'] ?? '' );
		$id     = wp_insert_post(
			array(
				'post_type'     => 'cvlms_enrollment',
				/* translators: 1: user ID, 2: course ID. */
				'post_title'    => sprintf( __( 'Enrollment – User #%1$d – Course #%2$d', 'cartvai-lms' ), $user, $course ),
				'post_status'   => in_array( $status, array( 'cvlms-active', 'cvlms-pending', 'cvlms-cancelled', 'cvlms-expired' ), true ) ? $status : 'cvlms-active',
				'post_author'   => $user,
				'post_parent'   => $course,
				'post_date'     => preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', (string) ( $p['post_date'] ?? '' ) ) ? (string) $p['post_date'] : current_time( 'mysql' ),
			),
			true
		);
		if ( is_wp_error( $id ) || ! $id ) {
			return;
		}
		$map['posts'][ $src ] = (int) $id;
		$meta                 = (array) ( $p['meta'] ?? array() );
		if ( ! empty( $meta['_cvlms_activated_at'][0] ) ) {
			update_post_meta( $id, '_cvlms_activated_at', sanitize_text_field( (string) $meta['_cvlms_activated_at'][0] ) );
		}
		// Orders are not moved, so the old order number is kept for reference only.
		foreach ( array( '_cvlms_legacy_order_id', '_cvlms_source_order_id' ) as $k ) {
			if ( ! empty( $meta[ $k ][0] ) ) {
				update_post_meta( $id, $k, absint( $meta[ $k ][0] ) );
			}
		}
		update_post_meta( $id, '_cvlms_import_src', sanitize_text_field( (string) $job['manifest']['site_uid'] ) . ':' . $src );
		++$job['stats']['enrollments'];
	}

	/**
	 * Lesson / quiz progress.
	 *
	 * @param array $r   Row.
	 * @param array $job Job.
	 * @param array $map Map.
	 */
	private static function import_progress( array $r, array &$job, array &$map ): void {
		global $wpdb;
		$user   = self::user_id( $map, $r['user_id'] ?? 0 );
		$course = self::post_id( $map, $r['course_id'] ?? 0 );
		$item   = self::post_id( $map, $r['item_id'] ?? 0 );
		if ( ! $user || ! $course || ! $item ) {
			return;
		}
		$tbl = CVLMS_Install::table_name( 'progress' );
		if ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$tbl} WHERE user_id = %d AND item_id = %d", $user, $item ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Own tables; ID lists are absint()-ed by self::in().
			return;
		}
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Own tables; ID lists are absint()-ed by self::in().
			$tbl,
			array(
				'user_id'      => $user,
				'course_id'    => $course,
				'item_id'      => $item,
				'item_type'    => 'quiz' === ( $r['item_type'] ?? '' ) ? 'quiz' : 'lesson',
				'completed_at' => sanitize_text_field( (string) ( $r['completed_at'] ?? current_time( 'mysql' ) ) ),
			),
			array( '%d', '%d', '%d', '%s', '%s' )
		);
		++$job['stats']['progress'];
	}

	/**
	 * Remap answer IDs inside a given answer.
	 *
	 * @param mixed $raw Stored value.
	 * @param array $map Map.
	 */
	private static function given_answer( $raw, array $map ): string {
		$raw  = (string) $raw;
		$json = json_decode( $raw, true );
		if ( is_array( $json ) ) {
			$ids = array();
			foreach ( $json as $a ) {
				$ids[] = (int) ( $map['answers'][ absint( $a ) ] ?? 0 );
			}
			return (string) wp_json_encode( array_values( array_filter( $ids ) ) );
		}
		if ( is_serialized( $raw ) ) {
			$val = @unserialize( $raw, array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize
			$ids = array();
			foreach ( (array) $val as $a ) {
				$ids[] = (int) ( $map['answers'][ absint( $a ) ] ?? 0 );
			}
			return (string) wp_json_encode( array_values( array_filter( $ids ) ) );
		}
		if ( is_numeric( $raw ) && isset( $map['answers'][ absint( $raw ) ] ) ) {
			return (string) wp_json_encode( array( (int) $map['answers'][ absint( $raw ) ] ) );
		}
		return sanitize_textarea_field( $raw );
	}

	/**
	 * Quiz attempts with their answers.
	 *
	 * @param array $r   Row.
	 * @param array $job Job.
	 * @param array $map Map.
	 */
	private static function import_attempts( array $r, array &$job, array &$map ): void {
		global $wpdb;
		$src  = (int) ( $r['attempt_id'] ?? 0 );
		$user = self::user_id( $map, $r['user_id'] ?? 0 );
		$quiz = self::post_id( $map, $r['quiz_id'] ?? 0 );
		if ( ! $src || ! $user || ! $quiz || ! empty( $map['attempts'][ $src ] ) ) {
			return;
		}
		$cols = array( 'total_questions', 'total_answered', 'total_marks', 'earned_marks', 'passing_grade', 'quiz_time_seconds', 'result', 'attempt_ip', 'instructor_feedback', 'is_manually_reviewed', 'reviewed_at', 'started_at', 'ended_at' );
		$row  = array(
			'course_id' => self::post_id( $map, $r['course_id'] ?? 0 ),
			'quiz_id'   => $quiz,
			'user_id'   => $user,
		);
		foreach ( $cols as $c ) {
			if ( array_key_exists( $c, $r ) && null !== $r[ $c ] ) {
				$row[ $c ] = 'instructor_feedback' === $c ? wp_kses_post( (string) $r[ $c ] ) : sanitize_text_field( (string) $r[ $c ] );
			}
		}
		$tbl = CVLMS_Install::table_name( 'quiz_attempts' );
		if ( ! $wpdb->insert( $tbl, $row ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Own tables; ID lists are absint()-ed by self::in().
			return;
		}
		$aid                     = (int) $wpdb->insert_id;
		$map['attempts'][ $src ] = $aid;
		++$job['stats']['attempts'];

		$aa_tbl = CVLMS_Install::table_name( 'quiz_attempt_answers' );
		foreach ( (array) ( $r['answers'] ?? array() ) as $a ) {
			$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Own tables; ID lists are absint()-ed by self::in().
				$aa_tbl,
				array(
					'attempt_id'    => $aid,
					'user_id'       => $user,
					'quiz_id'       => $quiz,
					'question_id'   => (int) ( $map['questions'][ (int) ( $a['question_id'] ?? 0 ) ] ?? 0 ),
					'given_answer'  => self::given_answer( $a['given_answer'] ?? '', $map ),
					'question_mark' => (float) ( $a['question_mark'] ?? 1 ),
					'achieved_mark' => (float) ( $a['achieved_mark'] ?? 0 ),
					'is_correct'    => empty( $a['is_correct'] ) ? 0 : 1,
				),
				array( '%d', '%d', '%d', '%d', '%s', '%f', '%f', '%d' )
			);
		}
	}

	/**
	 * Certificates (the certificate code is kept so old links still verify).
	 *
	 * @param array $r   Row.
	 * @param array $job Job.
	 * @param array $map Map.
	 */
	private static function import_certificates( array $r, array &$job, array &$map ): void {
		global $wpdb;
		$user   = self::user_id( $map, $r['user_id'] ?? 0 );
		$course = self::post_id( $map, $r['course_id'] ?? 0 );
		$code   = sanitize_text_field( (string) ( $r['cert_code'] ?? '' ) );
		if ( ! $user || ! $course || '' === $code ) {
			return;
		}
		$tbl = CVLMS_Install::table_name( 'certificates' );
		if ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$tbl} WHERE cert_code = %s OR ( user_id = %d AND course_id = %d )", $code, $user, $course ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Own tables; ID lists are absint()-ed by self::in().
			return;
		}
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Own tables; ID lists are absint()-ed by self::in().
			$tbl,
			array(
				'user_id'   => $user,
				'course_id' => $course,
				'cert_code' => $code,
				'issued_at' => sanitize_text_field( (string) ( $r['issued_at'] ?? current_time( 'mysql' ) ) ),
			),
			array( '%d', '%d', '%s', '%s' )
		);
		++$job['stats']['certificates'];
	}

	/**
	 * Reviews and comments on courses.
	 *
	 * @param array $c   Row.
	 * @param array $job Job.
	 * @param array $map Map.
	 */
	private static function import_comments( array $c, array &$job, array &$map ): void {
		$src  = (int) ( $c['comment_ID'] ?? 0 );
		$post = self::post_id( $map, $c['comment_post_ID'] ?? 0 );
		if ( ! $src || ! $post || ! empty( $map['comments'][ $src ] ) ) {
			return;
		}
		$user = self::user_id( $map, $c['user_id'] ?? 0 );
		$id   = wp_insert_comment(
			wp_slash(
				array(
					'comment_post_ID'      => $post,
					'comment_author'       => sanitize_text_field( (string) ( $c['comment_author'] ?? '' ) ),
					'comment_author_email' => sanitize_email( (string) ( $c['comment_author_email'] ?? '' ) ),
					'comment_author_url'   => esc_url_raw( (string) ( $c['comment_author_url'] ?? '' ) ),
					'comment_content'      => wp_kses_post( (string) ( $c['comment_content'] ?? '' ) ),
					'comment_type'         => sanitize_key( (string) ( $c['comment_type'] ?? 'comment' ) ),
					'comment_parent'       => (int) ( $map['comments'][ (int) ( $c['comment_parent'] ?? 0 ) ] ?? 0 ),
					'user_id'              => $user,
					'comment_date'         => sanitize_text_field( (string) ( $c['comment_date'] ?? current_time( 'mysql' ) ) ),
					'comment_date_gmt'     => sanitize_text_field( (string) ( $c['comment_date_gmt'] ?? current_time( 'mysql', true ) ) ),
					'comment_approved'     => '1' === (string) ( $c['comment_approved'] ?? '1' ) ? 1 : 0,
				)
			)
		);
		if ( ! $id ) {
			return;
		}
		foreach ( (array) ( $c['meta'] ?? array() ) as $k => $vals ) {
			if ( preg_match( '/^[A-Za-z0-9_]+$/', (string) $k ) ) {
				foreach ( (array) $vals as $v ) {
					if ( is_scalar( $v ) ) {
						add_comment_meta( $id, (string) $k, sanitize_text_field( (string) $v ) );
					}
				}
			}
		}
		$map['comments'][ $src ] = (int) $id;
		++$job['stats']['reviews'];
	}

	/**
	 * Q&A threads (parents come first in the file).
	 *
	 * @param array $r   Row.
	 * @param array $job Job.
	 * @param array $map Map.
	 */
	private static function import_qa( array $r, array &$job, array &$map ): void {
		global $wpdb;
		$src    = (int) ( $r['id'] ?? 0 );
		$course = self::post_id( $map, $r['course_id'] ?? 0 );
		$user   = self::user_id( $map, $r['user_id'] ?? 0 );
		if ( ! $src || ! $course || ! $user || ! empty( $map['qa'][ $src ] ) ) {
			return;
		}
		$parent = (int) ( $r['parent_id'] ?? 0 );
		if ( $parent && empty( $map['qa'][ $parent ] ) ) {
			return;
		}
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Own tables; ID lists are absint()-ed by self::in().
			CVLMS_Install::table_name( 'qa' ),
			array(
				'course_id'  => $course,
				'lesson_id'  => self::post_id( $map, $r['lesson_id'] ?? 0 ),
				'user_id'    => $user,
				'parent_id'  => $parent ? (int) $map['qa'][ $parent ] : 0,
				'title'      => sanitize_text_field( (string) ( $r['title'] ?? '' ) ),
				'content'    => wp_kses_post( (string) ( $r['content'] ?? '' ) ),
				'status'     => sanitize_key( (string) ( $r['status'] ?? 'open' ) ),
				'created_at' => sanitize_text_field( (string) ( $r['created_at'] ?? current_time( 'mysql' ) ) ),
			),
			array( '%d', '%d', '%d', '%d', '%s', '%s', '%s', '%s' )
		);
		$map['qa'][ $src ] = (int) $wpdb->insert_id;
		++$job['stats']['qa'];
	}

	/**
	 * Announcements (not emailed again).
	 *
	 * @param array $r   Row.
	 * @param array $job Job.
	 * @param array $map Map.
	 */
	private static function import_announcements( array $r, array &$job, array &$map ): void {
		global $wpdb;
		$src    = (int) ( $r['id'] ?? 0 );
		$course = self::post_id( $map, $r['course_id'] ?? 0 );
		if ( ! $src || ! $course || ! empty( $map['announcements'][ $src ] ) ) {
			return;
		}
		$author = self::user_id( $map, $r['author_id'] ?? 0 );
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Own tables; ID lists are absint()-ed by self::in().
			CVLMS_Install::table_name( 'announcements' ),
			array(
				'course_id'  => $course,
				'author_id'  => $author ? $author : get_current_user_id(),
				'title'      => sanitize_text_field( (string) ( $r['title'] ?? '' ) ),
				'content'    => wp_kses_post( (string) ( $r['content'] ?? '' ) ),
				'emailed'    => absint( $r['emailed'] ?? 0 ),
				'created_at' => sanitize_text_field( (string) ( $r['created_at'] ?? current_time( 'mysql' ) ) ),
			),
			array( '%d', '%d', '%s', '%s', '%d', '%s' )
		);
		$map['announcements'][ $src ] = (int) $wpdb->insert_id;
		++$job['stats']['announcements'];
	}

	/**
	 * LMS settings (media IDs remapped).
	 *
	 * @param string $dir Data folder.
	 * @param array  $map Map.
	 */
	private static function import_settings( string $dir, array $map ): void {
		$s = json_decode( (string) @file_get_contents( $dir . '/data/settings.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents, WordPress.PHP.NoSilencedErrors
		if ( ! is_array( $s ) || ! $s ) {
			return;
		}
		foreach ( array( 'cert_logo_id', 'cert_signature_id' ) as $k ) {
			if ( isset( $s[ $k ] ) ) {
				$s[ $k ] = (int) ( $map['media'][ (int) $s[ $k ] ] ?? 0 );
			}
		}
		$current = get_option( 'cvlms_settings', array() );
		$current = is_array( $current ) ? $current : array();
		// Only known keys, sanitized like the settings screen does.
		$clean = array();
		foreach ( $s as $k => $v ) {
			if ( ! preg_match( '/^[a-z0-9_]+$/', (string) $k ) ) {
				continue;
			}
			$clean[ $k ] = is_array( $v ) ? map_deep( $v, 'sanitize_text_field' ) : ( is_string( $v ) ? wp_kses_post( $v ) : $v );
		}
		update_option( 'cvlms_settings', array_merge( $current, $clean ) );
	}
}
