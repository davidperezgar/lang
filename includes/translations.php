<?php
/**
 * Post languages and translations API.
 *
 * Model: every translation is its own post. Posts that are translations of
 * each other share a `wp_translation_group` term. A group holds at most one
 * post per language, and all its posts have the same post type.
 *
 * These functions do not check capabilities, like wp_insert_post(). The REST
 * API and the abilities check them.
 *
 * @package Lang
 */

defined( 'ABSPATH' ) || exit;

/**
 * Returns the language of a post.
 *
 * Every post stores its language. Posts saved before the plugin was active
 * are in the default language until the backfill reaches them.
 *
 * @param int|WP_Post $post Post ID or object.
 * @return string|null Locale, or null if the post does not exist.
 */
function lang_get_post_language( $post ) {
	$post = get_post( $post );

	if ( ! $post ) {
		return null;
	}

	$locale = lang_get_stored_post_language( $post );

	return $locale ? $locale : lang_get_default_language();
}

/**
 * Whether a post has a stored language, rather than the default one by fallback.
 *
 * @param int|WP_Post $post Post ID or object.
 * @return bool
 */
function lang_post_has_explicit_language( $post ) {
	return '' !== lang_get_stored_post_language( $post );
}

/**
 * Sets the language of a post.
 *
 * @param int|WP_Post $post   Post ID or object.
 * @param string      $locale One of the site languages.
 * @return true|WP_Error
 */
function lang_set_post_language( $post, $locale ) {
	$post  = get_post( $post );
	$check = lang_check_post_and_locale( $post, $locale );

	if ( is_wp_error( $check ) ) {
		return $check;
	}

	$translations = lang_get_post_translations( $post );

	if ( isset( $translations[ $locale ] ) && $translations[ $locale ] !== $post->ID ) {
		return new WP_Error(
			'lang_translation_exists',
			/* translators: %s: Locale. */
			sprintf( __( 'This post already has a translation in %s.', 'lang' ), $locale ),
			array(
				'status'  => 409,
				'post_id' => $translations[ $locale ],
			)
		);
	}

	return lang_store_post_language( $post->ID, $locale );
}

/**
 * Returns the translation group term ID of a post.
 *
 * @param int|WP_Post $post Post ID or object.
 * @return int Term ID, 0 when the post has no translations.
 */
function lang_get_post_translation_group( $post ) {
	$post  = get_post( $post );
	$terms = $post ? get_the_terms( $post, 'wp_translation_group' ) : false;

	return is_array( $terms ) && $terms ? (int) $terms[0]->term_id : 0;
}

/**
 * Returns a post and its translations.
 *
 * Trashed posts and auto-drafts are not included.
 *
 * @param int|WP_Post $post Post ID or object.
 * @return array<string, int> Post IDs keyed by locale, in site language order. Includes the post itself.
 */
function lang_get_post_translations( $post ) {
	$post = get_post( $post );

	if ( ! $post ) {
		return array();
	}

	$group = lang_get_post_translation_group( $post );
	$ids   = $group ? lang_get_translation_group_posts( $group ) : array();

	if ( ! in_array( $post->ID, $ids, true ) ) {
		array_unshift( $ids, $post->ID );
	}

	$translations = array();

	foreach ( $ids as $id ) {
		$locale = lang_get_post_language( $id );

		if ( $locale && ! isset( $translations[ $locale ] ) ) {
			$translations[ $locale ] = $id;
		}
	}

	return lang_sort_by_language( $translations );
}

/**
 * Returns the translation of a post in a language.
 *
 * @param int|WP_Post $post   Post ID or object.
 * @param string      $locale Locale.
 * @return int|null Post ID, or null when there is no translation in that language.
 */
function lang_get_post_translation( $post, $locale ) {
	$translations = lang_get_post_translations( $post );

	return isset( $translations[ $locale ] ) ? $translations[ $locale ] : null;
}

/**
 * Links posts as translations of each other.
 *
 * Sets each post's language to its key. Posts that were in the same group and
 * are missing from $translations are unlinked. A post that belonged to another
 * group leaves it.
 *
 * @param array<string, int> $translations Post IDs keyed by locale.
 * @return true|WP_Error
 */
