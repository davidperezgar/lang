<?php
/**
 * Permalinks and requests of translated posts.
 *
 * Every language of a post has its own slug, and the URL says the language
 * with the `lang` parameter: `/hello/` and `/hola/?lang=es-ES`. The default
 * language has no parameter.
 *
 * A request for a translated slug is changed to the slug in the source
 * language before the main query runs, so the rest of WordPress finds the
 * post as usual.
 *
 * @package Lang
 */

defined( 'ABSPATH' ) || exit;

/**
 * Adds a language to a URL of the site.
 *
 * @since n.e.x.t
 *
 * @param string $url    URL.
 * @param string $locale Locale.
 * @return string
 */
function lang_get_url_for_language( $url, $locale ) {
	$url = remove_query_arg( 'lang', $url );

	if ( lang_get_default_language() !== $locale ) {
		$url = add_query_arg( 'lang', lang_locale_to_tag( $locale ), $url );
	}

	return $url;
}

/**
 * Returns the permalink of a post in a language.
 *
 * @since n.e.x.t
 *
 * @param int|WP_Post $post   Post ID or object.
 * @param string      $locale Locale.
 * @return string|false URL. Without a translation, the URL in the source language.
 */
function lang_get_post_permalink( $post, $locale ) {
	$switched  = lang_switch_language( $locale );
	$permalink = get_permalink( $post );

	if ( $switched ) {
		lang_restore_language();
	}

	return $permalink;
}

/**
 * Translates the slug of the permalink of a post and adds its language.
 *
 * @since n.e.x.t
 *
 * @param string  $permalink Permalink.
 * @param WP_Post $post      Post.
 * @param bool    $leavename Whether to keep the post name placeholder.
 * @return string
 */
function lang_filter_post_link( $permalink, $post, $leavename = false ) {
	static $running = false;

	if ( $running || ! $post instanceof WP_Post || ! lang_is_translatable_post_type( $post->post_type ) ) {
		return $permalink;
	}

	$locale = lang_get_displayed_post_language( $post );

	// Hierarchical post types get their path from get_page_uri().
	if ( ! $leavename && ! is_post_type_hierarchical( $post->post_type ) && lang_get_post_language( $post ) !== $locale ) {
		$translation = lang_get_post_translation( $post, $locale );

		if ( '' !== $translation['slug'] ) {
			$translated            = clone $post;
			$translated->post_name = $translation['slug'];

			$running   = true;
			$permalink = get_permalink( $translated );
			$running   = false;
		}
	}

	return lang_get_url_for_language( $permalink, $locale );
}
add_filter( 'post_link', 'lang_filter_post_link', 10, 3 );
add_filter( 'post_type_link', 'lang_filter_post_link', 10, 3 );

/**
 * Adds the language to the permalink of a page.
 *
 * @since n.e.x.t
 *
 * @param string $link    Permalink.
 * @param int    $post_id Page ID.
 * @return string
 */
function lang_filter_page_link( $link, $post_id ) {
	return lang_filter_post_link( $link, get_post( $post_id ) );
}
add_filter( 'page_link', 'lang_filter_page_link', 10, 2 );

/**
 * Translates the path of a post of a hierarchical type: its slug and the slugs of its parents.
 *
 * @since n.e.x.t
 *
 * @param string  $uri  Path.
 * @param WP_Post $page Post.
 * @return string
 */
function lang_filter_page_uri( $uri, $page ) {
	if ( ! lang_has_language_context() || ! lang_is_translatable_post_type( $page->post_type ) ) {
		return $uri;
	}

	$locale = lang_get_displayed_post_language( $page );

	return lang_get_post_language( $page ) === $locale ? $uri : lang_get_translated_page_uri( $page, $locale );
}
add_filter( 'get_page_uri', 'lang_filter_page_uri', 10, 2 );

/**
 * Returns the path of a post of a hierarchical type in a language.
 *
 * Parents without a translation keep their slug.
 *
 * @since n.e.x.t
 *
 * @param WP_Post $page   Post.
 * @param string  $locale Locale.
 * @return string
 */
