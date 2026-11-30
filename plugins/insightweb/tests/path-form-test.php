<?php
/**
 * Tests (no WordPress) for one form per page: the trailing slash rule, the host's case, and the merge of two rows of
 * one page.
 *
 * Usage: php plugins/insightweb/tests/path-form-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
$GLOBALS['perma'] = '/%postname%/';
function get_option( $n, $d = false ) { return 'permalink_structure' === $n ? $GLOBALS['perma'] : $d; }
function apply_filters( $h, $v ) { return $v; }
function home_url( $p = '' ) { return 'https://Example.test' . $p; }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function add_action() {}
function add_filter() {}
require dirname( __DIR__ ) . '/includes/db/keyword-records.php';
require dirname( __DIR__ ) . '/includes/db/path-merge.php';

$fail = 0;
function chk( $ok, $what ) { global $fail; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n"; if ( ! $ok ) { ++$fail; } }

chk( '/guide/' === insightweb_si_path_slash( '/guide', 'add' ) && '/guide/' === insightweb_si_path_slash( '/guide/', 'add' ), 'add: a page gets its slash once' );
chk( '/guide' === insightweb_si_path_slash( '/guide/', 'strip' ) && '/' === insightweb_si_path_slash( '/', 'strip' ), 'strip: the slash goes, the home page stays /' );
chk( '/sitemap.xml' === insightweb_si_path_slash( '/sitemap.xml', 'add' ) && '/a/b.pdf' === insightweb_si_path_slash( '/a/b.pdf', 'add' ), 'file addresses are left as they are' );
chk( '/Guide' === insightweb_si_path_slash( '/Guide', '' ) && '/directory/{state}' === insightweb_si_path_slash( '/directory/{state}', 'add' ), 'plain permalinks and patterns are left as they are; case is kept' );

chk( 'add' === insightweb_si_slash_mode(), 'permalinks ending in / mean add' );
chk( '/guide/' === insightweb_si_path( 'https://www.EXAMPLE.test/guide?x=1' ), 'www, the host\'s case and the query do not change the page' );
chk( '/Guide/' === insightweb_si_path( 'https://example.test/Guide' ), 'the path\'s case is kept' );
chk( '' === insightweb_si_path( 'https://other.test/guide/' ), 'another host is not the site' );

$m = insightweb_si_merge_gsc( array( 'clicks' => 2, 'impr' => 30, 'pos' => 5.0 ), array( 'clicks' => 1, 'impr' => 10, 'pos' => 9.0 ) );
chk( 3 === $m['clicks'] && 40 === $m['impr'] && abs( $m['pos'] - 6.0 ) < 0.0001, 'two rows add up; position is weighted by impressions' );
$m = insightweb_si_merge_gsc( array( 'clicks' => 0, 'impr' => 0, 'pos' => null ), array( 'clicks' => 1, 'impr' => 4, 'pos' => 3.0 ) );
chk( 3.0 === $m['pos'] && 4 === $m['impr'], 'a row without a position takes the other one\'s' );

echo $fail ? "FAILED\n" : "All passed\n";
exit( $fail ? 1 : 0 );
