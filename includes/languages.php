<?php
/**
 * Site languages.
 *
 * The site language (the `WPLANG` option, set in Settings → General) is the
 * default content language. Additional content languages are stored in the
 * `lang_languages` option as a list of WordPress locales.
 *
 * @package Lang
 */

defined( 'ABSPATH' ) || exit;

/**
 * Whether a string looks like a WordPress locale (`es_ES`, `ca`, `de_DE_formal`, `pt_PT_ao90`).
 *
 * @param mixed $locale Value to check.
 * @return bool
 */
function lang_is_valid_locale( $locale ) {
	return is_string( $locale ) && 1 === preg_match( '/^[a-z]{2,3}(?:_[A-Z]{2})?(?:_[a-z0-9]+)?$/', $locale );
}

/**
 * Returns the default content language: the site language.
 *
 * Posts without an explicit language are in this language. Reading the option
 * instead of get_locale() keeps the result independent of the current user's
 * admin language.
 *
 * @return string Locale.
 */
function lang_get_default_language() {
	$locale = get_option( 'WPLANG' );

	if ( ! lang_is_valid_locale( $locale ) ) {
		$locale = 'en_US';
	}

	/**
	 * Filters the default content language.
	 *
	 * @param string $locale Locale.
	 */
	return (string) apply_filters( 'lang_default_language', $locale );
}

/**
 * Returns the content languages of the site, the default language first.
 *
 * @return string[] Locales.
 */
function lang_get_languages() {
	$additional = get_option( 'lang_languages', array() );
	$languages  = array_merge( array( lang_get_default_language() ), is_array( $additional ) ? $additional : array() );
	$languages  = array_values( array_unique( array_filter( $languages, 'lang_is_valid_locale' ) ) );

	/**
	 * Filters the content languages of the site.
	 *
	 * @param string[] $languages Locales, the default language first.
	 */
	return (array) apply_filters( 'lang_languages', $languages );
}

/**
 * Whether a locale is one of the site's content languages.
 *
 * @param string $locale Locale.
 * @return bool
 */
function lang_is_site_language( $locale ) {
	return in_array( $locale, lang_get_languages(), true );
}

/**
 * Checks that a locale is one of the site languages.
 *
 * @since n.e.x.t
 *
 * @param string $locale Locale.
 * @return true|WP_Error
 */
function lang_check_locale( $locale ) {
	if ( lang_is_site_language( $locale ) ) {
		return true;
	}

	return new WP_Error(
		'lang_invalid_language',
		/* translators: %s: Locale. */
		sprintf( __( '%s is not one of the site languages.', 'lang' ), $locale ),
		array( 'status' => 400 )
	);
}

/**
 * Converts a WordPress locale to a BCP 47 language tag (`es_ES` → `es-ES`).
 *
 * Same conversion as get_bloginfo( 'language' ).
 *
 * @param string $locale Locale.
 * @return string
 */
function lang_locale_to_tag( $locale ) {
	return str_replace( '_', '-', $locale );
}

/**
 * Returns the human-readable name of a locale, in that language when known.
 *
 * @param string $locale Locale.
 * @return string
 */
function lang_get_language_name( $locale ) {
	if ( 'en_US' === $locale ) {
		return 'English (United States)';
	}

	static $translations = null;

	if ( null === $translations ) {
		// Cached for a few hours. When it has expired, fetch the list again
		// like Settings → General does.
		$translations = get_site_transient( 'available_translations' );

		if ( ! is_array( $translations ) && is_admin() ) {
			require_once ABSPATH . 'wp-admin/includes/translation-install.php';
			$translations = wp_get_available_translations();
		}

		$translations = is_array( $translations ) ? $translations : array();
	}

	if ( isset( $translations[ $locale ]['native_name'] ) ) {
		return $translations[ $locale ]['native_name'];
	}

	// Offline: the intl extension knows most language names.
	if ( class_exists( 'Locale' ) ) {
		$name = Locale::getDisplayName( $locale, $locale );

		if ( $name && $name !== $locale ) {
			return $name;
		}
	}

	return $locale;
}
