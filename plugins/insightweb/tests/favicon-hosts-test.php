<?php
/**
 * Favicon host allow-list: insightweb_favicon_host_ok() and insightweb_favicon_sources(), taken from the source file and run on
 * their own (no WordPress).
 *
 * Usage: php plugins/insightweb/tests/favicon-hosts-test.php
 *
 * @package insightweb
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput -- a command-line test runner.

$GLOBALS['flt'] = array();
function apply_filters( $tag, $value ) {
	return array_key_exists( $tag, $GLOBALS['flt'] ) ? $GLOBALS['flt'][ $tag ] : $value;
}

$src = file_get_contents( __DIR__ . '/../includes/integrations/referrer-icons.php' );
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
if ( preg_match( '/^const INSIGHTWEB_FAVICON_SECOND_LEVEL = .*?;$/m', $src, $c ) ) {
	eval( $c[0] ); // phpcs:ignore Squiz.PHP.Eval -- the second-level labels the registrable domain uses.
}
foreach ( array( 'insightweb_favicon_host_ok', 'insightweb_favicon_sources', 'insightweb_favicon_meta_icons', 'insightweb_favicon_same_site', 'insightweb_favicon_registrable' ) as $fn ) {
	if ( ! preg_match( '/^function ' . $fn . '\(.*?^\}/ms', $src, $m ) ) {
		fwrite( STDERR, "FAIL: $fn not found\n" );
		exit( 1 );
	}
	eval( $m[0] ); // phpcs:ignore Squiz.PHP.Eval -- the function under test.
}

$fail = 0;
$ok   = function ( $name, $cond ) use ( &$fail ) {
	if ( ! $cond ) {
		$fail++;
		echo "FAIL: $name\n";
	}
};
$h = 'insightweb_favicon_host_ok';
foreach ( array( 'example.com', 'news.bbc.co.uk', 'a-b.example.org', 'xn--e1afmkfd.xn--p1ai' ) as $good ) {
	$ok( "accepts $good", $h( $good ) );
}
foreach ( array( '', 'localhost', '127.0.0.1', '10.0.0.5', '[::1]', 'intranet', 'printer.local', 'db.internal', 'a.b.localhost', 'exa mple.com', 'example.com/x', 'example.com:8080', '-bad.example.com', 'user@example.com', str_repeat( 'a', 260 ) . '.com' ) as $bad ) {
	$ok( 'refuses ' . substr( $bad, 0, 20 ), ! $h( $bad ) );
}
$GLOBALS['flt']['insightweb_favicon_hosts'] = array( 'example.com', 'news.org' );
$ok( 'allow-list lets the host in', $h( 'example.com' ) );
$ok( 'allow-list lets a subdomain in', $h( 'www.example.com' ) );
$ok( 'allow-list keeps others out', ! $h( 'other.com' ) );
$ok( 'allow-list is not a suffix match', ! $h( 'badexample.com' ) );
unset( $GLOBALS['flt']['insightweb_favicon_hosts'] );
$s = insightweb_favicon_sources( 'example.com' );
$ok( 'only the site itself is asked (no third-party favicon service)', array( 'https://example.com/favicon.ico' ) === $s && false === strpos( implode( ' ', $s ), 'google' ) );
$s = insightweb_favicon_sources( 'example.com', array( 'https://cdn.example.com/icon-192.png' ) );
$ok( 'the icon the page names comes first', 'https://cdn.example.com/icon-192.png' === $s[0] && 2 === count( $s ) );
$html = '<head><link rel="stylesheet" href="/a.css"><link rel="icon" href="/fav-32.png" sizes="32x32"><link rel="icon" href="logo.svg" type="image/svg+xml">'
	. "<link rel='apple-touch-icon' href='//cdn.example.com/touch.png'><LINK REL=\"shortcut icon\" HREF=\"https://example.com/favicon.ico\"><link rel=\"icon\" href=\"data:image/png;base64,xx\"></head>";
$m = insightweb_favicon_meta_icons( $html, 'example.com' );
$ok( 'meta: apple-touch-icon (180) before the 32 px icon', 'https://cdn.example.com/touch.png' === ( $m[0] ?? '' ) && in_array( 'https://example.com/fav-32.png', $m, true ) );
$ok( 'meta: SVG, data: and stylesheets left out; at most three', ! preg_grep( '/svg|data:|a\.css/', $m ) && count( $m ) <= 3 );
$ok( 'meta: relative address made absolute on the host', in_array( 'https://example.com/fav-32.png', insightweb_favicon_meta_icons( '<link rel="icon" href="fav-32.png">', 'example.com' ), true ) );
$ok( 'meta: no link tags, no icons', array() === insightweb_favicon_meta_icons( '<html></html>', 'example.com' ) );
echo $fail ? "$fail failed\n" : "favicon host tests: all passed\n";
exit( $fail ? 1 : 0 );
