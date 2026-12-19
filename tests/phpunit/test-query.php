<?php
/**
 * Tests for filtering queries by language.
 *
 * @package Lang
 */

class Test_Lang_Query extends WP_Test_REST_TestCase {

	/**
	 * @var int
	 */
	protected $en;

	/**
	 * @var int
	 */
	protected $es;

	/**
	 * @var int
	 */
	protected $ca;

	public function set_up() {
		parent::set_up();

		update_option( 'WPLANG', '' );
		update_option( 'lang_languages', array( 'es_ES', 'ca' ) );

		global $wp_rest_server;
		$wp_rest_server = null;

		$this->en = self::factory()->post->create( array( 'post_date' => '2026-01-03 00:00:00' ) );
		$this->es = self::factory()->post->create( array( 'post_date' => '2026-01-02 00:00:00' ) );
		$this->ca = self::factory()->post->create( array( 'post_date' => '2026-01-01 00:00:00' ) );
		lang_set_post_language( $this->es, 'es_ES' );
		lang_set_post_language( $this->ca, 'ca' );
	}

	public function tear_down() {
		unset( $_GET['lang'] );
		remove_filter( 'option_sticky_posts', 'lang_filter_sticky_posts' );

		parent::tear_down();
	}

	private function query_ids( array $args ) {
		$query = new WP_Query( array_merge( array( 'fields' => 'ids' ), $args ) );

		return array_map( 'intval', $query->posts );
	}

	public function test_lang_query_var() {
		$this->assertSame( array( $this->es ), $this->query_ids( array( 'lang' => 'es_ES' ) ) );
		$this->assertSame( array( $this->es, $this->ca ), $this->query_ids( array( 'lang' => array( 'es_ES', 'ca' ) ) ) );
		$this->assertSame( array( $this->es, $this->ca ), $this->query_ids( array( 'lang' => 'es_ES,ca' ) ) );
		$this->assertSame( array( $this->en, $this->es, $this->ca ), $this->query_ids( array( 'lang' => 'all' ) ) );
		$this->assertSame( array( $this->en, $this->es, $this->ca ), $this->query_ids( array() ), 'No filter without the var.' );
		$this->assertSame( array(), $this->query_ids( array( 'lang' => 'fr_FR' ) ), 'Not a site language.' );
	}

	public function test_get_posts_needs_filters() {
		$this->assertCount( 3, get_posts( array( 'lang' => 'ca' ) ) );
		$this->assertCount(
			1,
			get_posts(
				array(
					'lang'             => 'ca',
					'suppress_filters' => false,
				)
			)
		);
	}

	public function test_default_language_includes_posts_not_backfilled() {
		global $wpdb;

		$wpdb->update( $wpdb->posts, array( 'post_locale' => '' ), array( 'ID' => $this->en ) );
		clean_post_cache( $this->en );

		$this->assertSame( array( $this->en ), $this->query_ids( array( 'lang' => 'en_US' ) ) );
	}

	public function test_untranslatable_post_types_stay_in_mixed_queries() {
		$attachment = self::factory()->attachment->create( array( 'post_status' => 'inherit' ) );

		$ids = $this->query_ids(
			array(
				'lang'        => 'es_ES',
				'post_type'   => array( 'post', 'attachment' ),
				'post_status' => array( 'publish', 'inherit' ),
			)
		);

		$this->assertEqualSets( array( $this->es, $attachment ), $ids );
	}

	public function test_front_end_main_query_lists_current_language() {
		$this->go_to( home_url( '/' ) );
		$this->assertSame( array( $this->en ), wp_list_pluck( $GLOBALS['wp_query']->posts, 'ID' ) );

		$this->go_to( add_query_arg( 'lang', 'es_ES', home_url( '/' ) ) );
		$this->assertSame( array( $this->es ), wp_list_pluck( $GLOBALS['wp_query']->posts, 'ID' ) );
	}

	public function test_current_language_from_query_string() {
		$this->assertSame( 'en_US', lang_get_current_language() );

		$_GET['lang'] = 'ca';
		$this->assertSame( 'ca', lang_get_current_language() );

		$_GET['lang'] = 'fr_FR';
		$this->assertSame( 'en_US', lang_get_current_language(), 'Not a site language.' );
	}

	public function test_singular_main_query_is_not_filtered() {
		$this->go_to( add_query_arg( 'lang', 'en_US', get_permalink( $this->es ) ) );

		$this->assertTrue( is_singular() );
		$this->assertSame( $this->es, get_queried_object_id() );
	}

	public function test_search_lists_current_language() {
		wp_update_post(
			array(
				'ID'         => $this->es,
				'post_title' => 'Needle',
			)
		);
		wp_update_post(
			array(
				'ID'         => $this->en,
				'post_title' => 'Needle',
			)
		);

		$this->go_to( add_query_arg( 's', 'Needle', home_url( '/' ) ) );

		$this->assertSame( array( $this->en ), wp_list_pluck( $GLOBALS['wp_query']->posts, 'ID' ) );
	}

	public function test_sticky_posts_of_other_languages_are_dropped() {
		stick_post( $this->es );
		stick_post( $this->en );

		$this->go_to( home_url( '/' ) );

		$this->assertSame( array( $this->en ), wp_list_pluck( $GLOBALS['wp_query']->posts, 'ID' ) );
	}

	public function test_sticky_posts_follow_explicit_lang() {
		stick_post( $this->en );

		$this->go_to( add_query_arg( 'lang', 'es_ES', home_url( '/' ) ) );
		$this->assertSame( array( $this->es ), wp_list_pluck( $GLOBALS['wp_query']->posts, 'ID' ) );

		$this->go_to( add_query_arg( 'lang', 'fr_FR', home_url( '/' ) ) );
		$this->assertSame( array(), $GLOBALS['wp_query']->posts, 'Not a site language: no posts, no sticky posts.' );
	}

	public function test_filter_can_disable_main_query_filtering() {
		add_filter( 'lang_filter_main_query', '__return_false' );
		$this->go_to( home_url( '/' ) );
		remove_filter( 'lang_filter_main_query', '__return_false' );

		$this->assertCount( 3, $GLOBALS['wp_query']->posts );
	}

	public function test_query_loop_lists_current_language() {
		$this->assertSame( array( 'lang' => 'en_US' ), lang_filter_query_loop( array(), new WP_Block( array( 'blockName' => 'core/post-template' ) ) ) );
		$this->assertSame( array( 'lang' => 'ca' ), lang_filter_query_loop( array( 'lang' => 'ca' ), new WP_Block( array( 'blockName' => 'core/post-template' ) ) ) );
	}

	public function test_rest_language_parameter() {
		$request = new WP_REST_Request( 'GET', '/wp/v2/posts' );
		$request->set_param( 'language', 'es_ES,ca' );
		$ids = wp_list_pluck( rest_do_request( $request )->get_data(), 'id' );

		$this->assertSame( array( $this->es, $this->ca ), $ids );

		$request = new WP_REST_Request( 'GET', '/wp/v2/posts' );
		$this->assertCount( 3, rest_do_request( $request )->get_data(), 'No filter without the parameter.' );

		$request->set_param( 'language', 'fr_FR' );
		$this->assertErrorResponse( 'rest_invalid_param', rest_do_request( $request ), 400 );
	}
}
