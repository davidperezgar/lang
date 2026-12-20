<?php
/**
 * Navigation menus, templates, template parts and synced patterns.
 *
 * They are posts (`wp_navigation`, `wp_template`, `wp_template_part`,
 * `wp_block`), so they are translated like posts: each translation is its
 * own post with its language and group. On the front end the version in the
 * language of the page is rendered:
 *
 * - Synced patterns and navigation menus: the `ref` of `core/block` and
 *   `core/navigation` points to the translation.
 * - Template parts: the `slug` of `core/template-part` is the translation's.
 * - Templates: the content of the template is the translation's.
 *
 * Only versions saved in the database can be translated: a template part
 * that comes from a theme file has to be customized first.
 *
 * @package Lang
 */

defined( 'ABSPATH' ) || exit;

/**
 * Returns the site editor post types that can be translated.
 *
 * @since n.e.x.t
 *
 * @return string[]
 */
function lang_get_site_post_types() {
	return array( 'wp_block', 'wp_navigation', 'wp_template', 'wp_template_part' );
}

/**
 * Adds the site editor post types to the translatable post types.
 *
 * @since n.e.x.t
 *
 * @param string[] $post_types Post type names.
 * @return string[]
 */
function lang_add_site_post_types( $post_types ) {
	return array_values( array_unique( array_merge( $post_types, lang_get_site_post_types() ) ) );
}
add_filter( 'lang_translatable_post_types', 'lang_add_site_post_types', 5 );

/**
 * Returns the ID of the published translation of a post in the language of
 * the page, or null when the post is already in it or has none.
 *
 * @since n.e.x.t
 *
 * @param int $post_id Post ID.
 * @return int|null
 */
function lang_get_page_language_version( $post_id ) {
	$language = lang_get_page_language();

	if ( ! $post_id || lang_get_post_language( $post_id ) === $language ) {
		return null;
	}

	$translation = lang_get_post_translation( $post_id, $language );

	return $translation && 'publish' === get_post_status( $translation ) ? $translation : null;
}

/**
 * Whether the front end is being rendered.
 *
 * @internal
 *
 * @return bool
 */
function lang_is_front_end_render() {
	return ! is_admin() && ! wp_is_serving_rest_request() && ! ( defined( 'WP_CLI' ) && WP_CLI );
}

/**
 * Points synced patterns, navigation menus and template parts to their
 * version in the language of the page.
 *
 * @since n.e.x.t
 *
 * @param array $parsed_block Block.
 * @return array
 */
function lang_render_block_data_language( $parsed_block ) {
	if ( ! lang_is_front_end_render() ) {
		return $parsed_block;
	}

	$name = isset( $parsed_block['blockName'] ) ? $parsed_block['blockName'] : '';

	if ( ( 'core/block' === $name || 'core/navigation' === $name ) && ! empty( $parsed_block['attrs']['ref'] ) ) {
		$translation = lang_get_page_language_version( (int) $parsed_block['attrs']['ref'] );

		if ( $translation ) {
			$parsed_block['attrs']['ref'] = $translation;
		}
	} elseif ( 'core/template-part' === $name && ! empty( $parsed_block['attrs']['slug'] ) ) {
		$theme = isset( $parsed_block['attrs']['theme'] ) ? $parsed_block['attrs']['theme'] : get_stylesheet();
		$post  = lang_get_template_post( $parsed_block['attrs']['slug'], 'wp_template_part', $theme );

		$translation = $post ? lang_get_page_language_version( $post->ID ) : null;

		if ( $translation ) {
			$parsed_block['attrs']['slug'] = get_post_field( 'post_name', $translation );
		}
	}

	return $parsed_block;
}
add_filter( 'render_block_data', 'lang_render_block_data_language' );

/**
 * Returns the saved template or template part of a theme with a slug.
 *
 * @since n.e.x.t
 *
 * @param string $slug      Slug.
 * @param string $post_type `wp_template` or `wp_template_part`.
 * @param string $theme     Theme stylesheet.
 * @return WP_Post|null
 */
function lang_get_template_post( $slug, $post_type, $theme ) {
	$posts = get_posts(
		array(
			'post_type'              => $post_type,
			'post_status'            => array( 'publish' ),
			'post_name__in'          => array( $slug ),
			'posts_per_page'         => 1,
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'lang'                   => '',
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Same query as core.
			'tax_query'              => array(
				array(
					'taxonomy' => 'wp_theme',
					'field'    => 'name',
					'terms'    => $theme,
				),
			),
		)
	);

	return $posts ? $posts[0] : null;
}

/**
 * Renders templates in the language of the page on the front end, and keeps
 * template translations out of the template hierarchy.
 *
 * @since n.e.x.t
 *
 * @param WP_Block_Template[] $templates     Templates.
 * @param array               $query         Query.
 * @param string              $template_type `wp_template` or `wp_template_part`.
 * @return WP_Block_Template[]
 */
function lang_filter_block_templates( $templates, $query, $template_type ) {
	if ( 'wp_template' !== $template_type || ! lang_is_front_end_render() ) {
		return $templates;
	}

	$default = lang_get_default_language();

	foreach ( $templates as $key => $template ) {
		if ( empty( $template->wp_id ) ) {
			continue;
		}

		// A translation is reached through its source, never by its own slug.
		if ( lang_post_has_explicit_language( $template->wp_id ) && lang_get_post_language( $template->wp_id ) !== $default && lang_get_post_translation_group( $template->wp_id ) ) {
			unset( $templates[ $key ] );
			continue;
		}

		$translation = lang_get_page_language_version( $template->wp_id );

		if ( $translation ) {
			$templates[ $key ]          = clone $template;
			$templates[ $key ]->content = get_post_field( 'post_content', $translation );
		}
	}

	return array_values( $templates );
}
add_filter( 'get_block_templates', 'lang_filter_block_templates', 10, 3 );

/**
 * Gives translations of templates and template parts the slug of the source
 * plus the language (`header-es`), so the source keeps its slug.
 *
 * @since n.e.x.t
 *
 * @param array   $postarr Post data.
 * @param WP_Post $source  Source post.
 * @param string  $locale  Target language.
 * @return array
 */
function lang_template_translation_postarr( $postarr, $source, $locale ) {
	if ( in_array( $source->post_type, array( 'wp_template', 'wp_template_part' ), true ) ) {
		$postarr['post_name'] = $source->post_name . '-' . lang_get_language_slug( $locale );
	}

	return $postarr;
}
add_filter( 'lang_translation_postarr', 'lang_template_translation_postarr', 10, 3 );
