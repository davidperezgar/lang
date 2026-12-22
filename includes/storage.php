<?php
/**
 * Storage of the post language: a `post_locale` column in the posts table.
 *
 * Every translatable post stores its language, the default one too, so a
 * listing in one language is a plain indexed `WHERE post_locale = %s`. The
 * column is added on activation (and lazily on each site of a network) and
 * dropped on uninstall. Posts saved before the column existed are filled in
 * by lang_backfill_post_languages(), from WP-CLI or cron.
 *
 * The value is read from the post object, which `get_post()` already loads
 * with `SELECT *`, so lists need no extra query to know each post's language.
 *
 * Real-time collaboration syncs registered post meta, not custom REST fields.
 * The editor therefore reads and writes the language as the `_lang_language`
 * meta key, which is not stored in the meta table: reads and writes go to the
 * column. See lang_filter_language_meta().
 *
 * Translation groups stay in the `wp_translation_group` taxonomy.
 *
 * @package Lang
 */

defined( 'ABSPATH' ) || exit;

/**
 * Version of the database changes. Bump it to run lang_install() again.
 *
 * @since n.e.x.t
 */
const LANG_DB_VERSION = '1';

/**
 * Meta key the editor uses for the post language. Backed by the column.
 *
 * @since n.e.x.t
 */
const LANG_LANGUAGE_META_KEY = '_lang_language';

/**
 * Meta key that keeps post languages outside the column.
 *
 * Written when the plugin is uninstalled and while a WordPress export runs,
 * so the languages survive both. Read back into the column, and deleted, on
 * the next install, by the backfill and when a post is imported.
 *
 * The name must be unique: uninstall and export delete every value under it,
 * and an import reads any value under it as a post language. A name another
 * plugin also uses would lose or misread that plugin's data.
 *
 * @since n.e.x.t
 */
const LANG_KEPT_LANGUAGE_META_KEY = '_lang_locale';

/**
 * Adds the `post_locale` column and its index to the posts table of the current site.
 *
 * @since n.e.x.t
 *
 * @return bool Whether the column exists afterwards.
 */
function lang_install() {
	global $wpdb;

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';

	// dbDelta() only adds what is missing from the table, so listing the new
	// column and index alone leaves the rest of the core table as it is.
	dbDelta(
		"CREATE TABLE {$wpdb->posts} (
  post_locale varchar(20) NOT NULL default '',
  KEY type_status_locale_date (post_type,post_status,post_locale,post_date,ID)
) {$wpdb->get_charset_collate()};"
	);

	$ready = lang_column_exists();

	if ( $ready ) {
		update_option( 'lang_db_version', LANG_DB_VERSION );

		// Languages kept by an uninstall come back at once, not with the next
		// backfill: until then every post would show the default language.
		lang_restore_kept_languages();
		lang_schedule_backfill();
	}

	return $ready;
}

/**
 * Whether the posts table of the current site has the `post_locale` column.
 *
 * @since n.e.x.t
 *
 * @return bool
 */
function lang_column_exists() {
	global $wpdb;

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Schema check.
	return (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $wpdb->posts, 'post_locale' ) );
}

/**
 * Whether the column is installed on the current site.
 *
 * @since n.e.x.t
 *
 * @return bool
 */
function lang_is_storage_ready() {
	return LANG_DB_VERSION === get_option( 'lang_db_version' );
}

/**
 * Installs the column on sites that do not have it yet.
 *
 * Covers network activation and sites created later, without looping over
 * every site of a network at once.
 *
 * @since n.e.x.t
 */
function lang_maybe_install() {
	if ( ! lang_is_storage_ready() && ! wp_installing() ) {
		lang_install();
	}
}
add_action( 'init', 'lang_maybe_install', 1 );

/**
 * Activation hook.
 *
 * @since n.e.x.t
 */
function lang_activate() {
	lang_install();
}

/**
 * Returns the stored language of a post, without falling back to the default.
 *
 * @since n.e.x.t
 *
 * @param int|WP_Post $post Post ID or object.
 * @return string Locale, or an empty string when the post has none yet.
 */
function lang_get_stored_post_language( $post ) {
	$post = get_post( $post );

	if ( ! $post || ! isset( $post->post_locale ) ) {
		return '';
	}

	return lang_is_valid_locale( $post->post_locale ) ? $post->post_locale : '';
}

/**
 * Stores the language of a post, without checks.
 *
 * @since n.e.x.t
 *
 * @param int    $post_id Post ID.
 * @param string $locale  Locale.
 * @return true|WP_Error
 */
