<?php
/**
 * Term languages and translations API.
 *
 * Model: every translation is its own term, like posts. Terms cannot have
 * taxonomies, so the language and the group live in term meta:
 *
 * - `_lang_language`: the locale. A term without it is in the default
 *   language, so existing terms need no backfill.
 * - `_lang_group`: an opaque ID shared by the terms that are translations of
 *   each other. A group holds at most one term per language, and all its
 *   terms are in the same taxonomy.
 *
 * Terms are few compared to posts and term meta is cached with the term, so
 * meta is enough here; no column is added to the term tables.
 *
 * These functions do not check capabilities, like wp_insert_term().
 *
 * @package Lang
 */

defined( 'ABSPATH' ) || exit;

/**
 * Term meta key of the language.
 */
const LANG_TERM_LANGUAGE_META_KEY = '_lang_language';

/**
 * Term meta key of the translation group.
 */
const LANG_TERM_GROUP_META_KEY = '_lang_group';

/**
 * Returns the taxonomies whose terms can be translated.
 *
 * By default, the public taxonomies of the translatable post types that are
 * in the REST API, such as categories and tags.
 *
 * @since n.e.x.t
 *
 * @return string[]
 */
function lang_get_translatable_taxonomies() {
	$taxonomies = get_taxonomies(
		array(
			'public'       => true,
			'show_in_rest' => true,
		),
		'objects'
	);

	$post_types = lang_get_translatable_post_types();
	$names      = array();

	foreach ( $taxonomies as $taxonomy ) {
		if ( 'post_format' !== $taxonomy->name && array_intersect( $taxonomy->object_type, $post_types ) ) {
			$names[] = $taxonomy->name;
		}
	}

	/**
	 * Filters the taxonomies whose terms can be translated.
	 *
	 * @since n.e.x.t
	 *
	 * @param string[] $taxonomies Taxonomy names.
	 */
	return array_values( (array) apply_filters( 'lang_translatable_taxonomies', $names ) );
}

/**
 * Whether the terms of a taxonomy can be translated.
 *
 * @since n.e.x.t
 *
 * @param string $taxonomy Taxonomy name.
 * @return bool
 */
function lang_is_translatable_taxonomy( $taxonomy ) {
	return in_array( $taxonomy, lang_get_translatable_taxonomies(), true );
}

/**
 * Registers the term meta keys in the REST API of the translatable taxonomies.
 *
 * The language is writable; the group is read-only through REST.
 *
 * @since n.e.x.t
 */
function lang_register_term_meta() {
	foreach ( lang_get_translatable_taxonomies() as $taxonomy ) {
		register_term_meta(
			$taxonomy,
			LANG_TERM_LANGUAGE_META_KEY,
			array(
				'type'              => 'string',
				'description'       => __( 'Language of the term (locale). Empty means the default language.', 'lang' ),
				'single'            => true,
				'show_in_rest'      => true,
				'sanitize_callback' => 'lang_sanitize_term_language',
				'auth_callback'     => static function ( $allowed, $meta_key, $term_id ) {
					return current_user_can( 'edit_term', $term_id );
				},
			)
		);
	}
}
add_action( 'init', 'lang_register_term_meta', 100 );

/**
 * Sanitizes a term language: a site language, or empty.
 *
 * @since n.e.x.t
 *
 * @param string $locale Locale.
 * @return string
 */
function lang_sanitize_term_language( $locale ) {
	$locale = (string) $locale;

	return lang_is_site_language( $locale ) ? $locale : '';
}

/**
 * Returns a term object of a translatable taxonomy.
 *
 * @internal
 *
 * @param int|WP_Term $term Term ID or object.
 * @return WP_Term|WP_Error
 */
function lang_get_translatable_term( $term ) {
	$term = get_term( $term );

	if ( ! $term instanceof WP_Term ) {
		return new WP_Error( 'lang_invalid_term', __( 'Invalid term.', 'lang' ), array( 'status' => 404 ) );
	}

	if ( ! lang_is_translatable_taxonomy( $term->taxonomy ) ) {
		return new WP_Error( 'lang_not_translatable', __( 'This taxonomy cannot be translated.', 'lang' ), array( 'status' => 400 ) );
	}

	return $term;
}

