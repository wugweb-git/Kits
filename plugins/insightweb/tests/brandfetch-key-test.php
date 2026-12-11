<?php
/**
 * Tests (no WordPress) for the Brandfetch key test (admin/sections/settings/icons.php), key faults, branch iw/key-brandfetch-test:
 *
 * 1. The key test calls Brandfetch's credential check (GET /v2/viewer), not a brand lookup that spends a credit.
 * 2. A 403 says why: no credits, an invalid key, or a plan without the endpoint, each with what the owner must change.
 * 3. A 401 or 403 with no reason given keeps the generic message; a 200 passes.
 *
 * Usage: php plugins/insightweb/tests/brandfetch-key-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
define( 'INSIGHTWEB_DIR', dirname( __DIR__ ) . '/' );

function __( $s ) { return $s; }
function esc_html( $s ) { return $s; }
function add_action() {}
function add_filter() {}
function get_option( $k, $d = false ) { return $d; }
function update_option() { return true; }
function sanitize_key( $s ) { return strtolower( preg_replace( '/[^a-z0-9_\-]/i', '', (string) $s ) ); }
class WP_Error {
	public $code;
	public $message;
	public function __construct( $code = '', $message = '' ) { $this->code = $code; $this->message = $message; }
	public function get_error_message() { return $this->message; }
}
function is_wp_error( $v ) { return $v instanceof WP_Error; }
function wp_safe_remote_get( $url, $args = array() ) { $GLOBALS['HTTP']['seen'][] = $url; return $GLOBALS['HTTP']['reply']; }
function wp_remote_retrieve_response_code( $r ) { return $r['code']; }
function wp_remote_retrieve_body( $r ) { return $r['body'] ?? ''; }
function wp_remote_retrieve_header( $r, $name ) { return $r['headers'][ strtolower( $name ) ] ?? ''; }

$GLOBALS['HTTP'] = array( 'seen' => array(), 'reply' => array() );
require_once INSIGHTWEB_DIR . 'admin/sections/settings/icons.php';

$fails = 0;
function t( $ok, $name ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { ++$fails; } }
function test_key( $reply ) { $GLOBALS['HTTP']['reply'] = $reply; return insightweb_key_test_brandfetch( 'stub-value' ); }

// 1. The credential check.
test_key( array( 'code' => 200, 'body' => '{}' ) );
t( 'https://api.brandfetch.io/v2/viewer' === end( $GLOBALS['HTTP']['seen'] ), '1: the key test calls GET /v2/viewer' );

// 2. Why a 403 happened.
$r = test_key( array( 'code' => 403, 'headers' => array( 'x-bf-error' => 'no_api_credits' ), 'body' => '' ) );
t( is_wp_error( $r ) && false !== strpos( $r->get_error_message(), 'credits' ) && false === strpos( $r->get_error_message(), 'Check it is a Brand API key' ), '2: no credits: the message says the account needs credits, not a key change' );
$r = test_key( array( 'code' => 403, 'headers' => array( 'x-bf-error' => 'api_key_invalid' ), 'body' => '' ) );
t( is_wp_error( $r ) && false !== strpos( $r->get_error_message(), 'new Brand API key' ), '2: invalid key: the message says to create a new Brand API key' );
$r = test_key( array( 'code' => 403, 'headers' => array( 'x-bf-error' => 'paid_plan_required' ), 'body' => '' ) );
t( is_wp_error( $r ) && false !== strpos( $r->get_error_message(), 'plan' ), '2: paid plan required: the message names the plan' );
$r = test_key( array( 'code' => 403, 'headers' => array(), 'body' => '{"message":"no_api_credits"}' ) );
t( is_wp_error( $r ) && false !== strpos( $r->get_error_message(), 'credits' ), '2: the reason is read from the body too' );

// 3. Nothing given, and success.
$r = test_key( array( 'code' => 401, 'headers' => array(), 'body' => '' ) );
t( is_wp_error( $r ) && false !== strpos( $r->get_error_message(), 'refused the key (401)' ), '3: a 401 with no reason keeps the generic refusal' );
t( true === test_key( array( 'code' => 200, 'body' => '{}' ) ), '3: a 200 passes' );

echo $fails ? "\n$fails failed\n" : "\nall passed\n";
exit( $fails ? 1 : 0 );
