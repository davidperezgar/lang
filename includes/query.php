<?php
/**
 * Filtering queries by language.
 *
 * - `lang` query var for WP_Query: one locale, a list of locales, or `all`.
 * - The front-end main query (home, archives, feeds, search) lists only the
 *   current language. Singular views are not filtered: a post opens in its
 *   own language.
 * - Query Loop blocks list the current language too, unless they inherit the
 *   main query, which is already filtered.
 * - `language` parameter on the REST collections of translatable post types.
 *
 * The condition is a `WHERE post_locale IN (…)` on the indexed column. Posts
 * that the backfill has not reached yet have no stored language, so they are
 * listed with the default language.
 *
 * Like other plugin query vars, `lang` needs filters, so get_posts() only
 * applies it with `'suppress_filters' => false`.
 *
 * @package Lang
 */

defined( 'ABSPATH' ) || exit;

/**
 * Returns the language of the current request.
 *
 * The language prefix of the URL (`directory` strategy), else the `lang`
 * query parameter when it is a site language, else the default language.
 *
 * @since n.e.x.t
 *
 * @return string Locale.
 */
function lang_get_current_language() {
	$locale = lang_get_url_language();

	if ( '' === $locale ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only query parameter.
		$requested = isset( $_GET['lang'] ) ? sanitize_text_field( wp_unslash( $_GET['lang'] ) ) : '';
		$locale    = lang_is_site_language( $requested ) ? $requested : lang_get_default_language();
	}

	/**
	 * Filters the language of the current request.
	 *
	 * @since n.e.x.t
	 *
	 * @param string $locale Locale.
	 */
	return (string) apply_filters( 'lang_current_language', $locale );
}

/**
 * Registers the `lang` public query var.
 *
 * @since n.e.x.t
 *
 * @param string[] $vars Public query vars.
 * @return string[]
 */
function lang_add_query_var( $vars ) {
	$vars[] = 'lang';

	return $vars;
}
add_filter( 'query_vars', 'lang_add_query_var' );

/**
 * Normalizes the `lang` query var to a list of site languages.
 *
 * @since n.e.x.t
 *
 * @param mixed $value Locale, comma-separated locales, array of locales, or `all`.
 * @return string[]|null Locales, or null when the query should not be filtered.
 */
function lang_parse_query_languages( $value ) {
	if ( '' === $value || null === $value || 'all' === $value ) {
		return null;
	}

	$locales = is_array( $value ) ? $value : explode( ',', (string) $value );
	$locales = array_map( 'trim', array_map( 'strval', $locales ) );

	return array_values( array_unique( array_filter( $locales, 'lang_is_site_language' ) ) );
}

/**
 * Sets the current language on the front-end main query.
 *
 * @since n.e.x.t
 *
 * @param WP_Query $query Query.
 */
