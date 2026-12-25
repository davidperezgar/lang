<?php
/**
 * Terms: one term for every language, with its name, slug and description
 * translated in term meta.
 *
 * Posts keep the same terms in every language. The translations are used
 * where a language is being viewed: `get_term` returns the name and the
 * description in that language, and links have the translated slug. The slug
 * of the term object is always the one of the source, as queries use it.
 *
 * @package Lang
 */

defined( 'ABSPATH' ) || exit;

/**
 * Returns the taxonomies with translated terms.
 *
 * @since n.e.x.t
 *
 * @return string[]
 */
function lang_get_translatable_taxonomies() {
	$taxonomies = array_diff( get_taxonomies( array( 'public' => true ) ), array( 'post_format' ) );

	/**
	 * Filters the taxonomies with translated terms.
	 *
	 * @since n.e.x.t
	 *
	 * @param string[] $taxonomies Taxonomies. Default the public ones, except post formats.
	 */
	return array_values( (array) apply_filters( 'lang_translatable_taxonomies', array_values( $taxonomies ) ) );
}

/**
 * Whether the terms of a taxonomy are translated.
 *
 * @since n.e.x.t
 *
 * @param string $taxonomy Taxonomy.
 * @return bool
 */
function lang_is_translatable_taxonomy( $taxonomy ) {
	return in_array( $taxonomy, lang_get_translatable_taxonomies(), true );
}

/**
 * Returns a term as it is stored, whatever the current language is.
 *
 * @since n.e.x.t
 *
 * @param WP_Term|int $term Term or term ID.
 * @return WP_Term|null Null when it does not exist or its taxonomy is not translated.
 */
function lang_get_source_term( $term ) {
	$term = WP_Term::get_instance( $term instanceof WP_Term ? $term->term_id : (int) $term );

	return $term instanceof WP_Term && lang_is_translatable_taxonomy( $term->taxonomy ) ? $term : null;
}

/**
 * Returns the source language of a term.
 *
 * @since n.e.x.t
 *
 * @param WP_Term|int $term Term or term ID.
 * @return string|null Locale, or null when the term is not translatable.
 */
function lang_get_term_language( $term ) {
	$term = lang_get_source_term( $term );

	if ( ! $term ) {
		return null;
	}

	$locale = get_term_meta( $term->term_id, LANG_LANGUAGE_META_KEY, true );

	return is_string( $locale ) && '' !== $locale ? $locale : lang_get_fallback_language();
}

/**
 * Sets the source language of a term.
 *
 * @since n.e.x.t
 *
 * @param WP_Term|int $term   Term or term ID.
 * @param string      $locale Locale.
 * @return true|WP_Error
 */
function lang_set_term_language( $term, $locale ) {
	$term = lang_get_source_term( $term );

	if ( ! $term ) {
		return new WP_Error( 'lang_invalid_term', __( 'Invalid term.', 'lang' ), array( 'status' => 404 ) );
	}

	if ( ! lang_is_site_language( $locale ) ) {
		return new WP_Error( 'lang_invalid_language', __( 'The language is not one of the site languages.', 'lang' ), array( 'status' => 400 ) );
	}

	if ( lang_get_term_language( $term ) === $locale ) {
		return true;
	}

	if ( lang_get_term_translation( $term, $locale ) ) {
		return lang_get_translation_exists_error( $locale );
	}

	update_term_meta( $term->term_id, LANG_LANGUAGE_META_KEY, $locale );

	return true;
}

/**
 * Stores the language of new terms, when it is not the one of the terms without a language.
 *
 * @since n.e.x.t
 *
 * @param int    $term_id  Term ID.
 * @param int    $tt_id    Term taxonomy ID.
 * @param string $taxonomy Taxonomy.
 */
