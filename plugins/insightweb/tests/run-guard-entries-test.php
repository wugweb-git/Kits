<?php
/**
 * Every run entry point that the cron or an admin action starts goes through insightweb_si_run_guard(), so a PHP error
 * closes the run as failed instead of leaving it "started" (audit A23). Eleven entry points, each with the run key it
 * writes in the run log.
 *
 * 1. Wiring: each entry point is a wrapper that calls the guard with its run key and the *_unguarded body.
 * 2. Behaviour: a PHP error inside a job for each run key closes that run as failed, with its run not open afterwards.
 *
 * Plain PHP with stand-ins for WordPress. Usage: php plugins/insightweb/tests/run-guard-entries-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
const DAY_IN_SECONDS    = 86400;
const MINUTE_IN_SECONDS = 60;
ini_set( 'error_log', '/dev/null' ); // The guard logs the exception; keep the test output clean.
$GLOBALS['O'] = array();
function __( $s ) { return $s; }
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['O'] ) ? $GLOBALS['O'][ $k ] : $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['O'][ $k ] = $v; return true; }
function add_option( $k, $v, $d = '', $a = null ) { if ( array_key_exists( $k, $GLOBALS['O'] ) ) { return false; } $GLOBALS['O'][ $k ] = $v; return true; }
function delete_option( $k ) { unset( $GLOBALS['O'][ $k ] ); return true; }
function insightweb_key( $n ) { return 'insightweb_' . $n; }
function wp_cache_delete( $k, $g = '' ) { return true; }
function wp_cache_set( $k, $v, $g = '', $t = 0 ) { return true; }
/** Test stand-in for $wpdb over $GLOBALS['O']: the three statement shapes the run-log lock uses (A24). */
class LockDb {
	public $options = 'wp_options';
	public function prepare( $q, ...$a ) {
		if ( 1 === count( $a ) && is_array( $a[0] ) ) {
			$a = $a[0];
		}
		$i = 0;
		return preg_replace_callback( '/%[sdi]/', function ( $m ) use ( &$i, $a ) {
			$v = $a[ $i++ ];
			if ( '%d' === $m[0] ) { return (string) (int) $v; }
			if ( '%i' === $m[0] ) { return (string) $v; }
			return "'" . $v . "'";
		}, $q );
	}
	public function get_var( $q ) {
		$v = preg_match( "/option_name = '([^']*)'/", $q, $m ) ? ( $GLOBALS['O'][ $m[1] ] ?? '' ) : '';
		return is_array( $v ) ? serialize( $v ) : $v; // a database row holds the serialised log
	}
	public function get_results( $q ) { return array(); }
	public function query( $q ) {
		preg_match_all( "/'([^']*)'/", $q, $v );
		if ( 0 === strpos( $q, 'UPDATE' ) ) {
			list( $new, $key, $old ) = $v[1];
			if ( ( $GLOBALS['O'][ $key ] ?? null ) === $old ) { $GLOBALS['O'][ $key ] = $new; return 1; }
			return 0;
		}
		if ( 0 === strpos( $q, 'DELETE' ) ) {
			list( $key, $val ) = $v[1];
			if ( ( $GLOBALS['O'][ $key ] ?? null ) === $val ) { unset( $GLOBALS['O'][ $key ] ); return 1; }
			return 0;
		}
		return 0;
	}
}
global $wpdb;
$wpdb = new LockDb();
require_once dirname( __DIR__ ) . '/includes/db/run-log.php';

$fail = 0;
$t    = function ( bool $ok, string $what ) use ( &$fail ): void {
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n";
	if ( ! $ok ) {
		++$fail;
	}
};

