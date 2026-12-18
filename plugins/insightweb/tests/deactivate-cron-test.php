<?php
/**
 * Deactivation (bug 2): insightweb_deactivate_cron() clears every InsightWeb scheduled event on this site, the single
 * events a run chains as well as the daily and weekly ones, and nothing else. Other plugins' events stay. No option,
 * transient, table or key is written. Reactivation books the events again through the init hook; that part runs in
 * the Playground check, since it needs WordPress.
 *
 * Usage: php plugins/insightweb/tests/deactivate-cron-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );

// The cron array: timestamp => hook => signature => event. Stand-ins record every write so the test can prove nothing
// but the cron events changed.
$GLOBALS['cron']   = array();
$GLOBALS['writes'] = array();
function _get_cron_array() { return $GLOBALS['cron']; }
function wp_unschedule_hook( $hook ) {
	$n = 0;
	foreach ( $GLOBALS['cron'] as $ts => $hooks ) {
		if ( isset( $hooks[ $hook ] ) ) {
			$n += count( $hooks[ $hook ] );
			unset( $GLOBALS['cron'][ $ts ][ $hook ] );
			if ( empty( $GLOBALS['cron'][ $ts ] ) ) {
				unset( $GLOBALS['cron'][ $ts ] );
			}
		}
	}
	return $n;
}
function update_option( $k, $v, $a = null ) { $GLOBALS['writes'][] = "update_option $k"; return true; }
function delete_option( $k ) { $GLOBALS['writes'][] = "delete_option $k"; return true; }
function set_transient( $k, $v, $e = 0 ) { $GLOBALS['writes'][] = "set_transient $k"; return true; }
function delete_transient( $k ) { $GLOBALS['writes'][] = "delete_transient $k"; return true; }
function add_option( $k, $v = '', $d = '', $a = null ) { $GLOBALS['writes'][] = "add_option $k"; return true; }

$fail = 0;
function chk( $ok, $what ) { global $fail; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n"; if ( ! $ok ) { ++$fail; } }

/** Every hook name in the cron array, for the checks. */
function hooks_left() {
	$out = array();
	foreach ( $GLOBALS['cron'] as $hooks ) {
		foreach ( array_keys( $hooks ) as $h ) {
			$out[ $h ] = true;
		}
	}
	return array_keys( $out );
}

$ev = static fn( $args = array() ) => array( md5( serialize( $args ) ) => array( 'schedule' => 'daily', 'args' => $args, 'interval' => 86400 ) );
$GLOBALS['cron'] = array(
	1700000000 => array(
		'insightweb_daily'         => $ev(),
		'insightweb_psi'           => array( md5( 'weekly' ) => array( 'schedule' => 'weekly', 'args' => array(), 'interval' => 604800 ) ),
		'wp_version_check'         => $ev(),
	),
	1700000600 => array(
		'insightweb_bing_kw_more'  => $ev( array( 'page', 2 ) ), // a chained single event, with arguments
		'insightweb_fetch_bot_icons' => $ev(),
		'woocommerce_cleanup_logs' => $ev(),
	),
	1700001200 => array(
		'insightweb_clarity_retry' => $ev(),
		'insightweb_daily_telemetry_cron' => $ev(), // booked by an earlier version
	),
);

$before_writes = count( $GLOBALS['writes'] );
require dirname( __DIR__ ) . '/includes/core/deactivate.php';
insightweb_deactivate_cron();

$left = hooks_left();
$ins  = array_values( array_filter( $left, fn( $h ) => 0 === strpos( $h, 'insightweb' ) ) );
chk( array() === $ins, 'deactivate: no insightweb event is left in the cron array' . ( $ins ? ' [' . implode( ', ', $ins ) . ']' : '' ) );
chk( in_array( 'wp_version_check', $left, true ) && in_array( 'woocommerce_cleanup_logs', $left, true ), 'deactivate: other plugins\' events are kept' );
chk( count( $GLOBALS['writes'] ) === $before_writes, 'deactivate: no option, transient or key is written (data stays byte-identical)' );
chk( 2 === count( $GLOBALS['cron'] ) && ! isset( $GLOBALS['cron'][1700001200] ), 'deactivate: a timestamp left empty is removed' );

// Running again on a clean cron array is harmless.
insightweb_deactivate_cron();
chk( array_values( array_filter( hooks_left(), fn( $h ) => 0 === strpos( $h, 'insightweb' ) ) ) === array(), 'deactivate: a second run changes nothing' );

echo $fail ? "$fail failed\n" : "All passed\n";
exit( $fail ? 1 : 0 );
