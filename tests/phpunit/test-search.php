<?php
/**
 * Tests for the search and the order in the translated fields.
 *
 * @package Lang
 */

class Test_Lang_Search extends Lang_TestCase {

	/**
	 * Returns the IDs that a query finds.
	 *
	 * @param array $args Query arguments.
	 * @return int[]
	 */
	private function find( $args ) {
		global $wpdb;

		$query = new WP_Query( array_merge( array( 'fields' => 'ids' ), $args ) );

		$this->assertSame( '', $wpdb->last_error );

		return $query->posts;
	}

	public function test_translated_fields() {
		$title   = $this->create_translated_post( array(), array( 'title' => "L'olivera i 100%" ) );
		$excerpt = $this->create_translated_post( array(), array( 'excerpt' => 'Una oliva' ) );
		$this->create_translated_post();

		$this->assertSame( array( $title ), $this->find( array( 's' => "L'olivera" ) ) );
		$this->assertSame( array( $title ), $this->find( array( 's' => '100%' ) ) );
		$this->assertEqualSets( array( $title, $excerpt ), $this->find( array( 's' => 'oliv' ) ) );
		$this->assertEqualSets(
			array( $title, $excerpt ),
			$this->find(
				array(
					's'    => 'oliv',
					'lang' => 'es_ES',
				)
			)
		);
		$this->assertSame(
			array(),
			$this->find(
				array(
					's'    => 'oliv',
					'lang' => 'en_US',
				)
			),
			'It is a text in other language.'
		);
		$this->assertSame(
			array( $title ),
			$this->find(
				array(
					's'              => 'oliv',
					'search_columns' => array( 'post_title' ),
				)
			)
		);
	}

	public function test_several_terms() {
		$post_id = $this->create_translated_post( array(), array( 'title' => 'Aceite de oliva' ) );
		$this->create_translated_post( array(), array( 'title' => 'Aceite de girasol' ) );

		$this->assertSame( array( $post_id ), $this->find( array( 's' => 'aceite oliva' ) ) );
		$this->assertSame( array( $post_id ), $this->find( array( 's' => 'aceite -girasol' ) ) );
	}

	public function test_visitors_do_not_find_drafts() {
		$post_id = $this->create_translated_post( array(), array( 'title' => 'Secreto' ) );
		lang_set_translation_status( $post_id, 'es_ES', 'draft' );

		$this->assertSame( array(), $this->find( array( 's' => 'Secreto' ) ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$this->assertSame( array( $post_id ), $this->find( array( 's' => 'Secreto' ) ) );
	}

	public function test_order_by_translated_title() {
		$first  = $this->create_translated_post( array( 'post_title' => 'A' ), array( 'title' => 'Zeta' ) );
		$second = $this->create_translated_post( array( 'post_title' => 'B' ), array( 'title' => 'Alfa' ) );
		$args   = array(
			'orderby' => 'title',
			'order'   => 'ASC',
		);

		$this->assertSame( array( $first, $second ), $this->find( $args ) );
		$this->assertSame( array( $first, $second ), $this->find( $args + array( 'lang' => 'en_US' ) ) );
		$this->assertSame( array( $second, $first ), $this->find( $args + array( 'lang' => 'es_ES' ) ) );
	}
}
