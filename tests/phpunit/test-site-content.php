<?php
/**
 * Tests for templates, patterns, navigation and menus.
 *
 * @package Lang
 */

class Test_Lang_Site_Content extends Lang_TestCase {

	public function tear_down() {
		$_POST = array();

		parent::tear_down();
	}

	/**
	 * Renders blocks in a language.
	 *
	 * @param string $content Blocks.
	 * @param string $locale  Locale.
	 * @return string
	 */
	private function render_in( $content, $locale ) {
		lang_switch_language( $locale );
		$html = do_blocks( $content );
		lang_restore_language();

		return $html;
	}

	public function test_synced_pattern() {
		$pattern = self::factory()->post->create(
			array(
				'post_type'    => 'wp_block',
				'post_content' => '<!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"lang/translations","args":{"values":{"es_ES":"Hola"}}}}}} --><p>Hello</p><!-- /wp:paragraph --><!-- wp:paragraph {"metadata":{"languages":["ca"]}} --><p>Bon dia</p><!-- /wp:paragraph -->',
			)
		);
		$content = '<!-- wp:block {"ref":' . $pattern . '} /-->';

		$this->assertSame( '<p class="wp-block-paragraph">Hello</p>', trim( $this->render_in( $content, 'en_US' ) ) );
		$this->assertSame( '<p class="wp-block-paragraph">Hola</p>', trim( $this->render_in( $content, 'es_ES' ) ) );
		$this->assertSame( '<p class="wp-block-paragraph">Hello</p><p class="wp-block-paragraph">Bon dia</p>', trim( $this->render_in( $content, 'ca' ) ) );
	}

	public function test_labels_of_dynamic_blocks() {
		$content = '<!-- wp:search {"label":"Search","buttonText":"Go","metadata":{"bindings":{"label":{"source":"lang/translations","args":{"values":{"es_ES":"Buscar","ca":""}}}}}} /-->';

		$this->assertStringContainsString( '>Buscar</label>', $this->render_in( $content, 'es_ES' ) );
		$this->assertStringContainsString( '>Go</button>', $this->render_in( $content, 'es_ES' ) );
		$this->assertStringContainsString( '>Search</label>', $this->render_in( $content, 'ca' ), 'An empty label shows the source.' );
	}

	public function test_navigation_links() {
		$post_id = $this->create_translated_post( array( 'post_type' => 'page' ) );
		$term_id = self::factory()->category->create( array( 'name' => 'News' ) );
		lang_update_term_translation( $term_id, 'es_ES', array( 'name' => 'Noticias' ) );

		$content = '<!-- wp:navigation -->'
			. '<!-- wp:navigation-link {"label":"Hello","type":"page","id":' . $post_id . ',"url":"http://example.org/old/#team","kind":"post-type"} /-->'
			. '<!-- wp:navigation-link {"label":"My label","type":"page","id":' . $post_id . ',"url":"http://example.org/old/","kind":"post-type"} /-->'
			. '<!-- wp:navigation-link {"label":"News","type":"category","id":' . $term_id . ',"url":"http://example.org/old/","kind":"taxonomy"} /-->'
			. '<!-- wp:navigation-link {"label":"Out","url":"https://example.net/en","kind":"custom","metadata":{"bindings":{"url":{"source":"lang/translations","args":{"values":{"es_ES":"https://example.net/es"}}}}}} /-->'
			. '<!-- /wp:navigation -->';
		$html    = $this->render_in( $content, 'es_ES' );

		$this->assertStringContainsString( esc_url( lang_get_post_permalink( get_post( $post_id ), 'es_ES' ) . '#team' ), $html );
		$this->assertStringContainsString( '>Hola</span>', $html );
		$this->assertStringContainsString( '>My label</span>', $html );
		$this->assertStringContainsString( '>Noticias</span>', $html );
		$this->assertStringContainsString( 'https://example.net/es"', $html );
		$this->assertStringContainsString( '>Hello</span>', $this->render_in( $content, 'en_US' ) );
	}

	public function test_page_list() {
		$this->create_translated_post( array( 'post_type' => 'page' ) );

		$this->assertStringContainsString( '>Hola</a>', $this->render_in( '<!-- wp:page-list /-->', 'es_ES' ) );
		$this->assertFalse( has_filter( 'get_pages', 'lang_translate_page_titles' ) );
	}

	public function test_classic_menu() {
		$post_id = $this->create_translated_post( array( 'post_type' => 'page' ) );
		$menu_id = wp_create_nav_menu( 'Main' );
		$page    = wp_update_nav_menu_item(
			$menu_id,
			0,
			array(
				'menu-item-object-id' => $post_id,
				'menu-item-object'    => 'page',
				'menu-item-type'      => 'post_type',
				'menu-item-status'    => 'publish',
			)
		);
		$custom  = wp_update_nav_menu_item(
			$menu_id,
			0,
			array(
				'menu-item-title'  => 'Shop',
				'menu-item-url'    => 'http://example.org/shop',
				'menu-item-status' => 'publish',
			)
		);

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$_POST = array(
			'update-nav-menu-nonce' => wp_create_nonce( 'update-nav_menu' ),
			'lang-menu-item-title'  => array( $custom => array( 'es_ES' => 'Tienda' ) ),
		);
		lang_save_nav_menu_item_fields( $menu_id, $custom );
		lang_save_nav_menu_item_fields( $menu_id, $page );

		lang_switch_language( 'es_ES' );
		$html = wp_nav_menu(
			array(
				'menu' => $menu_id,
				'echo' => false,
			)
		);
		lang_restore_language();

		$this->assertStringContainsString( '>Hola</a>', $html );
		$this->assertStringContainsString( '>Tienda</a>', $html );
		$this->assertStringContainsString( esc_url( lang_get_post_permalink( get_post( $post_id ), 'es_ES' ) ), $html );
	}
}
