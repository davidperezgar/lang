<?php
/**
 * Tests for the language switcher.
 *
 * @package Lang
 */

class Test_Lang_Switcher extends WP_UnitTestCase {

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
		update_option( 'lang_languages', array( 'es_ES', 'fr_FR' ) );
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
	 * @param array $links Switcher links.
	 * @return array<string, string> URLs keyed by locale.
	 */
	private function urls( array $links ) {
		return wp_list_pluck( $links, 'url', 'locale' );
	}

	public function test_block_is_registered() {
		$this->assertTrue( WP_Block_Type_Registry::get_instance()->is_registered( 'lang/language-switcher' ) );
	}

	public function test_singular_links_to_translations_and_homes() {
		$this->go_to( '/es/hola/' );
		$links = lang_get_switcher_links();

		$this->assertSame(
			array(
				'en_US' => 'http://example.org/hello/',
				'es_ES' => 'http://example.org/es/hola/',
				'fr_FR' => 'http://example.org/fr/',
			),
			$this->urls( $links )
		);
		$this->assertSame( array( false, true, false ), wp_list_pluck( $links, 'current' ) );
		$this->assertSame( 'es-ES', $links[1]['tag'] );
	}

	public function test_hide_untranslated_and_current() {
		$this->go_to( '/es/hola/' );

		$this->assertSame(
			array( 'en_US' => 'http://example.org/hello/' ),
			$this->urls(
				lang_get_switcher_links(
					array(
						'hide_untranslated' => true,
						'hide_current'      => true,
					)
				)
			)
		);
	}

	public function test_untranslated_post_keeps_its_own_url() {
		$this->go_to( '/only-english/' );
		$urls = $this->urls( lang_get_switcher_links() );

		$this->assertSame( 'http://example.org/only-english/', $urls['en_US'] );
		$this->assertSame( 'http://example.org/es/', $urls['es_ES'] );
	}

	public function test_other_pages_link_to_the_same_page() {
		$this->go_to( '/fr/?s=hola' );
		$urls = $this->urls( lang_get_switcher_links() );

		$this->assertSame( 'http://example.org/?s=hola', $urls['en_US'] );
		$this->assertSame( 'http://example.org/es/?s=hola', $urls['es_ES'] );
	}

	public function test_none_strategy_homes() {
		update_option( 'lang_url_strategy', 'none' );
		$this->go_to( '/?p=' . $this->en_only );
		$urls = $this->urls( lang_get_switcher_links() );

		$this->assertSame( 'http://example.org/?lang=es_ES', $urls['es_ES'] );
	}

	public function test_404_links_to_homes() {
		$this->go_to( '/es/does-not-exist/' );
		$urls = $this->urls( lang_get_switcher_links() );

		$this->assertSame( 'http://example.org/', $urls['en_US'] );
		$this->assertSame( 'http://example.org/fr/', $urls['fr_FR'] );
	}

	public function test_render_block() {
		$this->go_to( '/es/hola/' );
		$html = do_blocks( '<!-- wp:lang/language-switcher {"display":"code"} /-->' );

		$this->assertStringContainsString( '<ul class="wp-block-lang-language-switcher" aria-label="Languages">', $html );
		$this->assertStringContainsString( '<a href="http://example.org/hello/" hreflang="en-US" lang="en-US" title="English (United States)">EN</a>', $html );
		$this->assertStringContainsString( 'is-current"><a href="http://example.org/es/hola/" hreflang="es-ES" lang="es-ES" aria-current="true"', $html );
	}

	public function test_listable_in_navigation() {
		$this->assertContains( 'lang/language-switcher', apply_filters( 'block_core_navigation_listable_blocks', array() ) );
	}
}
