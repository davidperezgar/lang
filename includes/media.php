<?php
/**
 * Media: one attachment for every language, with its alt text, caption and
 * title translated in post meta.
 *
 * Images in the content of a post carry their own alt text, which is
 * translated with the block. While it is still the one of the attachment,
 * visitors get the alt text of the attachment in their language.
 *
 * To show a different image in each language, translate the image of the
 * block, or use a block per language.
 *
 * @package Lang
 */

defined( 'ABSPATH' ) || exit;

/**
 * Returns the translated texts of attachments.
 *
 * @since n.e.x.t
 *
 * @return array<string, string> Names of the metas that store them, keyed by text.
 */
function lang_get_attachment_fields() {
	return array(
		'alt'     => '_wp_attachment_image_alt',
		'caption' => 'post_excerpt',
		'title'   => 'post_title',
	);
}

/**
 * Returns the source language of an attachment.
 *
 * @since n.e.x.t
 *
 * @param int $attachment_id Attachment ID.
 * @return string Locale.
 */
function lang_get_attachment_language( $attachment_id ) {
	$locale = get_post_meta( $attachment_id, LANG_LANGUAGE_META_KEY, true );

	return is_string( $locale ) && '' !== $locale ? $locale : lang_get_fallback_language();
}

/**
 * Stores the language of new attachments, when it is not the one of the content without a language.
 *
 * @since n.e.x.t
 *
 * @param int $attachment_id Attachment ID.
 */
function lang_set_new_attachment_language( $attachment_id ) {
	$locale = lang_get_default_language();

	if ( lang_get_fallback_language() !== $locale ) {
		add_post_meta( $attachment_id, LANG_LANGUAGE_META_KEY, $locale, true );
	}
}
add_action( 'add_attachment', 'lang_set_new_attachment_language', 5 );

/**
 * Returns the texts of an attachment in a language.
 *
 * @since n.e.x.t
 *
 * @param int    $attachment_id Attachment ID.
 * @param string $locale        Locale.
 * @return array|null {
 *     Null when it is not an attachment, or has no text in that language. A text without a translation is empty.
 *
 *     @type string $alt     Alternative text.
 *     @type string $caption Caption.
 *     @type string $title   Title.
 * }
 */
function lang_get_attachment_translation( $attachment_id, $locale ) {
	$attachment = get_post( $attachment_id );

	if ( ! $attachment || 'attachment' !== $attachment->post_type ) {
		return null;
	}

	$texts = array();

	foreach ( lang_get_attachment_fields() as $field => $key ) {
		if ( lang_get_attachment_language( $attachment->ID ) !== $locale ) {
			$texts[ $field ] = (string) get_post_meta( $attachment->ID, lang_get_meta_key( $key, $locale ), true );
		} else {
			$texts[ $field ] = 'alt' === $field ? (string) get_post_meta( $attachment->ID, $key, true ) : $attachment->$key;
		}
	}

	return '' === implode( '', $texts ) ? null : $texts;
}

/**
 * Updates the texts of an attachment in a language other than the one of the source.
 *
 * @since n.e.x.t
 *
 * @param int                   $attachment_id Attachment ID.
 * @param string                $locale        Locale.
 * @param array<string, string> $data          Texts to change, unslashed: `alt`, `caption` and `title`. An empty one uses the source.
 * @return true|WP_Error
 */
function lang_update_attachment_translation( $attachment_id, $locale, array $data ) {
	if ( 'attachment' !== get_post_type( $attachment_id ) ) {
		return new WP_Error( 'lang_invalid_post', __( 'Invalid attachment.', 'lang' ), array( 'status' => 404 ) );
	}

	if ( ! lang_is_site_language( $locale ) || lang_get_attachment_language( $attachment_id ) === $locale ) {
		return new WP_Error( 'lang_invalid_language', __( 'The language is not one the attachment can be translated into.', 'lang' ), array( 'status' => 400 ) );
	}

	foreach ( array_intersect_key( lang_get_attachment_fields(), $data ) as $field => $key ) {
		$value    = trim( 'caption' === $field ? wp_kses_post( (string) $data[ $field ] ) : sanitize_text_field( (string) $data[ $field ] ) );
		$meta_key = lang_get_meta_key( $key, $locale );

		if ( '' === $value ) {
			delete_post_meta( $attachment_id, $meta_key );
		} else {
			update_post_meta( $attachment_id, $meta_key, wp_slash( $value ) );
		}
	}

	return true;
}