function lang_set_post_translations( array $translations ) {
	$translations = array_map( 'intval', $translations );

	if ( ! $translations ) {
		return new WP_Error( 'lang_empty_translations', __( 'No translations given.', 'lang' ), array( 'status' => 400 ) );
	}

	if ( count( array_unique( $translations ) ) !== count( $translations ) ) {
		return new WP_Error( 'lang_duplicate_post', __( 'A post can only be the translation for one language.', 'lang' ), array( 'status' => 400 ) );
	}

	$post_type = null;

	foreach ( $translations as $locale => $post_id ) {
		$post  = get_post( $post_id );
		$check = lang_check_post_and_locale( $post, (string) $locale );

		if ( is_wp_error( $check ) ) {
			return $check;
		}

		if ( null !== $post_type && $post->post_type !== $post_type ) {
			return new WP_Error( 'lang_post_type_mismatch', __( 'Translations must have the same post type.', 'lang' ), array( 'status' => 400 ) );
		}

		$post_type = $post->post_type;
	}

	if ( 1 === count( $translations ) ) {
		$locale  = (string) key( $translations );
		$post_id = current( $translations );
		$result  = lang_store_post_language( $post_id, $locale );

		return is_wp_error( $result ) ? $result : lang_unlink_post_translation( $post_id );
	}

	// Reuse the first existing group, so the group of the source post survives.
	$group      = 0;
	$old_groups = array();

	foreach ( $translations as $post_id ) {
		$post_group = lang_get_post_translation_group( $post_id );

		if ( $post_group ) {
			$old_groups[] = $post_group;
			$group        = $group ? $group : $post_group;
		}
	}

	if ( ! $group ) {
		$name   = 'translation-' . wp_generate_uuid4();
		$result = wp_insert_term( $name, 'wp_translation_group', array( 'slug' => $name ) );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$group = (int) $result['term_id'];
	}

	foreach ( lang_get_translation_group_posts( $group ) as $member ) {
		if ( ! in_array( $member, $translations, true ) ) {
			wp_remove_object_terms( $member, $group, 'wp_translation_group' );
		}
	}

	foreach ( $translations as $locale => $post_id ) {
		$result = lang_store_post_language( $post_id, (string) $locale );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$result = wp_set_object_terms( $post_id, array( $group ), 'wp_translation_group' );

		if ( is_wp_error( $result ) ) {
			return $result;
		}
	}

	lang_delete_empty_translation_groups( $old_groups );

	/**
	 * Fires after posts are linked as translations.
	 *
	 * @param array<string, int> $translations Post IDs keyed by locale.
	 * @param int                $group        Translation group term ID.
	 */
	do_action( 'lang_translations_updated', $translations, $group );

	return true;
}

/**
 * Removes a post from its translation group. The post keeps its language.
 *
 * @param int|WP_Post $post Post ID or object.
 * @return true|WP_Error
 */
function lang_unlink_post_translation( $post ) {
	$post = get_post( $post );

	if ( ! $post ) {
		return new WP_Error( 'lang_invalid_post', __( 'Invalid post.', 'lang' ), array( 'status' => 404 ) );
	}

	$group = lang_get_post_translation_group( $post );

	if ( $group ) {
		wp_remove_object_terms( $post->ID, $group, 'wp_translation_group' );
		lang_delete_empty_translation_groups( array( $group ) );
	}

	return true;
}

/**
 * Creates a translation of a post as a draft.
 *
 * The draft starts as a copy of the source in the source language: title,
 * content, excerpt, featured image and template. The parent is the parent's
 * translation in the target language, if there is one.
 *
 * Use the `lang_translation_postarr` filter to change the copy before it is
 * saved (for example, to translate it with AI) and `lang_translation_created`
 * to act after.
 *
 * @param int|WP_Post $post   Source post ID or object.
 * @param string      $locale Target language.
 * @return int|WP_Error ID of the new post.
 */
