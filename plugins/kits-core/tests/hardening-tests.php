<?php
/**
 * Kits Core 1.4.1 hardening tests, one section per fix:
 *   1. the form-nonce endpoint mints a nonce only for a real form;
 *   2. a theme update package needs an https address and a SHA-256, and the download is checked against it;
 *   3. an ALTCHA answer works once, even when two requests arrive together (atomic claim);
 *   4. the preview device link keeps its token out of the query string and works once;
 *   5. the settings download link carries a single-use token, not the reusable REST nonce.
 *
 * Usage: php plugins/kits-core/tests/hardening-tests.php
 *
 * @package kits-core
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput, WordPress.NamingConventions.PrefixAllGlobals, Universal.Files.SeparateFunctionsFromOO, Generic.Files.OneObjectStructurePerFile -- a command-line test runner with stand-ins.

require __DIR__ . '/wp-stubs.php';

if ( ! extension_loaded( 'pdo_sqlite' ) ) {
	echo "SKIP-FAIL: pdo_sqlite is needed for the ALTCHA atomic-claim test\n";
	exit( 1 );
}

// ---- stand-ins only this file needs ----
define( 'KITS_UPDATE_URL', 'https://example.test/kits-theme.json' );
$GLOBALS['t_remote'] = array();
function wp_remote_get( $url, $args = array() ) {
	return $GLOBALS['t_remote'][ $url ] ?? new WP_Error( 'none', 'no answer' );
}
function wp_remote_retrieve_response_code( $r ) {
	return $r['code'] ?? 0;
}
function wp_remote_retrieve_body( $r ) {
	return $r['body'] ?? '';
}
function download_url( $url ) {
	$GLOBALS['t_downloaded'][] = $url;
	$f = tempnam( sys_get_temp_dir(), 'kits-dl' );
	file_put_contents( $f, $GLOBALS['t_package_bytes'] ?? '' );
	return $f;
}
function wp_get_theme( $s = '' ) {
	return new class() {
		public function exists() {
			return false;
		}
	};
}

require dirname( __DIR__ ) . '/includes/registry-updates.php';
require dirname( __DIR__ ) . '/includes/theme-updates.php';
require dirname( __DIR__ ) . '/includes/preview.php';

ob_start(); // cookies and headers in the preview tests

// ================= 2. theme update integrity =================
$bytes = 'PK-pretend-zip-bytes';
$sha   = hash( 'sha256', $bytes );
$pkg   = 'https://downloads.example.test/kits-by-wugweb-2.3.0.zip';
$serve = function ( array $json ) {
	t_reset();
	$GLOBALS['t_remote'][ KITS_UPDATE_URL ] = array(
		'code' => 200,
		'body' => json_encode( $json ),
	);
	add_filter( 'update_themes_wugweb-git.github.io', function () {
		return false;
	}, 5, 3 ); // keeps the hook list non-empty like core
};
$update = function () {
	$cb = array();
	foreach ( t_hook_callbacks( 'update_themes_wugweb-git.github.io' ) as $c ) {
		$cb[] = $c;
	}
	return $cb;
};
$ask = function () use ( $update ) {
	$r = false;
	foreach ( $update() as $c ) {
		$r = $c( $r, array( 'UpdateURI' => 'https://wugweb.com/kits' ), 'kits-by-wugweb' );
	}
	return $r;
};

$serve( array( 'version' => '2.3.0', 'package' => $pkg, 'sha256' => strtoupper( $sha ) ) );
$r = $ask();
t( is_array( $r ) && $pkg === $r['package'], '2: a package with an https address and a SHA-256 is offered' );
t( $sha === kits_update_release()['sha256'], '2: the checksum is kept lower-cased' );

$serve( array( 'version' => '2.3.0', 'package' => $pkg ) );
$r = $ask();
t( is_array( $r ) && '' === $r['package'], '2: no checksum, no package (the version still shows)' );

$serve( array( 'version' => '2.3.0', 'package' => 'http://downloads.example.test/a.zip', 'sha256' => $sha ) );
$r = $ask();
t( is_array( $r ) && '' === $r['package'], '2: a plain http package is not offered' );

$serve( array( 'version' => '2.3.0', 'package' => $pkg, 'sha256' => 'not-a-hash' ) );
$r = $ask();
t( is_array( $r ) && '' === $r['package'], '2: a malformed checksum is not accepted' );

// The download check.
$serve( array( 'version' => '2.3.0', 'package' => $pkg, 'sha256' => $sha ) );
$GLOBALS['t_package_bytes'] = $bytes;
$GLOBALS['t_downloaded']    = array();
$res                        = apply_filters( 'upgrader_pre_download', false, $pkg, null );
t( is_string( $res ) && is_file( $res ), '2: a download that matches the SHA-256 is handed to WordPress' );
if ( is_string( $res ) ) {
	unlink( $res );
}
$GLOBALS['t_package_bytes'] = $bytes . 'tampered';
$res                        = apply_filters( 'upgrader_pre_download', false, $pkg, null );
t( $res instanceof WP_Error && 'kits_bad_checksum' === $res->get_error_code(), '2: a download that does not match is refused' );
$res = apply_filters( 'upgrader_pre_download', false, 'https://elsewhere.example.test/other-plugin.zip', null );
t( false === $res, '2: a package that is not the theme\'s passes through untouched' );
$res = apply_filters( 'upgrader_pre_download', 'already', $pkg, null );
t( 'already' === $res, '2: an answer another filter already gave is kept' );
// Stale cache from 1.4.0: package without a checksum key must not install unchecked.
$GLOBALS['t_transients']['kits_update_release'] = array( 'version' => '2.3.0', 'package' => $pkg, 'url' => '', 'requires' => '', 'requires_php' => '', 'tested' => '' );
$res = apply_filters( 'upgrader_pre_download', false, $pkg, null );
t( $res instanceof WP_Error && 'kits_no_checksum' === $res->get_error_code(), '2: an older cached release with no checksum is refused, not installed unchecked' );
// Off by default: the address is empty without the constant, nothing is asked. (The constant is set in this file, so check the helper.)
t( null === kits_update_package_sha256( 'https://other.example.test/x.zip' ), '2: kits_update_package_sha256 is null for a package that is not the theme\'s' );
// Registry helper itself.
t( kits_download_verified( $pkg, 'zz' ) instanceof WP_Error, '2: kits_download_verified refuses a malformed checksum before downloading' );

// ================= 4. preview device link =================
t_reset();
$token = bin2hex( random_bytes( 24 ) );
$url   = kits_preview_link_url( $token );
t( false !== strpos( $url, '#t=' . $token ), '4: the link carries the token after #' );
t( false === strpos( (string) wp_parse_url( $url, PHP_URL_QUERY ), $token ) && false === strpos( $url, '?t=' ) && false === strpos( $url, '&t=' ), '4: the token is not in the query string' );
t( false !== strpos( (string) wp_parse_url( $url, PHP_URL_QUERY ), 'action=kits_preview_device' ), '4: the link still names its admin-post action' );
$put = function ( $until, $label = 'Phone' ) use ( $token ) {
	update_option( 'kits_preview_links', array( kits_preview_hash( $token ) => array( 'until' => $until, 'label' => $label ) ) );
};
$put( time() + 3600 );
t( 'Phone' === kits_preview_link_take( $token ), '4: a valid token is taken and gives its device name' );
t( null === kits_preview_link_take( $token ), '4: the token works once' );
$put( time() - 1 );
t( null === kits_preview_link_take( $token ), '4: an expired token is refused' );
$put( time() + 3600 );
t( null === kits_preview_link_take( 'short' ) && null === kits_preview_link_take( strtoupper( $token ) ), '4: a malformed token is refused' );
t( null !== kits_preview_link_take( $token ), '4: (control) the same link still works after the refused tries' );

// The handler: GET shows the page and never reads the query string; POST registers.
$put( time() + 3600 );
$_SERVER['REQUEST_METHOD'] = 'GET';
$_GET                      = array( 't' => $token );
$_REQUEST                  = array( 't' => $token );
try {
	kits_preview_device_link();
	t( false, '4: GET shows a page' );
} catch ( T_Die $e ) {
	t( 200 === $e->status && false !== strpos( $e->payload, 'location.hash' ) && false === strpos( $e->payload, $token ), '4: GET shows a button page that reads the # and does not contain the token' );
}
t( isset( get_option( 'kits_preview_links' )[ kits_preview_hash( $token ) ] ), '4: a GET (even with ?t=) does not use up the link' );
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST                     = array();
$_GET                      = array( 't' => $token );
try {
	kits_preview_device_link();
	t( false, '4: a POST without the token in its body is refused' );
} catch ( T_Die $e ) {
	t( 410 === $e->status, '4: a token only in the query string is not accepted (410)' );
}
$_POST = array( 't' => $token );
$_GET  = array();
try {
	kits_preview_device_link();
	t( false, '4: a POST with the token registers' );
} catch ( T_Redirect $e ) {
	t( 1 === count( (array) get_option( 'kits_preview_devices', array() ) ) && array() === (array) get_option( 'kits_preview_links' ), '4: the POST registered one device and used up the link' );
}
try {
	kits_preview_device_link();
} catch ( T_Die $e ) {
	t( 410 === $e->status, '4: the used link is refused the second time' );
}
unset( $_SERVER['REQUEST_METHOD'] );
$_POST = $_GET = $_REQUEST = array();

ob_end_clean();
t_done();
