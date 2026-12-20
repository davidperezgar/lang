<?php
/**
 * Tests for term languages and translations.
 *
 * @package Lang
 */

class Test_Lang_Terms extends WP_UnitTestCase {

	/**
	 * @var int
	 */
	protected $news;

	public function set_up() {
		parent::set_up();

		update_option( 'WPLANG', '' );
		update_option( 'blog_public', '1' );
		update_option( 'lang_languages', array( 'es_ES', 'fr_FR' ) );
		$this->set_permalink_structure( '/%postname%/' );
		create_initial_taxonomies();
		flush_rewrite_rules();

		$this->news = self::factory()->category->create(
			array(
				'name' => 'News',
				'slug' => 'news',
			)
		);
	}

	public function test_translatable_taxonomies() {
		$taxonomies = lang_get_translatable_taxonomies();

		$this->assertContains( 'category', $taxonomies );
		$this->assertContains( 'post_tag', $taxonomies );
		$this->assertNotContains( 'post_format', $taxonomies );
		$this->assertNotContains( 'wp_translation_group', $taxonomies );
		$this->assertNotContains( 'nav_menu', $taxonomies );
	}

	public function test_default_language_without_meta() {
		$this->assertSame( 'en_US', lang_get_term_language( $this->news ) );
		$this->assertSame( array( 'en_US' => $this->news ), lang_get_term_translations( $this->news ) );
	}

	public function test_set_term_language() {
		$this->assertTrue( lang_set_term_language( $this->news, 'fr_FR' ) );
		$this->assertSame( 'fr_FR', lang_get_term_language( $this->news ) );

		$this->assertWPError( lang_set_term_language( $this->news, 'de_DE' ) );

		$menu = wp_create_nav_menu( 'Menu' );
		$this->assertWPError( lang_set_term_language( $menu, 'es_ES' ) );
	}

	public function test_create_term_translation() {
		$es = lang_create_term_translation( $this->news, 'es_ES', array( 'name' => 'Noticias' ) );

		$this->assertIsInt( $es );
		$this->assertSame( 'es_ES', lang_get_term_language( $es ) );
		$this->assertSame( 'news-es', get_term( $es )->slug );
		$this->assertSame(
			array(
				'en_US' => $this->news,
				'es_ES' => $es,
			),
			lang_get_term_translations( $this->news )
		);
		$this->assertSame( $this->news, lang_get_term_translation( $es, 'en_US' ) );

		$this->assertSame( 'lang_translation_exists', lang_create_term_translation( $this->news, 'es_ES' )->get_error_code() );
		$this->assertWPError( lang_set_term_language( $es, 'en_US' ) );
	}

	public function test_same_name_is_allowed() {
		$fr = lang_create_term_translation( $this->news, 'fr_FR' );

		$this->assertIsInt( $fr );
		$this->assertSame( 'News', get_term( $fr )->name );
	}

	public function test_translation_keeps_parent_in_language() {
		$child    = self::factory()->category->create( array( 'parent' => $this->news ) );
		$es       = lang_create_term_translation( $this->news, 'es_ES' );
		$child_es = lang_create_term_translation( $child, 'es_ES' );

		$this->assertSame( $es, get_term( $child_es )->parent );
	}

	public function test_set_and_unlink_translations() {
		$es = self::factory()->category->create();
		$fr = self::factory()->category->create();

		$this->assertTrue(
			lang_set_term_translations(
				array(
					'en_US' => $this->news,
					'es_ES' => $es,
					'fr_FR' => $fr,
				)
			)
		);
		$this->assertCount( 3, lang_get_term_translations( $es ) );

		lang_unlink_term_translation( $fr );
		$this->assertSame( 'fr_FR', lang_get_term_language( $fr ) );
		$this->assertSame( array( 'fr_FR' => $fr ), lang_get_term_translations( $fr ) );
		$this->assertCount( 2, lang_get_term_translations( $this->news ) );

		lang_unlink_term_translation( $es );
		$this->assertSame( '', lang_get_term_translation_group( $this->news ), 'A group left with one term is removed.' );

		$tag = self::factory()->tag->create();
		$this->assertSame(
			'lang_taxonomy_mismatch',
			lang_set_term_translations(
				array(
					'en_US' => $this->news,
					'es_ES' => $tag,
				)
			)->get_error_code()
		);
	}

