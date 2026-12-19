<?php
/**
 * MailWeb: no route and no setting gives anything away to the wrong person. Two checks, no WordPress needed:
 * 1. Every REST route MailWeb registers has a permission callback, and the only open one is the GET "ready" answer on
 *    /mail-in (it returns the word "ready" and nothing else).
 * 2. The options that hold a password, token or secret are registered without show_in_rest, so GET /wp/v2/settings
 *    as an administrator never lists them.
 *
 * Usage: php plugins/mailweb/tests/rest-permissions-test.php
 *
 * @package mailweb
 */

if ( ! defined( 'ABSPATH' ) && 'cli' === PHP_SAPI ) {
	define( 'ABSPATH', __DIR__ . '/' );
}
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable -- a command-line test runner with WordPress stubs.

$fail = 0;
function t( $ok, $name ) {
	global $fail;
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n";
	if ( ! $ok ) {
		++$fail;
	}
}

$root  = dirname( __DIR__ );
$files = array();
$it    = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root . '/includes', FilesystemIterator::SKIP_DOTS ) );
foreach ( $it as $f ) {
	// The tenant-profiles file is held code: it is not loaded (tools/validate/check-held-code.py).
	if ( 'php' === $f->getExtension() && false === strpos( $f->getPathname(), 'tenant-profiles.php' ) ) {
		$files[] = $f->getPathname();
	}
}

$routes = 0;
$open   = array();
foreach ( $files as $file ) {
	$src = (string) file_get_contents( $file );
	$n   = preg_match_all( '/register_rest_route\s*\(/', $src );
	if ( ! $n ) {
		continue;
	}
	$routes += $n;
	$p       = preg_match_all( '/[\'"]permission_callback[\'"]\s*=>/', $src );
	$rel     = substr( $file, strlen( $root ) + 1 );
	// rest.php registers through one closure ($route) that takes the permission callback as a required argument.
	t( $p >= $n || 'includes/rest/rest.php' === $rel, "$rel: every register_rest_route has a permission_callback ($n routes, $p callbacks)" );
	if ( preg_match_all( '/[\'"]permission_callback[\'"]\s*=>\s*[\'"]?__return_true/', $src, $m ) ) {
		$open[ $rel ] = count( $m[0] );
	}
}
t( $routes >= 10, 'found the routes (' . $routes . ')' );
t( array( 'includes/modules/inbox/mail-in.php' => 1 ) === $open, 'the only open permission_callback is the GET ready answer on /mail-in: ' . json_encode( $open ) );

$rest = (string) file_get_contents( $root . '/includes/rest/rest.php' );
t( false === strpos( $rest, '__return_true' ), 'rest.php never uses __return_true as a permission' );
t( 1 === preg_match( '/function \(\s*string \$path,\s*string \$method,\s*callable \$perm,/', $rest ), 'rest.php: the route helper requires a callable permission' );

$mail_in = (string) file_get_contents( $root . '/includes/modules/inbox/mail-in.php' );
t( 1 === preg_match( "/'methods'\s*=>\s*'GET',\s*'permission_callback'\s*=>\s*'__return_true',\s*'callback'\s*=>\s*fn\(\) => new WP_REST_Response\(\s*array\(\s*'status' => 'ready',\s*'method' => 'POST',\s*\),\s*200/s", $mail_in ), 'the open GET on /mail-in returns only status and method' );
t( false !== strpos( $mail_in, "'permission_callback' => 'mailweb_webhook_permission'" ), 'POST /mail-in is behind the webhook permission' );

// 2. Settings: stubs for the few WordPress functions the file calls while it builds the list.
$GLOBALS['opts'] = array();
function get_option( $n, $d = false ) { return $GLOBALS['opts'][ $n ] ?? $d; }
function sanitize_key( $k ) { return strtolower( preg_replace( '/[^a-z0-9_\-]/i', '', (string) $k ) ); }
function add_action() {}
function add_filter() {}
function apply_filters( $t, $v ) { return $v; }
function __( $s ) { return $s; }
function esc_html__( $s ) { return $s; }
function is_admin() { return false; }
$GLOBALS['opts']['mailweb_box_addresses'] = array( 'info' => 'x', 'sales' => 'y' );
require $root . '/includes/settings/settings-save.php';
$set = mailweb_registered_settings();
t( count( $set ) > 10, 'settings list built (' . count( $set ) . ' options)' );
$bad = array();
foreach ( $set as $name => $args ) {
	if ( preg_match( '/smtp|token|secret|password|passwd|api_key/i', $name ) && ! empty( $args['show_in_rest'] ) ) {
		$bad[] = $name;
	}
}
t( array() === $bad, 'no option holding a password, token or secret has show_in_rest: ' . implode( ',', $bad ) );
t( isset( $set['mailweb_smtp'] ) || isset( $set['mailweb_api_token'] ), 'the secret-bearing options exist in the list (the check is not empty)' );
foreach ( array( 'mailweb_smtp', 'mailweb_api_token', 'mailweb_secret_info', 'mailweb_secret_sales' ) as $n ) {
	if ( isset( $set[ $n ] ) ) {
		t( false === $set[ $n ]['show_in_rest'], "$n is not shown in REST" );
	}
}

echo $fail ? "\n$fail failed\n" : "\nall ok\n";
exit( $fail ? 1 : 0 );
