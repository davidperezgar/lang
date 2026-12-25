<?php
/**
 * Uninstall: drops the language index and the plugin options on every site.
 *
 * Translations stay in the meta, the content and the options they are in: they
 * are content of the site, and installing the plugin again builds the index
 * from them. So does `lang_fallback_language`, the language of the posts that store none.
 *
 * @package Lang
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Removes the plugin data of the current site.
 */
function lang_uninstall_site() {
	global $wpdb;

	// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Removes the plugin table.
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'post_locales' ) );

	// Column of development versions before 0.2.
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $wpdb->posts, 'post_locale' ) ) ) {
		$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i DROP COLUMN post_locale', $wpdb->posts ) );
	}
	// phpcs:enable

	delete_option( 'lang_db_version' );
	delete_option( 'lang_index_complete' );
	delete_option( 'lang_languages' );
	delete_option( 'lang_default_language' );
	delete_option( 'lang_url_strategy' );
	delete_option( 'lang_url_prefix_default' );
	delete_option( 'lang_domains' );
	delete_option( 'lang_browser_redirect' );
	wp_clear_scheduled_hook( 'lang_index_posts' );
	wp_cache_flush();
}

if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $lang_site_id ) {
		switch_to_blog( $lang_site_id );
		lang_uninstall_site();
		restore_current_blog();
	}
} else {
	lang_uninstall_site();
}
