<?php
/**
 * REST API.
 *
 * - The translated fields are registered post meta, so they are in `meta` on
 *   translatable post types (`/wp/v2/posts/<id>`, `/wp/v2/pages/<id>`, …). The
 *   block editor reads and saves them with the rest of the post.
 * - `language` and `translations` fields, easier to read for other clients.
 *   `language` can be updated.
 * - `/lang/v1/posts/<id>/translations/<locale>` reads, creates, updates and
 *   deletes a translation, content included.
 *
 * @package Lang
 */

defined( 'ABSPATH' ) || exit;

/**
 * Returns the schema of a translation.
 *
 * @since n.e.x.t
 *
 * @return array
 */
function lang_get_translation_schema() {
	return array(
		'type'       => 'object',
		'properties' => array(
			'title'    => array(
				'description' => __( 'Title.', 'lang' ),
				'type'        => 'string',
			),
			'excerpt'  => array(
				'description' => __( 'Excerpt.', 'lang' ),
				'type'        => 'string',
			),
			'slug'     => array(
				'description' => __( 'Slug. Made from the title when it is empty.', 'lang' ),
				'type'        => 'string',
			),
			'content'  => array(
				'description' => __( 'Whole content. When the source has blocks, with the same ones in the same order.', 'lang' ),
				'type'        => 'string',
			),
			'status'   => array(
				'description' => __( 'Status of the translation: draft, or the one of the post. Send "publish" for the latter.', 'lang' ),
				'type'        => 'string',
			),
			'origin'   => array(
				'description' => __( 'Who wrote the text: a person, AI or a translation service. Only for who can edit the post.', 'lang' ),
				'type'        => 'string',
				'enum'        => array_keys( lang_get_translation_origins() ),
			),
			'reviewed' => array(
				'description' => __( 'Whether a person wrote or reviewed the text. Only for who can edit the post.', 'lang' ),
				'type'        => 'boolean',
			),
			'link'     => array(
				'description' => __( 'URL of the post in this language. The preview URL when it is a draft.', 'lang' ),
				'type'        => 'string',
				'readonly'    => true,
			),
		),
	);
}

/**
 * Describes a post in one of its languages, for API responses.
 *
 * @since n.e.x.t
 *
 * @param WP_Post $post         Post.
 * @param string  $locale       One of the languages of the post.
 * @param bool    $with_content Whether to include the content.
 * @return array
 */
function lang_prepare_translation( $post, $locale, $with_content = false ) {
	$data = lang_get_post_translation( $post, $locale );

	if ( $with_content ) {
		$data['content'] = lang_get_post_content( $post, $locale );
	}

	$data['status'] = lang_get_translation_status( $post, $locale );
	$data['link']   = lang_is_translation_draft( $post, $locale ) ? lang_get_translation_preview_link( $post, $locale ) : lang_get_post_permalink( $post, $locale );

	if ( current_user_can( 'edit_post', $post->ID ) ) {
		$data['origin']   = lang_get_translation_origin( $post, $locale );
		$data['reviewed'] = lang_is_translation_reviewed( $post, $locale );
	}

	return $data;
}

/**
 * Registers the post fields.
 */
