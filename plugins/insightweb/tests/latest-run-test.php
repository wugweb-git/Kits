<?php
/**
 * Latest run (bug 1): insightweb_rec_latest_attempt() ordered by id, a column rec_attempts does not have (its key is
 * attempt_id), so the query failed and the Recommendations screen named no run. The query runs here for real on SQLite
 * through PDO, with a stand-in $wpdb. The MySQL form is checked against the table's columns in the schema, since no
 * MySQL server runs in CI: every column the ORDER BY names must be a column of rec_attempts.
 *
 * Usage: php plugins/insightweb/tests/latest-run-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
const ARRAY_A = 'ARRAY_A';
function __( $s, $d = '' ) { return $s; }
function get_option( $k, $d = false ) { return true; }
function insightweb_si_ready(): bool { return true; }
function insightweb_si_missing_tables( array $t ): array { return array(); }
function insightweb_si_table( string $n ): string { return $n; }

/** A $wpdb stand-in: prepare() fills %i, %s and %d as WordPress does; get_row() runs the SQL on a PDO connection. */
class Stub_wpdb {
	public string $last_error = '';
	public function __construct( public PDO $pdo ) {}
	public function prepare( string $sql, ...$args ): string {
		$i = 0;
		return preg_replace_callback(
			'/%([isd])/',
			function ( $m ) use ( &$i, $args ) {
				$v = $args[ $i++ ] ?? '';
				if ( 'i' === $m[1] ) {
					return '"' . $v . '"';
				}
				if ( 's' === $m[1] ) {
					return "'" . str_replace( "'", "''", (string) $v ) . "'";
				}
				return (string) (int) $v;
			},
			$sql
		);
	}
	public function get_row( string $sql, $output = null ) {
		try {
			$row             = $this->pdo->query( $sql )->fetch( PDO::FETCH_ASSOC );
			$this->last_error = '';
			return $row ?: null;
		} catch ( PDOException $e ) {
			$this->last_error = $e->getMessage();
			return null;
		}
	}
}

$fail = 0;
function chk( $ok, $what ) { global $fail; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n"; if ( ! $ok ) { ++$fail; } }

$src  = dirname( __DIR__ ) . '/includes/db/rec-store.php';
$schema = dirname( __DIR__ ) . '/includes/db/schema.php';
require $src;

// The table as SQLite holds it: the same columns as the CREATE TABLE in schema.php (the MySQL form is checked below).
$pdo = new PDO( 'sqlite::memory:' );
$pdo->setAttribute( PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION );
$pdo->exec( "CREATE TABLE rec_attempts (attempt_id TEXT PRIMARY KEY, run_id TEXT NOT NULL, rule_version INTEGER NOT NULL DEFAULT 0, status TEXT NOT NULL DEFAULT 'failed', accepted INTEGER NOT NULL DEFAULT 0, ran_at TEXT NULL, items INTEGER NOT NULL DEFAULT 0)" );
$pdo->exec( "INSERT INTO rec_attempts (attempt_id, run_id, status, accepted, ran_at) VALUES ('a-0001', 'run-1', 'ok', 1, '2026-12-01 09:00:00'), ('a-0002', 'run-2', 'ok', 1, '2026-12-02 10:00:00'), ('a-0003', 'run-3', 'failed', 0, '2026-12-03 08:00:00')" );
$GLOBALS['wpdb'] = new Stub_wpdb( $pdo );

$row = insightweb_rec_latest_attempt();
chk( ( $row['attempt_id'] ?? '' ) === 'a-0003', 'latest run: the newest attempt of any status is named (SQLite)' . ( $GLOBALS['wpdb']->last_error ? ' [' . $GLOBALS['wpdb']->last_error . ']' : '' ) );
chk( ( $row['status'] ?? '' ) === 'failed', 'latest run: a failed latest attempt is shown as failed, not hidden' );

// Ties on ran_at: the larger attempt_id is the later one, so the order is stable.
$pdo->exec( "INSERT INTO rec_attempts (attempt_id, run_id, status, accepted, ran_at) VALUES ('a-0004', 'run-4', 'ok', 1, '2026-12-03 08:00:00')" );
$row = insightweb_rec_latest_attempt();
chk( ( $row['attempt_id'] ?? '' ) === 'a-0004', 'latest run: on a tie of ran_at the larger attempt_id is named' );

// MySQL form: the ORDER BY of the same query names only columns that rec_attempts has in the schema.
$code  = (string) file_get_contents( $src );
$fn    = substr( $code, strpos( $code, 'function insightweb_rec_latest_attempt' ) );
$fn    = substr( $fn, 0, strpos( $fn, "\n}\n" ) );
$ok_sql = preg_match( "/ORDER BY (.+?) LIMIT 1/", $fn, $m ) === 1;
chk( $ok_sql, 'latest run: the query has an ORDER BY ... LIMIT 1' );
$order_cols = array();
foreach ( explode( ',', $ok_sql ? $m[1] : '' ) as $part ) {
	$order_cols[] = strtolower( trim( preg_replace( '/\s+(ASC|DESC)\s*$/i', '', trim( $part ) ) ) );
}
$schema_code = (string) file_get_contents( $schema );
$block       = '';
if ( preg_match( '/CREATE TABLE \{\$ra\} \((.*?)\) \{\$c\};/s', $schema_code, $sm ) ) {
	$block = $sm[1];
}
$table_cols = array();
foreach ( explode( "\n", $block ) as $line ) {
	if ( preg_match( '/^\s*([a-z_]+)\s+[a-z]/i', $line, $cm ) && ! preg_match( '/^\s*(PRIMARY|KEY|UNIQUE)\b/i', $line ) ) {
		$table_cols[] = strtolower( $cm[1] );
	}
}
chk( count( $table_cols ) >= 7, 'latest run: the rec_attempts columns are read from the schema (' . count( $table_cols ) . ')' );
foreach ( $order_cols as $c ) {
	chk( in_array( $c, $table_cols, true ), "latest run: ORDER BY column '$c' is a column of rec_attempts (MySQL form)" );
}

echo $fail ? "$fail failed\n" : "All passed\n";
exit( $fail ? 1 : 0 );