function lang_store_post_language( $post_id, $locale ) {
	global $wpdb;

	if ( ! lang_is_storage_ready() ) {
		return new WP_Error( 'lang_storage_not_ready', __( 'The post language column is not installed.', 'lang' ), array( 'status' => 500 ) );
	}

	$post_id = (int) $post_id;

	if ( lang_get_stored_post_language( $post_id ) === $locale ) {
		return true;
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Single-row update of the plugin column; the cache is cleaned below.
	$result = $wpdb->update( $wpdb->posts, array( 'post_locale' => $locale ), array( 'ID' => $post_id ), array( '%s' ), array( '%d' ) );

	if ( false === $result ) {
		return new WP_Error( 'lang_db_error', __( 'Could not save the post language.', 'lang' ), array( 'status' => 500 ) );
	}

	clean_post_cache( $post_id );

	/**
	 * Fires after the language of a post is stored.
	 *
	 * @since n.e.x.t
	 *
	 * @param int    $post_id Post ID.
	 * @param string $locale  Locale.
	 */
	do_action( 'lang_post_language_stored', $post_id, $locale );

	return true;
}

/**
 * Stores the default language on new translatable posts.
 *
 * @since n.e.x.t
 *
 * @param int     $post_id Post ID.
 * @param WP_Post $post    Post.
 */
function lang_store_default_language( $post_id, $post ) {
	if ( lang_is_storage_ready() && lang_is_translatable_post_type( $post->post_type ) && '' === lang_get_stored_post_language( $post ) ) {
		// A language kept by an uninstall wins over the default, so saving a
		// post before the backfill reaches it never loses its language.
		$kept = get_post_meta( $post_id, LANG_KEPT_LANGUAGE_META_KEY, true );

		lang_store_post_language( $post_id, lang_is_valid_locale( $kept ) ? $kept : lang_get_default_language() );

		if ( '' !== $kept ) {
			delete_post_meta( $post_id, LANG_KEPT_LANGUAGE_META_KEY );
		}
	}
}
add_action( 'wp_insert_post', 'lang_store_default_language', 1, 2 );

/**
 * Returns the SQL condition that keeps posts in one language.
 *
 * For `posts_where` and custom queries. Uses the
 * `(post_type, post_status, post_locale, post_date, ID)` index.
 *
 * @since n.e.x.t
 *
 * @param string|string[] $locales Locale or locales.
 * @param string          $alias   Alias or name of the posts table in the query. Default: the posts table.
 * @return string Condition, starting with ` AND `, or an empty string when no locale is valid.
 */
function lang_get_language_where( $locales, $alias = '' ) {
	global $wpdb;

	$locales = array_values( array_filter( (array) $locales, 'lang_is_valid_locale' ) );

	if ( ! $locales ) {
		return '';
	}

	$alias        = $alias ? $alias : $wpdb->posts;
	$placeholders = implode( ', ', array_fill( 0, count( $locales ), '%s' ) );

	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Placeholders built above.
	return $wpdb->prepare( " AND %i.post_locale IN ($placeholders)", array_merge( array( $alias ), $locales ) );
}

/**
 * Counts the posts of a post type per language and status.
 *
 * Posts without a stored language are counted under the default language.
 *
 * @since n.e.x.t
 *
 * @param string $post_type Post type.
 * @return array<string, array<string, int>> Counts keyed by locale, then by status.
 */
function lang_count_posts( $post_type ) {
	global $wpdb;

	$cache_key = 'lang_count_posts_' . $post_type;
	$counts    = wp_cache_get( $cache_key, 'counts' );

	if ( is_array( $counts ) ) {
		return $counts;
	}

	$counts = array();

	if ( lang_is_storage_ready() ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Cached below.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT post_locale, post_status, COUNT(*) AS num FROM {$wpdb->posts} WHERE post_type = %s GROUP BY post_locale, post_status", $post_type ) );

		foreach ( $rows as $row ) {
			$locale = lang_is_valid_locale( $row->post_locale ) ? $row->post_locale : lang_get_default_language();

			if ( ! isset( $counts[ $locale ][ $row->post_status ] ) ) {
				$counts[ $locale ][ $row->post_status ] = 0;
			}

			$counts[ $locale ][ $row->post_status ] += (int) $row->num;
		}
	}

	wp_cache_set( $cache_key, $counts, 'counts' );

	return $counts;
}

/**
 * Clears the cached counts when a post's language or status changes.
 *
 * @since n.e.x.t
 *
 * @param int $post_id Post ID.
 */
function lang_clear_count_cache( $post_id ) {
	$post_type = get_post_type( $post_id );

	if ( $post_type ) {
		wp_cache_delete( 'lang_count_posts_' . $post_type, 'counts' );
	}
}
add_action( 'lang_post_language_stored', 'lang_clear_count_cache' );
add_action( 'clean_post_cache', 'lang_clear_count_cache' );

/**
 * Stores a language on a batch of posts that have none.
 *
 * Posts that have a `wp_language` term from version 0.1 get that language.
 * The rest get the default language.
 *
 * @since n.e.x.t
 *
 * @param int $limit Maximum number of posts to update.
 * @return int|WP_Error Number of posts updated. 0 means there is nothing left.
 */
function lang_backfill_post_languages( $limit = 1000 ) {
	global $wpdb;

	if ( ! lang_is_storage_ready() ) {
		return new WP_Error( 'lang_storage_not_ready', __( 'The post language column is not installed.', 'lang' ) );
	}

	$post_types = lang_get_translatable_post_types();

	if ( ! $post_types ) {
		return 0;
	}

	$types = implode( ', ', array_fill( 0, count( $post_types ), '%s' ) );

	// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Batch update of the plugin column; placeholders built above.
	$ids = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT ID FROM {$wpdb->posts} WHERE post_locale = '' AND post_type IN ($types) ORDER BY ID LIMIT %d",
			array_merge( $post_types, array( (int) $limit ) )
		)
	);

	if ( ! $ids ) {
		return 0;
	}

	$ids             = array_map( 'intval', $ids );
	$id_placeholders = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );

	// Languages kept in meta by an uninstall or an export.
	$kept = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT post_id AS object_id, meta_value AS name FROM {$wpdb->postmeta} WHERE meta_key = %s AND post_id IN ($id_placeholders)",
			array_merge( array( LANG_KEPT_LANGUAGE_META_KEY ), $ids )
		)
	);

	// Languages assigned with the `wp_language` taxonomy of version 0.1.
	$terms = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT tr.object_id, t.name FROM {$wpdb->term_relationships} tr
			INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = %s
			INNER JOIN {$wpdb->terms} t ON t.term_id = tt.term_id
			WHERE tr.object_id IN ($id_placeholders)",
			array_merge( array( 'wp_language' ), $ids )
		)
	);

	$by_locale = array();
	$assigned  = array();

	// A kept language wins over a 0.1 term: it is the newer of the two.
	foreach ( array_merge( $kept, $terms ) as $term ) {
		if ( lang_is_valid_locale( $term->name ) && ! isset( $assigned[ (int) $term->object_id ] ) ) {
			$by_locale[ $term->name ][]         = (int) $term->object_id;
			$assigned[ (int) $term->object_id ] = true;
		}
	}

	$default = array_diff( $ids, array_keys( $assigned ) );

	if ( $default ) {
		$by_locale[ lang_get_default_language() ] = array_merge(
			isset( $by_locale[ lang_get_default_language() ] ) ? $by_locale[ lang_get_default_language() ] : array(),
			$default
		);
	}

	foreach ( $by_locale as $locale => $post_ids ) {
		$id_placeholders = implode( ', ', array_fill( 0, count( $post_ids ), '%d' ) );

		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->posts} SET post_locale = %s WHERE post_locale = '' AND ID IN ($id_placeholders)",
				array_merge( array( $locale ), $post_ids )
			)
		);
	}

	if ( $kept ) {
		$id_placeholders = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );

		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->postmeta} WHERE meta_key = %s AND post_id IN ($id_placeholders)",
				array_merge( array( LANG_KEPT_LANGUAGE_META_KEY ), $ids )
			)
		);
		wp_cache_delete_multiple( $ids, 'post_meta' );
	}
	// phpcs:enable

	lang_clean_post_cache_batch( $ids );

	return count( $ids );
}

