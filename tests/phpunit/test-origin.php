<?php
/**
 * Tests for the origin and the review of translations.
 *
 * @package Lang
 */

class Test_Lang_Origin extends Lang_TestCase {

	public function test_a_person_by_default() {
		$post_id = $this->create_translated_post();

		$this->assertSame( 'human', lang_get_translation_origin( $post_id, 'es_ES' ) );
		$this->assertTrue( lang_is_translation_reviewed( $post_id, 'es_ES' ) );
		$this->assertSame( 'publish', lang_get_translation_status( $post_id, 'es_ES' ) );
	}

	public function test_machine_translation_is_a_draft_not_reviewed() {
		$post_id = $this->create_translated_post( array(), array( 'origin' => 'ai' ) );

		$this->assertSame( 'ai', lang_get_translation_origin( $post_id, 'es_ES' ) );
		$this->assertFalse( lang_is_translation_reviewed( $post_id, 'es_ES' ) );
		$this->assertSame( 'draft', lang_get_translation_status( $post_id, 'es_ES' ) );

		lang_update_translation(
			$post_id,
			'es_ES',
			array(
				'reviewed' => true,
				'status'   => 'publish',
			)
		);

		$this->assertSame( 'ai', lang_get_translation_origin( $post_id, 'es_ES' ) );
		$this->assertTrue( lang_is_translation_reviewed( $post_id, 'es_ES' ) );
		$this->assertSame( 'publish', lang_get_translation_status( $post_id, 'es_ES' ) );

		lang_update_translation(
			$post_id,
			'es_ES',
			array(
				'title'  => 'Buenas',
				'origin' => 'service',
			)
		);

		$this->assertFalse( lang_is_translation_reviewed( $post_id, 'es_ES' ), 'It is a new text.' );
		$this->assertSame( 'publish', lang_get_translation_status( $post_id, 'es_ES' ), 'It can be public and not reviewed.' );
	}

	public function test_status_can_be_chosen() {
		$given = $this->create_translated_post(
			array(),
			array(
				'origin' => 'ai',
				'status' => 'publish',
			)
		);
		add_filter( 'lang_machine_translation_is_draft', '__return_false' );
		$filtered = $this->create_translated_post( array(), array( 'origin' => 'ai' ) );

		$this->assertSame( 'publish', lang_get_translation_status( $given, 'es_ES' ) );
		$this->assertSame( 'publish', lang_get_translation_status( $filtered, 'es_ES' ) );
	}

	public function test_invalid_origin() {
		$this->assertWPError( lang_set_translation_origin( $this->create_translated_post(), 'es_ES', 'robot' ) );
	}

	public function test_deleted_with_the_translation() {
		$post_id = $this->create_translated_post( array(), array( 'origin' => 'ai' ) );
		lang_delete_translation( $post_id, 'es_ES' );

		$this->assertSame( 'human', lang_get_translation_origin( $post_id, 'es_ES' ) );
		$this->assertTrue( lang_is_translation_reviewed( $post_id, 'es_ES' ) );
	}

	public function test_query() {
		$post_id = $this->create_translated_post( array(), array( 'origin' => 'ai' ) );
		$this->create_translated_post();

		$this->assertSame(
			array( $post_id ),
			( new WP_Query(
				array(
					'lang_review' => true,
					'fields'      => 'ids',
				)
			) )->posts
		);
	}

	public function test_rest_only_for_editors() {
		global $wp_rest_server;

		// Adds the hooks again, as they are restored after each test.
		$wp_rest_server = null;
		$post_id        = $this->create_translated_post(
			array(),
			array(
				'origin' => 'ai',
				'status' => 'publish',
			)
		);
		$route          = "/wp/v2/posts/$post_id";
		$data           = rest_do_request( $route )->get_data();
		$es             = ( (array) $data['translations'] )['es_ES'];

		$this->assertArrayNotHasKey( 'origin', $es );
		$this->assertArrayNotHasKey( '_lang_es_ES_post_origin', $data['meta'] );
		$this->assertArrayNotHasKey( '_lang_es_ES_post_review', $data['meta'] );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$data = rest_do_request( $route )->get_data();
		$es   = ( (array) $data['translations'] )['es_ES'];

		$this->assertSame( 'ai', $es['origin'] );
		$this->assertFalse( $es['reviewed'] );

		$request = new WP_REST_Request( 'PATCH', "/lang/v1/posts/$post_id/translations/es_ES" );
		$request->set_param( 'reviewed', true );

		$this->assertTrue( rest_do_request( $request )->get_data()['reviewed'] );
	}

	public function test_ability_writes_as_ai() {
		if ( ! function_exists( 'wp_get_ability' ) ) {
			$this->markTestSkipped( 'Needs the Abilities API.' );
		}

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$post_id = self::factory()->post->create();
		$result  = wp_get_ability( 'lang/save-translation' )->execute(
			array(
				'id'     => $post_id,
				'locale' => 'es_ES',
				'title'  => 'Hola',
			)
		);

		$this->assertSame( array( 'ai', false, 'draft' ), array( $result['origin'], $result['reviewed'], $result['status'] ) );
	}
}
