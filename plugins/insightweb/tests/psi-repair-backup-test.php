<?php
/**
 * Tests (no WordPress; real SQL on SQLite through PDO) for the backup that the PageSpeed monthly repair writes before it
 * changes or deletes a row (includes/db/psi-repair.php):
 *
 * 1. Backup before delete: every recomputed or deleted row has a copy in psi_backup first, carrying the run id and the time.
 * 2. Undo restores the run's rows byte for byte, and a second undo changes nothing.
 * 3. The backup is pruned after 90 days; a row 89 days old stays.
 * 4. When the backup write fails, nothing is changed or deleted, and the run reports it failed.
 * 5. The run log records the counts of rows backed up, changed and deleted.
 * 6. Undo leaves alone a row that now holds the same key under another id (no overwrite of newer data).
 *
 * Usage: php plugins/insightweb/tests/psi-repair-backup-test.php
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
function insightweb_si_run_fail( $k, $msg ) { $GLOBALS['FAILLOG'][] = array( $k, $msg ); }
function add_action() {}
function __( $text, $domain = '' ) { return $text; }
function get_option( $k, $d = false ) { return $GLOBALS['OPT'][ $k ] ?? $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['OPT'][ $k ] = $v; return true; }
function wp_next_scheduled( $h ) { return false; }
function wp_schedule_single_event( $t, $h ) { return true; }
$GLOBALS['OPT']     = array();
$GLOBALS['LOG']     = array();
$GLOBALS['FAILLOG'] = array();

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
	public function get_var( $sql ) { $r = $this->pdo->query( $sql )->fetchColumn(); return false === $r ? null : $r; }
	public function query( $sql ) { return $this->pdo->exec( $sql ); }
	public function delete( $table, $where ) {
		return $this->pdo->exec( 'DELETE FROM "' . $table . '" WHERE ' . $this->cond( $where ) );
	}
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

$cutoff = '2026-12-11 10:00:00';

/** A fresh database with the obs and backup tables and the same rows as the repair's own test. */
function fresh_db() {
	$pdo = new PDO( 'sqlite::memory:' );
	$pdo->setAttribute( PDO::ATTR_ERRMODE, PDO::ERRMODE_SILENT ); // $wpdb returns false on an error; it does not throw
	$pdo->exec( 'CREATE TABLE obs (id INTEGER PRIMARY KEY, kw_id INTEGER, page TEXT, page_key TEXT, src TEXT, metric TEXT, period TEXT, d TEXT, clicks INTEGER, impr INTEGER, pos REAL, value REAL, txt TEXT, fetched TEXT)' );
	$pdo->exec( 'CREATE TABLE psi_backup (id INTEGER PRIMARY KEY AUTOINCREMENT, run_id TEXT, backed_at TEXT, change_kind TEXT, obs_id INTEGER, kw_id INTEGER, page TEXT, page_key TEXT, src TEXT, metric TEXT, period TEXT, d TEXT, clicks INTEGER, impr INTEGER, pos REAL, value REAL, txt TEXT, fetched TEXT)' );
	$ins = $pdo->prepare( 'INSERT INTO obs (id, kw_id, page, page_key, src, metric, period, d, value, txt, fetched) VALUES (?,?,?,?,?,?,?,?,?,?,?)' );
	$rows = array(
		array( 1, 0, '/a/', 'ka', 'psi', 'field-lcp-mobile', 'month', '2026-09-01', 4300.5, '', '2026-12-01 00:00:00' ),
		array( 2, 0, '/a/', 'ka', 'psi', 'field-lcp-mobile', 'day', '2026-09-10', 2000.123456789, 'd10', '2026-09-10 06:00:00' ),
		array( 3, 0, '/a/', 'ka', 'psi', 'field-lcp-mobile', 'day', '2026-09-20', 2300.987654321, 'd20', '2026-09-20 06:00:00' ),
		array( 4, 0, '/b/', 'kb', 'psi', 'field-inp-desktop', 'month', '2026-08-01', 180, '', '2026-12-01 00:00:00' ),
		array( 5, 0, '/', 'kc', 'psi', 'site-cls-mobile', 'month', '2026-09-01', 9, '', '2026-12-11 12:00:00' ),
		array( 6, 0, '/c/', 'kc', 'psi', 'site-cls-mobile', 'day', '2026-09-05', 0.1, '', '2026-09-05 06:00:00' ),
		array( 7, 0, '/a/', 'ka', 'psi', 'lcp-mobile', 'month', '2026-09-01', 4000, '', '2026-12-01 00:00:00' ),
		array( 8, 0, '/a/', 'ka', 'psi', 'lcp-mobile', 'day', '2026-09-10', 1000, '', '2026-09-10 06:00:00' ),
	);
	foreach ( $rows as $r ) {
		$ins->execute( $r );
	}
	$GLOBALS['wpdb'] = new Lite_DB( $pdo );
	return $pdo;
}

