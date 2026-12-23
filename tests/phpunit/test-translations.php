<?php
/**
 * Tests for the translations API, translated meta and block variants.
 *
 * @package Lang
 */

class Test_Lang_Translations extends Lang_TestCase {

	const SOURCE = "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">Title</h2>\n<!-- /wp:heading -->\n\n<!-- wp:image {\"id\":7} -->\n<figure class=\"wp-block-image\"><img src=\"a.jpg\"></figure>\n<!-- /wp:image -->\n\n<!-- wp:group -->\n<div class=\"wp-block-group\"><!-- wp:paragraph -->\n<p>One</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:paragraph -->\n<p>Two</p>\n<!-- /wp:paragraph --></div>\n<!-- /wp:group -->";

	public function test_translation_keeps_the_post_id() {
		$count   = (int) wp_count_posts()->publish;
		$post_id = $this->create_translated_post( array(), array( 'excerpt' => 'Resumen' ) );

		$this->assertSame( $count + 1, (int) wp_count_posts()->publish );
		$this->assertSame( 'Hello', get_post( $post_id )->post_title );
		$this->assertSame(
			array(
				'title'   => 'Hola',
				'excerpt' => 'Resumen',
				'slug'    => 'hola',
			),
			lang_get_post_translation( $post_id, 'es_ES' )
		);
		$this->assertNull( lang_get_post_translation( $post_id, 'ca' ) );
	}

	public function test_errors() {
		$post_id = $this->create_translated_post();

		$this->assertSame( 'lang_translation_exists', lang_create_translation( $post_id, 'es_ES' )->get_error_code() );
		$this->assertSame( 'lang_translation_exists', lang_create_translation( $post_id, 'en_US' )->get_error_code() );
		$this->assertSame( 'lang_translation_exists', lang_set_post_language( $post_id, 'es_ES' )->get_error_code() );
		$this->assertSame( 'lang_invalid_language', lang_create_translation( $post_id, 'fr_FR' )->get_error_code() );
		$this->assertSame( 'lang_invalid_post', lang_create_translation( 0, 'es_ES' )->get_error_code() );
		$this->assertSame( 'lang_not_translatable', lang_create_translation( self::factory()->attachment->create(), 'es_ES' )->get_error_code() );
		$this->assertSame( 'lang_source_language', lang_update_translation( $post_id, 'en_US', array( 'title' => 'x' ) )->get_error_code() );
	}

	public function test_backslashes_and_quotes_survive() {
		$title   = 'C:\\dir "uno"';
		$post_id = $this->create_translated_post(
			array( 'post_content' => self::SOURCE ),
			array(
				'title'   => $title,
				'content' => str_replace( 'One', 'Uno \\ dos', self::SOURCE ),
			)
		);

		$this->assertSame( $title, lang_get_post_translation( $post_id, 'es_ES' )['title'] );
		$this->assertStringContainsString( 'Uno \\ dos', lang_get_post_content( $post_id, 'es_ES' ) );
	}

	public function test_titles_are_sanitized_like_core() {
		kses_init_filters();
		$post_id = $this->create_translated_post( array(), array( 'title' => 'Hola <script>x</script>' ) );
		kses_remove_filters();

		$this->assertStringNotContainsString( '<script>', lang_get_post_translation( $post_id, 'es_ES' )['title'] );
	}

	public function test_only_translatable_meta_is_translated() {
		register_post_meta(
			'post',
			'subtitle',
			array(
				'type'         => 'string',
				'single'       => true,
				'show_in_rest' => true,
				'translatable' => true,
			)
		);
		lang_register_translation_meta();

		$post_id = $this->create_translated_post();
		update_post_meta( $post_id, 'subtitle', 'World' );
		update_post_meta( $post_id, 'price', '10' );
		update_post_meta( $post_id, lang_get_meta_key( 'subtitle', 'es_ES' ), 'Mundo' );

		$this->assertSame( 'World', get_post_meta( $post_id, 'subtitle', true ) );

		lang_switch_language( 'es_ES' );
		$this->assertSame( 'Mundo', get_post_meta( $post_id, 'subtitle', true ) );
		$this->assertSame( '10', get_post_meta( $post_id, 'price', true ), 'Shared by every language.' );

		// Saving the source value is not confused by the translation.
		$this->assertNotFalse( update_post_meta( $post_id, 'subtitle', 'Mundo' ) );
		lang_restore_language();
		$this->assertSame( 'Mundo', get_post_meta( $post_id, 'subtitle', true ) );

		lang_switch_language( 'ca' );
		$this->assertSame( 'Mundo', get_post_meta( $post_id, 'subtitle', true ), 'Falls back to the source.' );
	}

	public function test_translated_meta_keeps_the_permission_of_the_source() {
		register_post_meta(
			'post',
			'locked',
			array(
				'single'        => true,
				'translatable'  => true,
				'auth_callback' => '__return_false',
			)
		);
		lang_register_translation_meta();

		$post_id = self::factory()->post->create();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$this->assertFalse( current_user_can( 'edit_post_meta', $post_id, lang_get_meta_key( 'locked', 'es_ES' ) ) );
		$this->assertTrue( current_user_can( 'edit_post_meta', $post_id, lang_get_meta_key( 'post_title', 'es_ES' ) ) );
	}

	public function test_only_changed_blocks_get_variants() {
		$translated = str_replace( array( 'Title', 'Two' ), array( 'Título', 'Dos' ), self::SOURCE );
		$merged     = lang_merge_content( self::SOURCE, $translated, 'en_US', 'es_ES' );

		$this->assertSame( 2, substr_count( $merged, '<!-- wp:lang/variants -->' ) );
		$this->assertSame( 1, substr_count( $merged, 'a.jpg' ), 'The image is shared.' );
		$this->assertSame( 1, substr_count( $merged, 'One' ) );

		$post_id = self::factory()->post->create( array( 'post_content' => wp_slash( $merged ) ) );

		$this->assertSame( $this->normalize( self::SOURCE ), $this->normalize( lang_get_post_content( $post_id, 'en_US' ) ) );
		$this->assertSame( $this->normalize( $translated ), $this->normalize( lang_get_post_content( $post_id, 'es_ES' ) ) );
		$this->assertSame( $this->normalize( self::SOURCE ), $this->normalize( lang_get_post_content( $post_id, 'ca' ) ), 'Falls back to the source.' );

		// A second language, and the first one again.
		$catalan = str_replace( 'One', 'Un', self::SOURCE );
		$merged  = lang_merge_content( $merged, $catalan, 'en_US', 'ca' );
		$again   = lang_merge_content( $merged, str_replace( 'Dos', 'Two', $translated ), 'en_US', 'es_ES' );

		$this->assertSame( 3, substr_count( $merged, '<!-- wp:lang/variants -->' ) );
		$this->assertSame( 2, substr_count( $again, '<!-- wp:lang/variants -->' ), 'A block equal to the source is shared again.' );
		$this->assertStringNotContainsString( 'Dos', $again );
	}

	public function test_change_inside_a_list_makes_a_variant_of_the_list() {
		$list   = "<!-- wp:list -->\n<ul><!-- wp:list-item -->\n<li>A</li>\n<!-- /wp:list-item --></ul>\n<!-- /wp:list -->";
		$merged = lang_merge_content( $list, str_replace( 'A', 'B', $list ), 'en_US', 'es_ES' );

		$this->assertStringStartsWith( '<!-- wp:lang/variants -->', $merged );
		$this->assertSame( 2, substr_count( $merged, '<!-- wp:list -->' ) );
	}

	public function test_mismatched_content_changes_nothing() {
		$post_id = self::factory()->post->create( array( 'post_content' => self::SOURCE ) );
		$result  = lang_create_translation(
			$post_id,
			'es_ES',
			array(
				'title'   => 'Hola',
				'content' => '<!-- wp:paragraph --><p>Hola</p><!-- /wp:paragraph -->',
			)
		);

		$this->assertSame( 'lang_content_mismatch', $result->get_error_code() );
		$this->assertNull( lang_get_post_translation( $post_id, 'es_ES' ) );
	}

	public function test_delete_translation() {
		$post_id = $this->create_translated_post( array( 'post_content' => self::SOURCE ), array( 'content' => str_replace( 'One', 'Uno', self::SOURCE ) ) );

		$this->assertTrue( lang_has_variants( get_post( $post_id )->post_content ) );
		$this->assertTrue( lang_delete_translation( $post_id, 'es_ES' ) );
		$this->assertSame( $this->normalize( self::SOURCE ), $this->normalize( get_post( $post_id )->post_content ) );
		$this->assertNull( lang_get_post_translation( $post_id, 'es_ES' ) );
		$this->assertSame( array( 'en_US' ), array_keys( $this->get_rows( $post_id ) ) );
		$this->assertSame( 'lang_no_translation', lang_delete_translation( $post_id, 'es_ES' )->get_error_code() );
	}

	public function test_translation_data_filter() {
		$filter = static function ( $data ) {
			$data['title'] = strtoupper( $data['title'] );
			return $data;
		};
		add_filter( 'lang_translation_data', $filter );
		$post_id = self::factory()->post->create( array( 'post_title' => 'Hello' ) );
		lang_create_translation( $post_id, 'es_ES' );
		remove_filter( 'lang_translation_data', $filter );

		$this->assertSame( 'HELLO', lang_get_post_translation( $post_id, 'es_ES' )['title'] );
	}

	/**
	 * Removes the white space between tags, which editors change too.
	 *
	 * @param string $content Content.
	 * @return string
	 */
	private function normalize( $content ) {
		return trim( preg_replace( '/>\s+</', '><', $content ) );
	}
}
