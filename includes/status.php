<?php
/**
 * Status of each translation.
 *
 * A translation has the status of its post. It can also be a draft while the
 * post is published, with the `_lang_{locale}_post_status` meta. Then visitors
 * see the post as if it had no translation in that language.
 *
 * The status of the post does not change, so the code that reads it does not
 * need to know about languages. A translation is never public before its post.
 *
 * @package Lang
 */

defined( 'ABSPATH' ) || exit;

/**
 * Sanitizes the stored status of a translation.
 *
 * @since n.e.x.t
 *
 * @param mixed $value Status.
 * @return string `draft`, or an empty string for the status of the post.
 */
function lang_sanitize_translation_status( $value ) {
	return 'draft' === $value ? 'draft' : '';
}

/**
 * Whether a translation is marked as a draft. The post can have any status.
 *
 * @since n.e.x.t
 *
 * @param int|WP_Post $post   Post ID or object.
 * @param string      $locale Language of the translation.
 * @return bool
 */
function lang_is_translation_draft( $post, $locale ) {
	$post = get_post( $post );

	return $post && lang_get_post_language( $post ) !== $locale && 'draft' === get_post_meta( $post->ID, lang_get_meta_key( 'post_status', $locale ), true );
}

/**
 * Returns the status of a post in a language.
 *
 * A post that is not public yet, or that is in the trash, has the same status
 * in every language.
 *
 * @since n.e.x.t
 *
 * @param int|WP_Post $post   Post ID or object.
 * @param string      $locale Language.
 * @return string|null Status, or null if the post does not exist.
 */
function lang_get_translation_status( $post, $locale ) {
	$post = get_post( $post );

	if ( ! $post ) {
		return null;
	}

	return in_array( $post->post_status, array( 'publish', 'private', 'future' ), true ) && lang_is_translation_draft( $post, $locale ) ? 'draft' : $post->post_status;
}

/**
 * Marks a translation as a draft, or gives it the status of its post.
 *
 * @since n.e.x.t
 *
 * @param int|WP_Post $post   Post ID or object.
 * @param string      $locale Language of the translation.
 * @param string      $status `draft`, or `publish` to have the status of the post.
 * @return true|WP_Error
 */
function lang_set_translation_status( $post, $locale, $status ) {
	$post  = get_post( $post );
	$check = lang_check_post_and_locale( $post, $locale );

	if ( is_wp_error( $check ) ) {
		return $check;
	}

	if ( lang_get_post_language( $post ) === $locale ) {
		return new WP_Error( 'lang_source_language', __( 'This is the source language of the post. Update the post instead.', 'lang' ), array( 'status' => 400 ) );
	}

	$key       = lang_get_meta_key( 'post_status', $locale );
	$was_draft = lang_is_translation_draft( $post, $locale );
	$is_draft  = 'draft' === $status;

	if ( $was_draft === $is_draft ) {
		return true;
	}

	if ( $is_draft && ! lang_get_provider( $post )->supports( 'status' ) ) {
		return new WP_Error( 'lang_not_supported', __( 'The storage of the translations of this post does not support this.', 'lang' ), array( 'status' => 400 ) );
	}

	if ( $is_draft ) {
		update_post_meta( $post->ID, $key, 'draft' );
	} else {
		delete_post_meta( $post->ID, $key );
	}

	return true;
}

/**
 * Whether the current visitor can see a post in a language that it has.
 *
 * A draft is only shown in the preview, to who can edit the post.
 *
 * @since n.e.x.t
 *
 * @param int|WP_Post $post   Post ID or object.
 * @param string      $locale Language.
 * @return bool
 */
function lang_is_translation_visible( $post, $locale ) {
	if ( ! lang_is_translation_draft( $post, $locale ) ) {
		return true;
	}

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only shows what the user can edit.
	return ! empty( $_GET['preview'] ) && current_user_can( 'edit_post', get_post( $post )->ID );
}

/**
 * Returns the languages of a post that the current visitor can see.
 *
 * @since n.e.x.t
 *
 * @param int|WP_Post $post Post ID or object.
 * @return string[] Locales, with the source language.
 */
function lang_get_visible_post_languages( $post ) {
	return array_values(
		array_filter(
			array_keys( lang_get_post_translations( $post ) ),
			static function ( $locale ) use ( $post ) {
				return lang_is_translation_visible( $post, $locale );
			}
		)
	);
}

/**
 * Returns the URL to preview a translation. Only who can edit the post sees it.
 *
 * @since n.e.x.t
 *
 * @param int|WP_Post $post   Post ID or object.
 * @param string      $locale Language.
 * @return string
 */
function lang_get_translation_preview_link( $post, $locale ) {
	return (string) get_preview_post_link( $post, array( 'lang' => lang_locale_to_tag( $locale ) ) );
}
