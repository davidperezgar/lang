<?php
/**
 * Tests that post languages survive an uninstall, a reinstall and an export.
 *
 * @package Lang
 */

class Test_Lang_Exit_Plan extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();

		update_option( 'WPLANG', '' );
		update_option( 'lang_languages', array( 'es_ES', 'ca' ) );
	}

	public function tear_down() {
		lang_forget_kept_languages();

		parent::tear_down();
	}

	/**
	 * Clears the stored language of a post, as if the column had been dropped and added again.
	 *
	 * @param int $post_id Post ID.
	 */
	private function clear_language( $post_id ) {
		global $wpdb;

		$wpdb->update( $wpdb->posts, array( 'post_locale' => '' ), array( 'ID' => $post_id ) );
		clean_post_cache( $post_id );
	}

	public function test_languages_are_copied_to_meta() {
		$en = self::factory()->post->create();
		$es = self::factory()->post->create();
		lang_set_post_language( $es, 'es_ES' );

		$this->assertGreaterThanOrEqual( 2, lang_keep_languages_in_meta() );
		$this->assertSame( 'en_US', get_post_meta( $en, LANG_KEPT_LANGUAGE_META_KEY, true ) );
		$this->assertSame( 'es_ES', get_post_meta( $es, LANG_KEPT_LANGUAGE_META_KEY, true ) );
	}

	public function test_copying_again_replaces_kept_languages() {
		$post_id = self::factory()->post->create();
		lang_keep_languages_in_meta();
		lang_set_post_language( $post_id, 'ca' );
		lang_keep_languages_in_meta();

		$this->assertSame( array( 'ca' ), get_post_meta( $post_id, LANG_KEPT_LANGUAGE_META_KEY, false ) );
	}

	public function test_backfill_restores_kept_languages() {
		$es = self::factory()->post->create();
		$en = self::factory()->post->create();
		lang_set_post_language( $es, 'es_ES' );
		lang_keep_languages_in_meta();
		$this->clear_language( $es );
		$this->clear_language( $en );

		lang_backfill_post_languages();

		$this->assertSame( 'es_ES', lang_get_stored_post_language( $es ) );
		$this->assertSame( 'en_US', lang_get_stored_post_language( $en ) );
		$this->assertSame( '', get_post_meta( $es, LANG_KEPT_LANGUAGE_META_KEY, true ), 'The kept language is removed once it is back in the column.' );
	}

	public function test_install_restores_kept_languages_at_once() {
		$es = self::factory()->post->create();
		lang_set_post_language( $es, 'es_ES' );
		lang_keep_languages_in_meta();
		$this->clear_language( $es );

		lang_install();

		$this->assertSame( 'es_ES', lang_get_stored_post_language( $es ), 'No backfill needed.' );
		$this->assertSame( '', get_post_meta( $es, LANG_KEPT_LANGUAGE_META_KEY, true ) );
	}

	public function test_saving_before_the_backfill_keeps_the_language() {
		global $wpdb;

		$post_id = self::factory()->post->create();
		$this->clear_language( $post_id );
		// Kept by an uninstall, before the backfill reached the post.
		// phpcs:disable WordPress.DB.SlowDBQuery -- Test setup.
		$wpdb->insert(
			$wpdb->postmeta,
			array(
				'post_id'    => $post_id,
				'meta_key'   => LANG_KEPT_LANGUAGE_META_KEY,
				'meta_value' => 'ca',
			)
		);
		// phpcs:enable
		wp_cache_delete( $post_id, 'post_meta' );

		wp_update_post(
			array(
				'ID'         => $post_id,
				'post_title' => 'Edited',
			)
		);

		$this->assertSame( 'ca', lang_get_stored_post_language( $post_id ) );
	}

	public function test_backfill_ignores_invalid_kept_languages() {
		$post_id = self::factory()->post->create();
		$this->clear_language( $post_id );
		add_metadata( 'post', $post_id, LANG_KEPT_LANGUAGE_META_KEY, 'not a locale' );

		lang_backfill_post_languages();

		$this->assertSame( 'en_US', lang_get_stored_post_language( $post_id ) );
	}

	public function test_imported_language_is_stored_in_column() {
		$post_id = self::factory()->post->create();

		add_post_meta( $post_id, LANG_KEPT_LANGUAGE_META_KEY, 'ca' );

		$this->assertSame( 'ca', lang_get_stored_post_language( $post_id ) );
		$this->assertSame( array(), get_post_meta( $post_id, LANG_KEPT_LANGUAGE_META_KEY, false ), 'The meta is not kept next to the column.' );
	}

	public function test_imported_language_on_untranslatable_type_is_dropped() {
		$attachment_id = self::factory()->attachment->create();

		add_post_meta( $attachment_id, LANG_KEPT_LANGUAGE_META_KEY, 'ca' );

		$this->assertSame( '', lang_get_stored_post_language( $attachment_id ) );
		$this->assertSame( array(), get_post_meta( $attachment_id, LANG_KEPT_LANGUAGE_META_KEY, false ) );
	}

	public function test_export_contains_languages() {
		require_once ABSPATH . 'wp-admin/includes/export.php';

		$post_id = self::factory()->post->create( array( 'post_title' => 'Hola' ) );
		lang_set_post_language( $post_id, 'es_ES' );

		ob_start();
		// export_wp() sends headers; they are ignored in the CLI.
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		@export_wp( array( 'content' => 'post' ) );
		$wxr = ob_get_clean();

		$this->assertStringContainsString( '<wp:meta_key><![CDATA[_lang_locale]]></wp:meta_key>', $wxr );
		$this->assertStringContainsString( '<wp:meta_value><![CDATA[es_ES]]></wp:meta_value>', $wxr );

		// Runs on shutdown after a real export.
		lang_forget_kept_languages();
		$this->assertSame( '', get_post_meta( $post_id, LANG_KEPT_LANGUAGE_META_KEY, true ) );
	}

	/**
	 * Uninstall, then install again: every post keeps its language.
	 *
	 * Dropping and adding the column commits the test transaction in MySQL, so
	 * the test deletes its own posts.
	 */
	public function test_uninstall_and_reinstall_keep_languages() {
		$es = self::factory()->post->create();
		$ca = self::factory()->post->create();
		lang_set_post_language( $es, 'es_ES' );
		lang_set_post_language( $ca, 'ca' );

		try {
			if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
				define( 'WP_UNINSTALL_PLUGIN', 'lang/lang.php' );
			}
			include dirname( __DIR__, 2 ) . '/uninstall.php';

			$this->assertFalse( lang_column_exists(), 'The column is dropped.' );
			$this->assertSame( 'es_ES', get_post_meta( $es, LANG_KEPT_LANGUAGE_META_KEY, true ) );
			$this->assertSame( array( 'es_ES', 'ca' ), get_option( 'lang_languages' ), 'The site languages stay.' );
			$this->assertFalse( get_option( 'lang_db_version' ) );

			$this->assertTrue( lang_install() );
			lang_backfill_post_languages();

			$this->assertSame( 'es_ES', lang_get_stored_post_language( $es ) );
			$this->assertSame( 'ca', lang_get_stored_post_language( $ca ) );
			$this->assertSame( '', get_post_meta( $ca, LANG_KEPT_LANGUAGE_META_KEY, true ) );
		} finally {
			if ( ! lang_column_exists() ) {
				lang_install();
			}
			wp_delete_post( $es, true );
			wp_delete_post( $ca, true );
		}
	}
}
