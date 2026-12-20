<?php
/**
 * Media: one shared attachment with its texts in every language, and an
 * optional duplicate per language.
 *
 * - The alt text, caption and title of the default language are core's
 *   fields. The other languages are stored in the `_lang_texts` meta,
 *   keyed by locale, and fall back to core's fields when empty.
 * - When an image needs to change per language (a screenshot with text),
 *   lang_duplicate_attachment() creates an attachment for that language that
 *   points to the same file. Its own core fields are its texts. Deleting
 *   one copy keeps the files the other still uses.
 *
 * Images in block content carry their alt text in the post content, which is
 * translated with the post; new translations get the alt text of their
 * language.
 *
 * @package Lang
 */

defined( 'ABSPATH' ) || exit;

/**
 * Meta key of the texts per language.
 */
const LANG_ATTACHMENT_TEXTS_META_KEY = '_lang_texts';

/**
 * Meta key of the language of a duplicated attachment.
 */
const LANG_ATTACHMENT_LANGUAGE_META_KEY = '_lang_attachment_language';

/**
 * Meta key of the source of a duplicated attachment.
 */
const LANG_ATTACHMENT_SOURCE_META_KEY = '_lang_attachment_source';

/**
 * Returns the translatable text fields of an attachment.
 *
 * @since n.e.x.t
 *
 * @return string[]
 */
function lang_get_attachment_text_fields() {
	return array( 'alt', 'caption', 'title' );
}

/**
 * Registers the texts per language in the REST API of attachments.
 *
 * @since n.e.x.t
 */
function lang_register_attachment_meta() {
	$properties = array();

	foreach ( lang_get_attachment_text_fields() as $field ) {
		$properties[ $field ] = array( 'type' => 'string' );
	}

	register_post_meta(
		'attachment',
		LANG_ATTACHMENT_TEXTS_META_KEY,
		array(
			'type'              => 'object',
			'description'       => __( 'Alt text, caption and title of the attachment in each additional language, keyed by locale.', 'lang' ),
			'single'            => true,
			'default'           => array(),
			'sanitize_callback' => 'lang_sanitize_attachment_texts',
			'auth_callback'     => static function ( $allowed, $meta_key, $post_id ) {
				return current_user_can( 'edit_post', $post_id );
			},
			'show_in_rest'      => array(
				'schema' => array(
					'type'                 => 'object',
					'additionalProperties' => array(
						'type'                 => 'object',
						'properties'           => $properties,
						'additionalProperties' => false,
					),
				),
			),
		)
	);

	register_post_meta(
		'attachment',
		LANG_ATTACHMENT_LANGUAGE_META_KEY,
		array(
			'type'          => 'string',
			'description'   => __( 'Language of an attachment duplicated for one language. Empty for shared attachments.', 'lang' ),
			'single'        => true,
			'show_in_rest'  => true,
			'auth_callback' => '__return_false',
		)
	);
}
add_action( 'init', 'lang_register_attachment_meta' );

/**
 * Sanitizes the texts per language: site languages other than the default,
 * known fields, plain text, empty values dropped.
 *
 * @since n.e.x.t
 *
 * @param mixed $texts Texts keyed by locale.
 * @return array<string, array<string, string>>
 */
function lang_sanitize_attachment_texts( $texts ) {
	$clean = array();

	foreach ( (array) $texts as $locale => $fields ) {
		if ( ! lang_is_site_language( (string) $locale ) || lang_get_default_language() === $locale || ! is_array( $fields ) ) {
			continue;
		}

		foreach ( lang_get_attachment_text_fields() as $field ) {
			if ( isset( $fields[ $field ] ) && '' !== trim( (string) $fields[ $field ] ) ) {
				$value = 'caption' === $field ? wp_kses_post( (string) $fields[ $field ] ) : sanitize_text_field( (string) $fields[ $field ] );

				$clean[ $locale ][ $field ] = $value;
			}
		}
	}

	return $clean;
}