function lang_set_new_term_language( $term_id, $tt_id, $taxonomy ) {
	$locale = lang_get_default_language();

	if ( lang_is_translatable_taxonomy( $taxonomy ) && lang_get_fallback_language() !== $locale ) {
		add_term_meta( $term_id, LANG_LANGUAGE_META_KEY, $locale, true );
	}
}
add_action( 'created_term', 'lang_set_new_term_language', 5, 3 );

/**
 * Returns the fields of a term in a language.
 *
 * @since n.e.x.t
 *
 * @param WP_Term|int $term   Term or term ID.
 * @param string      $locale Locale.
 * @return array|null {
 *     Null when the term is not in that language. A field without a translation is empty.
 *
 *     @type string $name        Name.
 *     @type string $slug        Slug.
 *     @type string $description Description.
 * }
 */
function lang_get_term_translation( $term, $locale ) {
	$term = lang_get_source_term( $term );

	if ( ! $term ) {
		return null;
	}

	$data      = array();
	$is_source = lang_get_term_language( $term ) === $locale;

	foreach ( array( 'name', 'slug', 'description' ) as $field ) {
		$data[ $field ] = $is_source ? $term->$field : (string) get_term_meta( $term->term_id, lang_get_meta_key( $field, $locale ), true );
	}

	return '' === implode( '', $data ) ? null : $data;
}

/**
 * Returns the fields of a term in each of its languages.
 *
 * @since n.e.x.t
 *
 * @param WP_Term|int $term Term or term ID.
 * @return array<string, array> Fields keyed by locale, the source language included.
 */
function lang_get_term_translations( $term ) {
	$translations = array();

	foreach ( lang_get_languages() as $locale ) {
		$translations[ $locale ] = lang_get_term_translation( $term, $locale );
	}

	return array_filter( $translations );
}

/**
 * Creates or updates the translation of a term.
 *
 * @since n.e.x.t
 *
 * @param WP_Term|int $term   Term or term ID.
 * @param string      $locale Locale.
 * @param array       $data {
 *     Fields to change, unslashed. An empty one uses the source.
 *
 *     @type string $name        Name.
 *     @type string $slug        Slug. Made from the name when the translation has none.
 *     @type string $description Description.
 * }
 * @return true|WP_Error
 */
function lang_update_term_translation( $term, $locale, array $data ) {
	$term = lang_get_source_term( $term );

	if ( ! $term ) {
		return new WP_Error( 'lang_invalid_term', __( 'Invalid term.', 'lang' ), array( 'status' => 404 ) );
	}

	if ( ! lang_is_site_language( $locale ) || lang_get_term_language( $term ) === $locale ) {
		return new WP_Error( 'lang_invalid_language', __( 'The language is not one the term can be translated into.', 'lang' ), array( 'status' => 400 ) );
	}

	$current = lang_get_term_translation( $term, $locale );
	$current = $current ? $current : array_fill_keys( array( 'name', 'slug', 'description' ), '' );
	$fields  = $current;

	foreach ( array( 'name', 'description' ) as $field ) {
		if ( isset( $data[ $field ] ) ) {
			$fields[ $field ] = trim( wp_unslash( sanitize_term_field( $field, wp_slash( (string) $data[ $field ] ), $term->term_id, $term->taxonomy, 'db' ) ) );
		}
	}

	if ( isset( $data['slug'] ) ) {
		$fields['slug'] = sanitize_title( $data['slug'] );
	}

	if ( '' === $fields['slug'] ) {
		$fields['slug'] = sanitize_title( $fields['name'] );
	}

	if ( '' !== $fields['slug'] && $fields['slug'] !== $current['slug'] ) {
		$fields['slug'] = lang_get_unique_term_slug( $fields['slug'], $term, $locale );
	}

	foreach ( $fields as $field => $value ) {
		$meta_key = lang_get_meta_key( $field, $locale );

		if ( '' === $value ) {
			delete_term_meta( $term->term_id, $meta_key );
		} else {
			update_term_meta( $term->term_id, $meta_key, wp_slash( $value ) );
		}
	}

	/**
	 * Fires after the translation of a term is created, updated or deleted.
	 *
	 * @since n.e.x.t
	 *
	 * @param int    $term_id Term ID.
	 * @param string $locale  Locale.
	 */
	do_action( 'lang_term_translation_updated', $term->term_id, $locale );

	return true;
}

