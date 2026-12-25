<?php
/**
 * Content of the site outside posts: templates, template parts, synced
 * patterns, navigation and classic menus.
 *
 * Templates, parts, patterns and navigation are blocks, translated like the
 * ones of a post: the texts in the bindings, or a block per language. They
 * have no translated fields, URL or status, so they are not among the
 * translatable post types.
 *
 * Links of a menu to a post or a term follow the language on their own.
 *
 * @package Lang
 */

defined( 'ABSPATH' ) || exit;

/**
 * Returns the post types in which only the blocks are translated.
 *
 * @since n.e.x.t
 *
 * @return string[]
 */
function lang_get_block_post_types() {
	/**
	 * Filters the post types in which only the blocks are translated.
	 *
	 * They have no translated title, URL or status.
	 *
	 * @since n.e.x.t
	 *
	 * @param string[] $post_types Post types.
	 */
	return array_values( (array) apply_filters( 'lang_block_post_types', array( 'wp_template', 'wp_template_part', 'wp_block', 'wp_navigation' ) ) );
}

/**
 * Returns the labels of the dynamic blocks that can be translated.
 *
 * They are attributes without markup. An empty translation shows the source.
 *
 * @since n.e.x.t
 *
 * @return array<string, string[]> Attributes keyed by block name. The first one is the main one.
 */
function lang_get_block_labels() {
	return array(
		'core/navigation-link'              => array( 'label' ),
		'core/navigation-submenu'           => array( 'label' ),
		'core/home-link'                    => array( 'label' ),
		'core/search'                       => array( 'label', 'placeholder', 'buttonText' ),
		'core/read-more'                    => array( 'content' ),
		'core/post-excerpt'                 => array( 'moreText' ),
		'core/post-navigation-link'         => array( 'label' ),
		'core/query-pagination-next'        => array( 'label' ),
		'core/query-pagination-previous'    => array( 'label' ),
		'core/comments-pagination-next'     => array( 'label' ),
		'core/comments-pagination-previous' => array( 'label' ),
	);
}

/**
 * Lets the labels of the dynamic blocks have bindings.
 *
 * @since n.e.x.t
 *
 * @param string[] $attributes Attributes supported by WordPress.
 * @param string   $block_name Block name.
 * @return string[]
 */
function lang_support_label_bindings( $attributes, $block_name ) {
	$labels = lang_get_block_labels();

	return isset( $labels[ $block_name ] ) ? array_values( array_unique( array_merge( $attributes, $labels[ $block_name ] ) ) ) : $attributes;
}
add_filter( 'block_bindings_supported_attributes', 'lang_support_label_bindings', 10, 2 );

/**
 * Translates the links of the Navigation block to a post or a term.
 *
 * The URL is the one in the language being viewed. The label too, while it is
 * the title of the post or the name of the term.
 *
 * @since n.e.x.t
 *
 * @param array $block Parsed block.
 * @return array
 */
function lang_translate_navigation_link( $block ) {
	$is_link = in_array( $block['blockName'], array( 'core/navigation-link', 'core/navigation-submenu' ), true );

	if ( ! $is_link || empty( $block['attrs']['id'] ) || ! lang_has_language_context() ) {
		return $block;
	}

	$attrs = $block['attrs'];
	$kind  = isset( $attrs['kind'] ) ? $attrs['kind'] : '';
	$post  = 'taxonomy' === $kind ? null : get_post( (int) $attrs['id'] );
	$term  = 'taxonomy' === $kind ? lang_get_source_term( (int) $attrs['id'] ) : null;

	if ( $post && lang_is_translatable_post_type( $post->post_type ) ) {
		$url    = get_permalink( $post );
		$titles = array( $post->post_title, get_post_field( 'post_title', $post, 'display' ) );
		$title  = get_the_title( $post );
	} elseif ( $term ) {
		$url    = get_term_link( $term );
		$titles = array( $term->name );
		$title  = get_term( $term )->name;
	} else {
		return $block;
	}

	if ( is_string( $url ) ) {
		$fragment              = isset( $attrs['url'] ) ? (string) wp_parse_url( $attrs['url'], PHP_URL_FRAGMENT ) : '';
		$block['attrs']['url'] = $url . ( '' === $fragment ? '' : '#' . $fragment );
	}

	if ( isset( $attrs['label'] ) && in_array( html_entity_decode( $attrs['label'], ENT_QUOTES ), array_map( 'html_entity_decode', $titles ), true ) ) {
		$block['attrs']['label'] = $title;
	}

	return $block;
}
add_filter( 'render_block_data', 'lang_translate_navigation_link' );

