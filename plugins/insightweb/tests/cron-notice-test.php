<?php
/**
 * Tests (no WordPress) for the admin-side stall check and its notices (includes/core/cron-stall.php):
 *
 * 1. The notice shows when a job is stalled, for a user who manages InsightWeb, and is empty when nothing is late.
 * 2. Users without the capability see no notice and do not trigger the check.
 * 3. The check is cached for five minutes: a second admin request inside that window reads the scheduler no more, and
 *    one after it reads again.
 * 4. A fresh read writes the run log's "cron" entry: closed as failed with the message when stalled, as ok when not.
 * 5. The notice carries the same server line as Site Health.
 *
 * Usage: php plugins/insightweb/tests/cron-notice-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/tmp/wp/' );
define( 'INSIGHTWEB_CAP', 'manage_insightweb' );
function __( $s ) { return $s; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function untrailingslashit( $s ) { return rtrim( $s, '/' ); }
function add_filter() {}
function add_action() {}
function wp_get_schedules() { return array( 'daily' => array( 'interval' => 86400 ) ); }
function wp_get_schedule( $hook ) { return 'daily'; }
function insightweb_si_cron_hooks() { return array( 'insightweb_daily' ); }
$GLOBALS['NOW']     = 1_800_000_000;
$GLOBALS['READS']   = 0;
$GLOBALS['NEXT']    = 0;
$GLOBALS['CAN']     = true;
$GLOBALS['T']       = array();
$GLOBALS['LOG']     = array();
function wp_next_scheduled( $hook ) { ++$GLOBALS['READS']; return $GLOBALS['NEXT']; }
function current_user_can( $cap ) { return $GLOBALS['CAN']; }
function get_transient( $k ) {
	$t = $GLOBALS['T'][ $k ] ?? null;
	return ( $t && $t['exp'] > $GLOBALS['NOW'] ) ? $t['v'] : false;
}
function set_transient( $k, $v, $ttl ) { $GLOBALS['T'][ $k ] = array( 'v' => $v, 'exp' => $GLOBALS['NOW'] + $ttl ); return true; }
function insightweb_si_run_ok( $src, $info ) { $GLOBALS['LOG'][] = array( 'ok', $src ); }
function insightweb_si_run_fail( $src, $msg ) { $GLOBALS['LOG'][] = array( 'fail', $src, $msg ); }
require_once dirname( __DIR__ ) . '/includes/core/cron-stall.php';

$fails = 0;
function t( $ok, $name ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { ++$fails; } }
function reset_state( $next, $can = true ) {
	$GLOBALS['T'] = array(); $GLOBALS['LOG'] = array(); $GLOBALS['READS'] = 0;
	$GLOBALS['NEXT'] = $next; $GLOBALS['CAN'] = $can; $GLOBALS['NOW'] = 1_800_000_000;
}

// 1. Stalled: the daily job last ran three days ago. Not stalled: due in an hour.
reset_state( $GLOBALS['NOW'] - 3 * 86400 );
$html = insightweb_si_cron_notice_html( $GLOBALS['NOW'] );
t( false !== strpos( $html, 'notice-warning' ) && false !== strpos( $html, 'Add this line to the server crontab' ), '1: a stalled job shows the notice with the server line' );
reset_state( $GLOBALS['NOW'] + 3600 );
t( '' === insightweb_si_cron_notice_html(), '1: nothing late shows no notice' );

// 2. Without the capability: no notice, and the scheduler is not read.
reset_state( $GLOBALS['NOW'] - 3 * 86400, false );
t( '' === insightweb_si_cron_notice_html() && 0 === $GLOBALS['READS'], '2: a user without the capability sees nothing and triggers no check' );

// 3. The five-minute cache.
reset_state( $GLOBALS['NOW'] - 3 * 86400 );
insightweb_si_cron_check( $GLOBALS['NOW'] );
$first = $GLOBALS['READS'];
$GLOBALS['NOW'] += 299;
insightweb_si_cron_check( $GLOBALS['NOW'] );
t( $first > 0 && $GLOBALS['READS'] === $first, '3: inside five minutes the scheduler is not read again' );
$GLOBALS['NOW'] += 2;
insightweb_si_cron_check( $GLOBALS['NOW'] );
t( $GLOBALS['READS'] > $first, '3: after five minutes it is read again' );

// 4. The run log: a fresh stalled read closes "cron" as failed with the message; a fresh good read closes it as ok.
t( 0 < count( array_filter( $GLOBALS['LOG'], fn( $l ) => 'fail' === $l[0] && 'cron' === $l[1] && false !== strpos( $l[2], 'Add this line' ) ) ), '4: a stalled read writes a failed "cron" entry with the message' );
reset_state( $GLOBALS['NOW'] + 3600 );
insightweb_si_cron_check( $GLOBALS['NOW'] );
t( array( array( 'ok', 'cron' ) ) === $GLOBALS['LOG'], '4: a good read writes an ok "cron" entry' );

// 5. The same server line as Site Health.
$health = insightweb_si_cron_message( array( 'insightweb_daily' => 259200 ), false, untrailingslashit( ABSPATH ) );
reset_state( $GLOBALS['NOW'] - 3 * 86400 );
$html = insightweb_si_cron_notice_html( $GLOBALS['NOW'] );
t( false !== strpos( $html, esc_html( $health ) ), '5: the notice carries the same wording and server line as Site Health' );

echo $fails ? "\n$fails failed\n" : "\nall passed\n";
exit( $fails ? 1 : 0 );
