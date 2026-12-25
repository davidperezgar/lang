<?php
/**
 * The `post_locales` table: an index of the languages of each post.
 *
 * A post keeps one ID in every language. The core fields hold the source
 * language, and the translations live in post meta and in the post content.
 * That is fast to read one post, but not to list "posts in es_ES" or to find
 * a translated slug. This table has one row per post and language, with a
 * copy of the columns that listings filter and sort by.
 *
 * The table holds no original data. It is written when a post or its
 * translations are saved, and `wp lang index --rebuild` builds it again.
 *
 * @package Lang
 */

defined( 'ABSPATH' ) || exit;

/**
 * Version of the database changes. Bump it to run lang_install() again.
 *
 * @since n.e.x.t
 */
const LANG_DB_VERSION = '2';

/**
 * Registers the table name, so `$wpdb->post_locales` follows switch_to_blog().
 *
 * @since n.e.x.t
 */
function lang_register_table() {
	global $wpdb;

	if ( ! in_array( 'post_locales', $wpdb->tables, true ) ) {
		$wpdb->tables[]     = 'post_locales';
		$wpdb->post_locales = $wpdb->get_blog_prefix() . 'post_locales';
	}
}
lang_register_table();

/**
 * Creates the index table of the current site and schedules the indexing of existing posts.
 *
 * @since n.e.x.t
 *
 * @return bool Whether the table exists afterwards.
 */
function lang_install() {
	global $wpdb;

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';

	dbDelta(
		"CREATE TABLE {$wpdb->post_locales} (
  post_id bigint(20) unsigned NOT NULL default 0,
  locale varchar(20) NOT NULL default '',
  post_type varchar(20) NOT NULL default '',
  post_status varchar(20) NOT NULL default '',
  post_date datetime NOT NULL default '0000-00-00 00:00:00',
  slug varchar(200) NOT NULL default '',
  PRIMARY KEY  (post_id,locale),
  KEY type_status_locale_date (post_type,post_status,locale,post_date,post_id),
  KEY slug_locale (slug(191),locale)
) {$wpdb->get_charset_collate()};"
	);

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Schema check.
	$ready = (bool) $wpdb->get_results( $wpdb->prepare( 'DESCRIBE %i', $wpdb->post_locales ) );

	if ( $ready ) {
		// Posts without a stored language stay in this one if the site language changes later.
		add_option( 'lang_fallback_language', lang_get_default_language() );

		// From here on, changing the language of the site does not change the one of the content.
		add_option( 'lang_default_language', lang_get_default_language() );
		update_option( 'lang_db_version', LANG_DB_VERSION );
		lang_schedule_indexing();
	}

	return $ready;
}

/**
 * Whether the index table is installed on the current site.
 *
 * @since n.e.x.t
 *
 * @return bool
 */
function lang_is_storage_ready() {
	return LANG_DB_VERSION === get_option( 'lang_db_version' );
}

/**
 * Whether every post that existed before the plugin is in the index.
 *
 * @since n.e.x.t
 *
 * @return bool
 */
function lang_is_index_complete() {
	return (bool) get_option( 'lang_index_complete' );
}

/**
 * Creates the table on sites that do not have it yet.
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
 * Creates the table again when the last query failed because it is gone.
 *
 * Some tools that copy or restore a site only take the tables of core. The
 * posts are indexed again in the background, and until then the listings
 * treat them like posts that never were.
 *
 * @since n.e.x.t
 *
 * @return bool Whether the table was missing and exists now.
 */
function lang_restore_missing_table() {
	global $wpdb;

	if ( '' === $wpdb->last_error || ! lang_is_storage_ready() || false === strpos( $wpdb->last_error, $wpdb->post_locales ) ) {
		return false;
	}

	$suppress = $wpdb->suppress_errors();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Schema check.
	$exists = (bool) $wpdb->get_results( $wpdb->prepare( 'DESCRIBE %i', $wpdb->post_locales ) );
	$wpdb->suppress_errors( $suppress );

	if ( $exists ) {
		return false;
	}

	update_option( 'lang_index_complete', 0 );

	return lang_install();
}

