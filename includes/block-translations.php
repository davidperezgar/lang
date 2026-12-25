<?php
/**
 * Translations of the text of a block, with Block Bindings.
 *
 * The markup of a block is in the source language. The translations of its
 * attributes are in the bindings of the block:
 *
 *     <!-- wp:paragraph {"metadata":{"bindings":{"content":{
 *         "source":"lang/translations","args":{"values":{"es_ES":"Hola"}}
 *     }}}} -->
 *     <p>Hello</p>
 *     <!-- /wp:paragraph -->
 *
 * Without the plugin, or without a translation, the block shows its markup.
 *
 * Two more keys of the block metadata say how a block behaves:
 *
 * - `languages`: a list of locales. The block only exists in them. Its markup
 *   is in the source language, or in the first locale when the source is not
 *   in the list.
 * - `translatable`: false when the text is the same in every language. Only
 *   the editor uses it, to not ask for a translation.
 *
 * @package Lang
 */

defined( 'ABSPATH' ) || exit;

/**
 * Name of the bindings source.
 *
 * @since n.e.x.t
 */
const LANG_BINDINGS_SOURCE = 'lang/translations';

/**
 * Registers the bindings source.
 *
 * @since n.e.x.t
 */
function lang_register_bindings_source() {
	register_block_bindings_source(
		LANG_BINDINGS_SOURCE,
		array(
			'label'              => __( 'Translations', 'lang' ),
			'uses_context'       => array( 'postId' ),
			'get_value_callback' => 'lang_get_bound_value',
		)
	);
}
add_action( 'init', 'lang_register_bindings_source' );

/**
 * Returns the translation of an attribute of a block that is being rendered.
 *
 * @since n.e.x.t
 *
 * @param array    $args      Arguments of the binding.
 * @param WP_Block $block     Block.
 * @param string   $attribute Attribute name.
 * @return string|int|null Value, or null to keep the markup.
 */
function lang_get_bound_value( $args, $block, $attribute = '' ) {
	$locale = lang_get_rendered_language( isset( $block->context['postId'] ) ? (int) $block->context['postId'] : 0 );
	$value  = isset( $args['values'][ $locale ] ) ? $args['values'][ $locale ] : null;
	$labels = lang_get_block_labels();

	// A dynamic block without its label may not be rendered.
	if ( '' === $value && isset( $labels[ $block->name ] ) && in_array( $attribute, $labels[ $block->name ], true ) ) {
		return null;
	}

	return is_string( $value ) || is_int( $value ) ? $value : null;
}

/**
 * Returns the language in which blocks are rendered.
 *
 * All the blocks of a post are in the same language as its title: the current
 * one if the post has it, else the source.
 *
 * @since n.e.x.t
 *
 * @param int $post_id Post that has the blocks, or 0 for the blocks of a template.
 * @return string Locale.
 */
function lang_get_rendered_language( $post_id ) {
	$locale = $post_id ? lang_get_displayed_post_language( $post_id ) : null;

	if ( $locale ) {
		return $locale;
	}

	return lang_has_language_context() ? lang_get_current_language() : lang_get_default_language();
}

/**
 * Does not render the blocks that do not exist in the current language.
 *
 * @since n.e.x.t
 *
 * @param string|null   $pre_render   Content to return instead of rendering the block.
 * @param array         $parsed_block Parsed block.
 * @param WP_Block|null $parent_block Parent block.
 * @return string|null
 */
function lang_skip_blocks_of_other_languages( $pre_render, $parsed_block, $parent_block = null ) {
	$languages = null === $pre_render ? lang_get_block_languages( $parsed_block ) : array();

	if ( ! $languages ) {
		return $pre_render;
	}

	$post_id = $parent_block && isset( $parent_block->context['postId'] ) ? $parent_block->context['postId'] : get_the_ID();

	return in_array( lang_get_rendered_language( (int) $post_id ), $languages, true ) ? $pre_render : '';
}
add_filter( 'pre_render_block', 'lang_skip_blocks_of_other_languages', 10, 3 );

