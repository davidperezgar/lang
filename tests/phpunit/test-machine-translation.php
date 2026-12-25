<?php
/**
 * Tests for machine translation.
 *
 * @package Lang
 */

class Test_Lang_Machine_Translation extends Lang_TestCase {

	/**
	 * Adds a translator.
	 *
	 * @param callable $callback Callback of the translator.
	 */
	private function add_translator( $callback ) {
		add_filter(
			'lang_translator',
			static function () use ( $callback ) {
				return array(
					'name'     => 'Test',
					'callback' => $callback,
				);
			}
		);
	}

	public function test_no_translator() {
		$this->assertNull( lang_get_translator() );
		$this->assertNull( lang_get_editor_settings()['translator'] );
		$this->assertWPError( lang_translate_texts( array( 'Hello' ), 'es_ES', self::factory()->post->create() ) );
	}

	public function test_translator() {
		$this->add_translator(
			static function ( $texts, $locale, $source ) {
				return array_map(
					static function ( $text ) use ( $locale, $source ) {
						return "$source-$locale <strong>$text</strong><script></script>";
					},
					$texts
				);
			}
		);

		$this->assertSame(
			array(
				'name'   => 'Test',
				'origin' => 'service',
				'batch'  => 20,
			),
			lang_get_editor_settings()['translator']
		);
		$this->assertSame(
			array( 'en_US-es_ES <strong>A</strong>', 'en_US-es_ES <strong>B</strong>' ),
			lang_translate_texts( array( 'A', 'B' ), 'es_ES', self::factory()->post->create() )
		);
	}

	public function test_incomplete_answers_are_errors() {
		$post_id = self::factory()->post->create();
		$answer  = array( 'A' );

		$this->add_translator(
			static function () use ( &$answer ) {
				return $answer;
			}
		);

		$this->assertWPError( lang_translate_texts( array( 'A', 'B' ), 'es_ES', $post_id ) );

		$answer = array( 'A', null );

		$this->assertWPError( lang_translate_texts( array( 'A', 'B' ), 'es_ES', $post_id ) );
	}

	public function test_route_needs_permission() {
		$this->add_translator(
			static function ( $texts ) {
				return $texts;
			}
		);

		$request = new WP_REST_Request( 'POST', '/lang/v1/posts/' . self::factory()->post->create() . '/translate' );
		$request->set_param( 'locale', 'es_ES' );
		$request->set_param( 'texts', array( 'Hello' ) );

		$this->assertSame( 401, rest_do_request( $request )->get_status() );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$this->assertSame( array( 'Hello' ), rest_do_request( $request )->get_data() );

		$request->set_param( 'locale', 'de_DE' );

		$this->assertSame( 400, rest_do_request( $request )->get_status() );
	}

	public function test_languages_of_the_ai_plugin() {
		$this->assertSame(
			array( 'es-es', 'en-us', 'ca' ),
			array_keys( apply_filters( 'wpai_content_translation_languages', array( 'es-es' => 'Spanish' ) ) )
		);
	}
}
