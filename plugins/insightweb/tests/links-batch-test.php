<?php
/**
 * The batched link writer (A20): insightweb_si_link_put_many() gives the same codes and the same rows as one call of
 * insightweb_si_link_put() per row, in statements of up to 200 rows.
 *
 * 1. Codes and final rows match the single-row writer on the same input (added 1, updated 2, unchanged 0, failed or invalid -1).
 * 2. 450 rows go in 3 insert statements.
 * 3. The MySQL statement keeps the single-row ON DUPLICATE KEY UPDATE clause verbatim; SQLite uses no upsert clause.
 * 4. A failed statement is retried row by row, so only the rows that still fail count as failed.
 * 5. A row that changes nothing returns 0, as the single writer does on MySQL (2 only for a changed row).
 *
 * Plain PHP with stand-ins for WordPress; SQLite through PDO stands in for the database.
 * Usage: php plugins/insightweb/tests/links-batch-test.php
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
function wp_cache_delete( $k, $g = '' ) { return true; }
$GLOBALS['opts'] = array();
function get_option( $k, $d = false ) { return $GLOBALS['opts'][ $k ] ?? $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['opts'][ $k ] = $v; return true; }

/** Stand-in for $wpdb over SQLite; counts the statements it runs. */
class BatchDb {
	public $prefix  = '';
	public $queries = array();
	public $pdo;
	public $last_error = '';
	public function __construct( PDO $pdo ) { $this->pdo = $pdo; }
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
		if ( false !== strpos( $sql, 'bad.example' ) ) { // a statement that cannot be written (a stand-in for a row too large for the server)
			$this->last_error = 'bad row';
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
	public function get_col( $sql ) {
		$this->queries[] = $sql;
		try {
			return $this->pdo->query( $sql )->fetchAll( PDO::FETCH_COLUMN );
		} catch ( PDOException $e ) {
			$this->last_error = $e->getMessage();
			return array();
		}
	}
	public function get_var( $sql ) {
		$this->queries[] = $sql;
		return $this->pdo->query( $sql )->fetchColumn();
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
}

/** SQLite with the MySQL LEAST and GREATEST the driver translates (NULL when any argument is NULL). */
function sqlite_links_pdo(): PDO {
	$pdo = class_exists( 'Pdo\\Sqlite' ) ? new Pdo\Sqlite( 'sqlite::memory:' ) : new PDO( 'sqlite::memory:' );
	$pdo->setAttribute( PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION );
	$fns = array(
		'LEAST'    => fn( ...$a ) => in_array( null, $a, true ) ? null : min( $a ),
		'GREATEST' => fn( ...$a ) => in_array( null, $a, true ) ? null : max( $a ),
	);
	foreach ( $fns as $name => $fn ) {
		if ( $pdo instanceof Pdo\Sqlite ) {
			$pdo->createFunction( $name, $fn, -1 );
		} else {
			$pdo->sqliteCreateFunction( $name, $fn, -1 );
		}
	}
	return $pdo;
}

function fresh_db(): array {
	$pdo = sqlite_links_pdo();
	$pdo->exec( 'CREATE TABLE insightweb_links (id INTEGER PRIMARY KEY AUTOINCREMENT, link_key TEXT UNIQUE, domain TEXT, from_url TEXT, linked_url TEXT, anchor TEXT, links INTEGER, first_seen TEXT, last_seen TEXT, source TEXT, type TEXT, hidden INTEGER, note TEXT)' );
	$db = new BatchDb( $pdo );
	return array( $pdo, $db );
}

$fail = 0;
$t    = function ( bool $ok, string $what ) use ( &$fail ): void {
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n";
	if ( ! $ok ) {
		++$fail;
	}
};

require_once dirname( __DIR__ ) . '/includes/db/keyword-rules.php';
require_once dirname( __DIR__ ) . '/includes/db/keyword-table.php';
require_once dirname( __DIR__ ) . '/includes/db/dialect.php';
require_once dirname( __DIR__ ) . '/includes/db/links.php';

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

// 1. The same codes and rows as one call per row.
global $wpdb;
list( $spdo, $sdb ) = fresh_db();
$wpdb               = $sdb;
$single             = array();
foreach ( $rows as $r ) {
	$single[] = insightweb_si_link_put( $r );
}
// PDO returns SQLite integers as strings before PHP 8.1 (CI runs 8.0 to 8.3), so the fetched values are cast before the strict comparison.
$norm = static function ( array $rows ): array {
	return array_map( static fn( $r ) => array( 'link_key' => (string) $r['link_key'], 'first_seen' => (string) $r['first_seen'], 'last_seen' => (string) $r['last_seen'], 'links' => (int) $r['links'], 'anchor' => (string) $r['anchor'] ), $rows );
};
$single_rows = $norm( $spdo->query( 'SELECT link_key, first_seen, last_seen, links, anchor FROM insightweb_links ORDER BY link_key, anchor' )->fetchAll( PDO::FETCH_ASSOC ) );

list( $bpdo, $bdb ) = fresh_db();
$wpdb               = $bdb;
$batch              = insightweb_si_link_put_many( $rows );
$batch_rows         = $norm( $bpdo->query( 'SELECT link_key, first_seen, last_seen, links, anchor FROM insightweb_links ORDER BY link_key, anchor' )->fetchAll( PDO::FETCH_ASSOC ) );
$t( array( 1, 1, 2, -1, 0 ) === $single, 'single: the sequence gives added, added, updated, invalid, unchanged (' . implode( ',', $single ) . ')' );
$t( $single === $batch, 'batch: the same codes as one call per row (' . implode( ',', $batch ) . ')' );
$t( $single_rows === $batch_rows && 2 === count( $batch_rows ), 'batch: the same final rows as one call per row' );

// 2. 450 rows go in 3 insert statements.
list( $pdo450, $db450 ) = fresh_db();
$wpdb                   = $db450;
$many                   = array();
for ( $i = 0; $i < 450; $i++ ) {
	$many[] = array_merge( $base, array( 'from_url' => 'https://press.example/p' . $i ) );
}
$codes450 = insightweb_si_link_put_many( $many );
$inserts  = array_filter( $db450->queries, fn( $q ) => 0 === strpos( ltrim( $q ), 'INSERT' ) );
$t( 450 === count( $codes450 ) && 3 === count( $inserts ), 'chunks: 450 rows in 3 insert statements (' . count( $inserts ) . ')' );
$t( 450 === (int) $pdo450->query( 'SELECT COUNT(*) FROM insightweb_links' )->fetchColumn(), 'chunks: all 450 links are stored' );

// 3. The statement text.
$my = insightweb_si_link_batch_sql( 2, false );
$clause = 'ON DUPLICATE KEY UPDATE first_seen = LEAST(COALESCE(first_seen, VALUES(first_seen)), VALUES(first_seen)), last_seen = GREATEST(COALESCE(last_seen, VALUES(last_seen)), VALUES(last_seen)), links = GREATEST(links, VALUES(links))';
$t( false !== strpos( $my, $clause ) && false !== strpos( (string) file_get_contents( dirname( __DIR__ ) . '/includes/db/links.php' ), $clause ), 'mysql: the batch keeps the single-row upsert clause verbatim' );
$t( 2 === substr_count( $my, '(%s, %s, %s, %s, %s, %d, %s, %s, %s, %s, %d, %s)' ), 'mysql: one row of placeholders per link' );
$t( false === strpos( $my, 'ON CONFLICT' ), 'mysql: no SQLite clause in the MySQL statement' );
$t( false === strpos( (string) file_get_contents( dirname( __DIR__ ) . '/includes/db/links.php' ), 'ON CONFLICT (link_key)' ), 'sqlite: no ON CONFLICT upsert clause in links.php (the driver rejects it)' );

// 4. A failed statement is retried row by row: the good rows are written and only the bad row counts as failed.
$wpdb = new BatchDb( new PDO( 'sqlite::memory:' ) ); // no links table: the read and the insert both fail
$lost = insightweb_si_link_put_many( array( $base, $base ) );
$t( array( -1, -1 ) === $lost, 'failed: with no links table every row fails (' . implode( ',', $lost ) . ')' );

list( $ppdo, $pdb ) = fresh_db();
$wpdb               = $pdb;
$bad                = array_merge( $base, array( 'from_url' => 'https://bad.example/x' ) );
$good2              = array_merge( $base, array( 'from_url' => 'https://press.example/c' ) );
$partial            = insightweb_si_link_put_many( array( $base, $bad, $good2 ) );
$t( array( 1, -1, 1 ) === $partial, 'failed row: the good rows of a failed chunk are written, the bad one counts failed (' . implode( ',', $partial ) . ')' );
$t( 2 === (int) $ppdo->query( 'SELECT COUNT(*) FROM insightweb_links' )->fetchColumn(), 'failed row: two links are stored' );

// 5. A row that changes nothing returns 0; a changed row returns 2. Batch and single writer agree.
list( $udpdo, $udb ) = fresh_db();
$wpdb                = $udb;
foreach ( $rows as $r ) {
	insightweb_si_link_put( $r );
}
$single_again = array();
foreach ( $rows as $r ) {
	$single_again[] = insightweb_si_link_put( $r );
}
list( $ubpdo, $ubdb ) = fresh_db();
$wpdb                 = $ubdb;
insightweb_si_link_put_many( $rows );
$batch_again = insightweb_si_link_put_many( $rows );
$t( array( 0, 0, 0, -1, 0 ) === $single_again, 'unchanged: the single writer returns 0 for rows that change nothing (' . implode( ',', $single_again ) . ')' );
$t( $single_again === $batch_again, 'unchanged: the batch returns the same codes as the single writer (' . implode( ',', $batch_again ) . ')' );

// 6. The import summary shows the rows the database could not save, apart from the skipped ones (A20).
function get_current_user_id() { return 1; }
function get_transient( $k ) { return $GLOBALS['iw_result']; }
function delete_transient( $k ) { return true; }
function esc_html( $s ) { return (string) $s; }
function number_format_i18n( $n ) { return number_format( (float) $n ); }
function wp_admin_notice( $msg, $args = array() ) { $GLOBALS['iw_notice'] = $msg; }
$GLOBALS['iw_result'] = array( 'kind' => 'sites', 'added' => 1, 'updated' => 0, 'failed' => 2, 'skipped' => 0, 'pages' => 0, 'dr' => 0, 'error' => '' );
$_GET['links_imported'] = '1';
insightweb_si_links_import_notice();
$notice = (string) $GLOBALS['iw_notice'];
$t( false !== strpos( $notice, '2 rows could not be saved' ), 'summary: the failed rows are shown as not saved (' . $notice . ')' );
$t( false !== strpos( $notice, ' 0 rows skipped' ), 'summary: failed rows are not counted as skipped' );

echo $fail ? "$fail failed\n" : "All passed\n";
exit( $fail ? 1 : 0 );
