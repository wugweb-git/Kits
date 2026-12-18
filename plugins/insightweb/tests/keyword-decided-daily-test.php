<?php
/**
 * The daily check of a decided keyword (owner item 5). insightweb_si_compute() calls insightweb_kw_daily_decision() for
 * each decided keyword, but its row query did not select "dismissed" or "disposition_fig", so the call never ran (and the
 * snapshot it compares with was never read). This checks:
 *
 * 1. The daily row query selects the decision's columns (when the keyword table is ready, like quick_win).
 * 2. The pure rule the check uses: an unchanged decided keyword keeps its decision; a material change reopens it; a
 *    decision without a snapshot gets one and is not reopened.
 * 3. The check runs only for a decided keyword: an undecided one is not passed to it.
 *
 * The database side (the reopen write, the notice and the history line) is in tests/keyword-followups-wp-test.php.
 *
 * Usage: php plugins/insightweb/tests/keyword-decided-daily-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}
if ( ! function_exists( '__' ) ) {
	function __( $s ) {
		return $s;
	}
}
if ( ! function_exists( 'wp_json_encode' ) ) {
	function wp_json_encode( $v ) {
		return json_encode( $v );
	}
}
if ( ! function_exists( 'add_action' ) ) {
	function add_action() {} // recommendation-log.php registers a hook when it loads.
}
$fail = 0;
$chk  = function ( bool $ok, string $what ) use ( &$fail ): void {
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n";
	if ( ! $ok ) {
		++$fail;
	}
};

$root = dirname( __DIR__ ) . '/';

// 1. The row query.
$compute = (string) file_get_contents( $root . 'includes/functions/compute.php' );
preg_match( "/\\\$rows\\s*=\\s*\\\$wpdb->get_results\\(.*?'SELECT id, label.*?\\)\\s*;/s", $compute, $q );
$sel = $q[0] ?? '';
$chk( '' !== $sel, 'row query: the daily keyword SELECT is found' );
$chk( false !== strpos( $sel, 'dismissed' ) && false !== strpos( $sel, 'disposition_fig' ), 'row query: selects dismissed and disposition_fig' );
$chk( false !== strpos( $sel, "quick_win, dismissed, disposition_fig" ), 'row query: the decision columns come with quick_win, when the table is ready' );

// 2. The rule. The material-change code and the snapshot functions are loaded from the plugin, as they are in production.
require_once $root . 'includes/functions/recommendation-log.php';
require_once $root . 'includes/functions/keyword-disposition.php';

$fig = insightweb_kw_disposition_fig( 100, 10.0, 'has-page' );
$n   = insightweb_kw_disposition_next( $fig, 100, 10.0, 'has-page' );
$chk( false === $n['reopen'] && $fig === $n['fig'], 'decided, unchanged figures: stays decided, snapshot kept' );
$n = insightweb_kw_disposition_next( $fig, 130, 10.0, 'has-page' );
$chk( true === $n['reopen'], 'decided, impressions up 30 percent (a material change): reopens' );
$n = insightweb_kw_disposition_next( $fig, 100, 10.0, 'conflict' );
$chk( true === $n['reopen'], 'decided, a new conflict status: reopens' );
$n = insightweb_kw_disposition_next( '', 100, 10.0, 'has-page' );
$chk( false === $n['reopen'] && '' !== $n['fig'], 'decision without a snapshot: not reopened, gets a snapshot' );

// 2b. A decided row carries the two columns the daily check reads: no PHP warning on the way through it.
$warn = array();
set_error_handler(
	function ( $no, $str ) use ( &$warn ) {
		$warn[] = $str;
		return true;
	}
);
$drow = (object) array( 'dismissed' => 1, 'disposition_fig' => $fig );
$dfig = (string) ( $drow->disposition_fig ?? '' );
$dn   = insightweb_kw_disposition_next( $dfig, 100, 10.0, 'has-page' );
restore_error_handler();
$chk( false === $dn['reopen'] && (int) $drow->dismissed === 1, 'daily check on a decided row: the row fields read, unchanged figures keep the decision' );
$chk( array() === $warn, 'daily check on a decided row: no PHP warning' . ( $warn ? ' [' . implode( '; ', $warn ) . ']' : '' ) );

// 3. Only a decided keyword is checked.
$chk( 1 === preg_match( '/if \(\s*(?:isset\( \$r->dismissed \) && )?\(int\) \$r->dismissed\s*\)\s*\{\s*insightweb_kw_daily_decision\(/', $compute ), 'undecided: the daily check is called only when dismissed is set' );

echo $fail ? "$fail failed\n" : "All passed\n";
exit( $fail ? 1 : 0 );
