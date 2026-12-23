<?php
/**
 * Settings → General: "Content languages" field, under "Site Language".
 *
 * @package Lang
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers the options.
 *
 * The default language goes last: options.php saves them in this order, and
 * the previous default joins the additional languages after they are saved.
 */
function lang_register_settings() {
	register_setting(
		'general',
		'lang_languages',
		array(
			'type'              => 'array',
			'description'       => __( 'Additional content languages, as WordPress locales. The default one is not in the list.', 'lang' ),
			'sanitize_callback' => 'lang_sanitize_languages',
			'default'           => array(),
			'show_in_rest'      => array(
				'schema' => array(
					'type'  => 'array',
					'items' => array( 'type' => 'string' ),
				),
			),
		)
	);

	register_setting(
		'general',
		'lang_default_language',
		array(
			'type'              => 'string',
			'description'       => __( 'Default content language, as a WordPress locale.', 'lang' ),
			'sanitize_callback' => 'lang_sanitize_default_language',
			'show_in_rest'      => true,
		)
	);
}
add_action( 'init', 'lang_register_settings' );
add_action( 'admin_init', 'lang_register_settings' );

/**
 * Sanitizes the default language. Anything that is not a locale keeps the current one.
 *
 * @since n.e.x.t
 *
 * @param mixed $value Submitted value.
 * @return string
 */
function lang_sanitize_default_language( $value ) {
	return lang_is_valid_locale( $value ) ? $value : lang_get_default_language();
}

/**
 * Keeps the previous default language as an additional one.
 *
 * @since n.e.x.t
 *
 * @param mixed  $old_value Previous value.
 * @param string $value     New value.
 */
function lang_keep_previous_default_language( $old_value, $value ) {
	$additional = get_option( 'lang_languages', array() );
	$additional = array_merge( is_array( $additional ) ? $additional : array(), array( $old_value ) );

	update_option( 'lang_languages', array_values( array_diff( array_filter( $additional, 'lang_is_valid_locale' ), array( $value ) ) ) );
}
add_action( 'update_option_lang_default_language', 'lang_keep_previous_default_language', 10, 2 );

/**
 * Sanitizes the additional languages, adding the one picked in the "Add language" dropdown.
 *
 * Installs the language pack of a new language when the user can install languages.
 *
 * @param mixed $value Submitted value.
 * @return string[]
 */
function lang_sanitize_languages( $value ) {
	$languages = is_array( $value ) ? array_map( 'strval', $value ) : array();

	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce checked by options.php.
	if ( isset( $_POST['lang_add_language'] ) ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$new = sanitize_text_field( wp_unslash( $_POST['lang_add_language'] ) );

		if ( '' !== $new ) {
			$languages[] = $new;
		}
	}

	$default   = lang_get_default_language();
	$languages = array_values( array_unique( array_filter( $languages, 'lang_is_valid_locale' ) ) );
	$languages = array_values( array_diff( $languages, array( $default ) ) );

	if ( current_user_can( 'install_languages' ) && is_admin() ) {
		require_once ABSPATH . 'wp-admin/includes/translation-install.php';

		$installed = get_available_languages();

		foreach ( $languages as $locale ) {
			if ( 'en_US' !== $locale && ! in_array( $locale, $installed, true ) && wp_can_install_language_pack() ) {
				wp_download_language_pack( $locale );
			}
		}
	}

	return $languages;
}

/**
 * Adds the field to Settings → General.
 */
function lang_add_settings_field() {
	add_settings_field(
		'lang_languages',
		__( 'Content languages', 'lang' ),
		'lang_render_languages_field',
		'general',
		'default',
		array( 'class' => 'lang-languages-row' )
	);
}
add_action( 'admin_init', 'lang_add_settings_field' );

/**
 * Moves the "Content languages" row right after "Site Language".
 *
 * Core prints Site Language as a fixed row, and settings fields can only be
 * appended after the fixed rows. Without JavaScript the row stays at the end.
 *
 * @param string $hook_suffix Current admin page.
 */
function lang_move_languages_field( $hook_suffix ) {
	if ( 'options-general.php' !== $hook_suffix ) {
		return;
	}

	wp_register_script( 'lang-settings', '', array(), LANG_VERSION, true );
	wp_enqueue_script( 'lang-settings' );
	wp_add_inline_script(
		'lang-settings',
		"( function () {
			var row = document.querySelector( 'tr.lang-languages-row' );
			var site = document.getElementById( 'WPLANG' );
			var siteRow = site && site.closest( 'tr' );
			if ( row && siteRow ) {
				siteRow.after( row );
			}
		} )();"
	);
}
add_action( 'admin_enqueue_scripts', 'lang_move_languages_field' );

/**
 * Renders the field.
 */
function lang_render_languages_field() {
	require_once ABSPATH . 'wp-admin/includes/translation-install.php';

	$default    = lang_get_default_language();
	$additional = array_slice( lang_get_languages(), 1 );
	?>
	<fieldset>
		<legend class="screen-reader-text"><?php esc_html_e( 'Content languages', 'lang' ); ?></legend>
		<p>
			<label for="lang_default_language"><?php esc_html_e( 'Default:', 'lang' ); ?></label>
			<select name="lang_default_language" id="lang_default_language">
				<?php foreach ( lang_get_languages() as $locale ) : ?>
					<option value="<?php echo esc_attr( $locale ); ?>" lang="<?php echo esc_attr( lang_locale_to_tag( $locale ) ); ?>" <?php selected( $locale, $default ); ?>><?php echo esc_html( lang_get_language_name( $locale ) ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
		<input type="hidden" name="lang_languages[]" value="" />
		<?php foreach ( $additional as $locale ) : ?>
			<label>
				<input type="checkbox" name="lang_languages[]" value="<?php echo esc_attr( $locale ); ?>" checked />
				<?php echo esc_html( lang_get_language_name( $locale ) ); ?> <code><?php echo esc_html( $locale ); ?></code>
			</label><br />
		<?php endforeach; ?>
		<p>
			<label for="lang_add_language"><?php esc_html_e( 'Add language:', 'lang' ); ?></label>
			<select name="lang_add_language" id="lang_add_language">
				<option value=""><?php esc_html_e( '— Select —', 'lang' ); ?></option>
				<?php foreach ( lang_get_addable_languages() as $locale => $name ) : ?>
					<option value="<?php echo esc_attr( $locale ); ?>" lang="<?php echo esc_attr( lang_locale_to_tag( $locale ) ); ?>"><?php echo esc_html( $name ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
		<p class="description"><?php esc_html_e( 'The languages of the content. The Site Language is only the one of the dashboard and the theme. Untick a language to remove it. Posts keep their language.', 'lang' ); ?></p>
	</fieldset>
	<?php
}

/**
 * Returns the languages that can be added: installed ones, plus the ones the
 * user can install from WordPress.org.
 *
 * @return array<string, string> Native names keyed by locale.
 */
function lang_get_addable_languages() {
	$current   = lang_get_languages();
	$languages = array();
	$locales   = array_merge( array( 'en_US' ), get_available_languages() );

	if ( current_user_can( 'install_languages' ) && wp_can_install_language_pack() ) {
		$locales = array_merge( $locales, array_keys( wp_get_available_translations() ) );
	}

	foreach ( array_unique( $locales ) as $locale ) {
		if ( ! in_array( $locale, $current, true ) ) {
			$languages[ $locale ] = lang_get_language_name( $locale );
		}
	}

	asort( $languages );

	return $languages;
}
