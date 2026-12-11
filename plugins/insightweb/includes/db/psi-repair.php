<?php
/**
 * Repair of PageSpeed real-user figures in the monthly rollup (owner decision (c), 11 Dec 2026). Before the fix in
 * 524eb31, the monthly rollup added up the daily values of Chrome's 28-day figures (field-* and site-* LCP, INP and CLS,
 * mobile and desktop), so a month's figure was a sum, not the last value. No site has the fix yet, so every such monthly
 * row that exists at the first run of this routine was made by the old code. The cut-off is that first run (option
 * insightweb_psi_repair_cutoff): rows fetched before it are repaired, rows fetched after it are correct and never touched.
 *
 * Per row: when daily rows for that page and month still exist, the monthly value becomes the last daily value; otherwise
 * the monthly row is deleted (its days were rolled up and are gone). A repaired row gets a new fetched time, so a second
 * run changes nothing. The run is in batches of 500 by id, bounded by a time budget, and logged under psi-repair.
 *
 * Backup (11 Dec 2026): before a row is changed or deleted, a copy of the original row goes into psi_backup with the run id
 * and the time. A failed backup write stops the run before that row, so nothing is changed without its copy. Copies are
 * pruned after 90 days. wp insightweb psi-repair --undo writes the last run's copies back (byte for byte, and again if run
 * twice). A row whose key is now taken by another id is left as it is.
 *
 * Entry points: a one-time event (scheduled on the first load after the update), and wp insightweb psi-repair [--dry-run]
 * [--undo].
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const INSIGHTWEB_SI_PSI_REPAIR_CUTOFF = 'insightweb_psi_repair_cutoff';
const INSIGHTWEB_SI_PSI_REPAIR_CURSOR = 'insightweb_psi_repair_cursor';
const INSIGHTWEB_SI_PSI_REPAIR_DONE   = 'insightweb_psi_repair_done';
const INSIGHTWEB_SI_PSI_REPAIR_EVENT  = 'insightweb_psi_repair';
const INSIGHTWEB_SI_PSI_REPAIR_RUN    = 'insightweb_psi_repair_run';     // The undo pointer: the last run that backed up at least one row.
const INSIGHTWEB_SI_PSI_REPAIR_CURRENT = 'insightweb_psi_repair_current'; // The run id of the repair in progress, across its steps.
const INSIGHTWEB_SI_PSI_REPAIR_BATCH  = 500;
const INSIGHTWEB_SI_PSI_REPAIR_BUDGET = 20; // Seconds per cron step.
const INSIGHTWEB_SI_PSI_BACKUP_DAYS   = 90; // How long a backup copy is kept.

/** The obs columns a backup copy holds (all of them, so the undo restores the row exactly). */
const INSIGHTWEB_SI_PSI_OBS_COLS = array( 'kw_id', 'page', 'page_key', 'src', 'metric', 'period', 'd', 'clicks', 'impr', 'pos', 'value', 'txt', 'fetched' );

/** The columns written as whole numbers and as floats (the rest are text). */
const INSIGHTWEB_SI_PSI_INT_COLS   = array( 'id', 'kw_id', 'obs_id', 'clicks', 'impr' );
const INSIGHTWEB_SI_PSI_FLOAT_COLS = array( 'pos', 'value' );

/**
 * The monthly metrics the old rollup summed (field-* and site-* LCP, INP and CLS, mobile and desktop).
 *
 * @return string[]
 */
function insightweb_si_psi_repair_metrics(): array {
	$out = array();
	foreach ( array( 'field-lcp', 'field-inp', 'field-cls', 'site-lcp', 'site-inp', 'site-cls' ) as $base ) {
		foreach ( array( 'mobile', 'desktop' ) as $device ) {
			$out[] = $base . '-' . $device;
		}
	}
	return $out;
}