/**
 * Translates the titles of the pages, for blocks that print them as they are stored.
 *
 * @internal
 *
 * @param WP_Post[] $pages Pages.
 * @return WP_Post[]
 */
function lang_translate_page_titles( $pages ) {
	return array_map(
		static function ( $page ) {
			$translation = lang_get_displayed_translation( $page );

			if ( $translation && '' !== $translation['title'] ) {
				$page             = clone $page;
				$page->post_title = $translation['title'];
			}

			return $page;
		},
		$pages
	);
}

/**
 * Translates the titles of the Page List block.
 *
 * @since n.e.x.t
 *
 * @param array $block Parsed block.
 * @return array
 */
function lang_start_page_list( $block ) {
	if ( 'core/page-list' === $block['blockName'] && lang_has_language_context() ) {
		add_filter( 'get_pages', 'lang_translate_page_titles' );
	}

	return $block;
}
add_filter( 'render_block_data', 'lang_start_page_list' );

/**
 * Stops translating the titles after the Page List block.
 *
 * @since n.e.x.t
 *
 * @param string $content Block content.
 * @return string
 */
function lang_end_page_list( $content ) {
	remove_filter( 'get_pages', 'lang_translate_page_titles' );

	return $content;
}
add_filter( 'render_block_core/page-list', 'lang_end_page_list' );

/**
 * Uses the label in the language being viewed in classic menus.
 *
 * An item without a label of its own has the title of the post or the term, which is translated already.
 *
 * @since n.e.x.t
 *
 * @param WP_Post $item Menu item.
 * @return WP_Post
 */
function lang_filter_nav_menu_item( $item ) {
	if ( ! isset( $item->ID, $item->title ) || ! lang_has_language_context() || lang_get_default_language() === lang_get_current_language() ) {
		return $item;
	}

	$label = (string) get_post_meta( $item->ID, lang_get_meta_key( 'post_title', lang_get_current_language() ), true );

	if ( '' !== $label ) {
		$item->title = $label;
	}

	return $item;
}
add_filter( 'wp_setup_nav_menu_item', 'lang_filter_nav_menu_item' );

/**
 * Adds the labels in the other languages to the items of Appearance → Menus.
 *
 * @since n.e.x.t
 *
 * @param string $item_id Menu item ID.
 */
function lang_render_nav_menu_item_fields( $item_id ) {
	foreach ( array_slice( lang_get_languages(), 1 ) as $locale ) {
		printf(
			'<p class="description description-wide"><label>%1$s<br /><input type="text" class="widefat" name="lang-menu-item-title[%2$s][%3$s]" value="%4$s" lang="%5$s" /></label></p>',
			/* translators: %s: Language name. */
			esc_html( sprintf( __( 'Navigation Label (%s)', 'lang' ), lang_get_short_language_name( $locale ) ) ),
			esc_attr( $item_id ),
			esc_attr( $locale ),
			esc_attr( (string) get_post_meta( (int) $item_id, lang_get_meta_key( 'post_title', $locale ), true ) ),
			esc_attr( lang_locale_to_tag( $locale ) )
		);
	}
}
add_action( 'wp_nav_menu_item_custom_fields', 'lang_render_nav_menu_item_fields' );

/**
 * Saves the labels in the other languages.
 *
 * @since n.e.x.t
 *
 * @param int $menu_id Menu ID.
 * @param int $item_id Menu item ID.
 */
function lang_save_nav_menu_item_fields( $menu_id, $item_id ) {
	if (
		! isset( $_POST['lang-menu-item-title'][ $item_id ], $_POST['update-nav-menu-nonce'] )
		|| ! is_array( $_POST['lang-menu-item-title'][ $item_id ] )
		|| ! wp_verify_nonce( sanitize_key( $_POST['update-nav-menu-nonce'] ), 'update-nav_menu' )
		|| ! current_user_can( 'edit_theme_options' )
	) {
		return;
	}

	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized below.
	foreach ( wp_unslash( $_POST['lang-menu-item-title'][ $item_id ] ) as $locale => $label ) {
		if ( ! lang_is_site_language( (string) $locale ) || ! is_string( $label ) ) {
			continue;
		}

		$label = trim( wp_kses_post( $label ) );

		if ( '' === $label ) {
			delete_post_meta( $item_id, lang_get_meta_key( 'post_title', $locale ) );
		} else {
			update_post_meta( $item_id, lang_get_meta_key( 'post_title', $locale ), wp_slash( $label ) );
		}
	}
}
add_action( 'wp_update_nav_menu_item', 'lang_save_nav_menu_item_fields', 10, 2 );
