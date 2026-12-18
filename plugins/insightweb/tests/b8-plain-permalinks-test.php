<?php
/**
 * Tests (no WordPress) for the stored page of a Search Console query-page row on plain permalinks (B8). A plain-permalink
 * address names its post by the query (?p=, ?page_id=), so the stored page must keep that query: two posts must not both be
 * stored as "/". A pretty address has no such query and is stored as before.
 *
 * Usage: php plugins/insightweb/tests/b8-plain-permalinks-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
$GLOBALS['perma'] = '';
function get_option( $n, $d = false ) { return 'permalink_structure' === $n ? $GLOBALS['perma'] : $d; }
function apply_filters( $h, $v ) { return $v; }
function home_url( $p = '' ) { return 'https://example.test' . $p; }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function add_action() {}
function add_filter() {}
require dirname( __DIR__ ) . '/includes/db/keyword-sync.php';
require dirname( __DIR__ ) . '/includes/db/path-merge.php';

$fail = 0;
function chk( $ok, $what ) { global $fail; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n"; if ( ! $ok ) { ++$fail; } }
function qp_page( $url ) { return function_exists( 'insightweb_si_qp_page' ) ? insightweb_si_qp_page( $url ) : '(missing)'; }

chk( function_exists( 'insightweb_si_qp_page' ), 'the query-page page function exists' );

// Plain permalinks: each post keeps its own ?p= or ?page_id=, and the stored page is not "/".
chk( '/?p=4' === qp_page( 'https://example.test/?p=4' ), 'plain: ?p= is kept' );
chk( '/?p=5' === qp_page( 'https://example.test/?p=5' ), 'plain: a second post is kept apart from the first' );
chk( '/?page_id=12' === qp_page( 'https://example.test/?page_id=12' ), 'plain: ?page_id= is kept' );
chk( '/?p=4' === qp_page( 'https://example.test/?p=4&utm_source=news' ), 'plain: tracking parameters are cut, ?p= stays' );
chk( '/' === qp_page( 'https://example.test/' ), 'plain: the home page stays /' );
chk( '/' === qp_page( 'https://example.test/?p=abc' ), 'plain: a query that is not a number is dropped' );

// Pretty permalinks: no such query, so the stored page is the site path as before.
chk( '/guide/' === qp_page( 'https://example.test/guide/?utm_source=news' ), 'pretty: the path is stored as before, the tracking query is cut' );
chk( '' === qp_page( 'https://other.test/?p=4' ), 'another host is not the site' );
chk( qp_page( 'https://example.test/?p=4' ) !== qp_page( 'https://example.test/?p=5' ), 'two plain-permalink posts have two stored pages' );

echo $fail ? "\n$fail FAILED\n" : "\nAll passed\n";
exit( $fail ? 1 : 0 );
