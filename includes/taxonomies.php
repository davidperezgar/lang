<?php
/**
 * Storage: two private taxonomies.
 *
 * - `wp_language`: one term per locale. A post's language.
 * - `wp_translation_group`: one term per set of translations. Posts that share
 *   the term are translations of each other.
 *
 * Taxonomies reuse existing tables and give indexed queries ("all posts in
 * es_ES", "all translations of post 12") without a schema change.
 *
 * Both are in the REST API (`show_in_rest`) but not in the admin UI. Being on
 * the post record means real-time collaboration syncs them like categories:
 * core-data syncs the REST base of every taxonomy of the post type. Writes are
 * checked in lang_rest_pre_insert_post(), and terms can only be created or
 * edited through the plugin's API.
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
 * Registers the storage taxonomies.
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

	if ( ! taxonomy_exists( 'wp_language' ) ) {
		register_taxonomy(
			'wp_language',
			$post_types,
			array_merge(
				$args,
				array(
					'labels'    => array( 'name' => __( 'Languages', 'lang' ) ),
					'rest_base' => 'wp_language',
				)
			)
		);
	}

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

/**
 * REST controller for the storage taxonomies: terms can be read, not created.
 *
 * For non-hierarchical taxonomies WP_REST_Terms_Controller only checks
 * `assign_terms` before creating a term, so `edit_terms` alone would not stop
 * editors from adding languages or groups. Terms are created by
 * lang_get_language_term_id() and lang_set_post_translations().
 */
class Lang_REST_Storage_Terms_Controller extends WP_REST_Terms_Controller {

	/**
	 * Terms are never created through REST.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_Error
	 */
	public function create_item_permissions_check( $request ) {
		return new WP_Error(
			'rest_cannot_create',
			__( 'Sorry, you are not allowed to create terms in this taxonomy.', 'lang' ),
			array( 'status' => rest_authorization_required_code() )
		);
	}
}