/**
 * Returns the language of a term.
 *
 * @since n.e.x.t
 *
 * @param int|WP_Term $term Term ID or object.
 * @return string|null Locale, or null if the term does not exist.
 */
function lang_get_term_language( $term ) {
	$term = get_term( $term );

	if ( ! $term instanceof WP_Term ) {
		return null;
	}

	$locale = (string) get_term_meta( $term->term_id, LANG_TERM_LANGUAGE_META_KEY, true );

	return lang_is_site_language( $locale ) ? $locale : lang_get_default_language();
}

/**
 * Returns the translation group of a term.
 *
 * @since n.e.x.t
 *
 * @param int|WP_Term $term Term ID or object.
 * @return string Group ID, empty when the term has no translations.
 */
function lang_get_term_translation_group( $term ) {
	$term = get_term( $term );

	return $term instanceof WP_Term ? (string) get_term_meta( $term->term_id, LANG_TERM_GROUP_META_KEY, true ) : '';
}

/**
 * Returns the IDs of the terms in a translation group.
 *
 * @since n.e.x.t
 *
 * @param string $group    Group ID.
 * @param string $taxonomy Taxonomy.
 * @return int[]
 */
function lang_get_term_translation_group_terms( $group, $taxonomy ) {
	if ( '' === $group ) {
		return array();
	}

	$ids = get_terms(
		array(
			'taxonomy'   => $taxonomy,
			'hide_empty' => false,
			'fields'     => 'ids',
			'orderby'    => 'term_id',
			'lang'       => '',
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Terms are few; the meta key is indexed.
			'meta_query' => array(
				array(
					'key'   => LANG_TERM_GROUP_META_KEY,
					'value' => $group,
				),
			),
		)
	);

	return is_array( $ids ) ? array_map( 'intval', $ids ) : array();
}

/**
 * Returns a term and its translations.
 *
 * @since n.e.x.t
 *
 * @param int|WP_Term $term Term ID or object.
 * @return array<string, int> Term IDs keyed by locale, in site language order. Includes the term itself.
 */
function lang_get_term_translations( $term ) {
	$term = get_term( $term );

	if ( ! $term instanceof WP_Term ) {
		return array();
	}

	$ids = lang_get_term_translation_group_terms( lang_get_term_translation_group( $term ), $term->taxonomy );

	if ( ! in_array( $term->term_id, $ids, true ) ) {
		array_unshift( $ids, $term->term_id );
	}

	$translations = array();

	foreach ( $ids as $id ) {
		$locale = lang_get_term_language( $id );

		if ( $locale && ! isset( $translations[ $locale ] ) ) {
			$translations[ $locale ] = $id;
		}
	}

	return lang_sort_by_language( $translations );
}

/**
 * Returns the translation of a term in a language.
 *
 * @since n.e.x.t
 *
 * @param int|WP_Term $term   Term ID or object.
 * @param string      $locale Locale.
 * @return int|null Term ID, or null when there is no translation in that language.
 */
function lang_get_term_translation( $term, $locale ) {
	$translations = lang_get_term_translations( $term );

	return isset( $translations[ $locale ] ) ? $translations[ $locale ] : null;
}

/**
 * Stores the language of a term without checks.
 *
 * @internal
 *
 * @param int    $term_id Term ID.
 * @param string $locale  Locale.
 */
function lang_store_term_language( $term_id, $locale ) {
	update_term_meta( $term_id, LANG_TERM_LANGUAGE_META_KEY, $locale );
}

/**
 * Sets the language of a term.
 *
 * @since n.e.x.t
 *
 * @param int|WP_Term $term   Term ID or object.
 * @param string      $locale One of the site languages.
 * @return true|WP_Error
 */
