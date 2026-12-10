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
$got = insightweb_favicon_download( 'https://news.example/favicon.ico' );
t( is_array( $got ) && 'image/png' === $got[1] && is_file( $got[0] ), 'a PNG at /favicon.ico is kept as a temporary file' );
@unlink( $got[0] );
$args = $GLOBALS['CALLS'][0][1];
t( 2 === ( $args['redirection'] ?? null ) && 307200 === ( $args['limit_response_size'] ?? null ), 'the download is capped at two redirects and 300 KB' );

/* 3. What is refused. */
$GLOBALS['REPLY']['https://a.example/favicon.ico'] = array( 'code' => 200, 'body' => '<html><body>not an icon, just a page padded out to be long enough to pass the size check</body></html>' );
$r = insightweb_favicon_download( 'https://a.example/favicon.ico' );
t( is_wp_error( $r ) && 'no_icon' === $r->get_error_code(), 'an HTML page is refused, whatever its Content-Type' );

$GLOBALS['REPLY']['https://b.example/favicon.ico'] = array( 'code' => 200, 'body' => '<svg xmlns="http://www.w3.org/2000/svg"><rect width="9" height="9"/>' . str_repeat( ' ', 200 ) . '</svg>' );
$r = insightweb_favicon_download( 'https://b.example/favicon.ico' );
t( is_wp_error( $r ), 'an SVG is refused (not a kept type)' );

$GLOBALS['REPLY']['https://c.example/favicon.ico'] = array( 'code' => 404, 'body' => str_repeat( 'x', 300 ) );
$r = insightweb_favicon_download( 'https://c.example/favicon.ico' );
t( is_wp_error( $r ) && 'no_icon' === $r->get_error_code(), 'an error answer is refused' );

$GLOBALS['REPLY']['https://d.example/favicon.ico'] = array( 'code' => 200, 'body' => $png . str_repeat( 'x', 307200 ) );
$r = insightweb_favicon_download( 'https://d.example/favicon.ico' );
t( is_wp_error( $r ) && 'too_big' === $r->get_error_code(), 'an answer at the 300 KB limit is refused as too big' );

$GLOBALS['REPLY']['https://e.example/favicon.ico'] = array( 'code' => 200, 'body' => 'PNG' );
$r = insightweb_favicon_download( 'https://e.example/favicon.ico' );
t( is_wp_error( $r ) && 'no_icon' === $r->get_error_code(), 'a tiny answer is refused' );

$GLOBALS['REPLY']['https://f.example/favicon.ico'] = array( 'code' => 200, 'body' => $ico );
$got = insightweb_favicon_download( 'https://f.example/favicon.ico' );
t( is_array( $got ) && 'image/x-icon' === $got[1], 'an ICO file is kept' );
if ( is_array( $got ) ) {
	@unlink( $got[0] );
}

/* Every call went to the referring site itself. */
$hosts = array_map( fn( $c ) => parse_url( $c[0], PHP_URL_HOST ), $GLOBALS['CALLS'] );
t( array() === array_values( array_filter( $hosts, fn( $h ) => false !== strpos( (string) $h, 'google' ) ) ), 'no call went to a Google host' );

echo $fails ? "\n$fails failed\n" : "\nall passed\n";
exit( $fails ? 1 : 0 );
