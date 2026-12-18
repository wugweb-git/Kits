<?php
/**
 * Tests (no WordPress) that each Connections card reads every run it logs, and only its own (audit item 22):
 *
 * 1. A card may list several run-log keys: Bing shows a failed crawl or keyword-volume run, not only the links read.
 * 2. The newest good run among the keys is the card's "last data"; the newest problem wins over an older one.
 * 3. SerpApi and Bright Data each log under their own key, so neither card shows the other's error; a worker's POST
 *    cannot name any other key.
 * 4. Glimpse is a source (notices and Site Health) while its connection is on.
 *
 * Usage: php plugins/insightweb/tests/card-run-keys-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
define( 'INSIGHTWEB_DIR', dirname( __DIR__ ) . '/' );
const DAY_IN_SECONDS  = 86400;
const HOUR_IN_SECONDS = 3600;
const WEEK_IN_SECONDS = 604800;

$GLOBALS['O'] = array();
$GLOBALS['F'] = array();
class WP_Error {
	public $message;
	public function __construct( $c = '', $m = '' ) { $this->message = $m; }
	public function get_error_message() { return $this->message; }
}
function is_wp_error( $v ) { return $v instanceof WP_Error; }
function __( $s ) { return $s; }
function add_action() {}
function add_filter( $t, $cb, $p = 10, $n = 1 ) { $GLOBALS['F'][ $t ][] = $cb; }
function apply_filters( $t, $v, ...$a ) { foreach ( $GLOBALS['F'][ $t ] ?? array() as $cb ) { $v = $cb( $v, ...$a ); } return $v; }
function did_action( $t ) { return 1; }
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['O'] ) ? $GLOBALS['O'][ $k ] : $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['O'][ $k ] = $v; return true; }
function add_option( $k, $v ) { $GLOBALS['O'][ $k ] = $v; return true; }
function delete_option( $k ) { unset( $GLOBALS['O'][ $k ] ); return true; }
function home_url( $p = '' ) { return 'https://site.example' . $p; }
function plugins_url( $p = '', $f = '' ) { return 'https://site.example/wp-content/plugins/insightweb/' . $p; }
function content_url() { return 'https://site.example/wp-content'; }
function wp_strip_all_tags( $s ) { return strip_tags( $s ); }
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function sanitize_key( $k ) { return strtolower( preg_replace( '/[^a-z0-9_\-]/i', '', (string) $k ) ); }
function current_user_can( $c ) { return true; }
function admin_url( $p = '' ) { return 'https://site.example/wp-admin/' . $p; }
function wp_nonce_url( $u, $a ) { return $u . '&_wpnonce=x'; }
function wp_date( $f, $t ) { return gmdate( $f, $t ); }
function insightweb_si_cap() { return 'manage_options'; }
function insightweb_si_keep_days() { return 90; }

$fails = 0;
function t( $ok, $name ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { ++$fails; } }

const INSIGHTWEB_REST = 'insightweb/v1';
require_once INSIGHTWEB_DIR . 'admin/sections/settings/keys.php';
require_once INSIGHTWEB_DIR . 'includes/db/run-log.php';
require_once INSIGHTWEB_DIR . 'includes/integrations/rest-reader.php';
require_once INSIGHTWEB_DIR . 'includes/integrations/custom-integrations.php';
require_once INSIGHTWEB_DIR . 'includes/integrations/connection-actions.php';
require_once INSIGHTWEB_DIR . 'admin/sections/settings/connections.php';
require_once INSIGHTWEB_DIR . 'includes/functions/rising.php';
require_once INSIGHTWEB_DIR . 'includes/integrations/glimpse.php';

$now = time();
$reg = insightweb_connections();

/* 1. Bing reads its links, crawl and keyword-volume runs. */
t( array( 'bing', 'bing_crawl', 'bing_kw' ) === $reg['bing']['sources'], 'Bing card lists its three run-log keys' );
t( 'bing' === $reg['bing']['source'], 'source stays a string (the first key) for code that reads one' );
t( array( 'ga4' ) === $reg['ga4']['sources'] && array() === $reg['adsense']['sources'], 'a single key and no key still normalise' );
t( array( 'gsc', 'inspect', 'gsc_types' ) === $reg['gsc']['sources'], 'A22: Search Console lists its daily reports, URL Inspection and the property types' );

