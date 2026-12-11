<?php
/**
 * The run log is written under a lock, and a daily run with a failed step logs as failed, naming the step (audit A24).
 *
 * 1. The lock is taken once, is held while fresh, a stale lock is taken over, and it is released.
 * 2. A run-log write that finds the lock held waits a bounded time, then still writes (a lost record is worse than an overlap).
 * 3. The daily run's failed steps: none gives nothing to log as failed; each failed step is named with its message.
 *
 * Plain PHP with stand-ins for WordPress. Usage: php plugins/insightweb/tests/daily-run-lock-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
function __( $s ) { return $s; }
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $k ] : $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['opts'][ $k ] = $v; return true; }
function add_option( $k, $v, $d = '', $a = null ) { if ( array_key_exists( $k, $GLOBALS['opts'] ) ) { return false; } $GLOBALS['opts'][ $k ] = $v; return true; }
function delete_option( $k ) { unset( $GLOBALS['opts'][ $k ] ); return true; }
$GLOBALS['opts'] = array();
require_once dirname( __DIR__ ) . '/includes/db/run-log.php';

$fail = 0;
$t    = function ( bool $ok, string $what ) use ( &$fail ): void {
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n";
	if ( ! $ok ) {
		++$fail;
	}
};

$now = 1800000000;
$t( insightweb_si_lock_take( 'insightweb_runs_lock', $now ), 'lock: taken when free' );
$t( ! insightweb_si_lock_take( 'insightweb_runs_lock', $now + 5 ), 'lock: a fresh lock is not taken' );
$t( insightweb_si_lock_take( 'insightweb_runs_lock', $now + 120 ), 'lock: a stale lock (over a minute) is taken over' );
insightweb_si_lock_release( 'insightweb_runs_lock' );
$t( ! array_key_exists( 'insightweb_runs_lock', $GLOBALS['opts'] ), 'lock: released' );

$got = insightweb_si_with_lock( 'insightweb_runs_lock', fn() => 'wrote' );
$t( 'wrote' === $got && ! array_key_exists( 'insightweb_runs_lock', $GLOBALS['opts'] ), 'with lock: runs the write and releases the lock' );
add_option( 'insightweb_runs_lock', $now, '', 'no' );
$got2 = insightweb_si_with_lock( 'insightweb_runs_lock', fn() => 'still wrote', 0 );
$t( 'still wrote' === $got2, 'with lock: a lock held past the wait still lets the write through' );

$t( '' === insightweb_si_daily_failure_text( array() ), 'daily: no failed step, nothing to log as failed' );
$one = insightweb_si_daily_failure_text( array( 'topics' => 'table locked' ) );
$t( false !== strpos( $one, 'Topics' ) && false !== strpos( $one, 'table locked' ), 'daily: a failed topics step is named with its message' );
$two = insightweb_si_daily_failure_text( array( 'roles' => 'no seed', 'priorities' => 'division by zero' ) );
$t( false !== strpos( $two, 'Keyword roles: no seed' ) && false !== strpos( $two, 'Priorities: division by zero' ), 'daily: two failed steps are both named' );

$root = dirname( __DIR__ ) . '/includes/';
$log  = (string) file_get_contents( $root . 'db/run-log.php' );
$imp  = (string) file_get_contents( $root . 'imports/imports.php' );
$cron = (string) file_get_contents( $root . 'cron/cron.php' );
$t( 1 === substr_count( $log, 'update_option( INSIGHTWEB_SI_RUNS,' ), 'run log: the only direct write is the locked one' );
$t( false === strpos( $imp, 'update_option( INSIGHTWEB_SI_RUNS' ), 'run log: the imports seed writes through the lock' );
$t( false !== strpos( $cron, "insightweb_si_run_fail( 'roles', \$failed_text )" ), 'daily: a failed step logs the run as failed' );

echo $fail ? "$fail failed\n" : "All passed\n";
exit( $fail ? 1 : 0 );
