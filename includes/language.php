<?php
/**
 * Language of the current request.
 *
 * @package Lang
 */

defined( 'ABSPATH' ) || exit;

/**
 * Stores or returns the languages set by lang_switch_language().
 *
 * @since n.e.x.t
 * @access private
 *
 * @param string[]|null $languages Stack to store, or null to read it.
 * @return string[]
 */
function lang_language_stack( $languages = null ) {
	static $stack = array();

	if ( null !== $languages ) {
		$stack = $languages;
	}

	return $stack;
}

/**
 * Shows content in a language until lang_restore_language() is called.
 *
 * Works anywhere, also in the admin, REST, cron and WP-CLI. It changes the
 * language of the content, not the locale of the interface.
 *
 * @since n.e.x.t
 *
 * @param string $locale One of the site languages.
 * @return bool Whether the language was switched. Only then call lang_restore_language().
 */
function lang_switch_language( $locale ) {
	if ( ! lang_is_site_language( $locale ) ) {
		return false;
	}

	lang_language_stack( array_merge( lang_language_stack(), array( $locale ) ) );

	return true;
}

/**
 * Goes back to the language before the last lang_switch_language().
 *
 * @since n.e.x.t
 */
function lang_restore_language() {
	lang_language_stack( array_slice( lang_language_stack(), 0, -1 ) );
}

/**
 * Whether content is being shown in a language.
 *
 * True on the front end and after lang_switch_language(). Elsewhere (admin,
 * REST, cron, WP-CLI) posts are handled in their source language.
 *
 * @since n.e.x.t
 *
 * @return bool
 */
function lang_has_language_context() {
	if ( lang_language_stack() ) {
		return true;
	}

	return ! is_admin() && ! wp_is_serving_rest_request() && ! wp_doing_cron() && ! ( defined( 'WP_CLI' ) && WP_CLI );
}

/**
 * Converts a language in a URL to a site language.
 *
 * @since n.e.x.t
 *
 * @param mixed $value Language tag (`es-ES`) or locale (`es_ES`), in any case.
 * @return string Locale, or an empty string when it is not a site language.
 */
function lang_get_language_from_tag( $value ) {
	if ( ! is_string( $value ) ) {
		return '';
	}

	foreach ( lang_get_languages() as $locale ) {
		if ( 0 === strcasecmp( lang_locale_to_tag( $locale ), str_replace( '_', '-', $value ) ) ) {
			return $locale;
		}
	}

	return '';
}

/**
 * Returns the language of the current request.
 *
 * The language set by lang_switch_language(), else the `lang` parameter of a
 * front-end URL, else the default language.
 *
 * @since n.e.x.t
 *
 * @return string Locale.
 */
function lang_get_current_language() {
	$stack = lang_language_stack();

	if ( $stack ) {
		return end( $stack );
	}

	$locale = '';

	if ( lang_has_language_context() ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only query parameter.
		$locale = isset( $_GET['lang'] ) ? lang_get_language_from_tag( sanitize_text_field( wp_unslash( $_GET['lang'] ) ) ) : '';
	}

	/**
	 * Filters the language of the current request.
	 *
	 * @since n.e.x.t
	 *
	 * @param string $locale Locale.
	 */
	return (string) apply_filters( 'lang_current_language', $locale ? $locale : lang_get_default_language() );
}

/**
 * Returns the language a post is shown in.
 *
 * The current language when the post has it and the visitor can see it, else
 * its source language.
 *
 * @since n.e.x.t
 *
 * @param int|WP_Post $post Post ID or object.
 * @return string|null Locale, or null if the post does not exist.
 */
function lang_get_displayed_post_language( $post ) {
	$source = lang_get_post_language( $post );

	if ( null === $source || ! lang_has_language_context() ) {
		return $source;
	}

	$current = lang_get_current_language();

	return $current !== $source && lang_get_post_translation( $post, $current ) && lang_is_translation_visible( $post, $current ) ? $current : $source;
}
