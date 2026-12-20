<?php
/**
 * Tests for sitemaps and feeds per language.
 *
 * @package Lang
 */

class Test_Lang_Sitemaps extends WP_UnitTestCase {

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
	protected $en_only;

	public function set_up() {
		parent::set_up();

		update_option( 'WPLANG', '' );
		update_option( 'blog_public', '1' );
		update_option( 'lang_languages', array( 'es_ES' ) );
		$this->set_permalink_structure( '/%postname%/' );

		$this->en      = self::factory()->post->create( array( 'post_name' => 'hello' ) );
		$this->en_only = self::factory()->post->create( array( 'post_name' => 'only-english' ) );
		$this->es      = lang_create_translation( $this->en, 'es_ES' );
		wp_update_post(
			array(
				'ID'          => $this->es,
				'post_name'   => 'hola',
				'post_status' => 'publish',
			)
		);
	}

	public function tear_down() {
		delete_option( 'lang_url_strategy' );

		parent::tear_down();
	}

	/**
	 * @return array<int, array>
	 */
	private function post_url_list() {
		return wp_sitemaps_get_server()->registry->get_provider( 'posts' )->get_url_list( 1, 'post' );
	}

	/**
	 * @param array $url_list URL list.
	 * @return string[]
	 */
	private function locs( array $url_list ) {
		return wp_list_pluck( $url_list, 'loc' );
	}

	public function test_renderer_is_replaced() {
		$this->assertInstanceOf( 'Lang_Sitemaps_Renderer', wp_sitemaps_get_server()->renderer );
	}

	public function test_each_language_lists_its_posts() {
		$this->go_to( '/wp-sitemap-posts-post-1.xml' );
		$locs = $this->locs( $this->post_url_list() );
		sort( $locs );
		$this->assertSame( array( 'http://example.org/hello/', 'http://example.org/only-english/' ), $locs );

		$this->go_to( '/es/wp-sitemap-posts-post-1.xml' );
		$this->assertSame( array( 'http://example.org/es/hola/' ), $this->locs( $this->post_url_list() ) );
		$this->assertSame( 'http://example.org/es/wp-sitemap.xml', wp_sitemaps_get_server()->index->get_index_url() );
	}

	public function test_none_strategy_lists_every_language() {
		update_option( 'lang_url_strategy', 'none' );
		$this->go_to( '/wp-sitemap-posts-post-1.xml' );

		$this->assertCount( 3, $this->post_url_list() );
	}

	public function test_entries_have_alternates() {
		$this->go_to( '/es/wp-sitemap-posts-post-1.xml' );
		$list = $this->post_url_list();

		$this->assertSame(
			array(
				'en-US'     => 'http://example.org/hello/',
				'es-ES'     => 'http://example.org/es/hola/',
				'x-default' => 'http://example.org/hello/',
			),
			$list[0]['alternates']
		);

		$this->go_to( '/wp-sitemap-posts-post-1.xml' );

		foreach ( $this->post_url_list() as $entry ) {
			if ( 'http://example.org/only-english/' === $entry['loc'] ) {
				$this->assertArrayNotHasKey( 'alternates', $entry );
			}
		}
	}

	public function test_xml_has_xhtml_links() {
		$this->go_to( '/es/wp-sitemap-posts-post-1.xml' );
		$xml = wp_sitemaps_get_server()->renderer->get_sitemap_xml( $this->post_url_list() );

		$this->assertStringContainsString( 'xmlns:xhtml="http://www.w3.org/1999/xhtml"', $xml );
		$this->assertStringContainsString( '<loc>http://example.org/es/hola/</loc>', $xml );
		$this->assertStringContainsString( '<xhtml:link rel="alternate" hreflang="en-US" href="http://example.org/hello/"/>', $xml );
		$this->assertStringContainsString( '<xhtml:link rel="alternate" hreflang="x-default" href="http://example.org/hello/"/>', $xml );

		$doc = new DOMDocument();
		$this->assertTrue( $doc->loadXML( $xml ) );
	}

	public function test_xml_without_alternates_is_unchanged() {
		$list = array( array( 'loc' => 'http://example.org/a/' ) );

		$this->assertStringNotContainsString( 'xhtml', wp_sitemaps_get_server()->renderer->get_sitemap_xml( $list ) );
	}

	public function test_home_entry_has_alternates() {
		$entry = lang_add_sitemap_home_alternates( array( 'loc' => home_url( '/' ) ) );

		$this->assertSame( 'http://example.org/es/', $entry['alternates']['es-ES'] );
		$this->assertSame( 'http://example.org/', $entry['alternates']['x-default'] );
	}

	public function test_robots_lists_every_language_sitemap() {
		$this->go_to( '/' );
		$output = apply_filters( 'robots_txt', '', true );

		$this->assertSame( 1, substr_count( $output, 'Sitemap: http://example.org/wp-sitemap.xml' ) );
		$this->assertStringContainsString( 'Sitemap: http://example.org/es/wp-sitemap.xml', $output );
	}

	public function test_feed_lists_the_current_language() {
		$this->go_to( '/es/feed/' );

		$this->assertTrue( is_feed() );
		$this->assertSame( array( $this->es ), wp_list_pluck( $GLOBALS['wp_query']->posts, 'ID' ) );
		$this->assertSame( 'es-ES', get_bloginfo_rss( 'language' ) );
		$this->assertSame( 'http://example.org/es/feed/', get_feed_link() );

		$this->go_to( '/feed/' );
		$ids = wp_list_pluck( $GLOBALS['wp_query']->posts, 'ID' );
		sort( $ids );
		$this->assertSame( array( $this->en, $this->en_only ), $ids );
	}
}
