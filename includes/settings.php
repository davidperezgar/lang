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
 * For the same reason they are registered only once.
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
 * Moves the "Content languages" row right after "Site Language", and the
 * translations of the title and the tagline after them.
 *
 * Core prints its fields as fixed rows, and settings fields can only be
 * appended after the fixed rows. Without JavaScript the rows stay at the end.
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
			var rows = { languages: 'WPLANG', blogname: 'blogname', blogdescription: 'blogdescription' };
			Object.keys( rows ).forEach( function ( name ) {
				var row = document.querySelector( 'tr.lang-' + name + '-row' );
				var field = document.getElementById( rows[ name ] );
				var fieldRow = field && field.closest( 'tr' );
				if ( row && fieldRow ) {
					fieldRow.after( row );
				}
			} );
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

/**
 * Registers the URL settings.
 *
 * They are shown in Settings → Permalinks, which saves its own fields, but
 * registering them gives them a type, a default and a REST schema.
 *
 * @since n.e.x.t
 */
function lang_register_url_settings() {
	register_setting(
		'permalink',
		'lang_url_strategy',
		array(
			'type'              => 'string',
			'description'       => __( 'Where URLs show the language: a directory prefix, a domain per language, or the lang parameter.', 'lang' ),
			'sanitize_callback' => 'lang_sanitize_url_strategy',
			'default'           => 'directory',
		)
	);

	register_setting(
		'permalink',
		'lang_domains',
		array(
			'type'              => 'object',
			'description'       => __( 'Domain of each additional language, keyed by locale, for the domain strategy.', 'lang' ),
			'sanitize_callback' => 'lang_sanitize_domains',
			'default'           => array(),
		)
	);

	register_setting(
		'permalink',
		'lang_url_prefix_default',
		array(
			'type'              => 'boolean',
			'description'       => __( 'Whether URLs in the default language have a prefix too.', 'lang' ),
			'sanitize_callback' => 'rest_sanitize_boolean',
			'default'           => false,
		)
	);

	register_setting(
		'permalink',
		'lang_browser_redirect',
		array(
			'type'              => 'boolean',
			'description'       => __( 'Whether visitors arriving at the home page are sent to the home page in their browser language.', 'lang' ),
			'sanitize_callback' => 'rest_sanitize_boolean',
			'default'           => false,
		)
	);
}
add_action( 'init', 'lang_register_url_settings' );

/**
 * Sanitizes the URL strategy.
 *
 * @since n.e.x.t
 *
 * @param mixed $value Submitted value.
 * @return string
 */
function lang_sanitize_url_strategy( $value ) {
	return in_array( $value, lang_get_url_strategies(), true ) ? $value : 'directory';
}

/**
 * Sanitizes the domains of the languages.
 *
 * @since n.e.x.t
 *
 * @param mixed $value Submitted value: domains keyed by locale.
 * @return array<string, string>
 */
function lang_sanitize_domains( $value ) {
	$domains = array();

	foreach ( is_array( $value ) ? $value : array() as $locale => $domain ) {
		$domain = lang_sanitize_domain( $domain );

		if ( lang_is_valid_locale( $locale ) && '' !== $domain ) {
			$domains[ $locale ] = $domain;
		}
	}

	return $domains;
}

/**
 * Adds the "Languages" section to Settings → Permalinks.
 *
 * @since n.e.x.t
 */
function lang_add_url_settings_section() {
	add_settings_section(
		'lang-urls',
		__( 'Languages', 'lang' ),
		'lang_render_url_section',
		'permalink'
	);

	add_settings_field(
		'lang_url_strategy',
		__( 'Language in URLs', 'lang' ),
		'lang_render_url_field',
		'permalink',
		'lang-urls'
	);
}
add_action( 'admin_init', 'lang_add_url_settings_section' );

/**
 * Saves the URL settings with the rest of Settings → Permalinks.
 *
 * @since n.e.x.t
 */
function lang_save_url_settings() {
	if ( ! isset( $_POST['lang_url_strategy'] ) || ! current_user_can( 'manage_options' ) ) {
		return;
	}

	check_admin_referer( 'update-permalink' );

	update_option( 'lang_url_strategy', lang_sanitize_url_strategy( sanitize_key( wp_unslash( $_POST['lang_url_strategy'] ) ) ) );
	update_option( 'lang_url_prefix_default', ! empty( $_POST['lang_url_prefix_default'] ) );
	update_option( 'lang_browser_redirect', ! empty( $_POST['lang_browser_redirect'] ) );

	if ( isset( $_POST['lang_domains'] ) && is_array( $_POST['lang_domains'] ) ) {
		update_option( 'lang_domains', lang_sanitize_domains( map_deep( wp_unslash( $_POST['lang_domains'] ), 'sanitize_text_field' ) ) );
	}
}
add_action( 'load-options-permalink.php', 'lang_save_url_settings' );

