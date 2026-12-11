<?php
/**
 * Tests (no WordPress) for the URL Inspection queue builder (audit item 16, indexing project phase 1 task 2):
 *
 * 1. The published pages are read by ID in batches of 500 (keyset paging), never in one query for the whole site, and
 *    each batch asks for its own stored checks.
 * 2. The queue has the priority order of insightweb_inspect_order(): the home page first, then changed pages, then
 *    never-checked pages (newest first), then the oldest checks; a page no longer published is dropped.
 * 3. The count of never-checked pages is for the whole site, not just the part kept in the queue.
 * 4. The 28-day impressions are read once per batch, from stored rows (no API call).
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

$GLOBALS['O']        = array();
$GLOBALS['CALLS']    = array();
$GLOBALS['QS']       = array();
$GLOBALS['IMPRCALLS'] = array();
$GLOBALS['IMPR']     = array();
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
function insightweb_si_object_path( $type, $id ) { return isset( $GLOBALS['GONE'][ $id ] ) ? '' : '/p/' . $id; }
function insightweb_si_page_metrics_for( $paths, $days = 28 ) {
	$GLOBALS['IMPRCALLS'][] = count( $paths );
	return $GLOBALS['IMPR'];
}

// Published IDs 1..1200, each modified a minute after the one before.
const BASE_MODIFIED = 1800000000;

class FakeDb {
	public $posts = 'wp_posts';
	public $seen  = array();
	// prepare() keeps the query and its arguments, so get_results() can tell the kinds of query apart.
	public function prepare( $q, ...$args ) { // As WordPress: one array argument is the list of values.
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		return array( 'q' => $q, 'args' => $args );
	}
	public function get_results( $p ) {
		if ( false !== strpos( $p['q'], 'post_modified_gmt' ) ) {
			$GLOBALS['CALLS'][] = $p['args'];
			$GLOBALS['QS'][]    = $p['q'];
			$after = (int) end( $p['args'] );
			$rows  = array();
			for ( $id = $after + 1; $id <= 1200 && count( $rows ) < 500; $id++ ) {
				$rows[] = (object) array( 'ID' => $id, 'post_modified_gmt' => gmdate( 'Y-m-d H:i:s', BASE_MODIFIED + $id * 60 ) );
			}
			return $rows;
		}
		// The stored checks of the paths in this query's IN list.
		return array_values( array_filter( $this->seen, fn( $r ) => in_array( $r->page, $p['args'], true ) ) );
	}
}
$GLOBALS['wpdb'] = new FakeDb();
$GLOBALS['GONE'] = array( 77777 => true );

$fails = 0;
function t( $ok, $name ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { ++$fails; } }

require_once INSIGHTWEB_DIR . 'includes/db/run-log.php';
require_once INSIGHTWEB_DIR . 'includes/functions/inspect-order.php';
require_once INSIGHTWEB_DIR . 'includes/integrations/search-console-types.php';

// Already checked long ago: /p/5 (not indexed) and /p/900 (indexed). /gone is checked but no longer published.
$GLOBALS['wpdb']->seen = array(
	(object) array( 'page' => '/p/5', 'value' => 0, 'fetched' => 2 ),
	(object) array( 'page' => '/p/900', 'value' => 1, 'fetched' => 2 ),
	(object) array( 'page' => '/gone', 'value' => 0, 'fetched' => 3 ),
);

$never = null;
$q     = insightweb_si_inspect_todo( 4, $never );
t( array( '/', '/p/900', '/p/5', '/p/1200' ) === $q, 'cap 4: the home page, then the two changed checked pages, then the newest never-checked page' );
t( 1199 === $never, 'the never-checked count is for the whole site (1201 published pages, 2 checked)' );

$calls = $GLOBALS['CALLS'];
t( 3 === count( $calls ), 'the 1,200 IDs are read in three batches' );
t( array( 0, 500, 1000 ) === array_map( fn( $a ) => (int) end( $a ), $calls ), 'the batches start after IDs 0, 500 and 1000 (keyset paging)' );
t( 3 === count( $GLOBALS['QS'] ) && array() === array_filter( $GLOBALS['QS'], fn( $q ) => false === strpos( $q, 'LIMIT 500' ) ), 'every batch is a query of at most 500 IDs' );
t( array( 501, 500, 200 ) === $GLOBALS['IMPRCALLS'], 'the impressions are read once per batch, from stored rows (no API call)' );

$GLOBALS['CALLS'] = array();
$never            = null;
$all              = insightweb_si_inspect_todo( 5000, $never );
t( 1201 === count( $all ) && '/' === $all[0], 'with no cap: every live page, the home page first' );
t( in_array( '/p/5', $all, true ) && in_array( '/p/900', $all, true ), 'checked pages still published stay in the queue' );
t( ! in_array( '/gone', $all, true ), 'a page that is no longer published leaves the queue' );
t( 1199 === $never, 'the never-checked count does not change with the cap' );

$GLOBALS['wpdb']->seen = array();
$never = null;
$q     = insightweb_si_inspect_todo( 0, $never );
t( array() === $q && 1201 === $never, 'cap 0 keeps no pages but still counts them' );

echo $fails ? "\n$fails failed\n" : "\nall passed\n";
exit( $fails ? 1 : 0 );
