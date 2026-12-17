<?php
/**
 * The attention notice on Overview and Settings: lists sources that failed or are late, and nothing else. A refused,
 * not-run or OK source is not listed; a source whose connection is off or has no key is skipped (the Schedule says why).
 * Pure parts only: insightweb_screen_source_attention_items() and insightweb_screen_source_attention_skip().
 *
 * Usage: php plugins/insightweb/tests/screen-source-attention-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
function __( $s ) { return $s; }
function apply_filters( $t, $v ) { return $v; }
function add_action() {}
function add_filter() {}
$GLOBALS['jobs'] = array();
function insightweb_jobs() { return $GLOBALS['jobs']; }
function insightweb_jobs_live_facts( $job ) { return array( 'off' => $job['off'] ); }
require_once dirname( __DIR__ ) . '/admin/screen.php';

$fails = 0;
function t( $ok, $name ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { ++$fails; } }

$rows = array(
	array( 'source' => 'gsc', 'name' => 'Search Console', 'status' => 'failed', 'why' => 'HTTP 500', 'last' => 5, 'problem' => true ),
	array( 'source' => 'ga4', 'name' => 'GA4', 'status' => 'late', 'why' => '', 'last' => 5, 'problem' => true ),
	array( 'source' => 'rising', 'name' => 'Rising', 'status' => 'refused', 'why' => 'HTTP 429', 'last' => 0, 'problem' => false ),
	array( 'source' => 'psi', 'name' => 'PageSpeed', 'status' => 'notrun', 'why' => '', 'last' => 0, 'problem' => false ),
	array( 'source' => 'bing', 'name' => 'Bing', 'status' => 'ok', 'why' => '', 'last' => 9, 'problem' => false ),
);
$items = insightweb_screen_source_attention_items( $rows, array() );
t( 2 === count( $items ), 'only the failed and the late source are listed' );
t( 'Search Console: HTTP 500' === $items[0], 'a failed source reads "name: reason"' );
t( 'GA4 has not updated on schedule.' === $items[1], 'a late source reads "has not updated on schedule."' );
t( ! in_array( 'Rising: HTTP 429', $items, true ) && false === strpos( implode( '|', $items ), 'Rising' ), 'a refused source is NOT listed' );
t( array() === insightweb_screen_source_attention_items( array_slice( $rows, 2 ), array() ), 'refused, not run and OK alone: nothing listed' );
$items = insightweb_screen_source_attention_items( $rows, array( 'gsc' ) );
t( 1 === count( $items ) && false !== strpos( $items[0], 'GA4' ), 'a skipped source (connection off or no key) is not listed' );
t( array() === insightweb_screen_source_attention_items( array(), array() ), 'no rows: nothing listed' );

$GLOBALS['jobs'] = array(
	array( 'id' => 'a', 'source' => 'gsc', 'off' => 'off' ),
	array( 'id' => 'b', 'source' => 'ga4', 'off' => '' ),
	array( 'id' => 'c', 'source' => 'psi', 'off' => 'key' ),
	array( 'id' => 'd', 'source' => '', 'off' => 'off' ),
);
t( array( 'gsc', 'psi' ) === insightweb_screen_source_attention_skip(), 'skip: sources whose job is switched off or needs a key; jobs with no source ignored' );

t( ! insightweb_screen_source_attention_shows( 'overview', '' ), 'the Overview prints nothing from this notice (it already names the failing sources)' );
t( insightweb_screen_source_attention_shows( 'settings', 'connections' ), 'Settings > Connections shows it' );
t( insightweb_screen_source_attention_shows( 'settings', 'numbers' ) && insightweb_screen_source_attention_shows( 'settings', 'data' ), 'every other Settings section shows it' );
t( ! insightweb_screen_source_attention_shows( 'settings', 'schedule' ), 'Settings > Schedule does not (it shows each source)' );
t( ! insightweb_screen_source_attention_shows( 'keywords', '' ), 'other tabs do not' );

echo $fails ? "$fails failed\n" : "All passed\n";
exit( $fails ? 1 : 0 );
