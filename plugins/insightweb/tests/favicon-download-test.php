<?php
/**
 * Tests (no WordPress, no network) for the referring-site icon download (includes/integrations/referrer-icons.php):
 *
 * 1. Only the referring site is asked: its home page's icons, then its /favicon.ico. No Google address anywhere.
 * 2. The download uses the safe HTTP API with at most two redirects and a 300 KB limit.
 * 3. A PNG, ICO, JPEG, GIF or WebP is kept; HTML, SVG, an error page, a tiny or an oversized answer is refused.
 *
 * The WordPress HTTP and image functions are stand-ins: wp_get_image_mime() here checks the file's own first bytes the
 * way WordPress does for these types.
 *
 * Usage: php plugins/insightweb/tests/favicon-download-test.php
 *
 * @package insightweb
 */

if ( ! function_exists( 'wp_parse_url' ) ) {
	function wp_parse_url( $u, $c = -1 ) { return parse_url( (string) $u, $c ); } // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- stands in for WordPress's own.
}

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
define( 'INSIGHTWEB_DIR', dirname( __DIR__ ) . '/' );

$GLOBALS['REPLY'] = array();
$GLOBALS['CALLS'] = array();
function __( $s ) { return $s; }
function add_action() {}
function add_filter() {}
function apply_filters( $t, $v ) { return $v; }
function home_url( $p = '' ) { return 'https://me.example' . $p; }
function sanitize_title( $s ) { return strtolower( preg_replace( '/[^a-z0-9]+/i', '-', $s ) ); }
class WP_Error {
	public $code;
	public $message;
	public function __construct( $c = '', $m = '' ) { $this->code = $c; $this->message = $m; }
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
}
function is_wp_error( $v ) { return $v instanceof WP_Error; }
function wp_safe_remote_get( $url, $args = array() ) {
	$GLOBALS['CALLS'][] = array( $url, $args );
	return $GLOBALS['REPLY'][ $url ] ?? array( 'code' => 404, 'body' => '' );
}
function wp_remote_retrieve_response_code( $r ) { return $r['code']; }
function wp_remote_retrieve_body( $r ) { return $r['body']; }
function wp_remote_retrieve_header( $r, $name ) { return $r['headers'][ $name ] ?? ''; }
function wp_tempnam( $p = '' ) { return tempnam( sys_get_temp_dir(), 'iwt' ); }
function wp_delete_file( $f ) { @unlink( $f ); }
function wp_get_image_mime( $file ) {
	$b = (string) file_get_contents( $file, false, null, 0, 12 );
	if ( 0 === strpos( $b, "\x89PNG" ) ) { return 'image/png'; }
	if ( 0 === strpos( $b, "\x00\x00\x01\x00" ) ) { return 'image/x-icon'; }
	if ( 0 === strpos( $b, "\xFF\xD8\xFF" ) ) { return 'image/jpeg'; }
	if ( 0 === strpos( $b, 'GIF8' ) ) { return 'image/gif'; }
	if ( 0 === strpos( $b, 'RIFF' ) && 'WEBP' === substr( $b, 8, 4 ) ) { return 'image/webp'; }
	return false;
}

$fails = 0;
function t( $ok, $name ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { ++$fails; } }

require_once INSIGHTWEB_DIR . 'includes/integrations/referrer-icons.php';

$png = "\x89PNG\r\n\x1a\n" . str_repeat( 'x', 200 );
$ico = "\x00\x00\x01\x00" . str_repeat( 'x', 200 );

/* 1. Only the site itself. */
$src = insightweb_favicon_sources( 'news.example', array( 'https://cdn.news.example/icon.png' ) );
t( array( 'https://cdn.news.example/icon.png', 'https://news.example/favicon.ico' ) === $src, 'the icons the page names, then /favicon.ico: nothing else' );
t( ! preg_match( '/google/i', implode( ' ', $src ) ), 'no Google address is in the list' );

