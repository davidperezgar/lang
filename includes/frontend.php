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
		lang_switch_to_term_locale();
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
	if ( $locale && determine_locale() !== $locale && apply_filters( 'lang_switch_locale_on_singular', true, $post, $locale ) ) {
		switch_to_locale( $locale );
	}
}
add_action( 'wp', 'lang_switch_to_post_locale' );

/**
 * Renders term archives with the locale of the term.
 *
 * @since n.e.x.t
 */
function lang_switch_to_term_locale() {
	$term = lang_get_queried_translatable_term();

	if ( ! $term ) {
		return;
	}

	$locale = lang_get_term_language( $term );

	/**
	 * Filters whether to switch the locale to the language of the term archive being viewed.
	 *
	 * @since n.e.x.t
	 *
	 * @param bool    $switch Whether to switch. Default true.
	 * @param WP_Term $term   Term being viewed.
	 * @param string  $locale Language of the term.
	 */
	if ( $locale && determine_locale() !== $locale && apply_filters( 'lang_switch_locale_on_term_archive', true, $term, $locale ) ) {
		switch_to_locale( $locale );
	}
}

/**
 * Returns the URL of the current request.
 *
 * @since n.e.x.t
 *
 * @return string
 */
function lang_get_current_url() {
	$host = isset( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : (string) wp_parse_url( home_url(), PHP_URL_HOST );
	$uri  = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';

	return set_url_scheme( 'http://' . $host . $uri );
}

/**
 * Returns the URL of the current page in another language, for pages that
 * are not a single post: home, archives.
 *
 * @since n.e.x.t
 *
 * @param string $locale Locale.
 * @return string
 */
function lang_get_current_url_for_language( $locale ) {
	$url = lang_get_current_url();

	if ( 'none' !== lang_get_url_strategy() ) {
		return lang_get_url_for_language( $url, $locale );
	}

	$url = remove_query_arg( 'lang', $url );

	return lang_get_default_language() === $locale ? $url : add_query_arg( 'lang', $locale, $url );
}

/**
 * Returns the archive links of a term and its translations.
 *
 * @since n.e.x.t
 *
 * @param WP_Term $term Term.
 * @return array<string, string> URLs keyed by locale.
 */
function lang_get_term_alternate_urls( $term ) {
	$links = array();

	foreach ( lang_get_term_translations( $term ) as $locale => $term_id ) {
		$link = get_term_link( $term_id, $term->taxonomy );

		if ( is_string( $link ) ) {
			$links[ $locale ] = $link;
		}
	}

	return $links;
}

/**
 * Returns the permalinks of the published language versions of a post,
 * including the post itself. Empty if the post is not published.
 *
 * @since n.e.x.t
 *
 * @param WP_Post $post Post.
 * @return array<string, string> URLs keyed by locale.
 */
function lang_get_post_alternate_urls( $post ) {
	$links = array();

	if ( 'publish' !== $post->post_status ) {
		return $links;
	}

	foreach ( lang_get_post_translations( $post ) as $locale => $post_id ) {
		if ( 'publish' === get_post_status( $post_id ) ) {
			$links[ $locale ] = get_permalink( $post_id );
		}
	}

	return $links;
}

/**
 * Returns the alternate URLs of the current page, keyed by locale.
 *
 * Singular views list the published translations of the post. The home page
 * and archives list the same page in every language. Search results, 404s
 * and previews have none.
 *
 * @since n.e.x.t
 *
 * @return array<string, string> URLs keyed by locale, in site language order.
 */
function lang_get_alternate_urls() {
	$links = array();

	if ( is_404() || is_search() || is_preview() || is_feed() ) {
		return $links;
	}

	if ( is_singular() ) {
		$post = lang_get_queried_translatable_post();

		if ( $post ) {
			$links = lang_get_post_alternate_urls( $post );
		}
	} elseif ( lang_get_queried_translatable_term() ) {
		$links = lang_get_term_alternate_urls( lang_get_queried_translatable_term() );
	} elseif ( is_home() || is_front_page() || is_archive() ) {
		foreach ( lang_get_languages() as $locale ) {
			$links[ $locale ] = lang_get_current_url_for_language( $locale );
		}
	}

	/**
	 * Filters the alternate URLs of the current page.
	 *
	 * @since n.e.x.t
	 *
	 * @param array<string, string> $links URLs keyed by locale.
	 */
	$links = (array) apply_filters( 'lang_alternate_urls', $links );

	return count( $links ) > 1 ? $links : array();
}

/**
 * Prints `<link rel="alternate" hreflang>` for every language version of the
 * current page, and `x-default` for the default language.
 */
function lang_print_hreflang_links() {
	$links = lang_get_alternate_urls();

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
 * Returns the language of the page being viewed: the language of the post on
 * singular views, else the current language.
 *
 * @since n.e.x.t
 *
 * @return string Locale.
 */
function lang_get_page_language() {
	$post = lang_get_queried_translatable_post();

	if ( $post ) {
		return lang_get_post_language( $post );
	}

	$term = lang_get_queried_translatable_term();

	return $term ? lang_get_term_language( $term ) : lang_get_current_language();
}

/**
 * Sets the `lang` attribute of `<html>` to the language of the page: the
 * language of the post on singular views, else the current language.
 *
 * Needed even when the locale switch fails, for example when the language pack is not installed.
 *
 * @param string $output Attributes for the `<html>` tag.
 * @return string
 */
function lang_filter_language_attributes( $output ) {
	if ( is_admin() ) {
		return $output;
	}

	$tag = lang_locale_to_tag( lang_get_page_language() );

	return preg_replace( '/\blang="[^"]*"/', 'lang="' . esc_attr( $tag ) . '"', $output );
}
add_filter( 'language_attributes', 'lang_filter_language_attributes' );
