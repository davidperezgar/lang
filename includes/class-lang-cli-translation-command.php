<?php
/**
 * WP-CLI: `wp lang translation`.
 *
 * @package Lang
 */

defined( 'ABSPATH' ) || exit;

/**
 * Lists, creates, links and unlinks translations of posts.
 *
 * ## EXAMPLES
 *
 *     $ wp lang translation create 12 es_ES --porcelain
 *     31
 *
 *     $ wp lang translation link en_US=12 es_ES=31 ca=40
 *     Success: Linked 3 posts as translations.
 */
class Lang_CLI_Translation_Command {

	/**
	 * Lists a post and its translations.
	 *
	 * ## OPTIONS
	 *
	 * <post>
	 * : Post ID.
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
	 * * ID
	 * * post_status
	 * * post_title
	 *
	 * @subcommand list
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function list_( $args, $assoc_args ) {
		$post = $this->get_post( $args[0] );
		$ids  = lang_get_post_translations( $post );

		if ( 'ids' === $assoc_args['format'] ) {
			WP_CLI::line( implode( ' ', $ids ) );
			return;
		}

		$items = array();

		foreach ( $ids as $locale => $id ) {
			$translation = get_post( $id );
			$items[]     = array(
				'locale'      => $locale,
				'ID'          => $id,
				'post_status' => $translation->post_status,
				'post_title'  => $translation->post_title,
			);
		}

		WP_CLI\Utils\format_items( $assoc_args['format'], $items, array( 'locale', 'ID', 'post_status', 'post_title' ) );
	}

	/**
	 * Creates a draft translation of a post, linked to it.
	 *
	 * The draft starts as a copy of the source, still untranslated.
	 *
	 * ## OPTIONS
	 *
	 * <post>
	 * : ID of the post to translate.
	 *
	 * <locale>
	 * : Language of the translation, one of the site languages.
	 *
	 * [--porcelain]
	 * : Output just the new post ID.
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function create( $args, $assoc_args ) {
		$post    = $this->get_post( $args[0] );
		$post_id = lang_create_translation( $post, $args[1] );

		if ( is_wp_error( $post_id ) ) {
			WP_CLI::error( $post_id->get_error_message() );
		}

		if ( WP_CLI\Utils\get_flag_value( $assoc_args, 'porcelain' ) ) {
			WP_CLI::line( (string) $post_id );
			return;
		}

		WP_CLI::success( sprintf( 'Created post %1$d, the %2$s translation of post %3$d.', $post_id, $args[1], $post->ID ) );
	}

	/**
	 * Links posts as translations of each other and sets their languages.
	 *
	 * Posts of the same group that are left out are unlinked. A post that
	 * belonged to another group leaves it.
	 *
	 * ## OPTIONS
	 *
	 * <translation>...
	 * : A site language and a post ID, as `locale=post`, such as `es_ES=31`. One per language.
	 *
	 * @param array $args Positional arguments.
	 */
	public function link( $args ) {
		$translations = array();

		foreach ( $args as $arg ) {
			$parts = explode( '=', $arg, 2 );

			if ( 2 !== count( $parts ) || ! ctype_digit( $parts[1] ) ) {
				WP_CLI::error( sprintf( '"%s" is not in the form locale=post.', $arg ) );
			}

			if ( isset( $translations[ $parts[0] ] ) ) {
				WP_CLI::error( sprintf( '%s is given twice.', $parts[0] ) );
			}

			$translations[ $parts[0] ] = (int) $parts[1];
		}

		$result = lang_set_post_translations( $translations );

		if ( is_wp_error( $result ) ) {
			WP_CLI::error( $result->get_error_message() );
		}

		WP_CLI::success( sprintf( 'Linked %d posts as translations.', count( $translations ) ) );
	}

	/**
	 * Unlinks posts from their translations. Each post keeps its language.
	 *
	 * ## OPTIONS
	 *
	 * <post>...
	 * : Post IDs.
	 *
	 * @param array $args Positional arguments.
	 */
	public function unlink( $args ) {
		foreach ( $args as $id ) {
			$result = lang_unlink_post_translation( $this->get_post( $id ) );

			if ( is_wp_error( $result ) ) {
				WP_CLI::error( $result->get_error_message() );
			}
		}

		WP_CLI::success( sprintf( 'Unlinked %d %s.', count( $args ), 1 === count( $args ) ? 'post' : 'posts' ) );
	}

	/**
	 * Returns a post by ID or stops with an error.
	 *
	 * @param string $id Post ID.
	 * @return WP_Post
	 */
	private function get_post( $id ) {
		$post = get_post( (int) $id );

		if ( ! $post ) {
			WP_CLI::error( sprintf( 'Could not find the post with ID %s.', $id ) );
		}

		return $post;
	}
}