/**
 * Returns the language of an attachment duplicated for one language.
 *
 * @since n.e.x.t
 *
 * @param int $attachment_id Attachment ID.
 * @return string Locale, or an empty string for a shared attachment.
 */
function lang_get_attachment_language( $attachment_id ) {
	$locale = (string) get_post_meta( $attachment_id, LANG_ATTACHMENT_LANGUAGE_META_KEY, true );

	return lang_is_site_language( $locale ) ? $locale : '';
}

/**
 * Returns the core value of a text field of an attachment.
 *
 * @internal
 *
 * @param WP_Post $attachment Attachment.
 * @param string  $field      `alt`, `caption` or `title`.
 * @return string
 */
function lang_get_core_attachment_text( $attachment, $field ) {
	switch ( $field ) {
		case 'alt':
			return (string) get_post_meta( $attachment->ID, '_wp_attachment_image_alt', true );
		case 'caption':
			return $attachment->post_excerpt;
		default:
			return $attachment->post_title;
	}
}

/**
 * Returns a text of an attachment in a language.
 *
 * Falls back to core's field when the language has no text, and for
 * attachments duplicated for one language.
 *
 * @since n.e.x.t
 *
 * @param int    $attachment_id Attachment ID.
 * @param string $field         `alt`, `caption` or `title`.
 * @param string $locale        Locale.
 * @return string
 */
function lang_get_attachment_text( $attachment_id, $field, $locale ) {
	$attachment = get_post( $attachment_id );

	if ( ! $attachment || 'attachment' !== $attachment->post_type ) {
		return '';
	}

	if ( lang_get_default_language() !== $locale && '' === lang_get_attachment_language( $attachment->ID ) ) {
		$texts = (array) get_post_meta( $attachment->ID, LANG_ATTACHMENT_TEXTS_META_KEY, true );

		if ( ! empty( $texts[ $locale ][ $field ] ) ) {
			return (string) $texts[ $locale ][ $field ];
		}
	}

	return lang_get_core_attachment_text( $attachment, $field );
}

/**
 * Sets the texts of an attachment in a language other than the default.
 *
 * @since n.e.x.t
 *
 * @param int                   $attachment_id Attachment ID.
 * @param string                $locale        Locale.
 * @param array<string, string> $fields        `alt`, `caption` and `title`. Empty values are removed.
 * @return true|WP_Error
 */
function lang_set_attachment_texts( $attachment_id, $locale, array $fields ) {
	if ( 'attachment' !== get_post_type( $attachment_id ) ) {
		return new WP_Error( 'lang_invalid_post', __( 'Invalid attachment.', 'lang' ), array( 'status' => 404 ) );
	}

	$check = lang_check_locale( $locale );

	if ( is_wp_error( $check ) ) {
		return $check;
	}

	if ( lang_get_default_language() === $locale ) {
		return new WP_Error( 'lang_default_language', __( 'The default language uses the fields of the attachment.', 'lang' ), array( 'status' => 400 ) );
	}

	$texts            = (array) get_post_meta( $attachment_id, LANG_ATTACHMENT_TEXTS_META_KEY, true );
	$texts[ $locale ] = array_merge( isset( $texts[ $locale ] ) ? (array) $texts[ $locale ] : array(), $fields );

	update_post_meta( $attachment_id, LANG_ATTACHMENT_TEXTS_META_KEY, lang_sanitize_attachment_texts( $texts ) );

	return true;
}

/**
 * Returns the attachment duplicated from another for a language.
 *
 * @since n.e.x.t
 *
 * @param int    $attachment_id Source attachment ID.
 * @param string $locale        Locale.
 * @return int|null
 */
