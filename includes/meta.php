<?php
/**
 * Translated post meta.
 *
 * Every translated value has its own meta key per language:
 * `_lang_{locale}_{key}`. The title, the excerpt and the slug use it with the
 * names of the core fields: `_lang_es_ES_post_title`.
 *
 * Any other post meta is shared by every language, because there is only one
 * post. A plugin makes a key translatable with the `translatable` argument:
 *
 *     register_post_meta( 'book', 'subtitle', array(
 *         'type'         => 'string',
 *         'single'       => true,
 *         'show_in_rest' => true,
 *         'translatable' => true,
 *     ) );
 *
 * On the front end get_post_meta( $id, 'subtitle' ) then returns the value in
 * the current language, or the source value when there is no translation.
 *
 * The keys are registered with `show_in_rest`, so the block editor saves them
 * with the post, and real-time collaboration syncs each one on its own.
 *
 * @package Lang
 */

defined( 'ABSPATH' ) || exit;

/**
 * Meta key of the source language of a post.
 *
 * @since n.e.x.t
 */
const LANG_LANGUAGE_META_KEY = '_lang_language';

/**
 * Returns the core fields that are translated in post meta.
 *
 * @since n.e.x.t
 *
 * @return array<string, string> Names of the post fields, keyed by the name used in the API.
 */
function lang_get_translatable_fields() {
	return array(
		'title'   => 'post_title',
		'excerpt' => 'post_excerpt',
		'slug'    => 'post_name',
	);
}

/**
 * Returns the meta key that stores a value in a language.
 *
 * @since n.e.x.t
 *
 * @param string $key    Meta key in the source language, or name of a post field.
 * @param string $locale Locale.
 * @return string
 */
function lang_get_meta_key( $key, $locale ) {
	return "_lang_{$locale}_{$key}";
}

/**
 * Splits the meta key of a translated post field.
 *
 * @since n.e.x.t
 *
 * @param string $meta_key Meta key.
 * @return array{locale: string, field: string}|null Locale and field, or null for any other key.
 */
function lang_parse_field_meta_key( $meta_key ) {
	if ( ! preg_match( '/^_lang_(.+)_(post_title|post_excerpt|post_name)$/', (string) $meta_key, $matches ) || ! lang_is_valid_locale( $matches[1] ) ) {
		return null;
	}

	return array(
		'locale' => $matches[1],
		'field'  => array_search( $matches[2], lang_get_translatable_fields(), true ),
	);
}

/**
 * Stores or returns the meta keys registered as translatable.
 *
 * @since n.e.x.t
 * @access private
 *
 * @param string|null $post_type    Post type to store, empty for every post type. Null only reads.
 * @param string      $meta_key     Meta key.
 * @param bool        $translatable Whether the key is translatable.
 * @return array<string, array<string, true>> Meta keys by post type.
 */
function lang_translatable_meta_registry( $post_type = null, $meta_key = '', $translatable = true ) {
	static $registry = array();

	if ( null !== $post_type ) {
		if ( $translatable ) {
			$registry[ $post_type ][ $meta_key ] = true;
		} else {
			unset( $registry[ $post_type ][ $meta_key ] );
		}
	}

	return $registry;
}

/**
 * Reads the `translatable` argument of register_meta(), which core does not know.
 *
 * Core removes unknown arguments in the same filter with priority 10.
 *
 * @since n.e.x.t
 *
 * @param array  $args        Arguments.
 * @param array  $defaults    Default arguments.
 * @param string $object_type Object type.
 * @param string $meta_key    Meta key.
 * @return array
 */
function lang_read_translatable_meta_arg( $args, $defaults, $object_type, $meta_key ) {
	if ( 'post' === $object_type && isset( $args['translatable'] ) ) {
		lang_translatable_meta_registry( isset( $args['object_subtype'] ) ? $args['object_subtype'] : '', $meta_key, (bool) $args['translatable'] );
	}

	return $args;
}
add_filter( 'register_meta_args', 'lang_read_translatable_meta_arg', 9, 4 );

/**
 * Returns the meta keys of a post type that are translated.
 *
 * @since n.e.x.t
 *
 * @param string $post_type Post type.
 * @return string[]
 */
