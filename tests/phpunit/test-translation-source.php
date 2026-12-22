<?php
/**
 * Tests for the source of a translation and its outdated state.
 *
 * @package Lang
 */

class Test_Lang_Translation_Source extends WP_UnitTestCase {

	/**
	 * Editor user ID.
	 *
	 * @var int
	 */
	private static $editor;

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::$editor = $factory->user->create( array( 'role' => 'editor' ) );
	}

	public function set_up() {
		parent::set_up();

		update_option( 'WPLANG', '' );
		update_option( 'lang_languages', array( 'es_ES', 'ca' ) );
	}

	public function test_new_translation_records_its_source() {
		$source = self::factory()->post->create();
		$es     = lang_create_translation( $source, 'es_ES' );

		$this->assertSame( $source, lang_get_translation_source( $es ) );
		$this->assertFalse( lang_is_translation_outdated( $es ) );
		$this->assertSame( 0, lang_get_translation_source( $source ), 'The original records no source.' );
	}

	public function test_post_without_source_inside_a_loop() {
		$other = self::factory()->post->create();
		$post  = self::factory()->post->create();

		// A list table sets the global post to the current row.
		$GLOBALS['post'] = get_post( $other );

		$this->assertSame( 0, lang_get_translation_source( $post ) );
		$this->assertFalse( lang_is_translation_outdated( $post ) );

		unset( $GLOBALS['post'] );
	}

	public function test_changing_the_source_makes_the_translation_outdated() {
		$source = self::factory()->post->create( array( 'post_content' => 'Hello' ) );
		$es     = lang_create_translation( $source, 'es_ES' );

		wp_update_post(
			array(
				'ID'           => $source,
				'post_content' => 'Hello, world',
			)
		);

		$this->assertTrue( lang_is_translation_outdated( $es ) );
	}

	public function test_changes_outside_the_texts_do_not_make_it_outdated() {
		$source = self::factory()->post->create();
		$es     = lang_create_translation( $source, 'es_ES' );

		wp_update_post(
			array(
				'ID'         => $source,
				'menu_order' => 5,
			)
		);

		$this->assertFalse( lang_is_translation_outdated( $es ) );
	}

	public function test_editing_the_translation_alone_does_not_mark_it_up_to_date() {
		$source = self::factory()->post->create( array( 'post_title' => 'Hello' ) );
		$es     = lang_create_translation( $source, 'es_ES' );
		wp_update_post(
			array(
				'ID'         => $source,
				'post_title' => 'Hello again',
			)
		);

		wp_update_post(
			array(
				'ID'         => $es,
				'post_title' => 'Hola',
			)
		);
		$this->assertTrue( lang_is_translation_outdated( $es ) );

		$this->assertTrue( lang_mark_translation_up_to_date( $es ) );
		$this->assertFalse( lang_is_translation_outdated( $es ) );
	}

	public function test_source_update_action_lists_outdated_translations() {
		$source = self::factory()->post->create( array( 'post_content' => 'One' ) );
		$es     = lang_create_translation( $source, 'es_ES' );
		$ca     = lang_create_translation( $source, 'ca' );
		$fired  = array();

		add_action(
			'lang_source_updated',
			static function ( $post_id, $outdated ) use ( &$fired ) {
				$fired[] = array( $post_id, $outdated );
			},
			10,
			2
		);

		wp_update_post(
			array(
				'ID'           => $source,
				'post_content' => 'Two',
			)
		);
		wp_update_post(
			array(
				'ID'         => $source,
				'menu_order' => 3,
			)
		);

		$this->assertCount( 1, $fired, 'Only a change to the texts fires the action.' );
		$this->assertSame( $source, $fired[0][0] );
		$this->assertEqualSets( array( $es, $ca ), array_values( $fired[0][1] ) );
	}

	public function test_fingerprint_parts_are_filterable() {
		$source = self::factory()->post->create();
		$es     = lang_create_translation( $source, 'es_ES' );
		$parts  = static function ( $parts, $post ) {
			$parts['seo'] = get_post_meta( $post->ID, 'seo_description', true );
			return $parts;
		};
		add_filter( 'lang_source_fingerprint_parts', $parts, 10, 2 );
		lang_mark_translation_up_to_date( $es );

		update_post_meta( $source, 'seo_description', 'New description' );

		$this->assertTrue( lang_is_translation_outdated( $es ) );
		remove_filter( 'lang_source_fingerprint_parts', $parts );
	}

	public function test_trashed_source_is_not_reported() {
		$source = self::factory()->post->create();
		$es     = lang_create_translation( $source, 'es_ES' );

		wp_trash_post( $source );

		$this->assertSame( 0, lang_get_translation_source( $es ) );
		$this->assertFalse( lang_is_translation_outdated( $es ) );
	}

	public function test_rest_field_needs_edit_context_and_marks_up_to_date() {
		$source = self::factory()->post->create(
			array(
				'post_content' => 'One',
				'post_status'  => 'publish',
			)
		);
		$es     = lang_create_translation( $source, 'es_ES' );
		wp_update_post(
			array(
				'ID'           => $source,
				'post_content' => 'Two',
			)
		);
		wp_set_current_user( self::$editor );

		$view = rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/posts/' . $source ) );
		$this->assertArrayNotHasKey( 'translation_source', $view->get_data(), 'Visitors do not see the source.' );

		$request = new WP_REST_Request( 'GET', '/wp/v2/posts/' . $es );
		$request->set_param( 'context', 'edit' );
		$data = rest_do_request( $request )->get_data();
		$this->assertSame(
			array(
				'id'       => $source,
				'outdated' => true,
			),
			$data['translation_source']
		);

		$update = new WP_REST_Request( 'POST', '/wp/v2/posts/' . $es );
		$update->set_body_params( array( 'translation_source' => array( 'outdated' => false ) ) );
		$this->assertSame( 200, rest_do_request( $update )->get_status() );
		$this->assertFalse( lang_is_translation_outdated( $es ) );
	}
}
