<?php
/**
 * Keywords tab, path section (bug: SUBSTRING_INDEX fails on SQLite, as on the Playground).
 *
 * The first path section of a page ("/guide/") is built in two places of the Keywords list table: the section dropdown
 * and the section filter. The MySQL form stays exactly as it was. On SQLite the same section is built with INSTR and
 * SUBSTR. This test runs the SQLite form for real through PDO and compares it with the MySQL semantics of
 * SUBSTRING_INDEX(TRIM(BOTH '/' FROM page), '/', 1), which no server runs here.
 *
 * Usage: php plugins/insightweb/tests/sqlite-folder-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
function __( $s, $d = '' ) { return $s; }
const ARRAY_A = 'ARRAY_A';
class WP_List_Table {
	public function __construct( $args = array() ) {}
}
class WP_SQLite_Driver {}

/** A $wpdb stand-in: the connection is SQLite (driver class) or MySQL (server string); queries run on a PDO connection. */
class Section_wpdb {
	public function __construct( public $dbh, private string $server, public ?PDO $pdo = null ) {}
	public function db_server_info(): string { return $this->server; }
}

$fail = 0;
function chk( $ok, $what ) { global $fail; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n"; if ( ! $ok ) { ++$fail; } }

$root = dirname( __DIR__ );
require_once $root . '/includes/db/dialect.php';
require_once $root . '/admin/tables/class-insightweb-keywords-table.php';

$mysql_expr = "CONCAT('/', SUBSTRING_INDEX(TRIM(BOTH '/' FROM page), '/', 1), '/')";
$table      = new ReflectionClass( 'InsightWeb_SI_Keywords_Table' );
$obj        = $table->newInstanceWithoutConstructor();

/** The section expression the table would use on the current connection; null when the method is missing (red). */
function section_expr( ReflectionClass $table, object $obj ): ?string {
	if ( ! $table->hasMethod( 'section_sql' ) ) {
		return null;
	}
	$m = $table->getMethod( 'section_sql' );
	$m->setAccessible( true ); // PHP 8.0 needs this for a private method
	return (string) $m->invoke( $obj );
}

// 1. MySQL: the connection is not SQLite, so the statement is the MySQL one, unchanged.
$GLOBALS['wpdb'] = new Section_wpdb( new stdClass(), '8.0.36' );
$mysql           = section_expr( $table, $obj );
chk( $mysql === $mysql_expr, 'mysql: the section expression is the MySQL form, unchanged' );

// 2. SQLite: the same section for the same paths, run through PDO, against the MySQL semantics.
$pdo = new PDO( 'sqlite::memory:' );
$pdo->setAttribute( PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION );
$pdo->exec( 'CREATE TABLE keywords (id INTEGER PRIMARY KEY, page TEXT)' );
$paths = array( '/guide/a/', 'guide/b', '/', '', '/hub', 'a//b', '/x/y/z/', 'page', '/guide', 'guide/', '//guide//x', '/guide/a/b/c/', '/Guide/q/' );
foreach ( $paths as $i => $p ) {
	$pdo->prepare( 'INSERT INTO keywords (id, page) VALUES (?, ?)' )->execute( array( $i + 1, $p ) );
}
$GLOBALS['wpdb'] = new Section_wpdb( new WP_SQLite_Driver(), 'SQLite 3.45.0', $pdo );
$sqlite_expr     = section_expr( $table, $obj );
chk( null !== $sqlite_expr && $sqlite_expr !== $mysql_expr, 'sqlite: the section expression is the SQLite form' );

/** The MySQL result for one page: SUBSTRING_INDEX(TRIM(BOTH '/' FROM page), '/', 1), wrapped in slashes. */
function mysql_section( string $page ): string {
	$t   = trim( $page, '/' );
	$seg = explode( '/', $t, 2 )[0];
	return '/' . $seg . '/';
}

if ( null !== $sqlite_expr ) {
	$got = $pdo->query( "SELECT id, {$sqlite_expr} AS s FROM keywords ORDER BY id" )->fetchAll( PDO::FETCH_KEY_PAIR );
	$bad = array();
	foreach ( $paths as $i => $p ) {
		$want = mysql_section( $p );
		if ( ( $got[ $i + 1 ] ?? null ) !== $want ) {
			$bad[] = "'$p' => " . var_export( $got[ $i + 1 ] ?? null, true ) . " (want '$want')";
		}
	}
	chk( array() === $bad, 'sqlite: every path gives the same section as the MySQL form' . ( $bad ? ' [' . implode( '; ', $bad ) . ']' : '' ) );

	// The dropdown query: DISTINCT sections with the empty-section filter the table applies.
	$distinct = $pdo->query( "SELECT DISTINCT {$sqlite_expr} s FROM keywords WHERE page <> '' ORDER BY s" )->fetchAll( PDO::FETCH_COLUMN );
	$want_set = array_values( array_filter( array_unique( array_map( 'mysql_section', $paths ) ), fn( $s ) => '//' !== $s ) );
	$got_set  = array_values( array_filter( $distinct, fn( $s ) => '//' !== $s ) );
	sort( $want_set, SORT_STRING );
	sort( $got_set, SORT_STRING );
	chk( $got_set === $want_set, 'sqlite: the section dropdown lists the same sections' );

	// The section filter: "= '/guide/'" selects the same rows as the MySQL form.
	$hit  = $pdo->prepare( "SELECT id FROM keywords WHERE {$sqlite_expr} = ? ORDER BY id" );
	$hit->execute( array( '/guide/' ) );
	$ids  = array_map( 'intval', $hit->fetchAll( PDO::FETCH_COLUMN ) );
	$want = array();
	foreach ( $paths as $i => $p ) {
		if ( mysql_section( $p ) === '/guide/' ) {
			$want[] = $i + 1;
		}
	}
	chk( $ids === $want, 'sqlite: the section filter selects the same rows as the MySQL form' );
}

echo $fail ? "$fail failed\n" : "All passed\n";
exit( $fail ? 1 : 0 );
