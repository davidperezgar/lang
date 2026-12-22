<?php
/**
 * Cache events: which addresses a change to languages or translations makes stale.
 *
 * Linking a translation changes the language switcher and the hreflang links
 * on every page of the group, not only on the page that was saved. Page caches
 * and hosts cannot know that. Instead of calling each cache plugin, Lang fires
 * one action with the addresses to empty, once per request:
 *
 * - `lang_purge_urls`  with the addresses, for a change to some posts;
 * - `lang_purge_all`   when every page may be stale, such as a new language.
 *
 * Hosts and cache plugins add support once, for every multilingual plugin that
 * fires the same actions.
 *
 * @package Lang
 */

defined( 'ABSPATH' ) || exit;

/**
 * Returns the queue of addresses to empty in this request.
 *
 * @since n.e.x.t
 *
 * @return array{urls: string[], all: bool, reasons: string[]}
 */
function &lang_pending_purges() {
	static $pending = array(
		'urls'    => array(),
		'all'     => false,
		'reasons' => array(),
	);

	return $pending;
}

/**
 * Returns the public addresses of a group of posts.
 *
 * @since n.e.x.t
 *
 * @param int[] $post_ids Post IDs.
 * @return string[]
 */
function lang_get_purge_urls( array $post_ids ) {
	$urls = array();

	foreach ( array_unique( array_map( 'intval', $post_ids ) ) as $post_id ) {
		$post = get_post( $post_id );

		if ( $post && is_post_publicly_viewable( $post ) ) {
			$urls[] = get_permalink( $post );
		}
	}

	return $urls;
}

/**
 * Queues the addresses of posts and their translations.
 *
 * @since n.e.x.t
 *
 * @param int[]  $post_ids Post IDs. Their current translations are added.
 * @param string $reason   What changed, for the listeners.
 */
function lang_request_purge( array $post_ids, $reason ) {
	$ids = array();

	foreach ( $post_ids as $post_id ) {
		$ids = array_merge( $ids, array( (int) $post_id ), array_values( lang_get_post_translations( $post_id ) ) );
	}

	$urls = lang_get_purge_urls( $ids );

	if ( ! $urls ) {
		return;
	}

	$pending              = &lang_pending_purges();
	$pending['urls']      = array_values( array_unique( array_merge( $pending['urls'], $urls ) ) );
	$pending['reasons'][] = $reason;
}

/**
 * Queues a purge of the whole site.
 *
 * @since n.e.x.t
 *
 * @param string $reason What changed, for the listeners.
 */
function lang_request_full_purge( $reason ) {
	$pending              = &lang_pending_purges();
	$pending['all']       = true;
	$pending['reasons'][] = $reason;
}

/**
 * Fires the queued purge actions, once.
 *
 * Runs on shutdown, so a request that changes several posts fires one action.
 *
 * @since n.e.x.t
 */
function lang_send_pending_purges() {
	$pending = &lang_pending_purges();
	$reasons = array_values( array_unique( $pending['reasons'] ) );

	if ( $pending['all'] ) {
		/**
		 * Fires when every page of the site may show stale languages or translations.
		 *
		 * For hosts and page cache plugins: empty the whole site.
		 *
		 * @since n.e.x.t
		 *
		 * @param string[] $reasons What changed, such as `languages` or `cli`.
		 */
		do_action( 'lang_purge_all', $reasons );
	} elseif ( $pending['urls'] ) {
		/**
		 * Fires when these addresses may show stale languages or translations.
		 *
		 * For hosts and page cache plugins: empty these addresses. Fired once per
		 * request, after every change of the request.
		 *
		 * @since n.e.x.t
		 *
		 * @param string[] $urls    Addresses.
		 * @param string[] $reasons What changed, such as `translations` or `trash`.
		 */
		do_action( 'lang_purge_urls', $pending['urls'], $reasons );
	}

	$pending['urls']    = array();
	$pending['all']     = false;
	$pending['reasons'] = array();
}
add_action( 'shutdown', 'lang_send_pending_purges' );

/**
 * Queues the group after its translations changed.
 *
 * @since n.e.x.t
 *
 * @param int[] $translations Post IDs keyed by locale.
 */
function lang_purge_on_translations_updated( $translations ) {
	lang_request_purge( array_values( (array) $translations ), 'translations' );
}
add_action( 'lang_translations_updated', 'lang_purge_on_translations_updated' );

/**
 * Queues a post and its former group after it left the group.
 *
 * @since n.e.x.t
 *
 * @param int   $post_id Post ID.
 * @param int[] $former  Former group.
 */
function lang_purge_on_unlink( $post_id, $former ) {
	lang_request_purge( array_merge( array( $post_id ), array_values( (array) $former ) ), 'translations' );
}
add_action( 'lang_translation_unlinked', 'lang_purge_on_unlink', 10, 2 );

/**
 * Queues the group of a post whose language changed.
 *
 * @since n.e.x.t
 *
 * @param int $post_id Post ID.
 */
function lang_purge_on_language_stored( $post_id ) {
	lang_request_purge( array( $post_id ), 'language' );
}
add_action( 'lang_post_language_stored', 'lang_purge_on_language_stored' );

/**
 * Queues the translations of a post that is published, unpublished, trashed or restored.
 *
 * The switcher and hreflang of the other languages link to it only while it is public.
 *
 * @since n.e.x.t
 *
 * @param string  $new_status New status.
 * @param string  $old_status Old status.
 * @param WP_Post $post       Post.
 */
function lang_purge_on_status_change( $new_status, $old_status, $post ) {
	if ( $new_status === $old_status || ( 'publish' !== $new_status && 'publish' !== $old_status ) ) {
		return;
	}

	if ( ! lang_is_translatable_post_type( $post->post_type ) ) {
		return;
	}

	$translations = lang_get_post_translations( $post );

	if ( count( $translations ) > 1 ) {
		lang_request_purge( array_values( $translations ), 'trash' === $new_status || 'trash' === $old_status ? 'trash' : 'status' );
	}
}
add_action( 'transition_post_status', 'lang_purge_on_status_change', 10, 3 );

/**
 * Fires an action and queues a full purge when the site languages change.
 *
 * @since n.e.x.t
 *
 * @param mixed $old_value Old value.
 * @param mixed $value     New value.
 */
function lang_on_languages_changed( $old_value, $value ) {
	if ( $old_value === $value ) {
		return;
	}

	/**
	 * Fires after the site languages or the default language change.
	 *
	 * @since n.e.x.t
	 *
	 * @param string[] $languages Site languages, the default first.
	 */
	do_action( 'lang_languages_updated', lang_get_languages() );

	lang_request_full_purge( 'languages' );
}
add_action( 'update_option_lang_languages', 'lang_on_languages_changed', 10, 2 );
add_action( 'update_option_WPLANG', 'lang_on_languages_changed', 10, 2 );

/**
 * Handles the first time the site languages are saved.
 *
 * @since n.e.x.t
 *
 * @param string $option Option name.
 * @param mixed  $value  Value.
 */
function lang_on_languages_added( $option, $value ) {
	lang_on_languages_changed( null, $value );
}
add_action( 'add_option_lang_languages', 'lang_on_languages_added', 10, 2 );
