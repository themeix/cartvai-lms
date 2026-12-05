<?php
/**
 * Post types, taxonomies, enrollment statuses and content protection.
 *
 * @package CartVai_LMS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers LMS data structures.
 */
class CVLMS_Post_Types {

	const CONTENT_TYPES = array( 'cvlms_course', 'cvlms_topic', 'cvlms_lesson', 'cvlms_quiz' );

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register' ), 5 );
		add_filter( 'rest_prepare_cvlms_lesson', array( __CLASS__, 'protect_rest_content' ), 10, 2 );
		add_filter( 'rest_prepare_cvlms_quiz', array( __CLASS__, 'protect_rest_content' ), 10, 2 );
		add_filter( 'get_the_excerpt', array( __CLASS__, 'protect_excerpt' ), 20, 2 );
	}

	/**
	 * Register everything.
	 */
	public static function register(): void {
		$content_caps = array(
			'capability_type' => array( 'cvlms_course', 'cvlms_courses' ),
			'map_meta_cap'    => true,
		);

		register_post_type(
			'cvlms_course',
			array_merge(
				$content_caps,
				array(
					'labels'        => array(
						'name'               => __( 'Courses', 'cartvai-lms' ),
						'singular_name'      => __( 'Course', 'cartvai-lms' ),
						'add_new'            => __( 'Add New Course', 'cartvai-lms' ),
						'add_new_item'       => __( 'Add New Course', 'cartvai-lms' ),
						'edit_item'          => __( 'Edit Course', 'cartvai-lms' ),
						'new_item'           => __( 'New Course', 'cartvai-lms' ),
						'view_item'          => __( 'View Course', 'cartvai-lms' ),
						'search_items'       => __( 'Search Courses', 'cartvai-lms' ),
						'not_found'          => __( 'No courses found.', 'cartvai-lms' ),
						'not_found_in_trash' => __( 'No courses found in Trash.', 'cartvai-lms' ),
						'all_items'          => __( 'Courses', 'cartvai-lms' ),
						'menu_name'          => __( 'Courses', 'cartvai-lms' ),
					),
					'public'        => true,
					'has_archive'   => 'courses',
					'rewrite'       => array(
						'slug'       => 'courses',
						'with_front' => false,
					),
					'show_in_menu'  => 'cartvai-lms',
					'show_in_rest'  => true,
					'menu_icon'     => 'dashicons-welcome-learn-more',
					'supports'      => array( 'title', 'editor', 'thumbnail', 'excerpt', 'author' ),
				)
			)
		);

		register_post_type(
			'cvlms_topic',
			array_merge(
				$content_caps,
				array(
					'labels'       => array(
						'name'          => __( 'Topics', 'cartvai-lms' ),
						'singular_name' => __( 'Topic', 'cartvai-lms' ),
					),
					'public'       => false,
					'show_ui'      => false,
					'hierarchical' => false,
					'supports'     => array( 'title', 'editor', 'page-attributes' ),
				)
			)
		);

		register_post_type(
			'cvlms_lesson',
			array_merge(
				$content_caps,
				array(
					'labels'              => array(
						'name'               => __( 'Lessons', 'cartvai-lms' ),
						'singular_name'      => __( 'Lesson', 'cartvai-lms' ),
						'add_new'            => __( 'Add New Lesson', 'cartvai-lms' ),
						'add_new_item'       => __( 'Add New Lesson', 'cartvai-lms' ),
						'edit_item'          => __( 'Edit Lesson', 'cartvai-lms' ),
						'view_item'          => __( 'View Lesson', 'cartvai-lms' ),
						'search_items'       => __( 'Search Lessons', 'cartvai-lms' ),
						'not_found'          => __( 'No lessons found.', 'cartvai-lms' ),
						'all_items'          => __( 'Lessons', 'cartvai-lms' ),
					),
					'public'              => true,
					'exclude_from_search' => true,
					'has_archive'         => false,
					'rewrite'             => array(
						'slug'       => 'lessons',
						'with_front' => false,
					),
					'show_in_menu'        => 'cartvai-lms',
					'show_in_rest'        => true,
					'show_in_nav_menus'   => false,
					'supports'            => array( 'title', 'editor', 'thumbnail', 'author' ),
				)
			)
		);

		register_post_type(
			'cvlms_quiz',
			array_merge(
				$content_caps,
				array(
					'labels'              => array(
						'name'               => __( 'Quizzes', 'cartvai-lms' ),
						'singular_name'      => __( 'Quiz', 'cartvai-lms' ),
						'add_new'            => __( 'Add New Quiz', 'cartvai-lms' ),
						'add_new_item'       => __( 'Add New Quiz', 'cartvai-lms' ),
						'edit_item'          => __( 'Edit Quiz', 'cartvai-lms' ),
						'view_item'          => __( 'View Quiz', 'cartvai-lms' ),
						'search_items'       => __( 'Search Quizzes', 'cartvai-lms' ),
						'not_found'          => __( 'No quizzes found.', 'cartvai-lms' ),
						'all_items'          => __( 'Quizzes', 'cartvai-lms' ),
					),
					'public'              => true,
					'exclude_from_search' => true,
					'has_archive'         => false,
					'rewrite'             => array(
						'slug'       => 'quizzes',
						'with_front' => false,
					),
					'show_in_menu'        => 'cartvai-lms',
					'show_in_rest'        => true,
					'show_in_nav_menus'   => false,
					'supports'            => array( 'title', 'editor', 'author' ),
				)
			)
		);

		register_post_type(
			'cvlms_enrollment',
			array(
				'labels'          => array(
					'name'          => __( 'Enrollments', 'cartvai-lms' ),
					'singular_name' => __( 'Enrollment', 'cartvai-lms' ),
				),
				'public'          => false,
				'show_ui'         => false,
				'rewrite'         => false,
				'query_var'       => false,
				'supports'        => array( 'title', 'author' ),
				'capability_type' => array( 'cvlms_enrollment', 'cvlms_enrollments' ),
				'map_meta_cap'    => true,
			)
		);

		register_taxonomy(
			'cvlms_course_cat',
			'cvlms_course',
			array(
				'labels'            => array(
					'name'          => __( 'Course Categories', 'cartvai-lms' ),
					'singular_name' => __( 'Course Category', 'cartvai-lms' ),
					'menu_name'     => __( 'Categories', 'cartvai-lms' ),
				),
				'hierarchical'      => true,
				'public'            => true,
				'show_admin_column' => true,
				'rewrite'           => array(
					'slug'       => 'course-category',
					'with_front' => false,
				),
				'show_in_rest'      => true,
				'capabilities'      => array(
					'manage_terms' => 'cvlms_manage',
					'edit_terms'   => 'cvlms_manage',
					'delete_terms' => 'cvlms_manage',
					'assign_terms' => 'edit_cvlms_courses',
				),
			)
		);

		register_taxonomy(
			'cvlms_course_tag',
			'cvlms_course',
			array(
				'labels'       => array(
					'name'          => __( 'Course Tags', 'cartvai-lms' ),
					'singular_name' => __( 'Course Tag', 'cartvai-lms' ),
				),
				'hierarchical' => false,
				'public'       => true,
				'rewrite'      => array(
					'slug'       => 'course-tag',
					'with_front' => false,
				),
				'show_in_rest' => true,
				'capabilities' => array(
					'manage_terms' => 'cvlms_manage',
					'edit_terms'   => 'cvlms_manage',
					'delete_terms' => 'cvlms_manage',
					'assign_terms' => 'edit_cvlms_courses',
				),
			)
		);

		foreach ( self::enrollment_statuses() as $status => $label ) {
			register_post_status(
				$status,
				array(
					'label'                     => $label,
					'public'                    => false,
					'internal'                  => true,
					'exclude_from_search'       => true,
					'show_in_admin_all_list'    => false,
					'show_in_admin_status_list' => false,
				)
			);
		}
	}

	/**
	 * Enrollment statuses.
	 *
	 * @return array<string,string>
	 */
	public static function enrollment_statuses(): array {
		return array(
			'cvlms-active'    => __( 'Active', 'cartvai-lms' ),
			'cvlms-pending'   => __( 'Pending', 'cartvai-lms' ),
			'cvlms-cancelled' => __( 'Cancelled', 'cartvai-lms' ),
		);
	}

	/**
	 * Strip lesson/quiz body from REST responses for users who cannot edit the post.
	 * Prevents paid content from leaking through /wp-json/wp/v2/cvlms_lesson.
	 *
	 * @param WP_REST_Response $response Response.
	 * @param WP_Post          $post     Post.
	 * @return WP_REST_Response
	 */
	public static function protect_rest_content( $response, $post ) {
		if ( current_user_can( 'edit_post', $post->ID ) ) {
			return $response;
		}
		$data = $response->get_data();
		foreach ( array( 'content', 'excerpt' ) as $field ) {
			if ( isset( $data[ $field ] ) && is_array( $data[ $field ] ) ) {
				$data[ $field ]['rendered']  = '';
				$data[ $field ]['protected'] = true;
				if ( isset( $data[ $field ]['raw'] ) ) {
					$data[ $field ]['raw'] = '';
				}
			}
		}
		$response->set_data( $data );
		return $response;
	}

	/**
	 * Hide lesson/quiz excerpts (embeds, feeds, SEO plugins) from users without access.
	 *
	 * @param string       $excerpt Excerpt.
	 * @param WP_Post|null $post    Post.
	 */
	public static function protect_excerpt( $excerpt, $post = null ) {
		if ( ! $post instanceof WP_Post || ! in_array( $post->post_type, array( 'cvlms_lesson', 'cvlms_quiz' ), true ) ) {
			return $excerpt;
		}
		return CVLMS_Progress::can_view_item( (int) $post->ID ) ? $excerpt : '';
	}
}
