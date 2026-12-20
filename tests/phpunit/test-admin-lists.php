<?php
/**
 * Tests for the language filter of the admin lists.
 *
 * @package Lang
 */

class Test_Lang_Admin_Lists extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();

		update_option( 'WPLANG', '' );
		update_option( 'lang_languages', array( 'fr_FR' ) );
		set_site_transient( 'available_translations', array( 'fr_FR' => array( 'native_name' => 'Français' ) ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		set_current_screen( 'edit-post' );
		unset( $_GET['lang'], $_GET['post_status'] );
	}

	public function tear_down() {
		unset( $_GET['lang'], $_GET['post_status'] );
		set_current_screen( 'front' );
		parent::tear_down();
	}

	public function test_post_counts_per_language() {
		self::factory()->post->create_many( 2 );
		$fr = self::factory()->post->create();
		lang_set_post_language( $fr, 'fr_FR' );
		$draft = self::factory()->post->create( array( 'post_status' => 'draft' ) );
		lang_set_post_language( $draft, 'fr_FR' );

		$this->assertSame(
			array(
				'en_US' => 2,
				'fr_FR' => 2,
			),
			lang_get_post_language_counts( 'post' )
		);
		$this->assertSame( 1, lang_get_post_language_counts( 'post', 'draft' )['fr_FR'] );
		$this->assertSame( 0, lang_get_post_language_counts( 'post', 'draft' )['en_US'] );
	}

	public function test_post_views() {
		self::factory()->post->create();

		$views = lang_add_post_language_views( array( 'all' => '<a href="edit.php?post_type=post">All</a>' ) );

		$this->assertArrayHasKey( 'lang-all', $views );
		$this->assertArrayHasKey( 'lang-fr_fr', $views );
		$this->assertStringContainsString( 'lang=fr_FR', $views['lang-fr_fr'] );
		$this->assertStringContainsString( '<span class="count">(1)</span>', $views['lang-en_us'] );
		$this->assertStringContainsString( 'class="current"', $views['lang-all'] );
	}

	public function test_selected_language_is_kept() {
		$_GET['lang']        = 'fr_FR';
		$_GET['post_status'] = 'draft';

		$views = lang_add_post_language_views( array( 'all' => '<a href="edit.php?post_type=post">All</a>' ) );

		$this->assertStringContainsString( 'lang=fr_FR', $views['all'] );
		$this->assertStringContainsString( 'aria-current="page"', $views['lang-fr_fr'] );
		$this->assertStringContainsString( 'post_status=draft', $views['lang-fr_fr'] );
		$this->assertStringNotContainsString( 'class="current"', $views['lang-all'] );
	}

	public function test_dropdown_past_the_limit() {
		add_filter( 'lang_admin_language_views_limit', '__return_zero' );

		$views = lang_add_post_language_views( array() );
		$this->assertArrayNotHasKey( 'lang-all', $views );

		$_GET['lang'] = 'fr_FR';
		ob_start();
		lang_render_post_language_dropdown( 'post', 'top' );
		$html = ob_get_clean();

		$this->assertStringContainsString( 'name="lang"', $html );
		$this->assertMatchesRegularExpression( '/value="fr_FR"[^>]*selected/', $html );

		ob_start();
		lang_render_post_language_dropdown( 'post', 'bottom' );
		$this->assertSame( '', ob_get_clean() );
	}

	public function test_admin_query_filters_by_language() {
		$en = self::factory()->post->create();
		$fr = self::factory()->post->create();
		lang_set_post_language( $fr, 'fr_FR' );

		$query = new WP_Query(
			array(
				'post_type' => 'post',
				'lang'      => 'fr_FR',
				'fields'    => 'ids',
			)
		);

		$this->assertSame( array( $fr ), $query->posts );
		$this->assertNotContains( $en, $query->posts );
	}

	public function test_term_views_and_counts() {
		set_current_screen( 'edit-category' );

		$fr = self::factory()->category->create( array( 'name' => 'Actualités' ) );
		lang_set_term_language( $fr, 'fr_FR' );

		$counts = lang_get_term_language_counts( 'category' );
		$this->assertSame( 1, $counts['fr_FR'] );
		$this->assertSame( 1, $counts['en_US'] ); // Uncategorized.

		$views = lang_add_term_language_views( array() );
		$this->assertStringContainsString( 'taxonomy=category', $views['lang-fr_fr'] );
		$this->assertStringContainsString( 'lang=fr_FR', $views['lang-fr_fr'] );

		// A new term clears the cached counts.
		$other = self::factory()->category->create();
		lang_set_term_language( $other, 'fr_FR' );
		$this->assertSame( 2, lang_get_term_language_counts( 'category' )['fr_FR'] );
	}

	public function test_term_list_is_filtered() {
		self::factory()->category->create( array( 'name' => 'News' ) );
		$fr = self::factory()->category->create( array( 'name' => 'Actualités' ) );
		lang_set_term_language( $fr, 'fr_FR' );

		set_current_screen( 'edit-category' );
		$_GET['lang'] = 'fr_FR';
		lang_filter_admin_term_list();

		$ids = get_terms(
			array(
				'taxonomy'   => 'category',
				'hide_empty' => false,
				'fields'     => 'ids',
			)
		);

		$this->assertSame( array( $fr ), array_map( 'intval', $ids ) );
		$this->assertSame( 1, (int) wp_count_terms( array( 'taxonomy' => 'category' ) ) );
	}
}
