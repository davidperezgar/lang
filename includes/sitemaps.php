<?php
/**
 * Core sitemaps per language.
 *
 * With the directory or domain URL strategy, each language has its own
 * sitemap (`/es/wp-sitemap.xml` or the sitemap of the language's domain),
 * listing only the posts in that language. With the `none` strategy there is
 * one sitemap with every language. Every post with published translations
 * lists them as `xhtml:link` alternates, plus `x-default`.
 *
 * @package Lang
 */

/**
 * Whether each language has its own sitemap.
 *
 * @since n.e.x.t
 *
 * @return bool
 */
function lang_sitemaps_per_language() {
	return 'none' !== lang_get_url_strategy();
}

/**
 * Replaces the core sitemap renderer with one that supports language alternates.
 *
 * @since n.e.x.t
 *
 * @param WP_Sitemaps $sitemaps Sitemaps object.
 */
function lang_init_sitemaps( $sitemaps ) {
	require_once LANG_DIR . 'includes/class-lang-sitemaps-renderer.php';

	if ( get_class( $sitemaps->renderer ) === 'WP_Sitemaps_Renderer' ) {
		$sitemaps->renderer = new Lang_Sitemaps_Renderer();
	}
}
add_action( 'wp_sitemaps_init', 'lang_init_sitemaps' );

/**
 * Whether the sitemap renderer prints language alternates.
 *
 * @since n.e.x.t
 *
 * @return bool
 */
function lang_sitemaps_support_alternates() {
	$sitemaps = wp_sitemaps_get_server();

	return $sitemaps && $sitemaps->renderer instanceof Lang_Sitemaps_Renderer;
}

/**
 * Converts URLs keyed by locale to sitemap alternates keyed by hreflang, with
 * `x-default` for the default language.
 *
 * @since n.e.x.t
 *
 * @param array<string, string> $links URLs keyed by locale.
 * @return array<string, string> URLs keyed by hreflang. Empty with fewer than two languages.
 */
function lang_get_sitemap_alternates( array $links ) {
	if ( count( $links ) < 2 ) {
		return array();
	}

	$alternates = array();

	foreach ( lang_sort_by_language( $links ) as $locale => $url ) {
		$alternates[ lang_locale_to_tag( $locale ) ] = $url;
	}

	$default = lang_get_default_language();

	if ( isset( $links[ $default ] ) ) {
		$alternates['x-default'] = $links[ $default ];
	}

	return $alternates;
}

/**
 * Lists only the current language in the post sitemaps.
 *
 * @since n.e.x.t
 *
 * @param array  $args      WP_Query arguments.
 * @param string $post_type Post type.
 * @return array
 */
function lang_filter_sitemap_posts_query_args( $args, $post_type ) {
	if ( lang_sitemaps_per_language() && lang_is_translatable_post_type( $post_type ) ) {
		$args['lang'] = lang_get_current_language();
	}

	return $args;
}
add_filter( 'wp_sitemaps_posts_query_args', 'lang_filter_sitemap_posts_query_args', 10, 2 );

/**
 * Adds the published translations of a post to its sitemap entry.
 *
 * @since n.e.x.t
 *
 * @param array   $entry Sitemap entry.
 * @param WP_Post $post  Post.
 * @return array
 */
function lang_add_sitemap_post_alternates( $entry, $post ) {
	if ( ! lang_sitemaps_support_alternates() || ! lang_is_translatable_post_type( $post->post_type ) ) {
		return $entry;
	}

	$alternates = lang_get_sitemap_alternates( lang_get_post_alternate_urls( $post ) );

	if ( $alternates ) {
		$entry['alternates'] = $alternates;
	}

	return $entry;
}
add_filter( 'wp_sitemaps_posts_entry', 'lang_add_sitemap_post_alternates', 10, 2 );

/**
 * Adds the home page in every language to the home page entry.
 *
 * @since n.e.x.t
 *
 * @param array $entry Sitemap entry.
 * @return array
 */
function lang_add_sitemap_home_alternates( $entry ) {
	if ( ! lang_sitemaps_support_alternates() || ! lang_sitemaps_per_language() ) {
		return $entry;
	}

	$links = array();

	foreach ( lang_get_languages() as $locale ) {
		$links[ $locale ] = lang_get_url_for_language( $entry['loc'], $locale );
	}

	$alternates = lang_get_sitemap_alternates( $links );

	if ( $alternates ) {
		$entry['alternates'] = $alternates;
	}

	return $entry;
}
add_filter( 'wp_sitemaps_posts_show_on_front_entry', 'lang_add_sitemap_home_alternates' );

/**
 * Lists the sitemap of every language prefix in robots.txt.
 *
 * Only the directory strategy needs this: robots.txt is served from the root,
 * and each language domain serves its own robots.txt.
 *
 * @since n.e.x.t
 *
 * @param string $output    robots.txt output.
 * @param bool   $is_public Whether the site is public.
 * @return string
 */
function lang_add_sitemaps_to_robots( $output, $is_public ) {
	$sitemaps = wp_sitemaps_get_server();

	if ( ! $is_public || ! $sitemaps || ! $sitemaps->sitemaps_enabled() || 'directory' !== lang_get_url_strategy() ) {
		return $output;
	}

	$index = $sitemaps->index->get_index_url();

	foreach ( lang_get_languages() as $locale ) {
		$url = lang_get_url_for_language( $index, $locale );

		if ( false === strpos( $output, 'Sitemap: ' . esc_url( $url ) . "\n" ) ) {
			$output .= 'Sitemap: ' . esc_url( $url ) . "\n";
		}
	}

	return $output;
}
add_filter( 'robots_txt', 'lang_add_sitemaps_to_robots', 1, 2 );

/**
 * Lists only the current language in the term sitemaps, or every language
 * with the `none` strategy.
 *
 * @since n.e.x.t
 *
 * @param array  $args     get_terms() arguments.
 * @param string $taxonomy Taxonomy.
 * @return array
 */
function lang_filter_sitemap_terms_query_args( $args, $taxonomy ) {
	if ( lang_is_translatable_taxonomy( $taxonomy ) ) {
		$args['lang'] = lang_sitemaps_per_language() ? lang_get_current_language() : '';
	}

	return $args;
}
add_filter( 'wp_sitemaps_taxonomies_query_args', 'lang_filter_sitemap_terms_query_args', 10, 2 );

/**
 * Adds the translations of a term to its sitemap entry.
 *
 * @since n.e.x.t
 *
 * @param array  $entry    Sitemap entry.
 * @param int    $term_id  Term ID.
 * @param string $taxonomy Taxonomy.
 * @return array
 */
function lang_add_sitemap_term_alternates( $entry, $term_id, $taxonomy ) {
	if ( ! lang_sitemaps_support_alternates() || ! lang_is_translatable_taxonomy( $taxonomy ) ) {
		return $entry;
	}

	$alternates = lang_get_sitemap_alternates( lang_get_term_alternate_urls( get_term( $term_id, $taxonomy ) ) );

	if ( $alternates ) {
		$entry['alternates'] = $alternates;
	}

	return $entry;
}
add_filter( 'wp_sitemaps_taxonomies_entry', 'lang_add_sitemap_term_alternates', 10, 3 );
