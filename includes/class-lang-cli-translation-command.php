<?php
/**
 * WP-CLI: `wp lang translation`.
 *
 * @package Lang
 */

defined( 'ABSPATH' ) || exit;

/**
 * Lists, reads, creates, updates and deletes the translations of posts.
 *
 * A post and its translations have the same ID. Languages are locales
 * (`es_ES`) or language tags (`es-ES`).
 *
 * ## EXAMPLES
 *
 *     $ wp lang translation create 12 es-ES --title="Hola" --status=draft
 *     Success: Created the es_ES translation of post 12.
 *
 *     $ wp lang translation get 12 es-ES --field=content > es.html
 *     $ wp lang translation update 12 es-ES es.html
 *     Success: Updated the es_ES translation of post 12.
 */
class Lang_CLI_Translation_Command {

	/**
	 * Lists the languages of a post.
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
	 * ---
	 *
	 * ## AVAILABLE FIELDS
	 *
	 * * locale
	 * * source
	 * * status
	 * * origin
	 * * reviewed
	 * * title
	 * * slug
	 * * url
	 *
	 * @subcommand list
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function list_( $args, $assoc_args ) {
		$post   = $this->get_post( $args[0] );
		$source = lang_get_post_language( $post );
		$items  = array();

		foreach ( lang_get_post_translations( $post ) as $locale => $translation ) {
			$items[] = array(
				'locale'   => $locale,
				'source'   => $locale === $source ? 'yes' : 'no',
				'status'   => lang_get_translation_status( $post, $locale ),
				'origin'   => lang_get_translation_origin( $post, $locale ),
				'reviewed' => lang_is_translation_reviewed( $post, $locale ) ? 'yes' : 'no',
				'title'    => $translation['title'],
				'slug'     => $translation['slug'],
				'url'      => lang_get_post_permalink( $post, $locale ),
			);
		}

		WP_CLI\Utils\format_items( $assoc_args['format'], $items, array( 'locale', 'source', 'status', 'origin', 'reviewed', 'title', 'slug', 'url' ) );
	}

	/**
	 * Shows a post in one of its languages.
	 *
	 * ## OPTIONS
	 *
	 * <post>
	 * : Post ID.
	 *
	 * <language>
	 * : Language to read.
	 *
	 * [--field=<field>]
	 * : Show only one field: `title`, `excerpt`, `slug`, `status` or `content`.
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - yaml
	 * ---
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function get( $args, $assoc_args ) {
		$post        = $this->get_post( $args[0] );
		$locale      = $this->get_language( $args[1] );
		$translation = lang_get_post_translation( $post, $locale );

		if ( ! $translation ) {
			WP_CLI::error( sprintf( 'Post %d has no translation in %s.', $post->ID, $locale ) );
		}

		$translation['status']  = lang_get_translation_status( $post, $locale );
		$translation['content'] = lang_get_post_content( $post, $locale );

		$formatter = new WP_CLI\Formatter( $assoc_args, array_keys( $translation ) );
		$formatter->display_item( $translation );
	}

	/**
	 * Creates a translation of a post.
	 *
	 * A field that is not given is copied from the source.
	 *
	 * ## OPTIONS
	 *
	 * <post>
	 * : Post ID.
	 *
	 * <language>
	 * : Language of the translation, one of the site languages.
	 *
	 * [<file>]
	 * : File with the translated content, or `-` for STDIN. Content with blocks needs the blocks of the source, in the same order.
	 *
	 * [--title=<title>]
	 * : Title.
	 *
	 * [--excerpt=<excerpt>]
	 * : Excerpt.
	 *
	 * [--slug=<slug>]
	 * : Slug. Made from the title by default.
	 *
	 * [--origin=<origin>]
	 * : Who wrote the text. The one of a machine is not reviewed, and a new one is a draft.
	 * ---
	 * options:
	 *   - human
	 *   - ai
	 *   - service
	 * ---
	 *
	 * [--reviewed]
	 * : A person reviewed the text. Use `--no-reviewed` for the opposite.
	 *
	 * [--status=<status>]
	 * : `draft` hides the translation until it is published.
	 * ---
	 * options:
	 *   - draft
	 *   - publish
	 * ---
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function create( $args, $assoc_args ) {
		$post   = $this->get_post( $args[0] );
		$locale = $this->get_language( $args[1] );

		$this->check( lang_create_translation( $post, $locale, $this->get_data( $args, $assoc_args ) ) );

		WP_CLI::success( sprintf( 'Created the %s translation of post %d.', $locale, $post->ID ) );
	}

	/**
	 * Updates a translation of a post.
	 *
	 * ## OPTIONS
	 *
	 * <post>
	 * : Post ID.
	 *
	 * <language>
	 * : Language of the translation.
	 *
	 * [<file>]
	 * : File with the translated content, or `-` for STDIN. Content with blocks needs the blocks of the source, in the same order.
	 *
	 * [--title=<title>]
	 * : Title.
	 *
	 * [--excerpt=<excerpt>]
	 * : Excerpt.
	 *
	 * [--slug=<slug>]
	 * : Slug.
	 *
	 * [--origin=<origin>]
	 * : Who wrote the text. The one of a machine is not reviewed, and a new one is a draft.
	 * ---
	 * options:
	 *   - human
	 *   - ai
	 *   - service
	 * ---
	 *
	 * [--reviewed]
	 * : A person reviewed the text. Use `--no-reviewed` for the opposite.
	 *
	 * [--status=<status>]
	 * : `draft` hides the translation. `publish` gives it the status of the post.
	 * ---
	 * options:
	 *   - draft
	 *   - publish
	 * ---
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function update( $args, $assoc_args ) {
		$post   = $this->get_post( $args[0] );
		$locale = $this->get_language( $args[1] );
		$data   = $this->get_data( $args, $assoc_args );

		if ( ! $data ) {
			WP_CLI::error( 'Nothing to update. Give a file or a field.' );
		}

		if ( ! lang_get_post_translation( $post, $locale ) ) {
			WP_CLI::error( sprintf( 'Post %d has no translation in %s. Use `wp lang translation create`.', $post->ID, $locale ) );
		}

		$this->check( lang_update_translation( $post, $locale, $data ) );

		WP_CLI::success( sprintf( 'Updated the %s translation of post %d.', $locale, $post->ID ) );
	}

	/**
	 * Deletes translations of a post. The post and its other languages stay.
	 *
	 * ## OPTIONS
	 *
	 * <post>
	 * : Post ID.
	 *
	 * <language>...
	 * : Languages to delete.
	 *
	 * [--yes]
	 * : Do not ask for confirmation.
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function delete( $args, $assoc_args ) {
		$post    = $this->get_post( array_shift( $args ) );
		$locales = array_map( array( $this, 'get_language' ), $args );

		WP_CLI::confirm( sprintf( 'Delete the translation of post %d in %s? It cannot be undone.', $post->ID, implode( ', ', $locales ) ), $assoc_args );

		foreach ( $locales as $locale ) {
			$this->check( lang_delete_translation( $post, $locale ) );
			WP_CLI::success( sprintf( 'Deleted the %s translation of post %d.', $locale, $post->ID ) );
		}
	}

	/**
	 * Sets the original language of posts. Their texts do not change.
	 *
	 * ## OPTIONS
	 *
	 * <language>
	 * : Language in which the posts are written.
	 *
	 * <post>...
	 * : Post IDs.
	 *
	 * [--recursive]
	 * : Also everything below each page.
	 *
	 * ## EXAMPLES
	 *
	 *     # A section of the site is in French.
	 *     $ wp lang translation set-source fr-FR 40 --recursive
	 *     Success: Set the original language of 12 posts to fr_FR.
	 *
	 * @subcommand set-source
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function set_source( $args, $assoc_args ) {
		$locale   = $this->get_language( array_shift( $args ) );
		$post_ids = wp_list_pluck( array_map( array( $this, 'get_post' ), $args ), 'ID' );
		$done     = 0;

		if ( WP_CLI\Utils\get_flag_value( $assoc_args, 'recursive' ) ) {
			$post_ids = lang_get_section_posts( $post_ids );
		}

		foreach ( $post_ids as $post_id ) {
			$result = lang_set_post_language( $post_id, $locale );

			if ( is_wp_error( $result ) ) {
				WP_CLI::warning( sprintf( 'Post %d: %s', $post_id, $result->get_error_message() ) );
			} else {
				++$done;
			}
		}

		if ( ! $done ) {
			WP_CLI::error( 'No original language was set.' );
		}

		WP_CLI::success( sprintf( 'Set the original language of %d %s to %s.', $done, 1 === $done ? 'post' : 'posts', $locale ) );
	}

	/**
	 * Returns a translatable post by ID, or stops with an error.
	 *
	 * @param string $id Post ID.
	 * @return WP_Post
	 */
	private function get_post( $id ) {
		$post = ctype_digit( (string) $id ) ? get_post( (int) $id ) : null;

		if ( ! $post ) {
			WP_CLI::error( sprintf( 'Could not find the post with ID %s.', $id ) );
		}

		if ( ! lang_is_translatable_post_type( $post->post_type ) ) {
			WP_CLI::error( sprintf( 'The post type %s is not translatable.', $post->post_type ) );
		}

		return $post;
	}

