<?php
/**
 * Tests for queries, permalinks and what the front end shows.
 *
 * @package Lang
 */

class Test_Lang_Frontend extends Lang_TestCase {

	const CONTENT = '<!-- wp:paragraph --><p>Hello world</p><!-- /wp:paragraph -->';

	public function set_up() {
		parent::set_up();
		$this->set_permalink_structure( '/%postname%/' );
	}

	public function test_query_by_language() {
		$both    = $this->create_translated_post( array( 'post_date' => '2026-01-01 00:00:00' ) );
		$english = self::factory()->post->create( array( 'post_date' => '2026-02-01 00:00:00' ) );
		$spanish = self::factory()->post->create( array( 'post_date' => '2026-03-01 00:00:00' ) );
		lang_set_post_language( $spanish, 'es_ES' );

		$this->assertSame( array( $spanish, $both ), $this->query( 'es_ES' ) );
		$this->assertSame( array( $spanish, $both ), $this->query( 'es-ES' ) );
		$this->assertSame( array( $english, $both ), $this->query( 'en_US' ) );
		$this->assertSame( array( $spanish, $english, $both ), $this->query( 'en_US,es_ES' ), 'Each post once.' );
		$this->assertSame( array( $spanish, $english, $both ), $this->query( 'all' ) );
		$this->assertSame( array(), $this->query( 'ca' ) );
		$this->assertSame( array(), $this->query( 'nope' ) );
		$this->assertSame( array( $both, $spanish ), $this->query( 'es_ES', array( 'order' => 'ASC' ) ) );
		$this->assertSame(
			array( $spanish ),
			$this->query(
				'es_ES',
				array(
					'date_query' => array(
						array(
							'after'  => '2026-02-15',
							'column' => 'post_date_gmt',
						),
					),
				)
			)
		);
	}

	public function test_posts_not_indexed_yet_are_in_the_fallback_language() {
		$post_id = self::factory()->post->create();
		lang_empty_index();

		$this->assertSame( array( $post_id ), $this->query( 'en_US' ) );
		$this->assertSame( array(), $this->query( 'es_ES' ) );
	}

	public function test_permalinks() {
		$post_id = $this->create_translated_post();

		$this->assertSame( home_url( '/hello/' ), get_permalink( $post_id ) );
		$this->assertSame( home_url( '/hola/?lang=es-ES' ), lang_get_post_permalink( $post_id, 'es_ES' ) );
		$this->assertSame( home_url( '/hello/' ), lang_get_post_permalink( $post_id, 'ca' ), 'Not translated: the source.' );
	}

	public function test_translated_slug_opens_the_post() {
		$post_id = $this->create_translated_post(
			array(
				'post_content' => self::CONTENT,
				'post_excerpt' => '',
			),
			array( 'content' => str_replace( 'Hello world', 'Hola mundo', self::CONTENT ) )
		);

		$this->visit( '/hola/?lang=es-ES' );

		$this->assertTrue( is_single( $post_id ) );
		$this->assertSame( 'Hola', get_the_title( $post_id ) );
		$this->assertStringContainsString( 'Hola mundo', apply_filters( 'the_content', get_post( $post_id )->post_content ) );
		$this->assertStringNotContainsString( 'Hello', apply_filters( 'the_content', get_post( $post_id )->post_content ) );
		$this->assertSame( 'Hola mundo', trim( wp_strip_all_tags( get_the_excerpt( $post_id ) ) ) );
		$this->assertStringContainsString( 'lang="es-ES"', get_language_attributes() );

		$links = get_echo( 'lang_print_hreflang_links' );
		$this->assertStringContainsString( 'hreflang="en-US" href="' . home_url( '/hello/' ) . '"', $links );
		$this->assertStringContainsString( 'hreflang="es-ES" href="' . home_url( '/hola/?lang=es-ES' ) . '"', $links );

		$this->visit( '/hello/' );
		$this->assertTrue( is_single( $post_id ) );
		$this->assertSame( 'Hello', get_the_title( $post_id ) );
		$this->assertSame( 'Hello world', trim( wp_strip_all_tags( get_the_excerpt( $post_id ) ) ) );

		$this->visit( '/hola/' );
		$this->assertTrue( is_404(), 'The slug belongs to another language.' );
	}

