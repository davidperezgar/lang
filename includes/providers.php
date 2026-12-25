<?php
/**
 * Translation providers: where the translations of each post are.
 *
 * - `blocks`, the default: fields in post meta, texts in the blocks.
 * - `meta`: the content is in post meta too, for content without blocks.
 *
 * A plugin with another storage extends Lang_Provider and registers it on
 * `init`, before priority 10:
 *
 *     lang_register_provider( new My_Provider() );
 *
 * @package Lang
 */

defined( 'ABSPATH' ) || exit;

/**
 * Stores or returns the providers.
 *
 * @since n.e.x.t
 * @access private
 *
 * @param Lang_Provider[]|null $providers Providers to store, or null to read them.
 * @return array<string, Lang_Provider> Providers keyed by name.
 */
function lang_provider_registry( $providers = null ) {
	static $registry = null;

	if ( null !== $providers ) {
		$registry = $providers;
	} elseif ( null === $registry ) {
		$registry = array(
			'meta'   => new Lang_Meta_Provider(),
			'blocks' => new Lang_Blocks_Provider(),
		);
	}

	return $registry;
}

/**
 * Registers a provider. It goes before the ones that are already registered.
 *
 * @since n.e.x.t
 *
 * @param Lang_Provider $provider Provider.
 * @return bool Whether it was registered. False when the name is taken.
 */
function lang_register_provider( Lang_Provider $provider ) {
	$providers = lang_provider_registry();

	if ( isset( $providers[ $provider->get_name() ] ) ) {
		/* translators: %s: Name of a provider. */
		_doing_it_wrong( __FUNCTION__, esc_html( sprintf( __( 'The provider "%s" is already registered.', 'lang' ), $provider->get_name() ) ), 'n.e.x.t' );

		return false;
	}

	lang_provider_registry( array( $provider->get_name() => $provider ) + $providers );

	return true;
}

/**
 * Removes a provider. The default one stays.
 *
 * @since n.e.x.t
 *
 * @param string $name Name.
 * @return bool Whether it was registered.
 */
function lang_unregister_provider( $name ) {
	$providers = lang_provider_registry();

	if ( 'blocks' === $name || ! isset( $providers[ $name ] ) ) {
		return false;
	}

	unset( $providers[ $name ] );
	lang_provider_registry( $providers );

	return true;
}

/**
 * Returns the provider of a post: the first one that handles it.
 *
 * @since n.e.x.t
 *
 * @param WP_Post $post Post.
 * @return Lang_Provider
 */
function lang_get_provider( WP_Post $post ) {
	$providers = lang_provider_registry();

	foreach ( $providers as $provider ) {
		if ( $provider->handles( $post ) ) {
			return $provider;
		}
	}

	return $providers['blocks'];
}

/**
 * Returns what a visitor gets when asking for a post in a language.
 *
 * @since n.e.x.t
 *
 * @param int|WP_Post $post   Post ID or object.
 * @param string      $locale Language.
 * @return array{id: int, url: string, state: string, language: string}|null Post ID, URL, the language that
 *               is shown, and a state: `source`, `translated`, or `fallback` when the source is shown instead.
 *               Null when the post does not exist.
 */
function lang_get_post_in_language( $post, $locale ) {
	$post = get_post( $post );

	if ( ! $post ) {
		return null;
	}

	$source = lang_get_post_language( $post );
	$state  = 'fallback';

	if ( $source === $locale ) {
		$state = 'source';
	} elseif ( in_array( $locale, lang_get_visible_post_languages( $post ), true ) ) {
		$state = 'translated';
	}

	return array(
		'id'       => $post->ID,
		'url'      => (string) lang_get_post_permalink( $post, 'fallback' === $state ? $source : $locale ),
		'state'    => $state,
		'language' => 'fallback' === $state ? $source : $locale,
	);
}

/**
 * Shows the content of the providers that do not have it in `post_content`.
 *
 * Runs when the post is prepared for the loop, so pages, "read more" and
 * automatic excerpts are those of the translation.
 *
 * @since n.e.x.t
 *
 * @param string[] $pages Pages of the content.
 * @param WP_Post  $post  Post.
 * @return string[]
 */
function lang_filter_content_pages( $pages, $post ) {
	if ( ! $post instanceof WP_Post || ! lang_has_language_context() || ! lang_is_translatable_post_type( $post->post_type ) ) {
		return $pages;
	}

	$locale = lang_get_displayed_post_language( $post );

	if ( lang_get_post_language( $post ) === $locale ) {
		return $pages;
	}

	$content = lang_get_provider( $post )->get_displayed_content( $post, $locale );

	if ( null === $content || $content === $post->post_content ) {
		return $pages;
	}

	// Same steps as WP_Query::generate_postdata().
	$content = str_replace( array( "\n<!--nextpage-->\n", "\n<!--nextpage-->", "<!--nextpage-->\n" ), '<!--nextpage-->', $content );
	$content = 0 === strpos( $content, '<!--nextpage-->' ) ? substr( $content, 15 ) : $content;

	return explode( '<!--nextpage-->', $content );
}
add_filter( 'content_pagination', 'lang_filter_content_pages', 5, 2 );