/** The whole obs table as a byte string, for comparing before and after. */
function snapshot( PDO $pdo ) {
	return serialize( $pdo->query( 'SELECT * FROM obs ORDER BY id' )->fetchAll( PDO::FETCH_ASSOC ) );
}

/* 1. Backup before delete. */
$pdo = fresh_db();
$res = insightweb_si_psi_repair_run( false, 0, $cutoff, 0, 'R1' );
$b   = $pdo->query( "SELECT * FROM psi_backup WHERE run_id = 'R1' ORDER BY id" )->fetchAll( PDO::FETCH_ASSOC );
t( 2 === count( $b ), '1: each changed or deleted row has one backup row for the run' );
t( 1 === (int) $pdo->query( "SELECT COUNT(*) FROM psi_backup WHERE run_id = 'R1' AND obs_id = 1 AND change_kind = 'recompute'" )->fetchColumn(), '1: the recomputed row (id 1) is backed up as recompute' );
t( 4300.5 === (float) $b[0]['value'] && 'R1' === $b[0]['run_id'] && '' !== (string) $b[0]['backed_at'], '1: the backup keeps the original value and carries the run id and time' );
t( 1 === (int) $pdo->query( "SELECT COUNT(*) FROM psi_backup WHERE run_id = 'R1' AND obs_id = 4 AND change_kind = 'delete' AND value = 180" )->fetchColumn(), '1: the deleted row (id 4) is backed up with its value before it is deleted' );
t( 0 === (int) $pdo->query( 'SELECT COUNT(*) FROM obs WHERE id = 4' )->fetchColumn(), '1: the deleted row is gone from obs (after its backup)' );
t( 1 === $res['counts']['field-lcp-mobile']['backed'] && 1 === $res['counts']['field-inp-desktop']['backed'], '1: the counts give each metric its backed-up rows' );

/* 2. Undo restores byte for byte, and a second undo changes nothing. */
$pdo    = fresh_db();
$before = snapshot( $pdo );
insightweb_si_psi_repair_run( false, 0, $cutoff, 0, 'R2' );
t( $before !== snapshot( $pdo ), '2: the repair changed the table (precondition)' );
$u1 = insightweb_si_psi_repair_undo( 'R2' );
t( $before === snapshot( $pdo ), '2: undo restores the run\'s rows exactly (byte for byte)' );
t( 2 === $u1['restored'] && 0 === $u1['conflicts'], '2: undo reports the two rows it restored and no conflicts' );
$u2 = insightweb_si_psi_repair_undo( 'R2' );
t( $before === snapshot( $pdo ), '2: a second undo leaves the table exactly as it was' );
t( 2 === $u2['restored'], '2: the second undo writes the same two rows again (idempotent)' );

/* 3. Prune: a backup older than 90 days goes; 89 days stays. */
$pdo = fresh_db();
$now = 1800000000;
$pdo->exec( "INSERT INTO psi_backup (run_id, backed_at, change_kind, obs_id, kw_id, page, page_key, src, metric, period, d, value, txt, fetched) VALUES ('OLD91', '" . gmdate( 'Y-m-d H:i:s', $now - 91 * 86400 ) . "', 'recompute', 1, 0, '/a/', 'ka', 'psi', 'm', 'month', '2026-09-01', 1, '', '2026-12-01 00:00:00')" );
$pdo->exec( "INSERT INTO psi_backup (run_id, backed_at, change_kind, obs_id, kw_id, page, page_key, src, metric, period, d, value, txt, fetched) VALUES ('OLD89', '" . gmdate( 'Y-m-d H:i:s', $now - 89 * 86400 ) . "', 'recompute', 1, 0, '/a/', 'ka', 'psi', 'm', 'month', '2026-09-01', 1, '', '2026-12-01 00:00:00')" );
insightweb_si_psi_backup_prune( $now );
t( 0 === (int) $pdo->query( "SELECT COUNT(*) FROM psi_backup WHERE run_id = 'OLD91'" )->fetchColumn(), '3: a backup 91 days old is pruned' );
t( 1 === (int) $pdo->query( "SELECT COUNT(*) FROM psi_backup WHERE run_id = 'OLD89'" )->fetchColumn(), '3: a backup 89 days old is kept' );

