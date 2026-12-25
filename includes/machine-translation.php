<?php
/**
 * Machine translation.
 *
 * Lang does not translate by itself. The `lang_translator` filter gives it a
 * translator: the Content Translation of the AI plugin when it is active, or
 * the service of any other plugin. The block editor uses it to fill in what is
 * not translated.
 *
 * @package Lang
 */

defined( 'ABSPATH' ) || exit;

/**
 * Returns the translator of the site.
 *
 * @since n.e.x.t
 *
 * @return array{name: string, origin: string, batch: int, callback: callable}|null Null when there is none.
 */
function lang_get_translator() {
	$defaults   = array(
		'name'   => '',
		'origin' => 'service',
		'batch'  => 20,
	);
	$translator = null;

	if ( function_exists( 'wp_has_ability' ) && wp_has_ability( 'ai/content-translation' ) ) {
		$translator = array(
			'name'     => __( 'AI', 'lang' ),
			'origin'   => 'ai',
			'batch'    => 1,
			'callback' => 'lang_translate_texts_with_ai',
		);
	}

	/**
	 * Filters the translator of the site.
	 *
	 * @since n.e.x.t
	 *
	 * @param array|null $translator {
	 *     Translator, or null for none.
	 *
	 *     @type string   $name     Name, for "Translate with %s".
	 *     @type string   $origin   Origin of its translations: `ai` or `service`. Default `service`.
	 *     @type int      $batch    Texts that it translates in one request, up to 50. Default 20.
	 *     @type callable $callback Receives an array of texts, which can have inline HTML, the target locale, the
	 *                              source locale and the post. Returns the translations in the same order, or a WP_Error.
	 * }
	 */
	$translator = apply_filters( 'lang_translator', $translator );

	if ( ! is_array( $translator ) || empty( $translator['callback'] ) || ! is_callable( $translator['callback'] ) ) {
		return null;
	}

	$translator          = array_merge( $defaults, $translator );
	$translator['batch'] = min( 50, max( 1, (int) $translator['batch'] ) );

	return $translator;
}

/**
 * Translates some texts of a post. Nothing is saved.
 *
 * @since n.e.x.t
 *
 * @param string[]    $texts  Texts, which can have inline HTML.
 * @param string      $locale Target language.
 * @param int|WP_Post $post   Post ID or object.
 * @return string[]|WP_Error Translations, in the same order.
 */
function lang_translate_texts( array $texts, $locale, $post ) {
	$post       = get_post( $post );
	$translator = lang_get_translator();

	if ( ! $translator ) {
		return new WP_Error( 'lang_no_translator', __( 'There is no translation service on this site.', 'lang' ), array( 'status' => 501 ) );
	}

	if ( ! $post || ! lang_is_site_language( $locale ) ) {
		return new WP_Error( 'lang_invalid_language', __( 'The language is not one of the site languages.', 'lang' ), array( 'status' => 400 ) );
	}

	$texts  = array_values( $texts );
	$source = in_array( $post->post_type, lang_get_block_post_types(), true ) ? lang_get_fallback_language() : lang_get_post_language( $post );
	$result = $texts ? call_user_func( $translator['callback'], $texts, $locale, $source, $post ) : array();

	if ( is_wp_error( $result ) ) {
		return $result;
	}

	if ( ! is_array( $result ) || count( $result ) !== count( $texts ) || array_filter( $result, 'is_string' ) !== $result ) {
		return new WP_Error( 'lang_translator_failed', __( 'The translation service did not return every text.', 'lang' ), array( 'status' => 502 ) );
	}

	return array_map( 'wp_kses_post', array_values( $result ) );
}

/**
 * Translates texts with the ability of the AI plugin.
 *
 * @since n.e.x.t
 *
 * @param string[] $texts  Texts.
 * @param string   $locale Target language.
 * @param string   $source Source language. The ability detects it.
 * @param WP_Post  $post   Post.
 * @return string[]|WP_Error
 */
function lang_translate_texts_with_ai( $texts, $locale, $source, $post ) {
	$ability = wp_get_ability( 'ai/content-translation' );
	$result  = array();

	foreach ( $texts as $text ) {
		$translation = $ability->execute(
			array(
				'post_id'         => $post->ID,
				'content'         => $text,
				'target_language' => strtolower( lang_locale_to_tag( $locale ) ),
			)
		);

		if ( is_wp_error( $translation ) ) {
			return $translation;
		}

		$result[] = $translation;
	}

	return $result;
}

/**
 * Adds the languages of the site to the ones that the AI plugin translates into.
 *
 * Its list has the most common ones.
 *
 * @since n.e.x.t
 *
 * @param mixed $languages Names keyed by lowercase language tag.
 * @return mixed
 */
function lang_add_ai_languages( $languages ) {
	if ( ! is_array( $languages ) ) {
		return $languages;
	}

	foreach ( lang_get_languages() as $locale ) {
		$languages += array( strtolower( lang_locale_to_tag( $locale ) ) => lang_get_language_name( $locale ) );
	}

	return $languages;
}
add_filter( 'wpai_content_translation_languages', 'lang_add_ai_languages' );

/**
 * Registers the route that the editor uses.
 *
 * @since n.e.x.t
 */
function lang_register_translate_route() {
	register_rest_route(
		'lang/v1',
		'/posts/(?P<id>[\d]+)/translate',
		array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => static function ( WP_REST_Request $request ) {
				return rest_ensure_response( lang_translate_texts( $request['texts'], $request['locale'], (int) $request['id'] ) );
			},
			'permission_callback' => static function ( WP_REST_Request $request ) {
				$post = get_post( (int) $request['id'] );

				if ( $post && in_array( $post->post_type, lang_get_block_post_types(), true ) ) {
					return current_user_can( 'edit_post', $post->ID );
				}

				return lang_rest_translation_permissions( $request );
			},
			'args'                => array(
				'id'     => array(
					'description' => __( 'Post ID.', 'lang' ),
					'type'        => 'integer',
				),
				'locale' => array(
					'description' => __( 'Language to translate into.', 'lang' ),
					'type'        => 'string',
					'enum'        => lang_get_languages(),
					'required'    => true,
				),
				'texts'  => array(
					'description' => __( 'Texts to translate. They can have inline HTML.', 'lang' ),
					'type'        => 'array',
					'items'       => array( 'type' => 'string' ),
					'minItems'    => 1,
					'maxItems'    => 50,
					'required'    => true,
				),
			),
		)
	);
}
add_action( 'rest_api_init', 'lang_register_translate_route' );