/**
 * What to do with one monthly row. Pure: the caller reads the row and the last daily value.
 *
 * @param string     $fetched When the row was last written ('Y-m-d H:i:s').
 * @param string     $cutoff  The cut-off ('Y-m-d H:i:s'): rows fetched before it are old.
 * @param array|null $daily   The last daily value of the month ['value' => float, 'txt' => string], or null when none remain.
 * @return array{action: string, value: ?float, txt: string} action: untouched, recompute or delete.
 */
function insightweb_si_psi_repair_decide( string $fetched, string $cutoff, ?array $daily ): array {
	if ( $fetched >= $cutoff ) {
		return array( 'action' => 'untouched', 'value' => null, 'txt' => '' );
	}
	if ( null === $daily ) {
		return array( 'action' => 'delete', 'value' => null, 'txt' => '' );
	}
	return array( 'action' => 'recompute', 'value' => (float) $daily['value'], 'txt' => (string) ( $daily['txt'] ?? '' ) );
}

/**
 * A placeholder and its value for one column of a copy or a restore. Whole numbers and floats are written exactly: a float
 * goes in with 17 significant digits (enough to come back the same), and a null stays NULL.
 *
 * @param string $col Column name.
 * @param mixed  $v   The value.
 * @return array{0: string, 1: mixed} The placeholder (or NULL) and the argument for it (none for NULL).
 */
function insightweb_si_psi_sql_value( string $col, $v ): array {
	if ( null === $v ) {
		return array( 'NULL', null );
	}
	if ( in_array( $col, INSIGHTWEB_SI_PSI_INT_COLS, true ) ) {
		return array( '%d', (int) $v );
	}
	if ( in_array( $col, INSIGHTWEB_SI_PSI_FLOAT_COLS, true ) ) {
		return array( '%s', sprintf( '%.17g', (float) $v ) );
	}
	return array( '%s', (string) $v );
}

/**
 * A new run id: a UTC time and a random suffix, so each repair run has its own copies.
 */
function insightweb_si_psi_new_run_id(): string {
	return gmdate( 'YmdHis' ) . '-' . bin2hex( random_bytes( 3 ) );
}

/**
 * Write a copy of one monthly row before it is changed or deleted.
 *
 * @param object $row  The row as read from obs (every column of INSIGHTWEB_SI_PSI_OBS_COLS, plus id).
 * @param string $run  The run id.
 * @param string $kind 'recompute' or 'delete'.
 * @param string $when The time of the copy ('Y-m-d H:i:s', UTC).
 * @return bool True when the copy is written. False stops the run before this row.
 */
