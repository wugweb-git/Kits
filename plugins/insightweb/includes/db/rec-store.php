<?php
/**
 * Stored recommendations (Recommendations, owner's design of 3 Dec 2026): the issues (identity and current state), the
 * attempts and observations of each run (never overwritten; one accepted attempt per run), the append-only history
 * and the links (dependencies and bundles). Table names and columns: docs/insightweb/recommendations-spec.md at the repository root.
 *
 * This file is the thin layer: it reads and writes rows. The rules (states, moves, ids, material change, expiry,
 * loops, the check's result) are pure functions in includes/functions/recommendation-log.php.
 *
 * Reads never write: a screen calls insightweb_rec_list(), insightweb_rec_legacy_entries() or insightweb_rec_issue() and
 * gets rows back. Writes go through insightweb_rec_ensure(), which installs the tables and copies the earlier log once.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const INSIGHTWEB_REC_STORE_OPTION = 'insightweb_rec_store'; // Set by the migration (includes/core/migrate.php): the records hold the log.
const INSIGHTWEB_REC_FILL_OPTION  = 'insightweb_rec_history_fill'; // Set by the migration once every copied issue has its history (schema 7).

/** The five recommendation tables, as short names for insightweb_si_table(). */
const INSIGHTWEB_REC_TABLES = array( 'rec_issues', 'rec_attempts', 'rec_observations', 'rec_history', 'rec_links' );

/** Whether the records are installed and the earlier log has been copied. Two option reads and one SHOW TABLES a request. */
function insightweb_rec_ready(): bool {
	return insightweb_si_ready() && (bool) get_option( INSIGHTWEB_REC_STORE_OPTION ) && insightweb_rec_tables_ready();
}

/** Whether all five recommendation tables exist (schema 6 recorded its version without rec_history on MySQL). */
function insightweb_rec_tables_ready(): bool {
	return function_exists( 'insightweb_si_missing_tables' ) && array() === insightweb_si_missing_tables( INSIGHTWEB_REC_TABLES );
}

/**
 * For a write: install the tables and copy the earlier log when that has not happened yet. Returns whether the records
 * are ready. Never called from a screen's read path.
 */
function insightweb_rec_ensure(): bool {
	if ( insightweb_rec_ready() && get_option( INSIGHTWEB_REC_FILL_OPTION ) ) {
		return true;
	}
	if ( ! insightweb_si_ready() && function_exists( 'insightweb_si_install' ) ) {
		insightweb_si_install();
	}
	if ( ( ! get_option( INSIGHTWEB_REC_STORE_OPTION ) || ! get_option( INSIGHTWEB_REC_FILL_OPTION ) ) && function_exists( 'insightweb_migrate_rec_log' ) ) {
		insightweb_migrate_rec_log();
	}
	return insightweb_rec_ready();
}

/** The full name of one of the recommendation tables: issues, attempts, observations, history or links. */
function insightweb_rec_table( string $name ): string {
	return insightweb_si_table( 'rec_' . $name );
}

/** One issue, decoded (see insightweb_rec_decode_row()), or null. */
function insightweb_rec_issue( string $id ): ?array {
	global $wpdb;
	if ( 1 !== preg_match( '/^[a-f0-9]{12}$/', $id ) ) {
		return null;
	}
	$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %s', insightweb_rec_table( 'issues' ), $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	return $row ? insightweb_rec_decode_row( $row ) : null;
}

/** How many history rows an issue has. */
function insightweb_rec_history_count( string $id ): int {
	global $wpdb;
	return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE issue_id = %s', insightweb_rec_table( 'history' ), $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
}

/** Whether an issue is stored. */
function insightweb_rec_issue_exists( string $id ): bool {
	global $wpdb;
	return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM %i WHERE id = %s', insightweb_rec_table( 'issues' ), $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
}

/**
 * The issues with a place and a state (either may be empty), best first: by priority, then impact. Each row carries
 * stale (its last run is older than the window) and not_evaluated (the last run could not check it).
 *
 * @param string $place ranked, fix_first, investigate or '' for all.
 * @param string $state A lifecycle state or '' for all.
 * @return array[]
 */
