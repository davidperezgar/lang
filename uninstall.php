<?php
/**
 * Uninstall: drops the `post_locale` column on every site, but keeps the data.
 *
 * Before the column is dropped, each post's language is copied to the
 * `_lang_locale` meta key. The site languages and the translation groups stay
 * too. Removing a plugin should not lose which language each post is in: a
 * reinstall reads the languages back, an export carries them, and other
 * plugins can migrate from them.
 *
 * To remove the kept languages and the settings as well, define
 * `LANG_DELETE_DATA_ON_UNINSTALL` as true in wp-config.php. Translation groups
 * stay in the term tables either way, like terms of any other taxonomy whose
 * plugin is removed.
 *
 * @package Lang
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/includes/storage.php';

/**
 * Removes the plugin column of the current site, and its data when asked to.
 */
function lang_uninstall_site() {
	global $wpdb;

	$delete_data = defined( 'LANG_DELETE_DATA_ON_UNINSTALL' ) && LANG_DELETE_DATA_ON_UNINSTALL;

	if ( $delete_data ) {
		lang_forget_kept_languages();
	} elseif ( false === lang_keep_languages_in_meta() ) {
		// Never drop the column if its data could not be copied.
		return;
	}

	// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Removes the plugin column.
	if ( lang_column_exists() ) {
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW INDEX FROM %i WHERE Key_name = %s', $wpdb->posts, 'type_status_locale_date' ) ) ) {
			$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i DROP INDEX type_status_locale_date', $wpdb->posts ) );
		}

		$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i DROP COLUMN post_locale', $wpdb->posts ) );
	}
	// phpcs:enable

	delete_option( 'lang_db_version' );

	if ( $delete_data ) {
		delete_option( 'lang_languages' );
	}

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
