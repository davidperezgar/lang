<?php
/**
 * Filtering queries by language.
 *
 * - `lang` query var for WP_Query: one locale, a list of locales, or `all`.
 * - The front-end main query (home, archives, feeds, search) lists only the
 *   posts that exist in the current language. Singular views are not
 *   filtered: a post without a translation is shown in its source language.
 * - Query Loop blocks list the current language too, unless they inherit the
 *   main query, which is already filtered.
 * - `language` parameter on the REST collections of translatable post types.
 *
 * A query for one language joins the `post_locales` table, and filters and
 * sorts by the columns copied there, so it uses one index.
 *
 * Like other plugin query vars, `lang` needs filters, so get_posts() only
 * applies it with `'suppress_filters' => false`.
 *
 * @package Lang
 */

defined( 'ABSPATH' ) || exit;

/**
 * Normalizes the `lang` query var to a list of site languages.
 *
 * @since n.e.x.t
 *
 * @param mixed $value Locale or language tag, comma-separated list, array, or `all`.
 * @return string[]|null Locales, or null when the query should not be filtered.
 */
function lang_parse_query_languages( $value ) {
	if ( '' === $value || null === $value || 'all' === $value ) {
		return null;
	}

	$values = is_array( $value ) ? $value : explode( ',', (string) $value );
	$values = array_map( 'trim', array_filter( $values, 'is_string' ) );

	return array_values( array_unique( array_filter( array_map( 'lang_get_language_from_tag', $values ) ) ) );
}

/**
 * Sets the current language on the front-end main query.
 *
 * @since n.e.x.t
 *
 * @param WP_Query $query Query.
 */
function lang_filter_main_query( $query ) {
	if ( ! $query->is_main_query() || ! lang_has_language_context() || $query->is_singular || $query->is_404 || '' !== $query->get( 'lang' ) ) {
		return;
	}

	/**
	 * Filters whether to list only the current language in the front-end main query.
	 *
	 * @since n.e.x.t
	 *
	 * @param bool     $filter Whether to filter. Default true.
	 * @param WP_Query $query  Main query.
	 */
	if ( ! apply_filters( 'lang_filter_main_query', true, $query ) ) {
		return;
	}

	$query->set( 'lang', lang_get_current_language() );

	if ( $query->is_home ) {
		add_filter( 'option_sticky_posts', 'lang_filter_sticky_posts' );
	}
}
add_action( 'pre_get_posts', 'lang_filter_main_query' );

/**
 * Keeps the sticky posts of the current language on the home page.
 *
 * WP_Query loads sticky posts in a separate query without the `lang` var.
 *
 * @since n.e.x.t
 *
 * @param mixed $sticky Sticky post IDs.
 * @return int[]
 */
function lang_filter_sticky_posts( $sticky ) {
	$sticky = array_map( 'intval', (array) $sticky );

	_prime_post_caches( $sticky, false, true );

	return array_values(
		array_filter(
			$sticky,
			static function ( $post_id ) {
				$post = get_post( $post_id );

				return $post && ( ! lang_is_translatable_post_type( $post->post_type ) || in_array( lang_get_current_language(), lang_get_visible_post_languages( $post ), true ) );
			}
		)
	);
}

/**
 * Stops filtering the sticky posts once the main query ran.
 *
 * @since n.e.x.t
 */
function lang_remove_sticky_filter() {
	remove_filter( 'option_sticky_posts', 'lang_filter_sticky_posts' );
}
add_action( 'wp', 'lang_remove_sticky_filter' );

/**
 * Adds the language condition of the `lang` query var.
 *
 * @since n.e.x.t
 *
 * @param string[] $clauses Query clauses.
 * @param WP_Query $query   Query.
 * @return string[]
 */
function lang_posts_clauses( $clauses, $query ) {
	global $wpdb;

	$locales = lang_parse_query_languages( $query->get( 'lang' ) );

	if ( null === $locales || ! lang_is_storage_ready() ) {
		return $clauses;
	}

	if ( ! $locales ) {
		// No valid language asked for: no results, like an unknown term.
		$clauses['where'] .= ' AND 1=0';

		return $clauses;
	}

	$others     = lang_get_untranslatable_queried_post_types( $query );
	$incomplete = ! lang_is_index_complete() && in_array( lang_get_fallback_language(), $locales, true );

	if ( 1 === count( $locales ) && ! $others && ! $incomplete ) {
		foreach ( array( 'where', 'orderby' ) as $clause ) {
			$clauses[ $clause ] = preg_replace( '/\b' . preg_quote( $wpdb->posts, '/' ) . '\.(post_type|post_status|post_date)\b/', 'lang_locales.$1', $clauses[ $clause ] );
		}

		// The status is compared with the post, so an index that is out of date never lists a post that is not
		// public. Only a translation that is a draft has a status of its own.
		$clauses['join']  .= " INNER JOIN {$wpdb->post_locales} AS lang_locales ON lang_locales.post_id = {$wpdb->posts}.ID AND ( lang_locales.post_status = {$wpdb->posts}.post_status OR lang_locales.post_status = 'draft' )";
		$clauses['where'] .= $wpdb->prepare( ' AND lang_locales.locale = %s', $locales[0] );

		return $clauses;
	}

	// Without drafts in the query, a translation that is a draft does not count.
	$statuses = (array) $query->get( 'post_status' );
	$statuses = 1 === count( $statuses ) ? explode( ',', (string) reset( $statuses ) ) : $statuses;
	$status   = array_intersect( array( 'any', 'draft' ), $statuses ) ? '' : "lang_locales.post_status = {$wpdb->posts}.post_status AND";

	// phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders -- Placeholders built here.
	$conditions = array(
		$wpdb->prepare(
			"EXISTS ( SELECT 1 FROM {$wpdb->post_locales} lang_locales WHERE lang_locales.post_id = {$wpdb->posts}.ID AND $status lang_locales.locale IN (" . implode( ', ', array_fill( 0, count( $locales ), '%s' ) ) . ') )',
			$locales
		),
	);

	// Post types without languages stay in mixed queries, such as search.
	if ( $others ) {
		$conditions[] = $wpdb->prepare( "{$wpdb->posts}.post_type IN (" . implode( ', ', array_fill( 0, count( $others ), '%s' ) ) . ')', $others );
	}
	// phpcs:enable

	// Posts that are not indexed yet have no translations: they are in the fallback language.
	if ( $incomplete ) {
		$conditions[] = "NOT EXISTS ( SELECT 1 FROM {$wpdb->post_locales} lang_missing WHERE lang_missing.post_id = {$wpdb->posts}.ID )";
	}

	$clauses['where'] .= ' AND ( ' . implode( ' OR ', $conditions ) . ' )';

	return $clauses;
}
add_filter( 'posts_clauses', 'lang_posts_clauses', 10, 2 );

