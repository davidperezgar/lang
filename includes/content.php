<?php
/**
 * Languages inside the post content.
 *
 * Blocks are shared by every language unless they are inside a
 * `lang/variants` block, which holds one `lang/variant` per language:
 *
 *     <!-- wp:lang/variants -->
 *     <!-- wp:lang/variant {"locale":"en_US"} -->
 *     <!-- wp:paragraph --><p>Hello</p><!-- /wp:paragraph -->
 *     <!-- /wp:lang/variant -->
 *     <!-- wp:lang/variant {"locale":"es_ES"} -->
 *     <!-- wp:paragraph --><p>Hola</p><!-- /wp:paragraph -->
 *     <!-- /wp:lang/variant -->
 *     <!-- /wp:lang/variants -->
 *
 * The front end renders the variant of the current language, or the one in the
 * source language when there is none.
 *
 * @package Lang
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers the blocks.
 *
 * @since n.e.x.t
 */
function lang_register_blocks() {
	register_block_type(
		'lang/variants',
		array(
			'api_version'       => 3,
			'title'             => __( 'Translated content', 'lang' ),
			'category'          => 'design',
			'uses_context'      => array( 'postId' ),
			'supports'          => array(
				'html'      => false,
				'className' => false,
			),
			'skip_inner_blocks' => true,
			'render_callback'   => 'lang_render_variants_block',
		)
	);

	register_block_type(
		'lang/variant',
		array(
			'api_version' => 3,
			'title'       => __( 'Language', 'lang' ),
			'category'    => 'design',
			'parent'      => array( 'lang/variants' ),
			'attributes'  => array(
				'locale' => array( 'type' => 'string' ),
			),
			'supports'    => array(
				'html'      => false,
				'inserter'  => false,
				'reusable'  => false,
				'className' => false,
			),
		)
	);
}
add_action( 'init', 'lang_register_blocks' );

/**
 * Picks the variant to show.
 *
 * @since n.e.x.t
 *
 * @param string[] $locales Locale of each variant.
 * @param string   $locale  Language asked for.
 * @param string   $source  Source language.
 * @return int|null Index of the variant, or null when there are none.
 */
function lang_pick_variant( array $locales, $locale, $source ) {
	foreach ( array( $locale, $source ) as $candidate ) {
		$index = array_search( $candidate, $locales, true );

		if ( false !== $index ) {
			return $index;
		}
	}

	return $locales ? 0 : null;
}

/**
 * Renders the variant of the current language.
 *
 * @since n.e.x.t
 *
 * @param array    $attributes Attributes.
 * @param string   $content    Content, empty because the inner blocks are not rendered before.
 * @param WP_Block $block      Block.
 * @return string
 */
function lang_render_variants_block( $attributes, $content, $block ) {
	$variants = array();
	$locales  = array();

	foreach ( $block->inner_blocks as $inner_block ) {
		if ( 'lang/variant' === $inner_block->name ) {
			$variants[] = $inner_block;
			$locales[]  = isset( $inner_block->attributes['locale'] ) ? $inner_block->attributes['locale'] : '';
		}
	}

	$post_id = isset( $block->context['postId'] ) ? (int) $block->context['postId'] : (int) get_the_ID();
	$source  = $post_id ? lang_get_post_language( $post_id ) : null;
	$source  = $source ? $source : lang_get_default_language();
	$index   = lang_pick_variant( $locales, lang_has_language_context() ? lang_get_current_language() : $source, $source );

	return null === $index ? '' : $variants[ $index ]->render();
}

/**
 * Whether a parsed block is only the white space between two blocks.
 *
 * @internal
 *
 * @param array $block Parsed block.
 * @return bool
 */
function lang_is_blank_block( $block ) {
	return null === $block['blockName'] && '' === trim( $block['innerHTML'] );
}

/**
 * Removes the white space between blocks from a list of parsed blocks.
 *
 * @internal
 *
 * @param array[] $blocks Parsed blocks.
 * @return array[]
 */
function lang_remove_blank_blocks( array $blocks ) {
	return array_values(
		array_filter(
			$blocks,
			static function ( $block ) {
				return ! lang_is_blank_block( $block );
			}
		)
	);
}

/**
 * Returns the variants of a parsed `lang/variants` block.
 *
 * @internal
 *
 * @param array $block Parsed block.
 * @return array<string, array[]> Inner blocks keyed by locale.
 */
function lang_get_block_variants( $block ) {
	$variants = array();

	foreach ( $block['innerBlocks'] as $variant ) {
		if ( 'lang/variant' === $variant['blockName'] && isset( $variant['attrs']['locale'] ) ) {
			$variants[ $variant['attrs']['locale'] ] = lang_remove_blank_blocks( $variant['innerBlocks'] );
		}
	}

	return $variants;
}

