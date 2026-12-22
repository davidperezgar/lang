<?php
/**
 * Tests for the cache events.
 *
 * @package Lang
 */

class Test_Lang_Events extends WP_UnitTestCase {

	/**
	 * Purge actions fired during a test.
	 *
	 * @var array
	 */
	private $purges = array();

	public function set_up() {
		parent::set_up();

		update_option( 'WPLANG', '' );
		update_option( 'lang_languages', array( 'es_ES', 'ca' ) );
		lang_send_pending_purges();

		$this->purges = array();
		add_action(
			'lang_purge_urls',
			function ( $urls, $reasons ) {
				$this->purges[] = array( 'urls', $urls, $reasons );
			},
			10,
			2
		);
		add_action(
			'lang_purge_all',
			function ( $reasons ) {
				$this->purges[] = array( 'all', array(), $reasons );
			}
		);
	}

	/**
	 * Creates a published post with a published Spanish translation.
	 *
	 * @return int[] English and Spanish post IDs.
	 */
	private function create_pair() {
		$en = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		$es = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		lang_set_post_translations(
			array(
				'en_US' => $en,
				'es_ES' => $es,
			)
		);
		lang_send_pending_purges();
		$this->purges = array();

		return array( $en, $es );
	}

	public function test_linking_purges_every_page_of_the_group_once() {
		$en = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		$es = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		lang_send_pending_purges();
		$this->purges = array();

		lang_set_post_translations(
			array(
				'en_US' => $en,
				'es_ES' => $es,
			)
		);
		$this->assertSame( array(), $this->purges, 'Nothing fires before the end of the request.' );

		lang_send_pending_purges();

		$this->assertCount( 1, $this->purges );
		$this->assertSame( 'urls', $this->purges[0][0] );
		$this->assertEqualSets( array( get_permalink( $en ), get_permalink( $es ) ), $this->purges[0][1] );
		$this->assertContains( 'translations', $this->purges[0][2] );
	}

	public function test_drafts_are_not_purged() {
		list( $en ) = $this->create_pair();
		$draft      = lang_create_translation( $en, 'ca' );
		lang_send_pending_purges();

		$this->assertNotContains( get_permalink( $draft ), $this->purges[0][1] );
		$this->assertContains( get_permalink( $en ), $this->purges[0][1] );
	}

	public function test_unlinking_purges_the_former_group() {
		list( $en, $es ) = $this->create_pair();

		lang_unlink_post_translation( $es );
		lang_send_pending_purges();

		$this->assertEqualSets( array( get_permalink( $en ), get_permalink( $es ) ), $this->purges[0][1] );
	}

	public function test_trashing_a_translation_purges_the_others() {
		list( $en, $es ) = $this->create_pair();
		$en_url          = get_permalink( $en );

		wp_trash_post( $es );
		lang_send_pending_purges();

		$this->assertContains( $en_url, $this->purges[0][1] );
		$this->assertContains( 'trash', $this->purges[0][2] );
	}

	public function test_editing_a_single_post_does_not_purge() {
		$post_id = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		lang_send_pending_purges();
		$this->purges = array();

		wp_update_post(
			array(
				'ID'         => $post_id,
				'post_title' => 'Changed',
			)
		);
		lang_send_pending_purges();

		$this->assertSame( array(), $this->purges, 'Page caches handle a single post themselves.' );
	}

	public function test_new_language_purges_everything() {
		$fired = array();
		add_action(
			'lang_languages_updated',
			static function ( $languages ) use ( &$fired ) {
				$fired = $languages;
			}
		);

		update_option( 'lang_languages', array( 'es_ES', 'ca', 'de_DE' ) );
		lang_send_pending_purges();

		$this->assertSame( array( 'en_US', 'es_ES', 'ca', 'de_DE' ), $fired );
		$this->assertSame( 'all', $this->purges[0][0] );
		$this->assertSame( array( 'languages' ), $this->purges[0][2] );
	}
}
