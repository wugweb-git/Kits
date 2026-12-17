<?php
/**
 * Links upsert on SQLite (bug: the SQLite driver rejects the ON CONFLICT clause, so every link write failed on the
 * Playground).
 *
 * The stand-in $wpdb rejects any statement that contains ON CONFLICT, as the reported driver does, and runs the rest
 * on SQLite through PDO. Then:
 * 1. The single writer gives added 1, updated 2, unchanged 0 and invalid -1, and the stored dates and count are merged.
 * 2. The batched writer gives the same codes and the same final rows as the single writer.
 * 3. No statement the SQLite path sends contains ON CONFLICT.
 * 4. The MySQL statement is unchanged (its ON DUPLICATE KEY UPDATE clause verbatim, in the single writer and the batch).
 *
 * Plain PHP with stand-ins for WordPress; SQLite through PDO stands in for the database.
 * Usage: php plugins/insightweb/tests/links-sqlite-upsert-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
function __( $s ) { return $s; }
function esc_html__( $s ) { return $s; }
function apply_filters( $t, $v ) { return $v; }
function add_action() {}
function add_filter() {}
function wp_strip_all_tags( $s ) { return strip_tags( (string) $s ); }
function esc_url_raw( $s ) { return trim( (string) $s ); }
function wp_date( $f ) { return '2026-12-11'; }
function current_time( $t ) { return '2026-12-11 00:00:00'; }
function wp_parse_url( $u, $c = -1 ) { return parse_url( (string) $u, $c ); }
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function esc_url( $s ) { return (string) $s; }
function wp_specialchars_decode( $s, $q = 3 ) { return htmlspecialchars_decode( (string) $s, ENT_QUOTES ); }
function get_bloginfo( $k = '' ) { return 'Acme Shop'; }
function home_url( $p = '' ) { return 'https://acme.example/'; }
function has_filter( $t ) { return false; }
$GLOBALS['opts'] = array();
function get_option( $k, $d = false ) { return $GLOBALS['opts'][ $k ] ?? $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['opts'][ $k ] = $v; return true; }

/** A $wpdb over SQLite that rejects ON CONFLICT, as the reported driver does. */
class Rejecting_wpdb {
	public $prefix     = '';
	public $queries    = array();
	public $last_error = '';
	public function __construct( public PDO $pdo ) {}
	public function db_server_info() { return 'SQLite 3.45.0'; }
	public function prepare( $q, ...$a ) {
		if ( 1 === count( $a ) && is_array( $a[0] ) ) {
			$a = $a[0];
		}
		$i = 0;
		return preg_replace_callback( '/%[sdi]/', function ( $m ) use ( &$i, $a ) {
			$v = $a[ $i++ ];
			if ( '%i' === $m[0] ) { return (string) $v; }
			if ( '%d' === $m[0] ) { return (string) (int) $v; }
			return $this->pdo->quote( (string) $v );
		}, $q );
	}
	public function query( $sql ) {
		$this->queries[] = $sql;
		if ( false !== stripos( $sql, 'ON CONFLICT' ) ) {
			$this->last_error = 'near "ON": syntax error (driver does not accept ON CONFLICT)';
			return false;
		}
		if ( preg_match( '/^\s*UPDATE\b/i', $sql ) && preg_match( '/\b(MIN|MAX)\s*\(/i', $sql ) ) {
			$this->last_error = 'Failed to parse the MySQL query: MIN/MAX takes one argument in an UPDATE SET (use LEAST/GREATEST)';
			return false;
		}
		try {
			$st = $this->pdo->prepare( $sql );
			$st->execute();
			return $st->rowCount();
		} catch ( PDOException $e ) {
			$this->last_error = $e->getMessage();
			return false;
		}
	}
	public function get_results( $sql, $output = 'OBJECT' ) {
		$this->queries[] = $sql;
		try {
			$rows = $this->pdo->query( $sql )->fetchAll( PDO::FETCH_ASSOC );
		} catch ( PDOException $e ) {
			$this->last_error = $e->getMessage();
			return array();
		}
		return 'ARRAY_A' === $output ? $rows : array_map( fn( $r ) => (object) $r, $rows );
	}
	public function get_col( $sql ) {
		$this->queries[] = $sql;
		return $this->pdo->query( $sql )->fetchAll( PDO::FETCH_COLUMN );
	}
	public function get_var( $sql ) {
		$this->queries[] = $sql;
		return $this->pdo->query( $sql )->fetchColumn();
	}
}

function fresh_db(): array {
	// PHP 8.4 and later: Pdo\Sqlite (its createFunction); earlier versions: PDO::sqliteCreateFunction.
	$pdo = class_exists( 'Pdo\\Sqlite' ) ? new Pdo\Sqlite( 'sqlite::memory:' ) : new PDO( 'sqlite::memory:' );
	$pdo->setAttribute( PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION );
	$register = function ( string $name, callable $fn ) use ( $pdo ): void {
		if ( $pdo instanceof Pdo\Sqlite ) {
			$pdo->createFunction( $name, $fn, -1 );
		} else {
			$pdo->sqliteCreateFunction( $name, $fn, -1 );
		}
	};
	// MySQL LEAST and GREATEST: NULL when any argument is NULL, else the smallest or the largest argument.
	$register( 'LEAST', fn( ...$a ) => in_array( null, $a, true ) ? null : min( $a ) );
	$register( 'GREATEST', fn( ...$a ) => in_array( null, $a, true ) ? null : max( $a ) );
	$pdo->exec( 'CREATE TABLE insightweb_links (id INTEGER PRIMARY KEY AUTOINCREMENT, link_key TEXT UNIQUE, domain TEXT, from_url TEXT, linked_url TEXT, anchor TEXT, links INTEGER, first_seen TEXT, last_seen TEXT, source TEXT, type TEXT, hidden INTEGER, note TEXT)' );
	return array( $pdo, new Rejecting_wpdb( $pdo ) );
}

