<?php
/**
 * Tests (no WordPress, no network) for the driver budget per saved entry (includes/integrations/serp-drivers.php):
 *
 * 1. Two saved entries of one kind keep separate budgets: after one entry has spent its month, the other still reads its full quarter.
 * 2. An existing single entry keeps the count it already has this month (carry-over from the kind's record).
 * 3. With two entries, the kind's old count is not split between them: each starts from its own record.
 *
 * Usage: php plugins/insightweb/tests/driver-budget-per-entry-test.php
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


// The saved custom entries (the stand-in for insightweb_custom_all()).
$GLOBALS['entries'] = array();
function insightweb_custom_all() { return $GLOBALS['entries']; }

$fail = 0;
function chk( $ok, $what ) { global $fail; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n"; if ( ! $ok ) { ++$fail; } }
$ka = array( 'value' => 'key-a', 'id' => 'custom-a', 'kind' => 'scrapingdog' );
$kb = array( 'value' => 'key-b', 'id' => 'custom-b', 'kind' => 'scrapingdog' );
$both = array( 'a' => array( 'kind' => 'scrapingdog', 'label' => 'A' ), 'b' => array( 'kind' => 'scrapingdog', 'label' => 'B' ) );

// 1. Two entries of one kind: A spends its month (three runs of four), then B still reads a full quarter.
$GLOBALS['entries'] = $both;
$GLOBALS['opts']['insightweb_driver_state'] = array();
$GLOBALS['searches'] = 0;
for ( $i = 0; $i < 3; $i++ ) { insightweb_drv_fetch( 'scrapingdog', $ka ); }
$sa = insightweb_drv_state( 'scrapingdog', 'custom-a' );
chk( 12 === (int) ( $sa['used'] ?? 0 ), 'entry A records its own twelve calls (used ' . (int) ( $sa['used'] ?? 0 ) . ')' );
$rows_b = insightweb_drv_fetch( 'scrapingdog', $kb );
$sb     = insightweb_drv_state( 'scrapingdog', 'custom-b' );
chk( is_array( $rows_b ) && 4 === count( $rows_b ), 'entry B reads a full quarter (4 keywords) while A has spent 12 of its 15 (read ' . ( is_array( $rows_b ) ? count( $rows_b ) : 'error' ) . ')' );
chk( 4 === (int) ( $sb['used'] ?? 0 ), 'entry B records its own four calls (used ' . (int) ( $sb['used'] ?? 0 ) . ')' );
chk( 12 === (int) insightweb_drv_state( 'scrapingdog', 'custom-a' )['used'], 'entry A is unchanged by B (used 12)' );

// 2. Carry-over: one entry of the kind, with a count already this month, keeps that count.
$GLOBALS['entries'] = array( 'a' => array( 'kind' => 'scrapingdog', 'label' => 'A' ) );
$GLOBALS['opts']['insightweb_driver_state'] = array( 'scrapingdog' => array( 'month' => gmdate( 'Y-m' ), 'used' => 6, 'offset' => 0 ) );
$GLOBALS['searches'] = 0;
$rows_a = insightweb_drv_fetch( 'scrapingdog', $ka );
$sa     = insightweb_drv_state( 'scrapingdog', 'custom-a' );
chk( 10 === (int) ( $sa['used'] ?? 0 ), 'the one saved entry keeps its six calls this month and adds four (used ' . (int) ( $sa['used'] ?? 0 ) . ')' );
chk( is_array( $rows_a ) && 4 === count( $rows_a ), 'the one saved entry still reads a quarter of the budget left (4)' );

// 3. Two entries and an old kind-wide count: the count is not split; each starts from its own record.
$GLOBALS['entries'] = $both;
$GLOBALS['opts']['insightweb_driver_state'] = array( 'scrapingdog' => array( 'month' => gmdate( 'Y-m' ), 'used' => 6, 'offset' => 0 ) );
$GLOBALS['searches'] = 0;
insightweb_drv_fetch( 'scrapingdog', $ka );
$sa = insightweb_drv_state( 'scrapingdog', 'custom-a' );
$sb = insightweb_drv_state( 'scrapingdog', 'custom-b' );
chk( 4 === (int) ( $sa['used'] ?? 0 ), 'with two entries, A starts from its own record, not the old six (used ' . (int) ( $sa['used'] ?? 0 ) . ')' );
chk( 0 === (int) ( $sb['used'] ?? 0 ), 'with two entries, B starts at zero, not the old six (used ' . (int) ( $sb['used'] ?? 0 ) . ')' );

echo $fail ? "\n{$fail} failed\n" : "\nall ok\n";
exit( $fail ? 1 : 0 );