/**
 * Deletes the translation of a term.
 *
 * @since n.e.x.t
 *
 * @param WP_Term|int $term   Term or term ID.
 * @param string      $locale Locale.
 * @return true|WP_Error
 */
function lang_delete_term_translation( $term, $locale ) {
	return lang_update_term_translation( $term, $locale, array_fill_keys( array( 'name', 'slug', 'description' ), '' ) );
}

/**
 * Returns the IDs of the terms with a slug in a language.
 *
 * A term without a slug in the language has the one of the source.
 *
 * @since n.e.x.t
 *
 * @param string $slug     Slug.
 * @param string $locale   Locale.
 * @param string $taxonomy Taxonomy.
 * @return int[] Term IDs, the ones translated into the language first.
 */
function lang_get_terms_by_slug( $slug, $locale, $taxonomy ) {
	$args = array(
		'taxonomy'   => $taxonomy,
		'fields'     => 'ids',
		'hide_empty' => false,
	);

	$meta_key   = lang_get_meta_key( 'slug', $locale );
	$translated = get_terms(
		array_merge(
			$args,
			array(
				// phpcs:ignore WordPress.DB.SlowDBQuery -- By key, only the terms translated into the language.
				'meta_query' => array(
					array(
						'key'   => $meta_key,
						'value' => $slug,
					),
				),
			)
		)
	);
	$source     = get_terms( array_merge( $args, array( 'slug' => $slug ) ) );

	$translated = array_filter(
		is_array( $translated ) ? $translated : array(),
		static function ( $term_id ) use ( $locale ) {
			return lang_get_term_language( $term_id ) !== $locale;
		}
	);
	$source     = array_filter(
		is_array( $source ) ? $source : array(),
		static function ( $term_id ) use ( $locale, $meta_key ) {
			return lang_get_term_language( $term_id ) === $locale || '' === (string) get_term_meta( $term_id, $meta_key, true );
		}
	);

	return array_values( array_unique( array_map( 'intval', array_merge( $translated, $source ) ) ) );
}

/**
 * Adds a number to a slug that another term has in the same language.
 *
 * @since n.e.x.t
 *
 * @param string  $slug   Slug.
 * @param WP_Term $term   Term.
 * @param string  $locale Locale.
 * @return string
 */
function lang_get_unique_term_slug( $slug, $term, $locale ) {
	$unique = $slug;
	$suffix = 2;

	while ( array_diff( lang_get_terms_by_slug( $unique, $locale, $term->taxonomy ), array( $term->term_id ) ) ) {
		$unique = $slug . '-' . $suffix;
		++$suffix;
	}

	return $unique;
}

/**
 * Translates the name and the description of a term.
 *
 * @since n.e.x.t
 *
 * @param WP_Term|mixed $term Term.
 * @return WP_Term|mixed
 */
function lang_filter_term( $term ) {
	if ( ! $term instanceof WP_Term || ! lang_has_language_context() || ! lang_is_translatable_taxonomy( $term->taxonomy ) ) {
		return $term;
	}

	// The term can come translated into another language.
	$source = lang_get_source_term( $term );

	if ( ! $source ) {
		return $term;
	}

	$translation = lang_get_term_translation( $source, lang_get_current_language() );
	$translated  = clone $term;

	foreach ( array( 'name', 'description' ) as $field ) {
		$translated->$field = $translation && '' !== $translation[ $field ] ? $translation[ $field ] : $source->$field;
	}

	return $translated;
}
add_filter( 'get_term', 'lang_filter_term', 5 );

/**
 * Translates the names of `get_terms( array( 'fields' => 'id=>name' ) )`.
 *
 * @since n.e.x.t
 *
 * @param array $terms      Terms.
 * @param array $taxonomies Taxonomies.
 * @param array $args       Arguments.
 * @return array
 */
