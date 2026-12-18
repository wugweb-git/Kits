<?php
/**
 * Keyword queries name only columns the keywords table has (A38, found on the Playground run): the Bing keyword run and the
 * search-data provider once filtered on a lang column that the table never had, so on every install the Bing run selected
 * nothing and the provider returned nothing. A failed select also marks the Bing run failed, not OK with 0 keywords.
 *
 * The table is built from the real CREATE TABLE in includes/db/keyword-table.php, and the statements are the ones in the
 * plugin's files, with the real view conditions. SQLite through PDO stands in for the database.
 *
 * Plain PHP with stand-ins for WordPress. Usage: php plugins/insightweb/tests/keyword-columns-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
define( 'INSIGHTWEB_SI_QUICK_MIN', 10 ); // the plugin's settings default, read by the view conditions
define( 'INSIGHTWEB_SI_ROLE_TRACKED', 1 );
define( 'INSIGHTWEB_SI_ROLE_BRAND', 8 );
function __( $s, $d = null ) { return $s; }
function add_action() {}
function add_filter() {}
function apply_filters( $t, $v ) { return $v; }
function get_locale() { return 'en_GB'; }
function wp_timezone() { return new DateTimeZone( 'UTC' ); }
function wp_date( $f, $ts = null ) { return gmdate( $f, $ts ?? 1800000000 ); }
function wp_clear_scheduled_hook() { return 0; }
function get_option( $k, $d = false ) { return $d; }
function update_option() { return true; }
function insightweb_si_ready() { return true; }
function insightweb_si_bing_on() { return true; }
function insightweb_si_table( $n ) { return 'insightweb_' . $n; }
function insightweb_si_bing_call() { return array(); }
$GLOBALS['runs'] = array();
function insightweb_si_run_start( $src ) { $GLOBALS['runs'][] = array( 'start', $src ); }
function insightweb_si_run_ok( $src, $info = array() ) { $GLOBALS['runs'][] = array( 'ok', $src ); }
function insightweb_si_run_fail( $src, $msg ) { $GLOBALS['runs'][] = array( 'fail', $src, $msg ); }
function insightweb_si_obs_put() { return true; }

$fail = 0;
$t    = function ( bool $ok, string $what ) use ( &$fail ): void {
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n";
	if ( ! $ok ) {
		++$fail;
	}
};

$root = dirname( __DIR__ ) . '/includes/';
require_once $root . 'functions/compute.php';

// 1. The columns of the table, from its real definition.
$schema = (string) file_get_contents( $root . 'db/keyword-table.php' );
preg_match( '/CREATE TABLE \{\$k\} \((.*?)\)\s*\{\$c\};/s', $schema, $m );
$block = $m[1] ?? '';
$cols  = array();
$types = array();
foreach ( preg_split( '/\R/', $block ) as $line ) {
	if ( preg_match( '/^\s+([a-z_][a-z0-9_]*)\s+([a-z]+)/i', $line, $c ) && ! preg_match( '/^(PRIMARY|UNIQUE|KEY)$/i', $c[1] ) ) {
		$cols[]                = strtolower( $c[1] );
		$types[ strtolower( $c[1] ) ] = preg_match( '/int/i', $c[2] ) ? 'INTEGER' : ( preg_match( '/float|double|decimal/i', $c[2] ) ? 'REAL' : 'TEXT' ); // the affinity SQLite gives the column
	}
}
$t( in_array( 'impr28', $cols, true ) && in_array( 'norm', $cols, true ) && ! in_array( 'lang', $cols, true ), 'schema: read ' . count( $cols ) . ' columns from the real definition; no lang column' );

$pdo = new PDO( 'sqlite::memory:' );
// MySQL's IF() exists in SQLite only from 3.48; older SQLite (CI's PHP 8.0 to 8.3) gets it as a user function.
@$pdo->sqliteCreateFunction( 'IF', static function ( $c, $a, $b ) { return $c ? $a : $b; }, 3 ); // @: the method is deprecated from PHP 8.5, and still the only one on 8.0 to 8.3.
$pdo->exec( 'CREATE TABLE insightweb_keywords (' . implode( ', ', array_map( fn( $c ) => $c . ' ' . $types[ $c ], $cols ) ) . ')' );
$pdo->exec( "INSERT INTO insightweb_keywords (id, norm, label, impr28, clicks28, pos28, priority, priority_override, roles, quick_win, dismissed) VALUES
	(1, 'alpha', 'alpha', 50, 5, 3, 'P1', '', 1, 0, 0),
	(2, 'beta', 'beta gamma', 30, 2, 12, 'P2', '', 2, 0, 0),
	(3, 'delta', 'delta {x', 5, 0, 40, 'P3', '', 4, 0, 0)" );

// The statements as the plugin writes them, with %i, %s, %d and the view conditions filled in the way $wpdb->prepare() does.
$bing_src = (string) file_get_contents( $root . 'integrations/bing-crawl.php' );
$prov_src = (string) file_get_contents( $root . 'integrations/search-data-provider.php' );
preg_match( '/"(SELECT id, label FROM %i WHERE[^"]*)"/', $bing_src, $bm );
preg_match( '/"(SELECT norm, label, impr28[^"]*)"/', $prov_src, $pm );
$bing_sql = (string) ( $bm[1] ?? '' );
$prov_sql = (string) ( $pm[1] ?? '' );
$fill     = static function ( string $sql, array $args ): string {
	$sql = str_replace( array( '{$p1}', '{$quick}' ), array( insightweb_si_view_sql( 'p1' ), insightweb_si_view_sql( 'quick' ) ), $sql );
	$i   = 0;
	return (string) preg_replace_callback( '/%[isd]/', function ( $m ) use ( &$i, $args ) {
		$v = $args[ $i++ ];
		return '%i' === $m[0] ? $v : ( '%s' === $m[0] ? "'" . str_replace( "'", "''", (string) $v ) . "'" : (string) (int) $v );
	}, $sql );
};
$bing_run = $fill( $bing_sql, array( 'insightweb_keywords', '%{%', 5 ) );
$prov_run = $fill( $prov_sql, array( 'insightweb_keywords' ) );

// 2. Every statement runs on the table, so every column it names exists.
$ran = function ( string $sql ) use ( $pdo ) {
	try {
		return $pdo->query( $sql )->fetchAll( PDO::FETCH_ASSOC );
	} catch ( PDOException $e ) {
		return $e->getMessage();
	}
};
$b = $ran( $bing_run );
$t( is_array( $b ), 'bing keyword statement runs on the table' . ( is_array( $b ) ? '' : ': ' . $b ) );
$p = $ran( $prov_run );
$t( is_array( $p ), 'search-data provider statement runs on the table' . ( is_array( $p ) ? '' : ': ' . $p ) );

// 3. Every identifier the two statements name is a column of the table or an SQL word.
$words = array( 'select', 'from', 'where', 'and', 'or', 'not', 'like', 'order', 'by', 'desc', 'asc', 'limit', 'if', 'null', 'is', 'in', 'between', 'as', 'coalesce', 'insightweb_keywords' );
$named = array();
foreach ( array( $bing_run, $prov_run ) as $sql ) {
	$plain = (string) preg_replace( "/'[^']*'/", '', $sql ); // string literals are values, not names
	preg_match_all( '/[a-z_][a-z0-9_]*/i', $plain, $ids );
	foreach ( $ids[0] as $id ) {
		$named[ strtolower( $id ) ] = true;
	}
}
$unknown = array_values( array_filter( array_keys( $named ), fn( $id ) => ! in_array( $id, $cols, true ) && ! in_array( $id, $words, true ) ) );
$t( array() === $unknown, 'every name in the two statements is a column of the table (unknown: ' . implode( ', ', $unknown ) . ')' );

