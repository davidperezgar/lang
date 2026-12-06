<?php
/**
 * Abilities API: lets AI agents and MCP clients read and create translations.
 *
 * Translating the text is not done here. An agent creates the draft with
 * `lang/create-translation` and fills it, or a plugin hooks
 * `lang_translation_postarr` (for example with the AI plugin's
 * `ai/content-translation` ability).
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
	$translations_schema = array(
		'type'                 => 'object',
		'description'          => __( 'Post IDs keyed by locale, including the post itself.', 'lang' ),
		'additionalProperties' => array( 'type' => 'integer' ),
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
			'label'               => __( 'Get post translations', 'lang' ),
			'description'         => __( 'Returns the language of a post and the IDs of its translations.', 'lang' ),
			'category'            => 'lang',
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(
					'post' => array(
						'type'        => 'integer',
						'description' => __( 'Post ID.', 'lang' ),
					),
				),
				'required'             => array( 'post' ),
				'additionalProperties' => false,
			),
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'locale'       => array( 'type' => 'string' ),
					'translations' => $translations_schema,
				),
			),
			'execute_callback'    => static function ( $input ) {
				$post = get_post( (int) $input['post'] );

				if ( ! $post || ! lang_is_translatable_post_type( $post->post_type ) ) {
					return new WP_Error( 'lang_invalid_post', __( 'Invalid post.', 'lang' ) );
				}

				return array(
					'locale'       => lang_get_post_language( $post ),
					'translations' => (object) lang_get_post_translations( $post ),
				);
			},
			'permission_callback' => static function ( $input ) {
				return current_user_can( 'read_post', (int) $input['post'] );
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
		'lang/create-translation',
		array(
			'label'               => __( 'Create a translation', 'lang' ),
			'description'         => __( 'Creates a draft translation of a post in another site language, linked to the source. The draft starts with the source content, still untranslated.', 'lang' ),
			'category'            => 'lang',
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(
					'post'   => array(
						'type'        => 'integer',
						'description' => __( 'ID of the post to translate.', 'lang' ),
					),
					'locale' => array(
						'type'        => 'string',
						'description' => __( 'Language of the translation, one of the site languages.', 'lang' ),
					),
				),
				'required'             => array( 'post', 'locale' ),
				'additionalProperties' => false,
			),
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'id'           => array( 'type' => 'integer' ),
					'locale'       => array( 'type' => 'string' ),
					'status'       => array( 'type' => 'string' ),
					'edit_link'    => array( 'type' => array( 'string', 'null' ) ),
					'group'        => array( 'type' => 'integer' ),
					'translations' => $translations_schema,
				),
			),
			'execute_callback'    => static function ( $input ) {
				$post_id = lang_create_translation( (int) $input['post'], (string) $input['locale'] );

				return is_wp_error( $post_id ) ? $post_id : lang_prepare_translation_result( $post_id );
			},
			'permission_callback' => static function ( $input ) {
				return lang_rest_create_translation_permissions( $input );
			},
			'meta'                => array(
				'public'      => true,
				'annotations' => array(
					'readonly'    => false,
					'destructive' => false,
					'idempotent'  => false,
				),
			),
		)
	);
}
add_action( 'wp_abilities_api_init', 'lang_register_abilities' );
