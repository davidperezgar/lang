<?php
/**
 * Classic editor: a box with the translations of the post.
 *
 * Shown for the posts that are not edited with blocks. The block editor has
 * its own interface.
 *
 * @package Lang
 */

defined( 'ABSPATH' ) || exit;

/**
 * Adds the box.
 *
 * @since n.e.x.t
 *
 * @param string  $post_type Post type.
 * @param WP_Post $post      Post.
 */
function lang_add_translations_meta_box( $post_type, $post ) {
	if ( ! $post instanceof WP_Post || ! lang_is_translatable_post_type( $post_type ) || use_block_editor_for_post( $post ) || count( lang_get_languages() ) < 2 ) {
		return;
	}

	add_meta_box( 'lang-translations', __( 'Translations', 'lang' ), 'lang_render_translations_meta_box', $post_type, 'normal', 'high' );
}
add_action( 'add_meta_boxes', 'lang_add_translations_meta_box', 10, 2 );

/**
 * Renders the box.
 *
 * @since n.e.x.t
 *
 * @param WP_Post $post Post.
 */
function lang_render_translations_meta_box( $post ) {
	$source       = lang_get_post_language( $post );
	$translations = lang_get_post_translations( $post );
	$provider     = lang_get_provider( $post );

	wp_nonce_field( 'lang_save_translations_' . $post->ID, 'lang_translations_nonce' );
	?>
	<p>
		<label for="lang-source"><?php esc_html_e( 'Original language:', 'lang' ); ?></label>
		<select name="lang_source" id="lang-source">
			<?php foreach ( lang_get_languages() as $locale ) : ?>
				<option value="<?php echo esc_attr( $locale ); ?>" <?php selected( $locale, $source ); ?> <?php disabled( $locale !== $source && isset( $translations[ $locale ] ) ); ?>><?php echo esc_html( lang_get_language_name( $locale ) ); ?></option>
			<?php endforeach; ?>
		</select>
	</p>
	<?php
	foreach ( array_diff( lang_get_languages(), array( $source ) ) as $locale ) :
		$translation = isset( $translations[ $locale ] ) ? $translations[ $locale ] : null;
		$is_draft    = lang_is_translation_draft( $post, $locale );
		$id          = 'lang-' . strtolower( lang_locale_to_tag( $locale ) );
		$name        = "lang_translations[$locale]";
		$content     = $provider->get_content( $post, $locale );
		$note        = $translation ? __( 'Translated', 'lang' ) : __( 'Not translated', 'lang' );
		$note        = $translation && $is_draft ? __( 'Draft', 'lang' ) : $note;
		?>
		<details lang="<?php echo esc_attr( lang_locale_to_tag( $locale ) ); ?>"<?php echo lang_get_list_filter() === $locale ? ' open' : ''; ?>>
			<summary style="padding: 8px 0; cursor: pointer;">
				<strong><?php echo esc_html( lang_get_language_name( $locale ) ); ?></strong>
				<span class="description"><?php echo esc_html( $note ); ?></span>
			</summary>
			<p>
				<label for="<?php echo esc_attr( $id ); ?>-title"><?php esc_html_e( 'Title', 'lang' ); ?></label>
				<input type="text" class="widefat" id="<?php echo esc_attr( $id ); ?>-title" name="<?php echo esc_attr( $name ); ?>[title]" value="<?php echo esc_attr( $translation ? $translation['title'] : '' ); ?>" placeholder="<?php echo esc_attr( $post->post_title ); ?>" />
			</p>
			<p>
				<label for="<?php echo esc_attr( $id ); ?>-slug"><?php esc_html_e( 'Slug', 'lang' ); ?></label>
				<input type="text" class="widefat" id="<?php echo esc_attr( $id ); ?>-slug" name="<?php echo esc_attr( $name ); ?>[slug]" value="<?php echo esc_attr( $translation ? urldecode( $translation['slug'] ) : '' ); ?>" />
			</p>
			<?php
			// The content with blocks is translated in the block editor.
			if ( post_type_supports( $post->post_type, 'editor' ) && ! has_blocks( $post->post_content ) ) {
				wp_editor(
					$content === $post->post_content ? '' : $content,
					// Letters and underscores only.
					'lang_content_' . strtolower( $locale ),
					array(
						'textarea_name' => $name . '[content]',
						'textarea_rows' => 12,
						'tinymce'       => false,
					)
				);
			}
			?>
			<p>
				<label for="<?php echo esc_attr( $id ); ?>-excerpt"><?php esc_html_e( 'Excerpt', 'lang' ); ?></label>
				<textarea class="widefat" rows="2" id="<?php echo esc_attr( $id ); ?>-excerpt" name="<?php echo esc_attr( $name ); ?>[excerpt]"><?php echo esc_textarea( $translation ? $translation['excerpt'] : '' ); ?></textarea>
			</p>
			<p>
				<label>
					<input type="hidden" name="<?php echo esc_attr( $name ); ?>[status]" value="publish" />
					<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[status]" value="draft" <?php checked( $is_draft ); ?> />
					<?php esc_html_e( 'Keep as a draft', 'lang' ); ?>
				</label>
				<?php if ( $translation && 'auto-draft' !== $post->post_status ) : ?>
					&nbsp; <a href="<?php echo esc_url( lang_get_translation_preview_link( $post, $locale ) ); ?>" target="_blank"><?php esc_html_e( 'Preview', 'lang' ); ?></a>
				<?php endif; ?>
			</p>
		</details>
	<?php endforeach; ?>
	<p class="description"><?php esc_html_e( 'What is left empty is shown in the original language.', 'lang' ); ?></p>
	<?php
}

/**
 * Saves the box.
 *
 * @since n.e.x.t
 *
 * @param int     $post_id Post ID.
 * @param WP_Post $post    Post.
 */
function lang_save_translations_meta_box( $post_id, $post ) {
	if ( ! isset( $_POST['lang_translations_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['lang_translations_nonce'] ), 'lang_save_translations_' . $post_id ) ) {
		return;
	}

	if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! lang_is_translatable_post_type( $post->post_type ) || ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}

	// Saving the content of a translation can save the post again.
	remove_action( 'save_post', 'lang_save_translations_meta_box' );

	if ( isset( $_POST['lang_source'] ) ) {
		$source = sanitize_text_field( wp_unslash( $_POST['lang_source'] ) );

		if ( lang_get_post_language( $post_id ) !== $source ) {
			lang_set_post_language( $post_id, $source );
		}
	}

	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each meta key has its sanitize callback.
	$submitted = isset( $_POST['lang_translations'] ) && is_array( $_POST['lang_translations'] ) ? wp_unslash( $_POST['lang_translations'] ) : array();

	foreach ( $submitted as $locale => $data ) {
		if ( ! is_array( $data ) || ! lang_is_site_language( $locale ) || lang_get_post_language( $post_id ) === $locale ) {
			continue;
		}

		$data     = lang_get_translation_data( array_filter( $data, 'is_string' ) );
		$is_empty = '' === trim( implode( '', array_diff_key( $data, array( 'status' => '' ) ) ) );

		if ( ! $is_empty ) {
			lang_update_translation( $post_id, $locale, $data );
		} elseif ( lang_get_post_translation( $post_id, $locale ) && isset( $data['content'] ) ) {
			lang_delete_translation( $post_id, $locale );
		}
	}

	add_action( 'save_post', 'lang_save_translations_meta_box', 10, 2 );
}
add_action( 'save_post', 'lang_save_translations_meta_box', 10, 2 );
