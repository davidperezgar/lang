<?php
/**
 * Tests for the translations of terms.
 *
 * @package Lang
 */

class Test_Lang_Terms extends Lang_TestCase {

	/**
	 * @var int
	 */
	protected $news;

	/**
	 * @var int
	 */
	protected $local;

	public function set_up() {
		parent::set_up();

		update_option( 'lang_url_strategy', 'directory' );
		update_option( 'lang_index_complete', 1 );
		$this->set_permalink_structure( '/%postname%/' );
		create_initial_taxonomies();
		flush_rewrite_rules();

		$this->news  = self::factory()->category->create(
			array(
				'name'        => 'News',
				'slug'        => 'news',
				'description' => 'All the news',
			)
		);
		$this->local = self::factory()->category->create(
			array(
				'name'   => 'Local',
				'slug'   => 'local',
				'parent' => $this->news,
			)
		);

		lang_update_term_translation(
			$this->news,
			'es_ES',
			array(
				'name'        => 'Noticias & más',
				'slug'        => 'noticias',
				'description' => "Todo lo de 'hoy'",
			)
		);
	}

	public function tear_down() {
		$_SERVER['REQUEST_URI'] = '';
		unset( $_GET['lang'] );

		parent::tear_down();
	}

	public function test_translation_fields() {
		$this->assertSame( 'en_US', lang_get_term_language( $this->news ) );
		$this->assertSame(
			array(
				'name'        => 'Noticias &amp; más',
				'slug'        => 'noticias',
				'description' => "Todo lo de 'hoy'",
			),
			lang_get_term_translation( $this->news, 'es_ES' )
		);
		$this->assertSame( array( 'en_US', 'es_ES' ), array_keys( lang_get_term_translations( $this->news ) ) );
		$this->assertNull( lang_get_term_translation( $this->news, 'ca' ) );

		$this->assertWPError( lang_update_term_translation( $this->news, 'en_US', array( 'name' => 'x' ) ) );
		$this->assertWPError( lang_update_term_translation( $this->news, 'fr_FR', array( 'name' => 'x' ) ) );
		$this->assertWPError( lang_set_term_language( $this->news, 'es_ES' ), 'It has a translation in that language.' );

		lang_delete_term_translation( $this->news, 'es_ES' );
		$this->assertNull( lang_get_term_translation( $this->news, 'es_ES' ) );
		$this->assertTrue( lang_set_term_language( $this->news, 'es_ES' ) );
		$this->assertSame( 'es_ES', lang_get_term_language( $this->news ) );
	}

	public function test_slugs_are_unique_in_their_language() {
		lang_update_term_translation( $this->local, 'es_ES', array( 'name' => 'Noticias' ) );
		$this->assertSame( 'noticias-2', lang_get_term_translation( $this->local, 'es_ES' )['slug'] );

		lang_update_term_translation( $this->local, 'ca', array( 'name' => 'News' ) );
		$this->assertSame( 'news-2', lang_get_term_translation( $this->local, 'ca' )['slug'], 'The other term has its source slug in Catalan.' );

		lang_update_term_translation( $this->local, 'es_ES', array( 'slug' => 'news' ) );
		$this->assertSame( 'news', lang_get_term_translation( $this->local, 'es_ES' )['slug'], 'Free in Spanish.' );
	}

	public function test_names_follow_the_language() {
		$this->assertSame( 'News', get_term( $this->news )->name );

		lang_switch_language( 'es_ES' );
		$term = get_term( $this->news );
		$this->assertSame( 'Noticias &amp; más', $term->name );
		$this->assertSame( 'news', $term->slug );
		$this->assertSame( 'Local', get_term( $this->local )->name );
		$names = get_terms(
			array(
				'taxonomy'   => 'category',
				'include'    => array( $this->news ),
				'hide_empty' => false,
				'fields'     => 'id=>name',
			)
		);
		$this->assertSame( 'Noticias &amp; más', $names[ $this->news ] );

		lang_switch_language( 'ca' );
		$this->assertSame( 'News', get_term( $term )->name, 'Not the name in the previous language.' );
		lang_restore_language();
		lang_restore_language();
	}

	public function test_update_in_another_language_keeps_the_source() {
		lang_switch_language( 'es_ES' );
		wp_update_term( $this->news, 'category', array( 'slug' => 'the-news' ) );
		lang_restore_language();

		$term = lang_get_source_term( $this->news );
		$this->assertSame( array( 'News', 'the-news', 'All the news' ), array( $term->name, $term->slug, $term->description ) );
	}