/**
 * Cleans the cache of several posts.
 *
 * @since n.e.x.t
 *
 * @param int[] $ids Post IDs.
 */
function lang_clean_post_cache_batch( array $ids ) {
	wp_cache_delete_multiple( $ids, 'posts' );

	foreach ( lang_get_translatable_post_types() as $post_type ) {
		wp_cache_delete( 'lang_count_posts_' . $post_type, 'counts' );
	}

	wp_cache_set_posts_last_changed();
}

/**
 * Schedules the backfill to run in the background.
 *
 * @since n.e.x.t
 */
function lang_schedule_backfill() {
	if ( ! wp_next_scheduled( 'lang_backfill' ) ) {
		wp_schedule_single_event( time(), 'lang_backfill' );
	}
}

/**
 * Cron callback: fills one batch and schedules the next one while posts are left.
 *
 * @since n.e.x.t
 */
function lang_run_scheduled_backfill() {
	/**
	 * Filters how many posts each cron run of the backfill updates.
	 *
	 * @since n.e.x.t
	 *
	 * @param int $limit Posts per batch. Default 1000.
	 */
	$limit   = (int) apply_filters( 'lang_backfill_batch_size', 1000 );
	$updated = lang_backfill_post_languages( $limit );

	if ( is_int( $updated ) && $updated >= $limit ) {
		wp_schedule_single_event( time() + MINUTE_IN_SECONDS, 'lang_backfill' );
	}
}
add_action( 'lang_backfill', 'lang_run_scheduled_backfill' );

