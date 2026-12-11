<?php
/**
 * Logo helpers (admin/sections/settings/icons.php): the Brandfetch host list, the SVG cleaner, the answer picker and the PNG check, taken from the
 * source file and run on their own (no WordPress). The Brandfetch calls themselves are tested against a mocked HTTP layer
 * (pre_http_request) on a WordPress site: see tests/brand-logos-wp-test.php.
 *
 * Usage: php plugins/insightweb/tests/brand-logos-test.php
 *
 * @package insightweb
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput -- a command-line test runner.

const ABSPATH                     = '/';
const INSIGHTWEB_BRANDFETCH_MAX   = 307200;
const INSIGHTWEB_BRANDFETCH_HOSTS = array( 'api.brandfetch.io', 'cdn.brandfetch.io' );
const INSIGHTWEB_CONTEXTDEV_HOSTS = array( 'media.context.dev' ); // A15: the logo host Context.dev answers with (unverified live).
function __( $s ) {
	return $s;
}
function wp_parse_url( $u ) {
	return parse_url( $u ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
}

$src = file_get_contents( __DIR__ . '/../admin/sections/settings/icons.php' );
foreach ( array( 'insightweb_brandfetch_host_ok', 'insightweb_svg_clean', 'insightweb_brandfetch_pick', 'insightweb_is_png', 'insightweb_contextdev_host_ok', 'insightweb_contextdev_pick', 'insightweb_contextdev_refused_host', 'insightweb_contextdev_host_message' ) as $fn ) {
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
foreach ( array( 'https://cdn.brandfetch.io/x/logo.svg', 'https://api.brandfetch.io/v2/brands/a.com' ) as $good ) {
	$ok( "host ok $good", insightweb_brandfetch_host_ok( $good ) );
}
foreach ( array( 'http://cdn.brandfetch.io/x', 'https://evil.example/cdn.brandfetch.io', 'https://cdn.brandfetch.io.evil.com/x', 'https://cdn.brandfetch.io:8443/x', 'https://u@cdn.brandfetch.io/x', 'ftp://cdn.brandfetch.io/x', '' ) as $bad ) {
	$ok( "host refused $bad", ! insightweb_brandfetch_host_ok( $bad ) );
}
$dirty = '<svg xmlns="http://www.w3.org/2000/svg" onload="x()"><script>alert(1)</script><foreignObject><div/></foreignObject><a href="https://evil.example/x"><path d="M0 0h1" onclick="y()"/></a><use xlink:href="#a"/><style>@import url(x)</style></svg>';
$clean = insightweb_svg_clean( $dirty );
$ok( 'svg kept', '' !== $clean && false !== strpos( $clean, '<path' ) );
foreach ( array( '<script', 'foreignObject', 'onload', 'onclick', 'evil.example', '<style' ) as $gone ) {
	$ok( "svg loses $gone", false === stripos( $clean, $gone ) );
}
$ok( 'svg keeps inner link', false !== strpos( $clean, '#a' ) );
$ok( 'doctype refused', '' === insightweb_svg_clean( '<!DOCTYPE svg [<!ENTITY x "y">]><svg></svg>' ) );
$ok( 'not svg refused', '' === insightweb_svg_clean( '<html></html>' ) );
$ok( 'too big refused', '' === insightweb_svg_clean( '<svg>' . str_repeat( 'a', INSIGHTWEB_BRANDFETCH_MAX ) . '</svg>' ) );
$brand = array( 'logos' => array(
	array( 'type' => 'logo', 'formats' => array( array( 'format' => 'png', 'src' => 'https://cdn.brandfetch.io/a.png' ) ) ),
	array( 'type' => 'icon', 'formats' => array( array( 'format' => 'png', 'src' => 'https://cdn.brandfetch.io/i.png' ), array( 'format' => 'svg', 'src' => 'https://cdn.brandfetch.io/i.svg' ), array( 'format' => 'jpeg', 'src' => 'https://cdn.brandfetch.io/i.jpg' ), array( 'format' => 'svg', 'src' => 'https://evil.example/i.svg' ) ) ),
) );
$pick = insightweb_brandfetch_pick( $brand );
$ok( 'icon svg first', ( $pick[0][0] ?? '' ) === 'https://cdn.brandfetch.io/i.svg' );
$ok( 'icon png second', ( $pick[1][0] ?? '' ) === 'https://cdn.brandfetch.io/i.png' );
$ok( 'wide logo last', ( $pick[2][0] ?? '' ) === 'https://cdn.brandfetch.io/a.png' );
$ok( 'no jpeg, no foreign host', 3 === count( $pick ) );
$ok( 'png magic', insightweb_is_png( "\x89PNG\r\n\x1a\nxxxx" ) && ! insightweb_is_png( 'GIF89a' ) );

// Context.dev (A15): only https addresses on its own logo host are taken; a logo from any other host is never fetched.
foreach ( array( 'https://media.context.dev/x/logo.png', 'https://media.context.dev/x/logo.svg?v=2' ) as $good ) {
	$ok( "context.dev host ok $good", insightweb_contextdev_host_ok( $good ) );
}
foreach ( array( 'http://media.context.dev/x.png', 'https://media.context.dev.evil.example/x.png', 'https://evil.example/media.context.dev', 'https://media.context.dev:8443/x.png', 'https://u@media.context.dev/x.png', 'https://context.dev/x.png', '' ) as $bad ) {
	$ok( "context.dev host refused $bad", ! insightweb_contextdev_host_ok( $bad ) );
}
$cdj = array( 'brand' => array( 'logos' => array(
	array( 'url' => 'https://media.context.dev/a.png', 'type' => 'logo', 'mode' => 'light' ),
	array( 'url' => 'https://media.context.dev/i.svg', 'type' => 'icon', 'mode' => 'dark' ),
	array( 'url' => 'https://evil.example/i.svg', 'type' => 'icon', 'mode' => 'light' ),
	array( 'url' => 'https://media.context.dev.evil.example/i.png', 'type' => 'icon', 'mode' => 'light' ),
	array( 'url' => 'http://media.context.dev/i.png', 'type' => 'icon', 'mode' => 'light' ),
) ) );
$cp = insightweb_contextdev_pick( $cdj );
$ok( 'context.dev pick: icon first, then the wide logo; foreign and http logos dropped', array( 'https://media.context.dev/i.svg', 'https://media.context.dev/a.png' ) === $cp );
// A15 addition: a logo refused for its host is named, so the card says which host to check.
$ok( 'refused host is named', 'evil.example' === insightweb_contextdev_refused_host( array( 'brand' => array( 'logos' => array( array( 'url' => 'https://evil.example/i.svg' ) ) ) ) ) );
$ok( 'the refused host is lower case', 'evil.example' === insightweb_contextdev_refused_host( array( 'brand' => array( 'logos' => array( array( 'url' => 'https://Evil.EXAMPLE/i.svg' ) ) ) ) ) );
$ok( 'an allowed host is not a refusal, even over http', '' === insightweb_contextdev_refused_host( array( 'brand' => array( 'logos' => array( array( 'url' => 'http://media.context.dev/a.png' ) ) ) ) ) );
$ok( 'no logos, no refused host', '' === insightweb_contextdev_refused_host( array() ) );
$ok( 'the message names the host and says it is not allowed', 'Context.dev returned a logo from evil.example, which is not an allowed host.' === insightweb_contextdev_host_message( 'evil.example' ) );
if ( $fail ) {
	exit( 1 );
}
echo "brand logos: all passed\n";
