<?php
/**
 * Front end: shows posts in the current language.
 *
 * The post object always has the source language, so code that reads or saves
 * it is not affected. The translation is applied when a field is displayed.
 *
 * @package Lang
 */

defined( 'ABSPATH' ) || exit;

/**
 * Returns the translation to show for a post.
 *
 * @since n.e.x.t
 * @access private
 *
 * @param int|WP_Post $post Post ID or object.
 * @return array{title: string, excerpt: string, slug: string}|null Fields, or null to show the source.
 */
function lang_get_displayed_translation( $post ) {
	$post = lang_has_language_context() && $post ? get_post( $post ) : null;

	if ( ! $post || ! lang_is_translatable_post_type( $post->post_type ) ) {
		return null;
	}

	$locale = lang_get_displayed_post_language( $post );

	return lang_get_post_language( $post ) === $locale ? null : lang_get_post_translation( $post, $locale );
}

/**
 * Translates the title of a post.
 *
 * @since n.e.x.t
 *
 * @param string      $title Title, which can have a "Private:" or "Protected:" prefix.
 * @param int|WP_Post $post  Post ID or object.
 * @return string
 */
function lang_filter_title( $title, $post = 0 ) {
	$translation = lang_get_displayed_translation( $post );

	if ( ! $translation || '' === $translation['title'] ) {
		return $title;
	}

	$source   = get_post( $post )->post_title;
	$position = '' === $source ? strlen( $title ) : strrpos( $title, $source );

	return false === $position ? $title : substr_replace( $title, $translation['title'], $position, strlen( $source ) );
}
add_filter( 'the_title', 'lang_filter_title', 1, 2 );
add_filter( 'single_post_title', 'lang_filter_title', 1, 2 );

/**
 * Translates the excerpt of a post.
 *
 * Runs before wp_trim_excerpt(), which makes an excerpt from the content when
 * there is none. Posts with more than one language in the content are trimmed
 * here from the content in the language shown.
 *
 * @since n.e.x.t
 *
 * @param string  $excerpt Excerpt.
 * @param WP_Post $post    Post.
 * @return string
 */
function lang_filter_excerpt( $excerpt, $post = null ) {
	$post = get_post( $post );

	if ( ! $post ) {
		return $excerpt;
	}

	$translation = lang_get_displayed_translation( $post );

	if ( $translation && $excerpt === $post->post_excerpt ) {
		$excerpt = $translation['excerpt'];
	}

	if ( '' === $excerpt && lang_is_multilingual_content( $post->post_content ) ) {
		$single               = clone $post;
		$single->post_content = lang_get_post_content( $post, lang_get_displayed_post_language( $post ) );
		$excerpt              = wp_trim_excerpt( '', $single );
	}

	return $excerpt;
}
add_filter( 'get_the_excerpt', 'lang_filter_excerpt', 5, 2 );

/**
 * Returns the post being viewed, if it is a translatable singular post.
 *
 * @return WP_Post|null
 */
function lang_get_queried_translatable_post() {
	if ( ! is_singular() ) {
		return null;
	}

	$post = get_queried_object();

	return $post instanceof WP_Post && lang_is_translatable_post_type( $post->post_type ) ? $post : null;
}

/**
 * Returns the language of the page being viewed.
 *
 * @since n.e.x.t
 *
 * @return string Locale.
 */
function lang_get_page_language() {
	$post = lang_get_queried_translatable_post();

	return $post ? (string) lang_get_displayed_post_language( $post ) : lang_get_current_language();
}

/**
 * Renders the page with the locale of its content, so theme and plugin
 * strings match it.
 */
function lang_switch_to_page_locale() {
	if ( ! lang_has_language_context() ) {
		return;
	}

	$locale = lang_get_page_language();

	/**
	 * Filters whether to switch the locale to the language of the page being viewed.
	 *
	 * @since n.e.x.t
	 *
	 * @param bool   $switch Whether to switch. Default true.
	 * @param string $locale Language of the page.
	 */
	if ( $locale && determine_locale() !== $locale && apply_filters( 'lang_switch_locale', true, $locale ) ) {
		switch_to_locale( $locale );
	}
}
add_action( 'wp', 'lang_switch_to_page_locale' );

/**
 * Prints `<link rel="alternate" hreflang>` for the languages of the post being viewed.
 */
function lang_print_hreflang_links() {
	$post = lang_get_queried_translatable_post();

	if ( ! $post || 'publish' !== $post->post_status ) {
		return;
	}

	$links = array();

	foreach ( array_keys( lang_get_post_translations( $post ) ) as $locale ) {
		$links[ $locale ] = lang_get_post_permalink( $post, $locale );
	}

	if ( count( $links ) < 2 ) {
		return;
	}

	foreach ( $links as $locale => $url ) {
		printf( '<link rel="alternate" hreflang="%s" href="%s" />' . "\n", esc_attr( lang_locale_to_tag( $locale ) ), esc_url( $url ) );
	}

	$default = lang_get_default_language();

	if ( isset( $links[ $default ] ) ) {
		printf( '<link rel="alternate" hreflang="x-default" href="%s" />' . "\n", esc_url( $links[ $default ] ) );
	}
}
add_action( 'wp_head', 'lang_print_hreflang_links' );

/**
 * Sets the `lang` attribute of `<html>` to the language of the page.
 *
 * Needed even when the locale switch fails, for example when the language pack is not installed.
 *
 * @param string $output Attributes for the `<html>` tag.
 * @return string
 */
function lang_filter_language_attributes( $output ) {
	if ( ! lang_has_language_context() ) {
		return $output;
	}

	return preg_replace( '/\blang="[^"]*"/', 'lang="' . esc_attr( lang_locale_to_tag( lang_get_page_language() ) ) . '"', $output );
}
add_filter( 'language_attributes', 'lang_filter_language_attributes' );
