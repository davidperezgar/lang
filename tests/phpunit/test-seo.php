<?php
/**
 * Tests for hreflang links, sitemaps and feeds.
 *
 * @package Lang
 */

class Test_Lang_Seo extends Lang_TestCase {

	/**
	 * Post with a Spanish translation: `hello` and `hola`.
	 *
	 * @var int
	 */
	private $both;

	/**
	 * Post in English only: `only`.
	 *
	 * @var int
	 */
	private $only;

	public function set_up() {
		parent::set_up();

		update_option( 'blog_public', '1' );
		update_option( 'lang_languages', array( 'es_ES' ) );
		update_option( 'lang_url_strategy', 'directory' );
		$this->set_permalink_structure( '/%postname%/' );

		$this->both = $this->create_translated_post();
		$this->only = self::factory()->post->create( array( 'post_title' => 'Only' ) );
	}

	public function tear_down() {
		$_SERVER['REQUEST_URI'] = '';
		unset( $_GET['lang'] );

		parent::tear_down();
	}

	/**
	 * Visits a URL and returns its alternate URLs.
	 *
	 * @param string $path Path.
	 * @return string
	 */
	private function get_hreflang( $path ) {
		$this->go_to( get_option( 'home' ) . $path );

		return get_echo( 'lang_print_hreflang_links' );
	}

	/**
	 * Visits a sitemap and returns its entries keyed by URL.
	 *
	 * @param string $path Path.
	 * @return array<string, array>
	 */
	private function get_sitemap( $path ) {
		$this->go_to( get_option( 'home' ) . $path );
		$list = wp_sitemaps_get_server()->registry->get_provider( 'posts' )->get_url_list( 1, 'post' );
		$list = array_combine( wp_list_pluck( $list, 'loc' ), $list );
		ksort( $list );

		return $list;
	}

	public function test_hreflang_on_posts() {
		$html = $this->get_hreflang( '/es/hola/' );

		$this->assertStringContainsString( 'hreflang="en-US" href="http://example.org/hello/"', $html );
		$this->assertStringContainsString( 'hreflang="es-ES" href="http://example.org/es/hola/"', $html );
		$this->assertStringContainsString( 'hreflang="x-default" href="http://example.org/hello/"', $html );
		$this->assertSame( 'http://example.org/es/hola/', wp_get_canonical_url( $this->both ) );

		$this->assertSame( '', $this->get_hreflang( '/only/' ) );

		lang_set_translation_status( $this->both, 'es_ES', 'draft' );
		$this->assertSame( '', $this->get_hreflang( '/hello/' ) );
	}

	public function test_hreflang_on_other_pages() {
		$html = $this->get_hreflang( '/es/' );

		$this->assertStringContainsString( 'hreflang="en-US" href="http://example.org/"', $html );
		$this->assertStringContainsString( 'hreflang="es-ES" href="http://example.org/es/"', $html );

		$this->assertSame( '', $this->get_hreflang( '/es/?s=hola' ) );
		$this->assertSame( '', $this->get_hreflang( '/es/does-not-exist/' ) );

		update_option( 'lang_url_strategy', 'none' );
		$this->assertStringContainsString( 'hreflang="es-ES" href="http://example.org/?lang=es-ES"', $this->get_hreflang( '/' ) );
	}

	public function test_sitemap_of_each_language() {
		$this->assertInstanceOf( 'Lang_Sitemaps_Renderer', wp_sitemaps_get_server()->renderer );

		$english = $this->get_sitemap( '/wp-sitemap-posts-post-1.xml' );
		$this->assertSame( array( 'http://example.org/hello/', 'http://example.org/only/' ), array_keys( $english ) );
		$this->assertArrayNotHasKey( 'alternates', $english['http://example.org/only/'] );

		$spanish = $this->get_sitemap( '/es/wp-sitemap-posts-post-1.xml' );
		$this->assertSame( array( 'http://example.org/es/hola/' ), array_keys( $spanish ) );
		$this->assertSame(
			array(
				'en-US'     => 'http://example.org/hello/',
				'es-ES'     => 'http://example.org/es/hola/',
				'x-default' => 'http://example.org/hello/',
			),
			$spanish['http://example.org/es/hola/']['alternates']
		);

		$xml = wp_sitemaps_get_server()->renderer->get_sitemap_xml( array_values( $spanish ) );
		$this->assertStringContainsString( '<xhtml:link rel="alternate" hreflang="en-US" href="http://example.org/hello/"/>', $xml );
		$this->assertTrue( ( new DOMDocument() )->loadXML( $xml ) );
		$this->assertStringNotContainsString( 'xhtml', wp_sitemaps_get_server()->renderer->get_sitemap_xml( array( array( 'loc' => 'http://example.org/a/' ) ) ) );
	}

	public function test_sitemaps_with_a_parameter() {
		update_option( 'lang_url_strategy', 'none' );

		$this->assertSame( array( 'http://example.org/hola/?lang=es-ES' ), array_keys( $this->get_sitemap( '/wp-sitemap-posts-post-1.xml?lang=es-ES' ) ) );

		$entry = apply_filters( 'wp_sitemaps_index_entry', array( 'loc' => 'http://example.org/wp-sitemap-posts-post-1.xml' ), 'post', '', 1 );
		$this->assertSame( 'http://example.org/wp-sitemap-posts-post-1.xml?lang=es-ES', $entry['loc'] );
	}

	public function test_robots_lists_the_sitemap_of_each_language() {
		$this->go_to( '/' );
		$output = apply_filters( 'robots_txt', '', true );

		$this->assertSame( 1, substr_count( $output, 'Sitemap: http://example.org/wp-sitemap.xml' ) );
		$this->assertStringContainsString( 'Sitemap: http://example.org/es/wp-sitemap.xml', $output );
	}

	public function test_feed_of_each_language() {
		$this->go_to( '/es/feed/' );

		$this->assertTrue( is_feed() );
		$this->assertSame( array( $this->both ), wp_list_pluck( $GLOBALS['wp_query']->posts, 'ID' ) );
		$this->assertSame( 'es-ES', get_bloginfo_rss( 'language' ) );
		$this->assertSame( 'http://example.org/es/feed/', get_feed_link() );
		$this->assertSame( 'Hola', get_the_title_rss() );
	}
}