/* 2. The safe API with its limits. */
$GLOBALS['REPLY']['https://news.example/favicon.ico'] = array( 'code' => 200, 'body' => $png );
$got = insightweb_favicon_download( 'https://news.example/favicon.ico', 'news.example' );
t( is_array( $got ) && 'image/png' === $got[1] && is_file( $got[0] ), 'a PNG at /favicon.ico is kept as a temporary file' );
@unlink( $got[0] );
$args = $GLOBALS['CALLS'][0][1];
t( 0 === ( $args['redirection'] ?? null ) && 307200 === ( $args['limit_response_size'] ?? null ), 'the download is capped at 300 KB, with redirects followed by hand (redirection 0)' );

/* 3. What is refused. */
$GLOBALS['REPLY']['https://a.example/favicon.ico'] = array( 'code' => 200, 'body' => '<html><body>not an icon, just a page padded out to be long enough to pass the size check</body></html>' );
$r = insightweb_favicon_download( 'https://a.example/favicon.ico', 'a.example' );
t( is_wp_error( $r ) && 'no_icon' === $r->get_error_code(), 'an HTML page is refused, whatever its Content-Type' );

$GLOBALS['REPLY']['https://b.example/favicon.ico'] = array( 'code' => 200, 'body' => '<svg xmlns="http://www.w3.org/2000/svg"><rect width="9" height="9"/>' . str_repeat( ' ', 200 ) . '</svg>' );
$r = insightweb_favicon_download( 'https://b.example/favicon.ico', 'b.example' );
t( is_wp_error( $r ), 'an SVG is refused (not a kept type)' );

$GLOBALS['REPLY']['https://c.example/favicon.ico'] = array( 'code' => 404, 'body' => str_repeat( 'x', 300 ) );
$r = insightweb_favicon_download( 'https://c.example/favicon.ico', 'c.example' );
t( is_wp_error( $r ) && 'no_icon' === $r->get_error_code(), 'an error answer is refused' );

$GLOBALS['REPLY']['https://d.example/favicon.ico'] = array( 'code' => 200, 'body' => $png . str_repeat( 'x', 307200 ) );
$r = insightweb_favicon_download( 'https://d.example/favicon.ico', 'd.example' );
t( is_wp_error( $r ) && 'too_big' === $r->get_error_code(), 'an answer at the 300 KB limit is refused as too big' );

$GLOBALS['REPLY']['https://e.example/favicon.ico'] = array( 'code' => 200, 'body' => 'PNG' );
$r = insightweb_favicon_download( 'https://e.example/favicon.ico', 'e.example' );
t( is_wp_error( $r ) && 'no_icon' === $r->get_error_code(), 'a tiny answer is refused' );

$GLOBALS['REPLY']['https://f.example/favicon.ico'] = array( 'code' => 200, 'body' => $ico );
$got = insightweb_favicon_download( 'https://f.example/favicon.ico', 'f.example' );
t( is_array( $got ) && 'image/x-icon' === $got[1], 'an ICO file is kept' );
if ( is_array( $got ) ) {
	@unlink( $got[0] );
}

/* Every call went to the referring site itself. */
$hosts = array_map( fn( $c ) => parse_url( $c[0], PHP_URL_HOST ), $GLOBALS['CALLS'] );
t( array() === array_values( array_filter( $hosts, fn( $h ) => false !== strpos( (string) $h, 'google' ) ) ), 'no call went to a Google host' );

