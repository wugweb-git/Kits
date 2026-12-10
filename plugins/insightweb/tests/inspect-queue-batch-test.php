<?php
/**
 * Tests (no WordPress) for the URL Inspection queue builder (audit item 16):
 *
 * 1. The published pages are read in batches of 500, never in one query for the whole site.
 * 2. The queue has the same order as before: the home page and never-checked pages first (newest first), then the
 *    checked pages in their stored order; a page no longer published is dropped.
 * 3. The count of never-checked pages is for the whole site, not just the part kept in the queue.
 *
 * Usage: php plugins/insightweb/tests/inspect-queue-batch-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
define( 'INSIGHTWEB_DIR', dirname( __DIR__ ) . '/' );
const DAY_IN_SECONDS    = 86400;
const HOUR_IN_SECONDS   = 3600;
const MINUTE_IN_SECONDS = 60;

$GLOBALS['O']     = array();
$GLOBALS['CALLS'] = array();
function __( $s ) { return $s; }
function add_action() {}
function add_filter() {}
function apply_filters( $t, $v ) { return $v; }
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['O'] ) ? $GLOBALS['O'][ $k ] : $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['O'][ $k ] = $v; return true; }
function wp_date( $f, $t = null ) { return gmdate( $f, null === $t ? time() : $t ); }
function get_post_types() { return array( 'post', 'page' ); }
function insightweb_si_ready() { return true; }
function insightweb_si_table( $t ) { return 'wp_insightweb_' . $t; }
function insightweb_conn_blocked() { return false; }
function insightweb_si_object_path( $type, $id ) { return isset( $GLOBALS['GONE'][ $id ] ) ? '' : ( 0 === $id ? '/' : '/p/' . $id ); }
// Published IDs 1..1200. Dates come in blocks of 150 posts with one date, so the batch edges fall inside a block of
// equal dates. The order for equal dates is the ID tie-break when the query asks for it.
function get_posts( $args ) {
	$GLOBALS['CALLS'][] = $args;
	$ids   = range( 1, 1200 );
	$date  = fn( $id ) => intdiv( $id, 150 );
	$tie   = is_array( $args['orderby'] ?? null ) && array_key_exists( 'ID', $args['orderby'] );
	usort(
		$ids,
		function ( $a, $b ) use ( $date, $tie ) {
			if ( $date( $a ) !== $date( $b ) ) {
				return $date( $b ) <=> $date( $a ); // newest date first
			}
			return $tie ? $b <=> $a : $a <=> $b; // ID tie-break, newest first; without it the order is the stub's own
		}
	);
	$pp  = (int) $args['posts_per_page'];
	$off = ( (int) $args['paged'] - 1 ) * $pp;
	return array_slice( $ids, $off, $pp );
}
class FakeDb {
	public $seen = array();
	public function prepare( $q ) { return $q; }
	public function get_results( $q ) { return $this->seen; }
}
$GLOBALS['wpdb'] = new FakeDb();
$GLOBALS['GONE'] = array( 77777 => true );

$fails = 0;
function t( $ok, $name ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { ++$fails; } }

require_once INSIGHTWEB_DIR . 'includes/db/run-log.php';
require_once INSIGHTWEB_DIR . 'includes/integrations/search-console-types.php';

// Already checked: /p/5 (indexed), /p/900 (not indexed), and /gone (no longer published).
$GLOBALS['wpdb']->seen = array(
	(object) array( 'page' => '/p/5', 'value' => 0, 'fetched' => 1 ),
	(object) array( 'page' => '/p/900', 'value' => 1, 'fetched' => 2 ),
	(object) array( 'page' => '/gone', 'value' => 0, 'fetched' => 3 ),
);

$never = null;
$q     = insightweb_si_inspect_todo( 4, $never );
t( array( '/', '/p/1200', '/p/1199', '/p/1198' ) === $q, 'cap 4: the home page then the newest never-checked pages' );
t( 1199 === $never, 'the never-checked count is for the whole site (1201 published, 2 checked)' );

$calls = $GLOBALS['CALLS'];
t( 3 === count( $calls ), 'the 1,201 paths are read in three batches' );
t( array( 500, 500, 500 ) === array_map( fn( $c ) => $c['posts_per_page'], $calls ) || array( 500, 500, 500 ) === array_column( $calls, 'posts_per_page' ) && count( $calls ) === 3 && 500 === $calls[0]['posts_per_page'], 'every batch asks for 500 at most (not -1)' );
t( array( 1, 2, 3 ) === array_column( $calls, 'paged' ), 'the batches are pages 1, 2 and 3' );
t( array() === array_filter( array_column( $calls, 'orderby' ), fn( $o ) => ! is_array( $o ) || ! array_key_exists( 'ID', $o ) ), 'every batch asks for the ID tie-break, so equal dates keep one order across batch edges' );
t( ! in_array( -1, array_column( $calls, 'posts_per_page' ), true ), 'no query asks for every ID at once' );

$GLOBALS['CALLS'] = array();
$never            = null;
$all              = insightweb_si_inspect_todo( 5000, $never );
t( 1199 === $never && 1199 + 2 === count( $all ), 'with no cap: every never-checked page, then the two checked pages that are still live' );
t( in_array( '/p/5', $all, true ) && in_array( '/p/900', $all, true ), 'checked pages still published stay in the queue' );
t( ! in_array( '/gone', $all, true ), 'a page that is no longer published leaves the queue' );
t( array( '/p/5', '/p/900' ) === array_slice( $all, -2 ), 'checked pages keep their stored order, after the never-checked ones' );

$GLOBALS['CALLS'] = array();
$GLOBALS['wpdb']->seen = array();
$never = null;
$q     = insightweb_si_inspect_todo( 0, $never );
t( array() === $q && 1201 === $never, 'cap 0 keeps no pages but still counts them' );

echo $fails ? "\n$fails failed\n" : "\nall passed\n";
exit( $fails ? 1 : 0 );