// 4. The results: the Bing run gets the P1 and quick-win keywords without a braced pattern, and the provider the keywords
// with 20 or more impressions (both rows 1 and 2, most impressions first; row 3 is braced and below 20).
$ids = static fn( $rows ) => is_array( $rows ) ? array_map( fn( $r ) => (int) $r['id'], $rows ) : 'error';
$t( array( 1, 2 ) === $ids( $b ), 'bing: selects the P1 and quick-win keywords, not the braced one (' . ( is_array( $b ) ? implode( ',', $ids( $b ) ) : $b ) . ')' );
$norms = is_array( $p ) ? array_map( fn( $r ) => (string) $r['norm'], $p ) : array();
$t( array( 'alpha', 'beta' ) === $norms, 'provider: returns the keywords with 20 or more impressions (' . implode( ',', $norms ) . ')' );

// 5. A failed select marks the Bing run failed, and an empty but successful one is OK with 0.
$db = new class() {
	public $prefix     = 'wp_';
	public $last_error = '';
	public $rows       = array();
	public function prepare( $q, ...$a ) { return $q; }
	public function esc_like( $s ) { return $s; }
	public function get_results( $q ) { return $this->rows; }
};
$GLOBALS['wpdb'] = $db;
require_once $root . 'integrations/bing-crawl.php';
$db->last_error = "Unknown column 'lang' in 'where clause'";
$db->rows       = array();
$GLOBALS['runs'] = array();
insightweb_si_bing_kw_run_unguarded( false );
$t( ! empty( $GLOBALS['runs'] ) && 'fail' === $GLOBALS['runs'][ count( $GLOBALS['runs'] ) - 1 ][0] && 'bing_kw' === $GLOBALS['runs'][ count( $GLOBALS['runs'] ) - 1 ][1], 'bing run: a failed select closes the run as failed' );
$t( ! in_array( 'ok', array_column( $GLOBALS['runs'], 0 ), true ), 'bing run: a failed select is not logged OK with 0 keywords' );
$db->last_error = '';
$GLOBALS['runs'] = array();
insightweb_si_bing_kw_run_unguarded( false );
$t( array( array( 'ok', 'bing_kw' ) ) === array_values( array_filter( $GLOBALS['runs'], fn( $r ) => 'ok' === $r[0] ) ), 'bing run: an empty list with no error is OK with 0 keywords' );

echo $fail ? "$fail failed\n" : "All passed\n";
exit( $fail ? 1 : 0 );
