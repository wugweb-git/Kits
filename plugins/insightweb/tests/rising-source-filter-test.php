<?php
/**
 * Rising tab, the source filter, on the newer SQLite driver (WP_MySQL_On_SQLite, WordPress Playground 7.x).
 *
 * That driver has no FIND_IN_SET, so filtering by source failed there ("no such function: FIND_IN_SET"). For that driver the
 * same match is CONCAT(',', sources, ',') LIKE '%,source,%'. MySQL and the older SQLite driver keep FIND_IN_SET(%s, sources).
 * This test checks the pieces and runs the driver form through PDO (CONCAT registered as a stand-in) against FIND_IN_SET's meaning.
 *
 * Usage: php plugins/insightweb/tests/rising-source-filter-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
function __( $s, $d = '' ) { return $s; }
class WP_List_Table {
	public function __construct( $args = array() ) {}
}
class WP_MySQL_On_SQLite {}
class WP_SQLite_Driver {}
class Src_wpdb {
	public $dbh;
	public function __construct( $dbh ) { $this->dbh = $dbh; }
	public function db_server_info() { return $this->dbh instanceof WP_MySQL_On_SQLite ? '8.0.38-mysql-on-sqlite-3.2.1' : '8.0.36'; }
	public function esc_like( $t ) { return addcslashes( $t, '_%\\' ); }
}

$fail = 0;
function chk( $ok, $what ) { global $fail; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n"; if ( ! $ok ) { ++$fail; } }

$root = dirname( __DIR__ );
require_once $root . '/includes/db/dialect.php';
require_once $root . '/admin/tables/class-insightweb-rising-table.php';

chk( function_exists( 'insightweb_rising_source_filter' ), 'the filter is built by insightweb_rising_source_filter()' );
if ( ! function_exists( 'insightweb_rising_source_filter' ) ) { echo "$fail failed\n"; exit( 1 ); }

$GLOBALS['wpdb'] = new Src_wpdb( new stdClass() );
chk( array( 'FIND_IN_SET(%s, sources)', 'trends_rss' ) === insightweb_rising_source_filter( 'trends_rss' ), 'mysql: FIND_IN_SET(%s, sources) with the source, unchanged' );
$GLOBALS['wpdb'] = new Src_wpdb( new WP_SQLite_Driver() );
chk( array( 'FIND_IN_SET(%s, sources)', 'trends_rss' ) === insightweb_rising_source_filter( 'trends_rss' ), 'the older SQLite driver keeps FIND_IN_SET' );

$GLOBALS['wpdb'] = new Src_wpdb( new WP_MySQL_On_SQLite() );
list( $sql, $arg ) = insightweb_rising_source_filter( 'trends_rss' );
chk( false === stripos( $sql, 'FIND_IN_SET' ), 'the new driver: no FIND_IN_SET' );
chk( 1 === substr_count( $sql, '%s' ), 'the new driver: one placeholder' );

// Run it: the same rows as FIND_IN_SET would pick.
$pdo = new PDO( 'sqlite::memory:' );
$pdo->setAttribute( PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION );
$concat = function () { return implode( '', func_get_args() ); };
if ( class_exists( 'Pdo\\Sqlite' ) && $pdo instanceof Pdo\Sqlite ) {
	$pdo->createFunction( 'CONCAT', $concat, -1 );
} else {
	@$pdo->sqliteCreateFunction( 'CONCAT', $concat, -1 ); // @: deprecated from PHP 8.5, the replacement does not exist before 8.4
}
$pdo->exec( 'CREATE TABLE rising (id INTEGER PRIMARY KEY, sources TEXT)' );
$sets = array( 'trends_rss', 'trends_rss,serp', 'serp,trends_rss', 'serp,trends_rss,gsc', 'serp', 'trends_rss_extra', 'x_trends_rss', 'serp,trends_rss_extra', '', 'trends_rssX,serp' );
foreach ( $sets as $i => $s ) {
	$pdo->prepare( 'INSERT INTO rising (id, sources) VALUES (?, ?)' )->execute( array( $i + 1, $s ) );
}
// MySQL's LIKE takes a backslash as its escape character; plain SQLite needs it said, so this stand-in adds the clause.
$hit = $pdo->prepare( 'SELECT id FROM rising WHERE ' . str_replace( 'LIKE %s', "LIKE ? ESCAPE '\\'", $sql ) . ' ORDER BY id' );
$hit->execute( array( $arg ) );
$got  = array_map( 'intval', $hit->fetchAll( PDO::FETCH_COLUMN ) );
$want = array();
foreach ( $sets as $i => $s ) {
	if ( in_array( 'trends_rss', '' === $s ? array() : explode( ',', $s ), true ) ) {
		$want[] = $i + 1;
	}
}
chk( $got === $want, 'the new driver: picks the same rows as FIND_IN_SET (' . implode( ',', $got ) . ' / ' . implode( ',', $want ) . ')' );

echo $fail ? "$fail failed\n" : "All passed\n";
exit( $fail ? 1 : 0 );
