<?php
/**
 * Post types whose content can be translated.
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
