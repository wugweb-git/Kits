<?php
/**
 * Google Alerts feeds on Settings → Connections (includes/integrations/alerts.php): three key feeds, more feeds added from one
 * stored list, the same address rule as today, duplicates dropped, a ceiling of 20 feeds in all, one failing feed does not
 * stop the rest, and uninstall deletes the stored list with the other secrets.
 *
 * Plain PHP with stand-ins for WordPress and $wpdb; the real run, the real address check and the real link writer are loaded.
 *
 * Usage: php plugins/insightweb/tests/alerts-feeds-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
// The run loads WordPress's feed.php: an empty stand-in in a temporary folder serves it.
$abs = rtrim( sys_get_temp_dir(), '/' ) . '/insightweb-alerts-feeds-test';
if ( ! is_file( $abs . '/wp-includes/feed.php' ) ) {
	mkdir( $abs . '/wp-includes', 0777, true );
	file_put_contents( $abs . '/wp-includes/feed.php', "<?php\n" );
}
define( 'ABSPATH', $abs . '/' );
const WPINC = 'wp-includes';
const DAY_IN_SECONDS = 86400;
class WP_Error {
	public $m;
	public function __construct( $c = '', $m = '' ) { $this->m = $m; }
	public function get_error_message() { return $this->m; }
}
function is_wp_error( $v ) { return $v instanceof WP_Error; }
function __( $s ) { return $s; }
function apply_filters( $h, $v ) { return $v; }
function add_action() {}
function add_filter() {}
function home_url( $p = '' ) { return 'https://mysite.example' . $p; }
function esc_url_raw( $u ) { return (string) $u; }
function wp_strip_all_tags( $s ) { return strip_tags( (string) $s ); }
function wp_date( $f ) { return gmdate( $f ); }
function wp_parse_url( $u, $c = -1 ) { return -1 === $c ? parse_url( $u ) : parse_url( $u, $c ); }
function wp_parse_str( $s, &$out ) { parse_str( $s, $out ); }
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['OPT'] ) ? $GLOBALS['OPT'][ $k ] : $d; }
function insightweb_si_ready() { return true; }
function insightweb_si_table( $t ) { return 'wp_insightweb_' . $t; }
function insightweb_si_key( $name ) { return $GLOBALS['KEYS'][ $name ] ?? ''; }
function insightweb_si_run_guard( $src, $fn, ...$args ) { return $fn( ...$args ); }
function insightweb_si_run_start( $src ) {}
function insightweb_si_run_ok( $src, $info = array() ) { $GLOBALS['RUN'][] = array( 'ok', $src, $info ); }
function insightweb_si_run_fail( $src, $msg ) { $GLOBALS['RUN'][] = array( 'fail', $src, $msg ); }
$GLOBALS['RUN']     = array();
$GLOBALS['OPT']     = array();
$GLOBALS['KEYS']    = array();
$GLOBALS['FETCHED'] = array();
$GLOBALS['FAIL']    = '';
$GLOBALS['SLOW']    = '';

class Item {
	private $u;
	public function __construct( $u ) { $this->u = $u; }
	public function get_permalink() { return $this->u; }
	public function get_title() { return 'A mention'; }
	public function get_date( $f ) { return '2026-12-01'; }
}
class Feed {
	public function get_items() { return array( new Item( 'https://news.example/a' ), new Item( 'https://news.example/b' ) ); }
}
// Each feed read is recorded; the feed named in $GLOBALS['FAIL'] answers with an error.
function fetch_feed( $url ) {
	$GLOBALS['FETCHED'][] = $url;
	if ( $url === $GLOBALS['SLOW'] ) {
		return new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' ); // a slow feed reaches the run as a timeout error
	}
	return $url === $GLOBALS['FAIL'] ? new WP_Error( 'feed', 'Feed refused' ) : new Feed();
}
class FakeWpdb {
	public $result = 1;
	public function prepare( $q, ...$a ) { return $q; }
	public function query( $q ) { return $this->result; }
}
$GLOBALS['wpdb'] = new FakeWpdb();

require_once dirname( __DIR__ ) . '/includes/db/dialect.php'; // loaded first by bootstrap; links.php calls it (A28)
require_once dirname( __DIR__ ) . '/includes/db/links.php';
require_once dirname( __DIR__ ) . '/includes/imports/links-import.php';
require_once dirname( __DIR__ ) . '/includes/integrations/alerts.php';

$fail = 0;
$chk  = function ( bool $ok, string $what ) use ( &$fail ): void {
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n";
	if ( ! $ok ) {
		++$fail;
	}
};
$reset = function (): void {
	$GLOBALS['RUN']     = array();
	$GLOBALS['FETCHED'] = array();
	$GLOBALS['FAIL']    = '';
	$GLOBALS['SLOW']    = '';
};

$K1   = 'https://www.google.com/alerts/feeds/1/one';
$K2   = 'https://www.google.com/alerts/feeds/2/two';
$K3   = 'https://www.google.com/alerts/feeds/3/three';
$A    = 'https://www.google.co.uk/alerts/feeds/4/four';
$B    = 'https://www.google.com/alerts/feeds/5/five';
$WANT = 'This is not a Google Alerts feed address. It starts https://www.google.com/alerts/feeds/';
$KEYS3 = array( 'INSIGHTWEB_GOOGLE_ALERTS_FEED_1' => $K1, 'INSIGHTWEB_GOOGLE_ALERTS_FEED_2' => $K2, 'INSIGHTWEB_GOOGLE_ALERTS_FEED_3' => $K3 );

// 1. The three key feeds are each read once, in order.
$GLOBALS['KEYS'] = $KEYS3;
$GLOBALS['OPT']  = array();
$reset();
insightweb_si_alerts_run_unguarded();
$chk( array( $K1, $K2, $K3 ) === $GLOBALS['FETCHED'], 'three feeds: the three key feeds are each read once, in order' );

// 2. Five feeds: the three key feeds, then the two added on the stored list.
$GLOBALS['OPT'] = array( 'insightweb_alerts_feeds' => array( $A, $B ) );
$reset();
insightweb_si_alerts_run_unguarded();
$chk( array( $K1, $K2, $K3, $A, $B ) === $GLOBALS['FETCHED'], 'five feeds: the three key feeds, then the two added ones, are read' );

// 3. An address that is not a Google Alerts feed is refused with today's message, and is never read.
$r = insightweb_si_alerts_feed_check( 'https://example.com/alerts/feeds/9' );
$chk( is_wp_error( $r ) && $WANT === $r->get_error_message(), 'invalid address: refused with today\'s message' );
$c = insightweb_alerts_feeds_check_rows( array( 'https://example.com/alerts/feeds/9' ), array() );
$chk( isset( $c['errors'][0] ) && $WANT === $c['errors'][0] && array() === $c['list'], 'invalid address on the list: refused, nothing stored' );
$GLOBALS['OPT'] = array( 'insightweb_alerts_feeds' => array( 'https://example.com/alerts/feeds/9', $A ) );
$reset();
insightweb_si_alerts_run_unguarded();
$chk( array( $K1, $K2, $K3, $A ) === $GLOBALS['FETCHED'], 'invalid stored address: never read, the valid one is' );

// 4. A key feed is still read, and it is not editable here: it is never stored, and a row with its address is dropped.
$GLOBALS['OPT'] = array( 'insightweb_alerts_feeds' => array( $K1, $A ) );
$reset();
insightweb_si_alerts_run_unguarded();
$chk( 1 === count( array_keys( $GLOBALS['FETCHED'], $K1, true ) ), 'key feed: still read, once, even when its address is also on the list' );
$d = insightweb_alerts_feeds_check_rows( array( $K1, $A ), array( $K1, $K2, $K3 ) );
$chk( array( $A ) === $d['list'] && 1 === $d['duplicates'], 'key feed address typed on the list: dropped as a duplicate, not stored' );
$GLOBALS['OPT'] = array( 'insightweb_alerts_feeds' => 'not a list' );
$chk( array() === insightweb_alerts_feeds_stored(), 'stored list: a value that is not a list is read as empty' );

// 5. One failing feed does not stop the rest: feeds 1 and 3 are read and their links counted.
$GLOBALS['OPT'] = array();
$reset();
$GLOBALS['FAIL'] = $K2;
insightweb_si_alerts_run_unguarded();
$chk( array( $K1, $K2, $K3 ) === $GLOBALS['FETCHED'], 'one failing feed: all three feeds are asked' );
$chk( 1 === count( $GLOBALS['RUN'] ) && 'ok' === $GLOBALS['RUN'][0][0] && 4 === $GLOBALS['RUN'][0][2]['rows'], 'one failing feed: the run is ok with the links of feeds 1 and 3' );
$chk( in_array( 'Feed 2 could not be read: Feed refused', (array) $GLOBALS['RUN'][0][2]['warnings'], true ), 'one failing feed: the warning names feed 2' );

// 5b. A slow feed (a timeout) in the first place does not stop the rest: feeds 2 and 3 are still read and counted.
$reset();
$GLOBALS['SLOW'] = $K1;
insightweb_si_alerts_run_unguarded();
$chk( array( $K1, $K2, $K3 ) === $GLOBALS['FETCHED'], 'slow feed: a timed-out first feed does not stop feeds 2 and 3 being asked' );
$chk( 1 === count( $GLOBALS['RUN'] ) && 'ok' === $GLOBALS['RUN'][0][0] && 4 === $GLOBALS['RUN'][0][2]['rows'], 'slow feed: the run is ok with the links of feeds 2 and 3' );
$chk( in_array( 'Feed 1 could not be read: cURL error 28: Operation timed out', (array) $GLOBALS['RUN'][0][2]['warnings'], true ), 'slow feed: the warning names feed 1 and its timeout' );

// 6. Duplicates are dropped once; blank rows are ignored without an error.
$e = insightweb_alerts_feeds_check_rows( array( $A, '', ' ', $A, $B ), array() );
$chk( array( $A, $B ) === $e['list'] && 1 === $e['duplicates'] && array() === $e['errors'], 'duplicates dropped once; blank rows ignored' );

// 7. Ceiling: 20 feeds in all, the three key feeds counted, so 17 can be added; the eighteenth is refused.
$many = array();
for ( $i = 0; $i < 18; $i++ ) {
	$many[] = 'https://www.google.com/alerts/feeds/9/n' . $i;
}
$m = insightweb_alerts_feeds_check_rows( $many, array() );
$chk( $m['over'] && 17 === count( $m['list'] ), 'ceiling: 17 added feeds (20 in all); the eighteenth is refused' );
$GLOBALS['KEYS'] = $KEYS3;
$GLOBALS['OPT']  = array( 'insightweb_alerts_feeds' => $many );
$reset();
insightweb_si_alerts_run_unguarded();
$chk( 20 === count( $GLOBALS['FETCHED'] ), 'ceiling on read: at most 20 feeds are read in a run, even if more are stored by hand' );

// 8. Uninstall deletes the stored list with the other secrets (its addresses carry a feed token).
// The list lives where the uninstall clean-up is written: uninstall.php loads includes/core/site-cleanup.php, which holds it.
$u = (string) file_get_contents( dirname( __DIR__ ) . '/uninstall.php' ) . (string) file_get_contents( dirname( __DIR__ ) . '/includes/core/site-cleanup.php' );
$chk( false !== strpos( $u, "'insightweb_alerts_feeds'" ), 'uninstall: the stored feed list is deleted with the other secrets' );

echo $fail ? "$fail failed\n" : "All passed\n";
exit( $fail ? 1 : 0 );
