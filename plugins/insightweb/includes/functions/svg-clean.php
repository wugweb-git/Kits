<?php
/**
 * The SVG cleaner for logo files (A32). Pure: no WordPress calls, so a plain PHP test can load it.
 *
 * A logo is parsed as XML and rebuilt into a new document from an allow-list of elements and attributes. Nothing is
 * stripped out of the original text: whatever is not named here is simply not copied. Used by insightweb_logo_sideload()
 * before a fetched SVG is written to the uploads folder.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const INSIGHTWEB_SVG_NS        = 'http://www.w3.org/2000/svg';
const INSIGHTWEB_SVG_MAX_NODES = 2000;  // elements read, kept or dropped.
const INSIGHTWEB_SVG_MAX_DEPTH = 20;
const INSIGHTWEB_SVG_MAX_VALUE = 4096;  // characters in one attribute value (a long path is real).

/**
 * What a cleaned SVG may contain.
 *
 * @return array{elements: string[], shapes: string[], text: string[], unwrap: string[], attributes: string[], links: string[], css: string[]}
 */
function insightweb_svg_rules(): array {
	return array(
		'elements'   => array( 'svg', 'g', 'defs', 'title', 'desc', 'path', 'circle', 'ellipse', 'rect', 'line', 'polyline', 'polygon', 'linearGradient', 'radialGradient', 'stop', 'clipPath', 'mask', 'symbol', 'use' ),
		'shapes'     => array( 'path', 'circle', 'ellipse', 'rect', 'line', 'polyline', 'polygon' ), // at least one must remain.
		'text'       => array( 'title', 'desc' ), // the only elements that keep text.
		'unwrap'     => array( 'a', 'switch' ), // the element goes, its children stay.
		'attributes' => array(
			'id', 'class', 'version', 'viewBox', 'preserveAspectRatio', 'width', 'height', 'x', 'y', 'x1', 'y1', 'x2', 'y2', 'cx', 'cy', 'r', 'rx', 'ry', 'fx', 'fy',
			'd', 'points', 'transform', 'fill', 'fill-opacity', 'fill-rule', 'stroke', 'stroke-width', 'stroke-linecap', 'stroke-linejoin', 'stroke-miterlimit',
			'stroke-dasharray', 'stroke-dashoffset', 'stroke-opacity', 'opacity', 'offset', 'stop-color', 'stop-opacity', 'gradientUnits', 'gradientTransform',
			'spreadMethod', 'clip-path', 'clip-rule', 'mask', 'clipPathUnits', 'maskUnits', 'maskContentUnits', 'role', 'aria-hidden', 'aria-label',
		),
		'links'      => array( 'use', 'linearGradient', 'radialGradient' ), // the only elements that may carry href.
		'css'        => array( // the only properties a style attribute or a style block may set (each becomes the attribute of the same name).
			'fill', 'fill-opacity', 'fill-rule', 'stroke', 'stroke-width', 'stroke-linecap', 'stroke-linejoin', 'stroke-miterlimit', 'stroke-dasharray',
			'stroke-dashoffset', 'stroke-opacity', 'opacity', 'stop-color', 'stop-opacity', 'clip-path', 'clip-rule', 'mask',
		),
	);
}

/**
 * Whether one attribute value is safe to keep: no markup, no entity, no control character, no script or data address, no
 * address at all, and url() only for an id inside the file.
 *
 * @param string $v Decoded attribute value.
 */
function insightweb_svg_value_ok( string $v ): bool {
	if ( preg_match( '/[<>&\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/', $v ) ) {
		return false;
	}
	$flat = strtolower( (string) preg_replace( '/[\s\x00-\x20]+/', '', $v ) );
	foreach ( array( 'javascript:', 'vbscript:', 'data:', '://', '@import', 'expression(' ) as $bad ) {
		if ( false !== strpos( $flat, $bad ) ) {
			return false;
		}
	}
	$rest = (string) preg_replace( '/url\(\s*[\'"]?#[A-Za-z_][\w:.-]*[\'"]?\s*\)/i', '', $v );
	return false === stripos( $rest, 'url(' );
}

/**
 * The declarations of one style attribute or one rule body: property => value, only for the presentation properties, only
 * for a value that passes insightweb_svg_value_ok() and has no backslash, comment or "!" (an !important declaration is
 * dropped). Later declarations of a property replace earlier ones.
 *
 * @param string $css   Declarations, "fill:#f00;stroke:none".
 * @param array  $rules insightweb_svg_rules().
 * @return array<string, string>
 */
function insightweb_svg_declarations( string $css, array $rules ): array {
	$out = array();
	foreach ( explode( ';', $css ) as $d ) {
		$p = strpos( $d, ':' );
		if ( false === $p ) {
			continue;
		}
		$prop = strtolower( trim( substr( $d, 0, $p ) ) );
		$val  = trim( substr( $d, $p + 1 ) );
		if ( '' === $val || ! in_array( $prop, $rules['css'], true ) || preg_match( '#[\\\\!]|/\*|\*/#', $val ) || ! insightweb_svg_value_ok( $val ) ) {
			continue;
		}
		$out[ $prop ] = $val;
	}
	return $out;
}

