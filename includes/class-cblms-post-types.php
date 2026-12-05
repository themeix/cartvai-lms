<?php
/**
 * CartVai LMS Custom Post Types, Taxonomies & Instructor Role.
 *
 * Uses pure CartVai LMS identifiers (`cv_course`, `cv_topic`, `cv_lesson`, `cv_quiz`, `cv_enrollment`)
 * while preserving clean public URLs (`/courses/`, `/lessons/`, `/quizzes/`).
 *
 * @package CartVai_LMS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CBLMS_Post_Types {

	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register_all' ), 5 );
	}

	/**
	 * Register all CartVai LMS post types, taxonomies, and instructor role.
	 */
	public static function register_all(): void {
		self::ensure_instructor_role();

		register_post_type(
			'cv_course',
			array(
				'labels'          => array(
					'name'          => __( 'Courses', 'cartvai-lms' ),
					'singular_name' => __( 'Course', 'cartvai-lms' ),
					'add_new_item'  => __( 'Add New Course', 'cartvai-lms' ),
					'edit_item'     => __( 'Edit Course', 'cartvai-lms' ),
					'search_items'  => __( 'Search Courses', 'cartvai-lms' ),
				),
				'public'          => true,
				'has_archive'     => 'courses',
				'rewrite'         => array( 'slug' => 'courses', 'with_front' => false ),
				'show_in_menu'    => false,
				'show_in_rest'    => true,
				'supports'        => array( 'title', 'editor', 'thumbnail', 'excerpt', 'author', 'comments' ),
				'capability_type' => 'post',
			)
		);

		register_post_type(
			'cv_topic',
			array(
				'labels'          => array(
					'name'          => __( 'Topics', 'cartvai-lms' ),
					'singular_name' => __( 'Topic', 'cartvai-lms' ),
				),
				'public'          => false,
				'show_ui'         => false,
				'supports'        => array( 'title', 'editor', 'page-attributes' ),
				'capability_type' => 'post',
			)
		);

		register_post_type(
			'cv_lesson',
			array(
				'labels'          => array(
					'name'          => __( 'Lessons', 'cartvai-lms' ),
					'singular_name' => __( 'Lesson', 'cartvai-lms' ),
					'add_new_item'  => __( 'Add New Lesson', 'cartvai-lms' ),
					'edit_item'     => __( 'Edit Lesson', 'cartvai-lms' ),
				),
				'public'          => true,
				'has_archive'     => false,
				'rewrite'         => array( 'slug' => 'lessons', 'with_front' => false ),
				'show_in_menu'    => false,
				'show_in_rest'    => true,
				'supports'        => array( 'title', 'editor', 'thumbnail', 'author', 'page-attributes' ),
				'capability_type' => 'post',
			)
		);

		register_post_type(
			'cv_quiz',
			array(
				'labels'          => array(
					'name'          => __( 'Quizzes', 'cartvai-lms' ),
					'singular_name' => __( 'Quiz', 'cartvai-lms' ),
					'add_new_item'  => __( 'Add New Quiz', 'cartvai-lms' ),
					'edit_item'     => __( 'Edit Quiz', 'cartvai-lms' ),
				),
				'public'          => true,
				'has_archive'     => false,
				'rewrite'         => array( 'slug' => 'quizzes', 'with_front' => false ),
				'show_in_menu'    => false,
				'supports'        => array( 'title', 'editor', 'author', 'page-attributes' ),
				'capability_type' => 'post',
			)
		);

		register_post_type(
			'cv_enrollment',
			array(
				'labels'          => array(
					'name'          => __( 'Enrollments', 'cartvai-lms' ),
					'singular_name' => __( 'Enrollment', 'cartvai-lms' ),
				),
				'public'          => false,
				'show_ui'         => false,
				'supports'        => array( 'title', 'author' ),
				'capability_type' => 'post',
			)
		);

		register_taxonomy(
			'cv_course_cat',
			'cv_course',
			array(
				'labels'       => array(
					'name'          => __( 'Course Categories', 'cartvai-lms' ),
					'singular_name' => __( 'Course Category', 'cartvai-lms' ),
				),
				'hierarchical' => true,
				'public'       => true,
				'rewrite'      => array( 'slug' => 'course-category', 'with_front' => false ),
				'show_in_rest' => true,
			)
		);

		register_taxonomy(
			'cv_course_tag',
			'cv_course',
			array(
				'labels'       => array(
					'name'          => __( 'Course Tags', 'cartvai-lms' ),
					'singular_name' => __( 'Course Tag', 'cartvai-lms' ),
				),
				'hierarchical' => false,
				'public'       => true,
				'rewrite'      => array( 'slug' => 'course-tag', 'with_front' => false ),
				'show_in_rest' => true,
			)
		);
	}

	/**
	 * Ensure the CartVai LMS Instructor role exists with safe capabilities.
	 */
	public static function ensure_instructor_role(): void {
		if ( ! get_role( 'cblms_instructor' ) ) {
			add_role(
				'cblms_instructor',
				__( 'CartVai LMS Instructor', 'cartvai-lms' ),
				array(
					'read'                 => true,
					'upload_files'         => true,
					'edit_posts'           => true,
					'edit_published_posts' => true,
					'publish_posts'        => true,
					'delete_posts'         => true,
				)
			);
		}
	}
}
