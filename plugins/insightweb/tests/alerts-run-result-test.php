<?php
/**
 * The Google Alerts run (includes/integrations/alerts.php) logs its result from what was saved, not from what was read: a
 * run that read links and saved none is a failure, and a run whose links were already known is not (audit A20).
 *
 * Plain PHP with stand-ins for WordPress and $wpdb; the real run and link writer are loaded.
 *
 * Usage: php plugins/insightweb/tests/alerts-run-result-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
// The run loads WordPress's feed.php: an empty stand-in in a temporary folder serves it.
$abs = rtrim( sys_get_temp_dir(), '/' ) . '/insightweb-alerts-test';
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
function get_option( $k, $d = false ) { return $d; }
function insightweb_si_ready() { return true; }
function insightweb_si_table( $t ) { return 'wp_insightweb_' . $t; }
function insightweb_si_key( $name ) { return $GLOBALS['KEYS'][ $name ] ?? ''; }
function insightweb_si_run_guard( $src, $fn, ...$args ) { return $fn( ...$args ); }
function insightweb_si_run_start( $src ) {}
function insightweb_si_run_ok( $src, $info = array() ) { $GLOBALS['RUN'][] = array( 'ok', $src, $info ); }
function insightweb_si_run_fail( $src, $msg ) { $GLOBALS['RUN'][] = array( 'fail', $src, $msg ); }
$GLOBALS['RUN'] = array();
$GLOBALS['KEYS'] = array( 'INSIGHTWEB_GOOGLE_ALERTS_FEED_1' => 'https://www.google.com/alerts/feeds/1/2' );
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
function fetch_feed( $url ) { return new Feed(); }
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

// 1. Links read, none saved: the run is a failure.
$GLOBALS['wpdb']->result = false;
$GLOBALS['RUN']          = array();
insightweb_si_alerts_run_unguarded();
$chk( 1 === count( $GLOBALS['RUN'] ) && 'fail' === $GLOBALS['RUN'][0][0], 'alerts: links read but none saved is logged as a failed run' );

// 2. Links read and saved: the run is ok.
$GLOBALS['wpdb']->result = 1;
$GLOBALS['RUN']          = array();
insightweb_si_alerts_run_unguarded();
$chk( 1 === count( $GLOBALS['RUN'] ) && 'ok' === $GLOBALS['RUN'][0][0] && 2 === $GLOBALS['RUN'][0][2]['added'], 'alerts: links read and saved are logged as an ok run with two added' );

// 3. Links already known (nothing new, nothing failed): still ok.
$GLOBALS['wpdb']->result = 0;
$GLOBALS['RUN']          = array();
insightweb_si_alerts_run_unguarded();
$chk( 1 === count( $GLOBALS['RUN'] ) && 'ok' === $GLOBALS['RUN'][0][0], 'alerts: links already known are not a failed run' );

echo $fail ? "$fail failed\n" : "All passed\n";
exit( $fail ? 1 : 0 );
