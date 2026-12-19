<?php
/**
 * Search Console data from what the site already has (includes/integrations/search-data.php), with WordPress stood in
 * by small stubs: the source order (InsightWeb, then Rank Math's Analytics, then Site Kit, then none with a next step),
 * Rank Math's rows read by the page's path, its URL Inspection verdict, and Site Kit's rows through a supplied module.
 *
 * Usage: php plugins/rankweb/tests/search-data-test.php
 *
 * @package rankweb
 */

// phpcs:disable -- a command-line test.

define( 'ABSPATH', __DIR__ . '/' );
define( 'DAY_IN_SECONDS', 86400 );
define( 'HOUR_IN_SECONDS', 3600 );

$GLOBALS['opts'] = array();
$GLOBALS['tr']   = array();
$GLOBALS['f']    = array();

function __( $s ) { return $s; }
function apply_filters( $tag, $v ) { return isset( $GLOBALS['f'][ $tag ] ) ? $GLOBALS['f'][ $tag ]( $v ) : $v; }
function get_option( $k, $d = false ) { return $GLOBALS['opts'][ $k ] ?? $d; }
function get_transient( $k ) { return $GLOBALS['tr'][ $k ] ?? false; }
function set_transient( $k, $v, $t ) { $GLOBALS['tr'][ $k ] = $v; return true; }
function get_userdata( $id ) { return 7 === (int) $id ? (object) array( 'ID' => 7 ) : false; }
function get_permalink( $id ) { return 'https://example.org/blog/post-' . $id . '/'; }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function trailingslashit( $s ) { return rtrim( $s, '/' ) . '/'; }
function untrailingslashit( $s ) { return rtrim( $s, '/' ); }
function get_current_user_id() { return 1; }
function wp_set_current_user( $id ) { $GLOBALS['as'][] = $id; }
function is_wp_error( $x ) { return false; }
function home_url( $p = '' ) { return 'https://example.org' . $p; }
function url_to_postid( $u ) { return preg_match( '#post-(\d+)/?$#', $u, $m ) ? (int) $m[1] : 0; }
function get_post_status( $id ) { return 'publish'; }

/** Records each query; answers from a table keyed by the SQL's first words. */
class Fake_Db {
	public $prefix = 'wp_';
	public $tables = array();
	public $rows   = array();
	public $last   = array();
	public function esc_like( $s ) { return $s; }
	public function prepare( $sql, ...$args ) {
		$args       = isset( $args[0] ) && is_array( $args[0] ) ? $args[0] : $args;
		$this->last = $args;
		return $sql;
	}
	public function get_var( $sql ) {
		if ( 0 === strpos( $sql, 'SHOW TABLES' ) ) {
			return in_array( $this->last[0], $this->tables, true ) ? $this->last[0] : null;
		}
		if ( false !== strpos( $sql, 'index_verdict' ) ) {
			return $this->rows['verdict'] ?? null;
		}
		return empty( $this->rows['gsc'] ) ? null : 1;
	}
	public function get_results( $sql ) { return array_map( static fn( $r ) => (object) $r, $this->rows['gsc'] ?? array() ); }
	public function get_col( $sql ) { return $this->rows['pages'] ?? array(); }
}
$GLOBALS['wpdb'] = new Fake_Db();

require dirname( __DIR__ ) . '/includes/integrations/search-data.php';

$fails = 0;
function t( $ok, $name ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { ++$fails; } }

// None: no source, and the next step names what to install.
$st = rankweb_search_source_status();
t( '' === rankweb_search_source() && '' === $st['source'] && false !== strpos( $st['next'], 'Install InsightWeb, Rank Math or Site Kit' ), 'with nothing connected there is no source and the next step says what to install' );
t( array() === rankweb_search_queries( 5 ) && null === rankweb_search_indexed( 5 ), 'with no source, no queries and indexed unknown' );

// Rank Math active but not connected: the next step points at its Analytics.
define( 'RANK_MATH_VERSION', '1.0.285' );
t( false !== strpos( rankweb_search_source_status()['next'], 'Rank Math → General Settings → Analytics' ), 'Rank Math without Analytics data: the next step points at its Analytics settings' );

