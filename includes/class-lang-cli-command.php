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
	 * Stores a language on every translatable post that has none yet.
	 *
	 * Posts with a language from version 0.1 of the plugin keep it. The rest
	 * get the default language.
	 *
	 * ## OPTIONS
	 *
	 * [--batch-size=<number>]
	 * : Posts updated per query.
	 * ---
	 * default: 1000
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp lang backfill
	 *     wp site list --field=url | xargs -I % wp lang backfill --url=%
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function backfill( $args, $assoc_args ) {
		if ( ! lang_is_storage_ready() && ! lang_install() ) {
			WP_CLI::error( 'Could not add the post_locale column to the posts table.' );
		}

		$batch = max( 1, (int) $assoc_args['batch-size'] );
		$total = 0;

		do {
			$updated = lang_backfill_post_languages( $batch );

			if ( is_wp_error( $updated ) ) {
				WP_CLI::error( $updated );
			}

			$total += $updated;
		} while ( $updated >= $batch );

		WP_CLI::success( sprintf( 'Stored the language of %d posts.', $total ) );
	}

	/**
	 * Asks page caches to empty every page of the site.
	 *
	 * Fires `lang_purge_all`, which hosts and cache plugins can listen to. Run
	 * it after a large change, such as an import or a new language.
	 *
	 * ## EXAMPLES
	 *
	 *     wp lang cache-flush
	 *
	 * @subcommand cache-flush
	 */
	public function cache_flush() {
		lang_request_full_purge( 'cli' );
		lang_send_pending_purges();

		WP_CLI::success( 'Asked page caches to empty the whole site.' );
	}
}
