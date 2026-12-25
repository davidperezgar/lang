<?php
/**
 * Post languages and translations API.
 *
 * Model: a post has one ID in every language. The core fields hold the source
 * language. A translation is a set of post meta values (title, excerpt, slug
 * and any meta registered as translatable) plus the text and the blocks that
 * the content has in that language. Everything else is shared: type, date,
 * author, parent, terms, comments, and any other meta. The status is shared
 * too, but a translation can stay as a draft: see status.php.
 *
 * A translation exists when its title, excerpt or slug is not empty, or when
 * the content has something in that language.
 *
 * These functions do not check capabilities, like wp_insert_post(). The REST
 * API and the abilities check them.
 *
 * @package Lang
 */

defined( 'ABSPATH' ) || exit;

/**
 * Returns the language of the posts that do not store one.
 *
 * It is the site language at the time the plugin was installed, so changing
 * the site language later does not change the language of existing posts.
 *
 * @since n.e.x.t
 *
 * @return string Locale.
 */
function lang_get_fallback_language() {
	$locale = get_option( 'lang_fallback_language' );

	return lang_is_valid_locale( $locale ) ? $locale : lang_get_default_language();
}

/**
 * Returns the stored source language of a post, without a fallback.
 *
 * @since n.e.x.t
 *
 * @param int|WP_Post $post Post ID or object.
 * @return string Locale, or an empty string when the post stores none.
 */
function lang_get_stored_post_language( $post ) {
	$post   = get_post( $post );
	$locale = $post ? get_post_meta( $post->ID, LANG_LANGUAGE_META_KEY, true ) : '';

	return lang_is_valid_locale( $locale ) ? $locale : '';
}

/**
 * Returns the source language of a post: the language of its core fields.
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

	return $locale ? $locale : lang_get_fallback_language();
}

/**
 * Sets the source language of a post.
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

	if ( lang_get_post_language( $post ) !== $locale && lang_get_post_translation( $post, $locale ) ) {
		return lang_get_translation_exists_error( $locale );
	}

	if ( ! lang_get_provider( $post )->supports( 'source_language' ) ) {
		return new WP_Error( 'lang_not_supported', __( 'The storage of the translations of this post does not support this.', 'lang' ), array( 'status' => 400 ) );
	}

	update_post_meta( $post->ID, LANG_LANGUAGE_META_KEY, $locale );

	return true;
}

/**
 * Returns the translated fields that a post stores, in any language.
 *
 * @since n.e.x.t
 * @access private
 *
 * @param int|WP_Post $post Post ID or object.
 * @return array<string, array{title: string, excerpt: string, slug: string}> Fields keyed by locale.
 */
function lang_get_stored_translations( $post ) {
	$post = get_post( $post );

	if ( ! $post ) {
		return array();
	}

	$source       = lang_get_post_language( $post );
	$empty        = array(
		'title'   => '',
		'excerpt' => '',
		'slug'    => '',
	);
	$translations = array();

	foreach ( lang_get_provider( $post )->get_translations( $post ) as $locale => $fields ) {
		if ( $source !== $locale && lang_is_valid_locale( $locale ) ) {
			$translations[ $locale ] = array_merge( $empty, $fields );
		}
	}

	return $translations;
}

/**
 * Returns the fields of a post in each of its languages.
 *
 * @param int|WP_Post $post Post ID or object.
 * @return array<string, array{title: string, excerpt: string, slug: string}> Fields keyed by
 *               locale, in site language order. Includes the source language.
 */
function lang_get_post_translations( $post ) {
	$post = get_post( $post );

	if ( ! $post ) {
		return array();
	}

	$source       = lang_get_post_language( $post );
	$translations = array_filter( lang_get_stored_translations( $post ), 'lang_is_site_language', ARRAY_FILTER_USE_KEY );

	$translations[ $source ] = array(
		'title'   => $post->post_title,
		'excerpt' => $post->post_excerpt,
		'slug'    => $post->post_name,
	);

	return lang_sort_by_language( $translations );
}

