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

	lang_set_translation_source( $post_id, $source );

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
 * @param int $group Translation group term ID.
 * @return int[]
 */
function lang_get_translation_group_posts( $group ) {
	$ids = get_posts(
		array(
			'post_type'        => lang_get_translatable_post_types(),
			'post_status'      => 'any',
			'posts_per_page'   => -1,
			'fields'           => 'ids',
			'orderby'          => 'ID',
			'order'            => 'ASC',
			'no_found_rows'    => true,
			'suppress_filters' => true,
			'tax_query'        => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Indexed term lookup.
				array(
					'taxonomy' => 'wp_translation_group',
					'field'    => 'term_id',
					'terms'    => (int) $group,
				),
			),
		)
	);

	$ids = array_map( 'intval', $ids );

	if ( $ids ) {
		// The language is a column of the post row.
		_prime_post_caches( $ids, false, false );
	}

	return $ids;
}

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

/**
 * Meta key of the post a translation was made from.
 *
 * @since n.e.x.t
 */
const LANG_SOURCE_META_KEY = '_lang_source';

/**
 * Meta key of the fingerprint of the source when the translation was last up to date.
 *
 * @since n.e.x.t
 */
const LANG_SOURCE_FINGERPRINT_META_KEY = '_lang_source_fingerprint';

/**
 * Returns the fingerprint of the texts of a post that its translations follow.
 *
 * @since n.e.x.t
 *
 * @param int|WP_Post $post Post ID or object.
 * @return string MD5 hash, or an empty string when the post does not exist.
 */
function lang_get_source_fingerprint( $post ) {
	$post = get_post( $post );

	if ( ! $post ) {
		return '';
	}

	$parts = array(
		'title'   => $post->post_title,
		'content' => $post->post_content,
		'excerpt' => $post->post_excerpt,
	);

	/**
	 * Filters the parts of a post whose change makes its translations outdated.
	 *
	 * Add the meta a plugin translates, such as an SEO description. Leave out
	 * parts that are copied, not translated.
	 *
	 * @since n.e.x.t
	 *
	 * @param array   $parts Values keyed by name.
	 * @param WP_Post $post  Source post.
	 */
	$parts = apply_filters( 'lang_source_fingerprint_parts', $parts, $post );

	return md5( (string) wp_json_encode( $parts ) );
}

/**
 * Records which post a translation was made from, as it is now.
 *
 * Marks the translation up to date with the source.
 *
 * @since n.e.x.t
 *
 * @param int|WP_Post $post   Translation.
 * @param int|WP_Post $source Post it translates.
 * @return true|WP_Error
 */
function lang_set_translation_source( $post, $source ) {
	$post   = get_post( $post );
	$source = get_post( $source );

	if ( ! $post || ! $source || $post->ID === $source->ID ) {
		return new WP_Error( 'lang_invalid_source', __( 'A translation needs another post as its source.', 'lang' ), array( 'status' => 400 ) );
	}

	update_post_meta( $post->ID, LANG_SOURCE_META_KEY, $source->ID );
	update_post_meta( $post->ID, LANG_SOURCE_FINGERPRINT_META_KEY, lang_get_source_fingerprint( $source ) );

	return true;
}

/**
 * Returns the post a translation was made from.
 *
 * @since n.e.x.t
 *
 * @param int|WP_Post $post Translation.
 * @return int Source post ID, or 0 when the post records none or the source is gone.
 */
function lang_get_translation_source( $post ) {
	$post = get_post( $post );

	if ( ! $post ) {
		return 0;
	}

	$source_id = (int) get_post_meta( $post->ID, LANG_SOURCE_META_KEY, true );

	// get_post( 0 ) would return the global post, such as the row of a list table.
	$source = $source_id && $source_id !== $post->ID ? get_post( $source_id ) : null;

	return $source && 'trash' !== $source->post_status ? $source->ID : 0;
}

/**
 * Whether the source of a translation changed since the translation was last up to date.
 *
 * @since n.e.x.t
 *
 * @param int|WP_Post $post Translation.
 * @return bool False when the post records no source.
 */
function lang_is_translation_outdated( $post ) {
	$post   = get_post( $post );
	$source = $post ? lang_get_translation_source( $post ) : 0;

	if ( ! $source ) {
		return false;
	}

	return get_post_meta( $post->ID, LANG_SOURCE_FINGERPRINT_META_KEY, true ) !== lang_get_source_fingerprint( $source );
}

/**
 * Marks a translation up to date with its source, after a person or a tool updated it.
 *
 * @since n.e.x.t
 *
 * @param int|WP_Post $post Translation.
 * @return true|WP_Error
 */
function lang_mark_translation_up_to_date( $post ) {
	$source = lang_get_translation_source( $post );

	if ( ! $source ) {
		return new WP_Error( 'lang_no_source', __( 'This post records no source.', 'lang' ), array( 'status' => 400 ) );
	}

	return lang_set_translation_source( $post, $source );
}

/**
 * Returns the translations made from a post.
 *
 * @since n.e.x.t
 *
 * @param int|WP_Post $post Source post.
 * @return int[] Post IDs keyed by locale.
 */
function lang_get_translations_from_source( $post ) {
	$post = get_post( $post );

	if ( ! $post ) {
		return array();
	}

	$from = array();

	foreach ( lang_get_post_translations( $post ) as $locale => $id ) {
		if ( $id !== $post->ID && (int) get_post_meta( $id, LANG_SOURCE_META_KEY, true ) === $post->ID ) {
			$from[ $locale ] = $id;
		}
	}

	return $from;
}

/**
 * Fires an action when an update makes translations of a post outdated.
 *
 * @since n.e.x.t
 *
 * @param int     $post_id     Post ID.
 * @param WP_Post $post_after  Post after the update.
 * @param WP_Post $post_before Post before the update.
 */
function lang_detect_source_update( $post_id, $post_after, $post_before ) {
	if ( wp_is_post_revision( $post_id ) || ! lang_is_translatable_post_type( $post_after->post_type ) ) {
		return;
	}

	if ( lang_get_source_fingerprint( $post_before ) === lang_get_source_fingerprint( $post_after ) ) {
		return;
	}

	$outdated = array_filter( lang_get_translations_from_source( $post_after ), 'lang_is_translation_outdated' );

	if ( ! $outdated ) {
		return;
	}

	/**
	 * Fires when an update to a post makes some of its translations outdated.
	 *
	 * For translation services, notices and caches. The translations stay as
	 * they are until they are updated and marked up to date.
	 *
	 * @since n.e.x.t
	 *
	 * @param int   $post_id  Source post ID.
	 * @param int[] $outdated IDs of the translations now outdated, keyed by locale.
	 */
	do_action( 'lang_source_updated', $post_id, $outdated );
}
add_action( 'post_updated', 'lang_detect_source_update', 10, 3 );

/**
 * Registers the source meta so it is part of the post's data, but not editable as plain meta.
 *
 * @since n.e.x.t
 */
function lang_register_source_meta() {
	foreach ( lang_get_translatable_post_types() as $post_type ) {
		foreach ( array(
			LANG_SOURCE_META_KEY             => 'integer',
			LANG_SOURCE_FINGERPRINT_META_KEY => 'string',
		) as $key => $type ) {
			register_post_meta(
				$post_type,
				$key,
				array(
					'type'          => $type,
					'single'        => true,
					'show_in_rest'  => false,
					'auth_callback' => '__return_false',
				)
			);
		}
	}
}
add_action( 'init', 'lang_register_source_meta', 100 );
