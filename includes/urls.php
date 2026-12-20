<?php
/**
 * Language in URLs.
 *
 * With the `directory` strategy (the default), content in an additional
 * language lives under a prefix: `/es/hola-mundo/`, `/es/category/noticias/`,
 * `/es/`. The default language keeps its URLs without a prefix, so activating
 * the plugin changes no existing URL.
 *
 * Routing needs no rewrite rules. When a request starts with a language
 * prefix, home_url() includes that prefix, and WP::parse_request() strips the
 * home path before matching the rewrite rules, so every existing rule works
 * under every prefix. Permalinks of posts get the prefix of the post's own
 * language, whatever the language of the current page.
 *
 * The `lang_url_prefix_default` option gives the default language a prefix
 * too (`/en/hello-world/`). Old URLs without a prefix keep working, and
 * redirect_canonical() sends singular views to the prefixed permalink.
 *
 * The directory needs pretty permalinks: with Plain or `index.php`
 * permalinks the strategy is `none`. The setting is in Settings → Permalinks.
 *
 * With the `none` strategy URLs have no language, and the current language
 * comes from the `lang` query var (`?lang=es_ES`).
 *
 * @package Lang
 */

defined( 'ABSPATH' ) || exit;

/**
 * Returns the URL strategy.
 *
 * @since n.e.x.t
 *
 * @return string `directory` or `none`.
 */
function lang_get_url_strategy() {
	$strategy = get_option( 'lang_url_strategy', 'directory' );

	/**
	 * Filters the URL strategy.
	 *
	 * @since n.e.x.t
	 *
	 * @param string $strategy `directory` or `none`.
	 */
	$strategy = (string) apply_filters( 'lang_url_strategy', $strategy );

	if ( ! in_array( $strategy, lang_get_url_strategies(), true ) ) {
		$strategy = 'directory';
	}

	// A prefix needs the web server to send every path to WordPress.
	if ( 'directory' === $strategy && ! lang_permalinks_support_directory() ) {
		$strategy = 'none';
	}

	return $strategy;
}

/**
 * Whether the permalink structure supports a language directory: any
 * structure other than Plain, and not under `index.php`.
 *
 * @since n.e.x.t
 *
 * @return bool
 */
function lang_permalinks_support_directory() {
	$structure = (string) get_option( 'permalink_structure' );

	return '' !== $structure && 0 !== strpos( $structure, '/index.php' );
}

/**
 * Returns the supported URL strategies.
 *
 * @since n.e.x.t
 *
 * @return string[]
 */
function lang_get_url_strategies() {
	return array( 'directory', 'none' );
}

/**
 * Whether the default language has a prefix in URLs too.
 *
 * @since n.e.x.t
 *
 * @return bool
 */
function lang_prefix_default_language() {
	/**
	 * Filters whether the default language has a prefix in URLs.
	 *
	 * @since n.e.x.t
	 *
	 * @param bool $prefix Whether to add a prefix. Default false.
	 */
	return 'directory' === lang_get_url_strategy() && (bool) apply_filters( 'lang_url_prefix_default', (bool) get_option( 'lang_url_prefix_default', false ) );
}

/**
 * Whether URLs in a language have a prefix.
 *
 * @since n.e.x.t
 *
 * @param string $locale Locale.
 * @return bool
 */
function lang_language_has_prefix( $locale ) {
	return 'directory' === lang_get_url_strategy()
		&& lang_is_site_language( $locale )
		&& ( lang_get_default_language() !== $locale || lang_prefix_default_language() );
}

/**
 * Returns the URL slug of a language: the language code (`es` for `es_ES`),
 * or the lowercase language tag (`pt-br`) when two site languages share the
 * code.
 *
 * @since n.e.x.t
 *
 * @param string $locale Locale.
 * @return string
 */
function lang_get_language_slug( $locale ) {
	$code = strtok( $locale, '_' );
	$same = 0;

	foreach ( lang_get_languages() as $language ) {
		if ( strtok( $language, '_' ) === $code ) {
			++$same;
		}
	}

	$slug = $same > 1 ? strtolower( lang_locale_to_tag( $locale ) ) : $code;

	/**
	 * Filters the URL slug of a language.
	 *
	 * @since n.e.x.t
	 *
	 * @param string $slug   Slug.
	 * @param string $locale Locale.
	 */
	return (string) apply_filters( 'lang_language_slug', $slug, $locale );
}

/**
 * Returns the URL slugs of the languages that have a prefix.
 *
 * @since n.e.x.t
 *
 * @return array<string, string> Locales keyed by slug.
 */
function lang_get_language_slugs() {
	$slugs = array();

	foreach ( lang_get_languages() as $locale ) {
		if ( lang_language_has_prefix( $locale ) ) {
			$slugs[ lang_get_language_slug( $locale ) ] = $locale;
		}
	}

	return $slugs;
}

/**
 * Returns the path of the home URL, as stored, with a trailing slash.
 *
 * @since n.e.x.t
 *
 * @return string
 */
function lang_get_home_path() {
	$path = wp_parse_url( get_option( 'home' ), PHP_URL_PATH );

	return trailingslashit( is_string( $path ) ? $path : '' );
}

/**
 * Splits the language prefix off a path relative to the home path.
 *
 * @since n.e.x.t
 *
 * @param string $path Path, without the home path and without a leading slash.
 * @return array{0: string, 1: string} Locale (empty when the path has no prefix) and the rest of the path.
 */
function lang_split_language_prefix( $path ) {
	$slugs = lang_get_language_slugs();

	if ( preg_match( '#^([^/?]+)(/.*|\?.*)?$#', $path, $matches ) && isset( $slugs[ $matches[1] ] ) ) {
		return array( $slugs[ $matches[1] ], isset( $matches[2] ) ? ltrim( $matches[2], '/' ) : '' );
	}

	return array( '', $path );
}