function insightweb_si_psi_backup_row( object $row, string $run, string $kind, string $when ): bool {
	global $wpdb;
	$cols = array( 'run_id', 'backed_at', 'change_kind', 'obs_id' );
	$vals = array( $run, $when, $kind, (int) $row->id );
	foreach ( INSIGHTWEB_SI_PSI_OBS_COLS as $c ) {
		$cols[] = $c;
		$vals[] = $row->$c ?? null;
	}
	$ph   = array();
	$args = array( insightweb_si_table( 'psi_backup' ) );
	foreach ( $cols as $i => $c ) {
		list( $p, $a ) = insightweb_si_psi_sql_value( $c, $vals[ $i ] );
		$ph[] = $p;
		if ( null !== $a ) {
			$args[] = $a;
		}
	}
	$sql = 'INSERT INTO %i (' . implode( ', ', $cols ) . ') VALUES (' . implode( ', ', $ph ) . ')';
	return (bool) $wpdb->query( $wpdb->prepare( $sql, $args ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- the placeholders are built above.
}

/**
 * Delete the copies older than INSIGHTWEB_SI_PSI_BACKUP_DAYS days.
 *
 * @param int $now Unix time now.
 * @return int Rows deleted.
 */
function insightweb_si_psi_backup_prune( int $now ): int {
	global $wpdb;
	$cut = gmdate( 'Y-m-d H:i:s', $now - INSIGHTWEB_SI_PSI_BACKUP_DAYS * 86400 );
	return (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE backed_at < %s', insightweb_si_table( 'psi_backup' ), $cut ) );
}

/**
 * Write one run's copies back into obs. A row still there is set to its copy; a row that was deleted is put back under its
 * own id, unless its key is now taken by another row (then it is counted as a conflict and left alone). Running it again
 * writes the same values again and changes nothing else.
 *
 * @param string $run The run id (the last run, from the option).
 * @return array{restored: int, inserted: int, conflicts: int} restored counts rows written (updated or inserted).
 */
function insightweb_si_psi_repair_undo( string $run ): array {
	global $wpdb;
	$out  = array( 'restored' => 0, 'inserted' => 0, 'conflicts' => 0 );
	$o    = insightweb_si_table( 'obs' );
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE run_id = %s ORDER BY id', insightweb_si_table( 'psi_backup' ), $run ) );
	foreach ( (array) $rows as $r ) {
		$exists = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE id = %d', $o, (int) $r->obs_id ) );
		$sets   = array();
		$args   = array( $o );
		$names  = array();
		$ph     = array();
		$vals   = array();
		foreach ( INSIGHTWEB_SI_PSI_OBS_COLS as $c ) {
			list( $p, $a ) = insightweb_si_psi_sql_value( $c, $r->$c ?? null );
			$sets[] = $c . ' = ' . $p;
			if ( null !== $a ) {
				$args[] = $a;
			}
		}
		if ( $exists ) {
			$args[] = (int) $r->obs_id;
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET ' . implode( ', ', $sets ) . ' WHERE id = %d', $args ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- the placeholders are built above.
			++$out['restored'];
			continue;
		}
		$taken = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE src = %s AND metric = %s AND period = %s AND d = %s AND kw_id = %d AND page_key = %s', $o, (string) $r->src, (string) $r->metric, (string) $r->period, (string) $r->d, (int) $r->kw_id, (string) $r->page_key ) );
		if ( $taken ) {
			++$out['conflicts'];
			continue;
		}
		$cols = array( 'id' );
		$iph  = array( '%d' );
		$iarg = array( $o, (int) $r->obs_id );
		foreach ( INSIGHTWEB_SI_PSI_OBS_COLS as $c ) {
			$cols[] = $c;
			list( $p, $a ) = insightweb_si_psi_sql_value( $c, $r->$c ?? null );
			$iph[]         = $p;
			if ( null !== $a ) {
				$iarg[] = $a;
			}
		}
		$wpdb->query( $wpdb->prepare( 'INSERT INTO %i (' . implode( ', ', $cols ) . ') VALUES (' . implode( ', ', $iph ) . ')', $iarg ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- the placeholders are built above.
		++$out['restored'];
		++$out['inserted'];
	}
	return $out;
}

/**
 * Why the CLI must not run now, or null when it may. An automatic run is in progress from its first step (its run id is
 * recorded in INSIGHTWEB_SI_PSI_REPAIR_CURRENT) until it is done (INSIGHTWEB_SI_PSI_REPAIR_DONE). While it runs, a CLI repair
 * or --undo would move the undo pointer off that run's copies, so both wait.
 *
 * @return string|null The message to show, or null.
 */
function insightweb_si_psi_repair_guard(): ?string {
	if ( get_option( INSIGHTWEB_SI_PSI_REPAIR_DONE ) || '' === (string) get_option( INSIGHTWEB_SI_PSI_REPAIR_CURRENT, '' ) ) {
		return null;
	}
	return __( 'An automatic PageSpeed repair run is in progress. Wait until it has finished (the run log shows psi-repair), then run this command again.', 'insightweb' );
}

/**
 * Move the undo pointer to a run that backed up at least one row. A run that changed nothing (a second run, once the rows
 * are repaired) leaves the pointer where it was, so --undo still restores the run that did the work.
 *
 * @param array $res The result of insightweb_si_psi_repair_run().
 */
function insightweb_si_psi_repair_remember( array $res ): void {
	$backed = 0;
	foreach ( (array) ( $res['counts'] ?? array() ) as $c ) {
		$backed += (int) ( $c['backed'] ?? 0 );
	}
	if ( $backed > 0 && '' !== (string) ( $res['run'] ?? '' ) ) {
		update_option( INSIGHTWEB_SI_PSI_REPAIR_RUN, (string) $res['run'], false );
	}
}

/**
 * Walk the monthly PageSpeed rows from a cursor, in batches, and repair or count them. Outside a dry run, each row's copy is
 * written before the row changes. A failed copy stops the run before that row (failed is true, and the cursor stays before it).
 *
 * @param bool   $dry    Count only: nothing is written and nothing is copied.
 * @param int    $after  Last row id already done (0 to start).
 * @param string $cutoff The cut-off, 'Y-m-d H:i:s'.
 * @param float  $until  Stop starting batches after this time (microtime), 0 for no limit.
 * @param string $run    The run id for the copies (a new one when empty and not a dry run).
 * @return array{counts: array<string, array{recomputed: int, deleted: int, untouched: int, backed: int}>, last_id: int, done: bool, failed: bool, run: string}
 */
function insightweb_si_psi_repair_run( bool $dry, int $after, string $cutoff, float $until = 0, string $run = '' ): array {
	global $wpdb;
	$o       = insightweb_si_table( 'obs' );
	$metrics = insightweb_si_psi_repair_metrics();
	$ph      = implode( ', ', array_fill( 0, count( $metrics ), '%s' ) );
	$counts  = array();
	$done    = false;
	$failed  = false;
	$last    = $after;
	$when    = gmdate( 'Y-m-d H:i:s' );
	if ( ! $dry && '' === $run ) {
		$run = insightweb_si_psi_new_run_id();
	}
	while ( true ) {
		if ( $until && microtime( true ) > $until ) {
			break;
		}
		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- one %s per metric.
		$batch = $wpdb->get_results( $wpdb->prepare( "SELECT id, kw_id, page, page_key, src, metric, period, d, clicks, impr, pos, value, txt, fetched FROM %i WHERE src = 'psi' AND period = 'month' AND id > %d AND metric IN ({$ph}) ORDER BY id LIMIT %d", array_merge( array( $o, $last ), $metrics, array( INSIGHTWEB_SI_PSI_REPAIR_BATCH ) ) ) );
		// phpcs:enable
		if ( ! $batch ) {
			$done = true;
			break;
		}
		foreach ( $batch as $row ) {
			$key = (string) $row->metric;
			if ( ! isset( $counts[ $key ] ) ) {
				$counts[ $key ] = array( 'recomputed' => 0, 'deleted' => 0, 'untouched' => 0, 'backed' => 0 );
			}
			$month = substr( (string) $row->d, 0, 7 ) . '-01';
			$next  = ( new DateTimeImmutable( $month ) )->modify( '+1 month' )->format( 'Y-m-d' );
			$daily = $wpdb->get_row( $wpdb->prepare( "SELECT value, txt FROM %i WHERE src = 'psi' AND period = 'day' AND metric = %s AND page_key = %s AND d >= %s AND d < %s AND value IS NOT NULL ORDER BY d DESC LIMIT 1", $o, $key, (string) $row->page_key, $month, $next ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- the table name is a placeholder.
			$plan  = insightweb_si_psi_repair_decide( (string) $row->fetched, $cutoff, $daily ? array( 'value' => $daily->value, 'txt' => $daily->txt ) : null );
			if ( 'untouched' === $plan['action'] ) {
				++$counts[ $key ]['untouched'];
				$last = (int) $row->id;
				continue;
			}
			if ( ! $dry ) {
				// The copy comes first: if it cannot be written, the row is not changed and the run stops here.
				if ( ! insightweb_si_psi_backup_row( $row, $run, $plan['action'], $when ) ) {
					$failed = true;
					break 2;
				}
				++$counts[ $key ]['backed'];
			}
			if ( 'delete' === $plan['action'] ) {
				++$counts[ $key ]['deleted'];
				if ( ! $dry ) {
					$wpdb->delete( $o, array( 'id' => (int) $row->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				}
			} else {
				++$counts[ $key ]['recomputed'];
				if ( ! $dry ) {
					// The new fetched time puts the row after the cut-off, so the next run leaves it alone.
					$wpdb->update( $o, array( 'value' => $plan['value'], 'txt' => $plan['txt'], 'fetched' => insightweb_si_now() ), array( 'id' => (int) $row->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				}
			}
			$last = (int) $row->id;
		}
	}
	return array( 'counts' => $counts, 'last_id' => $last, 'done' => $done && ! $failed, 'failed' => $failed, 'run' => $run );
}

/**
 * Make sure the cut-off is recorded and the repair is scheduled, once. Runs on every load, so it is cheap: two option reads.
 */
function insightweb_si_psi_repair_ensure(): void {
	if ( get_option( INSIGHTWEB_SI_PSI_REPAIR_DONE ) || ! insightweb_si_ready() ) {
		return;
	}
	if ( ! get_option( INSIGHTWEB_SI_PSI_REPAIR_CUTOFF ) ) {
		update_option( INSIGHTWEB_SI_PSI_REPAIR_CUTOFF, insightweb_si_now(), false ); // the first run of this routine
	}
	if ( ! wp_next_scheduled( INSIGHTWEB_SI_PSI_REPAIR_EVENT ) ) {
		wp_schedule_single_event( time() + 60, INSIGHTWEB_SI_PSI_REPAIR_EVENT );
	}
}

/**
 * One bounded step of the repair (the scheduled event). Adds its counts to the totals, logs them, and schedules the next
 * step until every row has been seen. A failed copy stops the step: nothing is changed without its copy, so the step
 * records the failure and tries again in fifteen minutes.
 */
function insightweb_si_psi_repair_step(): void {
	if ( get_option( INSIGHTWEB_SI_PSI_REPAIR_DONE ) ) {
		return;
	}
	$cutoff = (string) get_option( INSIGHTWEB_SI_PSI_REPAIR_CUTOFF, insightweb_si_now() );
	$after  = (int) get_option( INSIGHTWEB_SI_PSI_REPAIR_CURSOR, 0 );
	$run    = (string) get_option( INSIGHTWEB_SI_PSI_REPAIR_CURRENT, '' );
	if ( 0 === $after || '' === $run ) {
		$run = insightweb_si_psi_new_run_id(); // the first step of a run: its copies get their own id
		update_option( INSIGHTWEB_SI_PSI_REPAIR_CURRENT, $run, false );
	}
	$step = insightweb_si_psi_repair_run( false, $after, $cutoff, microtime( true ) + INSIGHTWEB_SI_PSI_REPAIR_BUDGET, $run );
	insightweb_si_psi_repair_remember( $step );
	update_option( INSIGHTWEB_SI_PSI_REPAIR_CURSOR, $step['last_id'], false );
	$totals = (array) get_option( 'insightweb_psi_repair_totals', array() );
	foreach ( $step['counts'] as $metric => $c ) {
		foreach ( $c as $k => $n ) {
			$totals[ $metric ][ $k ] = (int) ( $totals[ $metric ][ $k ] ?? 0 ) + $n;
		}
	}
	update_option( 'insightweb_psi_repair_totals', $totals, false );
	if ( $step['failed'] ) {
		insightweb_si_run_fail( 'psi-repair', 'The backup copy could not be written, so the repair stopped before that row (nothing was changed without its copy). It tries again in fifteen minutes.' );
		wp_schedule_single_event( time() + 900, INSIGHTWEB_SI_PSI_REPAIR_EVENT );
		return;
	}
	if ( $step['done'] ) {
		update_option( INSIGHTWEB_SI_PSI_REPAIR_DONE, insightweb_si_now(), false );
		insightweb_si_run_ok( 'psi-repair', array( 'counts' => $totals, 'cutoff' => $cutoff, 'run' => $run ) );
		return;
	}
	wp_schedule_single_event( time() + 60, INSIGHTWEB_SI_PSI_REPAIR_EVENT );
}

add_action( INSIGHTWEB_SI_PSI_REPAIR_EVENT, 'insightweb_si_psi_repair_step' );
add_action( 'init', 'insightweb_si_psi_repair_ensure' );
