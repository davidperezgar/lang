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
 * A post without an explicit language is in the default language, so existing
 * content needs no migration.
 *
 * @param int|WP_Post $post Post ID or object.
 * @return string|null Locale, or null if the post does not exist.
 */
function lang_get_post_language( $post ) {
	$post = get_post( $post );

	if ( ! $post ) {
		return null;
	}

	$terms = get_the_terms( $post, 'wp_language' );

	if ( is_array( $terms ) && $terms && lang_is_valid_locale( $terms[0]->name ) ) {
		return $terms[0]->name;
	}

	return lang_get_default_language();
}

/**
 * Whether a post has an explicit language, rather than the default one.
 *
 * @param int|WP_Post $post Post ID or object.
 * @return bool
 */
function lang_post_has_explicit_language( $post ) {
	$post  = get_post( $post );
	$terms = $post ? get_the_terms( $post, 'wp_language' ) : false;

	return is_array( $terms ) && ! empty( $terms );
}

/**
 * Returns the `wp_language` term ID for a locale.
 *
 * @param string $locale Locale.
 * @param bool   $create Whether to create the term when it does not exist.
 * @return int|WP_Error Term ID, 0 if it does not exist and $create is false.
 */
function lang_get_language_term_id( $locale, $create = true ) {
	$term = get_term_by( 'slug', strtolower( $locale ), 'wp_language' );

	if ( $term ) {
		return (int) $term->term_id;
	}

	if ( ! $create ) {
		return 0;
	}

	$result = wp_insert_term( $locale, 'wp_language', array( 'slug' => strtolower( $locale ) ) );

	return is_wp_error( $result ) ? $result : (int) $result['term_id'];
}

/**
 * Returns the locale of a `wp_language` term.
 *
 * @param int $term_id Term ID.
 * @return string|null Locale, or null if the term is not a language.
 */
function lang_get_language_by_term_id( $term_id ) {
	$term = get_term( (int) $term_id, 'wp_language' );

	return $term instanceof WP_Term && lang_is_valid_locale( $term->name ) ? $term->name : null;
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

	return lang_assign_language_term( $post->ID, $locale );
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
		$result  = lang_assign_language_term( $post_id, $locale );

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
		$result = lang_assign_language_term( $post_id, (string) $locale );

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
		update_object_term_cache( $ids, lang_get_translatable_post_types() );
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
 * Stores the language term of a post, without checks.
 *
 * @internal
 *
 * @param int    $post_id Post ID.
 * @param string $locale  Locale.
 * @return true|WP_Error
 */
function lang_assign_language_term( $post_id, $locale ) {
	$term_id = lang_get_language_term_id( $locale );

	if ( is_wp_error( $term_id ) ) {
		return $term_id;
	}

	$result = wp_set_object_terms( $post_id, array( $term_id ), 'wp_language' );

	return is_wp_error( $result ) ? $result : true;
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
