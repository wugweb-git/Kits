<?php
/**
 * Keywords tab, path section on the newer SQLite driver (WP_MySQL_On_SQLite, as in WordPress Playground 7.x).
 *
 * That driver parses MySQL, so the native-SQLite form (|| and TRIM(page, '/')) fails to parse, and it has no
 * SUBSTRING_INDEX and cannot run TRIM(BOTH '/' FROM ...) either. It does run CONCAT, LOCATE, SUBSTRING and CASE. For that
 * driver the section is built from those only. This test checks the expression has none of the failing parts, then runs it
 * through PDO (the four MySQL functions registered as stand-ins) against the MySQL semantics.
 *
 * Usage: php plugins/insightweb/tests/keywords-section-new-driver-test.php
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
class WP_MySQL_On_SQLite {}

class Section_wpdb {
	public $dbh;
	private $server;
	public function __construct( $dbh, $server ) { $this->dbh = $dbh; $this->server = $server; }
	public function db_server_info() { return $this->server; }
}

$fail = 0;
function chk( $ok, $what ) { global $fail; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n"; if ( ! $ok ) { ++$fail; } }

$root = dirname( __DIR__ );
require_once $root . '/includes/db/dialect.php';
require_once $root . '/admin/tables/class-insightweb-keywords-table.php';

$table = new ReflectionClass( 'InsightWeb_SI_Keywords_Table' );
$obj   = $table->newInstanceWithoutConstructor();
$m     = $table->getMethod( 'section_sql' );
$m->setAccessible( true ); // PHP 8.0 needs this for a private method

$GLOBALS['wpdb'] = new Section_wpdb( new WP_MySQL_On_SQLite(), '8.0.38-mysql-on-sqlite-3.2.1' );
$expr = (string) $m->invoke( $obj );
chk( '' !== $expr, 'the new driver gets a section expression' );
chk( false === strpos( $expr, '||' ), 'no || (the new driver cannot parse it)' );
chk( false === stripos( $expr, 'SUBSTRING_INDEX' ), 'no SUBSTRING_INDEX (the new driver has no such function)' );
chk( false === stripos( $expr, 'TRIM(' ), 'no TRIM (neither TRIM(BOTH ...) nor TRIM(page, ...) runs on it)' );
chk( false === stripos( $expr, 'INSTR' ), 'no INSTR (it is not MySQL syntax the driver parses)' );

// The expression runs, with the MySQL functions it uses registered on a plain SQLite connection, and equals the MySQL result.
$pdo = new PDO( 'sqlite::memory:' );
$pdo->setAttribute( PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION );
$fns = array(
	'CONCAT'    => array( function () { return implode( '', func_get_args() ); }, -1 ),
	'LOCATE'    => array( function ( $needle, $hay ) { $p = strpos( (string) $hay, (string) $needle ); return false === $p ? 0 : $p + 1; }, 2 ),
	'SUBSTRING' => array( function ( $s, $from, $len = null ) { $s = (string) $s; $o = $from - 1; return null === $len ? (string) substr( $s, $o ) : (string) substr( $s, $o, max( 0, $len ) ); }, -1 ),
);
foreach ( $fns as $name => $f ) {
	if ( class_exists( 'Pdo\\Sqlite' ) && $pdo instanceof Pdo\Sqlite ) {
		$pdo->createFunction( $name, $f[0], $f[1] );
	} else {
		@$pdo->sqliteCreateFunction( $name, $f[0], $f[1] ); // @: deprecated from PHP 8.5, the replacement does not exist before 8.4
	}
}
$pdo->exec( 'CREATE TABLE keywords (id INTEGER PRIMARY KEY, page TEXT)' );
$paths = array( '/guide/a/', 'guide/b', '/', '', '/hub', 'a//b', '/x/y/z/', 'page', '/guide', 'guide/', '//guide//x', '/guide/a/b/c/', '/Guide/q/' );
foreach ( $paths as $i => $p ) {
	$pdo->prepare( 'INSERT INTO keywords (id, page) VALUES (?, ?)' )->execute( array( $i + 1, $p ) );
}

/** The MySQL result for one page: SUBSTRING_INDEX(TRIM(BOTH '/' FROM page), '/', 1), wrapped in slashes. */
function mysql_section( $page ) {
	$seg = explode( '/', trim( $page, '/' ), 2 );
	return '/' . $seg[0] . '/';
}

$got = $pdo->query( "SELECT id, {$expr} AS s FROM keywords ORDER BY id" )->fetchAll( PDO::FETCH_KEY_PAIR );
$bad = array();
foreach ( $paths as $i => $p ) {
	$want = mysql_section( $p );
	if ( ( isset( $got[ $i + 1 ] ) ? $got[ $i + 1 ] : null ) !== $want ) {
		$bad[] = "'$p' => " . var_export( isset( $got[ $i + 1 ] ) ? $got[ $i + 1 ] : null, true ) . " (want '$want')";
	}
}
chk( array() === $bad, 'every path gives the same section as the MySQL form' . ( $bad ? ' [' . implode( '; ', $bad ) . ']' : '' ) );

// The older driver and MySQL keep their forms.
$GLOBALS['wpdb'] = new Section_wpdb( new stdClass(), '8.0.36' );
chk( "CONCAT('/', SUBSTRING_INDEX(TRIM(BOTH '/' FROM page), '/', 1), '/')" === (string) $m->invoke( $obj ), 'mysql: the form is unchanged' );
class WP_SQLite_Driver {}
$GLOBALS['wpdb'] = new Section_wpdb( new WP_SQLite_Driver(), 'SQLite 3.45.0' );
chk( false !== strpos( (string) $m->invoke( $obj ), '||' ), 'the older SQLite driver keeps the native SQLite form' );

echo $fail ? "$fail failed\n" : "All passed\n";
exit( $fail ? 1 : 0 );