function lang_get_translatable_meta_keys( $post_type ) {
	$registry = lang_translatable_meta_registry();
	$keys     = array_merge(
		array_keys( isset( $registry[''] ) ? $registry[''] : array() ),
		array_keys( isset( $registry[ $post_type ] ) ? $registry[ $post_type ] : array() )
	);

	/**
	 * Filters the meta keys of a post type that are translated.
	 *
	 * @since n.e.x.t
	 *
	 * @param string[] $keys      Meta keys.
	 * @param string   $post_type Post type.
	 */
	return array_values( array_unique( (array) apply_filters( 'lang_translatable_meta_keys', $keys, $post_type ) ) );
}

/**
 * Registers the meta key of the source language and the keys of each translated value.
 *
 * Runs late on `init`, after themes and plugins register their post types and meta.
 *
 * @since n.e.x.t
 */
function lang_register_translation_meta() {
	$auth_callback = static function ( $allowed, $meta_key, $post_id ) {
		return current_user_can( 'edit_post', $post_id );
	};

	foreach ( lang_get_translatable_post_types() as $post_type ) {
		$field_args = array(
			'type'              => 'string',
			'single'            => true,
			'default'           => '',
			'show_in_rest'      => true,
			'auth_callback'     => $auth_callback,
			'revisions_enabled' => post_type_supports( $post_type, 'revisions' ),
		);

		register_post_meta( $post_type, LANG_LANGUAGE_META_KEY, array_merge( $field_args, array( 'revisions_enabled' => false ) ) );

		$registered = array_merge( get_registered_meta_keys( 'post' ), get_registered_meta_keys( 'post', $post_type ) );

		foreach ( lang_get_languages() as $locale ) {
			foreach ( lang_get_translatable_fields() as $field => $post_field ) {
				register_post_meta(
					$post_type,
					lang_get_meta_key( $post_field, $locale ),
					array_merge( $field_args, array( 'sanitize_callback' => "lang_sanitize_$field" ) )
				);
			}

			// Not in the REST API of the post, as it can be long: see `/lang/v1`.
			register_post_meta(
				$post_type,
				lang_get_meta_key( 'post_content', $locale ),
				array_merge(
					$field_args,
					array(
						'sanitize_callback' => 'lang_sanitize_content',
						'show_in_rest'      => false,
					)
				)
			);

			foreach ( array( 'status', 'origin', 'review' ) as $state ) {
				register_post_meta(
					$post_type,
					lang_get_meta_key( "post_$state", $locale ),
					array_merge(
						$field_args,
						array(
							'sanitize_callback' => "lang_sanitize_translation_$state",
							'revisions_enabled' => false,
						)
					)
				);
			}

			foreach ( lang_get_translatable_meta_keys( $post_type ) as $meta_key ) {
				$args = isset( $registered[ $meta_key ] ) ? $registered[ $meta_key ] : array( 'single' => true );

				// Without a translation the source value is used, not the default.
				unset( $args['default'] );

				// Whoever can edit the source value can edit its translations.
				$source_auth           = isset( $args['auth_callback'] ) ? $args['auth_callback'] : '__return_true';
				$args['auth_callback'] = static function ( $allowed, $key, $post_id, ...$rest ) use ( $source_auth, $meta_key ) {
					return current_user_can( 'edit_post', $post_id ) && call_user_func( $source_auth, $allowed, $meta_key, $post_id, ...$rest );
				};

				register_post_meta( $post_type, lang_get_meta_key( $meta_key, $locale ), $args );
			}
		}
	}
}
add_action( 'init', 'lang_register_translation_meta', 100 );

/**
 * Sanitizes a translated title like core sanitizes `post_title` for the current user.
 *
 * @since n.e.x.t
 *
 * @param mixed $value Title.
 * @return string
 */
function lang_sanitize_title( $value ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core hook, which expects slashed data.
	return wp_unslash( apply_filters( 'title_save_pre', wp_slash( (string) $value ) ) );
}

/**
 * Sanitizes a translated excerpt like core sanitizes `post_excerpt` for the current user.
 *
 * @since n.e.x.t
 *
 * @param mixed $value Excerpt.
 * @return string
 */
function lang_sanitize_excerpt( $value ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core hook, which expects slashed data.
	return wp_unslash( apply_filters( 'excerpt_save_pre', wp_slash( (string) $value ) ) );
}

/**
 * Sanitizes a translated content like core sanitizes `post_content` for the current user.
 *
 * @since n.e.x.t
 *
 * @param mixed $value Content.
 * @return string
 */
function lang_sanitize_content( $value ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core hook, which expects slashed data.
	return wp_unslash( apply_filters( 'content_save_pre', wp_slash( (string) $value ) ) );
}