/**
 * Builds a parsed block that holds other blocks and no markup of its own.
 *
 * @internal
 *
 * @param string  $name         Block name.
 * @param array   $attrs        Attributes.
 * @param array[] $inner_blocks Inner blocks.
 * @return array
 */
function lang_build_wrapper_block( $name, $attrs, array $inner_blocks ) {
	$inner_content = array( "\n" );

	foreach ( array_values( $inner_blocks ) as $index => $inner_block ) {
		if ( $index ) {
			$inner_content[] = "\n\n";
		}

		$inner_content[] = null;
	}

	$inner_content[] = "\n";

	return array(
		'blockName'    => $name,
		'attrs'        => $attrs,
		'innerBlocks'  => array_values( $inner_blocks ),
		'innerHTML'    => implode( '', array_filter( $inner_content, 'is_string' ) ),
		'innerContent' => $inner_content,
	);
}

/**
 * Builds a parsed `lang/variants` block.
 *
 * @internal
 *
 * @param array<string, array[]> $variants Inner blocks keyed by locale.
 * @return array
 */
function lang_build_variants_block( array $variants ) {
	$blocks = array();

	foreach ( $variants as $locale => $inner_blocks ) {
		$blocks[] = lang_build_wrapper_block( 'lang/variant', array( 'locale' => $locale ), $inner_blocks );
	}

	return lang_build_wrapper_block( 'lang/variants', array(), $blocks );
}

/**
 * Replaces each `lang/variants` block of a list, at any depth, with other blocks.
 *
 * @internal
 *
 * @param array[]  $blocks  Parsed blocks.
 * @param callable $replace Receives a parsed `lang/variants` block and returns a list of blocks.
 * @return array[]
 */
function lang_replace_variants_blocks( array $blocks, $replace ) {
	$result = array();

	foreach ( $blocks as $block ) {
		if ( 'lang/variants' === $block['blockName'] ) {
			array_push( $result, ...$replace( $block ) );
			continue;
		}

		if ( $block['innerBlocks'] ) {
			$inner_blocks  = array();
			$inner_content = array();
			$index         = 0;

			// A variant can hold several blocks, so the placeholders are built again.
			foreach ( $block['innerContent'] as $chunk ) {
				if ( is_string( $chunk ) ) {
					$inner_content[] = $chunk;
					continue;
				}

				foreach ( lang_replace_variants_blocks( array( $block['innerBlocks'][ $index ] ), $replace ) as $inner_block ) {
					$inner_blocks[]  = $inner_block;
					$inner_content[] = null;
				}

				++$index;
			}

			$block['innerBlocks']  = $inner_blocks;
			$block['innerContent'] = $inner_content;
		}

		$result[] = $block;
	}

	return $result;
}

/**
 * Whether some content has blocks with variants.
 *
 * @since n.e.x.t
 *
 * @param string $content Block markup.
 * @return bool
 */
function lang_has_variants( $content ) {
	return has_block( 'lang/variants', (string) $content );
}

/**
 * Returns the content of a post in one language, without the `lang/variants` blocks.
 *
 * Blocks without a variant in that language are in the source language.
 *
 * @since n.e.x.t
 *
 * @param int|WP_Post $post   Post ID or object.
 * @param string      $locale Locale.
 * @return string Block markup, not rendered.
 */
function lang_get_post_content( $post, $locale ) {
	$post = get_post( $post );

	if ( ! $post || ! lang_has_variants( $post->post_content ) ) {
		return $post ? $post->post_content : '';
	}

	$source = lang_get_post_language( $post );

	return serialize_blocks(
		lang_replace_variants_blocks(
			parse_blocks( $post->post_content ),
			static function ( $block ) use ( $locale, $source ) {
				$variants = lang_get_block_variants( $block );
				$index    = lang_pick_variant( array_map( 'strval', array_keys( $variants ) ), $locale, $source );

				return null === $index ? array() : array_values( $variants )[ $index ];
			}
		)
	);
}

/**
 * Removes the variants in one language from some content.
 *
 * A block left with a single variant becomes a shared block again.
 *
 * @since n.e.x.t
 *
 * @param string $content Block markup.
 * @param string $locale  Locale.
 * @return string
 */
function lang_remove_variants( $content, $locale ) {
	if ( ! lang_has_variants( $content ) ) {
		return $content;
	}

	return serialize_blocks(
		lang_replace_variants_blocks(
			parse_blocks( $content ),
			static function ( $block ) use ( $locale ) {
				$variants = lang_get_block_variants( $block );

				if ( ! isset( $variants[ $locale ] ) ) {
					return array( $block );
				}

				unset( $variants[ $locale ] );

				return count( $variants ) < 2 ? ( $variants ? reset( $variants ) : array() ) : array( lang_build_variants_block( $variants ) );
			}
		)
	);
}