function lang_set_term_language( $term, $locale ) {
	$term = lang_get_translatable_term( $term );

	if ( is_wp_error( $term ) ) {
		return $term;
	}

	$check = lang_check_locale( $locale );

	if ( is_wp_error( $check ) ) {
		return $check;
	}

	$translations = lang_get_term_translations( $term );

	if ( isset( $translations[ $locale ] ) && $translations[ $locale ] !== $term->term_id ) {
		return new WP_Error(
			'lang_translation_exists',
			/* translators: %s: Locale. */
			sprintf( __( 'This term already has a translation in %s.', 'lang' ), $locale ),
			array(
				'status'  => 409,
				'term_id' => $translations[ $locale ],
			)
		);
	}

	lang_store_term_language( $term->term_id, $locale );

	return true;
}

/**
 * Links terms as translations of each other.
 *
 * Sets each term's language to its key. Terms that were in the same group and
 * are missing from $translations are unlinked. A term that belonged to
 * another group leaves it.
 *
 * @since n.e.x.t
 *
 * @param array<string, int> $translations Term IDs keyed by locale.
 * @return true|WP_Error
 */
function lang_set_term_translations( array $translations ) {
	$translations = array_map( 'intval', $translations );

	if ( ! $translations ) {
		return new WP_Error( 'lang_empty_translations', __( 'No translations given.', 'lang' ), array( 'status' => 400 ) );
	}

	if ( count( array_unique( $translations ) ) !== count( $translations ) ) {
		return new WP_Error( 'lang_duplicate_term', __( 'A term can only be the translation for one language.', 'lang' ), array( 'status' => 400 ) );
	}

	$taxonomy = null;

	foreach ( $translations as $locale => $term_id ) {
		$term = lang_get_translatable_term( $term_id );

		if ( is_wp_error( $term ) ) {
			return $term;
		}

		$check = lang_check_locale( (string) $locale );

		if ( is_wp_error( $check ) ) {
			return $check;
		}

		if ( null !== $taxonomy && $term->taxonomy !== $taxonomy ) {
			return new WP_Error( 'lang_taxonomy_mismatch', __( 'Translations must be in the same taxonomy.', 'lang' ), array( 'status' => 400 ) );
		}

		$taxonomy = $term->taxonomy;
	}

	if ( 1 === count( $translations ) ) {
		$term_id = current( $translations );
		lang_store_term_language( $term_id, (string) key( $translations ) );

		return lang_unlink_term_translation( $term_id );
	}

	// Reuse the first existing group, so the group of the source term survives.
	$group      = '';
	$old_groups = array();

	foreach ( $translations as $term_id ) {
		$term_group = lang_get_term_translation_group( $term_id );

		if ( '' !== $term_group ) {
			$old_groups[] = $term_group;
			$group        = '' !== $group ? $group : $term_group;
		}
	}

	if ( '' === $group ) {
		$group = wp_generate_uuid4();
	}

	foreach ( lang_get_term_translation_group_terms( $group, $taxonomy ) as $member ) {
		if ( ! in_array( $member, $translations, true ) ) {
			delete_term_meta( $member, LANG_TERM_GROUP_META_KEY );
		}
	}

	foreach ( $translations as $locale => $term_id ) {
		lang_store_term_language( $term_id, (string) $locale );
		update_term_meta( $term_id, LANG_TERM_GROUP_META_KEY, $group );
	}

	foreach ( array_unique( $old_groups ) as $old_group ) {
		lang_delete_single_term_group( $old_group, $taxonomy );
	}

	/**
	 * Fires after terms are linked as translations.
	 *
	 * @since n.e.x.t
	 *
	 * @param array<string, int> $translations Term IDs keyed by locale.
	 * @param string             $group        Group ID.
	 */
	do_action( 'lang_term_translations_updated', $translations, $group );

	return true;
}

/**
 * Removes a term from its translation group. The term keeps its language.
 *
 * @since n.e.x.t
 *
 * @param int|WP_Term $term Term ID or object.
 * @return true|WP_Error
 */
function lang_unlink_term_translation( $term ) {
	$term = get_term( $term );

	if ( ! $term instanceof WP_Term ) {
		return new WP_Error( 'lang_invalid_term', __( 'Invalid term.', 'lang' ), array( 'status' => 404 ) );
	}

	$group = lang_get_term_translation_group( $term );

	if ( '' !== $group ) {
		delete_term_meta( $term->term_id, LANG_TERM_GROUP_META_KEY );
		lang_delete_single_term_group( $group, $term->taxonomy );
	}

	return true;
}

