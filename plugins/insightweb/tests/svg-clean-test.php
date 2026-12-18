<?php
/**
 * The SVG cleaner for logos (A32, includes/functions/svg-clean.php), on its own with no WordPress. Every sample is made up
 * here; no real logo and no network call is used.
 *
 * It proves: a good file is kept and rebuilt; the six bypasses of the old regex cleaner are gone; scripts, styles,
 * animation, foreign objects, event and style attributes, entities and every outside address are not copied; a file that
 * is not a plain SVG, or is over a cap, or has nothing drawable, is refused with ''; and cleaning a cleaned file changes nothing.
 *
 * Usage: php plugins/insightweb/tests/svg-clean-test.php
 *
 * @package insightweb
 */

const ABSPATH             = '/';
const INSIGHTWEB_LOGO_MAX = 307200;
require __DIR__ . '/../includes/functions/svg-clean.php';

$fail  = 0;
$total = 0;
$ok    = function ( $name, $cond ) use ( &$fail, &$total ) {
	++$total;
	if ( ! $cond ) {
		++$fail;
		echo "FAIL: $name\n";
	}
};

$ns    = 'xmlns="http://www.w3.org/2000/svg"';
$xl    = 'xmlns:xlink="http://www.w3.org/1999/xlink"';
$shape = '<path d="M0 0h4v4z"/>';
// What may never be in a cleaned file, kept or not: script, style, animation, event attributes, outside addresses, entities, markup declarations.
$danger = '/on[a-z]+\s*=|java\s*script|<script|<style|style\s*=|<set\b|<animate|<foreignObject|<iframe|<object|<embed|evil\.example|stylesheet|<!|<\?|&|data:|\burl\((?!#)/i';
$safe   = function ( $out ) use ( $danger ) {
	return '' === $out || 1 !== preg_match( $danger, $out );
};

// 1. A good made-up file is kept and rebuilt.
$good  = '<?xml version="1.0" encoding="UTF-8"?><svg ' . $ns . ' ' . $xl . ' viewBox="0 0 24 24" width="24" height="24" role="img"><title>Made-up mark</title><defs><linearGradient id="g1" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#ff0000"/><stop offset="1" stop-color="#0000ff"/></linearGradient><clipPath id="c1"><rect width="24" height="24" rx="3"/></clipPath></defs><g clip-path="url(#c1)"><path d="M2 2h20v20H2z" fill="url(#g1)"/><circle cx="12" cy="12" r="5" fill="#ffffff" fill-opacity=".5"/></g><use xlink:href="#c1"/></svg>';
$clean = insightweb_svg_clean( $good );
$ok( 'good: kept', '' !== $clean && 0 === strpos( $clean, '<svg' ) );
foreach ( array( 'viewBox="0 0 24 24"', '<title>Made-up mark</title>', '<path d="M2 2h20v20H2z" fill="url(#g1)"/>', '<circle cx="12" cy="12" r="5" fill="#ffffff" fill-opacity=".5"/>', '<stop offset="0" stop-color="#ff0000"/>', 'clip-path="url(#c1)"', '<use href="#c1"/>' ) as $keep ) {
	$ok( "good keeps $keep", false !== strpos( $clean, $keep ) );
}
$ok( 'good: no xml declaration and no xlink left', false === strpos( $clean, '<?xml' ) && false === strpos( $clean, 'xlink' ) );
$ok( 'good: the svg namespace is on the root once', 1 === substr_count( $clean, 'xmlns=' ) );
$ok( 'good: idempotent', $clean === insightweb_svg_clean( $clean ) );
$ok( 'good: no namespace on the root is accepted', '' !== insightweb_svg_clean( '<svg viewBox="0 0 4 4">' . $shape . '</svg>' ) );

