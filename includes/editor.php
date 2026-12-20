<?php
/**
 * Block editor: language rows in the post summary panel.
 *
 * @package Lang
 */

defined( 'ABSPATH' ) || exit;

/**
 * Enqueues the editor panel.
 */
function lang_enqueue_editor_assets() {
	$asset_file = LANG_DIR . 'build/editor.asset.php';

	// The script is built from src/ with `npm run build`.
	if ( ! file_exists( $asset_file ) ) {
		return;
	}

	$asset = require $asset_file;

	wp_enqueue_script(
		'lang-editor',
		plugins_url( 'build/editor.js', LANG_FILE ),
		$asset['dependencies'],
		$asset['version'],
		true
	);

	$css = LANG_DIR . 'assets/css/editor.css';

	wp_enqueue_style(
		'lang-editor',
		plugins_url( 'assets/css/editor.css', LANG_FILE ),
		array( 'wp-components' ),
		LANG_VERSION . '.' . filemtime( $css )
	);

	$languages = array();

	foreach ( lang_get_languages() as $locale ) {
		$languages[] = array(
			'locale' => $locale,
			'name'   => lang_get_language_name( $locale ),
		);
	}

	wp_add_inline_script(
		'lang-editor',
		'window.langEditorSettings = ' . wp_json_encode(
			array(
				'languages' => $languages,
				'metaKey'   => LANG_LANGUAGE_META_KEY,
				'postTypes' => lang_get_translatable_post_types(),
			)
		) . ';',
		'before'
	);

	wp_set_script_translations( 'lang-editor', 'lang' );
}
add_action( 'enqueue_block_editor_assets', 'lang_enqueue_editor_assets' );
