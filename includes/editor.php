<?php
/**
 * Block editor: language selector, translations of fields and blocks.
 *
 * @package Lang
 */

defined( 'ABSPATH' ) || exit;

/**
 * Enqueues the editor scripts.
 */
function lang_enqueue_editor_assets() {
	$scripts = array(
		'lang-editor-data'   => array( 'wp-block-editor', 'wp-blocks', 'wp-core-data', 'wp-data', 'wp-editor', 'wp-i18n', 'wp-rich-text' ),
		'lang-editor-blocks' => array( 'lang-editor-data', 'wp-components', 'wp-compose', 'wp-element', 'wp-hooks', 'wp-plugins' ),
		'lang-editor-fields' => array( 'lang-editor-blocks', 'wp-api-fetch', 'wp-components', 'wp-element', 'wp-plugins', 'wp-url' ),
	);

	foreach ( $scripts as $handle => $dependencies ) {
		$path = 'assets/js/' . substr( $handle, strlen( 'lang-' ) ) . '.js';

		wp_enqueue_script( $handle, plugins_url( $path, LANG_FILE ), $dependencies, LANG_VERSION . '.' . filemtime( LANG_DIR . $path ), true );
		wp_set_script_translations( $handle, 'lang' );
	}

	wp_enqueue_style(
		'lang-editor',
		plugins_url( 'assets/css/editor.css', LANG_FILE ),
		array( 'wp-components' ),
		LANG_VERSION . '.' . filemtime( LANG_DIR . 'assets/css/editor.css' )
	);

	wp_add_inline_script(
		'lang-editor-data',
		'window.langEditorSettings = ' . wp_json_encode( lang_get_editor_settings() ) . ';',
		'before'
	);
}
add_action( 'enqueue_block_editor_assets', 'lang_enqueue_editor_assets' );

/**
 * Enqueues the styles of the content of the editor, which can be in an iframe.
 *
 * @since n.e.x.t
 */
function lang_enqueue_editor_canvas_assets() {
	if ( ! is_admin() ) {
		return;
	}

	wp_enqueue_style(
		'lang-editor-canvas',
		plugins_url( 'assets/css/editor-canvas.css', LANG_FILE ),
		array(),
		LANG_VERSION . '.' . filemtime( LANG_DIR . 'assets/css/editor-canvas.css' )
	);
}
add_action( 'enqueue_block_assets', 'lang_enqueue_editor_canvas_assets' );

/**
 * Returns the data that the editor scripts need.
 *
 * @since n.e.x.t
 *
 * @return array
 */
function lang_get_editor_settings() {
	$languages        = array();
	$block_attributes = array();
	$meta_fields      = array();

	foreach ( lang_get_languages() as $locale ) {
		$languages[] = array(
			'locale' => $locale,
			'name'   => lang_get_language_name( $locale ),
		);
	}

	foreach ( array_keys( WP_Block_Type_Registry::get_instance()->get_all_registered() ) as $block_name ) {
		$attributes = lang_get_translatable_block_attributes( $block_name );

		if ( $attributes ) {
			$block_attributes[ $block_name ] = $attributes;
		}
	}

	foreach ( lang_get_translatable_post_types() as $post_type ) {
		$meta_fields[ $post_type ] = lang_get_editor_meta_fields( $post_type );
	}

	$translator = lang_get_translator();

	return array(
		'languages'       => $languages,
		'translator'      => $translator ? array_intersect_key( $translator, array_flip( array( 'name', 'origin', 'batch' ) ) ) : null,
		'metaKey'         => LANG_LANGUAGE_META_KEY,
		// The language of the link that opened the editor.
		'initialLanguage' => lang_get_list_filter(),
		'postTypes'       => lang_get_translatable_post_types(),
		// Templates and patterns do not store a language: they are in the one of the content without a language.
		'blockPostTypes'  => lang_get_block_post_types(),
		'siteLanguage'    => lang_get_fallback_language(),
		'blockLabels'     => (object) lang_get_block_labels(),
		'blockAttributes' => (object) $block_attributes,
		'metaFields'      => (object) $meta_fields,
	);
}

/**
 * Returns the translatable post meta that can be edited as text in the editor.
 *
 * @since n.e.x.t
 *
 * @param string $post_type Post type.
 * @return array<int, array{key: string, label: string}>
 */
function lang_get_editor_meta_fields( $post_type ) {
	$registered = array_merge( get_registered_meta_keys( 'post' ), get_registered_meta_keys( 'post', $post_type ) );
	$fields     = array();

	// The editor saves the meta of a post only with custom fields support.
	foreach ( post_type_supports( $post_type, 'custom-fields' ) ? lang_get_translatable_meta_keys( $post_type ) : array() as $meta_key ) {
		$args = isset( $registered[ $meta_key ] ) ? $registered[ $meta_key ] : array();

		if ( empty( $args['show_in_rest'] ) || empty( $args['single'] ) || 'string' !== $args['type'] ) {
			continue;
		}

		$fields[] = array(
			'key'   => $meta_key,
			'label' => ! empty( $args['label'] ) ? $args['label'] : $meta_key,
		);
	}

	return $fields;
}
