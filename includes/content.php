<?php
/**
 * Languages inside the post content.
 *
 * Blocks are shared by every language. The translations of their text are in
 * their bindings: see block-translations.php.
 *
 * When a language needs other blocks, or a block does not support bindings (a
 * table), a `lang/variants` block holds one `lang/variant` per language:
 *
 *     <!-- wp:lang/variants -->
 *     <!-- wp:lang/variant {"locale":"en_US"} -->
 *     <!-- wp:table -->...<!-- /wp:table -->
 *     <!-- /wp:lang/variant -->
 *     <!-- wp:lang/variant {"locale":"es_ES"} -->
 *     <!-- wp:table -->...<!-- /wp:table -->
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

	$post_id = isset( $block->context['postId'] ) ? (int) $block->context['postId'] : 0;
	$source  = $post_id ? lang_get_post_language( $post_id ) : null;
	$index   = lang_pick_variant( $locales, lang_get_rendered_language( $post_id ), $source ? $source : lang_get_default_language() );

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
 * Replaces each block of a list, at any depth, with other blocks.
 *
 * @internal
 *
 * @param array[]  $blocks  Parsed blocks.
 * @param callable $replace Receives a parsed block and returns a list of blocks.
 *                          Their inner blocks are replaced afterwards.
 * @return array[]
 */