function lang_filter_main_query( $query ) {
	if ( is_admin() || ! $query->is_main_query() ) {
		return;
	}

	if ( $query->is_singular || $query->is_404 ) {
		// A post opens in its own language, even with `?lang=` in the URL.
		$query->set( 'lang', '' );
		return;
	}

	if ( '' !== $query->get( 'lang' ) ) {
		lang_maybe_filter_sticky_posts( $query );
		return;
	}

	// A term archive lists the posts in the language of the term.
	$term_language = lang_get_queried_term_language( $query );

	if ( $term_language ) {
		$query->set( 'lang', $term_language );
		return;
	}

	if ( wp_is_serving_rest_request() ) {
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
	lang_maybe_filter_sticky_posts( $query );
}

/**
 * Filters the sticky posts of the home page by the languages of the main query.
 *
 * @since n.e.x.t
 *
 * @param WP_Query $query Main query.
 */
function lang_maybe_filter_sticky_posts( $query ) {
	if ( $query->is_home ) {
		lang_sticky_posts_languages( lang_parse_query_languages( $query->get( 'lang' ) ) );
		add_filter( 'option_sticky_posts', 'lang_filter_sticky_posts' );
	}
}

/**
 * Stores or returns the languages the sticky posts are filtered by.
 *
 * @since n.e.x.t
 * @access private
 *
 * @param string[]|null|false $languages Languages to store, or false to read them.
 * @return string[]|null Locales, or null for every language.
 */
function lang_sticky_posts_languages( $languages = false ) {
	static $stored = null;

	if ( false !== $languages ) {
		$stored = $languages;
	}

	return $stored;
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

	if ( ! $sticky ) {
		return $sticky;
	}

	$languages = lang_sticky_posts_languages();

	if ( null === $languages ) {
		return $sticky;
	}

	_prime_post_caches( $sticky, false, false );

	return array_values(
		array_filter(
			$sticky,
			static function ( $post_id ) use ( $languages ) {
				$post = get_post( $post_id );

				return $post && ( ! lang_is_translatable_post_type( $post->post_type ) || in_array( lang_get_post_language( $post ), $languages, true ) );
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
 * @param string   $where WHERE clause.
 * @param WP_Query $query Query.
 * @return string
 */
function lang_posts_where( $where, $query ) {
	global $wpdb;

	$locales = lang_parse_query_languages( $query->get( 'lang' ) );

	if ( null === $locales || ! lang_is_storage_ready() ) {
		return $where;
	}

	if ( ! $locales ) {
		// No valid language asked for: no results, like an unknown term.
		return $where . ' AND 1=0';
	}

	// Posts the backfill has not reached yet are in the default language.
	if ( in_array( lang_get_default_language(), $locales, true ) ) {
		$locales[] = '';
	}

	$condition = $wpdb->prepare(
		"{$wpdb->posts}.post_locale IN (" . implode( ', ', array_fill( 0, count( $locales ), '%s' ) ) . ')',
		$locales
	);

	// Post types without languages stay in mixed queries (`any`, menus of several types).
	$others = lang_get_untranslatable_queried_post_types( $query );

	if ( $others ) {
		$condition = '(' . $condition . $wpdb->prepare(
			" OR {$wpdb->posts}.post_type IN (" . implode( ', ', array_fill( 0, count( $others ), '%s' ) ) . ')',
			$others
		) . ')';
	}

	return $where . ' AND ' . $condition;
}
add_filter( 'posts_where', 'lang_posts_where', 10, 2 );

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

	if ( 'any' === $post_type ) {
		$post_type = get_post_types( array( 'exclude_from_search' => false ) );
	} elseif ( empty( $post_type ) ) {
		// WP_Query's own default.
		$post_type = $query->is_search ? get_post_types( array( 'exclude_from_search' => false ) ) : 'post';
	}

	return array_values( array_diff( (array) $post_type, lang_get_translatable_post_types() ) );
}

/**
 * Lists the current language in Query Loop blocks that do not inherit the main query.
 *
 * @since n.e.x.t
 *
 * @param array    $query Query vars of the block.
 * @param WP_Block $block Block instance.
 * @return array
 */
function lang_filter_query_loop( $query, $block ) {
	if ( isset( $query['lang'] ) ) {
		return $query;
	}

	$language = isset( $block->context['query']['language'] ) ? $block->context['query']['language'] : '';

	$query['lang'] = $language ? $language : lang_get_current_language();

	return $query;
}
add_filter( 'query_loop_block_query_vars', 'lang_filter_query_loop', 10, 2 );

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
add_action( 'rest_api_init', 'lang_register_rest_collection_params' );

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
		'description' => __( 'Limit results to posts in one or more languages.', 'lang' ),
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

/**
 * Returns the language of the term of a term archive query, before the query runs.
 *
 * @since n.e.x.t
 *
 * @param WP_Query $query Query.
 * @return string Locale, or an empty string when the query is not a term
 *                archive of a translatable taxonomy.
 */
function lang_get_queried_term_language( $query ) {
	if ( ! $query->is_category && ! $query->is_tag && ! $query->is_tax ) {
		return '';
	}

	$queries = $query->tax_query instanceof WP_Tax_Query ? $query->tax_query->queries : array();

	foreach ( $queries as $tax_query ) {
		if ( ! is_array( $tax_query ) || empty( $tax_query['taxonomy'] ) || ! lang_is_translatable_taxonomy( $tax_query['taxonomy'] ) ) {
			continue;
		}

		$field = isset( $tax_query['field'] ) ? $tax_query['field'] : 'term_id';
		$terms = (array) $tax_query['terms'];
		$term  = $terms ? get_term_by( $field, reset( $terms ), $tax_query['taxonomy'] ) : false;

		if ( $term instanceof WP_Term ) {
			return (string) lang_get_term_language( $term );
		}
	}

	return '';
}