function lang_create_translation( $post, $locale ) {
	$source = get_post( $post );
	$check  = lang_check_post_and_locale( $source, $locale );

	if ( is_wp_error( $check ) ) {
		return $check;
	}

	$translations = lang_get_post_translations( $source );

	if ( isset( $translations[ $locale ] ) ) {
		return new WP_Error(
			'lang_translation_exists',
			/* translators: %s: Locale. */
			sprintf( __( 'This post already has a translation in %s.', 'lang' ), $locale ),
			array(
				'status'  => 409,
				'post_id' => $translations[ $locale ],
			)
		);
	}

	$parent = $source->post_parent ? lang_get_post_translation( $source->post_parent, $locale ) : null;

	$postarr = array(
		'post_type'      => $source->post_type,
		'post_status'    => 'draft',
		'post_title'     => $source->post_title,
		'post_content'   => $source->post_content,
		'post_excerpt'   => $source->post_excerpt,
		'post_author'    => get_current_user_id() ? get_current_user_id() : (int) $source->post_author,
		'post_parent'    => $parent ? $parent : 0,
		'menu_order'     => $source->menu_order,
		'comment_status' => $source->comment_status,
		'ping_status'    => $source->ping_status,
	);

	/**
	 * Filters the post data of a new translation before it is saved.
	 *
	 * @param array   $postarr Post data for wp_insert_post(), unslashed.
	 * @param WP_Post $source  Source post.
	 * @param string  $locale  Target language.
	 */
	$postarr = apply_filters( 'lang_translation_postarr', $postarr, $source, $locale );

	$post_id = wp_insert_post( wp_slash( $postarr ), true );

	if ( is_wp_error( $post_id ) ) {
		return $post_id;
	}

	$thumbnail_id = get_post_thumbnail_id( $source );

	if ( $thumbnail_id ) {
		set_post_thumbnail( $post_id, $thumbnail_id );
	}

	$template = get_page_template_slug( $source );

	if ( $template ) {
		update_post_meta( $post_id, '_wp_page_template', $template );
	}

	$translations[ $locale ] = $post_id;
	$result                  = lang_set_post_translations( $translations );

	if ( is_wp_error( $result ) ) {
		wp_delete_post( $post_id, true );
		return $result;
	}

	/**
	 * Fires after a translation is created.
	 *
	 * @param int    $post_id   New post ID.
	 * @param int    $source_id Source post ID.
	 * @param string $locale    Language of the new post.
	 */
	do_action( 'lang_translation_created', $post_id, $source->ID, $locale );

	return $post_id;
}

/**
 * Returns the IDs of the posts in a translation group.
 *
 * Trashed posts and auto-drafts are not included.
 *
 * @param int $group Translation group term ID.
 * @return int[] Post IDs, oldest first.
 */
function lang_get_translation_group_posts( $group ) {
	$groups = lang_get_translation_groups_posts( array( $group ) );

	return isset( $groups[ (int) $group ] ) ? $groups[ (int) $group ] : array();
}

/**
 * Returns the IDs of the posts in several translation groups, with one query
 * for the groups that are not cached yet.
 *
 * The result is cached until a post or a term changes, and the posts are
 * added to the post cache, so their languages need no further query.
 *
 * @since n.e.x.t
 *
 * @param int[] $groups Translation group term IDs.
 * @return array<int, int[]> Post IDs keyed by group term ID.
 */