// 2. The six bypasses of the old cleaner (each file has a drawable path).
$bypass = array(
	'slash then onload'         => '<svg/onload=alert(1)>' . $shape . '</svg>',
	'onload right after quote'  => '<svg ' . $ns . 'onload="alert(1)">' . $shape . '</svg>',
	'plain onload'              => '<svg ' . $ns . ' viewBox="0 0 4 4" onload="alert(1)">' . $shape . '</svg>',
	'set to with entity'        => '<svg ' . $ns . '><a><set attributeName="href" to="java&#115;cript:alert(1)"/>' . $shape . '</a></svg>',
	'animate values'            => '<svg ' . $ns . '><a href="#x"><animate attributeName="href" values="javascript:alert(1)"/>' . $shape . '</a></svg>',
	'unquoted href'             => '<svg ' . $ns . '><image href=https://evil.example/t.png />' . $shape . '</svg>',
	'external href quoted'      => '<svg ' . $ns . '><image href="https://evil.example/t.png"/>' . $shape . '</svg>',
	'style attribute url'       => '<svg ' . $ns . '><rect style="fill:url(https://evil.example/x)" width="1" height="1"/>' . $shape . '</svg>',
	'stylesheet instruction'    => '<?xml-stylesheet href="https://evil.example/s.css"?><svg ' . $ns . '>' . $shape . '</svg>',
	'cdata script'              => '<svg ' . $ns . '><![CDATA[<script>alert(1)</script>]]>' . $shape . '</svg>',
	'nested script tags'        => '<svg ' . $ns . '><scr<script></script>ipt>alert(1)</scr<script></script>ipt>' . $shape . '</svg>',
	'entity in href'            => '<svg ' . $ns . '><a href="java&#x73;cript:alert(1)">' . $shape . '</a></svg>',
	'tab inside javascript'     => '<svg ' . $ns . '><a href="jav&#x09;ascript:alert(1)">' . $shape . '</a></svg>',
	'use outside file'          => '<svg ' . $ns . '><use href="https://evil.example/a.svg#x"/>' . $shape . '</svg>',
	'use data svg'              => '<svg ' . $ns . '><use href="data:image/svg+xml;base64,PHN2Zz48L3N2Zz4="/>' . $shape . '</svg>',
	'on attribute over lines'   => "<svg $ns\nonload\n=\n\"alert(1)\">$shape</svg>",
);
$ok( 'bypass onload right after quote is not well-formed XML, so refused', '' === insightweb_svg_clean( $bypass['onload right after quote'] ) );
foreach ( $bypass as $name => $in ) {
	$out = insightweb_svg_clean( $in );
	$ok( "bypass $name: nothing hostile in the answer", $safe( $out ) );
}
foreach ( array( 'plain onload', 'set to with entity', 'animate values', 'external href quoted', 'style attribute url', 'entity in href', 'use outside file' ) as $name ) {
	$out = insightweb_svg_clean( $bypass[ $name ] );
	$ok( "bypass $name: the drawing stays", false !== strpos( $out, '<path d="M0 0h4v4z"/>' ) );
}