	public function test_links() {
		$this->assertSame( 'http://example.org/category/news/', lang_get_term_permalink( $this->news, 'en_US' ) );
		$this->assertSame( 'http://example.org/es/category/noticias/', lang_get_term_permalink( $this->news, 'es_ES' ) );
		$this->assertSame( 'http://example.org/es/category/noticias/local/', lang_get_term_permalink( $this->local, 'es_ES' ) );

		$this->set_permalink_structure( '/%category%/%postname%/' );
		$post_id = $this->create_translated_post( array( 'post_category' => array( $this->local ) ) );
		$this->assertSame( 'http://example.org/es/noticias/local/hola/', lang_get_post_permalink( get_post( $post_id ), 'es_ES' ) );
		$this->assertSame( 'http://example.org/news/local/hello/', get_permalink( $post_id ) );
	}

	public function test_archives() {
		$post_id = $this->create_translated_post( array( 'post_category' => array( $this->local ) ) );
		self::factory()->post->create( array( 'post_category' => array( $this->news ) ) );

		$this->go_to( 'http://example.org/es/category/noticias/local/' );
		$this->assertTrue( is_category( 'local' ) );
		$this->assertSame( array( $post_id ), wp_list_pluck( $GLOBALS['wp_query']->posts, 'ID' ) );

		$this->go_to( 'http://example.org/es/category/noticias/' );
		$this->assertTrue( is_category( 'news' ) );
		$this->assertSame( array( $post_id ), wp_list_pluck( $GLOBALS['wp_query']->posts, 'ID' ) );
		$this->assertSame( 'Noticias &amp; más', single_term_title( '', false ) );
		$this->assertNull( lang_get_language_redirect_url() );
		$links = array(
			'en_US' => 'http://example.org/category/news/',
			'es_ES' => 'http://example.org/es/category/noticias/',
		);
		$this->assertSame( $links, lang_get_alternate_urls(), 'Without Catalan, as it has no posts.' );
		$this->assertSame( $links, wp_list_pluck( lang_get_switcher_links( array( 'hide_untranslated' => true ) ), 'url', 'locale' ) );

		$this->go_to( 'http://example.org/es/category/news/' );
		$this->assertSame( 'http://example.org/es/category/noticias/', lang_get_language_redirect_url(), 'The source slug.' );

		$this->go_to( 'http://example.org/category/noticias/' );
		$this->assertTrue( is_404() );
		$this->assertSame( 'http://example.org/es/category/noticias/', lang_get_language_redirect_url(), 'The slug of another language.' );
	}

	public function test_sitemap() {
		$this->create_translated_post( array( 'post_category' => array( $this->news ) ) );
		self::factory()->post->create( array( 'post_category' => array( $this->local ) ) );
		wp_update_term_count_now( array( get_term( $this->news )->term_taxonomy_id, get_term( $this->local )->term_taxonomy_id ), 'category' );
		wp_sitemaps_get_server();

		lang_switch_language( 'es_ES' );
		$entries = ( new WP_Sitemaps_Taxonomies() )->get_url_list( 1, 'category' );
		lang_restore_language();

		$this->assertSame( array( 'http://example.org/es/category/noticias/' ), wp_list_pluck( $entries, 'loc' ) );
		$this->assertSame( 'http://example.org/category/news/', $entries[0]['alternates']['en-US'] );
	}

	public function test_rest() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$request = new WP_REST_Request( 'POST', '/wp/v2/categories/' . $this->news );
		$request->set_body_params(
			array(
				'translations' => array(
					'es_ES' => null,
					'ca'    => array( 'name' => 'Notícies' ),
				),
			)
		);
		$data = (array) rest_do_request( $request )->get_data()['translations'];

		$this->assertSame( array( 'en_US', 'ca' ), array_keys( $data ) );
		$this->assertSame( 'noticies', $data['ca']['slug'] );
		$this->assertSame( 'http://example.org/ca/category/noticies/', $data['ca']['link'] );
	}

	public function test_admin_form() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		ob_start();
		lang_render_term_fields( get_term( $this->news ) );
		$html = ob_get_clean();
		$this->assertStringContainsString( 'value="noticias"', $html );
		$this->assertStringNotContainsString( 'lang_term[en_US]', $html );

		$_POST = array(
			'tag_ID'             => $this->news,
			'_wpnonce'           => wp_create_nonce( 'update-tag_' . $this->news ),
			'lang_term_language' => 'en_US',
			'lang_term'          => wp_slash( array( 'es_ES' => array( 'name' => "L'actualidad" ) ) ),
		);
		wp_update_term( $this->news, 'category' );
		$_POST = array();

		$this->assertSame( "L'actualidad", lang_get_term_translation( $this->news, 'es_ES' )['name'] );
		$this->assertStringContainsString( 'es-ES', lang_render_term_languages_column( '', 'lang_languages', $this->news ) );
	}

	public function test_new_terms_have_the_default_language() {
		update_option( 'lang_fallback_language', 'en_US' );
		update_option( 'lang_default_language', 'es_ES' );
		$term_id = self::factory()->tag->create( array( 'name' => 'Playa' ) );

		$this->assertSame( 'es_ES', lang_get_term_language( $term_id ) );
		$this->assertSame( 'en_US', lang_get_term_language( $this->news ) );
	}
}
