<?php
/**
 * PageSpeed queue (includes/integrations/pagespeed.php): a call that the host's time limit cuts off is tried twice, then
 * skipped and listed as an error. Before, the saved queue kept that call at its front, so every five-minute step ran it
 * again and the rest of the queue waited (test report, owner's list: "retried every 5 min").
 *
 * Plain PHP with stand-ins for WordPress. The cut-off is a Throwable that leaves the step mid-call, as a time limit does.
 *
 * Usage: php plugins/insightweb/tests/psi-timeout-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
const INSIGHTWEB_SI_PSI_FLAG = 50; // RankWeb → Settings in the plugin; a value for the test.
const MINUTE_IN_SECONDS      = 60; // WordPress constant.

$GLOBALS['OPT']    = array();
$GLOBALS['SCRIPT'] = array(); // Outcome of each call in order: 'die' (the module fails, and the HTTP fallback is cut off) or 'ok'.
$GLOBALS['SEEN']   = array(); // Each URL the module was asked for, in order.
$GLOBALS['RUNLOG'] = array();

function apply_filters( $h, $v ) { return $v; }
function add_action() {}
function __( $t, $d = '' ) { return $t; }
function get_option( $k, $d = false ) { return $GLOBALS['OPT'][ $k ] ?? $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['OPT'][ $k ] = $v; return true; }
function wp_next_scheduled( $h ) { return false; }
function wp_schedule_single_event( $t, $h ) { return true; }
function wp_clear_scheduled_hook( $h ) { return 0; }
function wp_date( $f, $t = null ) { return gmdate( $f, $t ?? time() ); }
function insightweb_si_ready() { return true; }
function insightweb_conn_blocked( $k ) { return $GLOBALS['BLOCKED'] ?? false; }
function insightweb_si_key( $k ) { return ''; }
function insightweb_si_run_start( $k ) {}
function insightweb_si_run_beat( $k ) {}
function insightweb_si_run_ok( $k, $i ) { $GLOBALS['RUNLOG'][] = array( 'ok', $k ); }
function insightweb_si_run_fail( $k, $m ) { $GLOBALS['RUNLOG'][] = array( 'fail', $k ); }
function insightweb_si_obs_put( ...$a ) { return 1; }
function insightweb_si_path( $p ) { return $p; }
function insightweb_si_with_module( $name, $cb ) { return $cb( new Fake_Psi_Module() ); }
function add_query_arg( $a, $u ) { return $u; }
function wp_remote_get( $u, $a = array() ) { throw new Error( 'cut off by the host time limit' ); } // The HTTP fallback runs past the limit.
function is_wp_error( $x ) { return $x instanceof WP_Error; }
function home_url( $p ) { return 'https://site.test' . $p; }
function wp_json_encode( $x ) { return json_encode( $x ); }
class WP_Error {
	private $m;
	public function __construct( $c = '', $m = '' ) { $this->m = (string) $m; }
	public function get_error_message() { return $this->m; }
}
class Fake_Psi_Module {
	public function get_data( $name, $args ) {
		$GLOBALS['SEEN'][] = $args['url'];
		$o                 = array_shift( $GLOBALS['SCRIPT'] ) ?? 'ok';
		if ( 'die' === $o ) {
			return new WP_Error( 'x', 'module unavailable' ); // Site Kit's module fails, so the HTTP fallback runs.
		}
		return array( 'lighthouseResult' => array( 'categories' => array( 'performance' => array( 'score' => 0.9 ) ), 'audits' => array() ) );
	}
}

require_once dirname( __DIR__ ) . '/includes/integrations/pagespeed.php';

$fail = 0;
$t    = function ( bool $ok, string $what ) use ( &$fail ): void {
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n";
	if ( ! $ok ) {
		++$fail;
	}
};

// A queue of two calls: the first is the one the host keeps cutting off.
$GLOBALS['OPT'][ INSIGHTWEB_SI_PSI_QUEUE ] = array(
	'd'      => '2026-12-11',
	'todo'   => array( array( '/a/', 'mobile' ), array( '/b/', 'desktop' ) ),
	'done'   => 0,
	'errors' => array(),
);

// Two steps (five minutes apart) each cut off inside the first call.
foreach ( array( 1, 2 ) as $run ) {
	$GLOBALS['SCRIPT'] = array( 'die' );
	$cut               = false;
	try {
		insightweb_si_psi_step();
	} catch ( Error $e ) {
		$cut = true;
	}
	$t( $cut, "run {$run}: the step is cut off inside the first call (precondition)" );
}

// The third step: the first call is not tried a third time; the queue goes on to the second call.
$GLOBALS['SCRIPT'] = array();
insightweb_si_psi_step();

$a_calls = count( array_filter( $GLOBALS['SEEN'], fn( $u ) => 'https://site.test/a/' === $u ) );
$t( 2 === $a_calls, "the cut-off call is tried twice and then skipped (tried {$a_calls} times)" );
$t( 'https://site.test/b/' === end( $GLOBALS['SEEN'] ), 'the next step goes on to the call after it' );
$q = $GLOBALS['OPT'][ INSIGHTWEB_SI_PSI_QUEUE ];
$t( empty( $q['todo'] ), 'the queue is finished' );
$t( false !== strpos( implode( ' ', $q['errors'] ), 'skipped' ), 'the skipped call is listed as an error' );
$t( 1 === (int) $q['done'], 'the call that worked is counted' );

// A PageSpeed read runs only when the plugin is on and its connection is not switched off. The CLI's dry run asks the same
// question first, so a dry run does not call PageSpeed while it is off.
$GLOBALS['OPT']['insightweb_off'] = 1;
$t( false === insightweb_si_psi_may_run(), 'PageSpeed does not run while the plugin is off (a dry run included)' );
unset( $GLOBALS['OPT']['insightweb_off'] );
$GLOBALS['BLOCKED'] = true;
$t( false === insightweb_si_psi_may_run(), 'PageSpeed does not run while its connection is switched off (a dry run included)' );
$GLOBALS['BLOCKED'] = false;
$t( true === insightweb_si_psi_may_run(), 'PageSpeed runs when the plugin is on and its connection is not switched off' );

echo $fail ? "$fail failed\n" : "all ok\n";
exit( $fail ? 1 : 0 );
