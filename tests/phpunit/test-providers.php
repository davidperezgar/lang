<?php
/**
 * Tests for the translation providers and the classic editor.
 *
 * @package Lang
 */

class Test_Lang_Providers extends Lang_TestCase {

	public function set_up() {
		parent::set_up();
		$this->set_permalink_structure( '/%postname%/' );
	}

	public function tear_down() {
		unset( $_GET['lang'] );
		$_POST = array();
		lang_unregister_provider( 'memory' );
		parent::tear_down();
	}

	private function get_content_in_loop( $post_id ) {
		$this->go_to( lang_get_post_permalink( $post_id, 'es_ES' ) );
		$this->assertTrue( have_posts() );
		the_post();

		return get_the_content();
	}

	public function test_content_without_blocks_is_translated_in_meta() {
		$post_id = $this->create_translated_post(
			array(
				'post_content' => 'Text',
				'post_excerpt' => '',
			),
			array( 'content' => "Texto \\ uno\n<!--nextpage-->\nTexto dos" )
		);

		$this->assertSame( 'meta', lang_get_provider( get_post( $post_id ) )->get_name() );
		$this->assertSame( 'Text', get_post( $post_id )->post_content );
		$this->assertStringContainsString( 'Texto dos', lang_get_post_content( $post_id, 'es_ES' ) );
		$this->assertSame( 'Text', lang_get_post_content( $post_id, 'ca' ) );
		$this->assertSame( 'Texto \\ uno', $this->get_content_in_loop( $post_id ) );
		$this->assertSame( 2, $GLOBALS['numpages'] );
		$this->assertStringContainsString( 'Texto', get_the_excerpt() );

		lang_delete_translation( $post_id, 'es_ES' );
		$this->assertSame( 'Text', lang_get_post_content( $post_id, 'es_ES' ) );
		$this->assertSame( array( 'en_US' ), array_keys( $this->get_rows( $post_id ) ) );
	}

	public function test_same_content_as_the_source_is_not_stored() {
		$post_id = $this->create_translated_post( array( 'post_content' => 'Text' ) );

		$this->assertFalse( metadata_exists( 'post', $post_id, '_lang_es_ES_post_content' ) );
	}

	public function test_translations_survive_the_conversion_to_blocks() {
		$post_id = $this->create_translated_post( array( 'post_content' => 'Text' ), array( 'content' => 'Texto' ) );

		wp_update_post(
			array(
				'ID'           => $post_id,
				'post_content' => "<!-- wp:paragraph -->\n<p>Text</p>\n<!-- /wp:paragraph -->",
			)
		);

		$this->assertSame( 'Texto', lang_get_post_content( $post_id, 'es_ES' ) );
	}

	public function test_post_in_language() {
		$post_id = $this->create_translated_post();

		$this->assertSame( 'source', lang_get_post_in_language( $post_id, 'en_US' )['state'] );
		$this->assertSame( 'translated', lang_get_post_in_language( $post_id, 'es_ES' )['state'] );
		$this->assertStringContainsString( '/hola/', lang_get_post_in_language( $post_id, 'es_ES' )['url'] );

		$fallback = lang_get_post_in_language( $post_id, 'ca' );

		$this->assertSame( array( 'fallback', 'en_US', home_url( '/hello/' ) ), array( $fallback['state'], $fallback['language'], $fallback['url'] ) );
	}

	public function test_registered_provider() {
		$provider = new class() extends Lang_Provider {
			/** @var array Translations by post and locale. */
			public $data = array();

			public function get_name() {
				return 'memory';
			}

			public function handles( WP_Post $post ) {
				return 'Memory' === $post->post_title;
			}

			public function get_translations( WP_Post $post ) {
				return isset( $this->data[ $post->ID ] ) ? $this->data[ $post->ID ] : array();
			}

			public function get_content( WP_Post $post, $locale ) {
				return isset( $this->data[ $post->ID ][ $locale ]['content'] ) ? $this->data[ $post->ID ][ $locale ]['content'] : $post->post_content;
			}

			public function update( WP_Post $post, $locale, array $data ) {
				$old                                = isset( $this->data[ $post->ID ][ $locale ] ) ? $this->data[ $post->ID ][ $locale ] : array();
				$this->data[ $post->ID ][ $locale ] = array_merge( $old, $data );
				lang_index_post( $post );

				return true;
			}

			public function delete( WP_Post $post, $locale ) {
				unset( $this->data[ $post->ID ][ $locale ] );
				lang_index_post( $post );

				return true;
			}

			public function supports( $feature ) {
				return false;
			}
		};

		$this->assertTrue( lang_register_provider( $provider ) );

		$post_id = $this->create_translated_post( array( 'post_title' => 'Memory' ), array( 'content' => 'Texto' ) );

		$this->assertSame( '', get_post_meta( $post_id, '_lang_es_ES_post_title', true ) );
		$this->assertSame( 'hola', $this->get_rows( $post_id )['es_ES']->slug );
		$this->assertSame( 'Texto', $this->get_content_in_loop( $post_id ) );
		$this->assertSame( 'Hola', get_the_title() );
		$this->assertSame( 'lang_not_supported', lang_set_translation_status( $post_id, 'es_ES', 'draft' )->get_error_code() );
		$this->assertSame( 'lang_not_supported', lang_set_post_language( $post_id, 'ca' )->get_error_code() );

		lang_delete_translation( $post_id, 'es_ES' );
		$this->assertArrayNotHasKey( 'es_ES', $this->get_rows( $post_id ) );
	}

	public function test_classic_editor_saves_translations() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$post_id = self::factory()->post->create( array( 'post_content' => 'Text' ) );
		$_POST   = array(
			'lang_translations_nonce' => wp_create_nonce( 'lang_save_translations_' . $post_id ),
			'lang_source'             => 'en_US',
			'lang_translations'       => wp_slash(
				array(
					'es_ES' => array(
						'title'   => 'L\'"hola"',
						'content' => 'Texto',
						'status'  => 'draft',
					),
					'ca'    => array(
						'title'   => '',
						'content' => '',
						'status'  => 'draft',
					),
				)
			),
		);

		wp_update_post( array( 'ID' => $post_id ) );

		$this->assertSame( 'L\'"hola"', lang_get_post_translation( $post_id, 'es_ES' )['title'] );
		$this->assertSame( 'draft', lang_get_translation_status( $post_id, 'es_ES' ) );
		$this->assertNull( lang_get_post_translation( $post_id, 'ca' ) );

		$_POST['lang_translations']['es_ES'] = array(
			'title'   => '',
			'content' => '',
		);

		wp_update_post( array( 'ID' => $post_id ) );
		$this->assertNull( lang_get_post_translation( $post_id, 'es_ES' ) );

		ob_start();
		lang_render_translations_meta_box( get_post( $post_id ) );
		$this->assertStringContainsString( 'lang_translations[es_ES][title]', ob_get_clean() );
	}
}
