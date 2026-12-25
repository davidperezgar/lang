<?php
/**
 * WP-CLI: `wp lang language`.
 *
 * @package Lang
 */

defined( 'ABSPATH' ) || exit;

/**
 * Lists, adds and removes the languages of the content.
 *
 * They are locales, such as `es_ES`, and do not depend on the language of the
 * site (`wp option get WPLANG`). Install language packs with `wp language core install <locale>`.
 *
 * ## EXAMPLES
 *
 *     $ wp lang language add es_ES ca
 *     Success: Added 2 languages.
 *
 *     $ wp lang language list
 *     +--------+--------------------------+---------+-------+
 *     | locale | name                     | default | posts |
 *     +--------+--------------------------+---------+-------+
 *     | en_US  | English (United States)  | yes     | 12    |
 *     | es_ES  | Español                  | no      | 4     |
 *     | ca     | Català                   | no      | 0     |
 *     +--------+--------------------------+---------+-------+
 */
class Lang_CLI_Language_Command {

	/**
	 * Lists the content languages, the default first.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - csv
	 *   - json
	 *   - yaml
	 *   - ids
	 * ---
	 *
	 * ## AVAILABLE FIELDS
	 *
	 * * locale
	 * * name
	 * * default
	 * * posts: Posts that exist in that language, in any status but trash and auto-draft.
	 *
	 * @subcommand list
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function list_( $args, $assoc_args ) {
		$default = lang_get_default_language();
		$counts  = array();

		foreach ( lang_get_translatable_post_types() as $post_type ) {
			foreach ( lang_count_posts( $post_type ) as $locale => $statuses ) {
				unset( $statuses['trash'], $statuses['auto-draft'] );

				$counts[ $locale ] = ( isset( $counts[ $locale ] ) ? $counts[ $locale ] : 0 ) + array_sum( $statuses );
			}
		}

		$items = array();

		foreach ( lang_get_languages() as $locale ) {
			$items[] = array(
				'locale'  => $locale,
				'name'    => lang_get_language_name( $locale ),
				'default' => $locale === $default ? 'yes' : 'no',
				'posts'   => isset( $counts[ $locale ] ) ? $counts[ $locale ] : 0,
			);
		}

		if ( 'ids' === $assoc_args['format'] ) {
			WP_CLI::line( implode( ' ', wp_list_pluck( $items, 'locale' ) ) );
			return;
		}

		WP_CLI\Utils\format_items( $assoc_args['format'], $items, array( 'locale', 'name', 'default', 'posts' ) );
	}

	/**
	 * Adds content languages.
	 *
	 * ## OPTIONS
	 *
	 * <locale>...
	 * : WordPress locales, such as `es_ES` or `de_DE_formal`.
	 *
	 * @param array $args Positional arguments.
	 */
	public function add( $args ) {
		$languages = (array) get_option( 'lang_languages', array() );
		$added     = 0;

		foreach ( $args as $locale ) {
			if ( ! lang_is_valid_locale( $locale ) ) {
				WP_CLI::error( sprintf( '"%s" is not a WordPress locale.', $locale ) );
			}

			if ( lang_is_site_language( $locale ) ) {
				WP_CLI::warning( sprintf( '%s is already a content language.', $locale ) );
				continue;
			}

			$languages[] = $locale;
			++$added;

			if ( 'en_US' !== $locale && ! in_array( $locale, get_available_languages(), true ) ) {
				WP_CLI::warning( sprintf( 'The language pack for %1$s is not installed. Run `wp language core install %1$s`.', $locale ) );
			}
		}

		update_option( 'lang_languages', array_values( array_unique( $languages ) ) );

		WP_CLI::success( sprintf( 'Added %d %s.', $added, 1 === $added ? 'language' : 'languages' ) );
	}

	/**
	 * Removes content languages. The translations stay, and are shown again if the language is added.
	 *
	 * The default language cannot be removed: set other one first.
	 *
	 * ## OPTIONS
	 *
	 * <locale>...
	 * : Locales to remove.
	 *
	 * @param array $args Positional arguments.
	 */
	public function remove( $args ) {
		if ( in_array( lang_get_default_language(), $args, true ) ) {
			WP_CLI::error( sprintf( '%s is the default language. Set other one with `wp lang language set-default`.', lang_get_default_language() ) );
		}

		$languages = (array) get_option( 'lang_languages', array() );
		$remaining = array_values( array_diff( $languages, $args ) );
		$removed   = count( $languages ) - count( $remaining );

		update_option( 'lang_languages', $remaining );

		WP_CLI::success( sprintf( 'Removed %d %s.', $removed, 1 === $removed ? 'language' : 'languages' ) );
	}

	/**
	 * Sets the default language of the content. The previous one is kept as a language.
	 *
	 * Existing posts keep their original language.
	 *
	 * ## OPTIONS
	 *
	 * <locale>
	 * : Language to set, one of the content languages.
	 *
	 * @subcommand set-default
	 *
	 * @param array $args Positional arguments.
	 */
	public function set_default( $args ) {
		if ( ! lang_is_site_language( $args[0] ) ) {
			WP_CLI::error( sprintf( '%s is not a language of the site. Add it first.', $args[0] ) );
		}

		update_option( 'lang_default_language', $args[0] );

		WP_CLI::success( sprintf( 'The default language is %s.', $args[0] ) );
	}
}
