<?php
/**
 * Source data inside the run's window (Recommendations F10), on a WordPress install: insightweb_rec_has_obs() with and
 * without a window, for each source the Recommendations states read.
 *
 * RUN ON A THROWAWAY INSTALL ONLY. It deletes the obs rows of the sources it tests (gsc, inspect, bing, clarity, psi) and
 * writes rows with the page "rw-test". Do not run it on a site with data you keep, and not on staging or production:
 *   wp --path=/path/to/throwaway eval-file plugins/insightweb/tests/rec-window-wp-test.php
 *
 * It proves: a source whose rows are all before the run's window has no data for that run; a row inside the window is
 * data; a source with no rows at all is no data, as before; a call with no window is unchanged; the window's two ends are
 * inside. URL Inspection's rows carry one fixed date (2000-01-01), so its window is the day each page was checked
 * (fetched). The item states that follow are in tests/rec-window-test.php.
 *
 * @package insightweb
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput, WordPress.DB, PluginCheck.Security.DirectDB -- a command-line test runner.

if ( ! defined( 'ABSPATH' ) || ! function_exists( 'add_filter' ) ) {
	fwrite( STDERR, "Run with wp eval-file, on a throwaway install.\n" );
	exit( 1 );
}
$fail = 0;
$ok   = function ( $cond, $name ) use ( &$fail ) {
	echo ( $cond ? 'ok   ' : 'FAIL ' ) . $name . "\n";
	if ( ! $cond ) {
		++$fail;
	}
};

global $wpdb;
insightweb_si_install();
insightweb_kw_install();
$o = insightweb_si_table( 'obs' );

$srcs = array( 'gsc', 'inspect', 'bing', 'clarity', 'psi' );
$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE src IN (' . implode( ',', array_fill( 0, count( $srcs ), '%s' ) ) . ')', array_merge( array( $o ), $srcs ) ) );

$w      = insightweb_rec_window( insightweb_rec_today() );
$before = ( new DateTimeImmutable( $w['from'] ) )->modify( '-60 days' )->format( 'Y-m-d' );
$mid    = ( new DateTimeImmutable( $w['from'] ) )->modify( '+5 days' )->format( 'Y-m-d' );

// 1. No rows ever: no data, with or without a window (as before).
$ok( false === insightweb_rec_has_obs( 'gsc', 'p', $w ) && false === insightweb_rec_has_obs( 'gsc', 'p' ), 'gsc: no rows ever is no data, with a window and without' );

// 2. Rows only before the window: no data for the run; a call with no window still sees them (unchanged).
insightweb_si_obs_put( 0, 'rw-test', 'gsc', 'p', 'day', $before, array( 'value' => 1.0, 'txt' => '' ) );
$ok( false === insightweb_rec_has_obs( 'gsc', 'p', $w ), 'gsc: rows only before the window is no data for the run' );
$ok( true === insightweb_rec_has_obs( 'gsc', 'p' ), 'gsc: with no window the same rows are data, as before (no range = as before)' );

// 3. A row inside the window is data.
insightweb_si_obs_put( 0, 'rw-test', 'gsc', 'p', 'day', $mid, array( 'value' => 1.0, 'txt' => '' ) );
$ok( true === insightweb_rec_has_obs( 'gsc', 'p', $w ), 'gsc: a row inside the window is data' );

// 4. The window's two ends are inside; the day after the end is not.
$o_from = $w['from'];
$o_to   = $w['to'];
$after  = ( new DateTimeImmutable( $w['to'] ) )->modify( '+1 day' )->format( 'Y-m-d' );
$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE src = %s', $o, 'clarity' ) );
insightweb_si_obs_put( 0, 'rw-test', 'clarity', 'flag', 'day', $o_from, array( 'value' => 1.0, 'txt' => '' ) );
$ok( true === insightweb_rec_has_obs( 'clarity', 'flag', $w ), 'clarity: a flag on the first day of the window is data' );
$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE src = %s', $o, 'clarity' ) );
insightweb_si_obs_put( 0, 'rw-test', 'clarity', 'flag', 'day', $o_to, array( 'value' => 1.0, 'txt' => '' ) );
$ok( true === insightweb_rec_has_obs( 'clarity', 'flag', $w ), 'clarity: a flag on the last day of the window is data' );
$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE src = %s', $o, 'clarity' ) );
insightweb_si_obs_put( 0, 'rw-test', 'clarity', 'flag', 'day', $after, array( 'value' => 1.0, 'txt' => '' ) );
$ok( false === insightweb_rec_has_obs( 'clarity', 'flag', $w ), 'clarity: a flag the day after the window is no data for the run' );

// 5. The metric must match: a query row is not a page row.
$ok( false === insightweb_rec_has_obs( 'gsc', 'q', $w ), 'gsc: rows of another metric inside the window do not count' );

// 6. Bing: crawl figures by day, keyword volume by week; each on its own date.
insightweb_si_obs_put( 0, '', 'bing', 'crawl-pages', 'day', $before, array( 'value' => 3.0 ) );
$ok( false === insightweb_rec_has_obs( 'bing', 'crawl-pages', $w ), 'bing crawl: rows only before the window is no data for the run' );
insightweb_si_obs_put( 0, '', 'bing', 'crawl-pages', 'day', $mid, array( 'value' => 3.0 ) );
$ok( true === insightweb_rec_has_obs( 'bing', 'crawl-pages', $w ), 'bing crawl: a day inside the window is data' );
insightweb_si_obs_put( 0, '', 'bing', 'kw-volume', 'week', $before, array( 'value' => 70.0 ) );
$ok( false === insightweb_rec_has_obs( 'bing', 'kw-volume', $w ), 'bing keyword volume: a week only before the window is no data for the run' );

// 7. PageSpeed flags: by day.
insightweb_si_obs_put( 0, 'rw-test', 'psi', 'flag', 'day', $before, array( 'value' => 1.0 ) );
$ok( false === insightweb_rec_has_obs( 'psi', 'flag', $w ), 'psi: a flag only before the window is no data for the run' );
insightweb_si_obs_put( 0, 'rw-test', 'psi', 'flag', 'day', $mid, array( 'value' => 0.0 ) );
$ok( true === insightweb_rec_has_obs( 'psi', 'flag', $w ), 'psi: a flag inside the window is data, even a flag of 0' );

// 8. URL Inspection: its rows carry the fixed date 2000-01-01, so the window is the day each page was checked (fetched).
insightweb_si_obs_put( 0, '/rw-test/', 'inspect', 'index', 'state', '2000-01-01', array( 'value' => 0.0, 'txt' => 'x' ) );
$wpdb->update( $o, array( 'fetched' => $before . ' 09:00:00' ), array( 'src' => 'inspect' ) );
$ok( false === insightweb_rec_has_obs( 'inspect', 'index', $w, 'fetched' ), 'inspect: a page checked only before the window is no data for the run' );
$ok( true === insightweb_rec_has_obs( 'inspect', 'index' ), 'inspect: with no window the check is data, as before' );
$wpdb->update( $o, array( 'fetched' => $mid . ' 09:00:00' ), array( 'src' => 'inspect' ) );
$ok( true === insightweb_rec_has_obs( 'inspect', 'index', $w, 'fetched' ), 'inspect: a page checked inside the window is data' );

// Clean up what this test wrote.
$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE src IN (' . implode( ',', array_fill( 0, count( $srcs ), '%s' ) ) . ')', array_merge( array( $o ), $srcs ) ) );

echo $fail ? "$fail FAILED\n" : "All passed\n";