function lang_register_rest_fields() {
	$translation = lang_get_translation_schema();
	unset( $translation['properties']['content'] );

	foreach ( lang_get_translatable_post_types() as $post_type ) {
		register_rest_field(
			$post_type,
			'language',
			array(
				'get_callback'    => static function ( $data ) {
					return lang_get_post_language( $data['id'] );
				},
				'update_callback' => static function ( $value, $post ) {
					return lang_get_post_language( $post ) === $value ? true : lang_set_post_language( $post, $value );
				},
				'schema'          => array(
					'description' => __( 'Source language of the post, as a WordPress locale.', 'lang' ),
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
				'get_callback' => static function ( $data ) {
					$post         = get_post( $data['id'] );
					$translations = array();

					if ( ! $post || lang_is_post_protected( $post ) ) {
						return (object) array();
					}

					$locales = current_user_can( 'edit_post', $post->ID ) ? array_keys( lang_get_post_translations( $post ) ) : lang_get_visible_post_languages( $post );

					foreach ( $locales as $locale ) {
						$translations[ $locale ] = lang_prepare_translation( $post, $locale );
					}

					return (object) $translations;
				},
				'schema'       => array(
					'description'          => __( 'Fields of the post in each of its languages, keyed by locale.', 'lang' ),
					'type'                 => 'object',
					'additionalProperties' => $translation,
					'context'              => array( 'view', 'edit' ),
					'readonly'             => true,
				),
			)
		);

		add_filter( "rest_pre_insert_{$post_type}", 'lang_rest_pre_insert_post', 10, 2 );
		add_filter( "rest_prepare_{$post_type}", 'lang_rest_hide_private_translations', 10, 2 );
	}
}
add_action( 'rest_api_init', 'lang_register_rest_fields' );

/**
 * Whether the translated fields of a post are hidden from the current user by a password.
 *
 * @since n.e.x.t
 *
 * @param WP_Post $post Post.
 * @return bool
 */
function lang_is_post_protected( $post ) {
	return post_password_required( $post ) && ! current_user_can( 'edit_post', $post->ID );
}

/**
 * Removes from the meta of a post the translations that the user cannot see.
 *
 * They are the ones that are drafts, who wrote each one, and the title, the excerpt and the slug of
 * a post protected by a password. Core hides the excerpt of these posts, but
 * not their registered meta.
 *
 * @since n.e.x.t
 *
 * @param WP_REST_Response $response Response.
 * @param WP_Post          $post     Post.
 * @return WP_REST_Response
 */
function lang_rest_hide_private_translations( $response, $post ) {
	$data = $response->get_data();

	if ( ! empty( $data['meta'] ) && ! current_user_can( 'edit_post', $post->ID ) ) {
		$is_protected = lang_is_post_protected( $post );
		$drafts       = array();

		foreach ( array_diff( array_keys( lang_get_stored_translations( $post ) ), lang_get_visible_post_languages( $post ) ) as $locale ) {
			$drafts[] = lang_get_meta_key( '', $locale );
		}

		foreach ( array_keys( $data['meta'] ) as $meta_key ) {
			$is_draft = array_filter(
				$drafts,
				static function ( $prefix ) use ( $meta_key ) {
					return 0 === strpos( $meta_key, $prefix );
				}
			);

			if ( $is_draft || preg_match( '/^_lang_.+_post_(origin|review)$/', $meta_key ) || ( $is_protected && lang_parse_field_meta_key( $meta_key ) ) ) {
				unset( $data['meta'][ $meta_key ] );
			}
		}

		$response->set_data( $data );
	}

	return $response;
}

/**
 * Checks the source language of a REST write.
 *
 * Runs before the post is saved, so an invalid language stops the whole
 * write with a clear error.
 *
 * @param stdClass|WP_Error $prepared_post Post about to be saved.
 * @param WP_REST_Request   $request       Request.
 * @return stdClass|WP_Error
 */
function lang_rest_pre_insert_post( $prepared_post, $request ) {
	$meta = $request['meta'];

	if ( is_wp_error( $prepared_post ) || ! is_array( $meta ) || empty( $meta[ LANG_LANGUAGE_META_KEY ] ) ) {
		return $prepared_post;
	}

	$locale = $meta[ LANG_LANGUAGE_META_KEY ];

	if ( ! is_string( $locale ) || ! lang_is_site_language( $locale ) ) {
		return new WP_Error( 'lang_invalid_language', __( 'The language is not one of the site languages.', 'lang' ), array( 'status' => 400 ) );
	}

	if ( ! empty( $prepared_post->ID ) && lang_get_post_language( $prepared_post->ID ) !== $locale && lang_get_post_translation( $prepared_post->ID, $locale ) ) {
		return lang_get_translation_exists_error( $locale );
	}

	return $prepared_post;
}

/**
 * Registers the routes.
 */
function lang_register_rest_routes() {
	$schema = lang_get_translation_schema();
	$args   = $schema['properties'];

	unset( $args['link'] );
	$args['status']['enum'] = array( 'draft', 'publish' );

	register_rest_route(
		'lang/v1',
		'/posts/(?P<id>[\d]+)/translations/(?P<locale>[A-Za-z0-9_-]+)',
		array(
			'args'   => array(
				'id'     => array(
					'description' => __( 'Post ID.', 'lang' ),
					'type'        => 'integer',
				),
				'locale' => array(
					'description' => __( 'Language of the translation.', 'lang' ),
					'type'        => 'string',
					'enum'        => lang_get_languages(),
				),
			),
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => 'lang_rest_get_translation',
				'permission_callback' => 'lang_rest_translation_permissions',
			),
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => 'lang_rest_create_translation',
				'permission_callback' => 'lang_rest_translation_permissions',
				'args'                => $args,
			),
			array(
				'methods'             => 'PUT, PATCH',
				'callback'            => 'lang_rest_update_translation',
				'permission_callback' => 'lang_rest_translation_permissions',
				'args'                => $args,
			),
			array(
				'methods'             => WP_REST_Server::DELETABLE,
				'callback'            => 'lang_rest_delete_translation',
				'permission_callback' => 'lang_rest_translation_permissions',
			),
			'schema' => static function () use ( $schema ) {
				return array_merge(
					array(
						'$schema' => 'http://json-schema.org/draft-04/schema#',
						'title'   => 'translation',
					),
					$schema
				);
			},
		)
	);
}
add_action( 'rest_api_init', 'lang_register_rest_routes' );

