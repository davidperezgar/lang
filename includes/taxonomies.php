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
		'public'             => false,
		'publicly_queryable' => false,
		'show_ui'            => false,
		'show_in_rest'       => false,
		'show_in_nav_menus'  => false,
		'show_tagcloud'      => false,
		'hierarchical'       => false,
		'query_var'          => false,
		'rewrite'            => false,
	);

	if ( ! taxonomy_exists( 'wp_language' ) ) {
		register_taxonomy(
			'wp_language',
			$post_types,
			array_merge( $args, array( 'labels' => array( 'name' => __( 'Languages', 'lang' ) ) ) )
		);
	}

	if ( ! taxonomy_exists( 'wp_translation_group' ) ) {
		register_taxonomy(
			'wp_translation_group',
			$post_types,
			array_merge( $args, array( 'labels' => array( 'name' => __( 'Translation groups', 'lang' ) ) ) )
		);
	}
}
add_action( 'init', 'lang_register_taxonomies', 99 );