/**
 * Activation hook.
 *
 * @since n.e.x.t
 */
function lang_activate() {
	if ( lang_is_storage_ready() ) {
		// The index was not updated while the plugin was inactive.
		lang_delete_outdated_index_rows();
	}

	lang_install();
}

/**
 * Removes from the index the posts that changed without it, so they are indexed again.
 *
 * Finds deleted posts, and posts with another type, status or date. Until
 * they are indexed, they are listed like the posts that never were. A draft
 * can be the status of the translation, and is never public.
 *
 * @since n.e.x.t
 */
function lang_delete_outdated_index_rows() {
	global $wpdb;

	update_option( 'lang_index_complete', 0 );

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Plugin table.
	$ids = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT DISTINCT l.post_id FROM %i l LEFT JOIN {$wpdb->posts} p ON p.ID = l.post_id
			WHERE p.ID IS NULL OR p.post_type <> l.post_type OR ( p.post_status <> l.post_status AND l.post_status <> 'draft' ) OR p.post_date <> l.post_date",
			$wpdb->post_locales
		)
	);

	foreach ( array_chunk( array_map( 'intval', $ids ), 1000 ) as $chunk ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Plugin table, integers.
		$wpdb->query( "DELETE FROM {$wpdb->post_locales} WHERE post_id IN (" . implode( ', ', $chunk ) . ')' );
	}

	foreach ( lang_get_translatable_post_types() as $post_type ) {
		lang_clear_index_cache( $post_type );
	}
}

/**
 * Updates the index rows of a post.
 *
 * Also fills in the slug of the translations that need one, and makes slugs
 * unique within their language.
 *
 * @since n.e.x.t
 *
 * @param int|WP_Post $post Post ID or object.
 */
function lang_index_post( $post ) {
	global $wpdb;
	static $indexing = array();

	$post = get_post( $post );

	if ( ! $post || ! lang_is_storage_ready() || ! lang_is_translatable_post_type( $post->post_type ) ) {
		return;
	}

	// Saving a slug below runs the meta hooks again.
	if ( isset( $indexing[ $post->ID ] ) ) {
		return;
	}

	$indexing[ $post->ID ] = true;

	$old  = array();
	$rows = array();

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Compared with the new rows, to write only the changes.
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE post_id = %d', $wpdb->post_locales, $post->ID ), ARRAY_A ) as $row ) {
		$old[ $row['locale'] ] = $row;
	}

	lang_restore_missing_table();

	if ( 'auto-draft' !== $post->post_status ) {
		$slugs = array( lang_get_post_language( $post ) => $post->post_name );

		foreach ( lang_get_stored_translations( $post ) as $locale => $translation ) {
			$slugs[ $locale ] = lang_prepare_translation_slug( $post, $locale, $translation );
		}

		foreach ( $slugs as $locale => $slug ) {
			$rows[ $locale ] = array(
				'post_id'     => (string) $post->ID,
				'locale'      => $locale,
				'post_type'   => $post->post_type,
				'post_status' => lang_get_translation_status( $post, $locale ),
				'post_date'   => $post->post_date,
				'slug'        => $slug,
			);
		}
	}

	$changed = false;

	// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Writes to the plugin table.
	foreach ( $rows as $locale => $row ) {
		if ( ! isset( $old[ $locale ] ) || $old[ $locale ] !== $row ) {
			$wpdb->replace( $wpdb->post_locales, $row, array( '%d', '%s', '%s', '%s', '%s', '%s' ) );
			$changed = true;
		}
	}

	foreach ( array_diff_key( $old, $rows ) as $locale => $row ) {
		$wpdb->delete(
			$wpdb->post_locales,
			array(
				'post_id' => $post->ID,
				'locale'  => $locale,
			),
			array( '%d', '%s' )
		);
		$changed = true;
	}
	// phpcs:enable

	unset( $indexing[ $post->ID ] );

	if ( $changed ) {
		lang_clear_index_cache( $post->post_type );
	}
}

