<?php
/**
 * Tests for hreflang links and the language of the page.
 *
 * @package Lang
 */

class Test_Lang_Hreflang extends WP_UnitTestCase {

	/**
	 * @var int
	 */
	protected $en;

	/**
	 * @var int
	 */
	protected $es;

	public function set_up() {
		parent::set_up();

		update_option( 'WPLANG', '' );
		update_option( 'lang_languages', array( 'es_ES' ) );
		$this->set_permalink_structure( '/%postname%/' );

		$this->en = self::factory()->post->create( array( 'post_name' => 'hello' ) );
		$this->es = lang_create_translation( $this->en, 'es_ES' );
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

	private function hreflang() {
		return get_echo( 'lang_print_hreflang_links' );
	}

	public function test_singular() {
		$this->go_to( '/es/hola/' );
		$html = $this->hreflang();

		$this->assertStringContainsString( 'hreflang="en-US" href="http://example.org/hello/"', $html );
		$this->assertStringContainsString( 'hreflang="es-ES" href="http://example.org/es/hola/"', $html );
		$this->assertStringContainsString( 'hreflang="x-default" href="http://example.org/hello/"', $html );
		$this->assertSame( 'http://example.org/es/hola/', wp_get_canonical_url( $this->es ) );
	}

	public function test_unpublished_translations_are_left_out() {
		wp_update_post(
			array(
				'ID'          => $this->es,
				'post_status' => 'draft',
			)
		);
		$this->go_to( '/hello/' );

		$this->assertSame( '', $this->hreflang() );
	}

	public function test_home_and_archives() {
		$this->go_to( '/es/' );
		$html = $this->hreflang();

		$this->assertStringContainsString( 'hreflang="en-US" href="http://example.org/"', $html );
		$this->assertStringContainsString( 'hreflang="es-ES" href="http://example.org/es/"', $html );
		$this->assertStringContainsString( 'hreflang="x-default" href="http://example.org/"', $html );

		// Taxonomy rewrite rules are only added when permalinks are on at registration.
		create_initial_taxonomies();
		flush_rewrite_rules();
		$this->go_to( '/category/uncategorized/' );
		$this->assertSame( '', $this->hreflang(), 'A term without translations has no alternates.' );

		lang_create_term_translation( get_option( 'default_category' ), 'es_ES', array( 'name' => 'Sin categoría' ) );
		$this->go_to( '/category/uncategorized/' );
		$this->assertStringContainsString( 'hreflang="es-ES" href="http://example.org/es/category/uncategorized-es/"', $this->hreflang() );
	}

	public function test_none_strategy_uses_the_query_parameter() {
		update_option( 'lang_url_strategy', 'none' );
		$this->go_to( '/?lang=es_ES' );
		$html = $this->hreflang();

		$this->assertStringContainsString( 'hreflang="en-US" href="http://example.org/"', $html );
		$this->assertStringContainsString( 'hreflang="es-ES" href="http://example.org/?lang=es_ES"', $html );
	}

	public function test_no_links_on_search_and_404() {
		$this->go_to( '/es/?s=hola' );
		$this->assertSame( '', $this->hreflang() );

		$this->go_to( '/es/does-not-exist/' );
		$this->assertSame( '', $this->hreflang() );
	}

	public function test_html_lang_follows_the_page() {
		$this->go_to( '/es/' );
		$this->assertSame( 'lang="es-ES"', lang_filter_language_attributes( 'lang="en-US"' ) );

		$this->go_to( '/hello/' );
		$this->assertSame( 'lang="en-US"', lang_filter_language_attributes( 'lang="en-US"' ) );
	}
}
