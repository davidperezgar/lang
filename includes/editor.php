<?php
/**
 * Block editor: a "Language" panel in the post sidebar.
 *
 * @package Lang
 */

defined( 'ABSPATH' ) || exit;

/**
 * Enqueues the editor panel.
 */
function lang_enqueue_editor_assets() {
	$file = LANG_DIR . 'assets/js/editor.js';

	wp_enqueue_script(
		'lang-editor',
		plugins_url( 'assets/js/editor.js', LANG_FILE ),
		array( 'wp-api-fetch', 'wp-components', 'wp-core-data', 'wp-data', 'wp-editor', 'wp-element', 'wp-i18n', 'wp-plugins' ),
		LANG_VERSION . '.' . filemtime( $file ),
		true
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
				'postTypes' => lang_get_translatable_post_types(),
			)
		) . ';',
		'before'
	);

	wp_set_script_translations( 'lang-editor', 'lang' );
}
add_action( 'enqueue_block_editor_assets', 'lang_enqueue_editor_assets' );
