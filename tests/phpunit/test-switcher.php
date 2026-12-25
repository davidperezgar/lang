<?php
/**
 * Tests for the language switcher.
 *
 * @package Lang
 */

class Test_Lang_Switcher extends Lang_TestCase {

	public function set_up() {
		parent::set_up();

		update_option( 'lang_url_strategy', 'directory' );
		$this->set_permalink_structure( '/%postname%/' );
		$this->create_translated_post();
	}

	public function tear_down() {
		$_SERVER['REQUEST_URI'] = '';
		unset( $_GET['lang'], $_GET['s'] );

		parent::tear_down();
	}

	/**
	 * Visits a URL and returns the links of the switcher.
	 *
	 * @param string $path Path.
	 * @param array  $args Arguments.
	 * @return array<string, string> URLs keyed by locale.
	 */
	private function get_urls( $path, $args = array() ) {
		$this->go_to( get_option( 'home' ) . $path );

		return wp_list_pluck( lang_get_switcher_links( $args ), 'url', 'locale' );
	}

	public function test_post() {
		$this->assertSame(
			array(
				'en_US' => 'http://example.org/hello/',
				'es_ES' => 'http://example.org/es/hola/',
				'ca'    => 'http://example.org/ca/',
			),
			$this->get_urls( '/es/hola/' ),
			'A language without the post links to its home page.'
		);
		$this->assertSame( array( false, true, false ), wp_list_pluck( lang_get_switcher_links(), 'current' ) );
		$this->assertSame(
			array( 'en_US' => 'http://example.org/hello/' ),
			$this->get_urls(
				'/es/hola/',
				array(
					'hide_untranslated' => true,
					'hide_current'      => true,
				)
			)
		);
	}

	public function test_post_without_translations_keeps_its_own_url() {
		self::factory()->post->create( array( 'post_title' => 'Only' ) );
		$urls = $this->get_urls( '/only/' );

		$this->assertSame( 'http://example.org/only/', $urls['en_US'] );
		$this->assertSame( 'http://example.org/es/', $urls['es_ES'] );
	}

	public function test_other_pages() {
		$urls = $this->get_urls( '/ca/?s=hola' );
		$this->assertSame( 'http://example.org/?s=hola', $urls['en_US'] );
		$this->assertSame( 'http://example.org/es/?s=hola', $urls['es_ES'] );

		$this->assertSame( 'http://example.org/ca/', $this->get_urls( '/es/does-not-exist/' )['ca'] );

		update_option( 'posts_per_page', 1 );
		self::factory()->post->create();
		$this->assertSame( 'http://example.org/es/', $this->get_urls( '/page/2/' )['es_ES'], 'The first page.' );

		update_option( 'lang_url_strategy', 'none' );
		$this->assertSame( 'http://example.org/?lang=es-ES', $this->get_urls( '/' )['es_ES'] );
	}

	public function test_block() {
		$this->go_to( '/es/hola/' );
		$html = do_blocks( '<!-- wp:lang/language-switcher {"display":"code"} /-->' );

		$this->assertStringContainsString( '<ul class="wp-block-lang-language-switcher" aria-label="Languages">', $html );
		$this->assertStringContainsString( '<a href="http://example.org/hello/" hreflang="en-US" lang="en-US" title="English">EN</a>', $html );
		$this->assertStringContainsString( 'is-current"><a href="http://example.org/es/hola/" hreflang="es-ES" lang="es-ES" aria-current="true"', $html );
		$this->assertContains( 'lang/language-switcher', apply_filters( 'block_core_navigation_listable_blocks', array() ) );
	}

	public function test_names_with_the_same_language() {
		$this->assertSame( 'English', lang_get_short_language_name( 'en_US' ) );

		update_option( 'lang_languages', array( 'en_GB' ) );
		$this->assertSame( 'English (United States)', lang_get_short_language_name( 'en_US' ) );
	}
}