$fail = 0;
$t    = function ( bool $ok, string $what ) use ( &$fail ): void {
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n";
	if ( ! $ok ) {
		++$fail;
	}
};

$root = dirname( __DIR__ );
require_once $root . '/includes/db/keyword-rules.php';
require_once $root . '/includes/db/keyword-table.php';
require_once $root . '/includes/db/dialect.php';
require_once $root . '/includes/db/links.php';

if ( ! function_exists( 'insightweb_si_table' ) ) {
	function insightweb_si_table( string $n ): string { return 'insightweb_' . $n; }
}

$base = array(
	'from_url'   => 'https://press.example/story',
	'linked_url' => 'https://site.example/',
	'anchor'     => 'Acme',
	'source'     => 'Search Console Links',
	'links'      => 3,
	'first_seen' => '2026-10-01',
	'last_seen'  => '2026-10-05',
);
$rows = array(
	$base,
	array_merge( $base, array( 'anchor' => 'Acme shop' ) ),
	array_merge( $base, array( 'first_seen' => '2026-10-03', 'last_seen' => '2026-11-01', 'links' => 2 ) ),
	array_merge( $base, array( 'linked_url' => '' ) ),
	array_merge( $base, array( 'anchor' => 'Acme shop' ) ),
);
$norm = fn( array $r ) => array_map( fn( $x ) => array_map( 'strval', $x ), $r );

// 1. The single writer on SQLite: the codes and the stored row.
list( $spdo, $sdb ) = fresh_db();
$GLOBALS['wpdb']    = $sdb;
$single             = array_map( 'insightweb_si_link_put', $rows );
$t( array( 1, 1, 2, -1, 0 ) === $single, 'single: added, added, updated, invalid, unchanged on SQLite (' . implode( ',', $single ) . ')' . ( $sdb->last_error ? ' [' . $sdb->last_error . ']' : '' ) );
$single_rows = $norm( $spdo->query( 'SELECT link_key, first_seen, last_seen, links, anchor FROM insightweb_links ORDER BY link_key, anchor' )->fetchAll( PDO::FETCH_ASSOC ) );
$t( 2 === count( $single_rows ), 'single: two links stored on SQLite (' . count( $single_rows ) . ')' );
$merged = $spdo->query( "SELECT first_seen, last_seen, links FROM insightweb_links WHERE anchor = 'Acme'" )->fetch( PDO::FETCH_ASSOC );
$t( '2026-10-01' === ( $merged['first_seen'] ?? '' ) && '2026-11-01' === ( $merged['last_seen'] ?? '' ) && 3 === (int) ( $merged['links'] ?? 0 ), 'single: earliest first date, latest last date and the higher count are kept' );

// 2. The batched writer on SQLite: the same codes and final rows.
list( $bpdo, $bdb ) = fresh_db();
$GLOBALS['wpdb']    = $bdb;
$batch              = insightweb_si_link_put_many( $rows );
$batch_rows         = $norm( $bpdo->query( 'SELECT link_key, first_seen, last_seen, links, anchor FROM insightweb_links ORDER BY link_key, anchor' )->fetchAll( PDO::FETCH_ASSOC ) );
$t( array( 1, 1, 2, -1, 0 ) === $batch && $single === $batch, 'batch: the same codes as one call per row on SQLite (' . implode( ',', $batch ) . ')' );
$t( $single_rows === $batch_rows, 'batch: the same final rows as one call per row on SQLite' );

// 3. No statement the SQLite path sends uses ON CONFLICT.
$bad = array_filter( array_merge( $sdb->queries, $bdb->queries ), fn( $q ) => false !== stripos( $q, 'ON CONFLICT' ) );
$t( array() === $bad, 'sqlite: no statement uses ON CONFLICT (' . count( $bad ) . ' found)' );
$bad_minmax = array_filter( array_merge( $sdb->queries, $bdb->queries ), fn( $q ) => preg_match( '/^\s*UPDATE\b/i', $q ) && preg_match( '/\b(MIN|MAX)\s*\(/i', $q ) );
$t( array() === $bad_minmax, 'sqlite: no UPDATE uses MIN or MAX (' . count( $bad_minmax ) . ' found; LEAST and GREATEST are used)' );

// 4. The MySQL statements are unchanged.
$code = (string) file_get_contents( $root . '/includes/db/links.php' );
$clause = 'ON DUPLICATE KEY UPDATE first_seen = LEAST(COALESCE(first_seen, VALUES(first_seen)), VALUES(first_seen)), last_seen = GREATEST(COALESCE(last_seen, VALUES(last_seen)), VALUES(last_seen)), links = GREATEST(links, VALUES(links))';
$t( false !== strpos( $code, $clause ), 'mysql: the single-row ON DUPLICATE KEY UPDATE clause is verbatim' );

echo $fail ? "$fail failed\n" : "All passed\n";
exit( $fail ? 1 : 0 );
