<?php
/**
 * Tests (no WordPress, real SQL on SQLite through PDO) for the PageSpeed monthly repair (includes/db/psi-repair.php):
 *
 * 1. A month with daily rows is recomputed from its last daily value (the old code had summed them).
 * 2. An old month with no daily rows left is deleted.
 * 3. A row fetched after the cut-off is untouched, and so is a metric outside the repair (lab LCP).
 * 4. A dry run counts per metric and changes nothing.
 * 5. A second run changes nothing.
 * 6. The decision on its own: before the cut-off with daily rows, without them, after the cut-off.
 *
 * Usage: php plugins/insightweb/tests/psi-repair-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
function insightweb_si_table( $t ) { return $t; }
$GLOBALS['NOW'] = '2026-12-11 10:00:00';
function insightweb_si_now() { return $GLOBALS['NOW']; }
function insightweb_si_ready() { return true; }
function insightweb_si_run_ok( $k, $info ) { $GLOBALS['LOG'][] = array( $k, $info ); }
function add_action() {}
function get_option( $k, $d = false ) { return $GLOBALS['OPT'][ $k ] ?? $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['OPT'][ $k ] = $v; return true; }
function wp_next_scheduled( $h ) { return false; }
function wp_schedule_single_event( $t, $h ) { return true; }
$GLOBALS['OPT'] = array();
$GLOBALS['LOG'] = array();

/** A $wpdb stand-in that runs the real SQL on SQLite: %i table, %s text, %d int, %f float placeholders. */
class Lite_DB {
	public $pdo;
	public function __construct( PDO $pdo ) { $this->pdo = $pdo; }
	public function prepare( $sql, ...$args ) {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		$out = '';
		$i   = 0;
		$n   = strlen( $sql );
		for ( $p = 0; $p < $n; $p++ ) {
			$c = $sql[ $p ];
			if ( '%' === $c && $p + 1 < $n && false !== strpos( 'isdf', $sql[ $p + 1 ] ) ) {
				$t = $sql[ ++$p ];
				$v = $args[ $i++ ];
				if ( 'i' === $t ) {
					$out .= '"' . $v . '"';
				} elseif ( 'd' === $t ) {
					$out .= (int) $v;
				} elseif ( 'f' === $t ) {
					$out .= (float) $v;
				} else {
					$out .= $this->pdo->quote( (string) $v );
				}
			} else {
				$out .= $c;
			}
		}
		return $out;
	}
	public function get_results( $sql ) { return $this->pdo->query( $sql )->fetchAll( PDO::FETCH_OBJ ); }
	public function get_row( $sql ) { $r = $this->pdo->query( $sql )->fetchAll( PDO::FETCH_OBJ ); return $r ? $r[0] : null; }
	public function delete( $table, $where ) {
		return $this->pdo->exec( 'DELETE FROM "' . $table . '" WHERE ' . $this->cond( $where ) );
	}
	public function query( $sql ) { return $this->pdo->exec( $sql ); } // the backup copies (psi_backup) are written with query()
	public function update( $table, $data, $where ) {
		$set = array();
		foreach ( $data as $k => $v ) {
			$set[] = '"' . $k . '" = ' . $this->val( $v );
		}
		return $this->pdo->exec( 'UPDATE "' . $table . '" SET ' . implode( ', ', $set ) . ' WHERE ' . $this->cond( $where ) );
	}
	private function cond( $where ) {
		$c = array();
		foreach ( $where as $k => $v ) {
			$c[] = '"' . $k . '" = ' . $this->val( $v );
		}
		return implode( ' AND ', $c );
	}
	private function val( $v ) { return is_numeric( $v ) ? (string) $v : $this->pdo->quote( (string) $v ); }
}

$fails = 0;
function t( $ok, $name ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { ++$fails; } }

require_once dirname( __DIR__ ) . '/includes/db/psi-repair.php';