function lang_get_translated_page_uri( $page, $locale ) {
	$path = array();

	foreach ( array_merge( array( $page->ID ), get_post_ancestors( $page ) ) as $post_id ) {
		$translation = lang_is_translation_visible( $post_id, $locale ) ? lang_get_post_translation( $post_id, $locale ) : null;
		$slug        = $translation && '' !== $translation['slug'] ? $translation['slug'] : get_post_field( 'post_name', $post_id );

		if ( '' !== $slug ) {
			array_unshift( $path, $slug );
		}
	}

	return implode( '/', $path );
}

/**
 * Finds a post by its path in a language.
 *
 * @since n.e.x.t
 *
 * @param string $path      Slug, or path with the slugs of the parents.
 * @param string $locale    Locale.
 * @param string $post_type Post type.
 * @return WP_Post|null
 */
function lang_get_post_by_path( $path, $locale, $post_type ) {
	$path = trim( rawurldecode( $path ), '/' );
	$ids  = lang_get_posts_by_slug( basename( $path ), $locale, $post_type );
	$ids  = array_values(
		array_filter(
			$ids,
			static function ( $id ) use ( $locale ) {
				return lang_is_translation_visible( $id, $locale );
			}
		)
	);

	if ( ! is_post_type_hierarchical( $post_type ) ) {
		return $ids ? get_post( $ids[0] ) : null;
	}

	$path = implode( '/', array_map( 'sanitize_title', explode( '/', $path ) ) );

	foreach ( $ids as $id ) {
		$post = get_post( $id );

		if ( $post && lang_get_translated_page_uri( $post, $locale ) === $path ) {
			return $post;
		}
	}

	return null;
}

/**
 * Returns the path of a post in its source language.
 *
 * @internal
 *
 * @since n.e.x.t
 *
 * @param WP_Post $post Post.
 * @return string
 */
function lang_get_source_path( $post ) {
	if ( ! is_post_type_hierarchical( $post->post_type ) ) {
		return $post->post_name;
	}

	remove_filter( 'get_page_uri', 'lang_filter_page_uri' );
	$path = get_page_uri( $post );
	add_filter( 'get_page_uri', 'lang_filter_page_uri', 10, 2 );

	return $path;
}

/**
 * Changes the translated slug of a front-end request to the slug in the source language.
 *
 * @since n.e.x.t
 *
 * @param WP $wp WordPress environment.
 */
function lang_translate_request( $wp ) {
	if ( ! lang_has_language_context() ) {
		return;
	}

	$vars   = $wp->query_vars;
	$locale = lang_get_current_language();

	if ( isset( $vars['post_type'], $vars['name'] ) && is_string( $vars['post_type'] ) ) {
		$post_type = $vars['post_type'];

		if ( '' !== $vars['name'] && lang_is_translatable_post_type( $post_type ) ) {
			$post   = lang_get_post_by_path( $vars['name'], $locale, $post_type );
			$object = get_post_type_object( $post_type );

			if ( $post ) {
				$wp->query_vars['name'] = lang_get_source_path( $post );

				if ( $object->query_var ) {
					$wp->query_vars[ $object->query_var ] = $wp->query_vars['name'];
				}
			}
		}

		return;
	}

	if ( ! empty( $vars['name'] ) ) {
		$post = lang_get_post_by_path( $vars['name'], $locale, 'post' );

		if ( $post ) {
			$wp->query_vars['name'] = $post->post_name;

			return;
		}
	}

	// The rewrite rules check that a page exists with the path, so a translated
	// path ends up in the rule of posts or attachments, or in none.
	if ( ! empty( $vars['name'] ) || ! empty( $vars['pagename'] ) || ! empty( $vars['attachment'] ) || ! empty( $vars['error'] ) ) {
		$path = ! empty( $vars['pagename'] ) ? $vars['pagename'] : (string) $wp->request;
		$page = '' === $path ? null : lang_get_post_by_path( $path, $locale, 'page' );

		if ( $page ) {
			unset( $wp->query_vars['name'], $wp->query_vars['attachment'], $wp->query_vars['error'] );
			$wp->query_vars['pagename'] = lang_get_source_path( $page );
		}
	}
}
add_action( 'parse_request', 'lang_translate_request', 1 );