	public function test_page_paths_are_translated() {
		$parent = $this->create_translated_post(
			array(
				'post_type'  => 'page',
				'post_title' => 'Company',
			),
			array( 'title' => 'Empresa' )
		);
		$child  = $this->create_translated_post(
			array(
				'post_type'   => 'page',
				'post_title'  => 'Team',
				'post_parent' => $parent,
			),
			array( 'title' => 'Equipo' )
		);

		$this->assertSame( home_url( '/empresa/equipo/?lang=es-ES' ), lang_get_post_permalink( $child, 'es_ES' ) );

		$this->visit( '/empresa/equipo/?lang=es-ES' );
		$this->assertTrue( is_page( $child ) );

		$this->visit( '/empresa/?lang=es-ES' );
		$this->assertTrue( is_page( $parent ) );

		$this->visit( '/equipo/?lang=es-ES' );
		$this->assertTrue( is_404() );
	}

	public function test_custom_post_type_slugs_are_translated() {
		register_post_type(
			'book',
			array(
				'public'       => true,
				'show_in_rest' => true,
				'supports'     => array( 'title', 'editor', 'custom-fields' ),
			)
		);
		lang_register_translation_meta();
		flush_rewrite_rules();
		$book = $this->create_translated_post( array( 'post_type' => 'book' ) );

		$this->assertSame( home_url( '/book/hola/?lang=es-ES' ), lang_get_post_permalink( $book, 'es_ES' ) );
		$this->visit( '/book/hola/?lang=es-ES' );
		$this->assertTrue( is_singular( 'book' ) );
		$this->assertSame( $book, get_queried_object_id() );
	}

	public function test_home_lists_the_current_language() {
		$both    = $this->create_translated_post();
		$english = self::factory()->post->create();
		update_option( 'sticky_posts', array( $english ) );

		$this->visit( '/?lang=es-ES' );
		$this->assertTrue( is_home() );
		$this->assertSame( array( $both ), wp_list_pluck( $GLOBALS['wp_query']->posts, 'ID' ) );

		$this->visit( '/' );
		$this->assertSame( $english, $GLOBALS['wp_query']->posts[0]->ID );
		$this->assertCount( 2, $GLOBALS['wp_query']->posts );
	}

	public function test_static_front_page_in_another_language() {
		$page = $this->create_translated_post( array( 'post_type' => 'page' ) );
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $page );

		$this->visit( '/?lang=es-ES' );
		$this->assertTrue( is_front_page() );
		$this->assertSame( home_url( '/?lang=es-ES' ), get_permalink( $page ) );
	}

	public function test_admin_shows_the_source() {
		$post_id = $this->create_translated_post();
		set_current_screen( 'edit-post' );
		$_GET['lang'] = 'es-ES';

		$title = get_the_title( $post_id );
		unset( $_GET['lang'] );
		set_current_screen( 'front' );

		$this->assertSame( 'Hello', $title );
	}

	public function test_untranslated_post_falls_back() {
		$post_id = $this->create_translated_post( array( 'post_status' => 'private' ), array( 'excerpt' => '' ) );

		lang_switch_language( 'es_ES' );
		$this->assertSame( 'Private: Hola', get_the_title( $post_id ) );
		lang_switch_language( 'ca' );
		$this->assertSame( 'Private: Hello', get_the_title( $post_id ) );
		lang_restore_language();
		$this->assertSame( 'es_ES', lang_get_current_language() );
	}

	/**
	 * Visits a URL and runs the main query.
	 *
	 * @param string $path Path with the query.
	 */
	private function visit( $path ) {
		restore_previous_locale();
		$this->go_to( home_url( $path ) );
	}

	/**
	 * Runs a query for posts in a language.
	 *
	 * @param string $lang Value of `lang`.
	 * @param array  $args More query vars.
	 * @return int[]
	 */
	private function query( $lang, $args = array() ) {
		$query = new WP_Query(
			array_merge(
				array(
					'post_type' => 'post',
					'lang'      => $lang,
					'fields'    => 'ids',
				),
				$args
			)
		);

		$this->assertSame( count( $query->posts ), (int) $query->found_posts );

		return $query->posts;
	}
}