/**
 * Whether the current user can read the raw translations of a post and change them.
 *
 * There is one post for every language, so it is the permission to edit it.
 *
 * @param WP_REST_Request|array $request Request or input with an `id` key.
 * @return true|WP_Error
 */
function lang_rest_translation_permissions( $request ) {
	$post = get_post( (int) $request['id'] );

	if ( ! $post || ! lang_is_translatable_post_type( $post->post_type ) ) {
		return new WP_Error( 'lang_invalid_post', __( 'Invalid post.', 'lang' ), array( 'status' => 404 ) );
	}

	if ( ! current_user_can( 'edit_post', $post->ID ) ) {
		return new WP_Error( 'rest_cannot_edit', __( 'Sorry, you are not allowed to translate this post.', 'lang' ), array( 'status' => rest_authorization_required_code() ) );
	}

	return true;
}

/**
 * Returns the translation fields sent in a request.
 *
 * @since n.e.x.t
 *
 * @param WP_REST_Request|array $request Request or input.
 * @return array
 */
function lang_get_translation_data( $request ) {
	$data = array();

	foreach ( array( 'title', 'excerpt', 'slug', 'content', 'status', 'origin' ) as $field ) {
		if ( isset( $request[ $field ] ) ) {
			$data[ $field ] = (string) $request[ $field ];
		}
	}

	if ( isset( $request['reviewed'] ) ) {
		$data['reviewed'] = rest_sanitize_boolean( $request['reviewed'] );
	}

	return $data;
}

/**
 * Reads a translation.
 *
 * @since n.e.x.t
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function lang_rest_get_translation( WP_REST_Request $request ) {
	$post = get_post( (int) $request['id'] );

	if ( ! lang_get_post_translation( $post, $request['locale'] ) ) {
		return new WP_Error( 'lang_no_translation', __( 'This post has no translation in that language.', 'lang' ), array( 'status' => 404 ) );
	}

	return rest_ensure_response( lang_prepare_translation( $post, $request['locale'], true ) );
}

/**
 * Creates a translation.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function lang_rest_create_translation( WP_REST_Request $request ) {
	$result = lang_create_translation( (int) $request['id'], $request['locale'], lang_get_translation_data( $request ) );

	if ( is_wp_error( $result ) ) {
		return $result;
	}

	$response = lang_rest_get_translation( $request );
	$response->set_status( 201 );

	return $response;
}

/**
 * Updates a translation.
 *
 * @since n.e.x.t
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function lang_rest_update_translation( WP_REST_Request $request ) {
	$post = get_post( (int) $request['id'] );

	if ( ! lang_get_post_translation( $post, $request['locale'] ) ) {
		return new WP_Error( 'lang_no_translation', __( 'This post has no translation in that language.', 'lang' ), array( 'status' => 404 ) );
	}

	$result = lang_update_translation( $post, $request['locale'], lang_get_translation_data( $request ) );

	return is_wp_error( $result ) ? $result : lang_rest_get_translation( $request );
}

/**
 * Deletes a translation.
 *
 * @since n.e.x.t
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function lang_rest_delete_translation( WP_REST_Request $request ) {
	$result = lang_delete_translation( (int) $request['id'], $request['locale'] );

	return is_wp_error( $result ) ? $result : rest_ensure_response( array( 'deleted' => true ) );
}