function lang_get_attachment_duplicate( $attachment_id, $locale ) {
	$ids = get_posts(
		array(
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'fields'         => 'ids',
			'posts_per_page' => 1,
			'no_found_rows'  => true,
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Only when creating translations.
			'meta_query'     => array(
				array(
					'key'   => LANG_ATTACHMENT_SOURCE_META_KEY,
					'value' => (int) $attachment_id,
				),
				array(
					'key'   => LANG_ATTACHMENT_LANGUAGE_META_KEY,
					'value' => $locale,
				),
			),
		)
	);

	return $ids ? (int) $ids[0] : null;
}

/**
 * Duplicates an attachment for a language.
 *
 * The duplicate points to the same file, and starts with the texts of the
 * source in that language as its own fields. Edit or replace its image to
 * show a different one in that language.
 *
 * @since n.e.x.t
 *
 * @param int    $attachment_id Source attachment ID.
 * @param string $locale        Locale.
 * @return int|WP_Error ID of the duplicate.
 */
function lang_duplicate_attachment( $attachment_id, $locale ) {
	$source = get_post( $attachment_id );

	if ( ! $source || 'attachment' !== $source->post_type || '' !== lang_get_attachment_language( $source->ID ) ) {
		return new WP_Error( 'lang_invalid_post', __( 'Only shared attachments can be duplicated.', 'lang' ), array( 'status' => 400 ) );
	}

	$check = lang_check_locale( $locale );

	if ( is_wp_error( $check ) ) {
		return $check;
	}

	$existing = lang_get_attachment_duplicate( $source->ID, $locale );

	if ( $existing ) {
		return new WP_Error(
			'lang_translation_exists',
			/* translators: %s: Locale. */
			sprintf( __( 'This attachment already has a copy in %s.', 'lang' ), $locale ),
			array(
				'status'  => 409,
				'post_id' => $existing,
			)
		);
	}

	$duplicate_id = wp_insert_attachment(
		wp_slash(
			array(
				'post_title'     => lang_get_attachment_text( $source->ID, 'title', $locale ),
				'post_excerpt'   => lang_get_attachment_text( $source->ID, 'caption', $locale ),
				'post_content'   => $source->post_content,
				'post_mime_type' => $source->post_mime_type,
				'post_author'    => get_current_user_id() ? get_current_user_id() : (int) $source->post_author,
				'guid'           => $source->guid,
			)
		),
		false,
		0,
		true
	);

	if ( is_wp_error( $duplicate_id ) ) {
		return $duplicate_id;
	}

	foreach ( array( '_wp_attached_file', '_wp_attachment_metadata', '_wp_attachment_backup_sizes' ) as $key ) {
		$value = get_post_meta( $source->ID, $key, true );

		if ( '' !== $value ) {
			update_post_meta( $duplicate_id, $key, wp_slash( $value ) );
		}
	}

	update_post_meta( $duplicate_id, '_wp_attachment_image_alt', wp_slash( lang_get_attachment_text( $source->ID, 'alt', $locale ) ) );
	update_post_meta( $duplicate_id, LANG_ATTACHMENT_LANGUAGE_META_KEY, $locale );
	update_post_meta( $duplicate_id, LANG_ATTACHMENT_SOURCE_META_KEY, $source->ID );

	/**
	 * Fires after an attachment is duplicated for a language.
	 *
	 * @since n.e.x.t
	 *
	 * @param int    $duplicate_id New attachment ID.
	 * @param int    $source_id    Source attachment ID.
	 * @param string $locale       Language of the duplicate.
	 */
	do_action( 'lang_attachment_duplicated', $duplicate_id, $source->ID, $locale );

	return $duplicate_id;
}

/**
 * Files of the attachment being deleted that another attachment still uses.
 *
 * @internal
 *
 * @param string[]|null $set Absolute paths, to replace the list.
 * @return string[]
 */
function lang_shared_attachment_files( $set = null ) {
	static $files = array();

	if ( null !== $set ) {
		$files = $set;
	}

	return $files;
}

