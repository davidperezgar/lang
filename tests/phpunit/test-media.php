<?php
/**
 * Tests for the texts of attachments.
 *
 * @package Lang
 */

class Test_Lang_Media extends Lang_TestCase {

	/**
	 * @var int
	 */
	protected $image;

	public function set_up() {
		parent::set_up();

		$this->image = self::factory()->attachment->create_object(
			array(
				'file'           => 'canola.jpg',
				'post_mime_type' => 'image/jpeg',
				'post_title'     => 'Canola',
				'post_excerpt'   => 'Canola in bloom',
			)
		);
		update_post_meta( $this->image, '_wp_attachment_image_alt', 'A yellow field' );
		lang_update_attachment_translation(
			$this->image,
			'es_ES',
			array(
				'alt'     => 'Un campo "amarillo"',
				'caption' => 'Colza en <em>flor</em>',
			)
		);
	}

	public function test_texts() {
		$this->assertSame(
			array(
				'alt'     => 'Un campo "amarillo"',
				'caption' => 'Colza en <em>flor</em>',
				'title'   => '',
			),
			lang_get_attachment_translation( $this->image, 'es_ES' )
		);
		$this->assertSame( 'A yellow field', lang_get_attachment_translation( $this->image, 'en_US' )['alt'] );
		$this->assertNull( lang_get_attachment_translation( $this->image, 'ca' ) );
		$this->assertWPError( lang_update_attachment_translation( $this->image, 'en_US', array( 'alt' => 'x' ) ) );
		$this->assertWPError( lang_update_attachment_translation( $this->image, 'de_DE', array( 'alt' => 'x' ) ) );
	}

	public function test_display() {
		$content = sprintf( '<img src="canola.jpg" alt="A yellow field" class="wp-image-%1$d"/><img src="canola.jpg" alt="Mine" class="wp-image-%1$d"/>', $this->image );

		$this->assertStringContainsString( 'alt="A yellow field"', wp_get_attachment_image( $this->image ) );

		lang_switch_language( 'es_ES' );
		$image   = wp_get_attachment_image( $this->image );
		$custom  = wp_get_attachment_image( $this->image, 'full', false, array( 'alt' => 'Custom' ) );
		$content = wp_filter_content_tags( $content );
		$caption = wp_get_attachment_caption( $this->image );
		$title   = get_the_title( $this->image );
		lang_restore_language();

		$this->assertStringContainsString( 'alt="Un campo &quot;amarillo&quot;"', $image );
		$this->assertStringContainsString( 'alt="Custom"', $custom );
		$this->assertStringContainsString( 'alt="Un campo &quot;amarillo&quot;"', $content );
		$this->assertStringContainsString( 'alt="Mine"', $content, 'Not the one of the attachment.' );
		$this->assertSame( 'Colza en <em>flor</em>', $caption );
		$this->assertSame( 'Canola', $title, 'Without a translation.' );
	}

	public function test_edit_fields() {
		$fields = lang_attachment_fields_to_edit( array(), get_post( $this->image ) );

		$this->assertSame( 'Un campo "amarillo"', $fields['lang_alt_es_ES']['value'] );
		$this->assertArrayNotHasKey( 'lang_alt_en_US', $fields );

		lang_attachment_fields_to_save(
			array( 'ID' => $this->image ),
			array(
				'lang_alt_es_ES' => '',
				'lang_title_ca'  => 'Colza d\\\'or',
			)
		);
		$this->assertSame( '', lang_get_attachment_translation( $this->image, 'es_ES' )['alt'] );
		$this->assertSame( "Colza d'or", lang_get_attachment_translation( $this->image, 'ca' )['title'] );
	}

	public function test_rest() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$request = new WP_REST_Request( 'POST', '/wp/v2/media/' . $this->image );
		$request->set_body_params(
			array(
				'translations' => array(
					'es_ES' => null,
					'ca'    => array( 'alt' => 'Un camp groc' ),
				),
			)
		);
		$data = (array) rest_do_request( $request )->get_data()['translations'];

		$this->assertSame( array( 'en_US', 'ca' ), array_keys( $data ) );
		$this->assertSame( 'Un camp groc', $data['ca']['alt'] );
	}
}