function insightweb_rec_list( string $place = '', string $state = '' ): array {
	global $wpdb;
	$t    = insightweb_rec_table( 'issues' );
	if ( '' !== $place && '' !== $state ) {
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE place = %s AND state = %s ORDER BY (priority IS NULL), priority DESC, impact DESC, id', $t, $place, $state ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- $tail is a fixed clause.
	} elseif ( '' !== $place ) {
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE place = %s ORDER BY (priority IS NULL), priority DESC, impact DESC, id', $t, $place ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	} elseif ( '' !== $state ) {
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE state = %s ORDER BY (priority IS NULL), priority DESC, impact DESC, id', $t, $state ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	} else {
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY (priority IS NULL), priority DESC, impact DESC, id', $t ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
	$now = time();
	$out = array();
	foreach ( (array) $rows as $row ) {
		$r                  = insightweb_rec_decode_row( $row );
		$r['stale']         = insightweb_rec_is_stale( (int) $r['last_ran'], $now );
		$r['not_evaluated'] = (bool) (int) ( $r['not_evaluated'] ?? 0 );
		$out[]              = $r;
	}
	return $out;
}

/** Edges of one link kind as [issue_id, other_id] pairs. */
function insightweb_rec_edges( string $kind ): array {
	global $wpdb;
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT issue_id, other_id FROM %i WHERE kind = %s', insightweb_rec_table( 'links' ), $kind ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	return array_map( fn( $r ) => array( (string) $r['issue_id'], (string) $r['other_id'] ), (array) $rows );
}

/**
 * Append one row to the history. The table has no updates and no deletes: the caller only adds.
 *
 * @param array $h Keys: issue_id, kind, and any of at (unix), from_value, to_value, round_no, round_ref, run_id, result,
 *                 what_changed, reason, before, after, explain (arrays are stored as JSON; explain goes in the explanation
 *                 column, as EXPLAIN is a MySQL reserved word), note.
 * @return int The new row's id.
 */
function insightweb_rec_history_add( array $h ): int {
	global $wpdb;
	$now = time();
	$row = array(
		'issue_id'     => (string) $h['issue_id'],
		'kind'         => substr( (string) $h['kind'], 0, 16 ),
		'at'           => insightweb_rec_mysql( (int) ( $h['at'] ?? 0 ) ?: $now ),
		'from_value'   => substr( (string) ( $h['from_value'] ?? '' ), 0, 32 ),
		'to_value'     => substr( (string) ( $h['to_value'] ?? '' ), 0, 32 ),
		'round_no'     => (int) ( $h['round_no'] ?? 0 ),
		'round_ref'    => (int) ( $h['round_ref'] ?? 0 ),
		'run_id'       => substr( (string) ( $h['run_id'] ?? '' ), 0, 64 ),
		'result'       => substr( (string) ( $h['result'] ?? '' ), 0, 16 ),
		'what_changed' => mb_substr( (string) ( $h['what_changed'] ?? '' ), 0, 255 ),
		'reason'       => substr( (string) ( $h['reason'] ?? '' ), 0, 32 ),
		'note'         => (string) ( $h['note'] ?? '' ),
	);
	foreach ( array( 'before' => 'before_json', 'after' => 'after_json', 'explain' => 'explanation' ) as $key => $col ) {
		if ( isset( $h[ $key ] ) ) {
			$row[ $col ] = wp_json_encode( $h[ $key ] );
		}
	}
	$wpdb->insert( insightweb_rec_table( 'history' ), $row ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	return (int) $wpdb->insert_id;
}

/**
 * Store an issue the first time it is seen (its identity and place). Later calls refresh the identity only; the figures
 * change only when an attempt is accepted.
 *
 * @param array $item Engine item.
 * @return string The issue id, or '' when the item has none.
 */
function insightweb_rec_upsert_issue( array $item ): string {
	global $wpdb;
	$id = insightweb_rec_item_id( $item );
	if ( '' === $id ) {
		return '';
	}
	$cols = insightweb_rec_item_columns( $item );
	$now  = insightweb_rec_mysql( time() );
	if ( insightweb_rec_issue_exists( $id ) ) {
		$wpdb->update( insightweb_rec_table( 'issues' ), $cols['identity'] + array( 'updated' => $now ), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $id;
	}
	$start = array(
		'state'    => 'open',
		'decision' => 'none',
		'state_at' => $now,
	);
	$carry = insightweb_rec_carry_start( $item );
	if ( null !== $carry ) {
		$start = array(
			'state'       => $carry['state'],
			'decision'    => $carry['decision'],
			'reason'      => $carry['reason'],
			'hold_reason' => $carry['hold_reason'],
			'review_date' => $carry['review_date'],
			'state_at'    => '' === $carry['state_at'] ? $now : $carry['state_at'],
			'impact'      => $carry['impact'],
			'payload'     => $carry['payload'],
		);
	}
	$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		insightweb_rec_table( 'issues' ),
		array(
			'id'       => $id,
			'place'    => $cols['current']['place'],
			'created'  => $now,
			'updated'  => $now,
		) + $start + $cols['identity']
	);
	if ( null !== $carry ) {
		insightweb_rec_history_add(
			array(
				'issue_id'   => $id,
				'kind'       => 'carried',
				'at'         => time(),
				'from_value' => $carry['old_key'],
				'to_value'   => $carry['state'],
				'reason'     => $carry['reason'],
				'note'       => sprintf(
					'Carried from %1$s (id %2$s) on %3$s: state %4$s, decision %5$s. The old item is kept as it was.',
					$carry['old_key'],
					$carry['old_id'],
					gmdate( 'Y-m-d H:i:s' ),
					$carry['state'],
					$carry['decision']
				),
			)
		);
	}
	return $id;
}

/**
 * The owner's state a new intended item starts with, carried from the unknown item of the same section (bug 12 follow-up).
 * Only for a not-indexed item whose target is intended:<section>, with an unknown:<section> row that holds an owner state or
 * decision (insightweb_rec_carry_from_unknown(), pure). Called once, when the item is created; the old row is only read.
 *
 * @param array $item Engine item.
 * @return array|null The carried start (state, decision, reason, hold_reason, review_date, state_at, impact, payload, old_key, old_id), or null.
 */
function insightweb_rec_carry_start( array $item ): ?array {
	global $wpdb;
	$new = (string) ( $item['target'] ?? '' );
	if ( 'not-indexed' !== (string) ( $item['type'] ?? '' ) || 0 !== strpos( $new, 'intended:' ) ) {
		return null;
	}
	$old_key = 'unknown:' . substr( $new, strlen( 'intended:' ) );
	$old     = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE type = 'not-indexed' AND target = %s ORDER BY created LIMIT 1", insightweb_rec_table( 'issues' ), $old_key ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	if ( ! is_array( $old ) ) {
		return null;
	}
	$carry = insightweb_rec_carry_from_unknown( $new, $old_key, $old );
	if ( null === $carry ) {
		return null;
	}
	// The figures the owner decided on come with the state, so the first run does not read them as a material change
	// (a new source appears when the carried item has no figures): the material-reopen rule (bug 14) then compares with
	// what was decided, as it does for any item.
	$carry['impact']  = $old['impact'] ?? null;
	$carry['payload'] = $old['payload'] ?? null;
	$carry['old_key'] = $old_key;
	$carry['old_id']  = (string) $old['id'];
	return $carry;
}

/**
 * Store one run's attempt: the attempt row, one observation per issue, the issues it names. A complete attempt is
 * accepted (it becomes the run's accepted attempt, and its figures become the issues' current figures); a failed one is
 * kept but not accepted, and its missing issues are flagged not evaluated. A partial attempt (Search Console working,
 * some other source not) is accepted like a complete one, but judged per rule: an open issue it does not find becomes
 * "no longer applies" when its rule was judged and the run did not find it at all (neither kept nor cut by the quota);
 * when its rule was not judged it is flagged (history kept). The rule map and cut counts are kept per attempt in the
 * option insightweb_rec_attempt_rules; the cut ids are used for this attempt only and not kept.
 *
 * @param string  $run_id       Run id (rule set version and window end).
 * @param array[] $items        Engine items.
 * @param string  $status       complete, partial or failed.
 * @param int     $rule_version Rule set version.
 * @param int     $time         When it ran (unix); 0 for now.
 * @param array   $rule_eval    Rule id => judged (insightweb_rec_rule_eval()); empty: every rule judged when complete.
 * @param array   $cut          Rule id => how many items the per-rule quota left out (shown on the screen).
 * @param array   $extra        Kept for the screen with the map: why (source => state) and per_rule (the quota).
 * @param array   $cut_ids      Rule id => ids of the issues the run found but the quota left out (insightweb_rec_daily_list()):
 *                              they are kept as they are, neither expired nor flagged.
 * @return string The attempt id, or '' when the records are not available.
 */
function insightweb_rec_store_attempt( string $run_id, array $items, string $status, int $rule_version, int $time = 0, array $rule_eval = array(), array $cut = array(), array $extra = array(), array $cut_ids = array() ): string {
	global $wpdb;
	if ( '' === $run_id || ! insightweb_rec_ensure() ) {
		return '';
	}
	$time    = $time > 0 ? $time : time();
	$status  = in_array( $status, array( 'complete', 'partial' ), true ) ? $status : 'failed';
	$ta      = insightweb_rec_table( 'attempts' );
	$seq     = 0;
	do {
		$aid   = insightweb_rec_attempt_id( $run_id, $time, $seq++ );
		$taken = (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM %i WHERE attempt_id = %s', $ta, $aid ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	} while ( $taken );
	$present = array();
	foreach ( $items as $item ) {
		if ( ! is_array( $item ) ) {
			continue;
		}
		$id = insightweb_rec_upsert_issue( $item );
		if ( '' === $id || isset( $present[ $id ] ) ) {
			continue;
		}
		$present[ $id ] = $item;
		$cur            = insightweb_rec_item_columns( $item )['current'];
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			insightweb_rec_table( 'observations' ),
			array(
				'attempt_id'   => $aid,
				'issue_id'     => $id,
				'run_id'       => substr( $run_id, 0, 64 ),
				'place'        => $cur['place'],
				'impact'       => $cur['impact'],
				'impact_kind'  => $cur['impact_kind'],
				'confidence'   => $cur['confidence'],
				'priority'     => $cur['priority'],
				'rule_version' => $rule_version,
				'ran_at'       => insightweb_rec_mysql( $time ),
				'item'         => wp_json_encode( $item ),
				'oi'           => wp_json_encode( insightweb_rec_oi_of( $item ) ),
			)
		);
	}
	$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$ta,
		array(
			'attempt_id'   => $aid,
			'run_id'       => substr( $run_id, 0, 64 ),
			'rule_version' => $rule_version,
			'status'       => $status,
			'accepted'     => 0,
			'ran_at'       => insightweb_rec_mysql( $time ),
			'items'        => count( $present ),
		)
	);
	if ( array() !== $rule_eval || array() !== $cut ) {
		$log = get_option( INSIGHTWEB_REC_ATTEMPT_RULES_OPTION, array() );
		update_option( INSIGHTWEB_REC_ATTEMPT_RULES_OPTION, insightweb_rec_attempt_rules_add( is_array( $log ) ? $log : array(), $aid, $rule_eval, $cut, INSIGHTWEB_REC_ATTEMPT_RULES_KEEP, $extra ), false );
	}
	if ( 'failed' !== $status ) {
		insightweb_rec_accept( $aid, $run_id, $time, $present, $rule_eval, $cut_ids, 'complete' === $status );
	} else {
		// A failed run cannot say an issue is gone: the open and deferred ones it did not find are flagged, not expired.
		$ti  = insightweb_rec_table( 'issues' );
		$ids = (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE state IN ('open', 'deferred')", $ti ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		foreach ( $ids as $id ) {
			if ( ! isset( $present[ (string) $id ] ) ) {
				$wpdb->update( $ti, array( 'not_evaluated' => 1 ), array( 'id' => (string) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			}
		}
	}
	return $aid;
}

/**
 * Accept a complete or partial attempt: it is the run's accepted attempt; the issues it finds take its figures and stop
 * being flagged; the open issues it did not find at all (not kept, not cut by the quota) expire when their rule was
 * judged, and are flagged otherwise; and the decided issues that changed materially, or that fire again after their check, are reopened (each
 * change in history).
 *
 * @param string $aid        Attempt id.
 * @param string $run_id     Run id.
 * @param int    $time       When the attempt ran.
 * @param array  $present    Issue id => engine item, for the issues it found.
 * @param array  $rule_eval  Rule id => judged; a rule not named is judged only when $all_judged.
 * @param array  $cut_ids    Rule id => ids the run found but the per-rule quota left out (kept as they are).
 * @param bool   $all_judged Whether a rule the map does not name counts as judged (a complete attempt).
 */
function insightweb_rec_accept( string $aid, string $run_id, int $time, array $present, array $rule_eval = array(), array $cut_ids = array(), bool $all_judged = true ): void {
	global $wpdb;
	$ta  = insightweb_rec_table( 'attempts' );
	$ti  = insightweb_rec_table( 'issues' );
	$now = insightweb_rec_mysql( $time );
	$wpdb->update( $ta, array( 'accepted' => 0 ), array( 'run_id' => substr( $run_id, 0, 64 ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$wpdb->update( $ta, array( 'accepted' => 1 ), array( 'attempt_id' => $aid ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	foreach ( $present as $id => $item ) {
		$row = insightweb_rec_issue( (string) $id );
		if ( ! $row ) {
			continue;
		}
		$cols    = insightweb_rec_item_columns( $item );
		$cur     = $cols['current'];
		$members = $cur['members'];
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$ti,
			array(
				'place'        => $cur['place'],
				'rule_decision' => substr( (string) ( $item['decision'] ?? '' ), 0, 16 ), // the rules' decision; the owner's is `decision`, which runs never write
				'impact'       => $cur['impact'],
				'impact_kind'  => $cur['impact_kind'],
				'confidence'   => $cur['confidence'],
				'ease'         => $cur['ease'],
				'priority'     => $cur['priority'],
				'rule_id'      => $cur['rule_id'],
				'rule_version' => $cur['rule_version'],
				'group_key'    => $cur['group_key'],
				'members'      => wp_json_encode( $members ),
				'figures'      => wp_json_encode( $cur['figures'] ),
				'payload'      => wp_json_encode( $cur['payload'] ),
				'last_run'     => substr( $run_id, 0, 64 ),
				'last_ran'     => $now,
				'not_evaluated' => 0,
				'updated'      => $now,
			),
			array( 'id' => (string) $id )
		);
		$old_src = is_array( $row['payload'] ?? null ) ? $row['payload'] : array( 'members' => $row['members'] ?? array() );
		$change  = insightweb_rec_membership_change( insightweb_rec_member_meta( $old_src ), insightweb_rec_member_meta( $item ) );
		if ( null !== $change ) {
			insightweb_rec_history_add(
				array(
					'issue_id' => (string) $id,
					'kind'     => 'membership',
					'at'       => $time,
					'run_id'   => $run_id,
					'note'     => wp_json_encode( $change ),
				)
			);
		}
		$fresh = array(
			'impact'  => $cur['impact'],
			'payload' => $cur['payload'],
		);
		$why   = insightweb_rec_material_change( insightweb_rec_snapshot( $row ), insightweb_rec_snapshot( $fresh ), insightweb_rec_trigger_thresholds( (string) $row['type'] ) );
		$state   = (string) $row['state'];
		$checked = insightweb_rec_unix( isset( $row['checked_at'] ) ? (string) $row['checked_at'] : null );
		// The owner's decision is written here only where a material change reopens a rejected issue: its decision resets to none.
		// A run moves the state otherwise, and keeps the owner's hold, reason and review date.
		if ( insightweb_rec_material_reopens( $state, $why ) ) {
			// A material change brings a held or rejected issue back to open (spec: "Material change"). A held issue keeps the
			// owner's hold, in history and on the row; a rejected one is reset to no decision, so the owner decides again.
			$held = 'deferred' === $state;
			insightweb_rec_set_state(
				(string) $id,
				'open',
				array(
					'reason'         => 'material',
					'note'           => implode( ', ', $why ),
					'what'           => implode( ', ', $why ),
					'before'         => insightweb_rec_snapshot( $row ),
					'after'          => insightweb_rec_snapshot( $fresh ),
					'at'             => $time,
					'keep_owner'     => $held,
					'reset_decision' => ! $held,
				)
			);
		} elseif ( 'open' === $state && 'monitor' === $row['decision'] && $why ) {
			insightweb_rec_history_add( array( 'issue_id' => (string) $id, 'kind' => 'flag', 'at' => $time, 'run_id' => $run_id, 'reason' => 'material', 'note' => 'monitored issue changed: ' . implode( ', ', $why ) ) );
		} elseif ( 'no-longer-applies' === $state || ( 'checked' === $state && $checked > 0 && $time > $checked ) ) {
			// It fires again after it was checked, or after it stopped applying: a new round starts with the next decision.
			insightweb_rec_set_state( (string) $id, 'open', array( 'reason' => 'fires-again', 'at' => $time, 'keep_owner' => true ) );
		}
	}
	// Expiry, per rule and by id: an issue the quota cut was found, so it stays as it is. An open issue the attempt did
	// not find at all no longer applies when its rule was judged (kept, with the change in history); otherwise it stays
	// and is flagged "not evaluated". The flag of an issue whose rule was judged no longer holds, so it is cleared.
	$cut_set = array();
	foreach ( $cut_ids as $ids ) {
		foreach ( (array) $ids as $cid ) {
			$cut_set[ (string) $cid ] = true;
		}
	}
	$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, state, type, rule_id, not_evaluated FROM %i WHERE state IN ('open', 'deferred') OR not_evaluated = 1", $ti ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	foreach ( $rows as $r ) {
		$id = (string) $r['id'];
		if ( isset( $present[ $id ] ) ) {
			continue; // updated above, flag cleared
		}
		$rule   = '' !== (string) $r['rule_id'] ? (string) $r['rule_id'] : (string) $r['type'];
		$judged = array_key_exists( $rule, $rule_eval ) ? (bool) $rule_eval[ $rule ] : $all_judged;
		$fate   = insightweb_rec_rule_expiry( false, $judged, isset( $cut_set[ $id ] ) );
		if ( 'keep' === $fate ) {
			continue; // found, but left out of the list by the quota
		}
		if ( 'not-evaluated' === $fate ) {
			if ( in_array( (string) $r['state'], array( 'open', 'deferred' ), true ) && 1 !== (int) $r['not_evaluated'] ) {
				$wpdb->update( $ti, array( 'not_evaluated' => 1 ), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			}
			continue;
		}
		if ( 1 === (int) $r['not_evaluated'] ) {
			$wpdb->update( $ti, array( 'not_evaluated' => 0 ), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		if ( 'open' === (string) $r['state'] ) {
			insightweb_rec_set_state( $id, 'no-longer-applies', array( 'reason' => 'rule-no-longer-fires', 'at' => $time ) );
		}
	}
}

/**
 * Move an issue to another lifecycle state (a move the rules allow). Done starts a round with the figures now and the
 * owner's line on what was changed; rejected keeps the reason and drops the dependencies that name it as their
 * prerequisite; putting back (open) keeps the entry.
 *
 * @param string $id   Issue id.
 * @param string $to   Lifecycle state.
 * @param array  $opts reason (a key of insightweb_rec_reasons() for rejected), what (what was changed, for done),
 *                     note, at (unix time of the change; default now).
 */
function insightweb_rec_set_state( string $id, string $to, array $opts = array() ): bool {
	global $wpdb;
	$row = insightweb_rec_issue( $id );
	if ( ! $row || ! insightweb_rec_can_move( (string) $row['state'], $to ) ) {
		return false;
	}
	$from = (string) $row['state'];
	$at   = (int) ( $opts['at'] ?? 0 ) ?: time();
	$now  = insightweb_rec_mysql( $at );
	$set  = array(
		'state'    => $to,
		'state_at' => $now,
		'updated'  => $now,
	);
	$reason = (string) ( $opts['reason'] ?? '' );
	$th     = insightweb_rec_table( 'history' );
	if ( 'rejected' === $to ) {
		$reasons       = insightweb_rec_reasons();
		$reason        = isset( $reasons[ $reason ] ) ? $reason : '';
		$set['reason'] = $reason;
		// A rejected prerequisite is dropped from every dependency; each dependant gets a history line.
		$dependants = (array) $wpdb->get_col( $wpdb->prepare( "SELECT issue_id FROM %i WHERE kind = 'depends' AND other_id = %s", insightweb_rec_table( 'links' ), $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( $dependants ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE kind = 'depends' AND other_id = %s", insightweb_rec_table( 'links' ), $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			foreach ( $dependants as $d ) {
				insightweb_rec_history_add(
					array(
						'issue_id'   => (string) $d,
						'kind'       => 'link',
						'from_value' => $id,
						'note'       => 'dropped: prerequisite rejected',
					)
				);
			}
		}
	}
	if ( 'open' === $to ) {
		$set['reason'] = '';
		// The owner's decision, hold and review date are the owner's: a run passes keep_owner and changes the state only.
		if ( empty( $opts['keep_owner'] ) ) {
			$set['hold_reason'] = '';
			$set['review_date'] = '';
			if ( ( 'deferred' === $from || ! empty( $opts['reset_decision'] ) ) && empty( $opts['keep_decision'] ) ) {
				$set['decision'] = 'none';
			}
		}
	}
	if ( 'done' === $to ) {
		$rounds = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE issue_id = %s AND kind = 'round'", $th, $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		insightweb_rec_history_add(
			array(
				'issue_id'     => $id,
				'kind'         => 'round',
				'at'           => $at,
				'round_no'     => $rounds + 1,
				'before'       => insightweb_rec_figures( (string) $row['type'], (string) $row['target'] ),
				'what_changed' => (string) ( $opts['what'] ?? '' ),
			)
		);
		if ( function_exists( 'insightweb_change_rec_done' ) ) {
			insightweb_change_rec_done( $row, $at ); // a dated note for the Overview chart (change-log.php)
		}
	}
	if ( 'checked' === $to ) {
		$set['checked_at'] = $now;
	}
	$wpdb->update( insightweb_rec_table( 'issues' ), $set, array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	// A material reopen says what changed and carries the figures before and after (bug 14); other state lines leave them empty.
	insightweb_rec_history_add(
		array(
			'issue_id'     => $id,
			'kind'         => 'state',
			'at'           => $at,
			'from_value'   => $from,
			'to_value'     => $to,
			'reason'       => $reason,
			'note'         => (string) ( $opts['note'] ?? '' ),
			'what_changed' => (string) ( $opts['what'] ?? '' ),
			'before'       => $opts['before'] ?? null,
			'after'        => $opts['after'] ?? null,
		)
	);
	return true;
}

/**
 * Bring back the held (deferred) issues whose review date has come: each goes to open, with the change in history, for
 * the owner to decide again. Runs with the daily job.
 *
 * @param int $now Unix time.
 * @return int Issues reopened.
 */
function insightweb_rec_run_reviews( int $now = 0 ): int {
	global $wpdb;
	if ( ! insightweb_rec_ready() ) {
		return 0;
	}
	$now   = $now > 0 ? $now : time();
	$today = gmdate( 'Y-m-d', $now );
	$ids   = (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE state = 'deferred' AND review_date <> ''", insightweb_rec_table( 'issues' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$n     = 0;
	foreach ( $ids as $id ) {
		$row = insightweb_rec_issue( (string) $id );
		if ( $row && insightweb_rec_review_due( (string) $row['review_date'], $today ) && insightweb_rec_set_state( (string) $id, 'open', array( 'reason' => 'review-date', 'at' => $now, 'keep_owner' => true ) ) ) {
			++$n;
		}
	}
	return $n;
}

/**
 * How many decided issues a material change reopened at or after a time (bug 14): the state lines the store writes with
 * reason material. The daily job adds this to its reopened count, so the summary shows every reopen of the run.
 *
 * @param int $since Unix time; the lines at or after it count.
 */
function insightweb_rec_count_material_reopens( int $since ): int {
	global $wpdb;
	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE kind = 'state' AND reason = 'material' AND at >= %s", insightweb_rec_table( 'history' ), insightweb_rec_mysql( $since ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
}

/** Put an issue back to open: the entry stays, the change is in its history. False when it was open already. */
function insightweb_rec_put_back( string $id ): bool {
	$row = insightweb_rec_issue( $id );
	if ( ! $row || 'open' === $row['state'] ) {
		return false;
	}
	return insightweb_rec_set_state( $id, 'open', array( 'reason' => 'put-back' ) );
}

/**
 * Set the decision on an open or deferred issue. Hold defers it (a reason is required; the review date defaults to one
 * window); monitor sets a review date (default one window); any other decision on a deferred issue reopens it. The
 * figures at the decision and the explanation record are kept in history.
 *
 * @param string $id       Issue id.
 * @param string $decision none, act, investigate, monitor or hold.
 * @param array  $opts     hold_reason (hold), review (Y-m-d, monitor or hold), at (unix time; default now).
 */
function insightweb_rec_set_decision( string $id, string $decision, array $opts = array() ): bool {
	global $wpdb;
	$row = insightweb_rec_issue( $id );
	if ( ! $row || ! insightweb_rec_can_decide( (string) $row['state'], $decision ) ) {
		return false;
	}
	$from   = (string) $row['state'];
	$target = insightweb_rec_decision_moves_to( $from, $decision );
	if ( $target !== $from && ! insightweb_rec_can_move( $from, $target ) ) {
		return false;
	}
	$at   = (int) ( $opts['at'] ?? 0 ) ?: time();
	$hold = 'hold' === $decision ? mb_substr( trim( (string) ( $opts['hold_reason'] ?? '' ) ), 0, 255 ) : '';
	if ( 'hold' === $decision && '' === $hold ) {
		return false;
	}
	$review = (string) ( $opts['review'] ?? '' );
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $review ) ) {
		$review = insightweb_rec_default_review( $decision, $at );
	}
	$set = array(
		'decision'    => $decision,
		'hold_reason' => $hold,
		'review_date' => in_array( $decision, array( 'monitor', 'hold' ), true ) ? $review : '',
		'decided'     => wp_json_encode( insightweb_rec_snapshot( $row ) ),
		'updated'     => insightweb_rec_mysql( $at ),
	);
	if ( $target !== $from ) {
		// The state first: reopening a deferred issue must keep the decision that is being set.
		insightweb_rec_set_state( $id, $target, array( 'at' => $at, 'reason' => 'hold' === $decision ? 'hold' : 'decision', 'keep_decision' => true ) );
	}
	$wpdb->update( insightweb_rec_table( 'issues' ), $set, array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	insightweb_rec_history_add(
		array(
			'issue_id'   => $id,
			'kind'       => 'decision',
			'at'         => $at,
			'from_value' => (string) $row['decision'],
			'to_value'   => $decision,
			'note'       => $hold,
			'explain'    => insightweb_rec_explanation( (array) $row['payload'] ),
		)
	);
	return true;
}

/**
 * Link an issue to a prerequisite (depends) or to a bundle. A dependency that would close a loop is refused and the
 * pair is flagged in history for the owner.
 *
 * @param string $kind     depends or bundle.
 * @param string $issue_id Issue (the dependant, or a member).
 * @param string $other_id Prerequisite issue id (depends) or bundle id (bundle).
 * @return string ok, exists, loop or missing.
 */
function insightweb_rec_link_add( string $kind, string $issue_id, string $other_id ): string {
	global $wpdb;
	if ( ! insightweb_rec_ensure() || ! in_array( $kind, array( 'depends', 'bundle' ), true ) || ! insightweb_rec_issue( $issue_id ) ) {
		return 'missing';
	}
	if ( 'depends' === $kind ) {
		if ( ! insightweb_rec_issue( $other_id ) ) {
			return 'missing';
		}
		if ( insightweb_rec_would_loop( insightweb_rec_edges( 'depends' ), $issue_id, $other_id ) ) {
			insightweb_rec_history_add(
				array(
					'issue_id' => $issue_id,
					'kind'     => 'flag',
					'reason'   => 'loop',
					'note'     => 'refused: would close a loop with ' . $other_id,
				)
			);
			return 'loop';
		}
	}
	$links_t = insightweb_rec_table( 'links' );
	$now_s   = insightweb_rec_mysql( time() );
	if ( insightweb_si_db_is_sqlite() ) {
		// SQLite: only when the pair is not there (A28).
		$n = $wpdb->query( $wpdb->prepare( 'INSERT INTO %i (kind, issue_id, other_id, created) SELECT %s, %s, %s, %s FROM (SELECT 1 AS one) d WHERE NOT EXISTS (SELECT 1 FROM %i k WHERE k.kind = %s AND k.issue_id = %s AND k.other_id = %s)', $links_t, $kind, $issue_id, $other_id, $now_s, $links_t, $kind, $issue_id, $other_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	} else {
		$n = $wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i (kind, issue_id, other_id, created) VALUES (%s, %s, %s, %s)', $links_t, $kind, $issue_id, $other_id, $now_s ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
	if ( false === $n ) {
		return 'failed'; // the query itself failed: not "already there" (review nit)
	}
	if ( ! $n ) {
		return 'exists';
	}
	insightweb_rec_history_add(
		array(
			'issue_id' => $issue_id,
			'kind'     => 'link',
			'to_value' => $other_id,
			'note'     => 'added ' . $kind,
		)
	);
	return 'ok';
}

/** Remove one link. Returns whether a link was removed. */
function insightweb_rec_link_remove( string $kind, string $issue_id, string $other_id ): bool {
	global $wpdb;
	$n = $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE kind = %s AND issue_id = %s AND other_id = %s', insightweb_rec_table( 'links' ), $kind, $issue_id, $other_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	if ( ! $n ) {
		return false;
	}
	insightweb_rec_history_add(
		array(
			'issue_id'   => $issue_id,
			'kind'       => 'link',
			'from_value' => $other_id,
			'note'       => 'removed ' . $kind,
		)
	);
	return true;
}

/**
 * Bundle some issues: each keeps its own id, evidence, decision and check. Needs two or more stored issues.
 *
 * @param string[] $member_ids Issue ids.
 * @return string The bundle id, or '' when it cannot be made.
 */
function insightweb_rec_bundle_add( array $member_ids ): string {
	$ids = array_values( array_unique( array_filter( array_map( 'strval', $member_ids ) ) ) );
	if ( count( $ids ) < 2 ) {
		return '';
	}
	$bundle = insightweb_rec_bundle_id( $ids );
	foreach ( $ids as $id ) {
		if ( ! in_array( insightweb_rec_link_add( 'bundle', $id, $bundle ), array( 'ok', 'exists' ), true ) ) {
			return '';
		}
	}
	return $bundle;
}

/** A bundle's members and whether it is done (every member done). */
function insightweb_rec_bundle_status( string $bundle_id ): array {
	global $wpdb;
	$members = array_map( 'strval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT issue_id FROM %i WHERE kind = 'bundle' AND other_id = %s", insightweb_rec_table( 'links' ), $bundle_id ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$states  = array();
	foreach ( $members as $m ) {
		$row            = insightweb_rec_issue( $m );
		$states[ $m ] = $row ? (string) $row['state'] : 'open';
	}
	return array(
		'members' => $members,
		'done'    => insightweb_rec_bundle_done( $states ),
	);
}

/**
 * The check after the wait: every round whose wait (20 days) is over is checked once, against the windows and the rest of the site. The result is written as a
 * check row; "worse" reopens the issue, helped and same leave it checked.
 *
 * @param int $now  Unix time.
 * @param int $days Days to wait after the round.
 * @return int Rounds checked.
 */
function insightweb_rec_run_checks( int $now, int $days ): int {
	global $wpdb;
	$th     = insightweb_rec_table( 'history' );
	$rounds = $wpdb->get_results( $wpdb->prepare( "SELECT r.id, r.issue_id, r.at, r.before_json, i.type, i.target FROM %i r JOIN %i i ON i.id = r.issue_id WHERE r.kind = 'round' AND i.state = 'done' AND NOT EXISTS (SELECT 1 FROM %i c WHERE c.kind = 'check' AND c.round_ref = r.id)", $th, insightweb_rec_table( 'issues' ), $th ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$done   = 0;
	foreach ( (array) $rounds as $r ) {
		$at = insightweb_rec_unix( (string) $r['at'] );
		if ( $now < $at + $days * DAY_IN_SECONDS ) { // $days is the wait: lag + window + lag, so the after-window is final
			continue;
		}
		$wins = insightweb_rec_check_windows( $at, insightweb_rec_check_days(), insightweb_rec_check_lag() );
		$in   = insightweb_rec_check_inputs( (string) $r['type'], (string) $r['target'], $wins, $at );
		$res  = insightweb_rec_check_eval( (string) $r['type'], $in['target'], $in['control'], $in['opts'] );
		insightweb_rec_history_add(
			array(
				'issue_id'  => (string) $r['issue_id'],
				'kind'      => 'check',
				'at'        => $now,
				'round_ref' => (int) $r['id'],
				'result'    => $res['result'],
				'note'      => $res['reason'],
				'after'     => array(
					'windows' => $wins,
					'target'  => $in['target'],
					'control' => $in['control'],
					'effect'  => $res['effect'],
					'z'       => $res['z'],
					'has_control' => $res['control'],
				),
			)
		);
		insightweb_rec_set_state( (string) $r['issue_id'], insightweb_rec_after_check( $res['result'] ), array( 'at' => $now, 'reason' => 'result-' . $res['result'], 'keep_owner' => true ) );
		++$done;
	}
	return $done;
}

/** The last round of an issue and the check of it (or null), as the earlier log reads them. */
function insightweb_rec_last_cycle( string $id ): array {
	global $wpdb;
	$th    = insightweb_rec_table( 'history' );
	$round = $wpdb->get_row( $wpdb->prepare( "SELECT id, at, before_json FROM %i WHERE issue_id = %s AND kind = 'round' ORDER BY id DESC LIMIT 1", $th, $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	if ( ! $round ) {
		return array( null, null );
	}
	$before          = json_decode( (string) $round['before_json'], true );
	$round           = array(
		'at'     => insightweb_rec_unix( (string) $round['at'] ),
		'before' => is_array( $before ) ? $before : array(),
	);
	$check = $wpdb->get_row( $wpdb->prepare( "SELECT at, after_json, result, note FROM %i WHERE issue_id = %s AND kind = 'check' ORDER BY id DESC LIMIT 1", $th, $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	if ( ! $check ) {
		return array( $round, null );
	}
	$after = json_decode( (string) $check['after_json'], true );
	return array(
		$round,
		array(
			'at'     => insightweb_rec_unix( (string) $check['at'] ),
			'after'  => is_array( $after ) ? $after : array(),
			'note'   => (string) ( $check['note'] ?? '' ),
			'result' => (string) $check['result'],
		),
	);
}

/** The earlier log's shape, built from the records: done, checked, rejected and deferred issues. Reads only. */
function insightweb_rec_legacy_entries(): array {
	global $wpdb;
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE state IN ('done', 'checked', 'rejected', 'deferred')", insightweb_rec_table( 'issues' ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$out  = array();
	foreach ( (array) $rows as $row ) {
		$issue = insightweb_rec_decode_row( $row );
		list( $round, $check ) = insightweb_rec_last_cycle( (string) $row['id'] );
		$entry = insightweb_rec_to_legacy( $issue, $round, $check );
		if ( null !== $entry ) {
			$out[ (string) $row['id'] ] = $entry;
		}
	}
	return $out;
}

/**
 * Store one issue and its history as the migration reads them from the earlier log. Only called for an issue the records
 * do not hold yet, so a second run adds nothing.
 *
 * @param array $m insightweb_rec_from_legacy() result.
 */
function insightweb_rec_write_migrated( array $m ): void {
	global $wpdb;
	$iss   = $m['issue'];
	$id    = (string) $iss['id'];
	$at    = (int) $iss['state_at'] ?: time();
	$stamp = insightweb_rec_mysql( $at );
	$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		insightweb_rec_table( 'issues' ),
		array(
			'id'          => $id,
			'type'        => substr( (string) $iss['type'], 0, 16 ),
			'cohort'      => '',
			'target'      => mb_substr( (string) $iss['target'], 0, 191 ),
			'title'       => mb_substr( (string) $iss['title'], 0, 255 ),
			'detail'      => (string) $iss['detail'],
			'place'       => (string) $iss['place'],
			'state'       => (string) $iss['state'],
			'decision'    => in_array( $iss['state'], array( 'done', 'checked' ), true ) ? 'act' : 'none', // a done recommendation was acted on.
			'reason'      => (string) $iss['reason'],
			'figures'     => wp_json_encode( $iss['figures'] ),
			'payload'     => wp_json_encode( $iss['payload'] ),
			'checked_at'  => isset( $iss['checked_at'] ) ? insightweb_rec_mysql( (int) $iss['checked_at'] ) : null,
			'state_at'    => $stamp,
			'created'     => $stamp,
			'updated'     => $stamp,
		)
	);
	insightweb_rec_write_migrated_history( $id, (array) $m['history'] );
}

/**
 * The history rows of one migrated issue, in order; a check points at the round before it. Also used to fill the history of
 * issues copied while the history table was missing (schema 6 on MySQL), so only for an issue with no history yet.
 *
 * @param string  $id      Issue id.
 * @param array[] $history insightweb_rec_from_legacy()['history'].
 */
function insightweb_rec_write_migrated_history( string $id, array $history ): void {
	$round_id = 0;
	foreach ( $history as $h ) {
		$h['issue_id'] = $id;
		if ( 'check' === ( $h['kind'] ?? '' ) ) {
			$h['round_ref'] = $round_id;
		}
		$rid = insightweb_rec_history_add( $h );
		if ( 'round' === ( $h['kind'] ?? '' ) ) {
			$round_id = $rid;
		}
	}
}

/**
 * Keep the observations and attempts for the window only. Issues, history and links are never deleted, and the current
 * figures of each issue stay with it, so an old attempt can go without losing a decision.
 *
 * @param int $days Days to keep attempts and their observations.
 * @return int Attempts removed.
 */
function insightweb_rec_prune( int $days ): int {
	global $wpdb;
	$cut = insightweb_rec_mysql( time() - max( 1, $days ) * DAY_IN_SECONDS );
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE attempt_id IN (SELECT attempt_id FROM %i WHERE ran_at < %s)', insightweb_rec_table( 'observations' ), insightweb_rec_table( 'attempts' ), $cut ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	return (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE ran_at < %s', insightweb_rec_table( 'attempts' ), $cut ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
}

/** Whether a run has a complete or partial attempt accepted (the daily job stores one attempt per run, and no more once accepted). */
function insightweb_rec_has_accepted( string $run_id ): bool {
	global $wpdb;
	if ( ! insightweb_rec_ready() ) {
		return false;
	}
	return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM %i WHERE run_id = %s AND accepted = 1 AND status IN ('complete', 'partial')", insightweb_rec_table( 'attempts' ), $run_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
}

/**
 * What the screens read: the observations of one issue, newest first. Each has the engine item (item), the
 * Opportunity Intelligence keys (oi, with the rules' decision as rule_decision) and the run and attempt that made it.
 * Reads only.
 *
 * @return array[] Rows: attempt_id, run_id, place, impact, impact_kind, confidence, priority, rule_version, ran_at, item (array), oi (array).
 */
function insightweb_rec_observations( string $issue_id, int $limit = 20 ): array {
	global $wpdb;
	if ( ! insightweb_rec_ready() ) {
		return array();
	}
	$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT attempt_id, run_id, place, impact, impact_kind, confidence, priority, rule_version, ran_at, item, oi FROM %i WHERE issue_id = %s ORDER BY ran_at DESC, id DESC LIMIT %d', insightweb_rec_table( 'observations' ), $issue_id, max( 1, $limit ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$out  = array();
	foreach ( $rows as $r ) {
		$item       = json_decode( (string) $r['item'], true );
		$oi         = json_decode( (string) $r['oi'], true );
		$r['item']  = is_array( $item ) ? $item : array();
		$r['oi']    = is_array( $oi ) ? $oi : array();
		$out[]      = $r;
	}
	return $out;
}

/** The latest attempt of any status (accepted or not): a failed run shows here, not in the last accepted run. */
function insightweb_rec_latest_attempt(): array {
	global $wpdb;
	if ( ! insightweb_rec_ready() ) {
		return array();
	}
	$row = $wpdb->get_row( $wpdb->prepare( 'SELECT attempt_id, run_id, status, accepted, ran_at FROM %i ORDER BY ran_at DESC, attempt_id DESC LIMIT 1', insightweb_rec_table( 'attempts' ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	return $row ? $row : array();
}

/**
 * What the screens read: the latest accepted attempt, or an empty array when no run has been accepted yet. Keys:
 * attempt_id, run_id, rule_version, status, accepted, ran_at, items. Reads only.
 */
function insightweb_rec_last_run(): array {
	global $wpdb;
	if ( ! insightweb_rec_ready() ) {
		return array();
	}
	$row = $wpdb->get_row( $wpdb->prepare( 'SELECT attempt_id, run_id, rule_version, status, accepted, ran_at, items FROM %i WHERE accepted = 1 ORDER BY ran_at DESC LIMIT 1', insightweb_rec_table( 'attempts' ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	return $row ? $row : array();
}
