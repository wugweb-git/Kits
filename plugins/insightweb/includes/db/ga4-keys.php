<?php
/**
 * GA4 day rows keyed as the writer keys them now (owner observation 14, 11 Dec 2026). The writer
 * (ga4.php insightweb_si_landing_path) puts the site's trailing slash on every landing path and keys the row by md5 of the
 * page (plus "|" and the source when there is one). Rows written before that rule reached landing paths are stored without
 * the slash, so their page_key differs from the same page's key. This file brings the stored day rows in line, in batches,
 * in one transaction per batch, and is idempotent: a row already in the writer's form is never touched again.
 *
 * Only day rows are rekeyed. The 28-day rows (nf, campaigns) are replaced whole on every run, so they correct themselves.
 * Two stored rows that land on one page on one day are two landing addresses in GA4: their sessions add up, once.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Rekey one batch of GA4 day rows with an id above $after. Each row whose page or key is not in the writer's form is
 * moved to it; a row whose target already exists (the same metric, day and key) adds its sessions to that row and goes.
 * Runs in one transaction: a failed statement rolls the batch back and reports failed = 1.
 *
 * @param int $after Only rows with an id above this (the cursor).
 * @param int $limit Rows to read.
 * @return array{last:int, read:int, moved:int, merged:int, failed:int}
 */
function insightweb_si_ga4_rekey_batch( int $after, int $limit ): array {
	global $wpdb;
	$o   = insightweb_si_table( 'obs' );
	$out = array( 'last' => $after, 'read' => 0, 'moved' => 0, 'merged' => 0, 'failed' => 0 );
	$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, d, metric, txt, page, page_key, value FROM %i WHERE src = 'ga4' AND period = 'day' AND kw_id = 0 AND page <> '' AND id > %d ORDER BY id LIMIT %d", $o, $after, $limit ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$out['read'] = count( $rows );
	if ( ! $rows ) {
		return $out;
	}
	$slash = insightweb_si_slash_mode();
	$wpdb->query( 'START TRANSACTION' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$pending = array( 'moved' => 0, 'merged' => 0 );
	foreach ( $rows as $r ) {
		$out['last'] = (int) $r['id'];
		$page        = insightweb_si_path_slash( (string) $r['page'], $slash );
		$key         = md5( $page . ( '' !== (string) $r['txt'] ? '|' . $r['txt'] : '' ) );
		if ( $page === (string) $r['page'] && $key === (string) $r['page_key'] ) {
			continue;
		}
		$target = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE src = 'ga4' AND period = 'day' AND kw_id = 0 AND metric = %s AND d = %s AND page_key = %s AND id <> %d LIMIT 1", $o, (string) $r['metric'], (string) $r['d'], $key, (int) $r['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( $target > 0 ) {
			$ok = false !== $wpdb->query( $wpdb->prepare( 'UPDATE %i SET value = value + %f WHERE id = %d', $o, (float) $r['value'], $target ) ) // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				&& false !== $wpdb->delete( $o, array( 'id' => (int) $r['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			++$pending['merged'];
		} else {
			$ok = false !== $wpdb->update( $o, array( 'page' => $page, 'page_key' => $key ), array( 'id' => (int) $r['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			++$pending['moved'];
		}
		if ( ! $ok ) {
			$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$out['failed'] = 1;
			$out['last']   = $after;
			return $out;
		}
	}
	$wpdb->query( 'COMMIT' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$out['moved']  = $pending['moved'];
	$out['merged'] = $pending['merged'];
	return $out;
}

/**
 * Run up to $batches batches of the GA4 day-row rekey, resuming from the stored cursor. Once a batch finds no rows
 * left, the rekey is marked done and later calls do nothing. Called by the daily job (cron.php), so it never runs on a page
 * load. Filter-free: the writer's rule is the site's slash mode (insightweb_si_slash_mode()).
 *
 * @return array{done:bool, moved:int, merged:int}
 */
function insightweb_si_ga4_rekey_step( int $batches = 5, int $size = 500 ): array {
	$out = array( 'done' => false, 'moved' => 0, 'merged' => 0 );
	if ( get_option( 'insightweb_ga4_rekey_done' ) ) {
		$out['done'] = true;
		return $out;
	}
	$after = (int) get_option( 'insightweb_ga4_rekey_after', 0 );
	for ( $i = 0; $i < max( 1, $batches ); $i++ ) {
		$b = insightweb_si_ga4_rekey_batch( $after, max( 1, $size ) );
		if ( $b['failed'] ) {
			break;
		}
		$out['moved']  += $b['moved'];
		$out['merged'] += $b['merged'];
		if ( 0 === $b['read'] ) {
			update_option( 'insightweb_ga4_rekey_done', 1, false );
			$out['done'] = true;
			break;
		}
		$after = $b['last'];
		update_option( 'insightweb_ga4_rekey_after', $after, false );
	}
	return $out;
}
