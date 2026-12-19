<?php
/**
 * Tests for site languages and the translations API.
 *
 * @package Lang
 */

class Test_Lang_Translations extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();

		update_option( 'WPLANG', '' );
		update_option( 'lang_languages', array( 'es_ES', 'ca' ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
	}

	public function test_languages_start_with_default_and_drop_invalid_values() {
		update_option( 'lang_languages', array( 'ca', 'en_US', 'not a locale', 'ca', 'de_DE_formal' ) );

		$this->assertSame( array( 'en_US', 'ca', 'de_DE_formal' ), lang_get_languages() );
	}

	public function test_default_language_follows_site_language() {
		update_option( 'WPLANG', 'es_ES' );

		$this->assertSame( 'es_ES', lang_get_default_language() );
		$this->assertSame( 'es_ES', lang_get_languages()[0] );
	}

	public function test_new_post_stores_default_language() {
		$post_id = self::factory()->post->create();

		$this->assertSame( 'en_US', lang_get_post_language( $post_id ) );
		$this->assertTrue( lang_post_has_explicit_language( $post_id ) );
		$this->assertSame( 'en_US', get_post( $post_id )->post_locale );
		$this->assertSame( array( 'en_US' => $post_id ), lang_get_post_translations( $post_id ) );
	}

	public function test_post_without_stored_language_is_in_default_language() {
		global $wpdb;

		$post_id = self::factory()->post->create();
		$wpdb->update( $wpdb->posts, array( 'post_locale' => '' ), array( 'ID' => $post_id ) );
		clean_post_cache( $post_id );

		$this->assertSame( 'en_US', lang_get_post_language( $post_id ) );
		$this->assertFalse( lang_post_has_explicit_language( $post_id ) );
	}

	public function test_set_post_language() {
		$post_id = self::factory()->post->create();

		$this->assertTrue( lang_set_post_language( $post_id, 'ca' ) );
		$this->assertSame( 'ca', lang_get_post_language( $post_id ) );
		$this->assertTrue( lang_post_has_explicit_language( $post_id ) );
	}

	public function test_set_post_language_rejects_language_not_on_site() {
		$post_id = self::factory()->post->create();
		$result  = lang_set_post_language( $post_id, 'fr_FR' );

		$this->assertWPError( $result );
		$this->assertSame( 'lang_invalid_language', $result->get_error_code() );
	}

	public function test_attachments_are_not_translatable() {
		$attachment_id = self::factory()->attachment->create();
		$result        = lang_set_post_language( $attachment_id, 'ca' );

		$this->assertWPError( $result );
		$this->assertSame( 'lang_not_translatable', $result->get_error_code() );
	}

	public function test_create_translation_copies_source_as_linked_draft() {
		$content   = '<!-- wp:paragraph {"metadata":{"name":"Intro \\"quoted\\""}} --><p>Hello</p><!-- /wp:paragraph -->';
		$source_id = self::factory()->post->create(
			array(
				'post_title'   => 'Hello',
				'post_content' => wp_slash( $content ),
				'post_excerpt' => 'Short',
				'post_status'  => 'publish',
			)
		);

		$translation_id = lang_create_translation( $source_id, 'es_ES' );

		$this->assertIsInt( $translation_id );

		$translation = get_post( $translation_id );

		$this->assertSame( 'draft', $translation->post_status );
		$this->assertSame( 'Hello', $translation->post_title );
		$this->assertSame( $content, $translation->post_content );
		$this->assertSame( 'Short', $translation->post_excerpt );
		$this->assertSame( get_current_user_id(), (int) $translation->post_author );
		$this->assertSame( 'es_ES', lang_get_post_language( $translation_id ) );
		$this->assertSame(
			array(
				'en_US' => $source_id,
				'es_ES' => $translation_id,
			),
			lang_get_post_translations( $source_id )
		);
		$this->assertSame( lang_get_post_translations( $source_id ), lang_get_post_translations( $translation_id ) );
	}

	public function test_create_translation_copies_featured_image_and_template() {
		$source_id     = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$attachment_id = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		set_post_thumbnail( $source_id, $attachment_id );
		update_post_meta( $source_id, '_wp_page_template', 'page-wide' );

		$translation_id = lang_create_translation( $source_id, 'ca' );

		$this->assertSame( $attachment_id, get_post_thumbnail_id( $translation_id ) );
		$this->assertSame( 'page-wide', get_page_template_slug( $translation_id ) );
	}

	public function test_create_translation_uses_translated_parent() {
		$parent_id    = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$child_id     = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_parent' => $parent_id,
			)
		);
		$parent_es_id = lang_create_translation( $parent_id, 'es_ES' );

		$this->assertSame( $parent_es_id, get_post( lang_create_translation( $child_id, 'es_ES' ) )->post_parent );
		$this->assertSame( 0, get_post( lang_create_translation( $child_id, 'ca' ) )->post_parent, 'No parent when the parent has no translation in that language.' );
	}

	public function test_create_translation_rejects_existing_language() {
		$source_id = self::factory()->post->create();
		$first     = lang_create_translation( $source_id, 'ca' );
		$result    = lang_create_translation( $source_id, 'ca' );

		$this->assertWPError( $result );
		$this->assertSame( 'lang_translation_exists', $result->get_error_code() );
		$this->assertSame( $first, $result->get_error_data()['post_id'] );

		$this->assertWPError( lang_create_translation( $source_id, 'en_US' ), 'The source language is taken by the source.' );
	}

	public function test_translation_postarr_filter_changes_the_copy() {
		$source_id = self::factory()->post->create( array( 'post_title' => 'Hello' ) );

		add_filter(
			'lang_translation_postarr',
			static function ( $postarr, $source, $locale ) {
				$postarr['post_title'] = 'ca' === $locale ? 'Hola' : $postarr['post_title'];
				return $postarr;
			},
			10,
			3
		);

		$this->assertSame( 'Hola', get_the_title( lang_create_translation( $source_id, 'ca' ) ) );
	}

	public function test_set_post_language_rejects_language_taken_in_group() {
		$source_id      = self::factory()->post->create();
		$translation_id = lang_create_translation( $source_id, 'ca' );
		$result         = lang_set_post_language( $translation_id, 'en_US' );

		$this->assertWPError( $result );
		$this->assertSame( 'lang_translation_exists', $result->get_error_code() );
		$this->assertSame( 'ca', lang_get_post_language( $translation_id ) );
	}

	public function test_set_post_translations_links_and_unlinks() {
		$en = self::factory()->post->create();
		$es = self::factory()->post->create();
		$ca = self::factory()->post->create();

		$this->assertTrue(
			lang_set_post_translations(
				array(
					'en_US' => $en,
					'es_ES' => $es,
					'ca'    => $ca,
				)
			)
		);
		$this->assertSame( array( 'en_US', 'es_ES', 'ca' ), array_keys( lang_get_post_translations( $ca ) ) );

		$group = lang_get_post_translation_group( $en );

		$this->assertTrue(
			lang_set_post_translations(
				array(
					'en_US' => $en,
					'es_ES' => $es,
				)
			)
		);
		$this->assertSame( $group, lang_get_post_translation_group( $en ), 'The existing group is reused.' );
		$this->assertSame( array( 'ca' => $ca ), lang_get_post_translations( $ca ) );
		$this->assertSame( 0, lang_get_post_translation_group( $ca ) );
	}

	public function test_set_post_translations_moves_post_from_another_group() {
		$a_en = self::factory()->post->create();
		$a_es = self::factory()->post->create();
		$b_en = self::factory()->post->create();

		lang_set_post_translations(
			array(
				'en_US' => $a_en,
				'es_ES' => $a_es,
			)
		);
		$old_group = lang_get_post_translation_group( $a_es );

		lang_set_post_translations(
			array(
				'en_US' => $b_en,
				'es_ES' => $a_es,
			)
		);

		$this->assertSame( array( 'en_US' => $a_en ), lang_get_post_translations( $a_en ) );
		$this->assertSame( 0, lang_get_post_translation_group( $a_en ) );
		$this->assertSame( $old_group, lang_get_post_translation_group( $b_en ), 'The existing group is reused.' );
	}

	public function test_group_left_with_one_post_is_deleted() {
		$en = self::factory()->post->create();
		$es = self::factory()->post->create();

		lang_set_post_translations(
			array(
				'en_US' => $en,
				'es_ES' => $es,
			)
		);
		$group = lang_get_post_translation_group( $en );

		wp_delete_post( $es, true );

		$this->assertNull( get_term( $group, 'wp_translation_group' ) );
		$this->assertSame( 0, lang_get_post_translation_group( $en ) );
	}

	public function test_set_post_translations_validates_input() {
		$post = self::factory()->post->create();
		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );

		$this->assertSame( 'lang_empty_translations', lang_set_post_translations( array() )->get_error_code() );
		$this->assertSame(
			'lang_duplicate_post',
			lang_set_post_translations(
				array(
					'en_US' => $post,
					'ca'    => $post,
				)
			)->get_error_code()
		);
		$this->assertSame(
			'lang_post_type_mismatch',
			lang_set_post_translations(
				array(
					'en_US' => $post,
					'ca'    => $page,
				)
			)->get_error_code()
		);
		$this->assertSame(
			'lang_invalid_post',
			lang_set_post_translations(
				array(
					'en_US' => $post,
					'ca'    => PHP_INT_MAX,
				)
			)->get_error_code()
		);
	}

	public function test_trashed_and_deleted_translations_drop_out() {
		$source_id = self::factory()->post->create();
		$es        = lang_create_translation( $source_id, 'es_ES' );
		$ca        = lang_create_translation( $source_id, 'ca' );

		wp_trash_post( $es );
		$this->assertSame( array( 'en_US', 'ca' ), array_keys( lang_get_post_translations( $source_id ) ) );

		wp_untrash_post( $es );
		$this->assertArrayHasKey( 'es_ES', lang_get_post_translations( $source_id ) );

		wp_delete_post( $ca, true );
		$this->assertSame( array( 'en_US', 'es_ES' ), array_keys( lang_get_post_translations( $source_id ) ) );
	}

	public function test_unlink_post_translation_keeps_language() {
		$source_id      = self::factory()->post->create();
		$translation_id = lang_create_translation( $source_id, 'ca' );

		$this->assertTrue( lang_unlink_post_translation( $translation_id ) );
		$this->assertSame( 'ca', lang_get_post_language( $translation_id ) );
		$this->assertSame( array( 'en_US' => $source_id ), lang_get_post_translations( $source_id ) );
	}
}