/**
 * Removes the group of a term left alone in it.
 *
 * @internal
 *
 * @param string $group    Group ID.
 * @param string $taxonomy Taxonomy.
 */
function lang_delete_single_term_group( $group, $taxonomy ) {
	$members = lang_get_term_translation_group_terms( $group, $taxonomy );

	if ( 1 === count( $members ) ) {
		delete_term_meta( $members[0], LANG_TERM_GROUP_META_KEY );
	}
}

/**
 * Unlinks a deleted term from its translations.
 *
 * @since n.e.x.t
 *
 * @param int    $term_id  Term ID.
 * @param string $taxonomy Taxonomy.
 */
function lang_unlink_deleted_term( $term_id, $taxonomy ) {
	if ( lang_is_translatable_taxonomy( $taxonomy ) ) {
		lang_unlink_term_translation( $term_id );
	}
}
add_action( 'pre_delete_term', 'lang_unlink_deleted_term', 10, 2 );

/**
 * Creates a translation of a term.
 *
 * The new term copies the name and description of the source; its slug gets
 * the language slug as suffix (`news-es`), since slugs are unique per
 * taxonomy. The parent is the parent's translation in the target language,
 * if there is one.
 *
 * @since n.e.x.t
 *
 * @param int|WP_Term $term   Source term ID or object.
 * @param string      $locale Target language.
 * @param array       $args   Optional. Arguments for wp_insert_term(), plus `name`.
 * @return int|WP_Error ID of the new term.
 */
function lang_create_term_translation( $term, $locale, $args = array() ) {
	$source = lang_get_translatable_term( $term );

	if ( is_wp_error( $source ) ) {
		return $source;
	}

	$check = lang_check_locale( $locale );

	if ( is_wp_error( $check ) ) {
		return $check;
	}

	$translations = lang_get_term_translations( $source );

	if ( isset( $translations[ $locale ] ) ) {
		return new WP_Error(
			'lang_translation_exists',
			/* translators: %s: Locale. */
			sprintf( __( 'This term already has a translation in %s.', 'lang' ), $locale ),
			array(
				'status'  => 409,
				'term_id' => $translations[ $locale ],
			)
		);
	}

	$parent = $source->parent ? lang_get_term_translation( $source->parent, $locale ) : null;
	$args   = wp_parse_args(
		$args,
		array(
			'name'        => $source->name,
			'slug'        => $source->slug . '-' . lang_get_language_slug( $locale ),
			'description' => $source->description,
			'parent'      => $parent ? $parent : 0,
		)
	);

	$name = $args['name'];
	unset( $args['name'] );

	// Names are unique among siblings: the translation may keep the same name.
	add_filter( 'wp_insert_term_duplicate_term_check', '__return_null' );
	$result = wp_insert_term( $name, $source->taxonomy, $args );
	remove_filter( 'wp_insert_term_duplicate_term_check', '__return_null' );

	if ( is_wp_error( $result ) ) {
		return $result;
	}

	$term_id                 = (int) $result['term_id'];
	$translations[ $locale ] = $term_id;
	$linked                  = lang_set_term_translations( $translations );

	if ( is_wp_error( $linked ) ) {
		wp_delete_term( $term_id, $source->taxonomy );
		return $linked;
	}

	/**
	 * Fires after a term translation is created.
	 *
	 * @since n.e.x.t
	 *
	 * @param int    $term_id   New term ID.
	 * @param int    $source_id Source term ID.
	 * @param string $locale    Language of the new term.
	 */
	do_action( 'lang_term_translation_created', $term_id, $source->term_id, $locale );

	return $term_id;
}

/**
 * Lists only the terms of the current language in term lists on the front end.
 *
 * Applies to lists (category and tag widgets and blocks, tag clouds,
 * sitemaps), not to lookups by slug, name or ID, which routing and
 * get_term_by() rely on, nor to the terms of a post.
 *
 * Pass `lang` to get_terms() to choose: a locale, several separated by
 * commas, or an empty string for every language.
 *
 * @since n.e.x.t
 *
 * @param array    $args       get_terms() arguments.
 * @param string[] $taxonomies Taxonomies.
 * @return array
 */
