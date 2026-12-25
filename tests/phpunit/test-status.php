<?php
/**
 * Tests for translations that are drafts.
 *
 * @package Lang
 */

class Test_Lang_Status extends Lang_TestCase {

	const CONTENT = "<!-- wp:paragraph -->\n<p>One</p>\n<!-- /wp:paragraph -->";

	public function set_up() {
		parent::set_up();
		$this->set_permalink_structure( '/%postname%/' );
	}

	public function tear_down() {
		unset( $_GET['preview'], $_GET['lang'] );
		parent::tear_down();
	}

	private function create_draft( $args = array() ) {
		return $this->create_translated_post(
			array_merge( array( 'post_content' => self::CONTENT ), $args ),
			array(
				'content' => str_replace( 'One', 'Uno', self::CONTENT ),
				'status'  => 'draft',
			)
		);
	}

	private function query( $args ) {
		return ( new WP_Query( array_merge( array( 'fields' => 'ids' ), $args ) ) )->posts;
	}

	public function test_draft_is_hidden_from_visitors() {
		$post_id = $this->create_draft();

		$this->assertSame( 'publish', get_post_status( $post_id ) );
		$this->assertSame( 'draft', lang_get_translation_status( $post_id, 'es_ES' ) );
		$this->assertSame( 'publish', lang_get_translation_status( $post_id, 'en_US' ) );
		$this->assertSame( 'draft', $this->get_rows( $post_id )['es_ES']->post_status );
		$this->assertSame( array( 'en_US' ), lang_get_visible_post_languages( $post_id ) );
		$this->assertSame( array(), $this->query( array( 'lang' => 'es_ES' ) ) );
		$this->assertSame( array(), $this->query( array( 'lang' => 'es_ES,ca' ) ) );
		$this->assertSame( array( $post_id ), $this->query( array( 'lang' => 'es_ES,en_US' ) ) );

		$this->go_to( home_url( '/hello/?lang=es-ES' ) );
		$this->assertSame( 'Hello', get_the_title( $post_id ) );
		$this->assertStringContainsString( 'One', do_blocks( get_post( $post_id )->post_content ) );

		$this->go_to( home_url( '/hola/?lang=es-ES' ) );
		$this->assertTrue( is_404() );
	}

	public function test_editors_find_and_preview_drafts() {
		$post_id = $this->create_draft();

		$this->assertSame(
			array( $post_id ),
			$this->query(
				array(
					'lang'        => 'es_ES',
					'post_status' => 'draft',
				)
			)
		);
		$this->assertSame(
			array( $post_id ),
			$this->query(
				array(
					'lang'        => 'es_ES,ca',
					'post_status' => 'any',
				)
			)
		);

		$link = lang_get_translation_preview_link( $post_id, 'es_ES' );

		$this->go_to( $link );
		$this->assertSame( 'Hello', get_the_title( $post_id ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->go_to( $link );
		$this->assertTrue( is_single( $post_id ) );
		$this->assertSame( 'Hola', get_the_title( $post_id ) );
	}

	public function test_publishing_a_translation() {
		$post_id = $this->create_draft();

		$this->assertTrue( lang_update_translation( $post_id, 'es_ES', array( 'status' => 'publish' ) ) );
		$this->assertSame( 'publish', $this->get_rows( $post_id )['es_ES']->post_status );
		$this->assertSame( array( $post_id ), $this->query( array( 'lang' => 'es_ES' ) ) );

		lang_set_translation_status( $post_id, 'es_ES', 'draft' );
		$this->assertSame( array(), $this->query( array( 'lang' => 'es_ES' ) ) );
		$this->assertWPError( lang_set_translation_status( $post_id, 'en_US', 'draft' ) );
	}

	public function test_post_that_is_not_public_has_one_status() {
		$post_id = $this->create_draft( array( 'post_status' => 'pending' ) );

		$this->assertSame( 'pending', $this->get_rows( $post_id )['es_ES']->post_status );

		wp_publish_post( $post_id );
		$this->assertSame( 'draft', $this->get_rows( $post_id )['es_ES']->post_status );

		wp_trash_post( $post_id );
		$this->assertSame( 'trash', $this->get_rows( $post_id )['es_ES']->post_status );
	}

	public function test_reactivation_keeps_drafts_in_the_index() {
		$post_id = $this->create_draft();

		lang_delete_outdated_index_rows();

		$this->assertCount( 2, $this->get_rows( $post_id ) );
	}

	public function test_public_rest_api_hides_drafts() {
		$post_id = $this->create_draft();
		$request = new WP_REST_Request( 'GET', "/wp/v2/posts/$post_id" );
		$data    = rest_do_request( $request )->get_data();

		$this->assertSame( array( 'en_US' ), array_keys( (array) $data['translations'] ) );
		$this->assertArrayNotHasKey( '_lang_es_ES_post_title', $data['meta'] );
		$this->assertStringNotContainsString( 'Uno', wp_json_encode( $data ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$data = (array) rest_do_request( $request )->get_data()['translations'];

		$this->assertSame( 'draft', $data['es_ES']['status'] );
		$this->assertStringContainsString( 'preview=true', $data['es_ES']['link'] );
	}

	public function test_deleting_a_translation_forgets_the_draft() {
		$post_id = $this->create_draft();

		lang_delete_translation( $post_id, 'es_ES' );

		$this->assertSame( '', get_post_meta( $post_id, '_lang_es_ES_post_status', true ) );
	}
}