$pdo = new PDO( 'sqlite::memory:' );
$pdo->setAttribute( PDO::ATTR_ERRMODE, PDO::ERRMODE_SILENT );
$pdo->exec( 'CREATE TABLE obs (id INTEGER PRIMARY KEY, kw_id INTEGER, page TEXT, page_key TEXT, src TEXT, metric TEXT, period TEXT, d TEXT, clicks INTEGER, impr INTEGER, pos REAL, value REAL, txt TEXT, fetched TEXT)' );
$pdo->exec( 'CREATE TABLE psi_backup (id INTEGER PRIMARY KEY AUTOINCREMENT, run_id TEXT, backed_at TEXT, change_kind TEXT, obs_id INTEGER, kw_id INTEGER, page TEXT, page_key TEXT, src TEXT, metric TEXT, period TEXT, d TEXT, clicks INTEGER, impr INTEGER, pos REAL, value REAL, txt TEXT, fetched TEXT)' );
$ins = $pdo->prepare( 'INSERT INTO obs (id, kw_id, page, page_key, src, metric, period, d, value, txt, fetched) VALUES (?,?,?,?,?,?,?,?,?,?,?)' );
$rows = array(
	// A: September, field LCP mobile, summed by the old code (4300); daily rows remain for 10 and 20 September.
	array( 1, 0, '/a/', 'ka', 'psi', 'field-lcp-mobile', 'month', '2026-09-01', 4300, '', '2026-12-01 00:00:00' ),
	array( 2, 0, '/a/', 'ka', 'psi', 'field-lcp-mobile', 'day', '2026-09-10', 2000, 'd10', '2026-09-10 06:00:00' ),
	array( 3, 0, '/a/', 'ka', 'psi', 'field-lcp-mobile', 'day', '2026-09-20', 2300, 'd20', '2026-09-20 06:00:00' ),
	// B: August, field INP desktop, no daily rows left: the month is deleted.
	array( 4, 0, '/b/', 'kb', 'psi', 'field-inp-desktop', 'month', '2026-08-01', 180, '', '2026-12-01 00:00:00' ),
	// C: September, site CLS mobile, fetched after the cut-off (correct): untouched even though daily rows exist.
	array( 5, 0, '/', 'kc', 'psi', 'site-cls-mobile', 'month', '2026-09-01', 9, '', '2026-12-11 12:00:00' ),
	array( 6, 0, '/c/', 'kc', 'psi', 'site-cls-mobile', 'day', '2026-09-05', 0.1, '', '2026-09-05 06:00:00' ),
	// D: lab LCP is not in the repair: untouched.
	array( 7, 0, '/a/', 'ka', 'psi', 'lcp-mobile', 'month', '2026-09-01', 4000, '', '2026-12-01 00:00:00' ),
	array( 8, 0, '/a/', 'ka', 'psi', 'lcp-mobile', 'day', '2026-09-10', 1000, '', '2026-09-10 06:00:00' ),
);
foreach ( $rows as $r ) {
	$ins->execute( $r );
}
$cutoff = '2026-12-11 10:00:00';
$count  = fn( $sql ) => (int) $pdo->query( $sql )->fetchColumn();
$GLOBALS['wpdb'] = new Lite_DB( $pdo );

/* 6. The decision on its own. */
t( array( 'action' => 'recompute', 'value' => 2300.0, 'txt' => 'd20' ) === insightweb_si_psi_repair_decide( '2026-12-01 00:00:00', $cutoff, array( 'value' => 2300, 'txt' => 'd20' ) ), '6: before the cut-off with daily rows: recomputed from the last one' );
t( array( 'action' => 'delete', 'value' => null, 'txt' => '' ) === insightweb_si_psi_repair_decide( '2026-12-01 00:00:00', $cutoff, null ), '6: before the cut-off with no daily rows: deleted' );
t( array( 'action' => 'untouched', 'value' => null, 'txt' => '' ) === insightweb_si_psi_repair_decide( '2026-12-11 12:00:00', $cutoff, array( 'value' => 2300, 'txt' => 'x' ) ), '6: after the cut-off: untouched' );

/* 4. A dry run counts and changes nothing. */
$dry = insightweb_si_psi_repair_run( true, 0, $cutoff );
$c   = $dry['counts'];
t( 1 === $c['field-lcp-mobile']['recomputed'] && 1 === $c['field-inp-desktop']['deleted'] && 1 === $c['site-cls-mobile']['untouched'], '4: the dry run counts recomputed, deleted and untouched per metric' );
t( ! isset( $c['lcp-mobile'] ), '4: the lab metric is outside the repair and is not counted' );
t( true === $dry['done'] && 4 === $count( 'SELECT COUNT(*) FROM obs WHERE period = "month"' ), '4: the dry run reaches the end and leaves every row in place' );
t( 4300.0 === (float) $pdo->query( 'SELECT value FROM obs WHERE id = 1' )->fetchColumn(), '4: the dry run does not change the value' );

/* 1, 2, 3. The real run. */
$real = insightweb_si_psi_repair_run( false, 0, $cutoff );
t( 2300.0 === (float) $pdo->query( 'SELECT value FROM obs WHERE id = 1' )->fetchColumn(), '1: the September figure is the last daily value (2,300), not the sum (4,300)' );
t( 'd20' === $pdo->query( 'SELECT txt FROM obs WHERE id = 1' )->fetchColumn(), '1: the text comes from that daily row' );
t( 0 === $count( 'SELECT COUNT(*) FROM obs WHERE id = 4' ), '2: the August row with no daily rows left is deleted' );
t( 9.0 === (float) $pdo->query( 'SELECT value FROM obs WHERE id = 5' )->fetchColumn(), '3: the row fetched after the cut-off is untouched' );
t( 4000.0 === (float) $pdo->query( 'SELECT value FROM obs WHERE id = 7' )->fetchColumn(), '3: the lab row is untouched' );
t( true === $real['done'], 'the run reaches the end of the rows' );

/* 5. A second run changes nothing. */
$before = $pdo->query( 'SELECT id, value, txt, fetched FROM obs ORDER BY id' )->fetchAll( PDO::FETCH_ASSOC );
$again  = insightweb_si_psi_repair_run( false, 0, $cutoff );
$after2 = $pdo->query( 'SELECT id, value, txt, fetched FROM obs ORDER BY id' )->fetchAll( PDO::FETCH_ASSOC );
t( $before === $after2, '5: a second run changes no row' );
t( 0 === array_sum( array_map( fn( $m ) => $m['recomputed'] + $m['deleted'], $again['counts'] ) ), '5: a second run recomputes and deletes nothing' );

/* The batches are bounded by time: a run with no time left stops at once and resumes from its cursor. */
$cut = insightweb_si_psi_repair_run( true, 0, $cutoff, microtime( true ) - 1 );
t( false === $cut['done'] && 0 === $cut['last_id'], 'a run with no time left does no batch and reports it is not done' );

echo $fails ? "\n$fails failed\n" : "\nall passed\n";
exit( $fails ? 1 : 0 );