function lang_replace_blocks( array $blocks, $replace ) {
	$result = array();

	foreach ( $blocks as $original ) {
		foreach ( $replace( $original ) as $block ) {
			if ( $block['innerBlocks'] ) {
				$inner_blocks  = array();
				$inner_content = array();
				$index         = 0;

				// The number of blocks can change, so the placeholders are built again.
				foreach ( $block['innerContent'] as $chunk ) {
					if ( is_string( $chunk ) ) {
						$inner_content[] = $chunk;
						continue;
					}

					foreach ( lang_replace_blocks( array( $block['innerBlocks'][ $index ] ), $replace ) as $inner_block ) {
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
 * Whether some content can have more than one language.
 *
 * A quick check of the text, without parsing the blocks.
 *
 * @since n.e.x.t
 *
 * @param string $content Block markup.
 * @return bool
 */
function lang_is_multilingual_content( $content ) {
	return lang_has_variants( $content ) || false !== strpos( $content, '"' . LANG_BINDINGS_SOURCE . '"' ) || false !== strpos( $content, '"languages":[' );
}

/**
 * Returns the languages that some content has blocks or translated text in.
 *
 * @since n.e.x.t
 *
 * @param string $content Block markup.
 * @return string[] Locales. Does not include the source language, unless a block names it.
 */
function lang_get_content_languages( $content ) {
	static $cache = array();

	if ( ! lang_is_multilingual_content( $content ) ) {
		return array();
	}

	$key = md5( $content );

	if ( ! isset( $cache[ $key ] ) ) {
		$languages = array();

		lang_replace_blocks(
			parse_blocks( $content ),
			static function ( $block ) use ( &$languages ) {
				$languages = array_merge( $languages, lang_get_block_languages( $block ) );

				if ( 'lang/variants' === $block['blockName'] ) {
					$languages = array_merge( $languages, array_keys( lang_get_block_variants( $block ) ) );
				}

				foreach ( lang_get_free_block_attributes( $block ) as $attribute ) {
					if ( isset( $block['attrs']['metadata']['bindings'][ $attribute ]['args']['values'] ) ) {
						$languages = array_merge( $languages, array_keys( (array) $block['attrs']['metadata']['bindings'][ $attribute ]['args']['values'] ) );
					}
				}

				return array( $block );
			}
		);

		// Enough for the posts of a page, without growing in long processes.
		$cache         = array_slice( $cache, -50, null, true );
		$cache[ $key ] = array_values( array_unique( array_filter( $languages, 'lang_is_valid_locale' ) ) );
	}

	return $cache[ $key ];
}

/**
 * Returns the content of a post in one language.
 *
 * What has no translation is in the source language. The blocks that do not
 * exist in the language are left out.
 *
 * @since n.e.x.t
 *
 * @param int|WP_Post $post   Post ID or object.
 * @param string      $locale Locale.
 * @return string Content, not rendered.
 */
function lang_get_post_content( $post, $locale ) {
	$post = get_post( $post );

	return $post ? lang_get_provider( $post )->get_content( $post, $locale ) : '';
}

/**
 * Returns some content with several languages in one of them, as plain blocks.
 *
 * @since n.e.x.t
 *
 * @param string $content Block markup.
 * @param string $locale  Locale.
 * @param string $source  Source language.
 * @return string Block markup, not rendered.
 */
function lang_get_content_in_language( $content, $locale, $source ) {
	if ( ! lang_is_multilingual_content( $content ) ) {
		return $content;
	}

	$replace = static function ( $block ) use ( &$replace, $locale, $source ) {
		if ( ! lang_is_block_in_language( $block, $locale ) ) {
			return array();
		}

		if ( 'lang/variants' !== $block['blockName'] ) {
			return array( lang_apply_block_translation( $block, $locale ) );
		}

		$variants = lang_get_block_variants( $block );
		$index    = lang_pick_variant( array_map( 'strval', array_keys( $variants ) ), $locale, $source );
		$blocks   = array();

		foreach ( null === $index ? array() : array_values( $variants )[ $index ] as $inner_block ) {
			array_push( $blocks, ...$replace( $inner_block ) );
		}

		return $blocks;
	};

	return serialize_blocks( lang_replace_blocks( parse_blocks( $content ), $replace ) );
}

/**
 * Removes the translated text in one language from a list of blocks.
 *
 * @internal
 *
 * @param array[] $blocks Parsed blocks.
 * @param string  $locale Locale.
 * @return array[]
 */
function lang_remove_block_translations( array $blocks, $locale ) {
	return lang_replace_blocks(
		$blocks,
		static function ( $block ) use ( $locale ) {
			foreach ( lang_get_free_block_attributes( $block ) as $attribute ) {
				$block = lang_set_block_translation( $block, $attribute, $locale, null );
			}

			return array( $block );
		}
	);
}

/**
 * Removes a translation from some content.
 *
 * Removes the translated text, the variants and the blocks that only exist in
 * that language. A block left with a single variant becomes a shared block again.
 *
 * @since n.e.x.t
 *
 * @param string $content Block markup.
 * @param string $locale  Locale.
 * @param string $source  Source language.
 * @return string
 */
function lang_remove_content_translation( $content, $locale, $source ) {
	if ( ! in_array( $locale, lang_get_content_languages( $content ), true ) ) {
		return $content;
	}

	$blocks = lang_replace_blocks(
		parse_blocks( $content ),
		static function ( $block ) use ( $locale, $source ) {
			$languages = lang_get_block_languages( $block );

			if ( in_array( $locale, $languages, true ) ) {
				$languages = array_values( array_diff( $languages, array( $locale ) ) );

				if ( ! $languages ) {
					return array();
				}

				$was_in = lang_get_block_markup_language( $block, $source );

				$block['attrs']['metadata']['languages'] = $languages;

				// The markup was in the language that is removed.
				if ( $was_in === $locale ) {
					$markup_language = lang_get_block_markup_language( $block, $source );

					foreach ( lang_get_block_translation( $block, $markup_language ) as $attribute => $value ) {
						$block = lang_set_block_translation( lang_set_block_value( $block, $attribute, $value ), $attribute, $markup_language, null );
					}
				}
			}

			if ( 'lang/variants' !== $block['blockName'] ) {
				return array( $block );
			}

			$variants = lang_get_block_variants( $block );

			if ( ! isset( $variants[ $locale ] ) ) {
				return array( $block );
			}

			unset( $variants[ $locale ] );

			return count( $variants ) < 2 ? ( $variants ? reset( $variants ) : array() ) : array( lang_build_variants_block( $variants ) );
		}
	);

	return serialize_blocks( lang_remove_block_translations( $blocks, $locale ) );
}

/**
 * Adds a translation to the content of a post.
 *
 * Compares the translated content with the post, block by block. Blocks that
 * are equal stay shared. When only the text differs, the translation goes to
 * the bindings of the block. When anything else differs, the block gets a
 * variant in the target language, as deep as possible: in a group with ten
 * blocks, only the ones that changed.
 *
 * The translated content needs the same blocks as the post has in the target
 * language or in the source language, in the same order. Both are what
 * lang_get_post_content() returns.
 *
 * @since n.e.x.t
 *
 * @param string $content    Content of the post, with all its languages.
 * @param string $translated Whole content in the target language.
 * @param string $source     Source language.
 * @param string $locale     Target language.
 * @return string|WP_Error
 */
function lang_merge_content( $content, $translated, $source, $locale ) {
	$blocks     = parse_blocks( $content );
	$translated = lang_remove_blank_blocks( parse_blocks( $translated ) );

	foreach ( array( $locale, $source ) as $layout ) {
		$merged = lang_merge_blocks( $blocks, $translated, $source, $locale, $layout, true );

		if ( null !== $merged ) {
			return serialize_blocks( $merged );
		}
	}

	return new WP_Error( 'lang_content_mismatch', __( 'The translated content must have the same blocks as the source, in the same order.', 'lang' ), array( 'status' => 400 ) );
}

/**
 * Merges a list of translated blocks into a list of blocks of the post.
 *
 * @internal
 *
 * @param array[] $blocks     Parsed blocks of the post.
 * @param array[] $translated Parsed blocks in the target language.
 * @param string  $source     Source language.
 * @param string  $locale     Target language.
 * @param string  $layout     Language whose blocks the translation has: the target or the source.
 * @param bool    $can_wrap   Whether a `lang/variants` block is allowed at this level.
 * @return array[]|null Blocks, or null when the lists do not match.
 */
function lang_merge_blocks( array $blocks, array $translated, $source, $locale, $layout, $can_wrap ) {
	$result = array();
	$offset = 0;

	foreach ( $blocks as $block ) {
		if ( lang_is_blank_block( $block ) || ! lang_is_block_in_language( $block, $layout ) ) {
			$result[] = $block;
			continue;
		}

		if ( 'lang/variants' === $block['blockName'] ) {
			$variants = lang_get_block_variants( $block );
			$index    = lang_pick_variant( array_map( 'strval', array_keys( $variants ) ), $layout, $source );
			$expected = null === $index ? array() : array_values( $variants )[ $index ];
			$slice    = array_slice( $translated, $offset, count( $expected ) );
			$offset  += count( $expected );

			if ( wp_list_pluck( $slice, 'blockName' ) !== wp_list_pluck( $expected, 'blockName' ) ) {
				return null;
			}

			array_push( $result, ...lang_merge_variants( $variants, $slice, $source, $locale, $layout ) );
			continue;
		}

		if ( ! isset( $translated[ $offset ] ) || $translated[ $offset ]['blockName'] !== $block['blockName'] ) {
			return null;
		}

		$translation = $translated[ $offset ];
		++$offset;

		// In the layout of the source, the block may not exist in the target language.
		if ( ! lang_is_block_in_language( $block, $locale ) ) {
			$result[] = $block;
			continue;
		}

		$merged = lang_merge_block( $block, $translation, $source, $locale, $layout );

		if ( null === $merged ) {
			if ( ! $can_wrap || lang_get_block_languages( $block ) || lang_has_variants( serialize_block( $block ) ) ) {
				return null;
			}

			$merged = lang_build_variants_block(
				array(
					$source => lang_remove_block_translations( array( $block ), $locale ),
					$locale => array( $translation ),
				)
			);
		}

		$result[] = $merged;
	}

	return count( $translated ) === $offset ? $result : null;
}

/**
 * Merges translated blocks into the variants of a block.
 *
 * @internal
 *
 * @param array<string, array[]> $variants    Inner blocks of each variant, keyed by locale.
 * @param array[]                $translation Parsed blocks in the target language.
 * @param string                 $source      Source language.
 * @param string                 $locale      Target language.
 * @param string                 $layout      Language whose blocks the translation has.
 * @return array[] A `lang/variants` block, or the shared blocks when only one variant is left.
 */
function lang_merge_variants( array $variants, array $translation, $source, $locale, $layout ) {
	unset( $variants[ $locale ] );

	$locales = array_map( 'strval', array_keys( $variants ) );
	$index   = lang_pick_variant( $locales, $source, $source );
	$merged  = null;

	if ( null !== $index ) {
		$original = $variants[ $locales[ $index ] ];
		$merged   = lang_merge_blocks( $original, $translation, $source, $locale, $layout, false );

		$variants[ $locales[ $index ] ] = null === $merged ? lang_remove_block_translations( $original, $locale ) : $merged;
	}

	if ( null === $merged ) {
		$variants[ $locale ] = $translation;
	}

	return count( $variants ) < 2 ? reset( $variants ) : array( lang_build_variants_block( $variants ) );
}

/**
 * Merges a translated block into a block of the post, without wrapping it.
 *
 * @internal
 *
 * @param array  $block       Parsed block of the post.
 * @param array  $translation Parsed block in the target language.
 * @param string $source      Source language.
 * @param string $locale      Target language.
 * @param string $layout      Language whose blocks the translation has.
 * @return array|null Block, or null when more than the text differs.
 */
function lang_merge_block( $block, $translation, $source, $locale, $layout ) {
	$is_markup_language = lang_get_block_markup_language( $block, $source ) === $locale;

	// Nobody else uses the markup of a block that only exists in this language.
	if ( $is_markup_language && array( $locale ) === lang_get_block_languages( $block ) ) {
		$translation['attrs']['metadata']['languages'] = array( $locale );

		return $translation;
	}

	if ( lang_get_untranslatable_parts( $block ) !== lang_get_untranslatable_parts( $translation ) ) {
		return null;
	}

	if ( $block['innerBlocks'] || $translation['innerBlocks'] ) {
		/**
		 * Filters the blocks that can have `lang/variants` blocks directly inside.
		 *
		 * When a block inside any other one needs a variant, the variant is of
		 * the whole outer block.
		 *
		 * @since n.e.x.t
		 *
		 * @param string[] $parents Block names.
		 */
		$parents      = (array) apply_filters( 'lang_variants_parent_blocks', array( 'core/group', 'core/column', 'core/cover', 'core/media-text', 'core/details' ) );
		$inner_blocks = lang_merge_blocks( $block['innerBlocks'], $translation['innerBlocks'], $source, $locale, $layout, in_array( $block['blockName'], $parents, true ) );

		// The placeholders of the markup only fit the same number of blocks.
		if ( null === $inner_blocks || count( $inner_blocks ) !== count( $block['innerBlocks'] ) ) {
			return null;
		}

		$block['innerBlocks'] = $inner_blocks;
	}

	foreach ( lang_get_free_block_attributes( $block ) as $attribute ) {
		$value = lang_get_block_value( $translation, $attribute );

		if ( null === $value ) {
			continue;
		}

		if ( $is_markup_language ) {
			$block = lang_set_block_translation( lang_set_block_value( $block, $attribute, $value ), $attribute, $locale, null );
		} else {
			$block = lang_set_block_translation( $block, $attribute, $locale, lang_get_block_value( $block, $attribute ) === $value ? null : $value );
		}
	}

	return $block;
}