update_option(
	INSIGHTWEB_SI_RUNS,
	array(
		'bing'       => array( 'ok' => $now - 100, 'error' => null ),
		'bing_crawl' => array( 'ok' => $now - 9 * DAY_IN_SECONDS, 'error' => array( 'time' => $now - 50, 'message' => 'Bing refused the crawl read.' ) ),
	)
);
t( 'Bing refused the crawl read.' === insightweb_conn_problem( $reg['bing'] ), 'a failed crawl shows on the Bing card while the links read works' );
t( $now - 100 === insightweb_conn_last_ok( $reg['bing'] ), 'last data is the newest good run among the keys' );

/* 2. The newest problem wins. */
update_option(
	INSIGHTWEB_SI_RUNS,
	array(
		'bing'       => array( 'ok' => 0, 'error' => array( 'time' => $now - 500, 'message' => 'old links error' ) ),
		'bing_kw'    => array( 'ok' => 0, 'error' => array( 'time' => $now - 20, 'message' => 'new volumes error' ) ),
		'bing_crawl' => array( 'ok' => $now - 10, 'error' => null ),
	)
);
t( 'new volumes error' === insightweb_conn_problem( $reg['bing'] ), 'the newest problem among the keys is shown' );
update_option( INSIGHTWEB_SI_RUNS, array( 'bing' => array( 'ok' => $now, 'error' => null ) ) );
t( '' === insightweb_conn_problem( $reg['bing'] ), 'no problem when every logged run went well' );

/* 3. SerpApi and Bright Data each read their own key. */
t( array( 'trends_serpapi' ) === $reg['serpapi']['sources'] && array( 'trends_brightdata' ) === $reg['brightdata']['sources'], 'SerpApi and Bright Data cards read different keys' );
t( array( 'rising_trends_interest', 'trends_brightdata' ) === insightweb_si_rising_log_keys( 'trends_interest', array( 'log' => 'trends_brightdata' ) ), 'a Bright Data run is logged under the source and its own key' );
t( array( 'rising_trends_related', 'trends_serpapi' ) === insightweb_si_rising_log_keys( 'trends_related', array( 'log' => 'trends_serpapi' ) ), 'a SerpApi run is logged under the source and its own key' );
t( array( 'rising_gdelt' ) === insightweb_si_rising_log_keys( 'gdelt', array( 'log' => 'gsc' ) ), 'a worker POST cannot write under another key' );
t( array( 'rising_gdelt' ) === insightweb_si_rising_log_keys( 'gdelt', array( 'log' => array( 'x' ) ) ), 'a non-text log value is ignored' );
update_option(
	INSIGHTWEB_SI_RUNS,
	array(
		'rising_trends_interest' => array( 'ok' => 0, 'error' => array( 'time' => $now, 'message' => 'Bright Data answered 401' ) ),
		'trends_brightdata'      => array( 'ok' => 0, 'error' => array( 'time' => $now, 'message' => 'Bright Data answered 401' ) ),
		'trends_serpapi'         => array( 'ok' => $now - 60, 'error' => null ),
	)
);
t( '' === insightweb_conn_problem( $reg['serpapi'] ) && 'Bright Data answered 401' === insightweb_conn_problem( $reg['brightdata'] ), 'a Bright Data error shows on its own card and not on SerpApi' );
foreach ( array( 'trends.php', 'brightdata.php' ) as $f ) {
	$src = (string) file_get_contents( INSIGHTWEB_DIR . 'includes/integrations/' . $f );
	$want = 'trends.php' === $f ? "'log'     => 'trends_serpapi'" : "'log'     => 'trends_brightdata'";
	t( 2 === substr_count( $src, $want ), $f . ': both runs (interest, related) name their own log key' );
}