/**
 * Returns a text of an attachment in the language being viewed.
 *
 * @since n.e.x.t
 *
 * @param int    $attachment_id Attachment ID.
 * @param string $field         `alt`, `caption` or `title`.
 * @return string Empty when it has no translation, or the language is the one of the source.
 */
function lang_get_displayed_attachment_text( $attachment_id, $field ) {
	$locale = lang_has_language_context() ? lang_get_current_language() : '';

	if ( '' === $locale || lang_get_attachment_language( $attachment_id ) === $locale ) {
		return '';
	}

	$texts = lang_get_attachment_translation( $attachment_id, $locale );

	return $texts ? $texts[ $field ] : '';
}

/**
 * Translates an alt text, if it is the one of the attachment.
 *
 * @since n.e.x.t
 *
 * @param string $alt           Alt text.
 * @param int    $attachment_id Attachment ID.
 * @return string
 */
function lang_translate_attachment_alt( $alt, $attachment_id ) {
	$translation = lang_get_displayed_attachment_text( $attachment_id, 'alt' );

	if ( '' === $translation ) {
		return $alt;
	}

	$source = (string) get_post_meta( $attachment_id, '_wp_attachment_image_alt', true );

	// An empty alt text marks a decorative image, unless the attachment has none either.
	return trim( wp_strip_all_tags( $source ) ) === trim( $alt ) ? $translation : $alt;
}

/**
 * Uses the alt text of the language being viewed.
 *
 * @since n.e.x.t
 *
 * @param array   $attr       Image attributes.
 * @param WP_Post $attachment Attachment.
 * @return array
 */
function lang_filter_attachment_image_attributes( $attr, $attachment ) {
	if ( isset( $attr['alt'] ) ) {
		$attr['alt'] = lang_translate_attachment_alt( $attr['alt'], $attachment->ID );
	}

	return $attr;
}
add_filter( 'wp_get_attachment_image_attributes', 'lang_filter_attachment_image_attributes', 10, 2 );

/**
 * Uses the alt text of the language being viewed in the images of the content.
 *
 * @since n.e.x.t
 *
 * @param string $image         Image tag.
 * @param string $context       Context.
 * @param int    $attachment_id Attachment ID, or 0.
 * @return string
 */
function lang_filter_content_image( $image, $context, $attachment_id ) {
	if ( ! $attachment_id || '' === lang_get_displayed_attachment_text( $attachment_id, 'alt' ) ) {
		return $image;
	}

	$processor = new WP_HTML_Tag_Processor( $image );

	if ( $processor->next_tag( 'img' ) ) {
		$alt = $processor->get_attribute( 'alt' );
		$alt = is_string( $alt ) ? $alt : '';
		$new = lang_translate_attachment_alt( $alt, $attachment_id );

		if ( $new !== $alt ) {
			$processor->set_attribute( 'alt', $new );
		}
	}

	return $processor->get_updated_html();
}
add_filter( 'wp_content_img_tag', 'lang_filter_content_image', 10, 3 );

/**
 * Uses the caption of the language being viewed.
 *
 * @since n.e.x.t
 *
 * @param string $caption       Caption.
 * @param int    $attachment_id Attachment ID.
 * @return string
 */
function lang_filter_attachment_caption( $caption, $attachment_id ) {
	$translation = lang_get_displayed_attachment_text( $attachment_id, 'caption' );

	return '' === $translation ? $caption : $translation;
}
add_filter( 'wp_get_attachment_caption', 'lang_filter_attachment_caption', 10, 2 );

/**
 * Uses the title of the language being viewed.
 *
 * @since n.e.x.t
 *
 * @param string      $title Title.
 * @param int|WP_Post $post  Post.
 * @return string
 */
function lang_filter_attachment_title( $title, $post = 0 ) {
	$post = $post ? get_post( $post ) : null;

	if ( ! $post || 'attachment' !== $post->post_type ) {
		return $title;
	}

	$translation = lang_get_displayed_attachment_text( $post->ID, 'title' );

	return '' === $translation ? $title : $translation;
}
add_filter( 'the_title', 'lang_filter_attachment_title', 1, 2 );
add_filter( 'single_post_title', 'lang_filter_attachment_title', 1, 2 );

/**
 * Adds the texts in the other languages to the fields of the media modal and the Edit Media screen.
 *
 * @since n.e.x.t
 *
 * @param array   $fields     Fields.
 * @param WP_Post $attachment Attachment.
 * @return array
 */