function lang_filter_term_names( $terms, $taxonomies, $args ) {
	if ( ! is_array( $terms ) || ! isset( $args['fields'] ) || 'id=>name' !== $args['fields'] || ! lang_has_language_context() ) {
		return $terms;
	}

	foreach ( array_keys( $terms ) as $term_id ) {
		$term = get_term( $term_id );

		if ( $term instanceof WP_Term ) {
			$terms[ $term_id ] = $term->name;
		}
	}

	return $terms;
}
add_filter( 'get_terms', 'lang_filter_term_names', 5, 3 );

/**
 * Keeps the source fields of a term when it is updated while a language is being viewed.
 *
 * `wp_update_term()` reads the term first, and would save the translation of
 * the fields that do not change over the source.
 *
 * @since n.e.x.t
 *
 * @param array  $data     Fields of the terms table.
 * @param int    $term_id  Term ID.
 * @param string $taxonomy Taxonomy.
 * @param array  $args     Arguments of the update, with the fields that do not change.
 * @return array
 */
function lang_keep_source_term_fields( $data, $term_id, $taxonomy, $args ) {
	$source      = lang_has_language_context() ? lang_get_source_term( $term_id ) : null;
	$translation = $source ? lang_get_term_translation( $source, lang_get_current_language() ) : null;

	if ( ! $translation ) {
		return $data;
	}

	if ( $data['name'] === $translation['name'] ) {
		$data['name'] = $source->name;
	}

	if ( '' !== $translation['description'] && isset( $args['description'] ) && wp_unslash( $args['description'] ) === $translation['description'] ) {
		$restore = static function ( $tt_id ) use ( &$restore, $source ) {
			global $wpdb;

			if ( (int) $tt_id === (int) $source->term_taxonomy_id ) {
				remove_action( 'edited_term_taxonomy', $restore );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- wp_update_term() cleans the cache next.
				$wpdb->update( $wpdb->term_taxonomy, array( 'description' => $source->description ), array( 'term_taxonomy_id' => $tt_id ) );
			}
		};
		add_action( 'edited_term_taxonomy', $restore );
	}

	return $data;
}
add_filter( 'wp_update_term_data', 'lang_keep_source_term_fields', 10, 4 );

/**
 * Returns the path of a term in the URLs of a language.
 *
 * @since n.e.x.t
 *
 * @param WP_Term $term           Term.
 * @param string  $locale         Locale.
 * @param bool    $with_ancestors Whether to include the parents.
 * @return string
 */
function lang_get_term_path( $term, $locale, $with_ancestors ) {
	$path = array();
	$ids  = $with_ancestors ? array_reverse( get_ancestors( $term->term_id, $term->taxonomy, 'taxonomy' ) ) : array();

	foreach ( array_merge( $ids, array( $term->term_id ) ) as $term_id ) {
		$source      = lang_get_source_term( $term_id );
		$translation = $source ? lang_get_term_translation( $source, $locale ) : null;

		if ( $source ) {
			$path[] = $translation && '' !== $translation['slug'] ? $translation['slug'] : $source->slug;
		}
	}

	return implode( '/', $path );
}

/**
 * Uses the translated slugs in the link of a term.
 *
 * @since n.e.x.t
 *
 * @param string  $termlink Permalink structure of the taxonomy.
 * @param WP_Term $term     Term.
 * @return string
 */
function lang_filter_term_link_structure( $termlink, $term ) {
	$taxonomy = get_taxonomy( $term->taxonomy );

	if ( ! $termlink || ! $taxonomy || ! lang_has_language_context() || ! lang_is_translatable_taxonomy( $term->taxonomy ) ) {
		return $termlink;
	}

	return str_replace( "%{$term->taxonomy}%", lang_get_term_path( $term, lang_get_current_language(), ! empty( $taxonomy->rewrite['hierarchical'] ) ), $termlink );
}
add_filter( 'pre_term_link', 'lang_filter_term_link_structure', 10, 2 );

