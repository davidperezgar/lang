<?php
/**
 * Tests for the language index.
 *
 * @package Lang
 */

class Test_Lang_Storage extends Lang_TestCase {

	public function test_install_is_idempotent() {
		$this->assertTrue( lang_install() );
		$this->assertTrue( lang_install() );
		$this->assertTrue( lang_is_storage_ready() );
	}

	public function test_index_follows_the_post() {
		$post_id = $this->create_translated_post( array( 'post_date' => '2026-01-02 03:04:05' ) );
		$rows    = $this->get_rows( $post_id );

		$this->assertSame( array( 'en_US', 'es_ES' ), array_keys( $rows ) );
		$this->assertSame( 'hello', $rows['en_US']->slug );
		$this->assertSame( 'hola', $rows['es_ES']->slug );
		$this->assertSame( 'publish', $rows['es_ES']->post_status );
		$this->assertSame( '2026-01-02 03:04:05', $rows['es_ES']->post_date );

		wp_update_post(
			array(
				'ID'          => $post_id,
				'post_status' => 'private',
			)
		);
		$this->assertSame( 'private', $this->get_rows( $post_id )['es_ES']->post_status );

		wp_delete_post( $post_id, true );
		$this->assertSame( array(), $this->get_rows( $post_id ) );
	}

	public function test_auto_drafts_and_other_types_are_not_indexed() {
		$draft      = self::factory()->post->create( array( 'post_status' => 'auto-draft' ) );
		$attachment = self::factory()->attachment->create();

		$this->assertSame( array(), $this->get_rows( $draft ) );
		$this->assertSame( array(), $this->get_rows( $attachment ) );
	}

	public function test_scheduled_post_is_indexed_when_published() {
		$post_id = $this->create_translated_post(
			array(
				'post_status' => 'future',
				'post_date'   => gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ),
			)
		);
		$this->assertSame( 'future', $this->get_rows( $post_id )['es_ES']->post_status );