/* 3b. Until a card's own key has run, it reads the shared Trends runs an existing site already has. */
$GLOBALS['O'] = array();
update_option( INSIGHTWEB_SI_RUNS, array( 'rising_trends_interest' => array( 'ok' => $now - 5, 'error' => null ) ) );
$reg2 = insightweb_connections();
t( $now - 5 === insightweb_conn_last_ok( $reg2['serpapi'] ), 'SerpApi shows the shared Trends data until its own key has run' );
t( $now - 5 === insightweb_conn_last_ok( $reg2['brightdata'] ), 'Bright Data shows the shared Trends data until its own key has run' );
update_option( INSIGHTWEB_SI_RUNS, array( 'rising_trends_interest' => array( 'ok' => $now - 5, 'error' => null ), 'trends_serpapi' => array( 'ok' => $now - 50, 'error' => null ) ) );
$reg2 = insightweb_connections();
t( $now - 50 === insightweb_conn_last_ok( $reg2['serpapi'] ), 'once its own key has run, SerpApi shows its own run, not the fallback' );
t( $now - 5 === insightweb_conn_last_ok( $reg2['brightdata'] ), 'Bright Data still shows the fallback (its own key has not run)' );

/* 3d. A failing shared Trends run never shows on SerpApi's or Bright Data's card (only its time is shared). */
$GLOBALS['O'] = array();
update_option( INSIGHTWEB_SI_RUNS, array( 'rising_trends_interest' => array( 'ok' => 0, 'error' => array( 'time' => $now, 'message' => 'Shared Trends failed' ) ) ) );
$reg3 = insightweb_connections();
t( '' === insightweb_conn_problem( $reg3['serpapi'] ) && '' === insightweb_conn_problem( $reg3['brightdata'] ), 'a failed shared Trends run shows on neither Trends card' );
t( 0 === insightweb_conn_last_ok( $reg3['serpapi'] ), 'a failed shared run gives no last-data time either' );
update_option( INSIGHTWEB_SI_RUNS, array( 'rising_trends_interest' => array( 'ok' => $now - 5, 'error' => array( 'time' => $now, 'message' => 'Shared Trends failed' ) ) ) );
$reg3 = insightweb_connections();
t( '' === insightweb_conn_problem( $reg3['brightdata'] ) && $now - 5 === insightweb_conn_last_ok( $reg3['brightdata'] ), 'the shared time is kept, its failure is not passed on' );

/* 3c. The helper for rising.php sits above the receive function's own docblock (no docblock split). */
$rs = (string) file_get_contents( INSIGHTWEB_DIR . 'includes/functions/rising.php' );
t( false !== strpos( $rs, "}\n\n/**\n * Store one source's results from the worker." ), 'rising.php: the helper is complete before the receive docblock' );

/* 4. Glimpse is a source while it is on. */
t( ! isset( insightweb_si_sources()['glimpse'] ), 'Glimpse is not a source while it has no key' );
define( 'INSIGHTWEB_GLIMPSE_KEY', 'test-value' );
update_option( 'insightweb_conn_glimpse', '1' );
$g = insightweb_si_sources()['glimpse'] ?? array();
t( 31 * DAY_IN_SECONDS === (int) ( $g['every'] ?? 0 ), 'Glimpse is a monthly source once its key is set and it is connected' );

/* 5. A22: each run a connection's job logs shows on its card: URL Inspection and the property types on Search Console, the
 * monthly PageSpeed repair on PageSpeed Insights. */
$reg5 = insightweb_connections();
update_option( INSIGHTWEB_SI_RUNS, array( 'inspect' => array( 'ok' => 0, 'error' => array( 'time' => $now - 10, 'message' => 'No URL Inspection call worked.' ) ) ) );
t( 'No URL Inspection call worked.' === insightweb_conn_problem( $reg5['gsc'] ), 'A22: a URL Inspection failure shows on the Search Console card' );
update_option( INSIGHTWEB_SI_RUNS, array( 'gsc_types' => array( 'ok' => 0, 'error' => array( 'time' => $now - 10, 'message' => 'Property types could not be read.' ) ) ) );
t( 'Property types could not be read.' === insightweb_conn_problem( $reg5['gsc'] ), 'A22: a property-types failure shows on the Search Console card' );
update_option( INSIGHTWEB_SI_RUNS, array( 'psi-repair' => array( 'ok' => 0, 'error' => array( 'time' => $now - 10, 'message' => 'The monthly PageSpeed repair stopped.' ) ) ) );
t( 'The monthly PageSpeed repair stopped.' === insightweb_conn_problem( $reg5['psi'] ), 'A22: a PageSpeed repair failure shows on the PageSpeed Insights card' );

echo $fails ? "\n$fails failed\n" : "\nall passed\n";
exit( $fails ? 1 : 0 );
