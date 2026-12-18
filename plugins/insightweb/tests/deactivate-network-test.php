<?php
/**
 * Network deactivation clears InsightWeb's scheduled events on every site (multisite fix). WordPress passes the network flag
 * to the deactivation hook; a network-wide deactivation walks the network 100 sites at a time (as the uninstall pass does),
 * and clears each site's events in that site's own cron list. A single-site deactivation, and a deactivation on a
 * single-site install, touch only the current site, as before. Other plugins' events are kept on every site.
 *
 * Usage: php plugins/insightweb/tests/deactivate-network-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );

$GLOBALS['multi']    = true;
$GLOBALS['blog']     = 1;
$GLOBALS['stack']    = array();
$GLOBALS['sites']    = array( 1, 2 );
$GLOBALS['cron']     = array(); // blog => hook => true
$GLOBALS['switches'] = 0;

function is_multisite() {
	return $GLOBALS['multi'];
}
function get_current_blog_id() {
	return $GLOBALS['blog'];
}
function get_sites( $args = array() ) {
	$off = (int) ( $args['offset'] ?? 0 );
	$num = (int) ( $args['number'] ?? 100 );
	return array_slice( $GLOBALS['sites'], $off, $num );
}
function switch_to_blog( $id ) {
	$GLOBALS['stack'][] = $GLOBALS['blog'];
	$GLOBALS['blog']    = (int) $id;
	++$GLOBALS['switches'];
	return true;
}
function restore_current_blog() {
	$GLOBALS['blog'] = array_pop( $GLOBALS['stack'] );
	return true;
}
function _get_cron_array() {
	return array( 1000 => $GLOBALS['cron'][ $GLOBALS['blog'] ] ?? array() );
}
function wp_unschedule_hook( $hook ) {
	unset( $GLOBALS['cron'][ $GLOBALS['blog'] ][ $hook ] );
	return 1;
}

require dirname( __DIR__ ) . '/includes/core/deactivate.php';

$fail = 0;
$chk  = function ( bool $ok, string $what ) use ( &$fail ) {
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n";
	if ( ! $ok ) {
		++$fail;
	}
};

/** Fill each site's cron list: InsightWeb's events and another plugin's event. */
$seed = function ( array $ids ) {
	$GLOBALS['cron'] = array();
	foreach ( $ids as $id ) {
		$GLOBALS['cron'][ $id ] = array( 'insightweb_daily' => true, 'insightweb_chain_run' => true, 'other_plugin_event' => true );
	}
	$GLOBALS['switches'] = 0;
	$GLOBALS['blog']     = 1;
	$GLOBALS['stack']    = array();
};
/** The InsightWeb events still on a site. */
$left = function ( int $id ): int {
	return count( array_filter( array_keys( $GLOBALS['cron'][ $id ] ?? array() ), fn( $h ) => 0 === strpos( $h, 'insightweb' ) ) );
};

// 1. Network-wide deactivation on a two-site network: both sites are cleared; the other plugin's event stays on both.
$GLOBALS['multi'] = true;
$GLOBALS['sites'] = array( 1, 2 );
$seed( array( 1, 2 ) );
insightweb_deactivate_cron( true );
$chk( 0 === $left( 1 ) && 0 === $left( 2 ), 'network deactivation: InsightWeb events are cleared on both sites' );
$chk( isset( $GLOBALS['cron'][1]['other_plugin_event'] ) && isset( $GLOBALS['cron'][2]['other_plugin_event'] ), 'network deactivation: the other plugin\'s events stay on both sites' );
$chk( 1 === $GLOBALS['blog'] && array() === $GLOBALS['stack'], 'network deactivation: the current site is restored afterwards' );

// 2. Network-wide deactivation over 150 sites: the sites are read in two pages and every site is cleared.
$GLOBALS['sites'] = range( 1, 150 );
$seed( range( 1, 150 ) );
insightweb_deactivate_cron( true );
$all = true;
foreach ( range( 1, 150 ) as $id ) {
	if ( 0 !== $left( $id ) ) {
		$all = false;
	}
}
$chk( $all, 'network deactivation over 150 sites: every site is cleared (two pages of 100)' );
$GLOBALS['sites'] = array( 1, 2 );

// 3. Single-site deactivation (the flag is false) on a network: only the current site is touched, as before.
$seed( array( 1, 2 ) );
insightweb_deactivate_cron( false );
$chk( 0 === $left( 1 ) && 2 === $left( 2 ), 'single-site deactivation on a network: only the current site is cleared' );
$chk( 0 === $GLOBALS['switches'], 'single-site deactivation on a network: no other site is switched to' );

// 4. No flag at all (an older caller): the same as single-site.
$seed( array( 1, 2 ) );
insightweb_deactivate_cron();
$chk( 0 === $left( 1 ) && 2 === $left( 2 ), 'no flag: only the current site is cleared' );

// 5. A network flag on a single-site install: the current site is cleared and nothing else is read.
$GLOBALS['multi'] = false;
$seed( array( 1 ) );
insightweb_deactivate_cron( true );
$chk( 0 === $left( 1 ), 'network flag on a single-site install: the site is cleared' );
$chk( 0 === $GLOBALS['switches'], 'network flag on a single-site install: no site switch' );
$GLOBALS['multi'] = true;

echo $fail ? "$fail failed\n" : "All passed\n";
exit( $fail ? 1 : 0 );
