<?php
/**
 * Translation groups: the private `wp_translation_group` taxonomy.
 *
 * One term per set of translations. Posts that share the term are
 * translations of each other, and "all translations of post 12" is an indexed
 * term lookup. The language of each post is stored in the `post_locale`
 * column; see storage.php.
 *
 * The taxonomy is in the REST API (`show_in_rest`) but not in the admin UI.
 * Being on the post record means real-time collaboration syncs it like
 * categories: core-data syncs the REST base of every taxonomy of the post
 * type. Writes are dropped in lang_rest_pre_insert_post(), and terms can only
 * be created through the plugin's API.
 *
 * @package Lang
 */

defined( 'ABSPATH' ) || exit;

/**
 * Returns the post types whose content can be translated.
 *
 * @return string[]
 */
function lang_get_translatable_post_types() {
	$post_types = get_post_types(
		array(
			'public'       => true,
			'show_in_rest' => true,
		)
	);

	unset( $post_types['attachment'] );

	/**
	 * Filters the post types whose content can be translated.
	 *
	 * @param string[] $post_types Post type names.
	 */
	return array_values( (array) apply_filters( 'lang_translatable_post_types', array_values( $post_types ) ) );
}

/**
 * Whether a post type can be translated.
 *
 * @param string $post_type Post type name.
 * @return bool
 */
function lang_is_translatable_post_type( $post_type ) {
	return in_array( $post_type, lang_get_translatable_post_types(), true );
}

/**
 * Registers the translation group taxonomy.
 *
 * Runs late on `init` so post types registered by themes and plugins are included.
 */
function lang_register_taxonomies() {
	$post_types = lang_get_translatable_post_types();
	$args       = array(
		'public'                => false,
		'publicly_queryable'    => false,
		'show_ui'               => false,
		'show_in_menu'          => false,
		'show_in_nav_menus'     => false,
		'show_in_quick_edit'    => false,
		'show_admin_column'     => false,
		'show_tagcloud'         => false,
		'meta_box_cb'           => false,
		'show_in_rest'          => true,
		'hierarchical'          => false,
		'query_var'             => false,
		'rewrite'               => false,
		'rest_controller_class' => 'Lang_REST_Storage_Terms_Controller',
		'capabilities'          => array(
			'manage_terms' => 'do_not_allow',
			'edit_terms'   => 'do_not_allow',
			'delete_terms' => 'do_not_allow',
			'assign_terms' => 'edit_posts',
		),
	);

	if ( ! taxonomy_exists( 'wp_translation_group' ) ) {
		register_taxonomy(
			'wp_translation_group',
			$post_types,
			array_merge(
				$args,
				array(
					'labels'    => array( 'name' => __( 'Translation groups', 'lang' ) ),
					'rest_base' => 'wp_translation_group',
				)
			)
		);
	}
}
add_action( 'init', 'lang_register_taxonomies', 99 );
