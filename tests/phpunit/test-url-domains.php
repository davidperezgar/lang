<?php
/**
 * Tests for the domain URL strategy.
 *
 * @package Lang
 */

class Test_Lang_Url_Domains extends WP_UnitTestCase {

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
	protected $fr;

	public function set_up() {
		parent::set_up();

		update_option( 'WPLANG', '' );
		update_option( 'lang_languages', array( 'es_ES', 'fr_FR' ) );
		update_option( 'lang_url_strategy', 'domain' );
		update_option( 'lang_domains', array( 'es_ES' => 'example.es' ) );
		$this->set_permalink_structure( '/%postname%/' );

		$this->en = self::factory()->post->create( array( 'post_name' => 'hello' ) );
		$this->es = self::factory()->post->create( array( 'post_name' => 'hola' ) );
		$this->fr = self::factory()->post->create( array( 'post_name' => 'bonjour' ) );
		lang_set_post_language( $this->es, 'es_ES' );
		lang_set_post_language( $this->fr, 'fr_FR' );
	}

	public function tear_down() {
		$_SERVER['HTTP_HOST'] = WP_TESTS_DOMAIN;
		delete_option( 'lang_url_strategy' );
		delete_option( 'lang_domains' );

		parent::tear_down();
	}

	public function test_sanitize_domain() {
		$this->assertSame( 'example.es', lang_sanitize_domain( ' Example.ES ' ) );
		$this->assertSame( 'example.es', lang_sanitize_domain( 'https://example.es/' ) );
		$this->assertSame( 'localhost:8080', lang_sanitize_domain( 'localhost:8080' ) );
		$this->assertSame( '', lang_sanitize_domain( 'not a domain' ) );
	}

	public function test_strategy_needs_a_domain() {
		$this->assertSame( 'domain', lang_get_url_strategy() );

		update_option( 'lang_domains', array() );
		$this->assertSame( 'none', lang_get_url_strategy() );

		update_option( 'lang_domains', array( 'es_ES' => WP_TESTS_DOMAIN ) );
		$this->assertSame( 'none', lang_get_url_strategy(), 'The home domain is not a language domain.' );
	}

	public function test_permalinks_use_the_domain_of_their_language() {
		$this->assertSame( 'http://example.org/hello/', get_permalink( $this->en ) );
		$this->assertSame( 'http://example.es/hola/', get_permalink( $this->es ) );
		$this->assertSame( 'http://example.org/bonjour/', get_permalink( $this->fr ), 'No domain: the home domain.' );
		$this->assertSame( 'https://example.com/hola/', lang_get_url_for_language( 'https://example.com/hola/', 'es_ES' ), 'Another site.' );
	}

	public function test_drafts_stay_on_the_home_domain() {
		$draft = self::factory()->post->create( array( 'post_status' => 'draft' ) );
		lang_set_post_language( $draft, 'es_ES' );

		$this->assertStringStartsWith( 'http://example.org/', get_permalink( $draft ) );
	}

	public function test_language_and_home_url_from_the_host() {
		$_SERVER['HTTP_HOST'] = 'example.es';

		$this->assertSame( 'es_ES', lang_get_url_language() );
		$this->assertSame( 'es_ES', lang_get_current_language() );
		$this->assertSame( 'http://example.es/', home_url( '/' ) );
		$this->assertSame( 'http://example.es/wp-json/', home_url( '/wp-json/' ), 'REST stays on the same domain.' );

		$_SERVER['HTTP_HOST'] = WP_TESTS_DOMAIN;
		$this->assertSame( '', lang_get_url_language() );
		$this->assertSame( 'http://example.org/', home_url( '/' ) );
	}

	public function test_redirects_to_the_domain_of_the_post() {
		$_SERVER['HTTP_HOST'] = WP_TESTS_DOMAIN;
		$this->go_to( '/hola/' );
		$this->assertSame( $this->es, get_queried_object_id() );
		$this->assertSame( 'http://example.es/hola/', lang_get_language_redirect_url() );

		$this->go_to( '/bonjour/' );
		$this->assertNull( lang_get_language_redirect_url(), 'No domain: no redirect.' );

		$_SERVER['HTTP_HOST'] = 'example.es';
		$this->go_to( '/hola/' );
		$this->assertNull( lang_get_language_redirect_url() );

		$this->go_to( '/hello/' );
		$this->assertSame( 'http://example.org/hello/', lang_get_language_redirect_url() );
	}

	public function test_language_domains_are_safe_redirects() {
		$this->assertSame( 'http://example.es/hola/', wp_validate_redirect( 'http://example.es/hola/' ) );
		$this->assertSame( '', wp_validate_redirect( 'http://example.net/' ) );

		$_SERVER['HTTP_HOST'] = 'example.es';
		$this->assertSame( 'http://example.org/hello/', wp_validate_redirect( 'http://example.org/hello/' ), 'From a language domain to the site address.' );
	}
}