$inc = dirname( __DIR__ ) . '/includes/';
$src = array(
	'bing'       => (string) file_get_contents( $inc . 'integrations/bing.php' ),
	'ga4'        => (string) file_get_contents( $inc . 'integrations/ga4.php' ),
	'glimpse'    => (string) file_get_contents( $inc . 'integrations/glimpse.php' ),
	'gsc'        => (string) file_get_contents( $inc . 'integrations/search-console-types.php' ),
	'drivers'    => (string) file_get_contents( $inc . 'integrations/serp-drivers.php' ),
	'rec'        => (string) file_get_contents( $inc . 'cron/rec-daily.php' ),
	'cron'       => (string) file_get_contents( $inc . 'cron/cron.php' ),
	'imports'    => (string) file_get_contents( $inc . 'imports/tool-imports.php' ),
	'psi'        => (string) file_get_contents( $inc . 'integrations/pagespeed.php' ),
);

// Entry point => [ file, run key as written in the call, the body's name, the body's signature ].
$entries = array(
	'insightweb_si_bing_run'       => array( 'bing', "'bing'", 'insightweb_si_bing_run_unguarded' ),
	'insightweb_si_ga4_run'        => array( 'ga4', "'ga4'", 'insightweb_si_ga4_run_unguarded' ),
	'insightweb_si_glimpse_run'    => array( 'glimpse', "'glimpse'", 'insightweb_si_glimpse_run_unguarded' ),
	'insightweb_si_gsc_types_run'  => array( 'gsc', "'gsc_types'", 'insightweb_si_gsc_types_run_unguarded' ),
	'insightweb_si_inspect_start'  => array( 'gsc', "'inspect'", 'insightweb_si_inspect_start_unguarded' ),
	'insightweb_drv_run_one'       => array( 'drivers', '$id', 'insightweb_drv_run_one_unguarded' ),
	'insightweb_rec_daily'         => array( 'rec', "'recs'", 'insightweb_rec_daily_unguarded' ),
	'insightweb_si_daily'          => array( 'cron', "'gsc'", 'insightweb_si_daily_unguarded' ),
	'insightweb_si_rollup_cron'    => array( 'cron', "'rollup'", 'insightweb_si_rollup_cron_unguarded' ),
	'insightweb_si_tool_import'    => array( 'imports', "'rising_' . \$tool", 'insightweb_si_tool_import_unguarded' ),
	'insightweb_si_psi_start'      => array( 'psi', "'psi'", 'insightweb_si_psi_start_unguarded' ),
);
foreach ( $entries as $fn => $e ) {
	list( $file, $key, $body ) = $e;
	$code                      = $src[ $file ];
	$t( false !== strpos( $code, "function {$body}(" ), "wiring: {$fn} keeps its body as {$body}" );
	$t( (bool) preg_match( '/function ' . preg_quote( $fn, '/' ) . '\(.*?\{\s*(?:return )?insightweb_si_run_guard\(\s*' . preg_quote( $key, '/' ) . ",\s*'" . preg_quote( $body, '/' ) . "'/s", $code ), "wiring: {$fn} calls the guard with run key {$key}" );
}

// Behaviour: a PHP error inside a job for each run key closes that run as failed.
foreach ( array( 'bing', 'ga4', 'glimpse', 'gsc_types', 'inspect', 'drv_test', 'recs', 'gsc', 'rollup', 'rising_test', 'psi' ) as $key ) {
	$GLOBALS['O'] = array();
	$out          = insightweb_si_run_guard(
		$key,
		function () use ( $key ) {
			insightweb_si_run_start( $key );
			throw new RuntimeException( 'boom' );
		}
	);
	$r = insightweb_si_runs()[ $key ] ?? array();
	$t( is_array( $out ) && isset( $out['error'] ), "guard {$key}: the caller gets the error back" );
	$t( isset( $r['error']['message'] ) && false !== strpos( $r['error']['message'], 'PHP error' ), "guard {$key}: the run is logged as failed" );
	$t( false === insightweb_si_run_open( $key ), "guard {$key}: no run is left open" );
}

echo $fail ? "$fail failed\n" : "All passed\n";
exit( $fail ? 1 : 0 );
