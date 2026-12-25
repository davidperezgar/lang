<?php
/**
 * Admin screens of the terms: the translations in the Edit form, and a
 * Languages column in the list.
 *
 * @package Lang
 */

defined( 'ABSPATH' ) || exit;

/**
 * Adds the hooks of every translatable taxonomy.
 *
 * @since n.e.x.t
 */
function lang_admin_terms_init() {
	if ( count( lang_get_languages() ) < 2 ) {
		return;
	}

	foreach ( lang_get_translatable_taxonomies() as $taxonomy ) {
		add_action( "{$taxonomy}_edit_form_fields", 'lang_render_term_fields' );
		add_filter( "manage_edit-{$taxonomy}_columns", 'lang_add_term_languages_column' );
		add_filter( "manage_{$taxonomy}_custom_column", 'lang_render_term_languages_column', 10, 3 );
	}
}
add_action( 'admin_init', 'lang_admin_terms_init' );

/**
 * Renders the language of a term and its translations in the Edit form.
 *
 * @since n.e.x.t
 *
 * @param WP_Term $term Term.
 */
function lang_render_term_fields( $term ) {
	$language     = lang_get_term_language( $term );
	$translations = lang_get_term_translations( $term );
	$labels       = array(
		'name'        => __( 'Name', 'lang' ),
		'slug'        => __( 'Slug', 'lang' ),
		'description' => __( 'Description', 'lang' ),
	);

	?>
	<tr class="form-field term-lang-language-wrap">
		<th scope="row"><label for="lang-term-language"><?php esc_html_e( 'Language', 'lang' ); ?></label></th>
		<td>
			<select name="lang_term_language" id="lang-term-language">
				<?php foreach ( lang_get_languages() as $locale ) : ?>
					<option value="<?php echo esc_attr( $locale ); ?>" lang="<?php echo esc_attr( lang_locale_to_tag( $locale ) ); ?>" <?php selected( $locale, $language ); ?>><?php echo esc_html( lang_get_language_name( $locale ) ); ?></option>
				<?php endforeach; ?>
			</select>
			<p class="description"><?php esc_html_e( 'The language of the fields above. The term is the same in every language, with these translations.', 'lang' ); ?></p>
		</td>
	</tr>
	<?php foreach ( array_diff( lang_get_languages(), array( $language ) ) as $locale ) : ?>
		<?php $tag = lang_locale_to_tag( $locale ); ?>
		<tr class="form-field term-lang-translation-wrap">
			<th scope="row"><?php echo esc_html( lang_get_language_name( $locale ) ); ?></th>
			<td>
				<?php foreach ( $labels as $field => $label ) : ?>
					<?php
					$id     = "lang-term-$locale-$field";
					$value  = isset( $translations[ $locale ] ) ? $translations[ $locale ][ $field ] : '';
					$value  = 'slug' === $field ? urldecode( $value ) : $value;
					$source = 'slug' === $field ? '' : $term->$field;
					?>
					<p>
						<label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label><br />
						<?php if ( 'description' === $field ) : ?>
							<textarea name="lang_term[<?php echo esc_attr( $locale ); ?>][description]" id="<?php echo esc_attr( $id ); ?>" rows="3" lang="<?php echo esc_attr( $tag ); ?>" placeholder="<?php echo esc_attr( $source ); ?>"><?php echo esc_textarea( $value ); ?></textarea>
						<?php else : ?>
							<input type="text" name="lang_term[<?php echo esc_attr( $locale ); ?>][<?php echo esc_attr( $field ); ?>]" id="<?php echo esc_attr( $id ); ?>" value="<?php echo esc_attr( $value ); ?>" lang="<?php echo esc_attr( $tag ); ?>" placeholder="<?php echo esc_attr( $source ); ?>" />
						<?php endif; ?>
					</p>
				<?php endforeach; ?>
			</td>
		</tr>
	<?php endforeach; ?>
	<?php
}

/**
 * Saves the language and the translations of a term from the Edit form.
 *
 * @since n.e.x.t
 *
 * @param int    $term_id  Term ID.
 * @param int    $tt_id    Term taxonomy ID.
 * @param string $taxonomy Taxonomy.
 */
function lang_save_term_fields( $term_id, $tt_id, $taxonomy ) {
	if (
		! isset( $_POST['lang_term_language'], $_POST['_wpnonce'], $_POST['tag_ID'] )
		|| (int) $_POST['tag_ID'] !== (int) $term_id
		|| ! wp_verify_nonce( sanitize_key( $_POST['_wpnonce'] ), 'update-tag_' . $term_id )
		|| ! lang_is_translatable_taxonomy( $taxonomy )
		|| ! current_user_can( 'edit_term', $term_id )
	) {
		return;
	}

	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized as the fields of a term.
	$translations = isset( $_POST['lang_term'] ) && is_array( $_POST['lang_term'] ) ? wp_unslash( $_POST['lang_term'] ) : array();
	$language     = sanitize_text_field( wp_unslash( $_POST['lang_term_language'] ) );

	foreach ( $translations as $locale => $fields ) {
		if ( lang_get_term_language( $term_id ) !== $locale && is_array( $fields ) ) {
			lang_update_term_translation( $term_id, (string) $locale, array_filter( $fields, 'is_string' ) );
		}
	}

	lang_set_term_language( $term_id, $language );
}
add_action( 'edited_term', 'lang_save_term_fields', 10, 3 );

/**
 * Adds the Languages column to the list of terms.
 *
 * @since n.e.x.t
 *
 * @param string[] $columns Columns.
 * @return string[]
 */
function lang_add_term_languages_column( $columns ) {
	$columns['lang_languages'] = __( 'Languages', 'lang' );

	return $columns;
}

/**
 * Renders the Languages column of the list of terms.
 *
 * @since n.e.x.t
 *
 * @param string $content Column content.
 * @param string $column  Column name.
 * @param int    $term_id Term ID.
 * @return string
 */
function lang_render_term_languages_column( $content, $column, $term_id ) {
	if ( 'lang_languages' !== $column ) {
		return $content;
	}

	$items = array();

	foreach ( array_keys( lang_get_term_translations( $term_id ) ) as $locale ) {
		$items[] = sprintf( '<abbr title="%s">%s</abbr>', esc_attr( lang_get_language_name( $locale ) ), esc_html( lang_locale_to_tag( $locale ) ) );
	}

	return implode( ', ', $items );
}