/**
 * Keeps the files of an attachment that is being deleted when another
 * attachment points to the same file.
 *
 * @since n.e.x.t
 *
 * @param int $attachment_id Attachment ID.
 */
function lang_protect_shared_attachment_files( $attachment_id ) {
	global $wpdb;

	lang_shared_attachment_files( array() );

	$file = (string) get_post_meta( $attachment_id, '_wp_attached_file', true );

	if ( '' === $file ) {
		return;
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Core does the same for thumbnails in wp_delete_attachment_files().
	$shared = $wpdb->get_var( $wpdb->prepare( "SELECT meta_id FROM $wpdb->postmeta WHERE meta_key = '_wp_attached_file' AND meta_value = %s AND post_id <> %d LIMIT 1", $file, $attachment_id ) );

	if ( ! $shared ) {
		return;
	}

	$path  = get_attached_file( $attachment_id );
	$dir   = trailingslashit( dirname( $path ) );
	$meta  = wp_get_attachment_metadata( $attachment_id );
	$files = array( $path );

	if ( is_array( $meta ) ) {
		foreach ( isset( $meta['sizes'] ) ? (array) $meta['sizes'] : array() as $size ) {
			if ( ! empty( $size['file'] ) ) {
				$files[] = $dir . $size['file'];
			}
		}

		if ( ! empty( $meta['original_image'] ) ) {
			$files[] = $dir . $meta['original_image'];
		}
	}

	lang_shared_attachment_files( array_map( 'wp_normalize_path', $files ) );
}
add_action( 'delete_attachment', 'lang_protect_shared_attachment_files' );

/**
 * Skips deleting a file that another attachment still uses.
 *
 * @since n.e.x.t
 *
 * @param string $file Absolute path.
 * @return string Empty to skip.
 */
function lang_keep_shared_attachment_file( $file ) {
	return in_array( wp_normalize_path( $file ), lang_shared_attachment_files(), true ) ? '' : $file;
}
add_filter( 'wp_delete_file', 'lang_keep_shared_attachment_file' );

/**
 * Uses the alt text of the language of the page for attachment images.
 *
 * @since n.e.x.t
 *
 * @param array   $attr       Image attributes.
 * @param WP_Post $attachment Attachment.
 * @return array
 */
function lang_filter_attachment_image_attributes( $attr, $attachment ) {
	if ( ! lang_is_front_end_render() || ! isset( $attr['alt'] ) ) {
		return $attr;
	}

	// Only replace the alt text that came from the attachment, not one passed in.
	if ( trim( wp_strip_all_tags( lang_get_core_attachment_text( $attachment, 'alt' ) ) ) === $attr['alt'] ) {
		$attr['alt'] = trim( wp_strip_all_tags( lang_get_attachment_text( $attachment->ID, 'alt', lang_get_page_language() ) ) );
	}

	return $attr;
}
add_filter( 'wp_get_attachment_image_attributes', 'lang_filter_attachment_image_attributes', 10, 2 );

/**
 * Uses the caption of the language of the page.
 *
 * @since n.e.x.t
 *
 * @param string $caption       Caption.
 * @param int    $attachment_id Attachment ID.
 * @return string
 */
function lang_filter_attachment_caption( $caption, $attachment_id ) {
	return lang_is_front_end_render() ? lang_get_attachment_text( $attachment_id, 'caption', lang_get_page_language() ) : $caption;
}
add_filter( 'wp_get_attachment_caption', 'lang_filter_attachment_caption', 10, 2 );

/**
 * Uses the title of the language of the page for attachments.
 *
 * @since n.e.x.t
 *
 * @param string $title   Title.
 * @param int    $post_id Post ID.
 * @return string
 */
function lang_filter_attachment_title( $title, $post_id = 0 ) {
	if ( ! $post_id || ! lang_is_front_end_render() || 'attachment' !== get_post_type( $post_id ) ) {
		return $title;
	}

	return esc_html( lang_get_attachment_text( $post_id, 'title', lang_get_page_language() ) );
}
add_filter( 'the_title', 'lang_filter_attachment_title', 10, 2 );

/**
 * Gives a new post translation the featured image copy and image alt texts
 * of its language.
 *
 * @since n.e.x.t
 *
 * @param int    $post_id   New post ID.
 * @param int    $source_id Source post ID.
 * @param string $locale    Language of the new post.
 */
function lang_localize_translation_media( $post_id, $source_id, $locale ) {
	$thumbnail_id = (int) get_post_thumbnail_id( $source_id );
	$duplicate    = $thumbnail_id ? lang_get_attachment_duplicate( $thumbnail_id, $locale ) : null;

	if ( $duplicate ) {
		set_post_thumbnail( $post_id, $duplicate );
	}

	$content   = (string) get_post_field( 'post_content', $post_id );
	$localized = lang_localize_image_alts( $content, $locale );

	if ( $localized !== $content ) {
		wp_update_post(
			wp_slash(
				array(
					'ID'           => $post_id,
					'post_content' => $localized,
				)
			)
		);
	}
}
add_action( 'lang_translation_created', 'lang_localize_translation_media', 6, 3 );

/**
 * Replaces the alt text of images in block content with their alt text in a language.
 *
 * Images are found by their `wp-image-{ID}` class. An image keeps its alt
 * text when the attachment has none in that language.
 *
 * @since n.e.x.t
 *
 * @param string $content Content.
 * @param string $locale  Locale.
 * @return string
 */
function lang_localize_image_alts( $content, $locale ) {
	if ( false === strpos( $content, 'wp-image-' ) || lang_get_default_language() === $locale ) {
		return $content;
	}

	$processor = new WP_HTML_Tag_Processor( $content );

	while ( $processor->next_tag( 'img' ) ) {
		$class = (string) $processor->get_attribute( 'class' );

		if ( ! preg_match( '/\bwp-image-(\d+)\b/', $class, $matches ) ) {
			continue;
		}

		$texts = (array) get_post_meta( (int) $matches[1], LANG_ATTACHMENT_TEXTS_META_KEY, true );

		if ( ! empty( $texts[ $locale ]['alt'] ) ) {
			$processor->set_attribute( 'alt', $texts[ $locale ]['alt'] );
		}
	}

	return $processor->get_updated_html();
}

/**
 * Adds the texts of the other languages to the attachment edit fields, and a
 * link to duplicate the attachment for a language.
 *
 * @since n.e.x.t
 *
 * @param array   $fields     Fields.
 * @param WP_Post $attachment Attachment.
 * @return array
 */
function lang_attachment_fields_to_edit( $fields, $attachment ) {
	$language = lang_get_attachment_language( $attachment->ID );

	if ( '' !== $language ) {
		$fields['lang_language'] = array(
			'label' => __( 'Language', 'lang' ),
			'input' => 'html',
			'html'  => esc_html( lang_get_language_name( $language ) ),
		);

		return $fields;
	}

	$texts    = (array) get_post_meta( $attachment->ID, LANG_ATTACHMENT_TEXTS_META_KEY, true );
	$is_image = wp_attachment_is_image( $attachment );

	foreach ( lang_get_languages() as $locale ) {
		if ( lang_get_default_language() === $locale ) {
			continue;
		}

		$name = lang_get_language_name( $locale );

		if ( $is_image ) {
			$fields[ "lang_alt_{$locale}" ] = array(
				/* translators: %s: Language name. */
				'label' => sprintf( __( 'Alt text (%s)', 'lang' ), $name ),
				'input' => 'text',
				'value' => isset( $texts[ $locale ]['alt'] ) ? $texts[ $locale ]['alt'] : '',
			);
		}

		$fields[ "lang_caption_{$locale}" ] = array(
			/* translators: %s: Language name. */
			'label' => sprintf( __( 'Caption (%s)', 'lang' ), $name ),
			'input' => 'textarea',
			'value' => isset( $texts[ $locale ]['caption'] ) ? $texts[ $locale ]['caption'] : '',
		);

		$fields[ "lang_title_{$locale}" ] = array(
			/* translators: %s: Language name. */
			'label' => sprintf( __( 'Title (%s)', 'lang' ), $name ),
			'input' => 'text',
			'value' => isset( $texts[ $locale ]['title'] ) ? $texts[ $locale ]['title'] : '',
		);

		if ( $is_image && current_user_can( 'upload_files' ) ) {
			$duplicate = lang_get_attachment_duplicate( $attachment->ID, $locale );
			$link      = $duplicate
				? sprintf( '<a href="%s">%s</a>', esc_url( (string) get_edit_post_link( $duplicate ) ), esc_html__( 'Edit the copy', 'lang' ) )
				: sprintf(
					'<a href="%s">%s</a>',
					esc_url(
						wp_nonce_url(
							add_query_arg(
								array(
									'action'     => 'lang_duplicate_attachment',
									'attachment' => $attachment->ID,
									'lang'       => $locale,
								),
								admin_url( 'admin-post.php' )
							),
							'lang_duplicate_attachment_' . $attachment->ID
						)
					),
					esc_html__( 'Use a different image', 'lang' )
				);

			$fields[ "lang_duplicate_{$locale}" ] = array(
				/* translators: %s: Language name. */
				'label' => sprintf( __( 'Image (%s)', 'lang' ), $name ),
				'input' => 'html',
				'html'  => $link,
			);
		}
	}

	return $fields;
}
add_filter( 'attachment_fields_to_edit', 'lang_attachment_fields_to_edit', 10, 2 );

/**
 * Saves the texts of the other languages from the attachment edit fields.
 *
 * Core checks the nonce and the capability before calling this filter.
 *
 * @since n.e.x.t
 *
 * @param array $post       Attachment data.
 * @param array $attachment Submitted fields.
 * @return array
 */
function lang_attachment_fields_to_save( $post, $attachment ) {
	if ( empty( $post['ID'] ) || '' !== lang_get_attachment_language( (int) $post['ID'] ) ) {
		return $post;
	}

	foreach ( lang_get_languages() as $locale ) {
		$fields = array();

		foreach ( lang_get_attachment_text_fields() as $field ) {
			if ( isset( $attachment[ "lang_{$field}_{$locale}" ] ) ) {
				$fields[ $field ] = wp_unslash( $attachment[ "lang_{$field}_{$locale}" ] );
			}
		}

		if ( $fields && lang_get_default_language() !== $locale ) {
			lang_set_attachment_texts( (int) $post['ID'], $locale, $fields );
		}
	}

	return $post;
}
add_filter( 'attachment_fields_to_save', 'lang_attachment_fields_to_save', 10, 2 );

/**
 * Handles the "Use a different image" link: duplicates the attachment and
 * opens the copy.
 *
 * @since n.e.x.t
 */
function lang_handle_duplicate_attachment() {
	$attachment_id = isset( $_GET['attachment'] ) ? absint( $_GET['attachment'] ) : 0;
	$locale        = isset( $_GET['lang'] ) ? sanitize_text_field( wp_unslash( $_GET['lang'] ) ) : '';

	check_admin_referer( 'lang_duplicate_attachment_' . $attachment_id );

	if ( ! current_user_can( 'upload_files' ) || ! current_user_can( 'edit_post', $attachment_id ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to duplicate this file.', 'lang' ), 403 );
	}

	$result = lang_duplicate_attachment( $attachment_id, $locale );

	if ( is_wp_error( $result ) ) {
		wp_die( esc_html( $result->get_error_message() ), 400 );
	}

	wp_safe_redirect( (string) get_edit_post_link( $result, 'url' ) );
	exit;
}
add_action( 'admin_post_lang_duplicate_attachment', 'lang_handle_duplicate_attachment' );
