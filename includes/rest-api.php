<?php
/**
 * REST API.
 *
 * - `language` and `translations` fields on translatable post types
 *   (`/wp/v2/posts/<id>`, `/wp/v2/pages/<id>`, …). The block editor reads and
 *   saves them with the rest of the post.
 * - `POST /lang/v1/translations` creates a translation draft.
 *
 * @package Lang
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers the post fields.
 */
function lang_register_rest_fields() {
	foreach ( lang_get_translatable_post_types() as $post_type ) {
		register_rest_field(
			$post_type,
			'language',
			array(
				'get_callback'    => static function ( $data ) {
					return lang_get_post_language( $data['id'] );
				},
				'update_callback' => static function ( $value, $post ) {
					if ( lang_get_post_language( $post ) === $value && lang_post_has_explicit_language( $post ) ) {
						return true;
					}

					return lang_set_post_language( $post, $value );
				},
				'schema'          => array(
					'description' => __( 'Language of the post, as a WordPress locale.', 'lang' ),
					'type'        => 'string',
					'enum'        => lang_get_languages(),
					'context'     => array( 'view', 'edit', 'embed' ),
				),
			)
		);

		register_rest_field(
			$post_type,
			'translations',
			array(
				'get_callback'    => static function ( $data ) {
					return (object) lang_get_post_translations( $data['id'] );
				},
				'update_callback' => 'lang_rest_update_translations',
				'schema'          => array(
					'description'          => __( 'IDs of the post and its translations, keyed by locale.', 'lang' ),
					'type'                 => 'object',
					'additionalProperties' => array( 'type' => 'integer' ),
					'context'              => array( 'view', 'edit' ),
				),
			)
		);
	}
}
add_action( 'rest_api_init', 'lang_register_rest_fields' );

/**
 * Updates the translations of a post from the REST API.
 *
 * The map must include the post itself. The user must be able to edit every
 * post that is linked or unlinked.
 *
 * @param array   $value Post IDs keyed by locale.
 * @param WP_Post $post  Post being updated.
 * @return true|WP_Error
 */
function lang_rest_update_translations( $value, $post ) {
	$value = array_map( 'intval', (array) $value );

	if ( ! in_array( $post->ID, $value, true ) ) {
		return new WP_Error( 'lang_missing_post', __( 'The translations must include the post itself.', 'lang' ), array( 'status' => 400 ) );
	}

	$affected = array_unique( array_merge( array_values( lang_get_post_translations( $post ) ), array_values( $value ) ) );

	foreach ( $affected as $post_id ) {
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return new WP_Error( 'rest_cannot_edit', __( 'Sorry, you are not allowed to edit one of these translations.', 'lang' ), array( 'status' => rest_authorization_required_code() ) );
		}
	}

	return lang_set_post_translations( $value );
}

/**
 * Registers the routes.
 */
function lang_register_rest_routes() {
	register_rest_route(
		'lang/v1',
		'/translations',
		array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => 'lang_rest_create_translation',
			'permission_callback' => 'lang_rest_create_translation_permissions',
			'args'                => array(
				'post'   => array(
					'description' => __( 'ID of the post to translate.', 'lang' ),
					'type'        => 'integer',
					'required'    => true,
				),
				'locale' => array(
					'description' => __( 'Language of the translation.', 'lang' ),
					'type'        => 'string',
					'enum'        => lang_get_languages(),
					'required'    => true,
				),
			),
		)
	);
}
add_action( 'rest_api_init', 'lang_register_rest_routes' );

/**
 * Whether the current user can create a translation of a post.
 *
 * @param WP_REST_Request|array $request Request or input with a `post` key.
 * @return true|WP_Error
 */
function lang_rest_create_translation_permissions( $request ) {
	$post = get_post( (int) $request['post'] );

	if ( ! $post ) {
		return new WP_Error( 'lang_invalid_post', __( 'Invalid post.', 'lang' ), array( 'status' => 404 ) );
	}

	$post_type = get_post_type_object( $post->post_type );

	if ( ! $post_type || ! current_user_can( 'edit_post', $post->ID ) || ! current_user_can( $post_type->cap->create_posts ) ) {
		return new WP_Error( 'rest_cannot_create', __( 'Sorry, you are not allowed to translate this post.', 'lang' ), array( 'status' => rest_authorization_required_code() ) );
	}

	return true;
}

/**
 * Creates a translation draft.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function lang_rest_create_translation( WP_REST_Request $request ) {
	$post_id = lang_create_translation( (int) $request['post'], $request['locale'] );

	if ( is_wp_error( $post_id ) ) {
		return $post_id;
	}

	$response = rest_ensure_response( lang_prepare_translation_result( $post_id ) );
	$response->set_status( 201 );

	return $response;
}

/**
 * Describes a translation for API responses.
 *
 * @param int $post_id Post ID.
 * @return array
 */
function lang_prepare_translation_result( $post_id ) {
	return array(
		'id'           => $post_id,
		'locale'       => lang_get_post_language( $post_id ),
		'status'       => get_post_status( $post_id ),
		'edit_link'    => get_edit_post_link( $post_id, 'raw' ),
		'translations' => (object) lang_get_post_translations( $post_id ),
	);
}
