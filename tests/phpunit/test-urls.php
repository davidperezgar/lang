<?php
/**
 * Tests for the language in URLs.
 *
 * @package Lang
 */

class Test_Lang_Urls extends Lang_TestCase {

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

		update_option( 'lang_languages', array( 'es_ES', 'pt_PT', 'pt_BR' ) );
		update_option( 'lang_url_strategy', 'directory' );
		$this->set_permalink_structure( '/%postname%/' );
		lang_register_translation_meta();

		$this->both = $this->create_translated_post();
		$this->only = self::factory()->post->create( array( 'post_title' => 'Only' ) );
	}

	public function tear_down() {
		$_SERVER['REQUEST_URI'] = '';
		$_SERVER['HTTP_HOST']   = WP_TESTS_DOMAIN;
		unset( $_GET['lang'], $_GET['preview'] );

		parent::tear_down();
	}

	/**
	 * Visits a URL and returns where it redirects to.
	 *
	 * @param string $path Path.
	 * @return string|null
	 */
	private function get_redirect( $path ) {
		restore_previous_locale();
		// Only a full URL fills $_GET.
		$this->go_to( 0 === strpos( $path, 'http' ) ? $path : get_option( 'home' ) . $path );

		return lang_get_language_redirect_url();
	}

	public function test_language_slugs() {
		$this->assertSame(
			array(
				'es'    => 'es_ES',
				'pt-pt' => 'pt_PT',
				'pt-br' => 'pt_BR',
			),
			lang_get_language_slugs(),
			'The default language has no prefix, and two languages share a code.'
		);
	}

	public function test_strategy_needs_pretty_permalinks() {
		$this->assertSame( 'directory', lang_get_url_strategy() );

		$this->set_permalink_structure( '' );
		$this->assertSame( 'none', lang_get_url_strategy() );

		$this->set_permalink_structure( '/index.php/%postname%/' );
		$this->assertSame( 'none', lang_get_url_strategy() );
	}

	public function test_url_for_language() {
		$home = untrailingslashit( home_url() );

		$this->assertSame( $home . '/es/hello/', lang_get_url_for_language( $home . '/hello/', 'es_ES' ) );
		$this->assertSame( $home . '/hello/', lang_get_url_for_language( $home . '/es/hello/', 'en_US' ) );
		$this->assertSame( $home . '/pt-br/hello/', lang_get_url_for_language( $home . '/es/hello/', 'pt_BR' ) );
		$this->assertSame( $home . '/es/', lang_get_url_for_language( $home . '/', 'es_ES' ) );
		$this->assertSame( $home . '/es/', lang_get_url_for_language( $home, 'es_ES' ) );
		$this->assertSame( $home . '/', lang_get_url_for_language( $home . '/es/', 'en_US' ) );
		$this->assertSame( $home . '/es/?s=hola', lang_get_url_for_language( $home . '/?s=hola&lang=ca', 'es_ES' ) );
		$this->assertSame( $home . '/espana/', lang_get_url_for_language( $home . '/espana/', 'en_US' ), 'A path that starts like a slug.' );
		$this->assertSame( 'https://example.com/hello/', lang_get_url_for_language( 'https://example.com/hello/', 'es_ES' ), 'Another site.' );
		$this->assertSame( $home . '/hello/', lang_get_url_for_language( $home . '/hello/', 'fr_FR' ), 'Not a site language.' );
	}

	public function test_permalinks() {
		$home = get_option( 'home' );

		$this->assertSame( $home . '/hello/', get_permalink( $this->both ) );
		$this->assertSame( $home . '/es/hola/', lang_get_post_permalink( $this->both, 'es_ES' ) );
		$this->assertSame( $home . '/only/', lang_get_post_permalink( $this->only, 'es_ES' ) );

		update_option( 'lang_url_prefix_default', true );
		$this->assertSame( $home . '/en/hello/', lang_get_post_permalink( $this->both, 'en_US' ) );
	}

	public function test_language_from_the_url() {
		$_SERVER['REQUEST_URI'] = '/es/hola/';
		$this->assertSame( 'es_ES', lang_get_current_language() );
		$this->assertSame( get_option( 'home' ) . '/es/', home_url( '/' ) );
		$this->assertSame( get_option( 'home' ) . '/wp-json/', home_url( '/wp-json/' ), 'REST URLs keep no prefix.' );

		$_SERVER['REQUEST_URI'] = '/es';
		$this->assertSame( 'es_ES', lang_get_url_language() );

		$_SERVER['REQUEST_URI'] = '/espana/';
		$this->assertSame( '', lang_get_url_language() );
		$this->assertSame( 'en_US', lang_get_current_language() );
	}

	public function test_routing_under_a_prefix() {
		$this->go_to( '/es/hola/' );

		$this->assertTrue( is_single( $this->both ) );
		$this->assertSame( 'es_ES', get_locale() );
		$this->assertSame( 'Hola', get_the_title( $this->both ) );

		create_initial_taxonomies();
		flush_rewrite_rules();
		$category = self::factory()->category->create( array( 'slug' => 'news' ) );
		wp_set_post_categories( $this->both, array( $category ) );
		wp_set_post_categories( $this->only, array( $category ) );

		$this->go_to( '/es/category/news/' );
		$this->assertTrue( is_category( $category ) );
		$this->assertSame( array( $this->both ), wp_list_pluck( $GLOBALS['wp_query']->posts, 'ID' ) );
		$this->assertSame( get_option( 'home' ) . '/es/category/news/', get_category_link( $category ) );

		$this->go_to( '/es/' );
		$this->assertTrue( is_home() );
		$this->assertSame( array( $this->both ), wp_list_pluck( $GLOBALS['wp_query']->posts, 'ID' ) );
	}

	public function test_redirects_to_the_language_that_the_post_has() {
		$home = get_option( 'home' );

		$this->assertSame( $home . '/only/?a=b', $this->get_redirect( '/es/only/?a=b' ) );
		$this->assertSame( $home . '/es/hola/', $this->get_redirect( '/hola/' ), 'The slug of another language.' );
		$this->assertSame( $home . '/es/hola/', $this->get_redirect( '/hello/?lang=es-ES' ) );
		$this->assertSame( $home . '/es/hola/?a=b', $this->get_redirect( '/es/hello/?a=b' ), 'The source slug.' );
		$this->assertNull( $this->get_redirect( '/es/hola/' ) );
		$this->assertNull( $this->get_redirect( '/hello/' ) );
		$this->assertNull( $this->get_redirect( '/es/' ) );
		$this->assertNull( $this->get_redirect( '/nothing/' ) );

		update_option( 'lang_url_prefix_default', true );
		$this->assertSame( $home . '/en/hello/', $this->get_redirect( '/hello/' ) );
		$this->assertSame( $home . '/en/', $this->get_redirect( '/' ) );
		$this->assertNull( $this->get_redirect( '/en/hello/' ) );
		$this->assertTrue( is_single( $this->both ) );
	}

	public function test_untranslated_front_page_stays_in_its_language() {
		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $page );

		$this->assertNull( $this->get_redirect( '/es/' ) );
		$this->assertTrue( is_front_page() );
	}

	public function test_preview_with_a_parameter() {
		lang_set_translation_status( $this->both, 'es_ES', 'draft' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$this->assertNull( $this->get_redirect( lang_get_translation_preview_link( $this->both, 'es_ES' ) ) );
		$this->assertTrue( is_single( $this->both ) );
		$this->assertSame( 'Hola', get_the_title( $this->both ) );
	}

	public function test_domains() {
		update_option( 'lang_url_strategy', 'domain' );
		$this->assertSame( 'none', lang_get_url_strategy(), 'There are no domains yet.' );

		update_option(
			'lang_domains',
			array(
				'es_ES' => 'https://Example.es/',
				'pt_PT' => WP_TESTS_DOMAIN,
			)
		);
		$this->assertSame( array( 'es_ES' => 'example.es' ), lang_get_language_domains(), 'The home domain is not a language domain.' );
		$this->assertSame( 'http://example.es/hola/', lang_get_post_permalink( $this->both, 'es_ES' ) );
		$this->assertSame( 'http://example.org/only/', lang_get_post_permalink( $this->only, 'es_ES' ) );
		$this->assertSame( 'https://example.com/hola/', lang_get_url_for_language( 'https://example.com/hola/', 'es_ES' ) );
		$this->assertSame( 'http://example.es/hola/', $this->get_redirect( '/hola/' ) );

		$_SERVER['HTTP_HOST'] = 'example.es';
		$this->assertSame( 'es_ES', lang_get_current_language() );
		$this->assertSame( 'http://example.es/wp-json/', home_url( '/wp-json/' ), 'REST stays on the same domain.' );
		$this->assertSame( 'http://example.org/hello/', wp_validate_redirect( 'http://example.org/hello/' ) );
		$this->assertSame( '', wp_validate_redirect( 'http://example.net/' ) );
	}

	public function test_sanitize_domain() {
		$this->assertSame( 'example.es', lang_sanitize_domain( ' Example.ES ' ) );
		$this->assertSame( 'localhost:8080', lang_sanitize_domain( 'localhost:8080' ) );
		$this->assertSame( '', lang_sanitize_domain( 'not a domain' ) );
	}

	public function test_switching_language_changes_urls_and_fires_an_action() {
		$switches = array();
		$listener = static function ( $locale, $previous ) use ( &$switches ) {
			$switches[] = "$previous>$locale";
		};

		add_action( 'lang_language_switched', $listener, 10, 2 );
		lang_switch_language( 'es_ES' );
		$this->assertSame( get_option( 'home' ) . '/es/', home_url( '/' ) );
		lang_restore_language();
		lang_restore_language();
		remove_action( 'lang_language_switched', $listener );

		$this->assertSame( array( 'en_US>es_ES', 'es_ES>en_US' ), $switches );
	}
}