/**
 * Sanitizes a translated slug.
 *
 * @since n.e.x.t
 *
 * @param mixed $value Slug.
 * @return string
 */
function lang_sanitize_slug( $value ) {
	return sanitize_title( (string) $value );
}

/**
 * Stores or takes the meta key that is about to be compared before an update.
 *
 * @since n.e.x.t
 * @access private
 *
 * @param string|null $key Key to store, or null to take the stored one.
 * @return string
 */
function lang_meta_being_updated( $key = null ) {
	static $stored = '';

	$previous = $stored;
	$stored   = (string) $key;

	return $previous;
}

/**
 * Notes that update_metadata() is about to read the stored value.
 *
 * It reads it through the same filter as get_post_meta(). Comparing the new
 * source value with a translation could skip the update.
 *
 * @since n.e.x.t
 *
 * @param null|bool $check      Whether to short-circuit the update.
 * @param int       $post_id    Post ID.
 * @param string    $meta_key   Meta key.
 * @param mixed     $meta_value New value.
 * @param mixed     $prev_value Previous value to check.
 * @return null|bool
 */
function lang_note_meta_update( $check, $post_id, $meta_key, $meta_value, $prev_value ) {
	lang_meta_being_updated( null === $check && empty( $prev_value ) ? $post_id . ':' . $meta_key : null );

	return $check;
}
add_filter( 'update_post_metadata', 'lang_note_meta_update', PHP_INT_MAX, 5 );

/**
 * Returns translatable post meta in the current language.
 *
 * @since n.e.x.t
 *
 * @param mixed  $value    Value to return instead of the stored meta.
 * @param int    $post_id  Post ID.
 * @param string $meta_key Meta key.
 * @return mixed
 */
function lang_filter_translatable_meta( $value, $post_id, $meta_key ) {
	if ( null !== $value || '' === (string) $meta_key || 0 === strpos( $meta_key, '_lang_' ) ) {
		return $value;
	}

	if ( lang_meta_being_updated() === $post_id . ':' . $meta_key || ! lang_has_language_context() ) {
		return $value;
	}

	$post_type = get_post_type( $post_id );

	if ( ! $post_type || ! in_array( $meta_key, lang_get_translatable_meta_keys( $post_type ), true ) ) {
		return $value;
	}

	$locale = lang_get_current_language();
	$key    = lang_get_meta_key( $meta_key, $locale );

	if ( lang_get_post_language( $post_id ) === $locale || ! metadata_exists( 'post', $post_id, $key ) || ! lang_is_translation_visible( $post_id, $locale ) ) {
		return $value;
	}

	return get_post_meta( $post_id, $key, false );
}
add_filter( 'get_post_metadata', 'lang_filter_translatable_meta', 10, 3 );

/**
 * Saves translatable post meta in the language it was read in.
 *
 * Code that reads a value on the front end, changes it and saves it again
 * would otherwise replace the source value with the translation.
 *
 * @since n.e.x.t
 *
 * @param null|bool $check      Whether to short-circuit the update.
 * @param int       $post_id    Post ID.
 * @param string    $meta_key   Meta key.
 * @param mixed     $meta_value New value, unslashed.
 * @param mixed     $prev_value Previous value to check, unslashed.
 * @return null|bool
 */
function lang_update_displayed_meta( $check, $post_id, $meta_key, $meta_value, $prev_value ) {
	if ( null !== $check || 0 === strpos( $meta_key, '_lang_' ) || ! lang_has_language_context() ) {
		return $check;
	}

	$post_type = get_post_type( $post_id );

	if ( ! $post_type || ! in_array( $meta_key, lang_get_translatable_meta_keys( $post_type ), true ) ) {
		return $check;
	}

	$locale = lang_get_current_language();
	$key    = lang_get_meta_key( $meta_key, $locale );

	if ( lang_get_post_language( $post_id ) === $locale ) {
		return $check;
	}

	if ( ! metadata_exists( 'post', $post_id, $key ) ) {
		// The source value is the one shown. The same value is not a translation.
		if ( ! lang_get_post_translation( $post_id, $locale ) || get_post_meta( $post_id, $meta_key, true ) === $meta_value ) {
			return $check;
		}
	}

	return (bool) update_post_meta( $post_id, $key, wp_slash( $meta_value ), wp_slash( $prev_value ) );
}
add_filter( 'update_post_metadata', 'lang_update_displayed_meta', 10, 5 );