function lang_get_translation_groups_posts( array $groups ) {
	global $wpdb;

	$groups = array_values( array_unique( array_filter( array_map( 'intval', $groups ) ) ) );

	if ( ! $groups ) {
		return array();
	}

	$salt   = wp_cache_get_last_changed( 'posts' ) . ':' . wp_cache_get_last_changed( 'terms' );
	$keys   = array();
	$result = array();

	foreach ( $groups as $group ) {
		$keys[ $group ] = "translation_group:{$group}:{$salt}";
	}

	$cached  = wp_cache_get_multiple( array_values( $keys ), 'lang' );
	$missing = array();

	foreach ( $keys as $group => $key ) {
		if ( is_array( $cached[ $key ] ) ) {
			$result[ $group ] = $cached[ $key ];
		} else {
			$missing[]        = $group;
			$result[ $group ] = array();
		}
	}

	if ( $missing ) {
		$post_types = lang_get_translatable_post_types();
		$statuses   = array_values( get_post_stati( array( 'exclude_from_search' => false ) ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Cached below, per group.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT tr.object_id, tt.term_id FROM {$wpdb->term_relationships} tr
				INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
				INNER JOIN {$wpdb->posts} p ON p.ID = tr.object_id
				WHERE tt.taxonomy = %s
				AND tt.term_id IN (" . implode( ', ', array_fill( 0, count( $missing ), '%d' ) ) . ')
				AND p.post_type IN (' . implode( ', ', array_fill( 0, count( $post_types ), '%s' ) ) . ')
				AND p.post_status IN (' . implode( ', ', array_fill( 0, count( $statuses ), '%s' ) ) . ')
				ORDER BY p.ID ASC',
				array_merge( array( 'wp_translation_group' ), $missing, $post_types, $statuses )
			)
		);

		foreach ( $rows as $row ) {
			$result[ (int) $row->term_id ][] = (int) $row->object_id;
		}

		$data = array();

		foreach ( $missing as $group ) {
			$data[ $keys[ $group ] ] = $result[ $group ];
		}

		wp_cache_set_multiple( $data, 'lang' );
	}

	$ids = $result ? array_merge( ...array_values( $result ) ) : array();

	if ( $ids ) {
		// The language is a column of the post row.
		_prime_post_caches( $ids, false, false );
	}

	return $result;
}

/**
 * Loads the translations of several posts with a constant number of queries.
 *
 * After this, lang_get_post_language() and lang_get_post_translations() run
 * without queries for these posts.
 *
 * @since n.e.x.t
 *
 * @param int[]|WP_Post[] $posts Posts or post IDs.
 */
function lang_prime_post_translations( array $posts ) {
	$ids = array();

	foreach ( $posts as $post ) {
		$ids[] = $post instanceof WP_Post ? $post->ID : (int) $post;
	}

	$ids = array_values( array_unique( array_filter( $ids ) ) );

	if ( ! $ids ) {
		return;
	}

	_prime_post_caches( $ids, false, false );
	update_object_term_cache( $ids, lang_get_translatable_post_types() );

	$groups = array();

	foreach ( $ids as $id ) {
		$group = lang_get_post_translation_group( $id );

		if ( $group ) {
			$groups[] = $group;
		}
	}

	lang_get_translation_groups_posts( $groups );
}

/**
 * Primes the translations of the posts a query returns.
 *
 * Runs for queries that load several translatable posts, such as archives,
 * Query Loop blocks and REST collections, which print or return the
 * translations of each post.
 *
 * @since n.e.x.t
 *
 * @param WP_Post[] $posts Posts.
 * @param WP_Query  $query Query.
 * @return WP_Post[]
 */
function lang_prime_query_translations( $posts, $query ) {
	if ( count( $posts ) < 2 || 'ids' === $query->get( 'fields' ) || false === $query->get( 'update_post_term_cache' ) ) {
		return $posts;
	}

	$translatable = array();

	foreach ( $posts as $post ) {
		if ( $post instanceof WP_Post && lang_is_translatable_post_type( $post->post_type ) ) {
			$translatable[] = $post;
		}
	}

	if ( count( $translatable ) > 1 ) {
		lang_prime_post_translations( $translatable );
	}

	return $posts;
}
add_filter( 'the_posts', 'lang_prime_query_translations', 10, 2 );

/**
 * Checks that a post can be translated and that a locale is a site language.
 *
 * @internal
 *
 * @param WP_Post|null $post   Post.
 * @param string       $locale Locale.
 * @return true|WP_Error
 */
function lang_check_post_and_locale( $post, $locale ) {
	if ( ! $post instanceof WP_Post ) {
		return new WP_Error( 'lang_invalid_post', __( 'Invalid post.', 'lang' ), array( 'status' => 404 ) );
	}

	if ( ! lang_is_translatable_post_type( $post->post_type ) ) {
		return new WP_Error( 'lang_not_translatable', __( 'This post type cannot be translated.', 'lang' ), array( 'status' => 400 ) );
	}

	if ( ! lang_is_site_language( $locale ) ) {
		return new WP_Error(
			'lang_invalid_language',
			/* translators: %s: Locale. */
			sprintf( __( '%s is not one of the site languages.', 'lang' ), $locale ),
			array( 'status' => 400 )
		);
	}

	return true;
}

/**
 * Deletes translation groups left with fewer than two posts.
 *
 * @internal
 *
 * @param int[] $groups Translation group term IDs.
 */
function lang_delete_empty_translation_groups( array $groups ) {
	foreach ( array_unique( $groups ) as $group ) {
		$posts = lang_get_translation_group_posts( $group );

		if ( count( $posts ) < 2 ) {
			foreach ( $posts as $post_id ) {
				wp_remove_object_terms( $post_id, (int) $group, 'wp_translation_group' );
			}

			wp_delete_term( (int) $group, 'wp_translation_group' );
		}
	}
}

/**
 * Sorts an array keyed by locale in site language order. Unknown locales go last.
 *
 * @internal
 *
 * @param array<string, mixed> $items Items keyed by locale.
 * @return array<string, mixed>
 */
function lang_sort_by_language( array $items ) {
	$order = array_flip( lang_get_languages() );

	uksort(
		$items,
		static function ( $a, $b ) use ( $order ) {
			$a = isset( $order[ $a ] ) ? $order[ $a ] : PHP_INT_MAX;
			$b = isset( $order[ $b ] ) ? $order[ $b ] : PHP_INT_MAX;

			return $a <=> $b;
		}
	);

	return $items;
}

/**
 * Unlinks a post from its translations when it is deleted.
 *
 * @param int $post_id Post ID.
 */
function lang_unlink_deleted_post( $post_id ) {
	if ( lang_get_post_translation_group( $post_id ) ) {
		lang_unlink_post_translation( $post_id );
	}
}
add_action( 'before_delete_post', 'lang_unlink_deleted_post' );