/**
 * Adds the condition of the `lang_missing` query var: posts that are not in a language.
 *
 * A translation that is a draft is not missing.
 *
 * @since n.e.x.t
 *
 * @param string   $where WHERE clause.
 * @param WP_Query $query Query.
 * @return string
 */
function lang_posts_where_missing( $where, $query ) {
	global $wpdb;

	$locale = $query->get( 'lang_missing' );
	$locale = $locale ? lang_get_language_from_tag( $locale ) : '';

	if ( '' === $locale || ! lang_is_storage_ready() ) {
		return $where;
	}

	$where .= $wpdb->prepare( " AND NOT EXISTS ( SELECT 1 FROM {$wpdb->post_locales} lang_translated WHERE lang_translated.post_id = {$wpdb->posts}.ID AND lang_translated.locale = %s )", $locale );

	// Posts that are not indexed yet are in the fallback language.
	if ( ! lang_is_index_complete() && lang_get_fallback_language() === $locale ) {
		$where .= " AND EXISTS ( SELECT 1 FROM {$wpdb->post_locales} lang_indexed WHERE lang_indexed.post_id = {$wpdb->posts}.ID )";
	}

	return $where;
}
add_filter( 'posts_where', 'lang_posts_where_missing', 10, 2 );

/**
 * Creates the index again when a query fails because its table is gone.
 *
 * @since n.e.x.t
 *
 * @param WP_Post[] $posts Posts found.
 * @return WP_Post[]
 */
function lang_check_query_error( $posts ) {
	lang_restore_missing_table();

	return $posts;
}
add_filter( 'posts_results', 'lang_check_query_error' );

/**
 * Returns the post types of a query that have no language.
 *
 * @since n.e.x.t
 *
 * @param WP_Query $query Query.
 * @return string[]
 */
function lang_get_untranslatable_queried_post_types( $query ) {
	$post_type = $query->get( 'post_type' );

	if ( 'any' === $post_type || ( empty( $post_type ) && $query->is_search ) ) {
		$post_type = get_post_types( array( 'exclude_from_search' => false ) );
	} elseif ( empty( $post_type ) ) {
		// WP_Query uses the post types of the taxonomy in term archives.
		$post_type = $query->is_tax ? get_post_types( array( 'exclude_from_search' => false ) ) : 'post';
	}

	return array_values( array_diff( (array) $post_type, lang_get_translatable_post_types() ) );
}

/**
 * Lists the current language in Query Loop blocks that do not inherit the main query.
 *
 * @since n.e.x.t
 *
 * @param array $query Query vars of the block.
 * @return array
 */
function lang_filter_query_loop( $query ) {
	if ( ! isset( $query['lang'] ) && lang_has_language_context() ) {
		$query['lang'] = lang_get_current_language();
	}

	return $query;
}
add_filter( 'query_loop_block_query_vars', 'lang_filter_query_loop' );

/**
 * Registers the `language` parameter on the REST collections of translatable post types.
 *
 * @since n.e.x.t
 */
function lang_register_rest_collection_params() {
	foreach ( lang_get_translatable_post_types() as $post_type ) {
		add_filter( "rest_{$post_type}_collection_params", 'lang_rest_collection_params' );
		add_filter( "rest_{$post_type}_query", 'lang_rest_collection_query', 10, 2 );
	}
}
add_action( 'rest_api_init', 'lang_register_rest_collection_params', 1 );

/**
 * Adds the `language` parameter to a REST collection.
 *
 * @since n.e.x.t
 *
 * @param array $params Collection parameters.
 * @return array
 */
function lang_rest_collection_params( $params ) {
	$params['language'] = array(
		'description' => __( 'Limit results to posts that exist in one or more languages.', 'lang' ),
		'type'        => 'array',
		'items'       => array(
			'type' => 'string',
			'enum' => lang_get_languages(),
		),
	);

	return $params;
}

/**
 * Passes the REST `language` parameter to the query.
 *
 * @since n.e.x.t
 *
 * @param array           $args    Query vars.
 * @param WP_REST_Request $request Request.
 * @return array
 */
function lang_rest_collection_query( $args, $request ) {
	if ( ! empty( $request['language'] ) ) {
		$args['lang'] = (array) $request['language'];
	}

	return $args;
}