/**
 * Indexes a post when it is saved. Runs for scheduled posts too, when they are published.
 *
 * @since n.e.x.t
 *
 * @param int     $post_id Post ID.
 * @param WP_Post $post    Post.
 * @param bool    $update  Whether the post existed.
 */
function lang_index_saved_post( $post_id, $post, $update ) {
	if ( ! $update && lang_is_translatable_post_type( $post->post_type ) && '' === lang_get_stored_post_language( $post ) ) {
		// A new page is in the language of its section. It keeps it if it is moved.
		$parent = $post->post_parent ? get_post( $post->post_parent ) : null;
		$locale = $parent && lang_is_translatable_post_type( $parent->post_type ) ? lang_get_post_language( $parent ) : lang_get_default_language();

		if ( lang_get_fallback_language() !== $locale && lang_is_site_language( $locale ) ) {
			update_post_meta( $post_id, LANG_LANGUAGE_META_KEY, $locale );
		}
	}

	lang_index_post( $post_id );
}
add_action( 'wp_insert_post', 'lang_index_saved_post', 1, 3 );

/**
 * Indexes a post when its language or a translated field changes.
 *
 * @since n.e.x.t
 *
 * @param int|int[] $meta_id  Meta ID or IDs.
 * @param int       $post_id  Post ID.
 * @param string    $meta_key Meta key.
 */
function lang_index_changed_meta( $meta_id, $post_id, $meta_key ) {
	if ( LANG_LANGUAGE_META_KEY === $meta_key || lang_parse_field_meta_key( $meta_key ) || preg_match( '/^_lang_.+_post_(status|content)$/', $meta_key ) ) {
		lang_index_post( $post_id );
	}
}
add_action( 'added_post_meta', 'lang_index_changed_meta', 10, 3 );
add_action( 'updated_post_meta', 'lang_index_changed_meta', 10, 3 );
add_action( 'deleted_post_meta', 'lang_index_changed_meta', 10, 3 );

/**
 * Removes a deleted post from the index.
 *
 * @since n.e.x.t
 *
 * @param int     $post_id Post ID.
 * @param WP_Post $post    Post.
 */
function lang_unindex_post( $post_id, $post ) {
	global $wpdb;

	if ( lang_is_storage_ready() && lang_is_translatable_post_type( $post->post_type ) ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Writes to the plugin table.
		$wpdb->delete( $wpdb->post_locales, array( 'post_id' => $post_id ), array( '%d' ) );
		lang_clear_index_cache( $post->post_type );
	}
}
add_action( 'deleted_post', 'lang_unindex_post', 10, 2 );

/**
 * Clears what is cached from the index.
 *
 * @since n.e.x.t
 *
 * @param string $post_type Post type of the posts that changed.
 */
function lang_clear_index_cache( $post_type ) {
	wp_cache_delete( 'lang_count_posts_' . $post_type, 'counts' );
	wp_cache_set_posts_last_changed();
}

/**
 * Whether another post of the same type uses a slug in a language.
 *
 * Like in core, posts of hierarchical types can share a slug under different parents.
 *
 * @since n.e.x.t
 *
 * @param string  $slug   Slug.
 * @param string  $locale Locale.
 * @param WP_Post $post   Post that wants the slug.
 * @return bool
 */