		wp_publish_post( $post_id );
		$this->assertSame( 'publish', $this->get_rows( $post_id )['es_ES']->post_status );
	}

	public function test_changing_source_language_moves_the_row() {
		$post_id = self::factory()->post->create();

		$this->assertTrue( lang_set_post_language( $post_id, 'ca' ) );
		$this->assertSame( array( 'ca' ), array_keys( $this->get_rows( $post_id ) ) );
	}

	public function test_slugs_are_unique_per_language() {
		$first  = $this->create_translated_post();
		$second = $this->create_translated_post( array( 'post_title' => 'Hi' ) );

		$this->assertSame( 'hola', lang_get_post_translation( $first, 'es_ES' )['slug'] );
		$this->assertSame( 'hola-2', lang_get_post_translation( $second, 'es_ES' )['slug'] );

		// The same slug in another language is fine.
		lang_create_translation( $second, 'ca', array( 'title' => 'Hola' ) );
		$this->assertSame( 'hola', lang_get_post_translation( $second, 'ca' )['slug'] );
	}

	public function test_source_slug_avoids_translations_of_other_posts() {
		$spanish = self::factory()->post->create( array( 'post_title' => 'Adiós' ) );
		lang_set_post_language( $spanish, 'es_ES' );
		lang_create_translation( $spanish, 'en_US', array( 'title' => 'Bye' ) );

		$english = self::factory()->post->create( array( 'post_title' => 'Bye' ) );

		$this->assertSame( 'bye-2', get_post( $english )->post_name );
	}

	public function test_drafts_get_their_slug_when_published() {
		$post_id = $this->create_translated_post( array( 'post_status' => 'draft' ) );
		$this->assertSame( '', lang_get_post_translation( $post_id, 'es_ES' )['slug'] );

		wp_publish_post( $post_id );
		$this->assertSame( 'hola', lang_get_post_translation( $post_id, 'es_ES' )['slug'] );
	}

	public function test_count_posts() {
		$this->create_translated_post();
		self::factory()->post->create( array( 'post_status' => 'draft' ) );

		$this->assertSame( 1, lang_count_posts( 'post' )['en_US']['publish'] );
		$this->assertSame( 1, lang_count_posts( 'post' )['en_US']['draft'] );
		$this->assertSame( 1, lang_count_posts( 'post' )['es_ES']['publish'] );

		$this->create_translated_post();
		$this->assertSame( 2, lang_count_posts( 'post' )['es_ES']['publish'], 'The cache is cleared.' );
	}

	public function test_missing_posts_are_indexed_in_batches() {
		$ids   = self::factory()->post->create_many( 2 );
		$ids[] = $this->create_translated_post();
		lang_empty_index();

		$this->assertFalse( lang_is_index_complete() );
		$this->assertSame( 2, lang_index_missing_posts( 2 ) );
		$this->assertFalse( lang_is_index_complete() );
		$this->assertSame( 1, lang_index_missing_posts( 2 ) );
		$this->assertTrue( lang_is_index_complete() );
		$this->assertSame( array( 'en_US', 'es_ES' ), array_keys( $this->get_rows( $ids[2] ) ) );
	}

	public function test_content_language_is_separate_from_the_site_language() {
		$old = self::factory()->post->create();

		update_option( 'WPLANG', 'es_ES' );
		$this->assertSame( 'en_US', lang_get_default_language() );

		update_option( 'lang_default_language', 'es_ES' );
		$new = self::factory()->post->create();

		$this->assertSame( array( 'es_ES', 'ca', 'en_US' ), lang_get_languages(), 'The previous default is still a language.' );
		$this->assertSame( 'en_US', lang_get_post_language( $old ) );
		$this->assertSame( 'es_ES', lang_get_post_language( $new ) );

		update_option( 'lang_default_language', 'nope' );
		$this->assertSame( 'es_ES', lang_get_default_language() );
	}

	public function test_posts_changed_without_the_plugin_are_indexed_again() {
		global $wpdb;

		$changed   = $this->create_translated_post();
		$unchanged = $this->create_translated_post();

		$wpdb->update( $wpdb->posts, array( 'post_status' => 'private' ), array( 'ID' => $changed ) );
		clean_post_cache( $changed );
		lang_activate();

		$this->assertSame( array(), $this->get_rows( $changed ), 'Not listed as published.' );
		$this->assertCount( 2, $this->get_rows( $unchanged ) );
		$this->assertFalse( lang_is_index_complete() );

		lang_index_missing_posts();
		$this->assertSame( 'private', $this->get_rows( $changed )['es_ES']->post_status );
	}

	public function test_content_translated_without_a_title() {
		$content = '<!-- wp:paragraph --><p>One</p><!-- /wp:paragraph -->';
		$post_id = self::factory()->post->create(
			array(
				'post_title'   => 'Hello',
				'post_content' => wp_slash( lang_merge_content( $content, str_replace( 'One', 'Uno', $content ), 'en_US', 'es_ES' ) ),
			)
		);

		$this->assertSame( 'hello', $this->get_rows( $post_id )['es_ES']->slug, 'The slug of the source.' );
		$this->assertSame( '', lang_get_post_translation( $post_id, 'es_ES' )['slug'], 'Not stored.' );

		update_post_meta( $post_id, lang_get_meta_key( 'post_title', 'es_ES' ), 'Hola' );
		$this->assertSame( 'hola', $this->get_rows( $post_id )['es_ES']->slug );
	}

	public function test_outdated_index_does_not_list_private_posts() {
		global $wpdb;

		$post_id = $this->create_translated_post();
		$wpdb->update( $wpdb->posts, array( 'post_status' => 'private' ), array( 'ID' => $post_id ) );
		clean_post_cache( $post_id );

		$this->assertSame( 'publish', $this->get_rows( $post_id )['es_ES']->post_status, 'The index is out of date.' );
		$this->assertSame(
			array(),
			( new WP_Query(
				array(
					'lang'        => 'es_ES',
					'post_status' => 'publish',
				)
			) )->posts
		);
	}

	public function test_missing_table_is_created_again() {
		global $wpdb;

		$post_id            = $this->create_translated_post();
		$table              = $wpdb->post_locales;
		$wpdb->post_locales = $table . '_missing';
		$suppress           = $wpdb->suppress_errors();
		$args               = array( 'lang' => 'en_US' );

		new WP_Query( $args );
		$this->assertFalse( lang_is_index_complete() );
		$this->assertSame( array(), $this->get_rows( $post_id ), 'Not indexed yet.' );

		// The new table is temporary in the tests, and MySQL cannot read it twice in the query of an incomplete index.
		lang_index_missing_posts();
		$this->assertCount( 2, $this->get_rows( $post_id ) );
		$this->assertSame( array( $post_id ), wp_list_pluck( ( new WP_Query( $args ) )->posts, 'ID' ) );

		$wpdb->suppress_errors( $suppress );
		$wpdb->post_locales = $table;
	}
}
