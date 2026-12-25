<?php
/**
 * Translations in post meta and in the blocks of the content.
 *
 * @package Lang
 */

defined( 'ABSPATH' ) || exit;

/**
 * Default provider: the fields are post meta, and the content is in the blocks.
 *
 * See block-translations.php and content.php for the format of the blocks.
 *
 * @since n.e.x.t
 */
class Lang_Blocks_Provider extends Lang_Provider {

	/**
	 * Returns the name of the provider.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'blocks';
	}

	/**
	 * Handles any post that no other provider does.
	 *
	 * @param WP_Post $post Post.
	 * @return bool
	 */
	public function handles( WP_Post $post ) {
		return true;
	}

	/**
	 * Returns the languages of the content.
	 *
	 * @since n.e.x.t
	 *
	 * @param WP_Post $post Post.
	 * @return string[] Locales.
	 */
	protected function get_content_languages( WP_Post $post ) {
		return lang_get_content_languages( $post->post_content );
	}

	/**
	 * Returns the translated fields.
	 *
	 * @param WP_Post $post Post.
	 * @return array
	 */
	public function get_translations( WP_Post $post ) {
		$translations = array_fill_keys( $this->get_content_languages( $post ), array() );

		foreach ( (array) get_post_meta( $post->ID ) as $meta_key => $values ) {
			$parsed = lang_parse_field_meta_key( $meta_key );

			if ( $parsed && '' !== (string) $values[0] ) {
				$translations[ $parsed['locale'] ][ $parsed['field'] ] = (string) $values[0];
			}
		}

		return $translations;
	}

	/**
	 * Returns the content in a language.
	 *
	 * @param WP_Post $post   Post.
	 * @param string  $locale Language.
	 * @return string
	 */
	public function get_content( WP_Post $post, $locale ) {
		return lang_get_content_in_language( $post->post_content, $locale, lang_get_post_language( $post ) );
	}

	/**
	 * Saves a translation.
	 *
	 * @param WP_Post $post   Post.
	 * @param string  $locale Language of the translation.
	 * @param array   $data   Fields to save.
	 * @return true|WP_Error
	 */
	public function update( WP_Post $post, $locale, array $data ) {
		// The content goes first: it is the only part that can fail.
		if ( isset( $data['content'] ) ) {
			$result = $this->update_content( $post, $locale, (string) $data['content'] );

			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}

		foreach ( lang_get_translatable_fields() as $field => $post_field ) {
			if ( isset( $data[ $field ] ) ) {
				update_post_meta( $post->ID, lang_get_meta_key( $post_field, $locale ), wp_slash( (string) $data[ $field ] ) );
			}
		}

		return true;
	}

	/**
	 * Saves the content of a translation.
	 *
	 * @since n.e.x.t
	 *
	 * @param WP_Post $post    Post.
	 * @param string  $locale  Language of the translation.
	 * @param string  $content Whole content in that language.
	 * @return true|WP_Error
	 */
	protected function update_content( WP_Post $post, $locale, $content ) {
		$merged = lang_merge_content( $post->post_content, $content, lang_get_post_language( $post ), $locale );

		return is_wp_error( $merged ) ? $merged : $this->save_post_content( $post, $merged );
	}

	/**
	 * Deletes a translation.
	 *
	 * @param WP_Post $post   Post.
	 * @param string  $locale Language of the translation.
	 * @return true|WP_Error
	 */
	public function delete( WP_Post $post, $locale ) {
		$result = $this->save_post_content( $post, lang_remove_content_translation( $post->post_content, $locale, lang_get_post_language( $post ) ) );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		foreach ( lang_get_translatable_fields() as $post_field ) {
			delete_post_meta( $post->ID, lang_get_meta_key( $post_field, $locale ) );
		}

		return true;
	}

	/**
	 * Rendering the blocks already shows the current language.
	 *
	 * @param WP_Post $post   Post.
	 * @param string  $locale Language to show.
	 * @return null
	 */
	public function get_displayed_content( WP_Post $post, $locale ) {
		return null;
	}

	/**
	 * Updates `post_content` when it changes.
	 *
	 * @param WP_Post $post    Post.
	 * @param string  $content New content.
	 * @return true|WP_Error
	 */
	private function save_post_content( WP_Post $post, $content ) {
		if ( $content === $post->post_content ) {
			return true;
		}

		$result = wp_update_post(
			wp_slash(
				array(
					'ID'           => $post->ID,
					'post_content' => $content,
				)
			),
			true
		);

		return is_wp_error( $result ) ? $result : true;
	}
}
