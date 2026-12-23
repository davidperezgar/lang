<?php
/**
 * Tests for the REST API and the abilities.
 *
 * @package Lang
 */

class Test_Lang_REST_API extends Lang_TestCase {

	const CONTENT = "<!-- wp:paragraph -->\n<p>Hello</p>\n<!-- /wp:paragraph -->";

	public function set_up() {
		parent::set_up();

		global $wp_rest_server;
		$wp_rest_server = new Spy_REST_Server();
		do_action( 'rest_api_init', $wp_rest_server );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
	}

	public function tear_down() {
		global $wp_rest_server;
		$wp_rest_server = null;

		parent::tear_down();
	}

	private function request( $method, $path, $params = array() ) {
		$request = new WP_REST_Request( $method, $path );

		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}

		return rest_do_request( $request );
	}

	public function test_editor_saves_translated_fields_as_meta() {
		$post_id  = self::factory()->post->create( array( 'post_title' => 'Hello' ) );
		$response = $this->request( 'POST', "/wp/v2/posts/$post_id", array( 'meta' => array( '_lang_es_ES_post_title' => 'Hola' ) ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'hola', $response->get_data()['meta']['_lang_es_ES_post_name'], 'The new slug is in the response.' );
		$this->assertSame( array( 'en_US', 'es_ES' ), array_keys( (array) $response->get_data()['translations'] ) );
		$this->assertSame( 'Hello', $response->get_data()['title']['raw'] );
	}

	public function test_source_language_is_checked() {
		$post_id = $this->create_translated_post();

		$this->assertSame( 400, $this->request( 'POST', "/wp/v2/posts/$post_id", array( 'meta' => array( '_lang_language' => 'fr_FR' ) ) )->get_status() );
		$this->assertSame( 409, $this->request( 'POST', "/wp/v2/posts/$post_id", array( 'meta' => array( '_lang_language' => 'es_ES' ) ) )->get_status() );
		$this->assertSame( 200, $this->request( 'POST', "/wp/v2/posts/$post_id", array( 'language' => 'ca' ) )->get_status() );
		$this->assertSame( 'ca', lang_get_post_language( $post_id ) );
	}

	public function test_translation_route() {
		$post_id = self::factory()->post->create( array( 'post_content' => self::CONTENT ) );
		$route   = "/lang/v1/posts/$post_id/translations/es_ES";

		$this->assertSame( 404, $this->request( 'GET', $route )->get_status() );

		$response = $this->request(
			'POST',
			$route,
			array(
				'title'   => 'Hola',
				'content' => str_replace( 'Hello', 'Hola', self::CONTENT ),
			)
		);
		$this->assertSame( 201, $response->get_status() );
		$this->assertStringContainsString( 'Hola', $response->get_data()['content'] );
		$this->assertStringNotContainsString( 'lang/variant', $response->get_data()['content'] );

		$this->assertSame( 409, $this->request( 'POST', $route )->get_status() );
		$this->assertSame( 'Buenas', $this->request( 'PATCH', $route, array( 'title' => 'Buenas' ) )->get_data()['title'] );
		$this->assertSame( 400, $this->request( 'PATCH', $route, array( 'content' => '' ) )->get_status() );
		$this->assertSame( 200, $this->request( 'DELETE', $route )->get_status() );
		$this->assertSame( 404, $this->request( 'GET', $route )->get_status() );
		$this->assertSame( 400, $this->request( 'GET', "/lang/v1/posts/$post_id/translations/fr_FR" )->get_status() );
	}

	public function test_translation_route_needs_permission() {
		$post_id = $this->create_translated_post();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );

		foreach ( array( 'GET', 'POST', 'PATCH', 'DELETE' ) as $method ) {
			$this->assertSame( 403, $this->request( $method, "/lang/v1/posts/$post_id/translations/es_ES" )->get_status() );
		}

		$this->assertSame( 403, $this->request( 'POST', "/wp/v2/posts/$post_id", array( 'meta' => array( '_lang_es_ES_post_title' => 'x' ) ) )->get_status() );
	}

	public function test_translations_of_protected_posts_are_hidden() {
		$post_id = $this->create_translated_post( array( 'post_password' => 'secret' ), array( 'excerpt' => 'Resumen' ) );
		wp_set_current_user( 0 );

		$data = $this->request( 'GET', "/wp/v2/posts/$post_id" )->get_data();

		$this->assertSame( array(), (array) $data['translations'] );
		$this->assertStringNotContainsString( 'Resumen', wp_json_encode( $data ) );
	}

	public function test_collection_by_language() {
		$both = $this->create_translated_post();
		self::factory()->post->create();

		$this->assertSame( array( $both ), wp_list_pluck( $this->request( 'GET', '/wp/v2/posts', array( 'language' => array( 'es_ES' ) ) )->get_data(), 'id' ) );
		$this->assertCount( 2, $this->request( 'GET', '/wp/v2/posts' )->get_data() );
	}

	public function test_abilities() {
		$post_id = self::factory()->post->create( array( 'post_content' => self::CONTENT ) );

		$source = wp_get_ability( 'lang/get-translation' )->execute(
			array(
				'id'     => $post_id,
				'locale' => 'en_US',
			)
		);
		$saved  = wp_get_ability( 'lang/save-translation' )->execute(
			array(
				'id'      => $post_id,
				'locale'  => 'es_ES',
				'title'   => 'Hola',
				'content' => str_replace( 'Hello', 'Hola', $source['content'] ),
			)
		);

		$this->assertSame( 'Hola', $saved['title'] );
		$this->assertStringContainsString( '<p>Hola</p>', $saved['content'] );
		$this->assertSame(
			array(
				'source'  => 'en_US',
				'locales' => array( 'en_US', 'es_ES' ),
			),
			wp_get_ability( 'lang/get-translations' )->execute( array( 'id' => $post_id ) )
		);
		$this->assertSame( array( 'en_US', 'es_ES', 'ca' ), wp_get_ability( 'lang/get-languages' )->execute() );

		wp_set_current_user( 0 );
		$this->setExpectedIncorrectUsage( 'WP_Ability::execute' );
		$this->assertWPError(
			wp_get_ability( 'lang/get-translation' )->execute(
				array(
					'id'     => $post_id,
					'locale' => 'en_US',
				)
			)
		);
	}
}