function lang_is_slug_taken( $slug, $locale, $post ) {
	global $wpdb;

	$sql = $wpdb->prepare(
		"SELECT l.post_id FROM %i l INNER JOIN {$wpdb->posts} p ON p.ID = l.post_id
		WHERE l.slug = %s AND l.locale = %s AND l.post_type = %s AND l.post_id <> %d AND l.post_status <> 'trash'",
		$wpdb->post_locales,
		$slug,
		$locale,
		$post->post_type,
		$post->ID
	);

	if ( is_post_type_hierarchical( $post->post_type ) ) {
		$sql .= $wpdb->prepare( ' AND p.post_parent = %d', $post->post_parent );
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Prepared above; must see the current rows.
	return (bool) $wpdb->get_var( $sql . ' LIMIT 1' );
}

/**
 * Adds a number to a slug until a check says that it is free.
 *
 * @since n.e.x.t
 *
 * @param string   $slug     Slug.
 * @param callable $is_taken Receives a slug and returns whether it is in use.
 * @return string
 */
function lang_make_slug_unique( $slug, $is_taken ) {
	// Renamed in WordPress 7.2.
	$truncate = function_exists( 'wp_truncate_slug' ) ? 'wp_truncate_slug' : '_truncate_post_slug';
	$unique   = $slug;
	$suffix   = 2;

	while ( $is_taken( $unique ) ) {
		$unique = $truncate( $slug, 200 - ( strlen( (string) $suffix ) + 1 ) ) . "-$suffix";
		++$suffix;
	}

	return $unique;
}

/**
 * Returns the slug of a translation, unique in its language, and stores it when it changed.
 *
 * As in core, drafts get their slug when they are published. Without a
 * translated title, the slug is the one of the source and is not stored.
 *
 * @since n.e.x.t
 *
 * @param WP_Post $post        Post.
 * @param string  $locale      Locale.
 * @param array   $translation Translated fields.
 * @return string Slug, empty for a draft without one.
 */
function lang_prepare_translation_slug( $post, $locale, $translation ) {
	$slug   = $translation['slug'];
	$stored = $slug;

	if ( '' === $slug && '' === $translation['title'] ) {
		$slug   = $post->post_name;
		$stored = $slug;
	} elseif ( '' === $slug && ! in_array( $post->post_status, array( 'draft', 'pending', 'auto-draft' ), true ) ) {
		$slug = sanitize_title( $translation['title'], $post->post_name );
	}

	if ( '' !== $slug && 'trash' !== $post->post_status ) {
		$slug = lang_make_slug_unique(
			$slug,
			static function ( $candidate ) use ( $locale, $post ) {
				return lang_is_slug_taken( $candidate, $locale, $post );
			}
		);
	}

	if ( $slug !== $stored ) {
		lang_get_provider( $post )->update( $post, $locale, array( 'slug' => $slug ) );
	}

	return $slug;
}

/**
 * Keeps the slug of a post in its source language apart from the translations of other posts.
 *
 * @since n.e.x.t
 *
 * @param string $slug        Slug, unique among the core slugs.
 * @param int    $post_id     Post ID.
 * @param string $post_status Post status.
 * @param string $post_type   Post type.
 * @param int    $post_parent Post parent ID.
 * @return string
 */
function lang_filter_unique_post_slug( $slug, $post_id, $post_status, $post_type, $post_parent ) {
	global $wpdb;

	if ( '' === $slug || ! lang_is_storage_ready() || ! lang_is_translatable_post_type( $post_type ) ) {
		return $slug;
	}

	$post   = (object) array(
		'ID'          => (int) $post_id,
		'post_type'   => $post_type,
		'post_parent' => (int) $post_parent,
	);
	$locale = $post_id ? lang_get_post_language( $post_id ) : null;
	$locale = $locale ? $locale : lang_get_default_language();

	return lang_make_slug_unique(
		$slug,
		static function ( $candidate ) use ( $wpdb, $slug, $locale, $post ) {
			if ( lang_is_slug_taken( $candidate, $locale, $post ) ) {
				return true;
			}

			// The new candidates have not been checked by core.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Same check as wp_unique_post_slug().
			return $candidate !== $slug && $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_name = %s AND post_type = %s AND ID <> %d LIMIT 1", $candidate, $post->post_type, $post->ID ) );
		}
	);
}
add_filter( 'wp_unique_post_slug', 'lang_filter_unique_post_slug', 10, 5 );

/**
 * Finds the posts that have a slug in a language.
 *
 * @since n.e.x.t
 *
 * @param string $slug      Slug.
 * @param string $locale    Locale.
 * @param string $post_type Post type.
 * @return int[] Post IDs, published posts first.
 */
function lang_get_posts_by_slug( $slug, $locale, $post_type ) {
	global $wpdb;

	$slug = sanitize_title( $slug );

	if ( '' === $slug || ! lang_is_storage_ready() ) {
		return array();
	}

	$key   = 'lang_slug:' . md5( wp_json_encode( array( $slug, $locale, $post_type ) ) ) . ':' . wp_cache_get_last_changed( 'posts' );
	$found = wp_cache_get( $key, 'post-queries' );

	if ( ! is_array( $found ) ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Cached.
		$found = $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM %i WHERE slug = %s AND locale = %s AND post_type = %s AND post_status <> 'trash' ORDER BY post_status = 'publish' DESC, post_id", $wpdb->post_locales, $slug, $locale, $post_type ) );
		$found = array_map( 'intval', $found );

		wp_cache_set( $key, $found, 'post-queries', DAY_IN_SECONDS );
	}

	return $found;
}

/**
 * Counts the posts of a post type per language and status.
 *
 * A post counts once in each of its languages.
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
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Cached below.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT locale, post_status, COUNT(*) AS num FROM %i WHERE post_type = %s GROUP BY post_status, locale', $wpdb->post_locales, $post_type ) );

		foreach ( $rows as $row ) {
			$counts[ $row->locale ][ $row->post_status ] = (int) $row->num;
		}
	}

	wp_cache_set( $cache_key, $counts, 'counts' );

	return $counts;
}

/**
 * Adds to the index a batch of posts that are not in it.
 *
 * @since n.e.x.t
 *
 * @param int $limit Maximum number of posts to index.
 * @return int|WP_Error Number of posts indexed. Fewer than $limit means there is nothing left.
 */
function lang_index_missing_posts( $limit = 1000 ) {
	global $wpdb;

	if ( ! lang_is_storage_ready() ) {
		return new WP_Error( 'lang_storage_not_ready', __( 'The language index is not installed.', 'lang' ) );
	}

	$limit      = max( 1, (int) $limit );
	$post_types = lang_get_translatable_post_types();
	$ids        = array();

	if ( $post_types ) {
		$types = implode( ', ', array_fill( 0, count( $post_types ), '%s' ) );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders -- Placeholders built above.
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT p.ID FROM {$wpdb->posts} p LEFT JOIN {$wpdb->post_locales} l ON l.post_id = p.ID
				WHERE l.post_id IS NULL AND p.post_status <> 'auto-draft' AND p.post_type IN ($types) ORDER BY p.ID LIMIT %d",
				array_merge( $post_types, array( $limit ) )
			)
		);
		// phpcs:enable
	}

	$ids = array_map( 'intval', $ids );

	_prime_post_caches( $ids, false, true );
	array_map( 'lang_index_post', $ids );

	if ( count( $ids ) < $limit ) {
		update_option( 'lang_index_complete', 1 );
	}

	return count( $ids );
}