/**
 * Returns the language in the URL of the current request.
 *
 * @since n.e.x.t
 *
 * @return string Locale, or an empty string when the URL has no language prefix.
 */
function lang_get_url_language() {
	if ( 'directory' !== lang_get_url_strategy() || ! isset( $_SERVER['REQUEST_URI'] ) ) {
		return '';
	}

	$uri  = (string) wp_parse_url( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH );
	$home = lang_get_home_path();

	if ( 0 !== strpos( trailingslashit( $uri ), $home ) ) {
		return '';
	}

	list( $locale ) = lang_split_language_prefix( (string) substr( $uri, strlen( $home ) ) );

	return $locale;
}

/**
 * Converts a URL of the site to the URL of the same path in another language.
 *
 * Removes any language prefix and adds the prefix of the language. URLs
 * outside the site are returned unchanged.
 *
 * @since n.e.x.t
 *
 * @param string $url    URL.
 * @param string $locale Locale.
 * @return string
 */
function lang_get_url_for_language( $url, $locale ) {
	if ( 'directory' !== lang_get_url_strategy() ) {
		return $url;
	}

	$home = untrailingslashit( set_url_scheme( get_option( 'home' ), wp_parse_url( $url, PHP_URL_SCHEME ) ) );

	if ( 0 !== strpos( $url, $home ) ) {
		return $url;
	}

	$rest = (string) substr( $url, strlen( $home ) );

	if ( '' !== $rest && '/' !== $rest[0] && '?' !== $rest[0] && '#' !== $rest[0] ) {
		// Another site whose URL starts with this one: `example.com/blog2`.
		return $url;
	}

	list( , $path ) = lang_split_language_prefix( ltrim( $rest, '/' ) );

	$prefix = lang_language_has_prefix( $locale ) ? '/' . lang_get_language_slug( $locale ) : '';

	if ( '' === $path ) {
		// The home page of a language ends with a slash, like the site home.
		return $home . ( $prefix ? $prefix . '/' : ( '' === $rest ? '' : '/' ) );
	}

	$separator = '?' === $path[0] || '#' === $path[0] ? ( $prefix ? $prefix . '/' : '/' ) : $prefix . '/';

	return $home . $separator . $path;
}

/**
 * Adds the language prefix of the current request to home_url() on the front end.
 *
 * WP::parse_request() strips the home path from the request, so this is what
 * routes `/es/…` to the same rewrite rules as `/…`.
 *
 * @since n.e.x.t
 *
 * @param string $url  Home URL.
 * @param string $path Path relative to the home URL.
 * @return string
 */
function lang_filter_home_url( $url, $path ) {
	if ( is_admin() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
		return $url;
	}

	$locale = lang_get_url_language();

	if ( '' === $locale && lang_prefix_default_language() ) {
		$locale = lang_get_default_language();
	}

	if ( '' === $locale ) {
		return $url;
	}

	// The REST API and feeds of the whole site keep their URLs.
	if ( 0 === strpos( ltrim( (string) $path, '/' ), rest_get_url_prefix() ) ) {
		return $url;
	}

	return lang_get_url_for_language( $url, $locale );
}
add_filter( 'home_url', 'lang_filter_home_url', 10, 2 );

/**
 * Gives permalinks of translatable posts the prefix of their language.
 *
 * @since n.e.x.t
 *
 * @param string      $url  Permalink.
 * @param int|WP_Post $post Post ID or object.
 * @return string
 */
function lang_filter_post_link( $url, $post ) {
	$post = get_post( $post );

	if ( ! $post || ! lang_is_translatable_post_type( $post->post_type ) ) {
		return $url;
	}

	return lang_get_url_for_language( $url, lang_get_post_language( $post ) );
}
add_filter( 'post_link', 'lang_filter_post_link', 10, 2 );
add_filter( 'page_link', 'lang_filter_post_link', 10, 2 );
add_filter( 'post_type_link', 'lang_filter_post_link', 10, 2 );

/**
 * Loads the translations of the language in the URL on the front end.
 *
 * Runs before WordPress loads its translations, so core, theme and plugin
 * strings match the content.
 *
 * @since n.e.x.t
 *
 * @param string $locale Locale.
 * @return string
 */
function lang_filter_locale( $locale ) {
	if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		return $locale;
	}

	$url_language = lang_get_url_language();

	return '' !== $url_language ? $url_language : $locale;
}
add_filter( 'locale', 'lang_filter_locale' );

/**
 * Returns where to redirect a singular view requested with the prefix of
 * another language: `/es/hello/` for a post in English goes to `/hello/`.
 *
 * @since n.e.x.t
 *
 * @return string|null URL, or null when the request is in the post's language.
 */
function lang_get_language_redirect_url() {
	if ( 'directory' !== lang_get_url_strategy() || ! is_singular() || is_preview() ) {
		return null;
	}

	$post = get_queried_object();

	if ( ! $post instanceof WP_Post || ! lang_is_translatable_post_type( $post->post_type ) ) {
		return null;
	}

	$language  = lang_get_post_language( $post );
	$requested = lang_get_url_language();

	if ( '' === $requested && ! lang_language_has_prefix( $language ) ) {
		return null;
	}

	if ( $requested === $language ) {
		return null;
	}

	return get_permalink( $post );
}

/**
 * Redirects singular views to the prefix of the post's language.
 *
 * @since n.e.x.t
 */
function lang_redirect_to_post_language() {
	$url = lang_get_language_redirect_url();

	if ( $url && wp_safe_redirect( $url, 301, 'Lang' ) ) {
		exit;
	}
}
add_action( 'template_redirect', 'lang_redirect_to_post_language', 9 );
