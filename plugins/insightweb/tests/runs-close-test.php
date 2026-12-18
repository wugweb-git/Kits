<?php
/**
 * Tests (no WordPress) that a run is never left "started" (audit item 23):
 *
 * 1. insightweb_si_run_guard(): a PHP error inside a job closes the run it opened as failed, names the error's class and
 *    place but not its text, and leaves a run it did not open (a dry run) alone. A job that returns passes its result.
 * 2. The Clarity, Bing crawl, Bing keyword, Google Alerts and crawl-check runs go through the guard.
 * 3. URL Inspection opens no run when there is nothing to inspect (cap 0), and closes its open run when Search Console
 *    is disconnected mid-queue: with what it did, or as failed when it did nothing.
 *
 * Usage: php plugins/insightweb/tests/runs-close-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
define( 'INSIGHTWEB_DIR', dirname( __DIR__ ) . '/' );
const DAY_IN_SECONDS    = 86400;
const HOUR_IN_SECONDS   = 3600;
const MINUTE_IN_SECONDS = 60;

$GLOBALS['O'] = array();
function __( $s ) { return $s; }
function _n( $a, $b, $n ) { return 1 === $n ? $a : $b; }
function number_format_i18n( $n ) { return (string) $n; }
function add_action() {}
function add_filter() {}
function apply_filters( $t, $v ) { return 'insightweb_si_inspect_cap' === $t ? ( $GLOBALS['CAP'] ?? $v ) : $v; }
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['O'] ) ? $GLOBALS['O'][ $k ] : $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['O'][ $k ] = $v; return true; }
function add_option( $k, $v, $d = '', $a = null ) { if ( array_key_exists( $k, $GLOBALS['O'] ) ) { return false; } $GLOBALS['O'][ $k ] = $v; return true; }
function delete_option( $k ) { unset( $GLOBALS['O'][ $k ] ); return true; }
function wp_date( $f, $t = null ) { return gmdate( $f, null === $t ? time() : $t ); }
function get_post_types() { return array( 'post' ); }
function get_posts() { return array(); }
function wp_next_scheduled() { return true; }
function insightweb_si_ready() { return true; }
function insightweb_si_table( $t ) { return 'wp_insightweb_' . $t; }
function insightweb_conn_blocked( $id ) { return ! empty( $GLOBALS['BLOCKED'] ); }
function wp_cache_delete( $k, $g = '' ) { return true; }
function wp_cache_set( $k, $v, $g = '', $t = 0 ) { return true; }
/** Test stand-in for $wpdb over $GLOBALS['O']: the three statement shapes the run-log lock uses (A24). */
class LockDb {
	public $options = 'wp_options';
	public $posts   = 'wp_posts';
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
$GLOBALS['wpdb'] = new LockDb();

$fails = 0;
function t( $ok, $name ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { ++$fails; } }

require_once INSIGHTWEB_DIR . 'includes/db/run-log.php';
require_once INSIGHTWEB_DIR . 'includes/functions/inspect-order.php';
require_once INSIGHTWEB_DIR . 'includes/integrations/search-console-types.php';

/* 1. The guard. */
$out = insightweb_si_run_guard( 'clarity', fn( $x ) => array( 'rows' => $x ), 3 );
t( array( 'rows' => 3 ) === $out, 'a job that returns passes its result through' );

$out = insightweb_si_run_guard(
	'clarity',
	function () {
		insightweb_si_run_start( 'clarity' );
		throw new RuntimeException( 'GET https://api.example/?key=SECRET failed' );
	}
);
$r = insightweb_si_runs()['clarity'];
t( ! insightweb_si_run_open( 'clarity' ), 'a job that throws leaves no run open' );
t( false !== strpos( (string) $r['error']['message'], 'RuntimeException' ) && false !== strpos( (string) $r['error']['message'], 'runs-close-test.php:' ), 'the error names the class and place' );
t( false === strpos( (string) $r['error']['message'], 'SECRET' ) && false === strpos( (string) $out['error'], 'SECRET' ), 'the error text (which can hold a key) is not logged' );

update_option( INSIGHTWEB_SI_RUNS, array( 'bing_kw' => array( 'ok' => time() - 50, 'error' => null, 'started' => time() - 60 ) ) );
insightweb_si_run_guard( 'bing_kw', function () { throw new TypeError( 'x' ); } );
t( null === insightweb_si_runs()['bing_kw']['error'], 'a dry run that throws logs nothing (it opened no run)' );

/* 2. The runs go through the guard. */
foreach ( array(
	'clarity.php'     => array( 'insightweb_si_clarity_run' => 'clarity' ),
	'alerts.php'      => array( 'insightweb_si_alerts_run' => 'alerts' ),
	'bing-crawl.php'  => array( 'insightweb_si_bing_crawl_run' => 'bing_crawl', 'insightweb_si_bing_kw_run' => 'bing_kw' ),
	'crawl-check.php' => array( 'insightweb_si_crawl_run' => 'crawl-in' ),
) as $file => $fns ) {
	$src = (string) file_get_contents( INSIGHTWEB_DIR . 'includes/integrations/' . $file );
	foreach ( $fns as $fn => $key ) {
		t( false !== strpos( $src, "return insightweb_si_run_guard( '$key', '{$fn}_unguarded'," ), "$fn runs through the guard under '$key'" );
	}
}

/* 3. URL Inspection. */
$GLOBALS['O'] = array();
$GLOBALS['CAP'] = 0;
insightweb_si_inspect_start();
t( empty( insightweb_si_runs()['inspect'] ), 'cap 0: no inspection run is opened' );

$GLOBALS['O']       = array();
$GLOBALS['BLOCKED'] = true;
update_option( INSIGHTWEB_SI_INSPECT_QUEUE, array( 'd' => wp_date( 'Y-m-d' ), 'todo' => array( '/a', '/b' ), 'done' => 3, 'indexed' => 2, 'errors' => array(), 'refused' => '' ) );
update_option( INSIGHTWEB_SI_RUNS, array( 'inspect' => array( 'ok' => time() - DAY_IN_SECONDS, 'started' => time() - 30 ) ) );
insightweb_si_inspect_step();
$r = insightweb_si_runs()['inspect'];
t( ! insightweb_si_run_open( 'inspect' ) && 'Stopped after 3 pages: Search Console disconnected' === $r['error']['message'], 'disconnected mid-queue: the run closes as failed, saying how many pages it did' );
t( empty( $r['ok'] ) || (int) $r['ok'] < (int) $r['error']['time'], 'disconnected mid-queue: the run is not logged as good' );

update_option( INSIGHTWEB_SI_INSPECT_QUEUE, array( 'd' => wp_date( 'Y-m-d' ), 'todo' => array( '/a' ), 'done' => 0, 'refused' => '' ) );
update_option( INSIGHTWEB_SI_RUNS, array( 'inspect' => array( 'ok' => time() - DAY_IN_SECONDS, 'started' => time() - 30 ) ) );
insightweb_si_inspect_step();
$r = insightweb_si_runs()['inspect'];
t( ! insightweb_si_run_open( 'inspect' ) && 'Stopped after 0 pages: Search Console disconnected' === $r['error']['message'], 'disconnected before any page: the run closes as failed' );

update_option( INSIGHTWEB_SI_RUNS, array( 'inspect' => array( 'ok' => time() - 5, 'error' => null, 'started' => time() - 30 ) ) );
insightweb_si_inspect_step();
t( null === insightweb_si_runs()['inspect']['error'], 'a closed run is not logged again on the next step' );

/* 4. A fatal (time or memory limit) skips the catch: the shutdown hook closes the run as failed. */
$GLOBALS['O'] = array();
insightweb_si_guard_watch( 'bing_kw', time() );
update_option( INSIGHTWEB_SI_RUNS, array( 'bing_kw' => array( 'ok' => 0, 'started' => time() ) ) );
insightweb_si_guard_shutdown();
t( ! insightweb_si_run_open( 'bing_kw' ) && false !== strpos( (string) insightweb_si_runs()['bing_kw']['error']['message'], 'stopped before it finished' ), 'a fatal left open is closed as failed at shutdown' );
t( array() === insightweb_si_guard_watch(), 'a finished guard is no longer watched (nothing to close at shutdown)' );
update_option( INSIGHTWEB_SI_RUNS, array( 'clarity' => array( 'ok' => time() - 10, 'started' => time() - 100 ) ) );
insightweb_si_guard_watch( 'clarity', time() - 20 );
insightweb_si_guard_shutdown();
t( null === ( insightweb_si_runs()['clarity']['error'] ?? null ), 'a run that finished before this request is left as it was' );

/* 5. The server log never gets a key value or a query-string value. */
$GLOBALS['F']['x'] = true;
$msg = insightweb_si_log_scrubbed( 'GET https://api.example/v1/x?apikey=SECRET123&q=k fails' );
t( false === strpos( $msg, 'SECRET123' ) && false !== strpos( $msg, 'apikey=…' ) && false !== strpos( $msg, 'q=…' ), 'a request URL in the log has its query values removed' );

echo $fails ? "\n$fails failed\n" : "\nall passed\n";
exit( $fails ? 1 : 0 );