/* 4. Only the referring site's own domain (the host, www., subdomains). */
t( insightweb_favicon_same_site( 'https://news.example/a.png', 'news.example' ), '4: the host itself is the site' );
t( insightweb_favicon_same_site( 'https://cdn.news.example/a.png', 'news.example' ), '4: a subdomain of the site is the site' );
t( insightweb_favicon_same_site( 'https://www.news.example/a.png', 'news.example' ), '4: www. is the site' );
t( ! insightweb_favicon_same_site( 'https://cdn.elsewhere.test/a.png', 'news.example' ), '4: a CDN on another domain is refused' );
t( ! insightweb_favicon_same_site( 'https://news.example.evil.test/a.png', 'news.example' ), '4: a host that only starts with the site name is refused' );
t( ! insightweb_favicon_same_site( 'https://evilnews.example/a.png', 'news.example' ), '4: a host that ends with the site name without a dot is refused' );
t( insightweb_favicon_same_site( 'https://cdn.shop.example.co.uk/a.png', 'shop.example.co.uk' ), '4: a two-part ending keeps the site as the registrable domain' );
t( ! insightweb_favicon_same_site( 'https://cdn.other.co.uk/a.png', 'shop.example.co.uk' ), '4: another site under the same two-part ending is refused' );
t( 'example.com' === insightweb_favicon_registrable( 'shop.example.com' ), '4: the registrable domain of a subdomain' );

/* 5. A third-party icon in the page is not asked, and the site's own /favicon.ico is the next place. */
$src = insightweb_favicon_sources( 'news.example', array( 'https://cdn.elsewhere.test/icon.png', 'https://news.example/icon-192.png' ) );
t( array( 'https://news.example/icon-192.png', 'https://news.example/favicon.ico' ) === $src, '5: a third-party icon named by the page is dropped' );

/* 6. A third-party icon address is refused before any request is made to it. */
$GLOBALS['CALLS'] = array();
$r = insightweb_favicon_download( 'https://cdn.elsewhere.test/icon.png', 'news.example' );
t( is_wp_error( $r ) && array() === $GLOBALS['CALLS'], '6: a third-party icon is refused and no request is made to it' );

/* 7. A redirect to another domain is refused, and the other domain is never asked. */
$GLOBALS['REPLY']['https://news.example/favicon.ico'] = array( 'code' => 302, 'headers' => array( 'location' => 'https://evil.test/x.png' ), 'body' => '' );
$GLOBALS['CALLS'] = array();
$r = insightweb_favicon_download( 'https://news.example/favicon.ico', 'news.example' );
$asked = array_map( fn( $c ) => parse_url( $c[0], PHP_URL_HOST ), $GLOBALS['CALLS'] );
t( is_wp_error( $r ) && ! in_array( 'evil.test', $asked, true ), '7: a cross-domain redirect is refused and evil.test is never requested' );

/* 8. A redirect to the same site is followed by hand, and the icon is kept. */
$GLOBALS['REPLY']['https://news.example/favicon.ico'] = array( 'code' => 301, 'headers' => array( 'location' => 'https://www.news.example/icon.png' ), 'body' => '' );
$GLOBALS['REPLY']['https://www.news.example/icon.png'] = array( 'code' => 200, 'body' => $png );
$GLOBALS['CALLS'] = array();
$r = insightweb_favicon_download( 'https://news.example/favicon.ico', 'news.example' );
t( is_array( $r ) && 'image/png' === $r[1], '8: a same-site redirect is followed by hand and the icon is kept' );
if ( is_array( $r ) ) { @unlink( $r[0] ); }
t( 2 === count( $GLOBALS['CALLS'] ) && 0 === ( $GLOBALS['CALLS'][0][1]['redirection'] ?? -1 ), '8: each hop is a request with redirection 0' );

/* 9. Too many redirects are refused. */
$GLOBALS['REPLY']['https://news.example/a1'] = array( 'code' => 302, 'headers' => array( 'location' => '/a2' ), 'body' => '' );
$GLOBALS['REPLY']['https://news.example/a2'] = array( 'code' => 302, 'headers' => array( 'location' => '/a3' ), 'body' => '' );
$GLOBALS['REPLY']['https://news.example/a3'] = array( 'code' => 302, 'headers' => array( 'location' => '/a4' ), 'body' => '' );
$r = insightweb_favicon_download( 'https://news.example/a1', 'news.example' );
t( is_wp_error( $r ), '9: a chain of more than two redirects is refused' );

echo $fails ? "\n$fails failed\n" : "\nall passed\n";
exit( $fails ? 1 : 0 );