/* 4. The backup write fails: nothing is changed or deleted, and the run says so. */
$pdo = fresh_db();
$before = snapshot( $pdo );
$pdo->exec( 'ALTER TABLE psi_backup RENAME TO psi_backup_off' );
$res = insightweb_si_psi_repair_run( false, 0, $cutoff, 0, 'R4' );
t( ! empty( $res['failed'] ), '4: the run reports that the backup write failed' );
t( $before === snapshot( $pdo ), '4: no row was changed or deleted when the backup write failed' );
t( 0 === (int) $pdo->query( 'SELECT COUNT(*) FROM psi_backup_off' )->fetchColumn(), '4: nothing was written to the backup' );
$pdo->exec( 'ALTER TABLE psi_backup_off RENAME TO psi_backup' );

/* 5. The run log records the counts of rows backed up, changed and deleted. */
$GLOBALS['OPT']  = array( 'insightweb_psi_repair_cutoff' => $cutoff );
$GLOBALS['LOG']  = array();
$pdo = fresh_db();
insightweb_si_psi_repair_step();
$logged = $GLOBALS['LOG'][0][1]['counts'] ?? array();
t( 'psi-repair' === ( $GLOBALS['LOG'][0][0] ?? '' ), '5: the run log gets one psi-repair entry when the run is done' );
t( 1 === ( $logged['field-lcp-mobile']['backed'] ?? -1 ) && 1 === ( $logged['field-lcp-mobile']['recomputed'] ?? -1 ), '5: the log counts rows backed up and changed for field-lcp-mobile' );
t( 1 === ( $logged['field-inp-desktop']['backed'] ?? -1 ) && 1 === ( $logged['field-inp-desktop']['deleted'] ?? -1 ), '5: the log counts rows backed up and deleted for field-inp-desktop' );

/* 6. Undo leaves a row that now holds the same key under another id alone. */
$pdo = fresh_db();
insightweb_si_psi_repair_run( false, 0, $cutoff, 0, 'R6' );
$pdo->exec( "INSERT INTO obs (id, kw_id, page, page_key, src, metric, period, d, value, txt, fetched) VALUES (99, 0, '/b/', 'kb', 'psi', 'field-inp-desktop', 'month', '2026-08-01', 555, '', '2026-12-12 00:00:00')" );
$u6 = insightweb_si_psi_repair_undo( 'R6' );
t( 1 === $u6['conflicts'], '6: undo counts the row it could not restore because its key is taken' );
t( 555.0 === (float) $pdo->query( 'SELECT value FROM obs WHERE id = 99' )->fetchColumn(), '6: the newer row keeps its value' );

/* 7. A second run that backs up nothing does not move the undo pointer: run, run again, undo, and the first run's rows come back. */
$pdo  = fresh_db();
$GLOBALS['OPT'] = array();
$orig = snapshot( $pdo );
$r1   = insightweb_si_psi_repair_run( false, 0, $cutoff, 0, 'P1' );
insightweb_si_psi_repair_remember( $r1 );
$afterFirst = snapshot( $pdo );
$r2   = insightweb_si_psi_repair_run( false, 0, $cutoff, 0, 'P2' );
insightweb_si_psi_repair_remember( $r2 );
t( 0 === array_sum( array_map( fn( $m ) => $m['backed'], $r2['counts'] ) ), '7: the second run backs up nothing (precondition)' );
t( 'P1' === get_option( INSIGHTWEB_SI_PSI_REPAIR_RUN ), '7: the undo pointer still names the first run after a run that changed nothing' );
t( $afterFirst === snapshot( $pdo ), '7: the second run leaves the rows as the first run left them' );
insightweb_si_psi_repair_undo( (string) get_option( INSIGHTWEB_SI_PSI_REPAIR_RUN, '' ) );
t( $orig === snapshot( $pdo ), '7: undo after the second run restores the first run\'s rows exactly' );

/* 8. While an automatic repair run is in progress, the CLI refuses (psi-repair and --undo), so it cannot move the undo pointer. */
$GLOBALS['OPT'] = array();
t( null === insightweb_si_psi_repair_guard(), '8: nothing is refused before any automatic run has started' );
update_option( INSIGHTWEB_SI_PSI_REPAIR_CURRENT, 'AUTO1' ); // the automatic run's first step records its run id
$msg = insightweb_si_psi_repair_guard();
t( is_string( $msg ) && false !== strpos( $msg, 'in progress' ), '8: refused, with a message, while the automatic run is in progress' );
update_option( INSIGHTWEB_SI_PSI_REPAIR_DONE, '2026-12-11 10:00:00' );
t( null === insightweb_si_psi_repair_guard(), '8: allowed again once the automatic run is done' );

echo $fails ? "\n$fails failed\n" : "\nall passed\n";
exit( $fails ? 1 : 0 );
