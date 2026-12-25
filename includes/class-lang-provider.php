<?php
/**
 * Base class of the translation providers.
 *
 * @package Lang
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes the translations of a post in some storage.
 *
 * The public functions (lang_get_post_translations(), lang_update_translation(),
 * the REST API, the abilities…) ask the provider of the post, so the code that
 * uses them does not need to know where the translations are.
 *
 * A provider that stores translations outside post meta and the content has to
 * call lang_index_post() when they change, to keep listings and slugs right.
 *
 * @since n.e.x.t
 */
abstract class Lang_Provider {

	/**
	 * Returns the name of the provider.
	 *
	 * @since n.e.x.t
	 *
	 * @return string
	 */
	abstract public function get_name();

	/**
	 * Whether this provider has the translations of a post.
	 *
	 * @since n.e.x.t
	 *
	 * @param WP_Post $post Post.
	 * @return bool
	 */
	abstract public function handles( WP_Post $post );

	/**
	 * Returns the fields of a post in each language that it is translated into.
	 *
	 * @since n.e.x.t
	 *
	 * @param WP_Post $post Post.
	 * @return array<string, array{title?: string, excerpt?: string, slug?: string}> Fields keyed by
	 *               locale. A language with an empty array only has content.
	 */
	abstract public function get_translations( WP_Post $post );

	/**
	 * Returns the whole content of a post in a language.
	 *
	 * @since n.e.x.t
	 *
	 * @param WP_Post $post   Post.
	 * @param string  $locale Language, which can be the source.
	 * @return string Content, not rendered. What is not translated is in the source language.
	 */
	abstract public function get_content( WP_Post $post, $locale );

	/**
	 * Saves a translation.
	 *
	 * @since n.e.x.t
	 *
	 * @param WP_Post $post   Post.
	 * @param string  $locale Language of the translation.
	 * @param array   $data   Any of `title`, `excerpt`, `slug` and `content`, unslashed. The other fields do not change.
	 * @return true|WP_Error
	 */
	abstract public function update( WP_Post $post, $locale, array $data );

	/**
	 * Deletes a translation.
	 *
	 * @since n.e.x.t
	 *
	 * @param WP_Post $post   Post.
	 * @param string  $locale Language of the translation.
	 * @return true|WP_Error
	 */
	abstract public function delete( WP_Post $post, $locale );

	/**
	 * Whether the storage has an optional feature.
	 *
	 * @since n.e.x.t
	 *
	 * @param string $feature `source_language`: each post can have its own source language.
	 *                        `status`: a translation can be a draft.
	 * @return bool
	 */
	public function supports( $feature ) {
		return in_array( $feature, array( 'source_language', 'status' ), true );
	}

	/**
	 * Returns the content to show instead of `post_content`.
	 *
	 * @since n.e.x.t
	 *
	 * @param WP_Post $post   Post.
	 * @param string  $locale Language to show.
	 * @return string|null Null when rendering `post_content` already shows the language, as with blocks.
	 */
	public function get_displayed_content( WP_Post $post, $locale ) {
		return $this->get_content( $post, $locale );
	}
}
