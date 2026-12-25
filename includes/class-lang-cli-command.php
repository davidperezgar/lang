<?php
/**
 * WP-CLI commands.
 *
 * @package Lang
 */

defined( 'ABSPATH' ) || exit;

/**
 * Manages the multilingual content of the site.
 */
class Lang_CLI_Command {

	/**
	 * Adds to the language index the posts that are not in it.
	 *
	 * The index makes listings by language and translated slugs fast. Posts are
	 * indexed when they are saved, and older posts in the background by cron.
	 *
	 * ## OPTIONS
	 *
	 * [--rebuild]
	 * : Empty the index first. Listings by language are incomplete until it ends.
	 *
	 * [--batch-size=<number>]
	 * : Posts loaded at a time.
	 * ---
	 * default: 1000
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp lang index
	 *     wp site list --field=url | xargs -I % wp lang index --url=%
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function index( $args, $assoc_args ) {
		if ( ! lang_is_storage_ready() && ! lang_install() ) {
			WP_CLI::error( 'Could not create the post_locales table.' );
		}

		if ( WP_CLI\Utils\get_flag_value( $assoc_args, 'rebuild', false ) ) {
			lang_empty_index();
		} else {
			lang_delete_outdated_index_rows();
		}

		$batch = max( 1, (int) $assoc_args['batch-size'] );
		$total = 0;

		do {
			$indexed = lang_index_missing_posts( $batch );

			if ( is_wp_error( $indexed ) ) {
				WP_CLI::error( $indexed );
			}

			$total += $indexed;

			WP_CLI\Utils\wp_clear_object_cache();
		} while ( $indexed >= $batch );

		WP_CLI::success( sprintf( 'Indexed %d posts.', $total ) );
	}
}
