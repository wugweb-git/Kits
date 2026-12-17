<?php
/**
 * Tests (no WordPress, no network) for the Cloro credits read (includes/integrations/serp-drivers.php, insightweb_drv_credits):
 *
 * 1. A reply with no "remaining" field is unknown (null), not 0: a working key is not paused by a reply that lacks the number.
 * 2. A reply with a number reads that number.
 * 3. A real 0 stays 0.
 *
 * Usage: php plugins/insightweb/tests/cloro-remaining-test.php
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
	public function get_error_code() { return $this->c; }
}
function is_wp_error( $v ) { return $v instanceof WP_Error; }
function __( $s ) { return $s; }
function add_action() {}
function add_filter() {}
function apply_filters( $t, $v ) { return $v; }
function wp_json_encode( $v ) { return json_encode( $v ); }
function add_query_arg( ...$x ) { return is_array( $x[0] ) ? $x[1] . '?' . http_build_query( $x[0] ) : $x[2] . '?' . rawurlencode( $x[0] ) . '=' . rawurlencode( $x[1] ); }
function insightweb_key_scrub( $m ) { return $m; }
$GLOBALS['opts'] = array();
function get_option( $k, $d = false ) { return $GLOBALS['opts'][ $k ] ?? $d; }
function update_option( $k, $v ) { $GLOBALS['opts'][ $k ] = $v; return true; }
$GLOBALS['reply'] = '{}';
function wp_safe_remote_get( $url, $args = array() ) {
	return array( 'response' => array( 'code' => 200 ), 'body' => $GLOBALS['reply'], 'headers' => array() );
}
function wp_safe_remote_post( $url, $args = array() ) { return wp_safe_remote_get( $url, $args ); }
function wp_remote_retrieve_response_code( $r ) { return $r['response']['code'] ?? 0; }
function wp_remote_retrieve_body( $r ) { return $r['body'] ?? ''; }
function wp_remote_retrieve_headers( $r ) { return $r['headers'] ?? array(); }

require dirname( __DIR__ ) . '/includes/integrations/serp-drivers.php';

$fails = 0;
function chk( string $label, bool $cond ): void {
	global $fails;
	if ( $cond ) {
		echo "ok: $label\n";
		return;
	}
	++$fails;
	echo "FAIL: $label\n";
}

// 1. No "remaining" in the reply: unknown, so the caller does not read it as an empty balance.
$GLOBALS['reply'] = '{"plan":"pro"}';
$r                = insightweb_drv_credits( 'cloro', 'test-key' );
chk( 'cloro: a reply with no remaining is unknown (null), not 0', ! is_wp_error( $r ) && null === $r['left'] );

// 2. A number in the reply is read.
$GLOBALS['reply'] = '{"remaining":42,"perCycle":500}';
$r                = insightweb_drv_credits( 'cloro', 'test-key' );
chk( 'cloro: remaining 42 is read as 42', ! is_wp_error( $r ) && 42.0 === $r['left'] );

// 3. A real zero stays zero.
$GLOBALS['reply'] = '{"remaining":0,"perCycle":500}';
$r                = insightweb_drv_credits( 'cloro', 'test-key' );
chk( 'cloro: remaining 0 stays 0', ! is_wp_error( $r ) && 0.0 === $r['left'] );

echo $fails ? "FAILED: $fails\n" : "all checks passed\n";
exit( $fails ? 1 : 0 );
