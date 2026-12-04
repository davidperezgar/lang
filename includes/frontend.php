<?php
/**
 * Front end: language of the page and links to its translations.
 *
 * @package Lang
 */

defined( 'ABSPATH' ) || exit;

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
 * Renders singular posts with the locale of the post, so theme and plugin
 * strings match the content.
 */
function lang_switch_to_post_locale() {
	$post = lang_get_queried_translatable_post();

	if ( ! $post ) {
		return;
	}

	$locale = lang_get_post_language( $post );

	/**
	 * Filters whether to switch the locale to the language of the post being viewed.
	 *
	 * @param bool    $switch Whether to switch. Default true.
	 * @param WP_Post $post   Post being viewed.
	 * @param string  $locale Language of the post.
	 */
	if ( $locale && $locale !== determine_locale() && apply_filters( 'lang_switch_locale_on_singular', true, $post, $locale ) ) {
		switch_to_locale( $locale );
	}
}
add_action( 'wp', 'lang_switch_to_post_locale' );

/**
 * Prints `<link rel="alternate" hreflang>` for the published translations of the post being viewed.
 */
function lang_print_hreflang_links() {
	$post = lang_get_queried_translatable_post();

	if ( ! $post ) {
		return;
	}

	$links = array();

	foreach ( lang_get_post_translations( $post ) as $locale => $post_id ) {
		if ( 'publish' === get_post_status( $post_id ) ) {
			$links[ $locale ] = get_permalink( $post_id );
		}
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
 * Sets the `lang` attribute of `<html>` to the language of the post being viewed.
 *
 * Needed even when the locale switch fails, for example when the language pack is not installed.
 *
 * @param string $output Attributes for the `<html>` tag.
 * @return string
 */
function lang_filter_language_attributes( $output ) {
	$post = lang_get_queried_translatable_post();

	if ( ! $post ) {
		return $output;
	}

	$tag = lang_locale_to_tag( lang_get_post_language( $post ) );

	return preg_replace( '/\blang="[^"]*"/', 'lang="' . esc_attr( $tag ) . '"', $output );
}
add_filter( 'language_attributes', 'lang_filter_language_attributes' );
