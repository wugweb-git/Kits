<?php
/**
 * The Amplitude tag's inline code in both orders the consent block can produce: the SDK is there already, or the inline code
 * runs while the loader is still downloading. Builds the tag with the real builder, takes its inline script, and runs it in
 * Node (tests/fixtures/amplitude-order-harness.cjs) with a stand-in page and SDK. Proves exactly one init and one Page Viewed
 * in every order, a bounded wait, and no throw. Skips when Node is not installed.
 *
 * @package insightweb
 */

// phpcs:disable -- a plain test.
define( 'ABSPATH', '/' );
function __( $s ) { return $s; }
function add_action() {}
function add_filter() {}
function apply_filters( $t, $v ) { return $v; }
require_once __DIR__ . '/../includes/integrations/amplitude.php';

$node = trim( (string) shell_exec( 'command -v node 2>/dev/null' ) );
if ( '' === $node ) {
	echo "SKIP: node is not installed\n";
	exit( 0 );
}
$html = insightweb_amplitude_tag( 'a1b2c3d4e5f6', insightweb_amplitude_settings( array() ) );
if ( ! preg_match_all( '#<script\b[^>]*>(.*?)</script>#s', $html, $m ) || 2 !== count( $m[1] ) ) {
	echo "FAIL the tag has two scripts\n";
	exit( 1 );
}
$file = tempnam( sys_get_temp_dir(), 'iwamp' );
file_put_contents( $file, $m[1][1] );
$out  = array();
$code = 0;
exec( escapeshellarg( $node ) . ' ' . escapeshellarg( __DIR__ . '/fixtures/amplitude-order-harness.cjs' ) . ' ' . escapeshellarg( $file ) . ' 2>&1', $out, $code );
unlink( $file );
echo implode( "\n", $out ) . "\n";
exit( $code ? 1 : 0 );