/**
 * Registers the meta key the editor uses for the post language.
 *
 * @since n.e.x.t
 */
function lang_register_language_meta() {
	foreach ( lang_get_translatable_post_types() as $post_type ) {
		register_post_meta(
			$post_type,
			LANG_LANGUAGE_META_KEY,
			array(
				'type'          => 'string',
				'single'        => true,
				'default'       => '',
				'show_in_rest'  => true,
				'auth_callback' => static function ( $allowed, $meta_key, $post_id ) {
					return current_user_can( 'edit_post', $post_id );
				},
			)
		);
	}
}
add_action( 'init', 'lang_register_language_meta', 100 );

/**
 * Reads the `_lang_language` meta key from the column.
 *
 * @since n.e.x.t
 *
 * @param mixed  $value    Value to return instead of the stored meta.
 * @param int    $post_id  Post ID.
 * @param string $meta_key Meta key.
 * @param bool   $single   Whether a single value was requested.
 * @return mixed
 */
function lang_filter_language_meta( $value, $post_id, $meta_key, $single ) {
	if ( LANG_LANGUAGE_META_KEY !== $meta_key ) {
		return $value;
	}

	$locale = lang_get_post_language( $post_id );
	$locale = $locale ? $locale : '';

	return $single ? $locale : array( $locale );
}
add_filter( 'get_post_metadata', 'lang_filter_language_meta', 10, 4 );

/**
 * Writes the `_lang_language` meta key to the column instead of the meta table.
 *
 * Values are checked by lang_rest_pre_insert_post() for REST writes; here an
 * invalid value is refused without a message.
 *
 * @since n.e.x.t
 *
 * @param null|bool $check    Whether to short-circuit the write.
 * @param int       $post_id  Post ID.
 * @param string    $meta_key Meta key.
 * @param mixed     $value    New value.
 * @return null|bool
 */
function lang_filter_update_language_meta( $check, $post_id, $meta_key, $value ) {
	if ( LANG_LANGUAGE_META_KEY !== $meta_key ) {
		return $check;
	}

	return true === lang_set_post_language( $post_id, (string) $value );
}
add_filter( 'update_post_metadata', 'lang_filter_update_language_meta', 10, 4 );
add_filter( 'add_post_metadata', 'lang_filter_update_language_meta', 10, 4 );

/**
 * Ignores deletes of the `_lang_language` meta key: every post keeps a language.
 *
 * @since n.e.x.t
 *
 * @param null|bool $check    Whether to short-circuit the delete.
 * @param int       $post_id  Post ID.
 * @param string    $meta_key Meta key.
 * @return null|bool
 */
function lang_filter_delete_language_meta( $check, $post_id, $meta_key ) {
	return LANG_LANGUAGE_META_KEY === $meta_key ? true : $check;
}
add_filter( 'delete_post_metadata', 'lang_filter_delete_language_meta', 10, 3 );

/**
 * Moves languages kept in meta back into the column, for every post at once.
 *
 * Only values that are site languages are restored here, in one statement.
 * The backfill handles the rest, in batches, with the same rules.
 *
 * @since n.e.x.t
 *
 * @return int|false Number of posts whose language came back, false on a database error.
 */