/**
 * Returns the attributes of a block type that can be translated.
 *
 * Only the ones that this version of WordPress can bind.
 *
 * @since n.e.x.t
 *
 * @param string|null $block_name Block name.
 * @return string[]
 */
function lang_get_translatable_block_attributes( $block_name ) {
	$attributes = array(
		'core/paragraph' => array( 'content' ),
		'core/heading'   => array( 'content' ),
		'core/list-item' => array( 'content' ),
		'core/button'    => array( 'text', 'url' ),
		// Without the ID, the class and the srcset would be those of the source image.
		'core/image'     => array( 'id', 'url', 'alt', 'title', 'caption' ),
	);
	$attributes = array_merge( $attributes, lang_get_block_labels() );

	// The links to a post or a term get their URL on their own. See lang_translate_navigation_link().
	foreach ( array( 'core/navigation-link', 'core/navigation-submenu' ) as $link ) {
		$attributes[ $link ][] = 'url';
	}

	/**
	 * Filters the attributes of a block type that can be translated.
	 *
	 * WordPress also has to support their bindings. See the
	 * `block_bindings_supported_attributes` filter of core.
	 *
	 * @since n.e.x.t
	 *
	 * @param string[] $attributes Attribute names.
	 * @param string   $block_name Block name.
	 */
	$translatable = (array) apply_filters( 'lang_translatable_block_attributes', isset( $attributes[ $block_name ] ) ? $attributes[ $block_name ] : array(), (string) $block_name );

	return $translatable ? array_values( array_intersect( $translatable, get_block_bindings_supported_attributes( $block_name ) ) ) : array();
}

/**
 * Returns the attributes of a parsed block that can hold translations.
 *
 * An attribute has one binding at most, so the ones bound to something else
 * are left out. So are all of them in a block with pattern overrides.
 *
 * @internal
 *
 * @param array $block Parsed block.
 * @return string[]
 */
function lang_get_free_block_attributes( $block ) {
	$bindings = isset( $block['attrs']['metadata']['bindings'] ) ? (array) $block['attrs']['metadata']['bindings'] : array();

	if ( isset( $bindings['__default'] ) ) {
		return array();
	}

	return array_values(
		array_filter(
			lang_get_translatable_block_attributes( $block['blockName'] ),
			static function ( $attribute ) use ( $bindings ) {
				return ! isset( $bindings[ $attribute ] ) || lang_is_translation_binding( $bindings[ $attribute ] );
			}
		)
	);
}

/**
 * Whether a binding holds translations.
 *
 * @internal
 *
 * @param mixed $binding Binding.
 * @return bool
 */
function lang_is_translation_binding( $binding ) {
	return isset( $binding['source'] ) && LANG_BINDINGS_SOURCE === $binding['source'];
}

/**
 * Returns the only languages in which a block exists.
 *
 * @since n.e.x.t
 *
 * @param array $block Parsed block.
 * @return string[] Locales, or an empty array when it is in every language.
 */
function lang_get_block_languages( $block ) {
	$languages = isset( $block['attrs']['metadata']['languages'] ) ? $block['attrs']['metadata']['languages'] : array();

	return is_array( $languages ) ? array_values( array_filter( $languages, 'lang_is_valid_locale' ) ) : array();
}

/**
 * Whether a block exists in a language.
 *
 * @internal
 *
 * @param array  $block  Parsed block.
 * @param string $locale Locale.
 * @return bool
 */
function lang_is_block_in_language( $block, $locale ) {
	$languages = lang_get_block_languages( $block );

	return ! $languages || in_array( $locale, $languages, true );
}

/**
 * Returns the language of the markup of a block.
 *
 * @internal
 *
 * @param array  $block  Parsed block.
 * @param string $source Source language of the post.
 * @return string Locale.
 */