	public function test_deleted_term_leaves_its_group() {
		$es = lang_create_term_translation( $this->news, 'es_ES' );
		wp_delete_term( $es, 'category' );

		$this->assertSame( '', lang_get_term_translation_group( $this->news ) );
	}

	public function test_term_lists_follow_the_current_language() {
		$es   = lang_create_term_translation( $this->news, 'es_ES', array( 'name' => 'Noticias' ) );
		$args = array(
			'taxonomy'   => 'category',
			'hide_empty' => false,
			'fields'     => 'ids',
		);

		$this->go_to( '/es/' );
		$this->assertSame( array( $es ), array_map( 'intval', get_terms( $args ) ) );

		$this->go_to( '/' );
		$ids = array_map( 'intval', get_terms( $args ) );
		$this->assertContains( $this->news, $ids );
		$this->assertContains( (int) get_option( 'default_category' ), $ids );
		$this->assertNotContains( $es, $ids );

		$this->assertCount( 3, get_terms( $args + array( 'lang' => '' ) ) );
		$this->assertSame( $es, get_term_by( 'slug', 'news-es', 'category' )->term_id, 'Lookups are not filtered.' );
	}

	public function test_term_link_and_archive() {
		$es   = lang_create_term_translation( $this->news, 'es_ES', array( 'name' => 'Noticias' ) );
		$post = self::factory()->post->create( array( 'post_category' => array( $this->news ) ) );
		$hola = lang_create_translation( $post, 'es_ES' );
		wp_publish_post( $hola );

		$this->assertSame( 'http://example.org/es/category/news-es/', get_term_link( $es ) );
		$this->assertSame( array( $es ), wp_get_post_categories( $hola ), 'The translation gets the translated category.' );

		$this->go_to( get_term_link( $es ) );
		$this->assertTrue( is_category() );
		$this->assertSame( array( $hola ), wp_list_pluck( $GLOBALS['wp_query']->posts, 'ID' ) );
		$this->assertSame( 'es_ES', lang_get_page_language() );
		$this->assertNull( lang_get_language_redirect_url() );

		$this->go_to( '/category/news-es/' );
		$this->assertSame( 'http://example.org/es/category/news-es/', lang_get_language_redirect_url() );

		$this->go_to( '/category/news/' );
		$urls = wp_list_pluck( lang_get_switcher_links(), 'url', 'locale' );
		$this->assertSame( 'http://example.org/es/category/news-es/', $urls['es_ES'] );
		$this->assertSame( 'http://example.org/fr/', $urls['fr_FR'] );
	}

	public function test_term_sitemaps() {
		$es   = lang_create_term_translation( $this->news, 'es_ES', array( 'name' => 'Noticias' ) );
		$post = self::factory()->post->create( array( 'post_category' => array( $this->news ) ) );
		wp_publish_post( lang_create_translation( $post, 'es_ES' ) );

		$this->go_to( '/es/wp-sitemap-taxonomies-category-1.xml' );
		$list = wp_sitemaps_get_server()->registry->get_provider( 'taxonomies' )->get_url_list( 1, 'category' );

		$this->assertSame( array( 'http://example.org/es/category/news-es/' ), wp_list_pluck( $list, 'loc' ) );
		$this->assertSame( 'http://example.org/category/news/', $list[0]['alternates']['en-US'] );
	}

	public function test_admin_form_links_a_new_translation() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$_POST['lang_term_language']  = 'es_ES';
		$_POST['lang_translation_of'] = (string) $this->news;
		$_POST['_wpnonce_add-tag']    = wp_create_nonce( 'add-tag' );

		$es = wp_insert_term( 'Noticias', 'category' );

		unset( $_POST['lang_term_language'], $_POST['lang_translation_of'], $_POST['_wpnonce_add-tag'] );

		$this->assertSame( $es['term_id'], lang_get_term_translation( $this->news, 'es_ES' ) );
	}

	public function test_admin_form_needs_a_nonce() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$_POST['lang_term_language'] = 'es_ES';

		$term = wp_insert_term( 'Sin nonce', 'category' );

		unset( $_POST['lang_term_language'] );

		$this->assertSame( 'en_US', lang_get_term_language( $term['term_id'] ) );
	}
}
