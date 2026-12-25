<?php
/**
 * Origin and review of each translation.
 *
 * - `_lang_{locale}_post_origin`: `ai` or `service` when a machine wrote the
 *   text. Without it, a person did.
 * - `_lang_{locale}_post_review`: `pending` until a person reviews the text of
 *   a machine.
 *
 * They do not depend on the status: a translation can be public before it is
 * reviewed. Both are only for who can edit the post.
 *
 * @package Lang
 */

defined( 'ABSPATH' ) || exit;

/**
 * Returns who can write a translation.
 *
 * @since n.e.x.t
 *
 * @return array<string, string> Labels keyed by origin.
 */
function lang_get_translation_origins() {
	return array(
		'human'   => __( 'A person', 'lang' ),
		'ai'      => __( 'AI', 'lang' ),
		'service' => __( 'A translation service', 'lang' ),
	);
}

/**
 * Sanitizes the stored origin of a translation.
 *
 * @since n.e.x.t
 *
 * @param mixed $value Origin.
 * @return string `ai`, `service`, or an empty string for a person.
 */
function lang_sanitize_translation_origin( $value ) {
	return in_array( $value, array( 'ai', 'service' ), true ) ? $value : '';
}

/**
 * Sanitizes the stored review of a translation.
 *
 * @since n.e.x.t
 *
 * @param mixed $value Review.
 * @return string `pending`, or an empty string.
 */
function lang_sanitize_translation_review( $value ) {
	return 'pending' === $value ? 'pending' : '';
}

/**
 * Returns who wrote a translation.
 *
 * @since n.e.x.t
 *
 * @param int|WP_Post $post   Post ID or object.
 * @param string      $locale Language of the translation.
 * @return string `human`, `ai` or `service`.
 */
function lang_get_translation_origin( $post, $locale ) {
	$post   = get_post( $post );
	$origin = $post ? lang_sanitize_translation_origin( get_post_meta( $post->ID, lang_get_meta_key( 'post_origin', $locale ), true ) ) : '';

	return $origin ? $origin : 'human';
}

/**
 * Whether a person has written or reviewed a translation.
 *
 * @since n.e.x.t
 *
 * @param int|WP_Post $post   Post ID or object.
 * @param string      $locale Language of the translation.
 * @return bool
 */
function lang_is_translation_reviewed( $post, $locale ) {
	$post = get_post( $post );

	return ! $post || lang_get_post_language( $post ) === $locale || 'pending' !== get_post_meta( $post->ID, lang_get_meta_key( 'post_review', $locale ), true );
}

/**
 * Sets who wrote a translation, and whether a person reviewed it.
 *
 * @since n.e.x.t
 *
 * @param int|WP_Post $post     Post ID or object.
 * @param string      $locale   Language of the translation.
 * @param string|null $origin   `human`, `ai` or `service`. Null does not change it.
 * @param bool|null   $reviewed Whether it is reviewed. By default, only the text of a person is.
 * @return true|WP_Error
 */
function lang_set_translation_origin( $post, $locale, $origin, $reviewed = null ) {
	$post  = get_post( $post );
	$check = lang_check_post_and_locale( $post, $locale );

	if ( is_wp_error( $check ) ) {
		return $check;
	}

	if ( null !== $origin && ! array_key_exists( $origin, lang_get_translation_origins() ) ) {
		return new WP_Error( 'lang_invalid_origin', __( 'The origin of a translation is "human", "ai" or "service".', 'lang' ), array( 'status' => 400 ) );
	}

	$values = array();

	if ( null !== $origin ) {
		$values['post_origin'] = lang_sanitize_translation_origin( $origin );
		$reviewed              = null === $reviewed ? 'human' === $origin : $reviewed;
	}

	if ( null !== $reviewed ) {
		$values['post_review'] = $reviewed ? '' : 'pending';
	}

	foreach ( $values as $key => $value ) {
		if ( '' === $value ) {
			delete_post_meta( $post->ID, lang_get_meta_key( $key, $locale ) );
		} else {
			update_post_meta( $post->ID, lang_get_meta_key( $key, $locale ), $value );
		}
	}

	return true;
}

/**
 * Marks a new translation as a draft when a machine wrote it, until a person reviews it.
 *
 * @since n.e.x.t
 *
 * @param array   $data Fields of the translation.
 * @param WP_Post $post Post.
 * @return array
 */
function lang_draft_machine_translation( $data, $post ) {
	$is_machine = isset( $data['origin'] ) && 'human' !== $data['origin'] && empty( $data['reviewed'] );

	if ( ! $is_machine || isset( $data['status'] ) || ! lang_get_provider( $post )->supports( 'status' ) ) {
		return $data;
	}

	/**
	 * Filters whether a new translation written by a machine starts as a draft.
	 *
	 * @since n.e.x.t
	 *
	 * @param bool    $is_draft Default true.
	 * @param WP_Post $post     Post.
	 * @param array   $data     Fields of the translation.
	 */
	if ( apply_filters( 'lang_machine_translation_is_draft', true, $post, $data ) ) {
		$data['status'] = 'draft';
	}

	return $data;
}

/**
 * Adds the condition of the `lang_review` query var: posts with translations that nobody has reviewed.
 *
 * @since n.e.x.t
 *
 * @param string   $where WHERE clause.
 * @param WP_Query $query Query.
 * @return string
 */
function lang_posts_where_review( $where, $query ) {
	global $wpdb;

	if ( ! $query->get( 'lang_review' ) ) {
		return $where;
	}

	$locales = lang_parse_query_languages( $query->get( 'lang' ) );
	$keys    = array();

	foreach ( $locales ? $locales : lang_get_languages() as $locale ) {
		$keys[] = $wpdb->prepare( '%s', lang_get_meta_key( 'post_review', $locale ) );
	}

	return $where . " AND {$wpdb->posts}.ID IN ( SELECT lang_review.post_id FROM {$wpdb->postmeta} lang_review WHERE lang_review.meta_key IN ( " . implode( ', ', $keys ) . " ) AND lang_review.meta_value = 'pending' )";
}
add_filter( 'posts_where', 'lang_posts_where_review', 10, 2 );
