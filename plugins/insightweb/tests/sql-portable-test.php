<?php
/**
 * The five statements that differ between MySQL and SQLite keep their MySQL form on MySQL, byte for byte, and use an
 * SQLite form only when the connection is SQLite (audit A28). Read from the connection, not a constant.
 *
 * 1. The MySQL statements are unchanged in their files (verbatim substrings).
 * 2. The database is detected from the connection: a MySQL connection is not SQLite, an SQLite connection is.
 * 3. On SQLite the link upsert merges inside one statement: an earlier first date, a later last date and the greater count
 *    are kept, and a stale writer cannot roll them back (audit B2).
 *
 * Plain PHP with stand-ins for WordPress; SQLite through PDO stands in for the database.
 * Usage: php plugins/insightweb/tests/sql-portable-test.php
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
function wp_specialchars_decode( $s, $q = 3 ) { return htmlspecialchars_decode( (string) $s, ENT_QUOTES ); }
function get_bloginfo( $k = '' ) { return 'Acme Shop'; }
function home_url( $p = '' ) { return 'https://acme.example/'; }
function has_filter( $t ) { return false; }
$GLOBALS['opts'] = array();
function get_option( $k, $d = false ) { return $GLOBALS['opts'][ $k ] ?? $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['opts'][ $k ] = $v; return true; }
function wp_parse_url( $u, $c = -1 ) { return parse_url( (string) $u, $c ); }
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function esc_url( $s ) { return (string) $s; }
class WP_SQLite_Driver {}
const ARRAY_A = 'ARRAY_A';
class FakeWpdb {
	public $dbh;
	public $prefix = '';
	public $last_error = '';
	private $server;
	private $pdo;
	public function __construct( $dbh, string $server, $pdo = null ) { $this->dbh = $dbh; $this->server = $server; $this->pdo = $pdo; }
	public function db_server_info() { return $this->server; }
	public function prepare( $query, ...$args ) {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0]; // WordPress accepts one array of values
		}
		$i = 0;
		return preg_replace_callback(
			'/%[sdi]/',
			function ( $m ) use ( &$i, $args ) {
				$v = $args[ $i++ ];
				if ( '%i' === $m[0] ) {
					return '"' . $v . '"';
				}
				return is_string( $v ) ? $this->pdo->quote( $v ) : (string) (int) $v;
			},
			$query
		);
	}
	public function query( $sql ) {
		try {
			$st = $this->pdo->prepare( $sql );
			$st->execute();
			return $st->rowCount();
		} catch ( PDOException $e ) {
			$this->last_error = $e->getMessage();
			return false;
		}
	}
	public function get_var( $sql ) { return $this->pdo->query( $sql )->fetchColumn(); }
	public function get_results( $sql, $output = 'OBJECT' ) {
		$rows = $this->pdo->query( $sql )->fetchAll( PDO::FETCH_ASSOC );
		return 'ARRAY_A' === $output ? $rows : array_map( fn( $r ) => (object) $r, $rows );
	}
}

$fail = 0;
$t    = function ( bool $ok, string $what ) use ( &$fail ): void {
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n";
	if ( ! $ok ) {
		++$fail;
	}
};

// 1. The MySQL statements, verbatim, in their files.
$root = dirname( __DIR__ ) . '/includes/db/';
$kw   = (string) file_get_contents( $root . 'keyword-sync.php' );
$kt   = (string) file_get_contents( $root . 'keyword-table.php' );
$rs   = (string) file_get_contents( $root . 'rec-store.php' );
$ln   = (string) file_get_contents( $root . 'links.php' );
$rt   = (string) file_get_contents( $root . 'retention.php' );
$t( false !== strpos( $kw, "'INSERT IGNORE INTO %i (norm, label, roles, page_type, intent, entity, created, updated) VALUES '" ), 'mysql: keyword chunks keep INSERT IGNORE' );
$t( false !== strpos( $kt, "'INSERT IGNORE INTO %i (kw_id, kind, value) VALUES (%d, %s, %s)'" ), 'mysql: keyword membership keeps INSERT IGNORE' );
$t( false !== strpos( $rs, "'INSERT IGNORE INTO %i (kind, issue_id, other_id, created) VALUES (%s, %s, %s, %s)'" ), 'mysql: rec link add keeps INSERT IGNORE' );
$t( false !== strpos( $ln, 'INSERT INTO %i (link_key, domain, from_url, linked_url, anchor, links, first_seen, last_seen, source, type, hidden, note) VALUES (%s, %s, %s, %s, %s, %d, %s, %s, %s, %s, %d, %s) ON DUPLICATE KEY UPDATE first_seen = LEAST(COALESCE(first_seen, VALUES(first_seen)), VALUES(first_seen)), last_seen = GREATEST(COALESCE(last_seen, VALUES(last_seen)), VALUES(last_seen)), links = GREATEST(links, VALUES(links))' ), 'mysql: link upsert keeps ON DUPLICATE KEY UPDATE' );
$t( false !== strpos( $rt, 'DELETE o FROM %i o JOIN (SELECT kw_id, MAX(d) d FROM %i WHERE src = \'trends\' AND metric = \'index\' AND period = \'12m\' GROUP BY kw_id) l ON l.kw_id = o.kw_id WHERE o.src = \'trends\' AND o.metric = \'index\' AND o.period = \'12m\' AND o.d < l.d AND o.d < %s' ), 'mysql: trends prune keeps the join delete' );
foreach ( array( 'keyword-sync' => $kw, 'keyword-table' => $kt, 'rec-store' => $rs, 'links' => $ln, 'retention' => $rt ) as $name => $code ) {
	$t( false !== strpos( $code, 'insightweb_si_db_is_sqlite()' ), "dialect: {$name} chooses its SQLite form by the connection" );
}

require_once dirname( __DIR__ ) . '/includes/db/keyword-rules.php';
require_once dirname( __DIR__ ) . '/includes/db/keyword-table.php';

// 2. The database is detected from the connection.
require_once dirname( __DIR__ ) . '/includes/db/dialect.php';
global $wpdb;
$wpdb = new FakeWpdb( new stdClass(), '8.0.36' );
$t( false === insightweb_si_db_is_sqlite(), 'detect: a MySQL connection is not SQLite' );
$wpdb = new FakeWpdb( new WP_SQLite_Driver(), '8.0.36' );
$t( true === insightweb_si_db_is_sqlite(), 'detect: a connection whose driver is SQLite is SQLite' );
$wpdb = new FakeWpdb( new stdClass(), 'SQLite 3.45.0' );
$t( true === insightweb_si_db_is_sqlite(), 'detect: a server that reports SQLite is SQLite' );

// 3. The link upsert on SQLite: merge inside the statement, no stale write.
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

$pdo = sqlite_links_pdo();
$pdo->exec( 'CREATE TABLE insightweb_links (id INTEGER PRIMARY KEY, link_key TEXT UNIQUE, domain TEXT, from_url TEXT, linked_url TEXT, anchor TEXT, links INTEGER, first_seen TEXT, last_seen TEXT, source TEXT, type TEXT, hidden INTEGER, note TEXT)' );
$wpdb = new FakeWpdb( new WP_SQLite_Driver(), 'SQLite 3.45.0', $pdo );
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
$t( 1 === insightweb_si_link_put( $base ), 'sqlite upsert: a new link is added (1)' );
$t( 2 === insightweb_si_link_put( array_merge( $base, array( 'first_seen' => '2026-10-03', 'last_seen' => '2026-11-01', 'links' => 2 ) ) ), 'sqlite upsert: a link read again is updated (2)' );
$row = $pdo->query( 'SELECT first_seen, last_seen, links FROM insightweb_links' )->fetch( PDO::FETCH_ASSOC );
$t( '2026-10-01' === $row['first_seen'] && '2026-11-01' === $row['last_seen'] && 3 === (int) $row['links'], 'sqlite upsert: keeps the earlier first date, the later last date and the greater count' );
$t( 2 === insightweb_si_link_put( array_merge( $base, array( 'first_seen' => '2026-09-01', 'last_seen' => '2026-09-02', 'links' => 1 ) ) ), 'sqlite upsert: a stale write still counts as an update' );
$row = $pdo->query( 'SELECT first_seen, last_seen, links FROM insightweb_links' )->fetch( PDO::FETCH_ASSOC );
$t( '2026-09-01' === $row['first_seen'] && '2026-11-01' === $row['last_seen'] && 3 === (int) $row['links'], 'sqlite upsert: a stale writer cannot roll last_seen or links back (B2)' );
$t( -1 === insightweb_si_link_put( array_merge( $base, array( 'linked_url' => '' ) ) ), 'sqlite upsert: a row with no target is not valid (-1)' );

// 4. A keyword chunk on SQLite: a norm that is already there is skipped, the rest are stored, and the chunk does not fail (B1).
$kdb = new PDO( 'sqlite::memory:' );
$kdb->exec( 'CREATE TABLE insightweb_keywords (id INTEGER PRIMARY KEY, norm TEXT UNIQUE, label TEXT, roles INTEGER, page_type TEXT, intent TEXT, entity INTEGER, created TEXT, updated TEXT)' );
$kdb->exec( "INSERT INTO insightweb_keywords (norm, label, roles, page_type, intent, entity, created, updated) VALUES ('alpha', 'Alpha', 1, '', '', 0, '2026-12-01', '2026-12-01')" );
$wpdb = new FakeWpdb( new WP_SQLite_Driver(), 'SQLite 3.45.0', $kdb );
require_once dirname( __DIR__ ) . '/includes/db/keyword-sync.php';
$ids = insightweb_si_kw_ids( array( 'Alpha', 'Beta', 'Gamma' ), 1 );
$t( 3 === count( $ids ), 'keyword chunk: every label gets an id, including the one already there' );
$t( 3 === (int) $kdb->query( 'SELECT COUNT(*) FROM insightweb_keywords' )->fetchColumn(), 'keyword chunk: the existing norm is not inserted twice and the new ones are stored' );

// 5. Keyword membership on SQLite: a repeat is not an error, and each value is stored once (A28).
$mdb = new PDO( 'sqlite::memory:' );
$mdb->exec( 'CREATE TABLE insightweb_kw_map (id INTEGER PRIMARY KEY AUTOINCREMENT, kw_id INTEGER, kind TEXT, value TEXT, UNIQUE (kw_id, kind, value))' );
$wpdb = new FakeWpdb( new WP_SQLite_Driver(), 'SQLite 3.45.0', $mdb );
function do_action() {}
$GLOBALS['opts'][ INSIGHTWEB_KW_DB_OPTION ] = INSIGHTWEB_KW_DB_VERSION; // the table is at its current version
insightweb_kw_map_set( 1, 'topic', array( 'a', 'a', 'b' ) );
insightweb_kw_map_set( 1, 'topic', array( 'a', 'b' ) );
$t( 2 === (int) $mdb->query( "SELECT COUNT(*) FROM insightweb_kw_map WHERE kw_id = 1 AND kind = 'topic'" )->fetchColumn(), 'membership: a repeated value is stored once and a repeat is not a failure' );

// 7. Trends prune on SQLite: an older monthly index is removed when a newer one exists for the same keyword, and the count is returned (A28).
$odb = new PDO( 'sqlite::memory:' );
$odb->exec( 'CREATE TABLE insightweb_obs (id INTEGER PRIMARY KEY AUTOINCREMENT, kw_id INTEGER, src TEXT, metric TEXT, period TEXT, d TEXT)' );
$ins = $odb->prepare( "INSERT INTO insightweb_obs (kw_id, src, metric, period, d) VALUES (?, 'trends', 'index', '12m', ?)" );
foreach ( array( array( 1, '2020-01-01' ), array( 1, '2026-12-01' ), array( 2, '2020-01-01' ) ) as $row ) {
	$ins->execute( $row );
}
$wpdb = new FakeWpdb( new WP_SQLite_Driver(), 'SQLite 3.45.0', $odb );
function wp_timezone() { return new DateTimeZone( 'UTC' ); }
require_once dirname( __DIR__ ) . '/includes/db/retention.php';
$removed = insightweb_si_trends_prune();
$left    = $odb->query( 'SELECT kw_id, d FROM insightweb_obs ORDER BY kw_id, d' )->fetchAll( PDO::FETCH_ASSOC );
// PDO returns SQLite integers as strings before PHP 8.1, so the ids are cast before the strict comparison.
$left    = array_map( static function ( $r ) { return array( 'kw_id' => (int) $r['kw_id'], 'd' => (string) $r['d'] ); }, $left );
$t( 1 === $removed, 'trends prune: removes the one older index that has a newer one (returns 1)' );
$t( array( array( 'kw_id' => 1, 'd' => '2026-12-01' ), array( 'kw_id' => 2, 'd' => '2020-01-01' ) ) === $left, 'trends prune: keeps the newest index for each keyword, and a keyword with one index' );

// 6. Return values are checked: a failed query is not "already there" (review nit), and a chunk or membership failure is logged.
$t( false !== strpos( $rs, "return 'failed';" ) && false !== strpos( $rs, "if ( false === \$n ) {" ), 'return: a failed recommendation link is "failed", not "exists"' );
$t( false !== strpos( $kw, "if ( false === \$n ) {" ) && false !== strpos( $kw, 'a chunk was not stored' ), 'return: a failed keyword chunk is logged, not ignored' );
$t( false !== strpos( $kt, 'keyword membership was not stored' ), 'return: a failed keyword membership is logged, not ignored' );

echo $fail ? "$fail failed\n" : "All passed\n";
exit( $fail ? 1 : 0 );
