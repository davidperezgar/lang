<?php
/**
 * Optional redirect from the home page to the visitor's browser language.
 *
 * Off by default. When on, a visitor who arrives at the home page without a
 * language in the URL, from another site or a typed address, is sent with a
 * 302 to the home page of the first site language that matches the
 * browser's `Accept-Language`. Navigation inside the site is never
 * redirected, so choosing a language in the switcher sticks without a
 * cookie. Search engines send no `Accept-Language`, so they see the page as
 * it is.
 *
 * @package Lang
 */

defined( 'ABSPATH' ) || exit;

/**
 * Whether the browser language redirect is on.
 *
 * @since n.e.x.t
 *
 * @return bool
 */
function lang_browser_redirect_enabled() {
	/**
	 * Filters whether the home page redirects to the browser language.
	 *
	 * @since n.e.x.t
	 *
	 * @param bool $enabled Whether the redirect is on. Default the `lang_browser_redirect` option.
	 */
	return (bool) apply_filters( 'lang_browser_redirect', (bool) get_option( 'lang_browser_redirect', false ) );
}

/**
 * Parses an `Accept-Language` header.
 *
 * @since n.e.x.t
 *
 * @param string $header Header value, such as `es-ES,es;q=0.9,en;q=0.8`.
 * @return string[] Lowercase language tags, by preference. Tags with q=0 and `*` are left out.
 */
function lang_parse_accept_language( $header ) {
	$tags = array();

	foreach ( explode( ',', (string) $header ) as $order => $part ) {
		$pieces = explode( ';', trim( $part ) );
		$tag    = strtolower( trim( $pieces[0] ) );
		$q      = 1.0;

		if ( ! preg_match( '/^[a-z]{1,8}(-[a-z0-9]{1,8})*$/', $tag ) ) {
			continue;
		}

		foreach ( array_slice( $pieces, 1 ) as $param ) {
			if ( preg_match( '/^\s*q\s*=\s*([01](\.\d{0,3})?)\s*$/i', $param, $matches ) ) {
				$q = (float) $matches[1];
			}
		}

		if ( $q > 0 ) {
			$tags[] = array( $tag, $q, $order );
		}
	}

	usort(
		$tags,
		static function ( $a, $b ) {
			return $a[1] === $b[1] ? $a[2] <=> $b[2] : $b[1] <=> $a[1];
		}
	);

	return array_values( array_unique( array_column( $tags, 0 ) ) );
}

/**
 * Returns the site language that best matches an `Accept-Language` header.
 *
 * Each preferred tag is matched exactly first (`es-mx` → es_MX), then by its
 * primary language (`es-mx` → the first site language in Spanish).
 *
 * @since n.e.x.t
 *
 * @param string $header Header value.
 * @return string Locale, or an empty string when no site language matches.
 */
function lang_match_browser_language( $header ) {
	$languages = array();

	foreach ( lang_get_languages() as $locale ) {
		$languages[ $locale ] = strtolower( lang_locale_to_tag( $locale ) );
	}

	foreach ( lang_parse_accept_language( $header ) as $tag ) {
		$locale = array_search( $tag, $languages, true );

		if ( is_string( $locale ) ) {
			return $locale;
		}

		$primary = strtok( $tag, '-' );

		foreach ( $languages as $locale => $language ) {
			if ( strtok( $language, '-' ) === $primary ) {
				return $locale;
			}
		}
	}

	return '';
}

/**
 * Whether the request is for the home page without a language in the URL.
 *
 * @since n.e.x.t
 *
 * @return bool
 */
function lang_is_bare_home_request() {
	if ( ! isset( $_SERVER['REQUEST_URI'] ) || '' !== lang_get_url_language() ) {
		return false;
	}

	$uri = esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) );

	return '' === (string) wp_parse_url( $uri, PHP_URL_QUERY )
		&& trailingslashit( (string) wp_parse_url( $uri, PHP_URL_PATH ) ) === lang_get_home_path();
}

/**
 * Whether the request comes from a page of this site.
 *
 * @since n.e.x.t
 *
 * @return bool
 */
function lang_is_internal_referer() {
	if ( empty( $_SERVER['HTTP_REFERER'] ) ) {
		return false;
	}

	$referer = wp_parse_url( esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) );

	if ( empty( $referer['host'] ) ) {
		return false;
	}

	$host  = lang_sanitize_domain( $referer['host'] . ( isset( $referer['port'] ) ? ':' . $referer['port'] : '' ) );
	$hosts = array_merge( array( lang_get_home_host() ), array_values( lang_get_language_domains() ) );

	return in_array( $host, $hosts, true );
}

/**
 * Returns where to send a visitor arriving at the home page.
 *
 * @since n.e.x.t
 *
 * @return string|null URL, or null when the visitor stays.
 */
function lang_get_browser_redirect_url() {
	if ( ! lang_browser_redirect_enabled() || ! lang_is_bare_home_request() || lang_is_internal_referer() ) {
		return null;
	}

	$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
	$header = isset( $_SERVER['HTTP_ACCEPT_LANGUAGE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_ACCEPT_LANGUAGE'] ) ) : '';

	if ( ! in_array( $method, array( 'GET', 'HEAD' ), true ) || '' === $header ) {
		return null;
	}

	$locale = lang_match_browser_language( $header );

	if ( '' === $locale || lang_get_current_language() === $locale ) {
		return null;
	}

	$url = lang_get_home_url_for_language( $locale );

	/**
	 * Filters where a visitor arriving at the home page is sent.
	 *
	 * @since n.e.x.t
	 *
	 * @param string|null $url    URL, or null to stay.
	 * @param string      $locale Language matched from the browser.
	 */
	$url = apply_filters( 'lang_browser_redirect_url', $url, $locale );

	return is_string( $url ) && '' !== $url ? $url : null;
}

/**
 * Sends visitors arriving at the home page to their browser language.
 *
 * @since n.e.x.t
 */
function lang_browser_redirect() {
	if ( ! lang_browser_redirect_enabled() || ! lang_is_bare_home_request() ) {
		return;
	}

	// The response depends on the browser language.
	if ( ! headers_sent() ) {
		header( 'Vary: Accept-Language', false );
	}

	$url = lang_get_browser_redirect_url();

	if ( ! $url ) {
		return;
	}

	// Caches that ignore `Vary` would serve one visitor's redirect to everybody.
	if ( ! headers_sent() ) {
		nocache_headers();
		header( 'Cache-Control: private, no-store, max-age=0', true );
	}

	if ( wp_safe_redirect( $url, 302, 'Lang' ) ) {
		exit;
	}
}
add_action( 'template_redirect', 'lang_browser_redirect', 8 );
