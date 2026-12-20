<?php
/**
 * Tests for media texts per language and duplicated attachments.
 *
 * @package Lang
 */

class Test_Lang_Media extends WP_UnitTestCase {

	/**
	 * @var int
	 */
	protected $image;

	public function set_up() {
		parent::set_up();

		update_option( 'WPLANG', '' );
		update_option( 'lang_languages', array( 'es_ES', 'fr_FR' ) );
		$this->set_permalink_structure( '/%postname%/' );

		$this->image = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		update_post_meta( $this->image, '_wp_attachment_image_alt', 'A yellow field' );
		wp_update_post(
			array(
				'ID'           => $this->image,
				'post_excerpt' => 'Canola in bloom',
				'post_title'   => 'Canola',
			)
		);
	}

	public function tear_down() {
		$this->remove_added_uploads();

		parent::tear_down();
	}

	public function test_texts_per_language_with_fallback() {
		$this->assertTrue( lang_set_attachment_texts( $this->image, 'es_ES', array( 'alt' => 'Un campo amarillo' ) ) );

		$this->assertSame( 'Un campo amarillo', lang_get_attachment_text( $this->image, 'alt', 'es_ES' ) );
		$this->assertSame( 'Canola in bloom', lang_get_attachment_text( $this->image, 'caption', 'es_ES' ), 'Falls back to the core field.' );
		$this->assertSame( 'A yellow field', lang_get_attachment_text( $this->image, 'alt', 'fr_FR' ) );
		$this->assertSame( 'A yellow field', lang_get_attachment_text( $this->image, 'alt', 'en_US' ) );

		$this->assertWPError( lang_set_attachment_texts( $this->image, 'en_US', array( 'alt' => 'x' ) ) );
		$this->assertWPError( lang_set_attachment_texts( $this->image, 'de_DE', array( 'alt' => 'x' ) ) );
	}

	public function test_sanitize_drops_unknown_and_empty() {
		$this->assertSame(
			array( 'es_ES' => array( 'alt' => 'Hola' ) ),
			lang_sanitize_attachment_texts(
				array(
					'es_ES' => array(
						'alt'     => '<b>Hola</b>',
						'caption' => '  ',
						'foo'     => 'bar',
					),
					'en_US' => array( 'alt' => 'default' ),
					'de_DE' => array( 'alt' => 'nope' ),
				)
			)
		);
	}

	public function test_front_end_uses_the_page_language() {
		lang_set_attachment_texts(
			$this->image,
			'es_ES',
			array(
				'alt'     => 'Un campo amarillo',
				'caption' => 'Colza en flor',
			)
		);
		$post = self::factory()->post->create( array( 'post_name' => 'hello' ) );
		$es   = lang_create_translation( $post, 'es_ES' );
		wp_update_post(
			array(
				'ID'          => $es,
				'post_name'   => 'hola',
				'post_status' => 'publish',
			)
		);

		$this->go_to( '/es/hola/' );
		$this->assertStringContainsString( 'alt="Un campo amarillo"', wp_get_attachment_image( $this->image ) );
		$this->assertStringContainsString( 'alt="Custom"', wp_get_attachment_image( $this->image, 'thumbnail', false, array( 'alt' => 'Custom' ) ) );
		$this->assertSame( 'Colza en flor', wp_get_attachment_caption( $this->image ) );

		$this->go_to( '/hello/' );
		$this->assertStringContainsString( 'alt="A yellow field"', wp_get_attachment_image( $this->image ) );
	}

	public function test_duplicate_for_a_language() {
		lang_set_attachment_texts( $this->image, 'es_ES', array( 'alt' => 'Un campo amarillo' ) );
		$copy = lang_duplicate_attachment( $this->image, 'es_ES' );

		$this->assertIsInt( $copy );
		$this->assertSame( 'es_ES', lang_get_attachment_language( $copy ) );
		$this->assertSame( get_attached_file( $this->image ), get_attached_file( $copy ) );
		$this->assertSame( 'Un campo amarillo', get_post_meta( $copy, '_wp_attachment_image_alt', true ) );
		$this->assertSame( $copy, lang_get_attachment_duplicate( $this->image, 'es_ES' ) );
		$this->assertSame( 'lang_translation_exists', lang_duplicate_attachment( $this->image, 'es_ES' )->get_error_code() );
		$this->assertWPError( lang_duplicate_attachment( $copy, 'fr_FR' ), 'A copy cannot be duplicated.' );
	}

	public function test_deleting_a_copy_keeps_the_shared_files() {
		$copy  = lang_duplicate_attachment( $this->image, 'es_ES' );
		$file  = get_attached_file( $this->image );
		$meta  = wp_get_attachment_metadata( $this->image );
		$thumb = path_join( dirname( $file ), $meta['sizes']['thumbnail']['file'] );

		wp_delete_attachment( $copy, true );

		$this->assertFileExists( $file );
		$this->assertFileExists( $thumb );

		wp_delete_attachment( $this->image, true );
		$this->assertFileDoesNotExist( $file, 'The last attachment deletes the file.' );
	}

	public function test_translation_gets_localized_media() {
		lang_set_attachment_texts( $this->image, 'es_ES', array( 'alt' => 'Un campo amarillo' ) );
		$copy = lang_duplicate_attachment( $this->image, 'es_ES' );
		$post = self::factory()->post->create(
			array(
				'post_content' => '<!-- wp:image {"id":' . $this->image . '} --><figure class="wp-block-image"><img src="x.jpg" alt="A yellow field" class="wp-image-' . $this->image . '"/></figure><!-- /wp:image -->',
			)
		);
		set_post_thumbnail( $post, $this->image );

		$es = lang_create_translation( $post, 'es_ES' );
		$fr = lang_create_translation( $post, 'fr_FR' );

		$this->assertStringContainsString( 'alt="Un campo amarillo"', get_post_field( 'post_content', $es ) );
		$this->assertSame( $copy, (int) get_post_thumbnail_id( $es ) );
		$this->assertStringContainsString( 'alt="A yellow field"', get_post_field( 'post_content', $fr ) );
		$this->assertSame( $this->image, (int) get_post_thumbnail_id( $fr ) );
	}

	public function test_edit_fields_save() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$fields = lang_attachment_fields_to_edit( array(), get_post( $this->image ) );

		$this->assertArrayHasKey( 'lang_alt_es_ES', $fields );
		$this->assertArrayHasKey( 'lang_duplicate_fr_FR', $fields );
		$this->assertArrayNotHasKey( 'lang_alt_en_US', $fields );

		lang_attachment_fields_to_save(
			array( 'ID' => $this->image ),
			array(
				'lang_alt_es_ES'     => 'Un campo',
				'lang_caption_fr_FR' => 'Colza',
			)
		);

		$this->assertSame( 'Un campo', lang_get_attachment_text( $this->image, 'alt', 'es_ES' ) );
		$this->assertSame( 'Colza', lang_get_attachment_text( $this->image, 'caption', 'fr_FR' ) );
	}
}
