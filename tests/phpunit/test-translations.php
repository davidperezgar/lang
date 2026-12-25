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

		// Saving a value that was read here does not change the source.
		update_post_meta( $post_id, 'subtitle', get_post_meta( $post_id, 'subtitle', true ) );
		$this->assertTrue( update_post_meta( $post_id, 'subtitle', 'El \"mundo\"' ) );
		$this->assertSame( 'El "mundo"', get_post_meta( $post_id, 'subtitle', true ) );
		lang_restore_language();
		$this->assertSame( 'World', get_post_meta( $post_id, 'subtitle', true ) );

		lang_switch_language( 'ca' );
		$this->assertSame( 'World', get_post_meta( $post_id, 'subtitle', true ), 'Falls back to the source.' );
		$this->assertNotFalse( update_post_meta( $post_id, 'subtitle', 'Earth' ), 'The post is not in Catalan.' );
		lang_restore_language();
		$this->assertSame( 'Earth', get_post_meta( $post_id, 'subtitle', true ) );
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

	public function test_translated_text_goes_to_the_bindings() {
		$translated = str_replace( array( 'Title', 'Two' ), array( 'Título', 'Dos' ), self::SOURCE );
		$merged     = lang_merge_content( self::SOURCE, $translated, 'en_US', 'es_ES' );

		$this->assertFalse( lang_has_variants( $merged ) );
		$this->assertSame( 2, substr_count( $merged, '"lang/translations"' ) );
		$this->assertStringContainsString( '<p>Two</p>', $merged, 'The markup is in the source language.' );
		$this->assertSame( array( 'es_ES' ), lang_get_content_languages( $merged ) );

		$this->assert_languages(
			$merged,
			array(
				'en_US' => self::SOURCE,
				'es_ES' => $translated,
				'ca'    => self::SOURCE,
			)
		);

		// A second language, and the first one again.
		$catalan = str_replace( 'One', 'Un', self::SOURCE );
		$merged  = lang_merge_content( $merged, $catalan, 'en_US', 'ca' );
		$again   = lang_merge_content( $merged, str_replace( 'Dos', 'Two', $translated ), 'en_US', 'es_ES' );

		$this->assertSame( 3, substr_count( $merged, '"lang/translations"' ) );
		$this->assertSame( 2, substr_count( $again, '"lang/translations"' ), 'A text equal to the source is shared again.' );
		$this->assertStringNotContainsString( 'Dos', $again );
	}

	public function test_items_of_a_list_are_translated_one_by_one() {
		$list    = "<!-- wp:list -->\n<ul><!-- wp:list-item -->\n<li>A<!-- wp:list -->\n<ul><!-- wp:list-item -->\n<li>B</li>\n<!-- /wp:list-item --></ul>\n<!-- /wp:list --></li>\n<!-- /wp:list-item --></ul>\n<!-- /wp:list -->";
		$spanish = str_replace( array( '>A', '>B' ), array( '>Uno', '>Dos' ), $list );
		$merged  = lang_merge_content( $list, $spanish, 'en_US', 'es_ES' );

		$this->assertSame( 2, substr_count( $merged, '<!-- wp:list -->' ) );
		$this->assertSame( 2, substr_count( $merged, '"lang/translations"' ) );
		$this->assert_languages( $merged, array( 'es_ES' => $spanish ) );

		// WordPress before 7.1 does not bind the items: the whole list has variants.
		add_filter( 'block_bindings_supported_attributes_core/list-item', '__return_empty_array' );
		$merged = lang_merge_content( $list, $spanish, 'en_US', 'es_ES' );
		remove_filter( 'block_bindings_supported_attributes_core/list-item', '__return_empty_array' );

		$this->assertStringStartsWith( '<!-- wp:lang/variants -->', $merged );
		$this->assertSame( 4, substr_count( $merged, '<!-- wp:list -->' ) );
	}

	public function test_image_and_button() {
		$source  = '<!-- wp:image {"id":7} --><figure class="wp-block-image"><img src="https://example.org/a.jpg?a=1&amp;b=2" alt="Village" class="wp-image-7"/><figcaption class="wp-element-caption">A <em>village</em></figcaption></figure><!-- /wp:image -->'
			. '<!-- wp:buttons --><div class="wp-block-buttons"><!-- wp:button --><div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="https://example.org/en">Go</a></div><!-- /wp:button --></div><!-- /wp:buttons -->';
		$spanish = str_replace(
			array( '"id":7', 'a.jpg?a=1', 'Village', 'wp-image-7', 'A <em>village</em>', '/en', '>Go<' ),
			array( '"id":8', 'b.jpg?a=1', 'Pueblo "blanco"', 'wp-image-8', 'Un <em>pueblo</em>', '/es', '>Ir<' ),
			$source
		);
		$spanish = str_replace( 'alt="Pueblo "blanco""', 'alt="Pueblo &quot;blanco&quot;"', $spanish );
		$merged  = lang_merge_content( $source, $spanish, 'en_US', 'es_ES' );

		$this->assertFalse( lang_has_variants( $merged ) );
		$this->assertStringContainsString( '"es_ES":8', $merged );

		$post_id = $this->create_post_with_content( $merged );
		$blocks  = parse_blocks( lang_get_post_content( $post_id, 'es_ES' ) );

		$this->assertSame( 8, $blocks[0]['attrs']['id'] );
		$this->assertSame( 'Pueblo "blanco"', lang_get_block_value( $blocks[0], 'alt' ) );
		$this->assertSame( 'https://example.org/b.jpg?a=1&b=2', lang_get_block_value( $blocks[0], 'url' ) );
		$this->assertStringContainsString( 'wp-image-8', $blocks[0]['innerHTML'] );

		$html = $this->render( $post_id, 'es_ES' );

		foreach ( array( 'b.jpg', 'Un <em>pueblo</em>', 'wp-image-8', 'href="https://example.org/es"', '>Ir<' ) as $text ) {
			$this->assertStringContainsString( $text, $html );
		}

		$this->assertStringContainsString( '>Go<', $this->render( $post_id, 'en_US' ) );
	}

	public function test_blocks_without_bindings_get_variants() {
		$table   = '<!-- wp:table --><figure class="wp-block-table"><table><tbody><tr><td>One</td></tr></tbody></table></figure><!-- /wp:table -->';
		$spanish = str_replace( 'One', 'Uno', $table );
		$merged  = lang_merge_content( $table, $spanish, 'en_US', 'es_ES' );

		$this->assertTrue( lang_has_variants( $merged ) );
		$this->assert_languages(
			$merged,
			array(
				'en_US' => $table,
				'es_ES' => $spanish,
				'ca'    => $table,
			)
		);

		// What is read in a language can be saved again.
		$this->assertSame( $this->normalize( $merged ), $this->normalize( lang_merge_content( $merged, $spanish, 'en_US', 'es_ES' ) ) );
		$this->assertSame( $this->normalize( $table ), $this->normalize( lang_merge_content( $merged, $table, 'en_US', 'es_ES' ) ) );
	}

	public function test_a_change_besides_the_text_makes_a_variant() {
		$source  = '<!-- wp:paragraph --><p>One</p><!-- /wp:paragraph -->';
		$spanish = '<!-- wp:paragraph {"align":"center"} --><p class="has-text-align-center">Uno</p><!-- /wp:paragraph -->';
		$merged  = lang_merge_content( lang_merge_content( $source, str_replace( 'One', 'Uno', $source ), 'en_US', 'es_ES' ), $spanish, 'en_US', 'es_ES' );

		$this->assertTrue( lang_has_variants( $merged ) );
		$this->assertStringNotContainsString( 'lang/translations', $merged, 'The previous translation is gone.' );
		$this->assert_languages( $merged, array( 'es_ES' => $spanish ) );
	}

	public function test_other_bindings_are_kept() {
		$bound   = '<!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"core/post-meta","args":{"key":"x"}}}}} --><p>One</p><!-- /wp:paragraph -->';
		$pattern = '<!-- wp:paragraph {"metadata":{"bindings":{"__default":{"source":"core/pattern-overrides"}},"name":"A"}} --><p>One</p><!-- /wp:paragraph -->';

		foreach ( array( $bound, $pattern ) as $source ) {
			$merged = lang_merge_content( $source, str_replace( 'One', 'Uno', $source ), 'en_US', 'es_ES' );

			$this->assertTrue( lang_has_variants( $merged ) );
			$this->assertStringNotContainsString( 'lang/translations', $merged );
		}
	}

	public function test_blocks_only_in_some_languages() {
		$shared  = '<!-- wp:paragraph --><p>Shared</p><!-- /wp:paragraph -->';
		$english = '<!-- wp:paragraph --><p>Flights</p><!-- /wp:paragraph -->';
		$spanish = '<!-- wp:paragraph --><p>Trenes</p><!-- /wp:paragraph -->';
		$only    = static function ( $block, $locale ) {
			return str_replace( 'wp:paragraph -->', 'wp:paragraph {"metadata":{"languages":["' . $locale . '"]}} -->', $block );
		};
		$only_es = str_replace( '<!-- /wp:paragraph {"metadata":{"languages":["es_ES"]}} -->', '<!-- /wp:paragraph -->', $only( $spanish, 'es_ES' ) );
		$only_en = str_replace( '<!-- /wp:paragraph {"metadata":{"languages":["en_US"]}} -->', '<!-- /wp:paragraph -->', $only( $english, 'en_US' ) );
		$content = $shared . $only_en . $only_es;

		$this->assert_languages(
			$content,
			array(
				'en_US' => $shared . $english,
				'es_ES' => $shared . $spanish,
				'ca'    => $shared,
			)
		);

		$post_id = $this->create_post_with_content( $content );
		$this->assertSame( array( 'en_US', 'es_ES' ), array_keys( lang_get_post_translations( $post_id ) ) );
		$this->assertStringNotContainsString( 'Flights', $this->render( $post_id, 'es_ES' ) );
		$this->assertStringNotContainsString( 'Trenes', $this->render( $post_id, 'en_US' ) );

		// The translation can have the blocks of its language, or the ones of the source.
		$merged = lang_merge_content( $content, str_replace( array( 'Shared', 'Trenes' ), array( 'Común', 'Autobuses' ), $shared . $spanish ), 'en_US', 'es_ES' );
		$this->assert_languages(
			$merged,
			array(
				'en_US' => $shared . $english,
				'es_ES' => str_replace( array( 'Shared', 'Trenes' ), array( 'Común', 'Autobuses' ), $shared . $spanish ),
			)
		);

		$merged = lang_merge_content( $shared . $only_en, str_replace( 'Shared', 'Común', $shared . $english ), 'en_US', 'es_ES' );
		$this->assert_languages( $merged, array( 'es_ES' => str_replace( 'Shared', 'Común', $shared ) ) );

		$this->assertSame( $shared . $only_en, lang_remove_content_translation( $content, 'es_ES', 'en_US' ) );
	}

	public function test_untrusted_translations_are_filtered() {
		kses_init_filters();
		$post_id = $this->create_post_with_content( lang_merge_content( self::SOURCE, str_replace( 'One', 'Uno <strong>b</strong><script>alert(1)</script>', self::SOURCE ), 'en_US', 'es_ES' ) );
		kses_remove_filters();

		$this->assertStringNotContainsString( 'script', get_post( $post_id )->post_content );
		$this->assertStringContainsString( 'Uno <strong>b</strong>', $this->render( $post_id, 'es_ES' ) );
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

		$this->assertSame( array( 'es_ES' ), lang_get_content_languages( get_post( $post_id )->post_content ) );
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
	 * Creates a post from block markup.
	 *
	 * @param string $content Content.
	 * @return int Post ID.
	 */
	private function create_post_with_content( $content ) {
		return self::factory()->post->create( array( 'post_content' => wp_slash( $content ) ) );
	}

	/**
	 * Checks what some content is in each language.
	 *
	 * @param string   $content  Content with every language.
	 * @param string[] $expected Expected content keyed by locale.
	 */
	private function assert_languages( $content, $expected ) {
		$post_id = $this->create_post_with_content( $content );

		foreach ( $expected as $locale => $markup ) {
			$this->assertSame( $this->normalize( $markup ), $this->normalize( lang_get_post_content( $post_id, $locale ) ), $locale );
		}
	}

	/**
	 * Renders a post in a language.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $locale  Locale.
	 * @return string
	 */
	private function render( $post_id, $locale ) {
		$query = new WP_Query( array( 'p' => $post_id ) );
		$query->the_post();
		lang_switch_language( $locale );
		$html = do_blocks( get_post()->post_content );
		lang_restore_language();
		wp_reset_postdata();

		return $html;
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