/**
 * Empties the index, to build it again.
 *
 * @since n.e.x.t
 */
function lang_empty_index() {
	global $wpdb;

	update_option( 'lang_index_complete', 0 );

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Plugin table.
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', $wpdb->post_locales ) );

	foreach ( lang_get_translatable_post_types() as $post_type ) {
		lang_clear_index_cache( $post_type );
	}
}

/**
 * Schedules the indexing of existing posts in the background.
 *
 * @since n.e.x.t
 */
function lang_schedule_indexing() {
	if ( ! wp_next_scheduled( 'lang_index_posts' ) ) {
		wp_schedule_single_event( time(), 'lang_index_posts' );
	}
}

/**
 * Cron callback: indexes one batch and schedules the next one while posts are left.
 *
 * @since n.e.x.t
 */
function lang_run_scheduled_indexing() {
	/**
	 * Filters how many posts each cron run adds to the index.
	 *
	 * @since n.e.x.t
	 *
	 * @param int $limit Posts per batch. Default 1000.
	 */
	$limit   = max( 1, (int) apply_filters( 'lang_index_batch_size', 1000 ) );
	$indexed = lang_index_missing_posts( $limit );

	if ( is_int( $indexed ) && $indexed >= $limit ) {
		wp_schedule_single_event( time() + MINUTE_IN_SECONDS, 'lang_index_posts' );
	}
}
add_action( 'lang_index_posts', 'lang_run_scheduled_indexing' );