/**
 * Adds a translation to the content of a post.
 *
 * Compares the translated content with the source, block by block. Blocks
 * that are equal stay shared. Blocks that differ get a variant in the target
 * language, as deep as possible: in a group with ten blocks, only the ones
 * that changed.
 *
 * Both contents need the same blocks in the same order.
 *
 * @since n.e.x.t
 *
 * @param string $content    Content of the post, which can have variants.
 * @param string $translated Whole content in the target language, without variants.
 * @param string $source     Source language.
 * @param string $locale     Target language.
 * @return string|WP_Error
 */
function lang_merge_content( $content, $translated, $source, $locale ) {
	$blocks = lang_merge_blocks( parse_blocks( $content ), lang_remove_blank_blocks( parse_blocks( $translated ) ), $source, $locale, true );

	if ( null === $blocks ) {
		return new WP_Error( 'lang_content_mismatch', __( 'The translated content must have the same blocks as the source, in the same order.', 'lang' ), array( 'status' => 400 ) );
	}

	return serialize_blocks( $blocks );
}

/**
 * Merges a list of translated blocks into a list of source blocks.
 *
 * @internal
 *
 * @param array[] $blocks     Parsed blocks of the post.
 * @param array[] $translated Parsed blocks in the target language.
 * @param string  $source     Source language.
 * @param string  $locale     Target language.
 * @param bool    $can_wrap   Whether a `lang/variants` block is allowed at this level.
 * @return array[]|null Blocks, or null when the lists do not match.
 */
function lang_merge_blocks( array $blocks, array $translated, $source, $locale, $can_wrap ) {
	$result = array();
	$offset = 0;

	foreach ( $blocks as $block ) {
		if ( lang_is_blank_block( $block ) ) {
			$result[] = $block;
			continue;
		}

		if ( 'lang/variants' === $block['blockName'] ) {
			$variants = lang_get_block_variants( $block );
			$index    = lang_pick_variant( array_map( 'strval', array_keys( $variants ) ), $source, $source );
			$original = null === $index ? array() : array_values( $variants )[ $index ];
			$slice    = array_slice( $translated, $offset, count( $original ) );
			$offset  += count( $original );

			if ( wp_list_pluck( $slice, 'blockName' ) !== wp_list_pluck( $original, 'blockName' ) ) {
				return null;
			}

			unset( $variants[ $locale ] );

			if ( serialize_blocks( $slice ) !== serialize_blocks( $original ) ) {
				$variants[ $locale ] = $slice;
			}

			if ( count( $variants ) < 2 ) {
				array_push( $result, ...$original );
			} else {
				$result[] = lang_build_variants_block( $variants );
			}

			continue;
		}

		if ( ! isset( $translated[ $offset ] ) || $translated[ $offset ]['blockName'] !== $block['blockName'] ) {
			return null;
		}

		$translation = $translated[ $offset ];
		++$offset;

		$merged = lang_merge_block( $block, $translation, $source, $locale );

		if ( null === $merged ) {
			if ( ! $can_wrap || lang_has_variants( serialize_block( $block ) ) ) {
				return null;
			}

			$merged = lang_build_variants_block(
				array(
					$source => array( $block ),
					$locale => array( $translation ),
				)
			);
		}

		$result[] = $merged;
	}

	return count( $translated ) === $offset ? $result : null;
}

/**
 * Merges a translated block into its source block, without wrapping it.
 *
 * @internal
 *
 * @param array  $block       Parsed block of the post.
 * @param array  $translation Parsed block in the target language.
 * @param string $source      Source language.
 * @param string $locale      Target language.
 * @return array|null Block, or null when the block itself differs.
 */
function lang_merge_block( $block, $translation, $source, $locale ) {
	if ( serialize_block( $block ) === serialize_block( $translation ) ) {
		return $block;
	}

	if ( ! $block['innerBlocks'] || $block['attrs'] !== $translation['attrs'] ) {
		return null;
	}

	$markup = static function ( $parsed ) {
		return preg_replace( '/\s+/', ' ', implode( '', array_filter( $parsed['innerContent'], 'is_string' ) ) );
	};

	if ( trim( $markup( $block ) ) !== trim( $markup( $translation ) ) ) {
		return null;
	}

	/**
	 * Filters the blocks that can have `lang/variants` blocks directly inside.
	 *
	 * A difference inside any other block, such as an item of a list, makes a
	 * variant of the whole block.
	 *
	 * @since n.e.x.t
	 *
	 * @param string[] $parents Block names.
	 */
	$parents      = (array) apply_filters( 'lang_variants_parent_blocks', array( 'core/group', 'core/column', 'core/cover', 'core/media-text', 'core/details' ) );
	$inner_blocks = lang_merge_blocks( $block['innerBlocks'], $translation['innerBlocks'], $source, $locale, in_array( $block['blockName'], $parents, true ) );

	// The placeholders of the markup only fit the same number of blocks.
	if ( null === $inner_blocks || count( $inner_blocks ) !== count( $block['innerBlocks'] ) ) {
		return null;
	}

	$block['innerBlocks'] = $inner_blocks;

	return $block;
}
