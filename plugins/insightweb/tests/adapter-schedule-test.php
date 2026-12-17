<?php
/**
 * Daily events of the Meta, OpenAI ads and Pinterest adapters: an event is booked only when an entry of its kind is
 * switched on and its key has passed its Check (the same test the daily job applies), and it is taken off when no entry
 * is wanted any more. Before, the event was booked as soon as an entry of the kind existed, so each day ran and did nothing.
 *
 * Plain PHP with stand-ins for WordPress. Usage: php plugins/insightweb/tests/adapter-schedule-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
$GLOBALS['opts']    = array();
$GLOBALS['sched']   = array();
$GLOBALS['log']     = array();
$GLOBALS['custom']  = array();
$GLOBALS['enabled'] = array();
function __( $s, $d = '' ) { return $s; }
function add_action() {}
function add_filter() {}
function apply_filters( $t, $v ) { return $v; }
function get_option( $n, $d = false ) { return $GLOBALS['opts'][ $n ] ?? $d; }
function update_option( $n, $v ) { $GLOBALS['opts'][ $n ] = $v; return true; }
function wp_next_scheduled( $h ) { return $GLOBALS['sched'][ $h ] ?? false; }
function wp_schedule_event( $ts, $rec, $h ) { $GLOBALS['log'][] = 'book ' . $h; $GLOBALS['sched'][ $h ] = $ts; return true; }
function wp_clear_scheduled_hook( $h ) { $GLOBALS['log'][] = 'clear ' . $h; unset( $GLOBALS['sched'][ $h ] ); return 1; }
function insightweb_custom_all() { return $GLOBALS['custom']; }
function insightweb_conn_enabled( $id ) { return (bool) ( $GLOBALS['enabled'][ $id ] ?? false ); }
function is_wp_error( $x ) { return false; }
function wp_timezone() { return new DateTimeZone( 'UTC' ); }
function wp_json_encode( $x ) { return json_encode( $x ); }

require dirname( __DIR__ ) . '/includes/integrations/meta.php';
require dirname( __DIR__ ) . '/includes/integrations/openai.php';
require dirname( __DIR__ ) . '/includes/integrations/pinterest.php';

$fail = 0;
function chk( $ok, $what ) { global $fail; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n"; if ( ! $ok ) { ++$fail; } }

/**
 * One scenario: an entry of $kind (enabled or not, key passed or not), with the event already booked or not, then the
 * schedule runs. Returns what it did to the event.
 */
function scenario( string $schedule, string $event, string $opt, string $kind, bool $enabled, bool $passed, bool $already ): array {
	$GLOBALS['log']     = array();
	$GLOBALS['sched']   = $already ? array( $event => time() ) : array();
	$GLOBALS['custom']  = array( 'acct' => array( 'kind' => $kind ) );
	$GLOBALS['enabled'] = array( 'custom-acct' => $enabled );
	$GLOBALS['opts']    = array( $opt => array( 'acct' => array( 'passed' => $passed ? 1 : 0 ) ) );
	$schedule();
	return array(
		'booked'  => in_array( 'book ' . $event, $GLOBALS['log'], true ),
		'cleared' => in_array( 'clear ' . $event, $GLOBALS['log'], true ),
	);
}

$adapters = array(
	'Meta'        => array( 'insightweb_meta_schedule', INSIGHTWEB_META_EVENT, INSIGHTWEB_META_OPTION, 'meta' ),
	'OpenAI ads'  => array( 'insightweb_openai_schedule', INSIGHTWEB_OPENAI_EVENT, INSIGHTWEB_OPENAI_OPTION, 'openai-ads' ),
	'Pinterest'   => array( 'insightweb_pinterest_schedule', INSIGHTWEB_PINTEREST_EVENT, INSIGHTWEB_PINTEREST_OPTION, 'pinterest' ),
);

foreach ( $adapters as $name => $a ) {
	list( $schedule, $event, $opt, $kind ) = $a;

	$r = scenario( $schedule, $event, $opt, $kind, true, true, false );
	chk( $r['booked'] && ! $r['cleared'], "$name: switched on with its key passed, the daily event is booked" );

	$r = scenario( $schedule, $event, $opt, $kind, true, false, false );
	chk( ! $r['booked'], "$name: switched on but the key has not passed its Check, nothing is booked" );

	$r = scenario( $schedule, $event, $opt, $kind, false, true, false );
	chk( ! $r['booked'], "$name: the key passed but the entry is switched off, nothing is booked" );

	$r = scenario( $schedule, $event, $opt, $kind, false, true, true );
	chk( $r['cleared'] && ! $r['booked'], "$name: booked, then switched off, the event is taken off" );

	$r = scenario( $schedule, $event, $opt, $kind, true, false, true );
	chk( $r['cleared'] && ! $r['booked'], "$name: booked, then the key stops passing, the event is taken off" );

	$r = scenario( $schedule, $event, $opt, $kind, true, true, true );
	chk( ! $r['booked'] && ! $r['cleared'], "$name: already booked and still wanted, it stays booked" );
}

echo $fail ? "$fail failed\n" : "All passed\n";
exit( $fail ? 1 : 0 );
