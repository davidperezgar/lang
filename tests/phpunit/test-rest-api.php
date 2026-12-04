<?php
/**
 * Tests for the REST API fields and routes.
 *
 * @package Lang
 */

class Test_Lang_REST_API extends WP_Test_REST_TestCase {

	/**
	 * @var int
	 */
	protected static $editor;

	/**
	 * @var int
	 */
	protected static $subscriber;

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::$editor     = $factory->user->create( array( 'role' => 'editor' ) );
		self::$subscriber = $factory->user->create( array( 'role' => 'subscriber' ) );
	}

	public function set_up() {
		parent::set_up();

		update_option( 'WPLANG', '' );
		update_option( 'lang_languages', array( 'es_ES', 'ca' ) );

		// Routes and field schemas read the site languages when they are registered.
		global $wp_rest_server;
		$wp_rest_server = null;
	}

	public function test_post_response_includes_language_and_translations() {
		wp_set_current_user( self::$editor );
		$source_id      = self::factory()->post->create();
		$translation_id = lang_create_translation( $source_id, 'ca' );

		$data = rest_do_request( '/wp/v2/posts/' . $source_id )->get_data();

		$this->assertSame( 'en_US', $data['language'] );
		$this->assertEquals(
			(object) array(
				'en_US' => $source_id,
				'ca'    => $translation_id,
			),
			$data['translations']
		);
	}

	public function test_update_language_field() {
		wp_set_current_user( self::$editor );
		$post_id = self::factory()->post->create();

		$request = new WP_REST_Request( 'POST', '/wp/v2/posts/' . $post_id );
		$request->set_body_params( array( 'language' => 'es_ES' ) );
		$response = rest_do_request( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'es_ES', lang_get_post_language( $post_id ) );
	}

	public function test_update_language_field_rejects_unknown_language() {
		wp_set_current_user( self::$editor );
		$post_id = self::factory()->post->create();

		$request = new WP_REST_Request( 'POST', '/wp/v2/posts/' . $post_id );
		$request->set_body_params( array( 'language' => 'fr_FR' ) );

		$this->assertErrorResponse( 'rest_invalid_param', rest_do_request( $request ), 400 );
	}

	public function test_update_translations_field() {
		wp_set_current_user( self::$editor );
		$en = self::factory()->post->create();
		$ca = self::factory()->post->create();

		$request = new WP_REST_Request( 'POST', '/wp/v2/posts/' . $en );
		$request->set_body_params(
			array(
				'translations' => array(
					'en_US' => $en,
					'ca'    => $ca,
				),
			)
		);
		$response = rest_do_request( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame(
			array(
				'en_US' => $en,
				'ca'    => $ca,
			),
			lang_get_post_translations( $ca )
		);
	}

	public function test_update_translations_field_must_include_the_post() {
		wp_set_current_user( self::$editor );
		$en = self::factory()->post->create();
		$ca = self::factory()->post->create();

		$request = new WP_REST_Request( 'POST', '/wp/v2/posts/' . $en );
		$request->set_body_params( array( 'translations' => array( 'ca' => $ca ) ) );

		$this->assertErrorResponse( 'lang_missing_post', rest_do_request( $request ), 400 );
	}

	public function test_update_translations_field_checks_every_post() {
		$author = self::factory()->user->create( array( 'role' => 'author' ) );
		wp_set_current_user( $author );
		$own   = self::factory()->post->create( array( 'post_author' => $author ) );
		$other = self::factory()->post->create( array( 'post_author' => self::$editor ) );

		$request = new WP_REST_Request( 'POST', '/wp/v2/posts/' . $own );
		$request->set_body_params(
			array(
				'translations' => array(
					'en_US' => $own,
					'ca'    => $other,
				),
			)
		);

		$this->assertErrorResponse( 'rest_cannot_edit', rest_do_request( $request ), 403 );
		$this->assertSame( 0, lang_get_post_translation_group( $other ) );
	}

	public function test_create_translation_route() {
		wp_set_current_user( self::$editor );
		$source_id = self::factory()->post->create();

		$request = new WP_REST_Request( 'POST', '/lang/v1/translations' );
		$request->set_body_params(
			array(
				'post'   => $source_id,
				'locale' => 'es_ES',
			)
		);
		$response = rest_do_request( $request );
		$data     = $response->get_data();

		$this->assertSame( 201, $response->get_status() );
		$this->assertSame( 'es_ES', $data['locale'] );
		$this->assertSame( 'draft', $data['status'] );
		$this->assertSame( $data['id'], lang_get_post_translation( $source_id, 'es_ES' ) );
	}

	public function test_create_translation_route_conflict() {
		wp_set_current_user( self::$editor );
		$source_id = self::factory()->post->create();
		lang_create_translation( $source_id, 'ca' );

		$request = new WP_REST_Request( 'POST', '/lang/v1/translations' );
		$request->set_body_params(
			array(
				'post'   => $source_id,
				'locale' => 'ca',
			)
		);

		$this->assertErrorResponse( 'lang_translation_exists', rest_do_request( $request ), 409 );
	}

	public function test_create_translation_route_requires_permission() {
		$source_id = self::factory()->post->create();
		$request   = new WP_REST_Request( 'POST', '/lang/v1/translations' );
		$request->set_body_params(
			array(
				'post'   => $source_id,
				'locale' => 'ca',
			)
		);

		$this->assertErrorResponse( 'rest_cannot_create', rest_do_request( $request ), 401 );

		wp_set_current_user( self::$subscriber );
		$this->assertErrorResponse( 'rest_cannot_create', rest_do_request( $request ), 403 );
	}

	public function test_abilities_are_registered() {
		if ( ! function_exists( 'wp_get_ability' ) ) {
			$this->markTestSkipped( 'The Abilities API is not available.' );
		}

		wp_set_current_user( self::$editor );
		$source_id = self::factory()->post->create();

		$result = wp_get_ability( 'lang/create-translation' )->execute(
			array(
				'post'   => $source_id,
				'locale' => 'ca',
			)
		);

		$this->assertIsArray( $result );
		$this->assertSame( 'ca', $result['locale'] );

		$result = wp_get_ability( 'lang/get-translations' )->execute( array( 'post' => $source_id ) );

		$this->assertSame( 'en_US', $result['locale'] );
		$this->assertSame( array( 'en_US', 'ca' ), array_keys( (array) $result['translations'] ) );
	}

	public function test_register_routes() {
		$this->assertArrayHasKey( '/lang/v1/translations', rest_get_server()->get_routes() );
	}
}
