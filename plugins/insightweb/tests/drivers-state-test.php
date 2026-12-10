<?php
/**
 * Tests (no WordPress, no network) for when a search-results driver records what it spent
 * (includes/integrations/serp-drivers.php):
 *
 * 1. A run the host cuts off mid-loop (a stand-in that stops on the third search) has already recorded the three calls
 *    it made and the two keywords it reached, so next week neither is paid for again.
 * 2. A run that finishes records all its calls and moves the rotation on by the keywords it read.
 * 3. A rate-limited answer (nothing charged) is not counted, and that keyword comes first next time.
 *
 * Usage: php plugins/insightweb/tests/drivers-state-test.php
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
class Host_Time_Limit extends Exception {}
function is_wp_error( $v ) { return $v instanceof WP_Error; }
function __( $s ) { return $s; }
function add_action() {}
function add_filter() {}
function apply_filters( $t, $v ) { return $v; }
function wp_json_encode( $v ) { return json_encode( $v ); }
function wp_strip_all_tags( $s ) { return strip_tags( (string) $s ); }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function home_url( $p = '' ) { return 'https://site.test' . $p; }
function add_query_arg( ...$x ) { return is_array( $x[0] ) ? $x[1] . '?' . http_build_query( $x[0] ) : $x[2] . '?' . rawurlencode( $x[0] ) . '=' . rawurlencode( $x[1] ); }
$GLOBALS['opts'] = array( 'insightweb_drv_domain' => 'site.test' );
function get_option( $k, $d = false ) { return $GLOBALS['opts'][ $k ] ?? $d; }
function update_option( $k, $v ) { $GLOBALS['opts'][ $k ] = $v; return true; }
function insightweb_key_scrub( $m ) { return $m; }
function insightweb_si_rising_market() { return array( 'country' => 'GB', 'language' => 'en' ); }
function insightweb_si_ready() { return true; }
function insightweb_si_table( $t ) { return 'wp_' . $t; }
function insightweb_si_eff_sql() { return 'prio'; }
class Stand_In_DB {
	public function prepare( $q, ...$a ) { return $q; }
	public function get_col( $q ) { return array( 'kw one', 'kw two', 'kw three', 'kw four', 'kw five', 'kw six' ); }
}
$GLOBALS['wpdb'] = new Stand_In_DB();
$GLOBALS['searches'] = 0;
$GLOBALS['kill_at']  = 0;
$GLOBALS['rate_at']  = 0;
function wp_safe_remote_get( $url ) {
	if ( false === strpos( $url, '/google' ) ) {
		return array( 'code' => 200, 'body' => '{}', 'headers' => array() ); // the free balance call
	}
	++$GLOBALS['searches'];
	if ( $GLOBALS['searches'] === $GLOBALS['kill_at'] ) {
		throw new Host_Time_Limit( 'cut off' );
	}
	if ( $GLOBALS['searches'] === $GLOBALS['rate_at'] ) {
		return array( 'code' => 429, 'body' => '{"error":"too many requests"}', 'headers' => array() );
	}
	return array( 'code' => 200, 'body' => json_encode( array( 'organic_results' => array( array( 'rank' => 3, 'link' => 'https://site.test/a/' ) ) ) ), 'headers' => array() );
}
function wp_remote_retrieve_response_code( $r ) { return $r['code']; }
function wp_remote_retrieve_body( $r ) { return $r['body']; }
function wp_remote_retrieve_headers( $r ) { return $r['headers']; }
require dirname( __DIR__ ) . '/includes/integrations/serp-drivers.php';

$fail = 0;
function chk( $ok, $what ) { global $fail; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n"; if ( ! $ok ) { ++$fail; } }
$data = array( 'value' => 'key' );

// 1. Cut off on the third search.
$GLOBALS['kill_at'] = 3;
try {
	insightweb_drv_fetch( 'scrapingdog', $data );
	chk( false, 'the stand-in host stopped the run' );
} catch ( Host_Time_Limit $e ) {
	$st = insightweb_drv_state( 'scrapingdog' );
	chk( 3 === (int) ( $st['used'] ?? 0 ), 'cut off mid-call: the three calls made are recorded (used ' . (int) ( $st['used'] ?? 0 ) . ')' );
	chk( 2 === (int) ( $st['offset'] ?? 0 ), 'cut off mid-call: the two keywords read are passed next time (offset ' . (int) ( $st['offset'] ?? 0 ) . ')' );
}

// 2. A run that finishes.
$GLOBALS['opts']['insightweb_driver_state'] = array();
$GLOBALS['kill_at']                         = 0;
$GLOBALS['searches']                        = 0;
$rows = insightweb_drv_fetch( 'scrapingdog', $data );
$st   = insightweb_drv_state( 'scrapingdog' );
chk( is_array( $rows ) && 4 === count( $rows ), 'a finished run reads its four keywords (a quarter of 15, rounded up)' );
chk( 4 === (int) $st['used'] && 4 === (int) $st['offset'], 'a finished run records four calls and moves the rotation on by four' );

// 3. A rate-limited answer is not charged and comes first next time.
$GLOBALS['opts']['insightweb_driver_state'] = array();
$GLOBALS['searches']                        = 0;
$GLOBALS['rate_at']                         = 2;
insightweb_drv_fetch( 'scrapingdog', $data );
$st = insightweb_drv_state( 'scrapingdog' );
chk( 1 === (int) $st['used'] && 1 === (int) $st['offset'], 'a rate-limited call is not counted, and its keyword comes first next time' );

echo $fail ? "\n{$fail} failed\n" : "\nall ok\n";
exit( $fail ? 1 : 0 );
