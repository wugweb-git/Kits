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
 * Entry points: a one-time event (scheduled on the first load after the update), and wp insightweb psi-repair [--dry-run].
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
const INSIGHTWEB_SI_PSI_REPAIR_BATCH  = 500;
const INSIGHTWEB_SI_PSI_REPAIR_BUDGET = 20; // Seconds per cron step.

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
 * Walk the monthly PageSpeed rows from a cursor, in batches, and repair or count them.
 *
 * @param bool   $dry    Count only: nothing is written.
 * @param int    $after  Last row id already done (0 to start).
 * @param string $cutoff  The cut-off, 'Y-m-d H:i:s'.
 * @param float  $until  Stop starting batches after this time (microtime), 0 for no limit.
 * @return array{counts: array<string, array{recomputed: int, deleted: int, untouched: int}>, last_id: int, done: bool}
 */
function insightweb_si_psi_repair_run( bool $dry, int $after, string $cutoff, float $until = 0 ): array {
	global $wpdb;
	$o       = insightweb_si_table( 'obs' );
	$metrics = insightweb_si_psi_repair_metrics();
	$ph      = implode( ', ', array_fill( 0, count( $metrics ), '%s' ) );
	$counts  = array();
	$done    = false;
	$last    = $after;
	while ( true ) {
		if ( $until && microtime( true ) > $until ) {
			break;
		}
		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- one %s per metric.
		$batch = $wpdb->get_results( $wpdb->prepare( "SELECT id, page_key, metric, d, fetched FROM %i WHERE src = 'psi' AND period = 'month' AND id > %d AND metric IN ({$ph}) ORDER BY id LIMIT %d", array_merge( array( $o, $last ), $metrics, array( INSIGHTWEB_SI_PSI_REPAIR_BATCH ) ) ) );
		// phpcs:enable
		if ( ! $batch ) {
			$done = true;
			break;
		}
		foreach ( $batch as $row ) {
			$last = (int) $row->id;
			$key  = (string) $row->metric;
			if ( ! isset( $counts[ $key ] ) ) {
				$counts[ $key ] = array( 'recomputed' => 0, 'deleted' => 0, 'untouched' => 0 );
			}
			$month = substr( (string) $row->d, 0, 7 ) . '-01';
			$next  = ( new DateTimeImmutable( $month ) )->modify( '+1 month' )->format( 'Y-m-d' );
			$daily = $wpdb->get_row( $wpdb->prepare( "SELECT value, txt FROM %i WHERE src = 'psi' AND period = 'day' AND metric = %s AND page_key = %s AND d >= %s AND d < %s AND value IS NOT NULL ORDER BY d DESC LIMIT 1", $o, $key, (string) $row->page_key, $month, $next ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- the table name is a placeholder.
			$plan  = insightweb_si_psi_repair_decide( (string) $row->fetched, $cutoff, $daily ? array( 'value' => $daily->value, 'txt' => $daily->txt ) : null );
			if ( 'untouched' === $plan['action'] ) {
				++$counts[ $key ]['untouched'];
				continue;
			}
			if ( 'delete' === $plan['action'] ) {
				++$counts[ $key ]['deleted'];
				if ( ! $dry ) {
					$wpdb->delete( $o, array( 'id' => (int) $row->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				}
				continue;
			}
			++$counts[ $key ]['recomputed'];
			if ( ! $dry ) {
				// The new fetched time puts the row after the cut-off, so the next run leaves it alone.
				$wpdb->update( $o, array( 'value' => $plan['value'], 'txt' => $plan['txt'], 'fetched' => insightweb_si_now() ), array( 'id' => (int) $row->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			}
		}
	}
	return array( 'counts' => $counts, 'last_id' => $last, 'done' => $done );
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
 * step until every row has been seen.
 */
function insightweb_si_psi_repair_step(): void {
	if ( get_option( INSIGHTWEB_SI_PSI_REPAIR_DONE ) ) {
		return;
	}
	$cutoff = (string) get_option( INSIGHTWEB_SI_PSI_REPAIR_CUTOFF, insightweb_si_now() );
	$after  = (int) get_option( INSIGHTWEB_SI_PSI_REPAIR_CURSOR, 0 );
	$step   = insightweb_si_psi_repair_run( false, $after, $cutoff, microtime( true ) + INSIGHTWEB_SI_PSI_REPAIR_BUDGET );
	update_option( INSIGHTWEB_SI_PSI_REPAIR_CURSOR, $step['last_id'], false );
	$totals = (array) get_option( 'insightweb_psi_repair_totals', array() );
	foreach ( $step['counts'] as $metric => $c ) {
		foreach ( $c as $k => $n ) {
			$totals[ $metric ][ $k ] = (int) ( $totals[ $metric ][ $k ] ?? 0 ) + $n;
		}
	}
	update_option( 'insightweb_psi_repair_totals', $totals, false );
	if ( $step['done'] ) {
		update_option( INSIGHTWEB_SI_PSI_REPAIR_DONE, insightweb_si_now(), false );
		insightweb_si_run_ok( 'psi-repair', array( 'counts' => $totals, 'cutoff' => $cutoff ) );
		return;
	}
	wp_schedule_single_event( time() + 60, INSIGHTWEB_SI_PSI_REPAIR_EVENT );
}

add_action( INSIGHTWEB_SI_PSI_REPAIR_EVENT, 'insightweb_si_psi_repair_step' );
add_action( 'init', 'insightweb_si_psi_repair_ensure' );