function lang_filter_get_terms_args( $args, $taxonomies ) {
	if ( ! isset( $args['lang'] ) ) {
		$is_lookup = ! empty( $args['slug'] ) || ! empty( $args['name'] ) || ! empty( $args['include'] )
			|| ! empty( $args['term_taxonomy_id'] ) || ! empty( $args['object_ids'] ) || 'all' === $args['get'];

		if ( $is_lookup || is_admin() || wp_is_serving_rest_request() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return $args;
		}

		$args['lang'] = lang_get_current_language();
	}

	$languages = lang_parse_query_languages( $args['lang'] );

	if ( ! $languages || ! $taxonomies || array_diff( (array) $taxonomies, lang_get_translatable_taxonomies() ) ) {
		return $args;
	}

	$clause = array(
		'relation' => 'OR',
		array(
			'key'     => LANG_TERM_LANGUAGE_META_KEY,
			'value'   => $languages,
			'compare' => 'IN',
		),
	);

	if ( in_array( lang_get_default_language(), $languages, true ) ) {
		$clause[] = array(
			'key'     => LANG_TERM_LANGUAGE_META_KEY,
			'compare' => 'NOT EXISTS',
		);
		$clause[] = array(
			'key'   => LANG_TERM_LANGUAGE_META_KEY,
			'value' => '',
		);
	}

	// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Terms are few; the meta key is indexed.
	$args['meta_query'] = empty( $args['meta_query'] ) ? array( $clause ) : array(
		'relation' => 'AND',
		$args['meta_query'],
		$clause,
	);

	return $args;
}
add_filter( 'get_terms_args', 'lang_filter_get_terms_args', 10, 2 );

/**
 * Gives term links the prefix or domain of the term's language.
 *
 * @since n.e.x.t
 *
 * @param string  $url  Term link.
 * @param WP_Term $term Term.
 * @return string
 */
function lang_filter_term_link( $url, $term ) {
	if ( ! $term instanceof WP_Term || ! lang_is_translatable_taxonomy( $term->taxonomy ) ) {
		return $url;
	}

	return lang_get_url_for_language( $url, lang_get_term_language( $term ) );
}
add_filter( 'term_link', 'lang_filter_term_link', 10, 2 );

/**
 * Returns the term being viewed, if it is a term archive of a translatable taxonomy.
 *
 * @since n.e.x.t
 *
 * @return WP_Term|null
 */
function lang_get_queried_translatable_term() {
	if ( ! is_category() && ! is_tag() && ! is_tax() ) {
		return null;
	}

	$term = get_queried_object();

	return $term instanceof WP_Term && lang_is_translatable_taxonomy( $term->taxonomy ) ? $term : null;
}

/**
 * Assigns the terms of the source post to a new translation, in the target
 * language when the term has a translation in it.
 *
 * Terms of taxonomies that are not translatable are copied as they are.
 * Terms without a translation in the target language are left out.
 *
 * @since n.e.x.t
 *
 * @param int    $post_id   New post ID.
 * @param int    $source_id Source post ID.
 * @param string $locale    Language of the new post.
 */
function lang_copy_translation_terms( $post_id, $source_id, $locale ) {
	foreach ( get_object_taxonomies( get_post_type( $source_id ) ) as $taxonomy ) {
		if ( 'wp_translation_group' === $taxonomy ) {
			continue;
		}

		$terms = wp_get_object_terms( $source_id, $taxonomy, array( 'fields' => 'ids' ) );

		if ( is_wp_error( $terms ) || ! $terms ) {
			continue;
		}

		if ( lang_is_translatable_taxonomy( $taxonomy ) ) {
			$terms = array_values( array_filter( array_map( static fn( $term_id ) => lang_get_term_translation( $term_id, $locale ), $terms ) ) );

			if ( ! $terms ) {
				continue;
			}
		}

		wp_set_object_terms( $post_id, array_map( 'intval', $terms ), $taxonomy );
	}
}
add_action( 'lang_translation_created', 'lang_copy_translation_terms', 5, 3 );