function lang_restore_kept_languages() {
	global $wpdb;

	$languages    = lang_get_languages();
	$placeholders = implode( ', ', array_fill( 0, count( $languages ), '%s' ) );

	// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Bulk update of the plugin column; placeholders built above.
	$restored = $wpdb->query(
		$wpdb->prepare(
			"UPDATE {$wpdb->posts} SET post_locale = (
				SELECT meta_value FROM {$wpdb->postmeta} WHERE {$wpdb->postmeta}.post_id = {$wpdb->posts}.ID AND meta_key = %s LIMIT 1
			) WHERE post_locale = '' AND ID IN (
				SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value IN ($placeholders)
			)",
			array_merge( array( LANG_KEPT_LANGUAGE_META_KEY, LANG_KEPT_LANGUAGE_META_KEY ), $languages )
		)
	);

	if ( $restored ) {
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->postmeta} WHERE meta_key = %s AND post_id IN ( SELECT ID FROM {$wpdb->posts} WHERE post_locale <> '' )",
				LANG_KEPT_LANGUAGE_META_KEY
			)
		);
		wp_cache_set_posts_last_changed();
		lang_flush_cache_group( 'post_meta' );
		lang_flush_cache_group( 'posts' );
	}
	// phpcs:enable

	return $restored;
}

/**
 * Copies the language of every post from the column to meta.
 *
 * Used before the column is dropped on uninstall and while a WordPress export
 * runs, because the export only writes core fields and post meta. Replaces
 * languages kept earlier.
 *
 * @since n.e.x.t
 *
 * @return int|false Number of posts whose language was kept, false on a database error.
 */
function lang_keep_languages_in_meta() {
	global $wpdb;

	if ( ! lang_column_exists() ) {
		return 0;
	}

	lang_forget_kept_languages();

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- One statement for every post; the meta cache is flushed below.
	$result = $wpdb->query(
		$wpdb->prepare(
			"INSERT INTO {$wpdb->postmeta} (post_id, meta_key, meta_value) SELECT ID, %s, post_locale FROM {$wpdb->posts} WHERE post_locale <> ''",
			LANG_KEPT_LANGUAGE_META_KEY
		)
	);

	lang_flush_post_meta_cache();

	return $result;
}

/**
 * Deletes the languages kept in meta.
 *
 * @since n.e.x.t
 */
function lang_forget_kept_languages() {
	global $wpdb;

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Removes the plugin meta of every post; the meta cache is flushed below.
	$wpdb->delete( $wpdb->postmeta, array( 'meta_key' => LANG_KEPT_LANGUAGE_META_KEY ), array( '%s' ) );
	lang_flush_post_meta_cache();
}

/**
 * Adds the post languages to a WordPress export.
 *
 * The export reads post meta straight from the database, so the languages are
 * copied there for the duration of the request.
 *
 * @since n.e.x.t
 */
function lang_add_languages_to_export() {
	if ( lang_is_storage_ready() && false !== lang_keep_languages_in_meta() ) {
		register_shutdown_function( 'lang_forget_kept_languages' );
	}
}
add_action( 'export_wp', 'lang_add_languages_to_export' );

/**
 * Stores a kept language in the column when it arrives as post meta.
 *
 * Covers imports, which add the meta of each post after inserting it.
 *
 * @since n.e.x.t
 *
 * @param int    $meta_id    Meta ID.
 * @param int    $post_id    Post ID.
 * @param string $meta_key   Meta key.
 * @param mixed  $meta_value Meta value.
 */
function lang_restore_kept_language( $meta_id, $post_id, $meta_key, $meta_value ) {
	if ( LANG_KEPT_LANGUAGE_META_KEY !== $meta_key || ! lang_is_storage_ready() ) {
		return;
	}

	$post = get_post( $post_id );

	if ( $post && lang_is_translatable_post_type( $post->post_type ) && is_string( $meta_value ) && lang_is_valid_locale( $meta_value ) ) {
		lang_store_post_language( $post->ID, $meta_value );
	}

	delete_metadata_by_mid( 'post', $meta_id );
}
add_action( 'added_post_meta', 'lang_restore_kept_language', 10, 4 );

/**
 * Empties the post meta cache after a change to many posts at once.
 *
 * Object caches without group flushing are emptied whole.
 *
 * @since n.e.x.t
 */
function lang_flush_post_meta_cache() {
	lang_flush_cache_group( 'post_meta' );
}

/**
 * Empties one cache group, or the whole object cache when it cannot empty a group.
 *
 * @since n.e.x.t
 *
 * @param string $group Cache group.
 */
function lang_flush_cache_group( $group ) {
	if ( wp_cache_supports( 'flush_group' ) ) {
		wp_cache_flush_group( $group );
	} else {
		wp_cache_flush();
	}
}
