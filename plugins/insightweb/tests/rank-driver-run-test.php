<?php
/**
 * Tests (no WordPress, no network) for what a ranking driver's weekly run records (includes/integrations/serp-drivers.php):
 *
 * 1. A run whose answers do not show the site records how many keywords it asked, how many answers came back, how many
 *    had an organic result, how many showed the site, the budget left and the credits left, and says so in words.
 * 2. A run whose answers came back with no organic results in any of them is a failed run, not OK with 0 rows.
 * 3. A run that asks nothing says why: the month's budget is used, there are no keywords, or OpenSEO has no trackers.
 * 4. The run log entry carries those counts, so the card can show them.
 *
 * Usage: php plugins/insightweb/tests/rank-driver-run-test.php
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
function _n( $single, $plural, $n ) { return 1 === (int) $n ? $single : $plural; }
function number_format_i18n( $n, $dec = 0 ) { return number_format( (float) $n, $dec ); }
function add_action() {}
function add_filter() {}
function apply_filters( $t, $v ) { return $v; }
function wp_json_encode( $v ) { return json_encode( $v ); }
function untrailingslashit( $s ) { return rtrim( (string) $s, '/' ); }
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
	public function get_col( $q ) { return $GLOBALS['kw_list'] ?? array( 'kw one', 'kw two', 'kw three', 'kw four', 'kw five', 'kw six' ); }
}
$GLOBALS['wpdb']    = new Stand_In_DB();
$GLOBALS['answer']  = 'other';   // other: organic results, none the site; blank: 200 with no organic results; own: the site is in the answer
$GLOBALS['kw_list'] = null;
$GLOBALS['logged']  = array();
$GLOBALS['opseo']   = 'configs';
function wp_safe_remote_get( $url ) {
	if ( false === strpos( $url, '/google' ) ) {
		return array( 'code' => 200, 'body' => '{}', 'headers' => array() ); // the free balance call
	}
	if ( 'blank' === $GLOBALS['answer'] ) {
		return array( 'code' => 200, 'body' => '{"search":"blocked"}', 'headers' => array() );
	}
	$link = 'own' === $GLOBALS['answer'] ? 'https://site.test/a/' : 'https://elsewhere.test/a/';
	return array( 'code' => 200, 'body' => json_encode( array( 'organic_results' => array( array( 'rank' => 1, 'link' => $link ) ) ) ), 'headers' => array() );
}
function wp_safe_remote_post( $url, $args ) {
	$body = json_decode( (string) ( $args['body'] ?? '' ), true );
	if ( 'configs' === $GLOBALS['opseo'] && empty( $body['arguments']['trackerId'] ) ) {
		return array( 'code' => 200, 'body' => '{"data":{"configs":[]}}', 'headers' => array() );
	}
	return array( 'code' => 200, 'body' => '{"data":{"results":{"rows":[]}}}', 'headers' => array() );
}
function wp_remote_retrieve_response_code( $r ) { return $r['code']; }
function wp_remote_retrieve_body( $r ) { return $r['body']; }
function wp_remote_retrieve_headers( $r ) { return $r['headers']; }
function insightweb_si_run_start( $src ) { $GLOBALS['logged'][] = array( 'start', $src ); }
function insightweb_si_run_ok( $src, $info = array() ) { $GLOBALS['logged'][] = array( 'ok', $src, $info ); }
function insightweb_si_run_fail( $src, $msg ) { $GLOBALS['logged'][] = array( 'fail', $src, $msg ); }
// The generic run (integration-drivers.php) is not loaded here: it calls the driver and counts what it stores.
function insightweb_integration_run( $id ) {
	$rows = insightweb_drv_fetch( 'scrapingdog', array( 'value' => 'key' ) );
	return is_wp_error( $rows ) ? $rows : array( 'rows' => count( $rows ), 'skipped' => 0 );
}
require dirname( __DIR__ ) . '/includes/integrations/serp-drivers.php';

$fail = 0;
function chk( $ok, $what ) { global $fail; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n"; if ( ! $ok ) { ++$fail; } }
function fresh() { $GLOBALS['opts']['insightweb_driver_state'] = array(); $GLOBALS['logged'] = array(); }
$data = array( 'value' => 'key' );

// 1. Answers that do not show the site: four asked, four answered, four with organic results, none the site.
fresh();
$GLOBALS['answer'] = 'other';
$rows = insightweb_drv_fetch( 'scrapingdog', $data );
$rep  = insightweb_drv_report();
chk( is_array( $rows ) && 0 === count( $rows ), 'a run the site is not in returns no rows and is not an error' );
chk( 4 === ( $rep['asked'] ?? null ) && 4 === ( $rep['answered'] ?? null ) && 4 === ( $rep['organic'] ?? null ) && 0 === ( $rep['found'] ?? null ), 'the run counts asked 4, answered 4, organic 4, found 0 (' . json_encode( $rep ) . ')' );
chk( 11 === ( $rep['budget_left'] ?? null ), 'the budget left this month is 11 of 15 (' . ( $rep['budget_left'] ?? 'none' ) . ')' );
chk( false !== strpos( insightweb_drv_run_words( $rep ), 'none of the answers' ), 'the words say the site was in none of the answers' );

// 2. Answers come back with no organic results in any of them: the run fails.
fresh();
$GLOBALS['answer'] = 'blank';
$r = insightweb_drv_fetch( 'scrapingdog', $data );
chk( is_wp_error( $r ) && 'insightweb_drv_noresults' === $r->get_error_code(), 'answers with no organic results: the run is failed' );
chk( false !== strpos( is_wp_error( $r ) ? $r->get_error_message() : '', 'no results the reader understands' ), 'the failure says the answers had no results the reader understands' );
chk( 4 === (int) insightweb_drv_state( 'scrapingdog' )['used'], 'the failed run still records the four calls it paid for' );

// 3. Asking nothing says why.
fresh();
$GLOBALS['opts']['insightweb_driver_state'] = array( 'scrapingdog' => array( 'month' => gmdate( 'Y-m' ), 'used' => 15 ) );
$r = insightweb_drv_fetch( 'scrapingdog', $data );
$rep = insightweb_drv_report();
chk( is_array( $r ) && 0 === count( $r ), 'the budget is used up: nothing is asked and the run is not an error' );
chk( 0 === ( $rep['asked'] ?? null ) && 'budget' === ( $rep['reason'] ?? '' ), 'the budget is used up: the run says so' );
chk( 'Nothing asked: month budget used.' === insightweb_drv_run_words( $rep ), 'the budget reason in words (' . insightweb_drv_run_words( $rep ) . ')' );

fresh();
$GLOBALS['kw_list'] = array();
$r = insightweb_drv_fetch( 'scrapingdog', $data );
$rep = insightweb_drv_report();
chk( is_array( $r ) && 0 === count( $r ) && 'no keywords' === ( $rep['reason'] ?? '' ), 'no keywords: nothing is asked, and the run says so, not an error' );
$GLOBALS['kw_list'] = null;

fresh();
$GLOBALS['opseo'] = 'configs';
$r   = insightweb_drv_fetch( 'openseo', array( 'value' => 'https://app.openseo.so/e/tok' ) );
$rep = insightweb_drv_report();
chk( is_array( $r ) && 0 === count( $r ) && 'no trackers' === ( $rep['reason'] ?? '' ), 'OpenSEO with no trackers: the run says so' );

// 4. The run log entry carries the counts.
fresh();
$GLOBALS['answer'] = 'other';
insightweb_drv_run_one_unguarded( 'custom-scrap' );
$ok_entry = null;
foreach ( $GLOBALS['logged'] as $e ) {
	if ( 'ok' === $e[0] ) {
		$ok_entry = $e;
	}
}
chk( null !== $ok_entry && 4 === ( $ok_entry[2]['asked'] ?? null ) && 0 === ( $ok_entry[2]['found'] ?? null ) && array_key_exists( 'rows', $ok_entry[2] ), 'the run log entry keeps the rows and carries asked and found' );

// 5. The run line in words.
chk( 'Asked 10 keywords; the site was in none of the answers; 450 credits left.' === insightweb_drv_run_words( array( 'asked' => 10, 'answered' => 10, 'organic' => 10, 'found' => 0, 'budget_left' => 30, 'credits_left' => 450, 'credits_unit' => 'credits' ) ), 'the run line: asked, none found, credits left' );
chk( 'Asked 3 keywords; the site was in 1 of the 3 answers; $0.50 left.' === insightweb_drv_run_words( array( 'asked' => 3, 'answered' => 3, 'organic' => 3, 'found' => 1, 'credits_left' => 0.5, 'credits_unit' => 'dollars' ) ), 'the run line: some found, dollars left' );
chk( 'Read 2 trackers; 5 keyword positions found.' === insightweb_drv_run_words( array( 'unit' => 'tracker', 'asked' => 2, 'answered' => 2, 'found' => 5, 'credits_left' => null ) ), 'the run line for OpenSEO counts trackers' );
chk( '' === insightweb_drv_run_words( array( 'rows' => 1, 'skipped' => 0 ) ), 'an old run log entry with no counts shows no run line' );

echo $fail ? "\n{$fail} failed\n" : "\nall ok\n";
exit( $fail ? 1 : 0 );
