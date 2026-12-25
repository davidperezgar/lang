<?php
/**
 * Search and order in the translated fields.
 *
 * Core searches in the title, the excerpt and the content of the post. The
 * texts of the blocks are in the content in every language, but the translated
 * title and excerpt, and the content without blocks, are in post meta.
 *
 * @package Lang
 */

defined( 'ABSPATH' ) || exit;

/**
 * Searches also in the translated fields.
 *
 * In the languages of the query, or in all of them.
 *
 * @since n.e.x.t
 *
 * @param string   $search Search conditions.
 * @param WP_Query $query  Query.
 * @return string
 */
function lang_filter_posts_search( $search, $query ) {
	global $wpdb;

	if ( '' === (string) $search || count( lang_get_languages() ) < 2 ) {
		return $search;
	}

	$pattern = '/\(' . preg_quote( $wpdb->posts, '/' ) . "\.(post_title|post_excerpt|post_content) (NOT LIKE|LIKE) ('(?:[^'\\\\]|\\\\.)*')\)/s";

	if ( ! preg_match_all( $pattern, $search, $matches ) ) {
		return $search;
	}

	// Each term is searched once in the fields that core searches in.
	$columns = array_values( array_unique( $matches[1] ) );
	$found   = preg_replace_callback(
		$pattern,
		static function ( $condition ) use ( $wpdb, $columns, $query ) {
			if ( $condition[1] !== $columns[0] ) {
				return $condition[0];
			}

			$ids = lang_get_translated_fields_subquery( $columns, $condition[3], $query );

			return 'LIKE' === $condition[2]
				? "( {$condition[0]} OR {$wpdb->posts}.ID IN ( $ids ) )"
				: "( {$condition[0]} AND {$wpdb->posts}.ID NOT IN ( $ids ) )";
		},
		$search
	);

	return null === $found ? $search : $found;
}
add_filter( 'posts_search', 'lang_filter_posts_search', 10, 2 );

/**
 * Orders the results by the translated titles too.
 *
 * @since n.e.x.t
 *
 * @param string   $orderby Order of the results.
 * @param WP_Query $query   Query.
 * @return string
 */
function lang_filter_posts_search_orderby( $orderby, $query ) {
	global $wpdb;

	if ( '' === (string) $orderby || count( lang_get_languages() ) < 2 ) {
		return $orderby;
	}

	$found = preg_replace_callback(
		'/' . preg_quote( $wpdb->posts, '/' ) . "\.post_title LIKE ('(?:[^'\\\\]|\\\\.)*')/s",
		static function ( $condition ) use ( $wpdb, $query ) {
			return "( {$condition[0]} OR {$wpdb->posts}.ID IN ( " . lang_get_translated_fields_subquery( array( 'post_title' ), $condition[1], $query ) . ' ) )';
		},
		$orderby
	);

	return null === $found ? $orderby : $found;
}
add_filter( 'posts_search_orderby', 'lang_filter_posts_search_orderby', 10, 2 );

/**
 * Builds a query for the posts with a text in their translated fields.
 *
 * @internal
 *
 * @param string[] $fields Fields: `post_title`, `post_excerpt` and `post_content`.
 * @param string   $like   Pattern, quoted and escaped by WP_Query.
 * @param WP_Query $query  Query.
 * @return string SQL that returns post IDs.
 */
function lang_get_translated_fields_subquery( array $fields, $like, $query ) {
	global $wpdb;

	$locales = lang_parse_query_languages( $query->get( 'lang' ) );
	$keys    = array();

	foreach ( $locales ? $locales : lang_get_languages() as $locale ) {
		foreach ( $fields as $field ) {
			$keys[] = $wpdb->prepare( '%s', lang_get_meta_key( $field, $locale ) );
		}
	}

	$sql = "SELECT lang_text.post_id FROM {$wpdb->postmeta} lang_text WHERE lang_text.meta_key IN ( " . implode( ', ', $keys ) . " ) AND lang_text.meta_value LIKE $like";

	// Visitors do not find a post by a translation that is a draft.
	if ( ! is_user_logged_in() ) {
		$status = 'lang_text.meta_key';

		foreach ( $fields as $field ) {
			$status = "REPLACE( $status, '_$field', '_post_status' )";
		}

		$sql .= " AND NOT EXISTS ( SELECT 1 FROM {$wpdb->postmeta} lang_status WHERE lang_status.post_id = lang_text.post_id AND lang_status.meta_key = $status AND lang_status.meta_value = 'draft' )";
	}

	return $sql;
}

/**
 * Orders a list in one language by the title in that language.
 *
 * @since n.e.x.t
 *
 * @param string   $orderby Order.
 * @param WP_Query $query   Query.
 * @return string
 */
function lang_filter_posts_orderby( $orderby, $query ) {
	global $wpdb;

	$locales = lang_parse_query_languages( $query->get( 'lang' ) );

	if ( ! $locales || 1 !== count( $locales ) ) {
		return $orderby;
	}

	$title = $wpdb->prepare(
		"COALESCE( ( SELECT NULLIF( MAX( lang_title.meta_value ), '' ) FROM {$wpdb->postmeta} lang_title WHERE lang_title.post_id = {$wpdb->posts}.ID AND lang_title.meta_key = %s ), {$wpdb->posts}.post_title )",
		lang_get_meta_key( 'post_title', $locales[0] )
	);

	return (string) preg_replace( '/' . preg_quote( $wpdb->posts, '/' ) . '\.post_title(?= (ASC|DESC))/', $title, $orderby );
}
add_filter( 'posts_orderby', 'lang_filter_posts_orderby', 10, 2 );