/**
 * Returns the fields of a post in a language.
 *
 * @param int|WP_Post $post   Post ID or object.
 * @param string      $locale Locale.
 * @return array{title: string, excerpt: string, slug: string}|null Fields, or null when the post is not in that language.
 */
function lang_get_post_translation( $post, $locale ) {
	$translations = lang_get_post_translations( $post );

	return isset( $translations[ $locale ] ) ? $translations[ $locale ] : null;
}

/**
 * Creates a translation of a post.
 *
 * The missing fields start as a copy of the source. The slug is made from the
 * title when the post is published. The translation has the status of the
 * post, so on a published post it is public at once, unless `status` is `draft`.
 *
 * Use the `lang_translation_data` filter to change the copy before it is
 * saved, for example to translate it with AI.
 *
 * @param int|WP_Post $post   Post ID or object.
 * @param string      $locale Target language.
 * @param array       $data   Optional. Translated `title`, `excerpt`, `slug` and `content`, and `status`, unslashed.
 *                            See lang_update_translation().
 * @return true|WP_Error
 */
function lang_create_translation( $post, $locale, array $data = array() ) {
	$post  = get_post( $post );
	$check = lang_check_post_and_locale( $post, $locale );

	if ( is_wp_error( $check ) ) {
		return $check;
	}

	if ( lang_get_post_translation( $post, $locale ) ) {
		return lang_get_translation_exists_error( $locale );
	}

	$data = array_merge(
		array(
			'title'   => $post->post_title,
			'excerpt' => $post->post_excerpt,
			'content' => lang_get_post_content( $post, lang_get_post_language( $post ) ),
		),
		$data
	);

	/**
	 * Filters the fields of a new translation before they are saved.
	 *
	 * @since n.e.x.t
	 *
	 * @param array   $data   Fields, unslashed: `title`, `excerpt`, `content` and any other one of
	 *                        lang_update_translation(). A filter that translates them sets the `origin`.
	 * @param WP_Post $post   Post.
	 * @param string  $locale Target language.
	 */
	$data = (array) apply_filters( 'lang_translation_data', $data, $post, $locale );
	$data = lang_draft_machine_translation( $data, $post );

	if ( '' === trim( ( isset( $data['title'] ) ? $data['title'] : '' ) . ( isset( $data['excerpt'] ) ? $data['excerpt'] : '' ) . ( isset( $data['slug'] ) ? $data['slug'] : '' ) ) ) {
		return new WP_Error( 'lang_empty_translation', __( 'A translation needs a title, an excerpt or a slug.', 'lang' ), array( 'status' => 400 ) );
	}

	$result = lang_update_translation( $post, $locale, $data );

	if ( is_wp_error( $result ) ) {
		return $result;
	}

	/**
	 * Fires after a translation is created.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $locale  Language of the translation.
	 */
	do_action( 'lang_translation_created', $post->ID, $locale );

	return true;
}

/**
 * Updates the fields of a translation.
 *
 * The content of a post with blocks is block markup in the target language,
 * with the same blocks as the source. The blocks that are equal stay shared,
 * and only the text that differs is stored. See lang_merge_content().
 *
 * @since n.e.x.t
 *
 * @param int|WP_Post $post   Post ID or object.
 * @param string      $locale Language of the translation.
 * @param array       $data   Any of `title`, `excerpt`, `slug`, `content`, `status`, `origin` and `reviewed`,
 *                            unslashed. The status is `draft`, or `publish` to have the status of the post. For the
 *                            last two, see lang_set_translation_origin().
 * @return true|WP_Error
 */
