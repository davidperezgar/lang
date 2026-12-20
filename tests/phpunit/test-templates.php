<?php
/**
 * Tests for translated navigation menus, templates, template parts and synced patterns.
 *
 * @package Lang
 */

class Test_Lang_Templates extends WP_UnitTestCase {

	/**
	 * @var int
	 */
	protected $post;

	/**
	 * @var int
	 */
	protected $post_es;

	public function set_up() {
		parent::set_up();

		update_option( 'WPLANG', '' );
		update_option( 'lang_languages', array( 'es_ES' ) );
		$this->set_permalink_structure( '/%postname%/' );

		$this->post    = self::factory()->post->create( array( 'post_name' => 'hello' ) );
		$this->post_es = lang_create_translation( $this->post, 'es_ES' );
		wp_update_post(
			array(
				'ID'          => $this->post_es,
				'post_name'   => 'hola',
				'post_status' => 'publish',
			)
		);
	}

	/**
	 * Creates a published post of a site editor post type and its Spanish translation.
	 *
	 * @param string $post_type Post type.
	 * @param array  $args      Post data of the source.
	 * @param string $content   Content of the translation.
	 * @return int[] Source and translation IDs.
	 */
	private function create_pair( $post_type, array $args, $content ) {
		$source = self::factory()->post->create(
			$args + array(
				'post_type'   => $post_type,
				'post_status' => 'publish',
			)
		);

		if ( in_array( $post_type, array( 'wp_template', 'wp_template_part' ), true ) ) {
			wp_set_object_terms( $source, get_stylesheet(), 'wp_theme' );
		}

		$es = lang_create_translation( $source, 'es_ES' );
		wp_update_post(
			array(
				'ID'           => $es,
				'post_content' => $content,
				'post_status'  => 'publish',
			)
		);

		return array( $source, $es );
	}

	public function test_site_post_types_are_translatable() {
		foreach ( array( 'wp_block', 'wp_navigation', 'wp_template', 'wp_template_part' ) as $post_type ) {
			$this->assertTrue( lang_is_translatable_post_type( $post_type ), $post_type );
		}
	}

	public function test_synced_pattern_follows_the_page() {
		list( $block, $block_es ) = $this->create_pair( 'wp_block', array( 'post_content' => '<!-- wp:paragraph --><p>Hello pattern</p><!-- /wp:paragraph -->' ), '<!-- wp:paragraph --><p>Hola patrón</p><!-- /wp:paragraph -->' );
		$markup                   = '<!-- wp:block {"ref":' . $block . '} /-->';

		$this->go_to( '/es/hola/' );
		$this->assertStringContainsString( 'Hola patrón', do_blocks( $markup ) );

		$this->go_to( '/hello/' );
		$this->assertStringContainsString( 'Hello pattern', do_blocks( $markup ) );
	}

	public function test_navigation_ref_follows_the_page() {
		list( $nav, $nav_es ) = $this->create_pair( 'wp_navigation', array( 'post_content' => '' ), '' );

		$this->go_to( '/es/hola/' );
		$block = lang_render_block_data_language(
			array(
				'blockName' => 'core/navigation',
				'attrs'     => array( 'ref' => $nav ),
			)
		);
		$this->assertSame( $nav_es, $block['attrs']['ref'] );
	}

	public function test_unpublished_translation_is_not_used() {
		list( $block, $block_es ) = $this->create_pair( 'wp_block', array( 'post_content' => 'Hello' ), 'Hola' );
		wp_update_post(
			array(
				'ID'          => $block_es,
				'post_status' => 'draft',
			)
		);

		$this->go_to( '/es/hola/' );
		$this->assertNull( lang_get_page_language_version( $block ) );
	}

	public function test_template_part_slug_follows_the_page() {
		list( $part, $part_es ) = $this->create_pair(
			'wp_template_part',
			array(
				'post_name'    => 'header',
				'post_content' => '<!-- wp:paragraph --><p>Header</p><!-- /wp:paragraph -->',
			),
			'<!-- wp:paragraph --><p>Cabecera</p><!-- /wp:paragraph -->'
		);

		$this->assertSame( 'header-es', get_post_field( 'post_name', $part_es ) );
		$this->assertSame( array( get_stylesheet() ), wp_get_object_terms( $part_es, 'wp_theme', array( 'fields' => 'names' ) ) );

		$this->go_to( '/es/hola/' );
		$this->assertStringContainsString( 'Cabecera', do_blocks( '<!-- wp:template-part {"slug":"header"} /-->' ) );

		$this->go_to( '/hello/' );
		$this->assertStringContainsString( '>Header</p>', do_blocks( '<!-- wp:template-part {"slug":"header"} /-->' ) );
	}

	public function test_template_content_follows_the_page() {
		list( $template, $template_es ) = $this->create_pair(
			'wp_template',
			array(
				'post_name'    => 'single',
				'post_content' => 'Single template',
			),
			'Plantilla de entrada'
		);

		$this->go_to( '/es/hola/' );
		$templates = get_block_templates( array( 'slug__in' => array( 'single', 'single-es' ) ) );
		$contents  = wp_list_pluck( $templates, 'content', 'slug' );

		$this->assertSame( 'Plantilla de entrada', $contents['single'] );
		$this->assertArrayNotHasKey( 'single-es', $contents, 'Translations are not templates of their own.' );

		$this->go_to( '/hello/' );
		$templates = get_block_templates( array( 'slug__in' => array( 'single' ) ) );
		$this->assertSame( 'Single template', $templates[0]->content );
	}
}
