<?php
/**
 * The 404 and search log: off by default, hidden tokens and emails, the oldest entry leaves when the log is full (a new
 * path always gets in), retention, one write per interval, ten rows on the screen.
 *
 * Usage: php plugins/insightweb/tests/telemetry-404-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
$GLOBALS['opt'] = array();
function get_option( $k, $d = false ) { return $GLOBALS['opt'][ $k ] ?? $d; }
function wp_strip_all_tags( $s ) { return strip_tags( $s ); }
require dirname( __DIR__ ) . '/includes/search-insights/telemetry-404.php';

$fails = 0;
function chk( $ok, $m ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $m . "\n"; if ( ! $ok ) { ++$fails; } }

chk( false === insightweb_404_enabled(), 'off until the owner turns it on' );
$GLOBALS['opt']['insightweb_404_log_on'] = '1';
chk( true === insightweb_404_enabled(), 'on after the switch' );

chk( '/missing-page' === insightweb_normalize_404_path( '/missing-page?utm=x#t' ), 'query string and fragment are dropped' );
chk( '/a/[hidden]' === insightweb_normalize_404_path( '/a/' . str_repeat( 'x1', 14 ) ), 'a long token-like segment is hidden' );
chk( '/u/[hidden]' === insightweb_normalize_404_path( '/u/me@example.com' ), 'an email-like segment is hidden' );
chk( 'find [hidden] now' === insightweb_clean_search_term( ' Find  me@example.com NOW ' ), 'an email in a search is hidden, words lowercased' );

$now = 1800000000;
$log = array();
for ( $i = 0; $i < 100; $i++ ) {
	$log = insightweb_telemetry_merge( $log, "/p$i", 1, 0, $now + $i );
}
chk( 100 === count( $log ), 'the log holds 100' );
$log = insightweb_telemetry_merge( $log, '/new', 1, 0, $now + 500 );
chk( 100 === count( $log ) && isset( $log['/new'] ) && ! isset( $log['/p0'] ), 'when full, the entry seen longest ago leaves and the new path gets in' );
$log = insightweb_telemetry_merge( $log, '/new', 2, 0, $now + 600 );
chk( 3 === $log['/new']['hits'], 'hits add up' );
$log = insightweb_telemetry_merge( $log, '/later', 1, 0, $now + 91 * 86400 );
chk( 2 === count( $log ) || ! isset( $log['/p5'] ), 'entries older than 90 days are dropped' );

chk( true === insightweb_telemetry_should_flush( 0, $now ), 'nothing pending: write now' );
chk( false === insightweb_telemetry_should_flush( $now, $now + 60 ), 'a minute later: keep waiting' );
chk( true === insightweb_telemetry_should_flush( $now, $now + 300 ), 'after the interval: write' );

$many = array();
for ( $i = 0; $i < 30; $i++ ) {
	$many = insightweb_telemetry_merge( $many, "/q$i", 1, 0, $now + $i );
}
$rows = insightweb_telemetry_rows( $many, 10 );
chk( 10 === count( $rows ) && '/q29' === $rows[0]['key'], 'the screen takes ten rows, newest first' );

exit( $fails ? 1 : 0 );
