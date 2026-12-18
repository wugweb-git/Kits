<?php
/**
 * What the SEO Score reads out of a page's HTML: plain text, subheadings, image alt text, videos, paragraph lengths, a
 * table of contents, and the links split by whether the address is on this site. Pure PHP (DOMDocument), no WordPress,
 * so tests/SeoScoreFactsTest.php runs it.
 *
 * @package rankweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Facts from HTML. */
final class RankWeb_Seo_Score_Facts {

	/**
	 * @param string $html The page's HTML (the item's content).
	 * @param string $host The site's own host ('' when unknown: every absolute address is then outside).
	 * @return array body, headings, images, img_tags (sized, lazy per image), videos, paragraph_words, has_toc, internal, external.
	 */
	public static function from_html( string $html, string $host = '' ): array {
		$facts = array(
			'body'            => '',
			'headings'        => array(),
			'images'          => array(),
			'img_tags'        => array(),
			'videos'          => 0,
			'paragraph_words' => array(),
			'has_toc'         => (bool) preg_match( '/rank-math\/toc-block|wp-block-rank-math-toc-block|table-of-contents|\bid=["\']toc["\']|\bclass=["\'][^"\']*\btoc\b/i', $html ),
			'internal'        => 0,
			'external'        => 0,
		);
		if ( '' === trim( $html ) || ! class_exists( 'DOMDocument' ) ) {
			return $facts;
		}
		$prev = libxml_use_internal_errors( true );
		$doc  = new DOMDocument();
		$doc->loadHTML( '<?xml encoding="utf-8" ?><div>' . $html . '</div>' );
		libxml_clear_errors();
		libxml_use_internal_errors( $prev );
		$xp = new DOMXPath( $doc );

		foreach ( $xp->query( '//script|//style|//noscript' ) as $n ) {
			$n->parentNode->removeChild( $n ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM property.
		}
		$facts['body'] = trim( (string) preg_replace( '/\s+/u', ' ', (string) $doc->textContent ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase

		foreach ( $xp->query( '//h2|//h3|//h4|//h5|//h6' ) as $h ) {
			$facts['headings'][] = trim( (string) preg_replace( '/\s+/u', ' ', (string) $h->textContent ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		}
		foreach ( $xp->query( '//img' ) as $img ) {
			$facts['images'][]   = (string) $img->getAttribute( 'alt' );
			$facts['img_tags'][] = array(
				'sized' => '' !== trim( (string) $img->getAttribute( 'width' ) ) && '' !== trim( (string) $img->getAttribute( 'height' ) ),
				'lazy'  => 'lazy' === strtolower( trim( (string) $img->getAttribute( 'loading' ) ) ),
			);
		}
		$facts['videos'] = (int) $xp->query( '//video|//iframe[contains(@src,"youtube") or contains(@src,"youtu.be") or contains(@src,"vimeo")]' )->length; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		foreach ( $xp->query( '//p' ) as $p ) {
			$words = preg_split( '/\s+/u', trim( (string) $p->textContent ), -1, PREG_SPLIT_NO_EMPTY ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			if ( $words ) {
				$facts['paragraph_words'][] = count( $words );
			}
		}
		foreach ( $xp->query( '//a[@href]' ) as $a ) {
			$href = trim( (string) $a->getAttribute( 'href' ) );
			if ( '' === $href || '#' === $href[0] || preg_match( '/^(mailto|tel|javascript):/i', $href ) ) {
				continue;
			}
			if ( preg_match( '#^(?:https?:)?//([^/:?\#]+)#i', $href, $m ) ) {
				$h = strtolower( (string) preg_replace( '/^www\./i', '', $m[1] ) );
				if ( '' !== $host && $h === strtolower( (string) preg_replace( '/^www\./i', '', $host ) ) ) {
					++$facts['internal'];
				} else {
					++$facts['external'];
				}
			} else {
				++$facts['internal']; // a relative address.
			}
		}
		return $facts;
	}
}