function lang_update_translation( $post, $locale, array $data ) {
	$post  = get_post( $post );
	$check = lang_check_post_and_locale( $post, $locale );

	if ( is_wp_error( $check ) ) {
		return $check;
	}

	if ( lang_get_post_language( $post ) === $locale ) {
		return new WP_Error( 'lang_source_language', __( 'This is the source language of the post. Update the post instead.', 'lang' ), array( 'status' => 400 ) );
	}

	// A draft is hidden before its texts are saved, and shown after.
	if ( isset( $data['status'] ) && 'draft' === $data['status'] ) {
		$result = lang_set_translation_status( $post, $locale, 'draft' );

		if ( is_wp_error( $result ) ) {
			return $result;
		}
	}

	$result = lang_get_provider( $post )->update( $post, $locale, array_intersect_key( $data, array_flip( array( 'title', 'excerpt', 'slug', 'content' ) ) ) );

	if ( is_wp_error( $result ) ) {
		return $result;
	}

	if ( isset( $data['origin'] ) || isset( $data['reviewed'] ) ) {
		$result = lang_set_translation_origin( $post, $locale, isset( $data['origin'] ) ? $data['origin'] : null, isset( $data['reviewed'] ) ? (bool) $data['reviewed'] : null );

		if ( is_wp_error( $result ) ) {
			return $result;
		}
	}

	if ( isset( $data['status'] ) && 'draft' !== $data['status'] ) {
		lang_set_translation_status( $post, $locale, 'publish' );
	}

	return true;
}

/**
 * Deletes a translation: its meta and its part of the content.
 *
 * @since n.e.x.t
 *
 * @param int|WP_Post $post   Post ID or object.
 * @param string      $locale Language of the translation.
 * @return true|WP_Error
 */
function lang_delete_translation( $post, $locale ) {
	$post = get_post( $post );

	if ( ! $post ) {
		return new WP_Error( 'lang_invalid_post', __( 'Invalid post.', 'lang' ), array( 'status' => 404 ) );
	}

	$source = lang_get_post_language( $post );

	if ( $source === $locale || ! lang_get_post_translation( $post, $locale ) ) {
		return new WP_Error( 'lang_no_translation', __( 'This post has no translation in that language.', 'lang' ), array( 'status' => 404 ) );
	}

	$result = lang_get_provider( $post )->delete( $post, $locale );

	if ( is_wp_error( $result ) ) {
		return $result;
	}

	foreach ( array_merge( array( 'post_status', 'post_origin', 'post_review' ), lang_get_translatable_meta_keys( $post->post_type ) ) as $key ) {
		delete_post_meta( $post->ID, lang_get_meta_key( $key, $locale ) );
	}

	/**
	 * Fires after a translation is deleted.
	 *
	 * @since n.e.x.t
	 *
	 * @param int    $post_id Post ID.
	 * @param string $locale  Language of the translation.
	 */
	do_action( 'lang_translation_deleted', $post->ID, $locale );

	return true;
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
 * Returns the error for a language that a post already has.
 *
 * @internal
 *
 * @since n.e.x.t
 *
 * @param string $locale Locale.
 * @return WP_Error
 */
function lang_get_translation_exists_error( $locale ) {
	return new WP_Error(
		'lang_translation_exists',
		/* translators: %s: Locale. */
		sprintf( __( 'There is already a translation in %s.', 'lang' ), $locale ),
		array( 'status' => 409 )
	);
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
 * Returns some posts and everything below them.
 *
 * @since n.e.x.t
 *
 * @param int[] $post_ids Post IDs.
 * @return int[] Post IDs, parents first.
 */
function lang_get_section_posts( array $post_ids ) {
	$found  = array();
	$parent = $post_ids;

	while ( $parent ) {
		$found  = array_merge( $found, $parent );
		$parent = get_posts(
			array(
				'post_type'       => array_unique( array_filter( array_map( 'get_post_type', $parent ) ) ),
				'post_parent__in' => $parent,
				'post_status'     => 'any',
				'fields'          => 'ids',
				'numberposts'     => -1,
				'orderby'         => 'ID',
				'order'           => 'ASC',
			)
		);
		$parent = array_diff( $parent, $found );
	}

	return array_values( array_unique( $found ) );
}