/**
 * Uses the translated slugs of the category in the permalinks of the posts.
 *
 * @since n.e.x.t
 *
 * @param WP_Term $category Category of the permalink.
 * @return WP_Term
 */
function lang_filter_post_link_category( $category ) {
	if ( ! $category instanceof WP_Term || ! lang_has_language_context() || ! lang_is_translatable_taxonomy( $category->taxonomy ) ) {
		return $category;
	}

	$translated         = clone $category;
	$translated->slug   = lang_get_term_path( $category, lang_get_current_language(), true );
	$translated->parent = 0;

	return $translated;
}
add_filter( 'post_link_category', 'lang_filter_post_link_category', 20 );

/**
 * Returns the link of a term in a language.
 *
 * @since n.e.x.t
 *
 * @param WP_Term|int $term   Term or term ID.
 * @param string      $locale Locale.
 * @return string Empty when the term has no link.
 */
function lang_get_term_permalink( $term, $locale ) {
	$switched = lang_switch_language( $locale );
	$link     = get_term_link( $term );

	if ( $switched ) {
		lang_restore_language();
	}

	return is_wp_error( $link ) ? '' : $link;
}

/**
 * Converts the translated slugs of a request to the ones of the source.
 *
 * @since n.e.x.t
 *
 * @param WP $wp WordPress environment.
 */
function lang_translate_term_request( $wp ) {
	if ( ! lang_has_language_context() ) {
		return;
	}

	$locale = lang_get_current_language();

	foreach ( lang_get_translatable_taxonomies() as $taxonomy ) {
		$object    = get_taxonomy( $taxonomy );
		$query_var = $object ? $object->query_var : '';

		if ( ! $query_var || empty( $wp->query_vars[ $query_var ] ) || ! is_string( $wp->query_vars[ $query_var ] ) ) {
			continue;
		}

		// One term, or several with commas or plus signs.
		$wp->query_vars[ $query_var ] = preg_replace_callback(
			'/[^,+]+/',
			static function ( $matches ) use ( $locale, $taxonomy ) {
				$ids    = lang_get_terms_by_slug( sanitize_title( wp_basename( $matches[0] ) ), $locale, $taxonomy );
				$source = $ids ? lang_get_source_term( $ids[0] ) : null;

				return $source ? $source->slug : $matches[0];
			},
			$wp->query_vars[ $query_var ]
		);
	}
}
add_action( 'parse_request', 'lang_translate_term_request', 1 );

/**
 * Finds the term of a request that was not found, by its slug in the other languages.
 *
 * @since n.e.x.t
 *
 * @return string|null URL, or null when no other language has it.
 */
function lang_get_not_found_term_url() {
	global $wp;

	foreach ( lang_get_translatable_taxonomies() as $taxonomy ) {
		$object    = get_taxonomy( $taxonomy );
		$query_var = $object ? $object->query_var : '';

		if ( ! $query_var || empty( $wp->query_vars[ $query_var ] ) || ! is_string( $wp->query_vars[ $query_var ] ) || ! empty( $wp->query_vars['name'] ) ) {
			continue;
		}

		foreach ( array_diff( lang_get_languages(), array( lang_get_current_language() ) ) as $locale ) {
			$ids = lang_get_terms_by_slug( sanitize_title( wp_basename( $wp->query_vars[ $query_var ] ) ), $locale, $taxonomy );

			if ( $ids ) {
				return lang_get_term_permalink( $ids[0], $locale );
			}
		}
	}

	return null;
}

/**
 * Returns the term of the archive being viewed.
 *
 * @since n.e.x.t
 *
 * @return WP_Term|null Null on other pages, or when the taxonomy is not translated.
 */
