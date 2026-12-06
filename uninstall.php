<?php
/**
 * Uninstall CartVai LMS.
 *
 * Data is removed only when "Delete all data on uninstall" is enabled in
 * LMS → Settings → General. Otherwise courses, enrollments and progress are
 * kept so the plugin can be reinstalled safely.
 *
 * @package CartVai_LMS
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$cvlms_settings = get_option( 'cvlms_settings', array() );

// Scheduled events are always cleared.
wp_clear_scheduled_hook( 'cvlms_send_announcement_batch' );
wp_clear_scheduled_hook( 'cvlms_tutor_import_cleanup' );
wp_clear_scheduled_hook( 'cvlms_transfer_cleanup' );

// Uploaded export files (personal data) are always removed.
$cvlms_upload = wp_upload_dir( null, false );
$cvlms_import = trailingslashit( $cvlms_upload['basedir'] ) . 'cvlms-import';
if ( is_dir( $cvlms_import ) ) {
	$cvlms_it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $cvlms_import, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
	foreach ( $cvlms_it as $cvlms_file ) {
		$cvlms_file->isDir() ? rmdir( $cvlms_file->getPathname() ) : wp_delete_file( $cvlms_file->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
	}
	rmdir( $cvlms_import ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
}
delete_option( 'cvlms_tutor_import' );
delete_option( 'cvlms_transfer_job' );

if ( empty( $cvlms_settings['delete_data_on_uninstall'] ) ) {
	return;
}

global $wpdb;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange -- uninstall clean-up of the plugin's own data.

// 1. Posts (courses, topics, lessons, quizzes, enrollments) with their meta.
$cvlms_types = array( 'cvlms_course', 'cvlms_topic', 'cvlms_lesson', 'cvlms_quiz', 'cvlms_enrollment' );
foreach ( $cvlms_types as $cvlms_type ) {
	do {
		$cvlms_ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s LIMIT 200", $cvlms_type ) );
		foreach ( $cvlms_ids as $cvlms_id ) {
			wp_delete_post( (int) $cvlms_id, true );
		}
	} while ( ! empty( $cvlms_ids ) );
}

// 2. Course categories and tags.
foreach ( array( 'cvlms_course_cat', 'cvlms_course_tag' ) as $cvlms_tax ) {
	$cvlms_terms = $wpdb->get_col( $wpdb->prepare( "SELECT term_id FROM {$wpdb->term_taxonomy} WHERE taxonomy = %s", $cvlms_tax ) );
	foreach ( $cvlms_terms as $cvlms_term ) {
		$wpdb->delete( $wpdb->term_relationships, array( 'term_taxonomy_id' => (int) $wpdb->get_var( $wpdb->prepare( "SELECT term_taxonomy_id FROM {$wpdb->term_taxonomy} WHERE term_id = %d AND taxonomy = %s", $cvlms_term, $cvlms_tax ) ) ) );
		$wpdb->delete( $wpdb->term_taxonomy, array( 'term_id' => (int) $cvlms_term, 'taxonomy' => $cvlms_tax ) );
		$wpdb->delete( $wpdb->termmeta, array( 'term_id' => (int) $cvlms_term ) );
		$wpdb->delete( $wpdb->terms, array( 'term_id' => (int) $cvlms_term ) );
	}
}

// 3. Course reviews (comments) — post deletion removes most; catch orphans.
$cvlms_comment_ids = $wpdb->get_col( $wpdb->prepare( "SELECT comment_ID FROM {$wpdb->comments} WHERE comment_type = %s", 'cvlms_course_rating' ) );
foreach ( $cvlms_comment_ids as $cvlms_cid ) {
	wp_delete_comment( (int) $cvlms_cid, true );
}

// 4. Custom tables.
foreach ( array( 'videos', 'quiz_questions', 'quiz_answers', 'quiz_attempts', 'quiz_attempt_answers', 'qa', 'certificates', 'progress', 'announcements' ) as $cvlms_slug ) {
	$wpdb->query( 'DROP TABLE IF EXISTS ' . esc_sql( $wpdb->prefix . 'cartvai_lms_' . $cvlms_slug ) );
}

// 5. User meta.
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $wpdb->esc_like( '_cvlms_' ) . '%' ) );

// 6. Options and transients.
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( 'cvlms_' ) . '%', $wpdb->esc_like( '_transient_cvlms_' ) . '%', $wpdb->esc_like( '_transient_timeout_cvlms_' ) . '%' ) );

// phpcs:enable

// 7. Roles and capabilities.
require_once __DIR__ . '/includes/class-cvlms-install.php';
CVLMS_Install::remove_roles();

wp_cache_flush();