function lang_get_block_markup_language( $block, $source ) {
	return lang_is_block_in_language( $block, $source ) ? $source : lang_get_block_languages( $block )[0];
}

/**
 * Returns the translations of the attributes of a block in a language.
 *
 * @internal
 *
 * @param array  $block  Parsed block.
 * @param string $locale Locale.
 * @return array<string, string|int> Values keyed by attribute.
 */
function lang_get_block_translation( $block, $locale ) {
	$values = array();

	foreach ( lang_get_free_block_attributes( $block ) as $attribute ) {
		$value = isset( $block['attrs']['metadata']['bindings'][ $attribute ]['args']['values'][ $locale ] ) ? $block['attrs']['metadata']['bindings'][ $attribute ]['args']['values'][ $locale ] : null;

		if ( is_string( $value ) || is_int( $value ) ) {
			$values[ $attribute ] = $value;
		}
	}

	return $values;
}

/**
 * Stores or removes the translation of an attribute of a block.
 *
 * @internal
 *
 * @param array           $block     Parsed block.
 * @param string          $attribute Attribute.
 * @param string          $locale    Locale.
 * @param string|int|null $value     Translation, or null to remove it.
 * @return array
 */
function lang_set_block_translation( $block, $attribute, $locale, $value ) {
	if ( null !== $value ) {
		$block['attrs']['metadata']['bindings'][ $attribute ]['source']                    = LANG_BINDINGS_SOURCE;
		$block['attrs']['metadata']['bindings'][ $attribute ]['args']['values'][ $locale ] = $value;
		unset( $block['attrs']['metadata']['translatable'] );

		return $block;
	}

	if ( ! isset( $block['attrs']['metadata']['bindings'][ $attribute ]['args']['values'][ $locale ] ) ) {
		return $block;
	}

	unset( $block['attrs']['metadata']['bindings'][ $attribute ]['args']['values'][ $locale ] );

	if ( ! $block['attrs']['metadata']['bindings'][ $attribute ]['args']['values'] ) {
		unset( $block['attrs']['metadata']['bindings'][ $attribute ] );
	}

	return lang_remove_empty_metadata( $block );
}

/**
 * Removes the metadata of a block when there is nothing left in it.
 *
 * @internal
 *
 * @param array $block Parsed block.
 * @return array
 */
function lang_remove_empty_metadata( $block ) {
	if ( empty( $block['attrs']['metadata']['bindings'] ) ) {
		unset( $block['attrs']['metadata']['bindings'] );
	}

	if ( empty( $block['attrs']['metadata'] ) ) {
		unset( $block['attrs']['metadata'] );
	}

	return $block;
}

/**
 * Removes from a block everything that this plugin stores in its metadata.
 *
 * @internal
 *
 * @param array $block Parsed block.
 * @return array
 */
function lang_remove_language_metadata( $block ) {
	if ( ! isset( $block['attrs']['metadata'] ) || ! is_array( $block['attrs']['metadata'] ) ) {
		return $block;
	}

	unset( $block['attrs']['metadata']['languages'], $block['attrs']['metadata']['translatable'] );

	if ( isset( $block['attrs']['metadata']['bindings'] ) ) {
		$block['attrs']['metadata']['bindings'] = array_filter(
			(array) $block['attrs']['metadata']['bindings'],
			static function ( $binding ) {
				return ! lang_is_translation_binding( $binding );
			}
		);
	}

	return lang_remove_empty_metadata( $block );
}

/**
 * Returns the definition of an attribute of a block type.
 *
 * @internal
 *
 * @param string $block_name Block name.
 * @param string $attribute  Attribute.
 * @return array
 */
function lang_get_block_attribute_definition( $block_name, $attribute ) {
	$block_type = WP_Block_Type_Registry::get_instance()->get_registered( $block_name );

	return array_merge(
		array(
			'source'    => '',
			'selector'  => '',
			'attribute' => '',
		),
		isset( $block_type->attributes[ $attribute ] ) ? $block_type->attributes[ $attribute ] : array()
	);
}

