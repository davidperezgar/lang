<?php
/**
 * Uninstall: drops the `post_locale` column, the term language meta and the
 * plugin options on every site.
 *
 * Translation groups stay in the term tables, like terms of any other
 * taxonomy whose plugin is removed. Translated terms stay as plain terms.
 *
 * @package Lang
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Removes the plugin data of the current site.
 */
function lang_uninstall_site() {
	global $wpdb;

	// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Removes the plugin column.
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $wpdb->posts, 'post_locale' ) ) ) {
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW INDEX FROM %i WHERE Key_name = %s', $wpdb->posts, 'type_status_locale_date' ) ) ) {
			$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i DROP INDEX type_status_locale_date', $wpdb->posts ) );
		}

		$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i DROP COLUMN post_locale', $wpdb->posts ) );
	}
	// phpcs:enable

	delete_metadata( 'term', 0, '_lang_language', '', true );
	delete_metadata( 'term', 0, '_lang_group', '', true );
	delete_metadata( 'post', 0, '_lang_texts', '', true );

	delete_option( 'lang_db_version' );
	delete_option( 'lang_languages' );
	delete_option( 'lang_url_strategy' );
	delete_option( 'lang_url_prefix_default' );
	delete_option( 'lang_browser_redirect' );
	delete_option( 'lang_domains' );
	wp_clear_scheduled_hook( 'lang_backfill' );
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
