<?php
/**
 * Sitemap renderer with `xhtml:link` language alternates.
 *
 * @package Lang
 */

defined( 'ABSPATH' ) || exit;

/**
 * Renders core sitemaps, adding an `xhtml:link` element for every entry in
 * the `alternates` field of a URL (hreflang => URL).
 *
 * The core renderer only accepts `loc`, `lastmod`, `changefreq` and
 * `priority`, so the alternates are taken out before calling it and added to
 * its output.
 *
 * @since n.e.x.t
 */
class Lang_Sitemaps_Renderer extends WP_Sitemaps_Renderer {

	/**
	 * XHTML namespace used by the alternate links.
	 *
	 * @var string
	 */
	const XHTML_NAMESPACE = 'http://www.w3.org/1999/xhtml';

	/**
	 * Gets XML for a sitemap, with language alternates.
	 *
	 * @since n.e.x.t
	 *
	 * @param array $url_list Array of URLs for a sitemap.
	 * @return string|false A well-formed XML string for a sitemap. False on error.
	 */
	public function get_sitemap_xml( $url_list ) {
		$alternates = array();
		$position   = 0;

		foreach ( $url_list as $key => $url_item ) {
			if ( ! empty( $url_item['alternates'] ) && is_array( $url_item['alternates'] ) ) {
				$alternates[ $position ] = $url_item['alternates'];
			}

			unset( $url_list[ $key ]['alternates'] );
			++$position;
		}

		$xml = parent::get_sitemap_xml( $url_list );

		if ( ! $xml || ! $alternates ) {
			return $xml;
		}

		$xml    = preg_replace( '/<urlset\b/', '<urlset xmlns:xhtml="' . self::XHTML_NAMESPACE . '"', $xml, 1 );
		$urlset = new SimpleXMLElement( $xml );

		foreach ( $alternates as $index => $links ) {
			$url = $urlset->url[ $index ];

			if ( null === $url ) {
				continue;
			}

			foreach ( $links as $hreflang => $href ) {
				$link = $url->addChild( 'xhtml:link', null, self::XHTML_NAMESPACE );
				$link->addAttribute( 'rel', 'alternate' );
				$link->addAttribute( 'hreflang', esc_attr( $hreflang ) );
				$link->addAttribute( 'href', esc_url( $href ) );
			}
		}

		return $urlset->asXML();
	}
}