	/**
	 * Returns a site language, or stops with an error.
	 *
	 * @param string $language Locale or language tag.
	 * @return string Locale.
	 */
	private function get_language( $language ) {
		$locale = lang_get_language_from_tag( $language );

		if ( ! $locale ) {
			WP_CLI::error( sprintf( '%s is not a language of the site. See `wp lang language list`.', $language ) );
		}

		return $locale;
	}

	/**
	 * Returns the fields given to a command.
	 *
	 * @param array $args       Positional arguments: post, language and file.
	 * @param array $assoc_args Associative arguments.
	 * @return string[]
	 */
	private function get_data( $args, $assoc_args ) {
		$data = array_intersect_key( $assoc_args, array_flip( array( 'title', 'excerpt', 'slug', 'status', 'origin', 'reviewed' ) ) );

		if ( isset( $args[2] ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file or STDIN.
			$content = '-' === $args[2] ? file_get_contents( 'php://stdin' ) : ( is_readable( $args[2] ) ? file_get_contents( $args[2] ) : false );

			if ( false === $content ) {
				WP_CLI::error( sprintf( 'Could not read %s.', $args[2] ) );
			}

			$data['content'] = $content;
		}

		return $data;
	}

	/**
	 * Stops when a function returned an error.
	 *
	 * @param true|WP_Error $result Result.
	 */
	private function check( $result ) {
		if ( is_wp_error( $result ) ) {
			WP_CLI::error( $result->get_error_message() );
		}
	}
}
