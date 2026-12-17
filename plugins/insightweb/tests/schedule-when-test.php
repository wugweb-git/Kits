<?php
/**
 * Tests (no WordPress) for the "When" cell of Settings → Schedule: a job with no booked event shows a short reason (switched
 * off, not connected, never run, nothing booked), never a bare dash; a booked job still shows its time.
 *
 * Usage: php plugins/insightweb/tests/schedule-when-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
function __( $s ) { return $s; }
function apply_filters( $t, $v ) { return $v; }
function add_action() {}
function add_filter() {}
require_once dirname( __DIR__ ) . '/admin/sections/settings/schedule.php';

$fails = 0;
function t( $ok, $name ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { ++$fails; } }

$tz   = new DateTimeZone( 'Asia/Kolkata' );
$jobs = array(
	array( 'id' => 'clarity', 'hook' => 'h_c', 'source' => 'c', 'group' => 'daily', 'label' => 'Clarity', 'needs' => 'clarity' ),
	array( 'id' => 'bing', 'hook' => 'h_b', 'source' => 'b', 'group' => 'monthly', 'label' => 'Bing Webmaster', 'needs' => 'bing' ),
	array( 'id' => 'ran', 'hook' => 'h_r', 'source' => 'r', 'group' => 'daily', 'label' => 'Ran before', 'needs' => '' ),
	array( 'id' => 'offbooked', 'hook' => 'h_o', 'source' => 'o', 'group' => 'daily', 'label' => 'Disconnected but booked', 'needs' => 'gsc' ),
	array( 'id' => 'keyoff', 'hook' => 'h_y', 'source' => 'y', 'group' => 'daily', 'label' => 'Key saved, switched off', 'needs' => 'clarity' ),
	array( 'id' => 'booked', 'hook' => 'h_k', 'source' => 'k', 'group' => 'daily', 'label' => 'Booked', 'needs' => '' ),
);
$events = array( 'h_y' => array( 'timestamp' => ( new DateTimeImmutable( '2026-12-19 07:10', $tz ) )->getTimestamp(), 'schedule' => 'daily' ), 'h_o' => array( 'timestamp' => ( new DateTimeImmutable( '2026-12-19 07:10', $tz ) )->getTimestamp(), 'schedule' => 'daily' ), 'h_k' => array( 'timestamp' => ( new DateTimeImmutable( '2026-12-19 00:10', $tz ) )->getTimestamp(), 'schedule' => 'daily' ) );
$facts  = function ( $job ) {
	return array(
		'c' => array( 'run' => array(), 'stale' => false, 'problem' => '', 'off' => 'key' ),
		'b' => array( 'run' => array( 'ok' => 1764500000 ), 'stale' => false, 'problem' => '', 'off' => 'off' ),
		'r' => array( 'run' => array( 'ok' => 1764500000 ), 'stale' => false, 'problem' => '', 'off' => '' ),
		'k' => array( 'run' => array(), 'stale' => false, 'problem' => '', 'off' => '' ),
		'y' => array( 'run' => array(), 'stale' => false, 'problem' => '', 'off' => 'off', 'keyed' => true ),
		'o' => array( 'run' => array(), 'stale' => false, 'problem' => '', 'off' => 'off' ),
	)[ $job['source'] ] + array( 'label' => '' );
};
$by = array();
foreach ( insightweb_jobs_table( $jobs, fn( $h ) => $events[ $h ] ?? null, $facts, $tz ) as $g ) {
	foreach ( $g['rows'] as $row ) { $by[ $row['id'] ] = $row; }
}
t( 'Every day at 00:10' === $by['booked']['when'], 'a booked job shows its time' );
t( 'Not connected: needs a key' === $by['clarity']['when'], 'no key: says not connected' );
t( 'Not connected' === $by['bing']['when'], 'disconnected, nothing booked: says Not connected' );
t( 'Not connected' === $by['offbooked']['when'], 'disconnected with an event still booked: says Not connected, not the time' );
t( 'Switched off' === $by['keyoff']['when'], 'key saved and switched off by the owner, event booked: says Switched off, not the time' );
t( 'Off (disconnected)' === $by['offbooked']['status'], 'its status is still Off (disconnected)' );
t( 'Nothing booked' === $by['ran']['when'], 'ran before but nothing booked: says nothing booked' );
t( 'Not booked: never run' === insightweb_job_when_reason( array( 'run' => array(), 'off' => '' ) ), 'never run, nothing booked: says so' );
foreach ( $by as $id => $row ) { t( '—' !== $row['when'] && '' !== $row['when'], "$id: no bare dash" ); }

echo $fails ? "\n$fails failed\n" : "\nall ok\n";
exit( $fails ? 1 : 0 );