/**
 * The class rules of every style element, in document order, or null when one does not fit the strict form (the file is then
 * refused). Strict form: rules "selector-list { declarations }", each selector one class name, nothing else: no at-rule, no
 * other selector, no comment, no backslash, no stray brace or text. An empty block is fine.
 *
 * @param DOMDocument $doc   Source.
 * @param array       $rules insightweb_svg_rules().
 * @return array<int, array{classes: string[], decl: array<string, string>}>|null
 */
function insightweb_svg_style_rules( DOMDocument $doc, array $rules ): ?array {
	$found = array();
	foreach ( $doc->getElementsByTagName( '*' ) as $el ) {
		$ns = (string) $el->namespaceURI;
		if ( 'style' !== $el->localName || ( '' !== $ns && INSIGHTWEB_SVG_NS !== $ns ) ) {
			continue;
		}
		$type = strtolower( trim( (string) $el->getAttribute( 'type' ) ) );
		if ( $el->hasAttribute( 'media' ) || ( '' !== $type && 'text/css' !== $type ) ) {
			return null;
		}
		$text = '';
		foreach ( $el->childNodes as $n ) {
			if ( XML_TEXT_NODE !== $n->nodeType && XML_CDATA_SECTION_NODE !== $n->nodeType ) {
				return null; // an element or comment inside a style block.
			}
			$text .= $n->nodeValue;
		}
		$text = trim( $text );
		if ( '' === $text ) {
			continue;
		}
		$sel = '\.[A-Za-z_][\w-]*';
		if ( 1 !== preg_match( '/^(?:\s*' . $sel . '(?:\s*,\s*' . $sel . ')*\s*\{[^{}]*\})+$/D', $text ) || preg_match( '#[\\\\<@]|/\*|\*/#', $text ) ) {
			return null;
		}
		preg_match_all( '/(' . $sel . '(?:\s*,\s*' . $sel . ')*)\s*\{([^{}]*)\}/', $text, $m, PREG_SET_ORDER );
		foreach ( $m as $r ) {
			$found[] = array(
				'classes' => array_map( static function ( $c ) { return substr( trim( $c ), 1 ); }, explode( ',', $r[1] ) ),
				'decl'    => insightweb_svg_declarations( $r[2], $rules ),
			);
		}
	}
	return $found;
}

/**
 * Copy the allowed children of $from into $to. Returns false when a cap is passed (the whole file is then refused).
 *
 * @param DOMNode  $from  Source element.
 * @param DOMNode  $to    Rebuilt element.
 * @param DOMDocument $out Rebuilt document.
 * @param array    $rules insightweb_svg_rules().
 * @param array    $st    Counters, by reference: nodes, shapes.
 * @param int      $depth Depth of $from.
 */
function insightweb_svg_copy( DOMNode $from, DOMNode $to, DOMDocument $out, array $rules, array &$st, int $depth ): bool {
	if ( $depth > INSIGHTWEB_SVG_MAX_DEPTH ) {
		return false;
	}
	$to_name = $to->nodeName;
	foreach ( iterator_to_array( $from->childNodes ) as $n ) {
		if ( XML_TEXT_NODE === $n->nodeType || XML_CDATA_SECTION_NODE === $n->nodeType ) {
			if ( in_array( $to_name, $rules['text'], true ) ) {
				$to->appendChild( $out->createTextNode( (string) $n->nodeValue ) );
			}
			continue;
		}
		if ( XML_ELEMENT_NODE !== $n->nodeType ) {
			continue; // comments and the like are not copied.
		}
		if ( ++$st['nodes'] > INSIGHTWEB_SVG_MAX_NODES ) {
			return false;
		}
		$ns = (string) $n->namespaceURI;
		if ( '' !== $ns && INSIGHTWEB_SVG_NS !== $ns ) {
			continue; // an element of another vocabulary: dropped with what is inside it.
		}
		$name = $n->localName;
		if ( in_array( $name, $rules['unwrap'], true ) ) {
			if ( ! insightweb_svg_copy( $n, $to, $out, $rules, $st, $depth + 1 ) ) {
				return false;
			}
			continue;
		}
		if ( ! in_array( $name, $rules['elements'], true ) ) {
			continue;
		}
		$el = $out->createElement( $name );
		if ( ! insightweb_svg_attrs( $n, $el, $rules, $st['css'] ) ) {
			return false;
		}
		if ( in_array( $name, $rules['shapes'], true ) ) {
			++$st['shapes'];
		}
		$to->appendChild( $el );
		if ( ! insightweb_svg_copy( $n, $el, $out, $rules, $st, $depth + 1 ) ) {
			return false;
		}
	}
	return true;
}

