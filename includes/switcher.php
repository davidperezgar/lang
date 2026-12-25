<?php
/**
 * Language switcher: links to the current page in every language, and the
 * Language Switcher block.
 *
 * @package Lang
 */

defined( 'ABSPATH' ) || exit;

/**
 * Returns the home page URL of a language.
 *
 * @since n.e.x.t
 *
 * @param string $locale Locale.
 * @return string
 */
function lang_get_home_url_for_language( $locale ) {
	return lang_get_url_for_language( home_url( '/' ), $locale );
}

/**
 * Returns the links of a language switcher for the page being viewed.
 *
 * On a single post or a term archive, each language links to the
 * translation. A language without the post, or without posts in the term,
 * links to its home page, or is left out with `hide_untranslated`. Other pages link to the same page in every language.
 *
 * Classic themes can print these links themselves:
 *
 *     foreach ( lang_get_switcher_links() as $link ) {
 *         printf( '<a href="%s" hreflang="%s">%s</a>', esc_url( $link['url'] ), esc_attr( $link['tag'] ), esc_html( $link['name'] ) );
 *     }
 *
 * @since n.e.x.t
 *
 * @param array $args {
 *     Optional. Arguments.
 *
 *     @type bool $hide_untranslated Leave out languages without a translation
 *                                   of the post. Default false.
 *     @type bool $hide_current      Leave out the language of the page. Default false.
 * }
 * @return array[] {
 *     Links in the order of the site languages.
 *
 *     @type string $locale  Locale.
 *     @type string $tag     BCP 47 language tag, for `hreflang` and `lang`.
 *     @type string $name    Name of the language, in that language.
 *     @type string $url     URL.
 *     @type bool   $current Whether it is the language of the page.
 * }
 */
function lang_get_switcher_links( $args = array() ) {
	$args = wp_parse_args(
		$args,
		array(
			'hide_untranslated' => false,
			'hide_current'      => false,
		)
	);

	$post = lang_get_queried_translatable_post();
	$term = $post ? null : lang_get_queried_translatable_term();
	$urls = array();

	if ( $post ) {
		$urls = lang_get_post_alternate_urls( $post );
	} elseif ( $term ) {
		$urls = lang_get_term_alternate_urls( $term );
	} elseif ( ! is_404() && ! is_singular() ) {
		// Another language can have fewer pages.
		$url = is_paged() ? get_pagenum_link( 1, false ) : lang_get_current_url();

		foreach ( lang_get_languages() as $locale ) {
			$urls[ $locale ] = lang_get_url_for_language( $url, $locale );
		}
	}

	$current = lang_get_page_language();
	$links   = array();

	foreach ( lang_get_languages() as $locale ) {
		$is_current = $locale === $current;

		if ( $is_current && $args['hide_current'] ) {
			continue;
		}

		if ( isset( $urls[ $locale ] ) ) {
			$url = $urls[ $locale ];
		} elseif ( $is_current ) {
			$url = lang_get_current_url();
		} elseif ( $args['hide_untranslated'] ) {
			continue;
		} else {
			$url = lang_get_home_url_for_language( $locale );
		}

		$links[] = array(
			'locale'  => $locale,
			'tag'     => lang_locale_to_tag( $locale ),
			'name'    => lang_get_short_language_name( $locale ),
			'url'     => $url,
			'current' => $is_current,
		);
	}

	/**
	 * Filters the links of the language switcher.
	 *
	 * @since n.e.x.t
	 *
	 * @param array[] $links Links.
	 * @param array   $args  Arguments.
	 */
	return (array) apply_filters( 'lang_switcher_links', $links, $args );
}

/**
 * Returns the name of a site language without its country, when no other one shares it.
 *
 * @since n.e.x.t
 *
 * @param string $locale Locale.
 * @return string `español` for `es_ES`, or `español (España)` if the site also has `es_MX`.
 */
function lang_get_short_language_name( $locale ) {
	$code = strtok( $locale, '_' );
	$name = lang_get_language_name( $locale );

	foreach ( lang_get_languages() as $other ) {
		if ( $other !== $locale && strtok( $other, '_' ) === $code ) {
			return $name;
		}
	}

	return (string) preg_replace( '/\s*\(.*\)$/', '', $name );
}

/**
 * Registers the Language Switcher block.
 *
 * @since n.e.x.t
 */
function lang_register_switcher_block() {
	$path = 'assets/js/language-switcher.js';

	wp_register_script(
		'lang-language-switcher-editor',
		plugins_url( $path, LANG_FILE ),
		array( 'wp-block-editor', 'wp-blocks', 'wp-components', 'wp-element', 'wp-hooks', 'wp-i18n', 'wp-server-side-render' ),
		LANG_VERSION . '.' . filemtime( LANG_DIR . $path ),
		true
	);
	wp_set_script_translations( 'lang-language-switcher-editor', 'lang' );

	register_block_type(
		LANG_DIR . 'blocks/language-switcher',
		array(
			'render_callback'       => 'lang_render_switcher_block',
			'editor_script_handles' => array( 'lang-language-switcher-editor' ),
		)
	);
}
add_action( 'init', 'lang_register_switcher_block' );

/**
 * Renders the Language Switcher block.
 *
 * @since n.e.x.t
 *
 * @param array $attributes Block attributes.
 * @return string
 */
function lang_render_switcher_block( $attributes ) {
	$links = lang_get_switcher_links(
		array(
			'hide_untranslated' => ! empty( $attributes['hideUntranslated'] ),
			'hide_current'      => isset( $attributes['showCurrent'] ) && ! $attributes['showCurrent'],
		)
	);

	if ( ! $links ) {
		return '';
	}

	$show_code = isset( $attributes['display'] ) && 'code' === $attributes['display'];
	$items     = '';

	foreach ( $links as $link ) {
		$label = $show_code ? strtoupper( strtok( $link['tag'], '-' ) ) : $link['name'];

		$items .= sprintf(
			'<li class="wp-block-lang-language-switcher__item%1$s"><a href="%2$s" hreflang="%3$s" lang="%3$s"%4$s%5$s>%6$s</a></li>',
			$link['current'] ? ' is-current' : '',
			esc_url( $link['url'] ),
			esc_attr( $link['tag'] ),
			$link['current'] ? ' aria-current="true"' : '',
			$show_code ? ' title="' . esc_attr( $link['name'] ) . '"' : '',
			esc_html( $label )
		);
	}

	return sprintf(
		'<ul %1$s>%2$s</ul>',
		get_block_wrapper_attributes( array( 'aria-label' => esc_attr__( 'Languages', 'lang' ) ) ),
		$items
	);
}

/**
 * Wraps the block in a list item inside the Navigation block.
 *
 * @since n.e.x.t
 *
 * @param string[] $blocks Block names.
 * @return string[]
 */
function lang_navigation_listable_blocks( $blocks ) {
	$blocks[] = 'lang/language-switcher';

	return $blocks;
}
add_filter( 'block_core_navigation_listable_blocks', 'lang_navigation_listable_blocks' );
