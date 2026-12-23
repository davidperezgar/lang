<?php
/**
 * Block editor: translations in the post summary panel and in the blocks.
 *
 * @package Lang
 */

defined( 'ABSPATH' ) || exit;

/**
 * Enqueues the editor script.
 */
function lang_enqueue_editor_assets() {
	$file = LANG_DIR . 'assets/js/editor.js';

	wp_enqueue_script(
		'lang-editor',
		plugins_url( 'assets/js/editor.js', LANG_FILE ),
		array( 'wp-block-editor', 'wp-blocks', 'wp-components', 'wp-compose', 'wp-data', 'wp-editor', 'wp-element', 'wp-hooks', 'wp-i18n', 'wp-plugins' ),
		LANG_VERSION . '.' . filemtime( $file ),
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