// 3. Not copied, one by one (the file stays, minus the part).
$dropped = array(
	'script'        => '<script>alert(1)</script>',
	'upper script'  => '<Script>alert(1)</Script>',
	'foreignObject' => '<foreignObject><div xmlns="http://www.w3.org/1999/xhtml">x</div></foreignObject>',
	'iframe'        => '<iframe src="https://evil.example"/>',
	'image'         => '<image href="#a"/>',
	'text'          => '<text>Made up</text>',
	'animate'       => '<animate attributeName="fill" values="red;blue"/>',
	'set'           => '<set attributeName="fill" to="red"/>',
	'filter'        => '<filter id="f"><feGaussianBlur stdDeviation="2"/></filter>',
);
foreach ( $dropped as $name => $frag ) {
	$out = insightweb_svg_clean( '<svg ' . $ns . '>' . $frag . $shape . '</svg>' );
	$ok( "drops $name and keeps the drawing", '' !== $out && $safe( $out ) && false !== strpos( $out, '<path' ) && ! preg_match( '/<(script|style|foreignObject|iframe|image|text|animate|set|filter|feGaussianBlur)\b/i', $out ) );
}
$out = insightweb_svg_clean( '<svg ' . $ns . ' xmlns:x="http://example.org/x"><x:path d="M9 9"/>' . $shape . '</svg>' );
$ok( 'drops an element of another vocabulary', false !== strpos( $out, 'M0 0h4v4z' ) && false === strpos( $out, 'M9 9' ) );
$out = insightweb_svg_clean( '<svg ' . $ns . '><a href="https://evil.example/x">' . $shape . '</a></svg>' );
$ok( 'a link element goes and its drawing stays', false !== strpos( $out, '<path' ) && false === strpos( $out, 'evil.example' ) && false === strpos( $out, '<a' ) );
$out = insightweb_svg_clean( '<svg ' . $ns . ' style="background:url(https://evil.example/x)" onclick="x()" data-x="1" class="a b">' . $shape . '</svg>' );
$ok( 'drops style, event and data attributes, keeps class', false === strpos( $out, 'style' ) && false === strpos( $out, 'onclick' ) && false === strpos( $out, 'data-x' ) && false !== strpos( $out, 'class="a b"' ) );
$out = insightweb_svg_clean( '<svg ' . $ns . '><rect fill="url(https://evil.example/x)" stroke="url( \'#g\' )" width="1" height="1"/>' . $shape . '</svg>' );
$ok( 'url() only for an id in the file', false === strpos( $out, 'evil.example' ) && false !== strpos( $out, 'stroke="url( \'#g\' )"' ) );
$out = insightweb_svg_clean( '<svg ' . $ns . ' xmlns:q="http://www.w3.org/1999/xlink"><use q:href="#c"/>' . $shape . '</svg>' );
$ok( 'a link under another xlink prefix becomes href', false !== strpos( $out, '<use href="#c"/>' ) );
$out = insightweb_svg_clean( '<svg ' . $ns . '><g href="#c">' . $shape . '</g></svg>' );
$ok( 'href only on use and gradients', false === strpos( $out, 'href' ) );

// 4. Refused with ''.
$many  = '<svg ' . $ns . '>' . str_repeat( '<g/>', 2000 ) . $shape . '</svg>'; // 1 root + 2000 + 1 path = 2002 > 2000.
$deep  = '<svg ' . $ns . '>' . str_repeat( '<g>', 21 ) . $shape . str_repeat( '</g>', 21 ) . '</svg>';
$deep2 = '<svg ' . $ns . '>' . str_repeat( '<g>', 18 ) . $shape . str_repeat( '</g>', 18 ) . '</svg>';
$refused = array(
	'empty'                    => '',
	'spaces'                   => "  \n ",
	'not svg (html)'           => '<html></html>',
	'not svg (other root)'     => '<div ' . $ns . '>' . $shape . '</div>',
	'upper case root'          => '<SVG ' . $ns . '>' . $shape . '</SVG>',
	'root in another vocabulary' => '<svg xmlns="http://example.org/x">' . $shape . '</svg>',
	'not xml (unclosed)'       => '<svg ' . $ns . '>' . $shape,
	'not xml (text)'           => 'just some words',
	'doctype'                  => '<!DOCTYPE svg SYSTEM "x.dtd"><svg ' . $ns . '>' . $shape . '</svg>',
	'entity'                   => '<!DOCTYPE svg [<!ENTITY a "aaaaaaaaaa"><!ENTITY b "&a;&a;&a;&a;">]><svg ' . $ns . '>' . $shape . '<title>&b;</title></svg>',
	'processing instruction'   => '<?xml-stylesheet href="x.css"?><svg ' . $ns . '>' . $shape . '</svg>',
	'processing instruction after' => '<svg ' . $ns . '>' . $shape . '</svg><?pi x?>',
	'over the size cap'        => '<svg ' . $ns . '>' . $shape . '<title>' . str_repeat( 'a', INSIGHTWEB_LOGO_MAX ) . '</title></svg>',
	'too many elements'        => $many,
	'too deep'                 => $deep,
	'attribute value too long' => '<svg ' . $ns . '><path d="' . str_repeat( 'M0 0', 1100 ) . '"/></svg>',
	'nothing drawable'         => '<svg ' . $ns . '><g/></svg>',
	'only a script'            => '<svg ' . $ns . '><script>alert(1)</script></svg>',
	'only text'                => '<svg ' . $ns . '><text>Made up</text></svg>',
);
foreach ( $refused as $name => $in ) {
	$ok( "refused: $name", '' === insightweb_svg_clean( $in ) );
}
$ok( 'depth just under the cap is kept', '' !== insightweb_svg_clean( $deep2 ) );
$ok( 'a long path value under the cap is kept', '' !== insightweb_svg_clean( '<svg ' . $ns . '><path d="' . str_repeat( 'M0 0', 1000 ) . '"/></svg>' ) );

