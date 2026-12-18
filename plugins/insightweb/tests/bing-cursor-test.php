<?php
/**
 * Tests (no WordPress, no network) for where Bing's link read carries on (includes/integrations/bing.php):
 *
 * 1. insightweb_si_bing_cursor_next(): a finished read leaves no cursor; a stop keeps the list's first-read time, so the
 *    45-day limit counts from then; an error at the same place adds a failure; after INSIGHTWEB_SI_BING_TRIES the cursor
 *    moves to the next linked page and names the one skipped; past the end of the list there is no cursor.
 * 2. insightweb_si_bing_links() against a stand-in Bing where one linked page always answers 400: the read moves past
 *    it after three runs and then finishes, so the hourly resume stops.
 *
 * Usage: php plugins/insightweb/tests/bing-cursor-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
const DAY_IN_SECONDS  = 86400;
const HOUR_IN_SECONDS = 3600;
class WP_Error {
	public $m;
	public function __construct( $c = '', $m = '' ) { $this->m = $m; }
	public function get_error_message() { return $this->m; }
}
function is_wp_error( $v ) { return $v instanceof WP_Error; }
function __( $s ) { return $s; }
function add_action() {}
function add_filter() {}
$GLOBALS['opts'] = array();
function get_option( $k, $d = false ) { return $GLOBALS['opts'][ $k ] ?? $d; }
function update_option( $k, $v ) { $GLOBALS['opts'][ $k ] = $v; return true; }
function delete_option( $k ) { unset( $GLOBALS['opts'][ $k ] ); return true; }
function insightweb_si_key() { return 'k'; }
function home_url() { return 'https://site.test/'; }
function wp_json_encode( $v, $f = 0 ) { return json_encode( $v, $f ); }
function add_query_arg( $args, $url ) { return $url . '?' . http_build_query( $args ); }
// Stand-in Bing: three linked pages; page B always answers 400 (plain and JSON-quoted).
function wp_remote_get( $url ) {
	if ( false !== strpos( $url, 'GetLinkCounts' ) ) {
		return array( 'code' => 200, 'body' => json_encode( array( 'd' => array( 'Links' => array( array( 'Url' => 'https://ex.test/a' ), array( 'Url' => 'https://ex.test/b' ), array( 'Url' => 'https://ex.test/c' ) ), 'TotalPages' => 1 ) ) ) );
	}
	if ( false !== strpos( rawurldecode( rawurldecode( $url ) ), $GLOBALS['refuse'] ?? 'ex.test/b' ) ) {
		return array( 'code' => 400, 'body' => json_encode( array( 'Message' => 'Bad link' ) ) );
	}
	return array( 'code' => 200, 'body' => json_encode( array( 'd' => array( 'Details' => array( array( 'Url' => 'https://from.test/x', 'AnchorText' => 'x' ) ), 'TotalPages' => 1 ) ) ) );
}
function wp_remote_retrieve_response_code( $r ) { return $r['code']; }
function wp_remote_retrieve_body( $r ) { return $r['body']; }
require dirname( __DIR__ ) . '/includes/integrations/bing.php';

$fail = 0;
function chk( $ok, $what ) { global $fail; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n"; if ( ! $ok ) { ++$fail; } }

// 1. The pure cursor.
$ours = array( 'a', 'b', 'c' );
chk( null === insightweb_si_bing_cursor_next( array(), $ours, null, false, 1000 ), 'a finished read leaves no cursor' );
$c = insightweb_si_bing_cursor_next( array(), $ours, array( 1, 0 ), false, 1000 );
chk( 1000 === $c['at'] && 1 === $c['next'] && 0 === $c['fails'], 'a fresh list stopped on time starts its clock now, with no failure' );
$c2 = insightweb_si_bing_cursor_next( $c, $ours, array( 1, 2 ), false, 5000 );
chk( 1000 === $c2['at'], 'a carried-on list keeps its first-read time (the 45-day limit cannot be pushed back)' );
$f1 = insightweb_si_bing_cursor_next( $c, $ours, array( 1, 0 ), true, 2000 );
$f2 = insightweb_si_bing_cursor_next( $f1, $ours, array( 1, 0 ), true, 3000 );
chk( 1 === $f1['fails'] && 2 === $f2['fails'] && 1 === $f2['next'], 'an error at the same place counts up' );
$f3 = insightweb_si_bing_cursor_next( $f2, $ours, array( 1, 0 ), true, 4000, $sk );
chk( 2 === $f3['next'] && 0 === $f3['page'] && 0 === $f3['fails'] && 'b' === $sk && ! isset( $f3['skipped'] ), 'the third error moves to the next linked page and names the one skipped' );
$o = insightweb_si_bing_cursor_next( array( 'next' => 0, 'page' => 0, 'fails' => 2, 'at' => 1 ), $ours, array( 1, 0 ), true, 4000 );
chk( 1 === $o['fails'], 'an error at a new place starts a new count' );
chk( null === insightweb_si_bing_cursor_next( array( 'next' => 2, 'page' => 0, 'fails' => 2, 'at' => 1 ), $ours, array( 2, 0 ), true, 4000, $sk ) && 'c' === $sk, 'skipping the last linked page ends the read and still names it' );

// 2. Runs against the stand-in Bing.
$runs = 0;
do {
	$r = insightweb_si_bing_links( microtime( true ) + 60 );
	++$runs;
	if ( 1 === $runs ) {
		$at = $GLOBALS['opts'][ INSIGHTWEB_SI_BING_CURSOR ]['at'] ?? 0;
	}
} while ( $r['resume'] && $runs < 10 );
chk( 4 === $runs, 'a linked page Bing always refuses is passed after three tries, then the read finishes (runs: ' . $runs . ')' );
chk( ! isset( $GLOBALS['opts'][ INSIGHTWEB_SI_BING_CURSOR ] ), 'no cursor is left, so no hourly resume is booked' );
$links = array_column( $r['links'], 0 );
// The last linked page refused: the read ends and the warning still names it.
$GLOBALS['opts'] = array();
$GLOBALS['refuse'] = 'ex.test/c';
$runs = 0;
do {
	$r = insightweb_si_bing_links( microtime( true ) + 60 );
	++$runs;
} while ( $r['resume'] && $runs < 10 );
chk( 3 === $runs && false !== strpos( $r['warning'], 'https://ex.test/c' ) && ! isset( $GLOBALS['opts'][ INSIGHTWEB_SI_BING_CURSOR ] ), 'the last linked page refused three times: the read ends and the warning names it' );
chk( in_array( 'https://ex.test/c', $links, true ), 'the linked page after the refused one is read' );

echo $fail ? "\n{$fail} failed\n" : "\nall ok\n";
exit( $fail ? 1 : 0 );