function lang_get_queried_translatable_term() {
	if ( ! is_category() && ! is_tag() && ! is_tax() ) {
		return null;
	}

	$term = get_queried_object();

	return $term instanceof WP_Term && lang_is_translatable_taxonomy( $term->taxonomy ) ? $term : null;
}

/**
 * Returns the SQL that checks whether a term has public posts in a language.
 *
 * @internal
 *
 * @param string $tt_id  Column or placeholder with the term taxonomy ID.
 * @param string $locale Locale.
 * @return string
 */
function lang_get_term_posts_sql( $tt_id, $locale ) {
	global $wpdb;

	return "EXISTS ( SELECT 1 FROM {$wpdb->term_relationships} lang_tr INNER JOIN {$wpdb->post_locales} lang_locales ON lang_locales.post_id = lang_tr.object_id WHERE lang_tr.term_taxonomy_id = $tt_id AND lang_locales.post_status = 'publish' AND lang_locales.locale = " . $wpdb->prepare( '%s', $locale ) . ' )';
}

/**
 * Returns the languages with public posts in a term.
 *
 * @since n.e.x.t
 *
 * @param WP_Term $term Term.
 * @return string[] Locales. All of them while the index is not complete.
 */
function lang_get_term_languages_with_posts( $term ) {
	global $wpdb;

	$languages = lang_get_languages();

	if ( ! lang_is_storage_ready() || ! lang_is_index_complete() ) {
		return $languages;
	}

	$key    = "term_languages:{$term->term_taxonomy_id}:" . md5( implode( ',', $languages ) . wp_cache_get_last_changed( 'posts' ) . wp_cache_get_last_changed( 'terms' ) );
	$cached = wp_cache_get( $key, 'lang' );

	if ( is_array( $cached ) ) {
		return $cached;
	}

	$ids    = array( $term->term_id );
	$ids    = is_taxonomy_hierarchical( $term->taxonomy ) ? array_merge( $ids, get_term_children( $term->term_id, $term->taxonomy ) ) : $ids;
	$found  = array();
	$checks = array_fill_keys( $languages, array() );

	foreach ( $ids as $term_id ) {
		$source = lang_get_source_term( $term_id );

		foreach ( $source ? $languages : array() as $locale ) {
			$checks[ $locale ][] = lang_get_term_posts_sql( (string) (int) $source->term_taxonomy_id, $locale );
		}
	}

	foreach ( array_filter( $checks ) as $locale => $conditions ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL -- Prepared in lang_get_term_posts_sql().
		if ( $wpdb->get_var( 'SELECT ' . implode( ' OR ', $conditions ) ) ) {
			$found[] = $locale;
		}
	}

	wp_cache_set( $key, $found, 'lang', DAY_IN_SECONDS );

	return $found;
}

/**
 * Returns the links of a term in the languages with posts.
 *
 * @since n.e.x.t
 *
 * @param WP_Term $term Term.
 * @return array<string, string> URLs keyed by locale.
 */
function lang_get_term_alternate_urls( $term ) {
	$links = array();

	foreach ( lang_get_term_languages_with_posts( $term ) as $locale ) {
		$links[ $locale ] = lang_get_term_permalink( $term->term_id, $locale );
	}

	return array_filter( $links );
}

/**
 * Asks for the terms with posts in the language of a sitemap.
 *
 * @since n.e.x.t
 *
 * @param array  $args     Arguments of the terms query.
 * @param string $taxonomy Taxonomy.
 * @return array
 */
function lang_filter_sitemap_terms_query_args( $args, $taxonomy ) {
	if ( lang_is_translatable_taxonomy( $taxonomy ) ) {
		$args['lang_with_posts'] = lang_get_current_language();
	}

	return $args;
}
add_filter( 'wp_sitemaps_taxonomies_query_args', 'lang_filter_sitemap_terms_query_args', 10, 2 );

/**
 * Leaves out of a query the terms without posts in the language `lang_with_posts`.
 *
 * @since n.e.x.t
 *
 * @param string[] $clauses    Clauses.
 * @param string[] $taxonomies Taxonomies.
 * @param array    $args       Arguments.
 * @return string[]
 */