// 4b. Colours in style (A32, owner change): a style attribute and a strict <style> block become presentation attributes.
$c    = function ( $inner ) use ( $ns ) {
	return insightweb_svg_clean( '<svg ' . $ns . '>' . $inner . '</svg>' );
};
$styled = array();
$styled['attr']       = $c( '<path d="M0 0h4v4z" style="fill:#f00;stroke:none"/>' );
$ok( 'style attribute: fill and stroke become attributes', false !== strpos( $styled['attr'], 'fill="#f00"' ) && false !== strpos( $styled['attr'], 'stroke="none"' ) );
$ok( 'style attribute: the output has no style attribute', false === strpos( $styled['attr'], 'style' ) );
$styled['attr-wins']  = $c( '<path d="M0 0h4v4z" fill="#00f" style="FILL : #f00 ;; stroke-width:2;"/>' );
$ok( 'style attribute wins over the same attribute, once, any case', 1 === substr_count( $styled['attr-wins'], 'fill=' ) && false !== strpos( $styled['attr-wins'], 'fill="#f00"' ) && false !== strpos( $styled['attr-wins'], 'stroke-width="2"' ) );
$styled['class']      = $c( '<style>.a{fill:#0f0}</style><path class="a" d="M0 0h4v4z"/>' );
$ok( 'class rule: the colour is kept and the style element is gone', false !== strpos( $styled['class'], 'fill="#0f0"' ) && false === strpos( $styled['class'], 'style' ) && false !== strpos( $styled['class'], 'class="a"' ) );
$styled['list']       = $c( "<style type='text/css'>\n .a , .b { fill:#111; opacity:.5 }\n .c{stroke:#222}\n</style><path class='b c' d='M0 0h4v4z'/><path class='zz' d='M1 1'/>" );
$ok( 'class rules: a list of selectors, two classes on one element, an unused class', false !== strpos( $styled['list'], 'fill="#111"' ) && false !== strpos( $styled['list'], 'opacity=".5"' ) && false !== strpos( $styled['list'], 'stroke="#222"' ) && 1 === substr_count( $styled['list'], 'fill=' ) );
$styled['cdata']      = $c( '<style><![CDATA[.a{fill:#abc}]]></style><path class="a" d="M0 0h4v4z"/>' );
$ok( 'class rule inside CDATA is read as text', false !== strpos( $styled['cdata'], 'fill="#abc"' ) && false === strpos( $styled['cdata'], 'CDATA' ) );
$cas = function ( $attr, $own ) use ( $c ) {
	return $c( '<style>.a{fill:#222}.a{fill:#333}</style><path class="a" d="M0 0h4v4z" ' . $attr . ' ' . $own . '/>' );
};
$ok( 'cascade: source attribute, then class rules in order, then the own style last', false !== strpos( $cas( 'fill="#111"', 'style="fill:#444"' ), 'fill="#444"' ) && false !== strpos( $cas( 'fill="#111"', '' ), 'fill="#333"' ) && false !== strpos( $c( '<path fill="#111" d="M0 0h4v4z"/>' ), 'fill="#111"' ) );
$ok( 'cascade: one fill only', 1 === substr_count( $cas( 'fill="#111"', 'style="fill:#444"' ), 'fill=' ) );
$styled['gradient']   = $c( '<defs><linearGradient id="g"><stop offset="0" style="stop-color:#fa0;stop-opacity:.9"/></linearGradient></defs><path d="M0 0h4v4z" style="fill:url(#g);clip-path:url(#g)"/>' );
$ok( 'an id reference and a stop colour in style are kept', false !== strpos( $styled['gradient'], 'stop-color="#fa0"' ) && false !== strpos( $styled['gradient'], 'fill="url(#g)"' ) && false !== strpos( $styled['gradient'], 'clip-path="url(#g)"' ) );
$styled['empty']      = $c( '<style>   </style><path d="M0 0h4v4z"/>' );
$ok( 'an empty style element is fine', '' !== $styled['empty'] && false === strpos( $styled['empty'], 'style' ) );
$styled['foreign']    = insightweb_svg_clean( '<svg ' . $ns . ' xmlns:x="http://example.org/x"><x:style>@import url(https://evil.example/x)</x:style><path d="M0 0h4v4z"/></svg>' );
$ok( 'a style element of another vocabulary is dropped, not read', '' !== $styled['foreign'] && false === strpos( $styled['foreign'], 'style' ) );
// Declarations that are not kept (the file stays, the declaration goes).
foreach ( array(
	'url to outside'      => 'fill:url(https://evil.example/x)',
	'javascript'          => 'fill:javascript:alert(1)',
	'expression'          => 'fill:expression(alert(1))',
	'backslash escape'    => 'fill:\\72 ed',
	'important'           => 'fill:#f00 !important',
	'comment'             => 'fill:#f00/*x*/',
	'data address'        => 'fill:url(data:image/svg+xml;base64,AAAA)',
	'not a presentation'  => 'background:#f00',
	'behavior'            => 'behavior:url(x.htc)',
	'position'            => 'position:fixed',
	'no colon'            => 'fill',
	'url over lines'      => "fill:url(\n https://evil.example/x)",
) as $name => $decl ) {
	$out = $c( '<path d="M0 0h4v4z" style="' . $decl . '"/>' );
	$ok( "style declaration dropped: $name", '' !== $out && false === strpos( $out, 'fill=' ) && false === strpos( $out, 'background' ) && false === strpos( $out, 'behavior' ) && false === strpos( $out, 'position' ) && $safe( $out ) );
	$out = $c( '<style>.a{' . $decl . '}</style><path class="a" d="M0 0h4v4z"/>' );
	if ( in_array( $name, array( 'backslash escape', 'comment' ), true ) ) { // a backslash or a comment anywhere in a block is outside the strict form: the file is refused.
		$ok( "style block with $name is refused", '' === $out );
		continue;
	}
	$ok( "style block declaration dropped: $name", '' !== $out && false === strpos( $out, 'fill=' ) && $safe( $out ) );
}
$out = $c( '<path d="M0 0h4v4z" style="fill:#f00 !important;stroke:#0f0"/>' );
$ok( 'a dropped declaration does not stop the next one', false !== strpos( $out, 'stroke="#0f0"' ) && false === strpos( $out, 'fill=' ) );
// Style blocks outside the strict form refuse the whole file.
foreach ( array(
	'@import'            => '@import url(https://evil.example/x.css);.a{fill:red}',
	'@media'             => '@media print{.a{fill:red}}',
	'@font-face'         => '@font-face{font-family:x}',
	'star selector'      => '*{fill:red}',
	'type selector'      => 'svg{fill:red}',
	'path selector'      => 'path{fill:red}',
	'id selector'        => '#a{fill:red}',
	'descendant'         => '.a .b{fill:red}',
	'child'              => '.a>.b{fill:red}',
	'pseudo'             => '.a:hover{fill:red}',
	'attribute selector' => '.a[x]{fill:red}',
	'class and type'     => 'path.a{fill:red}',
	'two classes joined' => '.a.b{fill:red}',
	'extra brace'        => '.a{fill:red}}',
	'nested rules'       => '.a{.b{fill:red}}',
	'open brace'         => '.a{fill:red',
	'no braces'          => 'fill:red',
	'comment'            => '/* x */.a{fill:red}',
	'comment inside'     => '.a{fill:red/* x */}',
	'backslash selector' => '.\\61{fill:red}',
	'backslash value'    => '.a{fill:\\72 ed}',
	'bad class name'     => '.1a{fill:red}',
	'html in cdata'      => '.a{fill:red}<![CDATA[<b>]]>',
	'text after rules'   => '.a{fill:red} garbage',
) as $name => $css ) {
	$in = '<svg ' . $ns . '><style>' . ( 'html in cdata' === $name ? '<![CDATA[.a{fill:red}<b>]]>' : $css ) . '</style><path class="a" d="M0 0h4v4z"/></svg>';
	$ok( "style block refused: $name", '' === insightweb_svg_clean( $in ) );
}
$ok( 'style block refused: media attribute', '' === insightweb_svg_clean( '<svg ' . $ns . '><style media="print">.a{fill:red}</style><path d="M0 0h4v4z"/></svg>' ) );
$ok( 'style block refused: another type', '' === insightweb_svg_clean( '<svg ' . $ns . '><style type="text/less">.a{fill:red}</style><path d="M0 0h4v4z"/></svg>' ) );
$ok( 'a refused style block refuses even with a good one before it', '' === insightweb_svg_clean( '<svg ' . $ns . '><style>.a{fill:red}</style><style>svg{fill:blue}</style><path d="M0 0h4v4z"/></svg>' ) );
$ok( 'two good style blocks are applied in document order', false !== strpos( insightweb_svg_clean( '<svg ' . $ns . '><style>.a{fill:#111}</style><style>.a{fill:#222}</style><path class="a" d="M0 0h4v4z"/></svg>' ), 'fill="#222"' ) );
foreach ( $styled as $name => $out ) {
	$ok( "idempotent after style: $name", '' !== $out && $out === insightweb_svg_clean( $out ) );
}

