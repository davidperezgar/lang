<?php
/**
 * Admin screens of translatable taxonomies: a Language field and a
 * Translations row on the term forms, and a Language column.
 *
 * "Add translation" opens the Add form of the taxonomy with the language
 * selected and the source term remembered, so the new term is linked when
 * it is saved.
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
	foreach ( lang_get_translatable_taxonomies() as $taxonomy ) {
		add_action( "{$taxonomy}_add_form_fields", 'lang_render_add_term_fields' );
		add_action( "{$taxonomy}_edit_form_fields", 'lang_render_edit_term_fields', 10, 2 );
		add_filter( "manage_edit-{$taxonomy}_columns", 'lang_add_term_language_column' );
		add_filter( "manage_{$taxonomy}_custom_column", 'lang_render_term_language_column', 10, 3 );
	}
}
add_action( 'admin_init', 'lang_admin_terms_init' );

/**
 * Renders the language select of the term forms.
 *
 * @internal
 *
 * @param string $selected Selected locale.
 */
function lang_render_term_language_select( $selected ) {
	?>
	<select name="lang_term_language" id="lang-term-language">
		<?php foreach ( lang_get_languages() as $locale ) : ?>
			<option value="<?php echo esc_attr( $locale ); ?>" lang="<?php echo esc_attr( lang_locale_to_tag( $locale ) ); ?>" <?php selected( $locale, $selected ); ?>><?php echo esc_html( lang_get_language_name( $locale ) ); ?></option>
		<?php endforeach; ?>
	</select>
	<?php
}

/**
 * Renders the language field of the Add form.
 *
 * @since n.e.x.t
 *
 * @param string $taxonomy Taxonomy.
 */
function lang_render_add_term_fields( $taxonomy ) {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Prefills a form.
	$source   = isset( $_GET['lang_translation_of'] ) ? get_term( absint( $_GET['lang_translation_of'] ), $taxonomy ) : null;
	$selected = isset( $_GET['lang_language'] ) ? sanitize_text_field( wp_unslash( $_GET['lang_language'] ) ) : lang_get_default_language();
	// phpcs:enable

	?>
	<div class="form-field term-lang-language-wrap">
		<label for="lang-term-language"><?php esc_html_e( 'Language', 'lang' ); ?></label>
		<?php lang_render_term_language_select( $selected ); ?>
		<?php if ( $source instanceof WP_Term ) : ?>
			<input type="hidden" name="lang_translation_of" value="<?php echo esc_attr( (string) $source->term_id ); ?>" />
			<p>
				<?php
				/* translators: %s: Term name. */
				printf( esc_html__( 'Translation of %s.', 'lang' ), '<strong>' . esc_html( $source->name ) . '</strong>' );
				?>
			</p>
		<?php endif; ?>
	</div>
	<?php
}

/**
 * Renders the Language and Translations rows of the Edit form.
 *
 * @since n.e.x.t
 *
 * @param WP_Term $term     Term.
 * @param string  $taxonomy Taxonomy.
 */
function lang_render_edit_term_fields( $term, $taxonomy ) {
	$translations = lang_get_term_translations( $term );
	$language     = lang_get_term_language( $term );

	?>
	<tr class="form-field term-lang-language-wrap">
		<th scope="row"><label for="lang-term-language"><?php esc_html_e( 'Language', 'lang' ); ?></label></th>
		<td><?php lang_render_term_language_select( $language ); ?></td>
	</tr>
	<tr class="form-field term-lang-translations-wrap">
		<th scope="row"><?php esc_html_e( 'Translations', 'lang' ); ?></th>
		<td>
			<ul style="margin: 0;">
				<?php foreach ( lang_get_languages() as $locale ) : ?>
					<?php
					if ( $locale === $language ) {
						continue;
					}
					?>
					<li>
						<?php echo esc_html( lang_get_language_name( $locale ) ); ?>:
						<?php if ( isset( $translations[ $locale ] ) ) : ?>
							<a href="<?php echo esc_url( (string) get_edit_term_link( $translations[ $locale ], $taxonomy ) ); ?>"><?php echo esc_html( get_term( $translations[ $locale ] )->name ); ?></a>
						<?php else : ?>
							<a href="<?php echo esc_url( lang_get_add_term_translation_url( $term, $locale ) ); ?>"><?php esc_html_e( 'Add translation', 'lang' ); ?></a>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
		</td>
	</tr>
	<?php
}