/**
 * Copy the allowed attributes of one element. A link (href, or xlink:href) is written as href and only when it names an
 * id inside the file. Returns false when a value is over the cap.
 *
 * @param DOMElement $from  Source.
 * @param DOMElement $to    Rebuilt.
 * @param array      $rules insightweb_svg_rules().
 * @param array      $css   Class rules from insightweb_svg_style_rules(). After the source attributes the rules of the element's
 *                          classes apply in document order, then its own style attribute: each as the attribute of the same name.
 */
function insightweb_svg_attrs( DOMElement $from, DOMElement $to, array $rules, array $css = array() ): bool {
	foreach ( iterator_to_array( $from->attributes ) as $a ) {
		$v = (string) $a->value;
		if ( strlen( $v ) > INSIGHTWEB_SVG_MAX_VALUE ) { // any attribute, style included.
			return false;
		}
		$ns = (string) $a->namespaceURI;
		if ( 'href' === $a->localName && ( '' === $ns || 'http://www.w3.org/1999/xlink' === $ns ) ) {
			if ( in_array( $from->localName, $rules['links'], true ) && 1 === preg_match( '/^#[A-Za-z_][\w:.-]*$/', $v ) && ! $to->hasAttribute( 'href' ) ) {
				$to->setAttribute( 'href', $v );
			}
			continue;
		}
		if ( '' !== $ns || ! in_array( $a->localName, $rules['attributes'], true ) || ! insightweb_svg_value_ok( $v ) ) {
			continue;
		}
		$to->setAttribute( $a->localName, $v );
	}
	$classes = preg_split( '/\s+/', trim( $to->getAttribute( 'class' ) ), -1, PREG_SPLIT_NO_EMPTY );
	foreach ( $css as $r ) {
		if ( array() !== array_intersect( $r['classes'], (array) $classes ) ) {
			foreach ( $r['decl'] as $prop => $val ) {
				$to->setAttribute( $prop, $val );
			}
		}
	}
	if ( $from->hasAttribute( 'style' ) && strlen( $from->getAttribute( 'style' ) ) <= INSIGHTWEB_SVG_MAX_VALUE ) {
		foreach ( insightweb_svg_declarations( $from->getAttribute( 'style' ), $rules ) as $prop => $val ) {
			$to->setAttribute( $prop, $val );
		}
	}
	return true;
}

/**
 * Clean an SVG: parse it as XML and rebuild it from an allow-list. Scripts, animation, foreign objects, event attributes,
 * entities and every address outside the file are not copied. Colour kept in a style attribute or a strict class-only style
 * block becomes presentation attributes (insightweb_svg_style_rules()); the output has no style attribute or element. '' (refused) when it is
 * empty, too big, not well-formed, has a DOCTYPE, an entity or a processing instruction, is not an svg, passes a cap,
 * has nothing drawable left, has a style block outside the strict form, or when the DOM extension is missing. Cleaning a cleaned file changes nothing.
 *
 * @param string $svg Markup.
 */
function insightweb_svg_clean( string $svg ): string {
	$svg = trim( $svg );
	if ( '' === $svg || strlen( $svg ) > INSIGHTWEB_LOGO_MAX || ! class_exists( 'DOMDocument' ) || preg_match( '/<!(DOCTYPE|ENTITY)/i', $svg ) ) {
		return '';
	}
	$prev = libxml_use_internal_errors( true );
	$doc  = new DOMDocument();
	$ok   = $doc->loadXML( $svg, LIBXML_NONET | LIBXML_NOBLANKS );
	libxml_clear_errors();
	libxml_use_internal_errors( $prev );
	if ( ! $ok || null !== $doc->doctype ) {
		return '';
	}
	foreach ( $doc->childNodes as $n ) {
		if ( XML_PI_NODE === $n->nodeType ) {
			return '';
		}
	}
	$root = $doc->documentElement;
	if ( null === $root || 'svg' !== $root->localName || ( '' !== (string) $root->namespaceURI && INSIGHTWEB_SVG_NS !== $root->namespaceURI ) ) {
		return '';
	}
	$rules = insightweb_svg_rules();
	$out   = new DOMDocument( '1.0', 'UTF-8' );
	$new   = $out->createElementNS( INSIGHTWEB_SVG_NS, 'svg' );
	$out->appendChild( $new );
	$css = insightweb_svg_style_rules( $doc, $rules );
	if ( null === $css ) {
		return '';
	}
	$st = array( 'nodes' => 1, 'shapes' => 0, 'css' => $css );
	if ( ! insightweb_svg_attrs( $root, $new, $rules, $css ) || ! insightweb_svg_copy( $root, $new, $out, $rules, $st, 1 ) || $st['shapes'] < 1 ) {
		return '';
	}
	$text = (string) $out->saveXML( $new );
	return '' !== $text && strlen( $text ) <= INSIGHTWEB_LOGO_MAX ? $text : '';
}