/**
 * Renders the description of the "Languages" section.
 *
 * @since n.e.x.t
 */
function lang_render_url_section() {
	echo '<p>' . esc_html__( 'Where URLs show the language of the content. Content in the default language keeps its URLs unless it gets a prefix too; old URLs without a prefix are redirected.', 'lang' ) . '</p>';
}

/**
 * Renders the "Language in URLs" field.
 *
 * @since n.e.x.t
 */
function lang_render_url_field() {
	$strategy  = get_option( 'lang_url_strategy', 'directory' );
	$supported = lang_permalinks_support_directory();
	$example   = array_slice( lang_get_languages(), 1, 1 );
	$locale    = $example ? $example[0] : 'es_ES';
	$home      = untrailingslashit( get_option( 'home' ) );
	$domains   = (array) get_option( 'lang_domains', array() );
	?>
	<fieldset>
		<legend class="screen-reader-text"><?php esc_html_e( 'Language in URLs', 'lang' ); ?></legend>
		<label>
			<input type="radio" name="lang_url_strategy" value="directory" <?php checked( 'directory', $strategy ); ?> />
			<?php esc_html_e( 'Directory', 'lang' ); ?> <code><?php echo esc_html( $home . '/' . lang_get_language_slug( $locale ) . '/' ); ?></code>
		</label><br />
		<label>
			<input type="radio" name="lang_url_strategy" value="domain" <?php checked( 'domain', $strategy ); ?> />
			<?php esc_html_e( 'A domain per language', 'lang' ); ?>
		</label><br />
		<?php if ( array_slice( lang_get_languages(), 1 ) ) : ?>
			<table class="lang-domains" role="presentation" style="margin: 4px 0 8px 24px;">
				<?php foreach ( array_slice( lang_get_languages(), 1 ) as $additional ) : ?>
					<tr>
						<td><label for="lang-domain-<?php echo esc_attr( $additional ); ?>"><?php echo esc_html( lang_get_language_name( $additional ) ); ?></label></td>
						<td><input type="text" class="regular-text code" id="lang-domain-<?php echo esc_attr( $additional ); ?>" name="lang_domains[<?php echo esc_attr( $additional ); ?>]" value="<?php echo esc_attr( isset( $domains[ $additional ] ) ? $domains[ $additional ] : '' ); ?>" placeholder="example.<?php echo esc_attr( strtolower( (string) strtok( $additional, '_' ) ) ); ?>" /></td>
					</tr>
				<?php endforeach; ?>
			</table>
			<p class="description" style="margin-left: 24px;"><?php esc_html_e( 'Point each domain at this site. The default language, the admin and drafts stay on the site address.', 'lang' ); ?></p>
		<?php endif; ?>
		<label>
			<input type="radio" name="lang_url_strategy" value="none" <?php checked( 'none', $strategy ); ?> />
			<?php esc_html_e( 'A parameter', 'lang' ); ?> <code><?php echo esc_html( $home . '/?lang=' . lang_locale_to_tag( $locale ) ); ?></code>
		</label>
		<?php if ( ! $supported ) : ?>
			<p class="description"><?php esc_html_e( 'The directory needs a permalink structure other than Plain, without index.php. Until then URLs have the parameter.', 'lang' ); ?></p>
		<?php endif; ?>
		<p>
			<label>
				<input type="checkbox" name="lang_url_prefix_default" value="1" <?php checked( (bool) get_option( 'lang_url_prefix_default', false ) ); ?> />
				<?php
				/* translators: %s: URL prefix of the default language, such as "/en/". */
				printf( esc_html__( 'Add a prefix to the default language too (%s)', 'lang' ), '<code>/' . esc_html( lang_get_language_slug( lang_get_default_language() ) ) . '/</code>' );
				?>
			</label>
		</p>
		<p>
			<label>
				<input type="checkbox" name="lang_browser_redirect" value="1" <?php checked( (bool) get_option( 'lang_browser_redirect', false ) ); ?> />
				<?php esc_html_e( 'Send visitors who arrive at the home page to the home page in their browser language', 'lang' ); ?>
			</label>
		</p>
		<p class="description"><?php esc_html_e( 'Only from another site or a typed address, never between pages of this site. Exclude the home page from page caches that do not vary on Accept-Language.', 'lang' ); ?></p>
	</fieldset>
	<?php
}