function lang_filter_terms_clauses( $clauses, $taxonomies, $args ) {
	if ( ! empty( $args['lang_with_posts'] ) && lang_is_storage_ready() && lang_is_index_complete() ) {
		$clauses['where'] .= ' AND ' . lang_get_term_posts_sql( 'tt.term_taxonomy_id', $args['lang_with_posts'] );
	}

	return $clauses;
}
add_filter( 'terms_clauses', 'lang_filter_terms_clauses', 10, 3 );

/**
 * Adds the other languages of a term to its sitemap entry.
 *
 * @since n.e.x.t
 *
 * @param array  $entry    Sitemap entry.
 * @param int    $term_id  Term ID.
 * @param string $taxonomy Taxonomy.
 * @return array
 */
function lang_add_sitemap_term_alternates( $entry, $term_id, $taxonomy ) {
	$term = lang_sitemaps_support_alternates() && lang_is_translatable_taxonomy( $taxonomy ) ? lang_get_source_term( $term_id ) : null;

	$alternates = $term ? lang_get_sitemap_alternates( lang_get_term_alternate_urls( $term ) ) : array();

	if ( $alternates ) {
		$entry['alternates'] = $alternates;
	}

	return $entry;
}
add_filter( 'wp_sitemaps_taxonomies_entry', 'lang_add_sitemap_term_alternates', 10, 3 );

/**
 * Adds the `language` and `translations` fields to terms in the REST API.
 *
 * @since n.e.x.t
 */
function lang_register_term_rest_fields() {
	$properties = array(
		'name'        => array( 'type' => 'string' ),
		'slug'        => array( 'type' => 'string' ),
		'description' => array( 'type' => 'string' ),
	);

	foreach ( lang_get_translatable_taxonomies() as $taxonomy ) {
		$object_type = 'post_tag' === $taxonomy ? 'tag' : $taxonomy;

		register_rest_field(
			$object_type,
			'language',
			array(
				'get_callback'    => static function ( $data ) {
					return lang_get_term_language( $data['id'] );
				},
				'update_callback' => static function ( $value, $term ) {
					return lang_set_term_language( $term, $value );
				},
				'schema'          => array(
					'description' => __( 'Source language of the term, as a WordPress locale.', 'lang' ),
					'type'        => 'string',
					'enum'        => lang_get_languages(),
					'context'     => array( 'view', 'edit', 'embed' ),
				),
			)
		);

		register_rest_field(
			$object_type,
			'translations',
			array(
				'get_callback'    => static function ( $data ) {
					$translations = lang_get_term_translations( $data['id'] );

					foreach ( array_keys( $translations ) as $locale ) {
						$translations[ $locale ]['link'] = lang_get_term_permalink( $data['id'], $locale );
					}

					return (object) $translations;
				},
				'update_callback' => static function ( $value, $term ) {
					$source = lang_get_term_language( $term );

					// The source can come back as it was read. It is updated with the fields of the term.
					foreach ( array_diff_key( (array) $value, array( $source => true ) ) as $locale => $fields ) {
						$result = null === $fields ? lang_delete_term_translation( $term, $locale ) : lang_update_term_translation( $term, $locale, (array) $fields );

						if ( is_wp_error( $result ) ) {
							return $result;
						}
					}

					return true;
				},
				'schema'          => array(
					'description'          => __( 'Fields of the term in each of its languages, keyed by locale. Send null to delete a translation.', 'lang' ),
					'type'                 => 'object',
					'additionalProperties' => array(
						'type'       => array( 'object', 'null' ),
						'properties' => array_merge(
							$properties,
							array(
								'link' => array(
									'type'     => 'string',
									'readonly' => true,
								),
							)
						),
					),
					'context'              => array( 'view', 'edit' ),
				),
			)
		);
	}
}
add_action( 'rest_api_init', 'lang_register_term_rest_fields' );
