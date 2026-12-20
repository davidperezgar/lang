<?php
/**
 * Tests for the language in URLs.
 *
 * @package Lang
 */

class Test_Lang_Urls extends WP_UnitTestCase {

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
		update_option( 'lang_languages', array( 'es_ES', 'pt_PT', 'pt_BR' ) );
		$this->set_permalink_structure( '/%postname%/' );

		$this->en = self::factory()->post->create( array( 'post_name' => 'hello' ) );
		$this->es = self::factory()->post->create( array( 'post_name' => 'hola' ) );
		lang_set_post_language( $this->es, 'es_ES' );
	}

	public function tear_down() {
		$_SERVER['REQUEST_URI'] = '';
		delete_option( 'lang_url_strategy' );
		delete_option( 'lang_url_prefix_default' );

		parent::tear_down();
	}

	public function test_language_slugs() {
		$this->assertSame( 'es', lang_get_language_slug( 'es_ES' ) );
		$this->assertSame( 'pt-pt', lang_get_language_slug( 'pt_PT' ), 'Two languages share the code.' );
		$this->assertSame( 'pt-br', lang_get_language_slug( 'pt_BR' ) );
		$this->assertSame(
			array(
				'es'    => 'es_ES',
				'pt-pt' => 'pt_PT',
				'pt-br' => 'pt_BR',
			),
			lang_get_language_slugs(),
			'The default language has no prefix.'
		);
	}

	public function test_strategy_needs_pretty_permalinks() {
		$this->assertSame( 'directory', lang_get_url_strategy() );

		$this->set_permalink_structure( '' );
		$this->assertSame( 'none', lang_get_url_strategy() );

		$this->set_permalink_structure( '/index.php/%postname%/' );
		$this->assertSame( 'none', lang_get_url_strategy() );

		$this->set_permalink_structure( '/%postname%/' );
		update_option( 'lang_url_strategy', 'none' );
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
		$this->assertSame( $home . '/es/?s=hola', lang_get_url_for_language( $home . '/?s=hola', 'es_ES' ) );
		$this->assertSame( $home . '/espana/', lang_get_url_for_language( $home . '/espana/', 'en_US' ), 'A path that starts like a slug.' );
		$this->assertSame( 'https://example.com/hello/', lang_get_url_for_language( 'https://example.com/hello/', 'es_ES' ), 'Another site.' );
		$this->assertSame( $home . '/hello/', lang_get_url_for_language( $home . '/hello/', 'fr_FR' ), 'Not a site language.' );
	}

	public function test_permalinks_have_the_prefix_of_their_language() {
		$home = untrailingslashit( home_url() );

		$this->assertSame( $home . '/hello/', get_permalink( $this->en ) );
		$this->assertSame( $home . '/es/hola/', get_permalink( $this->es ) );

		update_option( 'lang_url_prefix_default', true );
		$this->assertSame( $home . '/en/hello/', get_permalink( $this->en ) );

		update_option( 'lang_url_strategy', 'none' );
		$this->assertSame( $home . '/hola/', get_permalink( $this->es ) );
	}

	public function test_language_from_the_url() {
		$_SERVER['REQUEST_URI'] = '/es/hola/';
		$this->assertSame( 'es_ES', lang_get_url_language() );
		$this->assertSame( 'es_ES', lang_get_current_language() );

		$_SERVER['REQUEST_URI'] = '/es';
		$this->assertSame( 'es_ES', lang_get_url_language() );

		$_SERVER['REQUEST_URI'] = '/espana/';
		$this->assertSame( '', lang_get_url_language() );
		$this->assertSame( 'en_US', lang_get_current_language() );

		$_SERVER['REQUEST_URI'] = '/fr/';
		$this->assertSame( '', lang_get_url_language(), 'Not a site language.' );
	}

	public function test_home_url_has_the_prefix_of_the_request() {
		$_SERVER['REQUEST_URI'] = '/es/hola/';

		$this->assertSame( untrailingslashit( get_option( 'home' ) ) . '/es/', home_url( '/' ) );
		$this->assertSame( get_option( 'home' ) . '/wp-json/', home_url( '/wp-json/' ), 'REST URLs keep no prefix.' );
	}

	public function test_routing_under_a_prefix() {
		$this->go_to( '/es/hola/' );

		$this->assertTrue( is_singular() );
		$this->assertSame( $this->es, get_queried_object_id() );
		$this->assertSame( 'es_ES', get_locale() );
	}

	public function test_home_of_a_language_lists_that_language() {
		$this->go_to( '/es/' );

		$this->assertTrue( is_home() );
		$this->assertSame( array( $this->es ), wp_list_pluck( $GLOBALS['wp_query']->posts, 'ID' ) );
	}

	public function test_redirects_to_the_language_of_the_post() {
		$home = untrailingslashit( get_option( 'home' ) );

		$this->go_to( '/es/hello/' );
		$this->assertSame( $this->en, get_queried_object_id() );
		$this->assertSame( $home . '/hello/', lang_get_language_redirect_url() );

		$this->go_to( '/hola/' );
		$this->assertSame( $home . '/es/hola/', lang_get_language_redirect_url() );

		$this->go_to( '/es/hola/' );
		$this->assertNull( lang_get_language_redirect_url() );

		$this->go_to( '/hello/' );
		$this->assertNull( lang_get_language_redirect_url() );

		update_option( 'lang_url_prefix_default', true );
		$this->go_to( '/hello/' );
		$this->assertSame( $home . '/en/hello/', lang_get_language_redirect_url() );

		$this->go_to( '/en/hello/' );
		$this->assertSame( $this->en, get_queried_object_id() );
		$this->assertNull( lang_get_language_redirect_url() );
	}
}