// 5. Idempotent, for every answer above that was kept.
$n = 0;
foreach ( array_merge( array( $good ), array_values( $bypass ), array_map( function ( $f ) use ( $ns, $shape ) { return '<svg ' . $ns . '>' . $f . $shape . '</svg>'; }, array_values( $dropped ) ), array( $deep2 ) ) as $in ) {
	$a = insightweb_svg_clean( $in );
	if ( '' !== $a ) {
		++$n;
		$ok( 'idempotent: ' . substr( $in, 0, 40 ), $a === insightweb_svg_clean( $a ) );
	}
}
$ok( 'idempotent was checked on many kept files', $n >= 20 );

// 6. No leftover libxml state, and no external loading.
foreach ( array( true, false ) as $before ) {
	libxml_use_internal_errors( $before );
	insightweb_svg_clean( $good );
	insightweb_svg_clean( '<svg ' . $ns . '><oops></svg>' );
	$ok( 'libxml error mode restored (' . ( $before ? 'on' : 'off' ) . ')', libxml_use_internal_errors() === $before );
	$ok( 'no libxml errors left behind', array() === libxml_get_errors() );
}
libxml_use_internal_errors( false );
$ok( 'no entity from a file is read', '' === insightweb_svg_clean( '<!DOCTYPE svg [<!ENTITY x SYSTEM "file:///etc/hostname">]><svg ' . $ns . '>' . $shape . '<title>&x;</title></svg>' ) );

echo $fail ? "$fail FAILED of $total\n" : "All $total passed\n";
exit( $fail ? 1 : 0 );
