<?php
/**
 * Abilities API: lets AI agents and MCP clients read and create translations.
 *
 * Translating the text is not done here. An agent reads the source with
 * `lang/get-translation`, translates it and saves it with
 * `lang/save-translation`, or a plugin hooks `lang_translation_data` (for
 * example with the AI plugin's `ai/content-translation` ability).
 *
 * @package Lang
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers the ability category.
 */
function lang_register_ability_category() {
	wp_register_ability_category(
		'lang',
		array(
			'label'       => __( 'Languages', 'lang' ),
			'description' => __( 'Site languages and content translations.', 'lang' ),
		)
	);
}
add_action( 'wp_abilities_api_categories_init', 'lang_register_ability_category' );

/**
 * Registers the abilities.
 */
function lang_register_abilities() {
	$post_schema = array(
		'type'        => 'integer',
		'description' => __( 'Post ID. It is the same in every language.', 'lang' ),
	);

	$locale_schema = array(
		'type'        => 'string',
		'description' => __( 'One of the site languages, as a WordPress locale.', 'lang' ),
	);

	$readonly_meta = array(
		'public'      => true,
		'annotations' => array(
			'readonly'   => true,
			'idempotent' => true,
		),
	);

	wp_register_ability(
		'lang/get-languages',
		array(
			'label'               => __( 'Get site languages', 'lang' ),
			'description'         => __( 'Returns the content languages of the site as WordPress locales. The first one is the default language.', 'lang' ),
			'category'            => 'lang',
			'output_schema'       => array(
				'type'  => 'array',
				'items' => array( 'type' => 'string' ),
			),
			'execute_callback'    => 'lang_get_languages',
			'permission_callback' => static function () {
				return current_user_can( 'edit_posts' );
			},
			'meta'                => array(
				'public'      => true,
				'annotations' => array(
					'readonly'   => true,
					'idempotent' => true,
				),
			),
		)
	);

	wp_register_ability(
		'lang/get-translations',
		array(
			'label'               => __( 'Get post languages', 'lang' ),
			'description'         => __( 'Returns the source language of a post and the languages it is translated into.', 'lang' ),
			'category'            => 'lang',
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array( 'id' => $post_schema ),
				'required'             => array( 'id' ),
				'additionalProperties' => false,
			),
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'source'  => $locale_schema,
					'locales' => array(
						'type'  => 'array',
						'items' => array( 'type' => 'string' ),
					),
				),
			),
			'execute_callback'    => static function ( $input ) {
				return array(
					'source'  => lang_get_post_language( (int) $input['id'] ),
					'locales' => array_keys( lang_get_post_translations( (int) $input['id'] ) ),
				);
			},
			'permission_callback' => 'lang_rest_translation_permissions',
			'meta'                => $readonly_meta,
		)
	);

	wp_register_ability(
		'lang/get-translation',
		array(
			'label'               => __( 'Get a post in a language', 'lang' ),
			'description'         => __( 'Returns the title, excerpt, slug and content of a post in one of its languages, the source included.', 'lang' ),
			'category'            => 'lang',
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(
					'id'     => $post_schema,
					'locale' => $locale_schema,
				),
				'required'             => array( 'id', 'locale' ),
				'additionalProperties' => false,
			),
			'output_schema'       => lang_get_translation_schema(),
			'execute_callback'    => static function ( $input ) {
				$post = get_post( (int) $input['id'] );

				if ( ! lang_get_post_translation( $post, $input['locale'] ) ) {
					return new WP_Error( 'lang_no_translation', __( 'This post has no translation in that language.', 'lang' ) );
				}

				return lang_prepare_translation( $post, $input['locale'], true );
			},
			'permission_callback' => 'lang_rest_translation_permissions',
			'meta'                => $readonly_meta,
		)
	);

	$fields = lang_get_translation_schema()['properties'];
	unset( $fields['link'] );
	$fields['status']['enum'] = array( 'draft', 'publish' );

	wp_register_ability(
		'lang/save-translation',
		array(
			'label'               => __( 'Save a translation', 'lang' ),
			'description'         => __( 'Creates or updates the translation of a post. The translation has the status of the post: on a published post it is public at once, unless its status is "draft". A new translation written by AI, the default origin, is a draft until a person reviews it. Send the content translated, with the same blocks as the source.', 'lang' ),
			'category'            => 'lang',
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array_merge(
					array(
						'id'     => $post_schema,
						'locale' => $locale_schema,
					),
					$fields
				),
				'required'             => array( 'id', 'locale' ),
				'additionalProperties' => false,
			),
			'output_schema'       => lang_get_translation_schema(),
			'execute_callback'    => static function ( $input ) {
				$post   = get_post( (int) $input['id'] );
				$save   = lang_get_post_translation( $post, $input['locale'] ) ? 'lang_update_translation' : 'lang_create_translation';
				$data   = lang_get_translation_data( $input );

				// Agents call this. Only the texts have an origin.
				if ( ! isset( $data['origin'] ) && array_intersect_key( $data, array_flip( array( 'title', 'excerpt', 'content' ) ) ) ) {
					$data['origin'] = 'ai';
				}

				$result = $save( $post, $input['locale'], $data );

				return is_wp_error( $result ) ? $result : lang_prepare_translation( get_post( $post->ID ), $input['locale'], true );
			},
			'permission_callback' => 'lang_rest_translation_permissions',
			'meta'                => array(
				'public'      => true,
				'annotations' => array(
					'readonly'    => false,
					'destructive' => true,
					'idempotent'  => true,
				),
			),
		)
	);
}
add_action( 'wp_abilities_api_init', 'lang_register_abilities' );
