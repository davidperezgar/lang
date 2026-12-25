<?php
/**
 * Translations in post meta, the content included.
 *
 * @package Lang
 */

defined( 'ABSPATH' ) || exit;

/**
 * Provider for content without blocks: the classic editor, or HTML from a page builder.
 *
 * Without blocks there is nothing to share between languages, so the whole
 * content is translated, in the `_lang_{locale}_post_content` meta.
 *
 * @since n.e.x.t
 */
class Lang_Meta_Provider extends Lang_Blocks_Provider {

	/**
	 * Returns the name of the provider.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'meta';
	}

	/**
	 * Handles the content without blocks.
	 *
	 * When it is converted to blocks, the translations stay here until some
	 * block is translated.
	 *
	 * @param WP_Post $post Post.
	 * @return bool
	 */
	public function handles( WP_Post $post ) {
		if ( ! has_blocks( $post->post_content ) ) {
			return '' !== $post->post_content || $this->get_content_languages( $post );
		}

		return ! lang_is_multilingual_content( $post->post_content ) && $this->get_content_languages( $post );
	}

	/**
	 * Returns the languages of the content.
	 *
	 * @param WP_Post $post Post.
	 * @return string[]
	 */
	protected function get_content_languages( WP_Post $post ) {
		$languages = array();

		foreach ( (array) get_post_meta( $post->ID ) as $meta_key => $values ) {
			if ( '' !== (string) $values[0] && preg_match( '/^_lang_(.+)_post_content$/', $meta_key, $matches ) && lang_is_valid_locale( $matches[1] ) ) {
				$languages[] = $matches[1];
			}
		}

		return $languages;
	}

	/**
	 * Returns the content in a language.
	 *
	 * @param WP_Post $post   Post.
	 * @param string  $locale Language.
	 * @return string
	 */
	public function get_content( WP_Post $post, $locale ) {
		$content = lang_get_post_language( $post ) === $locale ? '' : (string) get_post_meta( $post->ID, lang_get_meta_key( 'post_content', $locale ), true );

		return '' === $content ? $post->post_content : $content;
	}

	/**
	 * Saves the content of a translation. The same content as the source is not a translation.
	 *
	 * @param WP_Post $post    Post.
	 * @param string  $locale  Language of the translation.
	 * @param string  $content Whole content in that language.
	 * @return true
	 */
	protected function update_content( WP_Post $post, $locale, $content ) {
		$key = lang_get_meta_key( 'post_content', $locale );

		if ( '' === $content || $content === $post->post_content ) {
			delete_post_meta( $post->ID, $key );
		} else {
			update_post_meta( $post->ID, $key, wp_slash( $content ) );
		}

		return true;
	}

	/**
	 * Deletes a translation.
	 *
	 * @param WP_Post $post   Post.
	 * @param string  $locale Language of the translation.
	 * @return true|WP_Error
	 */
	public function delete( WP_Post $post, $locale ) {
		delete_post_meta( $post->ID, lang_get_meta_key( 'post_content', $locale ) );

		return parent::delete( $post, $locale );
	}

	/**
	 * Returns the content to show instead of `post_content`.
	 *
	 * @param WP_Post $post   Post.
	 * @param string  $locale Language to show.
	 * @return string
	 */
	public function get_displayed_content( WP_Post $post, $locale ) {
		return $this->get_content( $post, $locale );
	}
}