function lang_attachment_fields_to_edit( $fields, $attachment ) {
	$labels = array(
		/* translators: %s: Language name. */
		'alt'     => __( 'Alt text (%s)', 'lang' ),
		/* translators: %s: Language name. */
		'caption' => __( 'Caption (%s)', 'lang' ),
		/* translators: %s: Language name. */
		'title'   => __( 'Title (%s)', 'lang' ),
	);

	if ( ! wp_attachment_is_image( $attachment ) ) {
		unset( $labels['alt'] );
	}

	foreach ( array_diff( lang_get_languages(), array( lang_get_attachment_language( $attachment->ID ) ) ) as $locale ) {
		$texts = lang_get_attachment_translation( $attachment->ID, $locale );

		foreach ( $labels as $field => $label ) {
			$fields[ "lang_{$field}_{$locale}" ] = array(
				'label' => sprintf( $label, lang_get_short_language_name( $locale ) ),
				'input' => 'caption' === $field ? 'textarea' : 'text',
				'value' => $texts ? $texts[ $field ] : '',
			);
		}
	}

	return $fields;
}
add_filter( 'attachment_fields_to_edit', 'lang_attachment_fields_to_edit', 10, 2 );

/**
 * Saves the texts in the other languages.
 *
 * WordPress checks the nonce and the capability before calling this filter.
 *
 * @since n.e.x.t
 *
 * @param array $post       Attachment data.
 * @param array $attachment Submitted fields.
 * @return array
 */
function lang_attachment_fields_to_save( $post, $attachment ) {
	if ( empty( $post['ID'] ) ) {
		return $post;
	}

	foreach ( array_diff( lang_get_languages(), array( lang_get_attachment_language( (int) $post['ID'] ) ) ) as $locale ) {
		$data = array();

		foreach ( array_keys( lang_get_attachment_fields() ) as $field ) {
			if ( isset( $attachment[ "lang_{$field}_{$locale}" ] ) && is_string( $attachment[ "lang_{$field}_{$locale}" ] ) ) {
				$data[ $field ] = wp_unslash( $attachment[ "lang_{$field}_{$locale}" ] );
			}
		}

		if ( $data ) {
			lang_update_attachment_translation( (int) $post['ID'], $locale, $data );
		}
	}

	return $post;
}
add_filter( 'attachment_fields_to_save', 'lang_attachment_fields_to_save', 10, 2 );

/**
 * Adds the `language` and `translations` fields to attachments in the REST API.
 *
 * @since n.e.x.t
 */
function lang_register_attachment_rest_fields() {
	register_rest_field(
		'attachment',
		'language',
		array(
			'get_callback' => static function ( $data ) {
				return lang_get_attachment_language( $data['id'] );
			},
			'schema'       => array(
				'description' => __( 'Source language of the attachment, as a WordPress locale.', 'lang' ),
				'type'        => 'string',
				'context'     => array( 'view', 'edit', 'embed' ),
				'readonly'    => true,
			),
		)
	);

	register_rest_field(
		'attachment',
		'translations',
		array(
			'get_callback'    => static function ( $data ) {
				$translations = array();

				foreach ( lang_get_languages() as $locale ) {
					$translations[ $locale ] = lang_get_attachment_translation( $data['id'], $locale );
				}

				return (object) array_filter( $translations );
			},
			'update_callback' => static function ( $value, $attachment ) {
				$source = lang_get_attachment_language( $attachment->ID );

				// The source can come back as it was read. It is updated with the fields of the attachment.
				foreach ( array_diff_key( (array) $value, array( $source => true ) ) as $locale => $texts ) {
					$texts  = null === $texts ? array_fill_keys( array_keys( lang_get_attachment_fields() ), '' ) : (array) $texts;
					$result = lang_update_attachment_translation( $attachment->ID, $locale, $texts );

					if ( is_wp_error( $result ) ) {
						return $result;
					}
				}

				return true;
			},
			'schema'          => array(
				'description'          => __( 'Texts of the attachment in each of its languages, keyed by locale. Send null to delete a translation.', 'lang' ),
				'type'                 => 'object',
				'additionalProperties' => array(
					'type'       => array( 'object', 'null' ),
					'properties' => array_fill_keys( array_keys( lang_get_attachment_fields() ), array( 'type' => 'string' ) ),
				),
				'context'              => array( 'view', 'edit' ),
			),
		)
	);
}
add_action( 'rest_api_init', 'lang_register_attachment_rest_fields' );
