<?php
/**
 * Reads and replaces the attributes that a block keeps in its markup.
 *
 * @package Lang
 */

defined( 'ABSPATH' ) || exit;

/**
 * HTML processor that can replace what is inside a tag.
 *
 * Finds the element of an attribute in the same way as WP_Block does when it
 * renders a block binding: by tag name.
 *
 * @since n.e.x.t
 */
class Lang_Block_HTML extends WP_HTML_Tag_Processor {

	/**
	 * Returns a processor stopped at the first tag that matches a selector.
	 *
	 * @since n.e.x.t
	 *
	 * @param string $html     Markup.
	 * @param string $selector Tag names, separated by commas.
	 * @return Lang_Block_HTML|null
	 */
	public static function find( $html, $selector ) {
		foreach ( explode( ',', $selector ) as $tag_name ) {
			$processor = new self( $html );

			if ( $processor->next_tag( trim( $tag_name ) ) ) {
				return $processor;
			}
		}

		return null;
	}

	/**
	 * Returns the position of what is inside the current tag.
	 *
	 * Ends with the markup when the tag is closed after an inner block.
	 *
	 * @since n.e.x.t
	 *
	 * @return int[] Start and length.
	 */
	private function get_inner_span() {
		$tag_name = $this->get_tag();
		$depth    = 1;

		$this->set_bookmark( 'lang' );
		$start = $this->bookmarks['lang']->start + $this->bookmarks['lang']->length;
		$end   = strlen( $this->html );

		while ( $this->next_tag(
			array(
				'tag_name'    => $tag_name,
				'tag_closers' => 'visit',
			)
		) ) {
			$depth += $this->is_tag_closer() ? -1 : 1;

			if ( 0 === $depth ) {
				$this->set_bookmark( 'lang' );
				$end = $this->bookmarks['lang']->start;
				break;
			}
		}

		return array( $start, $end - $start );
	}

	/**
	 * Returns what is inside the current tag.
	 *
	 * @since n.e.x.t
	 *
	 * @return string
	 */
	public function get_inner_html() {
		list( $start, $length ) = $this->get_inner_span();

		return trim( substr( $this->html, $start, $length ) );
	}

	/**
	 * Returns the markup with the inside of the current tag replaced.
	 *
	 * @since n.e.x.t
	 *
	 * @param string $inner_html New markup inside the tag.
	 * @return string
	 */
	public function replace_inner_html( $inner_html ) {
		list( $start, $length ) = $this->get_inner_span();

		return substr_replace( $this->html, $inner_html, $start, $length );
	}
}
