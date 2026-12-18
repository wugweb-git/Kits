<?php
/**
 * Tests (no WordPress, no network) for the words Bing's refusals show (includes/integrations/bing.php):
 *
 * 1. A 400 with "NotAuthorized" says the key was refused and what to check, in plain words.
 * 2. Any other 400 keeps Bing's own message, so the link read's retry still sees "answered 400".
 * 3. A 401 keeps Bing's own message (the existing card tests rely on it).
 *
 * Usage: php plugins/insightweb/tests/bing-auth-message-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
class WP_Error {
	public $c;
	public $m;
	public function __construct( $c = '', $m = '' ) { $this->c = $c; $this->m = $m; }
	public function get_error_message() { return $this->m; }
}
function is_wp_error( $v ) { return $v instanceof WP_Error; }
function __( $s ) { return $s; }
function add_action() {}
function add_filter() {}
function insightweb_si_key() { return 'TESTKEY-0123456789'; } // long enough that scrubbing it cannot touch other words
function home_url() { return 'https://site.test/'; }
function add_query_arg( $args, $url ) { return $url . '?' . http_build_query( $args ); }
function wp_remote_retrieve_response_code( $r ) { return $r['code']; }
function wp_remote_retrieve_body( $r ) { return $r['body']; }
$GLOBALS['reply'] = array( 'code' => 200, 'body' => '{}' );
function wp_remote_get( $url, $args = array() ) { return $GLOBALS['reply']; }
require dirname( __DIR__ ) . '/includes/integrations/bing.php';

$fail = 0;
function chk( $ok, $what ) { global $fail; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n"; if ( ! $ok ) { ++$fail; } }

$GLOBALS['reply'] = array( 'code' => 400, 'body' => json_encode( array( 'Message' => 'NotAuthorized' ) ) );
$r = insightweb_si_bing_call( 'GetQueryStats' );
chk( is_wp_error( $r ) && 'Bing refused the API key. Check the key in Bing Webmaster Tools and that this site is verified there.' === $r->get_error_message(), '1: a NotAuthorized 400 says the key was refused and what to check' );
chk( is_wp_error( $r ) && false === strpos( $r->get_error_message(), 'NotAuthorized' ), '1: Bing\'s own code is not shown' );

$GLOBALS['reply'] = array( 'code' => 400, 'body' => json_encode( array( 'Message' => 'Bad link' ) ) );
$r = insightweb_si_bing_call( 'GetUrlLinks' );
chk( is_wp_error( $r ) && 'Bing GetUrlLinks answered 400. Bad link' === $r->get_error_message(), '2: another 400 keeps Bing\'s message, so the link retry still matches " 400"' );

$GLOBALS['reply'] = array( 'code' => 401, 'body' => json_encode( array( 'Message' => 'Unauthorized' ) ) );
$r = insightweb_si_bing_call( 'GetLinkCounts' );
chk( is_wp_error( $r ) && 'Bing GetLinkCounts answered 401. Unauthorized' === $r->get_error_message(), '3: a 401 keeps Bing\'s message' );

echo $fail ? "\n$fail failed\n" : "\nall passed\n";
exit( $fail ? 1 : 0 );
