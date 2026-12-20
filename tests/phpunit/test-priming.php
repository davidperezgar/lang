<?php
/**
 * Tests for loading translations in loops without N+1 queries.
 *
 * @package Lang
 */

class Test_Lang_Priming extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();

		update_option( 'WPLANG', '' );
		update_option( 'lang_languages', array( 'es_ES', 'ca' ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
	}

	/**
	 * Creates published posts, each with two published translations.
	 *
	 * @param int $count Number of source posts.
	 * @return int[] Source post IDs.
	 */
	private function create_translated_posts( $count ) {
		$sources = self::factory()->post->create_many( $count );

		foreach ( $sources as $source ) {
			foreach ( array( 'es_ES', 'ca' ) as $locale ) {
				wp_publish_post( lang_create_translation( $source, $locale ) );
			}
		}

		return $sources;
	}

	public function test_translations_in_a_loop_need_no_queries_per_post() {
		$sources = $this->create_translated_posts( 5 );

		wp_cache_flush();
		$query = new WP_Query(
			array(
				'post__in' => $sources,
				'lang'     => 'en_US',
			)
		);

		$num = get_num_queries();

		foreach ( $query->posts as $post ) {
			$translations = lang_get_post_translations( $post );
			$this->assertSame( array( 'en_US', 'es_ES', 'ca' ), array_keys( $translations ) );
			lang_get_post_language( $translations['ca'] );
		}

		$this->assertCount( 5, $query->posts );
		$this->assertSame( $num, get_num_queries(), 'The query primed every translation.' );
	}

	public function test_priming_uses_constant_queries() {
		$few  = $this->create_translated_posts( 2 );
		$many = $this->create_translated_posts( 8 );

		wp_cache_flush();
		$num = get_num_queries();
		lang_prime_post_translations( $few );
		$few_queries = get_num_queries() - $num;

		wp_cache_flush();
		$num = get_num_queries();
		lang_prime_post_translations( $many );

		$this->assertSame( $few_queries, get_num_queries() - $num );
	}

	public function test_group_cache_follows_changes() {
		$source = self::factory()->post->create();
		$es     = lang_create_translation( $source, 'es_ES' );

		$this->assertSame( array( 'en_US', 'es_ES' ), array_keys( lang_get_post_translations( $source ) ) );

		$ca = lang_create_translation( $source, 'ca' );
		$this->assertSame( array( 'en_US', 'es_ES', 'ca' ), array_keys( lang_get_post_translations( $source ) ), 'A new translation shows up.' );

		wp_trash_post( $ca );
		$this->assertSame( array( 'en_US', 'es_ES' ), array_keys( lang_get_post_translations( $source ) ), 'A trashed translation goes away.' );

		lang_unlink_post_translation( $es );
		$this->assertSame( array( 'en_US' ), array_keys( lang_get_post_translations( $source ) ), 'An unlinked translation goes away.' );
	}

	public function test_groups_posts_in_one_call() {
		$a    = self::factory()->post->create();
		$a_es = lang_create_translation( $a, 'es_ES' );
		$b    = self::factory()->post->create();
		$b_ca = lang_create_translation( $b, 'ca' );

		$group_a = lang_get_post_translation_group( $a );
		$group_b = lang_get_post_translation_group( $b );

		$this->assertSame(
			array(
				$group_a => array( $a, $a_es ),
				$group_b => array( $b, $b_ca ),
			),
			lang_get_translation_groups_posts( array( $group_a, $group_b, 0 ) )
		);
	}
}