/**
 * Returns the value of an attribute of a parsed block, from its markup if it is there.
 *
 * @internal
 *
 * @param array  $block     Parsed block.
 * @param string $attribute Attribute.
 * @return mixed Value, or null when the block does not have it.
 */
function lang_get_block_value( $block, $attribute ) {
	$definition = lang_get_block_attribute_definition( $block['blockName'], $attribute );

	if ( ! $definition['source'] ) {
		return isset( $block['attrs'][ $attribute ] ) ? $block['attrs'][ $attribute ] : null;
	}

	$html = isset( $block['innerContent'][0] ) && is_string( $block['innerContent'][0] ) ? Lang_Block_HTML::find( $block['innerContent'][0], $definition['selector'] ) : null;

	if ( ! $html ) {
		return null;
	}

	if ( 'attribute' === $definition['source'] ) {
		$value = $html->get_attribute( $definition['attribute'] );

		return true === $value ? '' : $value;
	}

	return $html->get_inner_html();
}

/**
 * Changes the value of an attribute of a parsed block that already has it.
 *
 * @internal
 *
 * @param array      $block     Parsed block.
 * @param string     $attribute Attribute.
 * @param string|int $value     Value.
 * @return array
 */
function lang_set_block_value( $block, $attribute, $value ) {
	$definition = lang_get_block_attribute_definition( $block['blockName'], $attribute );
	$markup     = isset( $block['innerContent'][0] ) && is_string( $block['innerContent'][0] ) ? $block['innerContent'][0] : '';

	if ( ! $definition['source'] ) {
		$block['attrs'][ $attribute ] = $value;

		if ( 'core/image' === $block['blockName'] && 'id' === $attribute ) {
			$markup = preg_replace( '/\bwp-image-\d+\b/', 'wp-image-' . (int) $value, $markup, 1 );
		}
	} else {
		$html = Lang_Block_HTML::find( $markup, $definition['selector'] );

		if ( $html && 'attribute' === $definition['source'] ) {
			$html->set_attribute( $definition['attribute'], (string) $value );
			$markup = $html->get_updated_html();
		} elseif ( $html ) {
			$markup = $html->replace_inner_html( (string) $value );
		}
	}

	if ( $block['innerContent'] && is_string( $block['innerContent'][0] ) ) {
		$block['innerContent'][0] = $markup;
		$block['innerHTML']       = implode( '', array_filter( $block['innerContent'], 'is_string' ) );
	}

	return $block;
}

/**
 * Returns what a block has besides the attributes that can be translated.
 *
 * Two blocks with the same result only differ in translatable attributes.
 *
 * @internal
 *
 * @param array $block Parsed block.
 * @return array Attributes and markup, without the inner blocks.
 */
function lang_get_untranslatable_parts( $block ) {
	foreach ( lang_get_free_block_attributes( $block ) as $attribute ) {
		if ( null !== lang_get_block_value( $block, $attribute ) ) {
			$block = lang_set_block_value( $block, $attribute, 0 );
		}
	}

	$block = lang_remove_language_metadata( $block );
	ksort( $block['attrs'] );

	return array( $block['attrs'], trim( preg_replace( '/\s+/', ' ', $block['innerHTML'] ) ) );
}

/**
 * Puts a block in a language: its translated values go to the markup.
 *
 * @internal
 *
 * @param array  $block  Parsed block.
 * @param string $locale Locale.
 * @return array
 */
function lang_apply_block_translation( $block, $locale ) {
	foreach ( lang_get_block_translation( $block, $locale ) as $attribute => $value ) {
		$definition = lang_get_block_attribute_definition( $block['blockName'], $attribute );

		// Like core when it renders a binding.
		if ( in_array( $definition['source'], array( 'html', 'rich-text' ), true ) ) {
			$value = wp_kses_post( $value );
		}

		$block = lang_set_block_value( $block, $attribute, $value );
	}

	return lang_remove_language_metadata( $block );
}