/**
 * Returns the URL of the Add form for a translation of a term.
 *
 * @since n.e.x.t
 *
 * @param WP_Term $term   Source term.
 * @param string  $locale Language of the translation.
 * @return string
 */
function lang_get_add_term_translation_url( $term, $locale ) {
	$taxonomy = get_taxonomy( $term->taxonomy );
	$args     = array(
		'taxonomy'            => $term->taxonomy,
		'lang_translation_of' => $term->term_id,
		'lang_language'       => $locale,
	);

	if ( $taxonomy && $taxonomy->object_type ) {
		$args['post_type'] = $taxonomy->object_type[0];
	}

	return add_query_arg( $args, admin_url( 'edit-tags.php' ) );
}

/**
 * Saves the language and translation of a term from the admin forms.
 *
 * Runs on `saved_term`, so terms created by code are left alone: only
 * requests from the term forms carry `lang_term_language`.
 *
 * @since n.e.x.t
 *
 * @param int    $term_id  Term ID.
 * @param int    $tt_id    Term taxonomy ID.
 * @param string $taxonomy Taxonomy.
 * @param bool   $update   Whether the term existed.
 */
function lang_save_term_fields( $term_id, $tt_id, $taxonomy, $update ) {
	if ( ! isset( $_POST['lang_term_language'] ) || ! lang_is_translatable_taxonomy( $taxonomy ) || ! current_user_can( 'edit_term', $term_id ) ) {
		return;
	}

	$nonce = $update
		? isset( $_POST['_wpnonce'] ) && wp_verify_nonce( sanitize_key( $_POST['_wpnonce'] ), 'update-tag_' . $term_id )
		: isset( $_POST['_wpnonce_add-tag'] ) && wp_verify_nonce( sanitize_key( $_POST['_wpnonce_add-tag'] ), 'add-tag' );

	if ( ! $nonce ) {
		return;
	}

	$locale = sanitize_text_field( wp_unslash( $_POST['lang_term_language'] ) );
	$source = ! $update && isset( $_POST['lang_translation_of'] ) ? get_term( absint( $_POST['lang_translation_of'] ), $taxonomy ) : null;

	if ( ! lang_is_site_language( $locale ) ) {
		return;
	}

	if ( $source instanceof WP_Term && current_user_can( 'edit_term', $source->term_id ) ) {
		$translations = lang_get_term_translations( $source );

		if ( ! isset( $translations[ $locale ] ) ) {
			$translations[ $locale ] = (int) $term_id;
			lang_set_term_translations( $translations );
			return;
		}
	}

	lang_set_term_language( $term_id, $locale );
}
add_action( 'saved_term', 'lang_save_term_fields', 10, 4 );

/**
 * Adds the Language column to the terms list.
 *
 * @since n.e.x.t
 *
 * @param string[] $columns Columns.
 * @return string[]
 */
function lang_add_term_language_column( $columns ) {
	$columns['lang_language'] = __( 'Language', 'lang' );

	return $columns;
}

/**
 * Renders the Language column of the terms list.
 *
 * @since n.e.x.t
 *
 * @param string $content Column content.
 * @param string $column  Column name.
 * @param int    $term_id Term ID.
 * @return string
 */
function lang_render_term_language_column( $content, $column, $term_id ) {
	if ( 'lang_language' !== $column ) {
		return $content;
	}

	$locale = (string) lang_get_term_language( $term_id );

	return sprintf( '<span lang="%s">%s</span>', esc_attr( lang_locale_to_tag( $locale ) ), esc_html( lang_get_language_name( $locale ) ) );
}