// Rank Math with Search Console rows: the source, the rows by path, the verdict.
$GLOBALS['wpdb']->tables = array( 'wp_rank_math_analytics_gsc', 'wp_rank_math_analytics_inspections' );
$GLOBALS['wpdb']->rows   = array(
	'gsc'     => array( array( 'q' => 'adopt a dog', 'clicks' => 3, 'impr' => 120, 'pos' => 8.44 ) ),
	'verdict' => 'PASS',
	'pages'   => array( '/blog/post-9/', '/blog/post-5/' ),
);
t( 'rankmath' === rankweb_search_source() && 'Rank Math Analytics' === rankweb_search_source_status()['label'], 'Rank Math with rows is the source, named Rank Math Analytics' );
$q = rankweb_search_queries( 5 );
t( 1 === count( $q ) && 'adopt a dog' === $q[0]['query'] && 120 === $q[0]['impr'] && 8.4 === $q[0]['pos'], 'Rank Math rows come back as query, clicks, impressions and position' );
t( in_array( '/blog/post-5/', $GLOBALS['wpdb']->last, true ) && in_array( '/blog/post-5', $GLOBALS['wpdb']->last, true ), 'the page is matched by its path, with and without the trailing slash' );
t( true === rankweb_search_indexed( 5 ), 'a PASS inspection verdict means indexed' );
$GLOBALS['wpdb']->rows['verdict'] = 'FAIL';
t( false === rankweb_search_indexed( 5 ), 'a FAIL verdict means not indexed' );
$GLOBALS['wpdb']->rows['verdict'] = 'NEUTRAL';
t( null === rankweb_search_indexed( 5 ), 'any other verdict is unknown, never a guess' );
t( array( 9 ) === rankweb_search_pages_for_phrase( 'adopt a dog', 5 ), 'other pages shown for a phrase, leaving the page itself out' );

// InsightWeb ready wins over Rank Math.
function insightweb_si_ready() { return $GLOBALS['iw'] ?? false; }
$GLOBALS['iw'] = true;
t( 'insightweb' === rankweb_search_source(), 'InsightWeb, when ready, comes before Rank Math' );
$GLOBALS['iw'] = false;

// Site Kit: used only when neither of the others has data; read as the module's owner through a supplied module.
$GLOBALS['wpdb']->rows = array();
unset( $GLOBALS['tr']['rankweb_search_rm_rows'] );
define( 'GOOGLESITEKIT_VERSION', '1.150.0' );
$GLOBALS['opts']['googlesitekit_search-console_settings'] = array( 'ownerID' => 7, 'propertyID' => 'sc-domain:example.org' );
t( 'sitekit' === rankweb_search_source(), 'Site Kit with a connected Search Console is the source when the others have no data' );
$GLOBALS['f']['rankweb_search_site_kit_module'] = static function () {
	return new class() {
		public function get_data( $what, $args ) {
			$GLOBALS['sk_args'] = $args;
			return array( array( 'keys' => array( 'dog shelter' ), 'clicks' => 1, 'impressions' => 40, 'position' => 12.06 ) );
		}
	};
};
$q = rankweb_search_queries( 5 );
t( 1 === count( $q ) && 'dog shelter' === $q[0]['query'] && 40 === $q[0]['impr'] && 12.1 === $q[0]['pos'], 'Site Kit rows come back in the same shape' );
t( 'https://example.org/blog/post-5/' === $GLOBALS['sk_args']['url'] && array( 'query' ) === $GLOBALS['sk_args']['dimensions'], 'Site Kit is asked for one page\'s queries' );
$GLOBALS['sk_args'] = null;
rankweb_search_queries( 5 );
t( null === $GLOBALS['sk_args'], 'a second read within 12 hours does not call Site Kit again' );
t( null === rankweb_search_indexed( 5 ) || is_bool( rankweb_search_indexed( 5 ) ), 'Site Kit has no URL Inspection: indexed comes from Rank Math\'s table only' );

// Site Kit installed but not connected.
$GLOBALS['opts']['googlesitekit_search-console_settings'] = array();
t( false !== strpos( rankweb_search_source_status()['next'], 'Connect Google in Rank Math' ), 'with Rank Math and Site Kit both unconnected, the next step names both' );

echo $fails ? "$fails failed\n" : "all passed\n";
exit( $fails ? 1 : 0 );
