<?php
/**
 * Tests for the post_locale column.
 *
 * @package Lang
 */

class Test_Lang_Storage extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();

		update_option( 'WPLANG', '' );
		update_option( 'lang_languages', array( 'es_ES', 'ca' ) );
	}

	/**
	 * Clears the stored language of a post, like a post saved before the plugin was active.
	 *
	 * @param int $post_id Post ID.
	 */
	private function clear_language( $post_id ) {
		global $wpdb;

		$wpdb->update( $wpdb->posts, array( 'post_locale' => '' ), array( 'ID' => $post_id ) );
		clean_post_cache( $post_id );
	}

	public function test_column_and_index_are_installed() {
		global $wpdb;

		$this->assertTrue( lang_column_exists() );
		$this->assertTrue( lang_is_storage_ready() );
		$this->assertNotEmpty( $wpdb->get_var( $wpdb->prepare( 'SHOW INDEX FROM %i WHERE Key_name = %s', $wpdb->posts, 'type_status_locale_date' ) ) );
	}

	public function test_install_is_idempotent() {
		$this->assertTrue( lang_install() );
		$this->assertTrue( lang_install() );
	}

	public function test_language_is_read_from_post_object() {
		$post_id = self::factory()->post->create();
		lang_set_post_language( $post_id, 'es_ES' );

		$post = get_post( $post_id );
		$num  = get_num_queries();

		$this->assertSame( 'es_ES', lang_get_post_language( $post ) );
		$this->assertSame( $num, get_num_queries(), 'Reading the language needs no query.' );
	}

	public function test_untranslatable_post_types_get_no_language() {
		$attachment_id = self::factory()->attachment->create();

		$this->assertSame( '', lang_get_stored_post_language( $attachment_id ) );
	}

	public function test_language_where_clause() {
		$en = self::factory()->post->create();
		$es = self::factory()->post->create();
		lang_set_post_language( $es, 'es_ES' );

		$filter = static function ( $where ) {
			return $where . lang_get_language_where( 'es_ES' );
		};
		add_filter( 'posts_where', $filter );
		$ids = get_posts(
			array(
				'fields'           => 'ids',
				'suppress_filters' => false,
			)
		);
		remove_filter( 'posts_where', $filter );

		$this->assertSame( array( $es ), $ids );
		$this->assertSame( '', lang_get_language_where( 'not a locale' ) );
		$this->assertNotContains( $en, $ids );
	}

	public function test_count_posts_per_language_and_status() {
		self::factory()->post->create_many( 2 );
		$es = self::factory()->post->create( array( 'post_status' => 'draft' ) );
		lang_set_post_language( $es, 'es_ES' );

		$counts = lang_count_posts( 'post' );

		$this->assertSame( 2, $counts['en_US']['publish'] );
		$this->assertSame( 1, $counts['es_ES']['draft'] );

		lang_set_post_language( $es, 'ca' );
		$counts = lang_count_posts( 'post' );

		$this->assertArrayNotHasKey( 'es_ES', $counts, 'The cache is cleared when a language changes.' );
		$this->assertSame( 1, $counts['ca']['draft'] );
	}

	public function test_backfill_uses_default_language_and_version_0_1_terms() {
		register_taxonomy( 'wp_language', 'post' );

		$plain  = self::factory()->post->create();
		$tagged = self::factory()->post->create();
		$this->clear_language( $plain );
		$this->clear_language( $tagged );
		wp_set_object_terms( $tagged, array( 'ca' ), 'wp_language' );

		$this->assertSame( 2, lang_backfill_post_languages( 10 ) );
		$this->assertSame( 0, lang_backfill_post_languages( 10 ) );
		$this->assertSame( 'en_US', lang_get_stored_post_language( $plain ) );
		$this->assertSame( 'ca', lang_get_stored_post_language( $tagged ) );

		unregister_taxonomy( 'wp_language' );
	}

	public function test_backfill_runs_in_batches() {
		$ids = self::factory()->post->create_many( 3 );
		array_map( array( $this, 'clear_language' ), $ids );

		$this->assertSame( 2, lang_backfill_post_languages( 2 ) );
		$this->assertSame( 1, lang_backfill_post_languages( 2 ) );
		$this->assertSame( 0, lang_backfill_post_languages( 2 ) );
	}

	public function test_language_meta_is_backed_by_the_column() {
		global $wpdb;

		$post_id = self::factory()->post->create();

		$this->assertSame( 'en_US', get_post_meta( $post_id, LANG_LANGUAGE_META_KEY, true ) );
		$this->assertTrue( update_post_meta( $post_id, LANG_LANGUAGE_META_KEY, 'ca' ) );
		$this->assertSame( 'ca', get_post( $post_id )->post_locale );
		$this->assertFalse( update_post_meta( $post_id, LANG_LANGUAGE_META_KEY, 'fr_FR' ), 'Not a site language.' );
		$this->assertTrue( delete_post_meta( $post_id, LANG_LANGUAGE_META_KEY ) );
		$this->assertSame( 'ca', lang_get_post_language( $post_id ), 'Deleting the meta keeps the language.' );
		$this->assertSame( '0', $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = %s", LANG_LANGUAGE_META_KEY ) ) );
	}
}
