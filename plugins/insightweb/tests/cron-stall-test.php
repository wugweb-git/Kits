<?php
/**
 * Tests (no WordPress) for stalled scheduled jobs (includes/core/cron-stall.php): which jobs count as overdue, and the
 * message for each cause. The message must name the cause (DISABLE_WP_CRON true or not) and give the server cron line.
 *
 * Usage: php plugins/insightweb/tests/cron-stall-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
function __( $s ) { return $s; }
function add_filter() {}
function add_action() {}
require_once dirname( __DIR__ ) . '/includes/core/cron-stall.php';
// The jobs on the schedule screen: two on the daily hook, one with its own label, one named by its run-log source.
function insightweb_jobs() {
	return array(
		'gsc'   => array( 'id' => 'gsc', 'hook' => 'insightweb_daily', 'source' => 'gsc', 'label' => 'Search Console' ),
		'roles' => array( 'id' => 'roles', 'hook' => 'insightweb_daily', 'source' => 'roles', 'label' => '' ),
	);
}
function insightweb_si_sources() {
	return array( 'roles' => array( 'label' => 'Roles and categories' ) );
}

$fails = 0;
function t( $ok, $name ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { ++$fails; } }

$now   = 1_800_000_000;
$hour  = 3600;
$daily = 86400;

/* 1. Overdue is more than twice the interval. */
$late = insightweb_si_cron_overdue(
	array( 'insightweb_daily' => $now - 2 * $daily - 1, 'insightweb_rollup' => $now - 2 * $daily + 60 ),
	array( 'insightweb_daily' => $daily, 'insightweb_rollup' => $daily ),
	$now
);
t( array( 'insightweb_daily' => 2 * $daily + 1 ) === $late, '1: a daily job two days and a second late is overdue; one just under two days is not' );

/* 2. A single event is late after two hours, not two days. */
$late = insightweb_si_cron_overdue( array( 'insightweb_one' => $now - 3 * $hour ), array( 'insightweb_one' => 0 ), $now );
t( array( 'insightweb_one' => 3 * $hour ) === $late, '2: a single event three hours late is overdue' );
$late = insightweb_si_cron_overdue( array( 'insightweb_one' => $now - 1 * $hour ), array( 'insightweb_one' => 0 ), $now );
t( array() === $late, '2: a single event one hour late is not' );

/* 3. Not scheduled is not judged. */
$late = insightweb_si_cron_overdue( array( 'insightweb_daily' => false ), array( 'insightweb_daily' => $daily ), $now );
t( array() === $late, '3: a job that is not scheduled is not judged (the init hook schedules it)' );

/* 4. The wording for each cause names the cause and gives the server cron line. */
$late = array( 'insightweb_daily' => 3 * $daily );
$off  = insightweb_si_cron_message( $late, true, '/var/www/site' );
$on   = insightweb_si_cron_message( $late, false, '/var/www/site' );
t( false !== strpos( $off, 'WP-Cron is switched off and no server cron runs it.' ), '4: DISABLE_WP_CRON true says WP-Cron is switched off' );
t( false !== strpos( $on, "Search Insights' scheduled jobs are not running (WP-Cron's request to the site may be blocked)." ), '4: DISABLE_WP_CRON off says the request may be blocked' );
t( false === strpos( $on, 'switched off' ) && false === strpos( $off, 'may be blocked' ), '4: each cause is worded only for its own case' );
t( false !== strpos( $off, '*/5 * * * * cd /var/www/site && wp cron event run --due-now' ) && false !== strpos( $on, '*/5 * * * * cd /var/www/site && wp cron event run --due-now' ), '4: both causes give the same server cron line' );
t( false !== strpos( $on, 'Search Console, Roles and categories (72 h late)' ), '4: the message names each overdue job by its label, not the hook, and how late it is' );
t( false === strpos( $on, 'insightweb_daily' ), '4: the hook name does not appear in the notice' );

echo $fails ? "\n$fails failed\n" : "\nall passed\n";
exit( $fails ? 1 : 0 );
