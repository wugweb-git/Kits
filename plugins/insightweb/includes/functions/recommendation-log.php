<?php
/**
 * What the owner did with each recommendation, and whether it helped.
 *
 * The rules are plain functions (states and moves, ids, the accepted attempt, material change, expiry, loops, bundles,
 * the check's result, and the mapping of the earlier log) and are tested without WordPress in
 * tests/rec-store-test.php. The stored records are in includes/db/rec-store.php. The earlier option insightweb_rec_log
 * is copied into the records once by includes/core/migrate.php and is not written again; insightweb_rec_log() still
 * returns the earlier shape (id => entry) for the screens. Spec: docs/insightweb/recommendations-spec.md at the repository root.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/rec-check.php'; // the check's scorer and windows (pure)
require_once __DIR__ . '/../db/rec-store.php';

const INSIGHTWEB_REC_SCAN        = 1000; // Recommendations and keywords read before the done ones are removed, so a long log does not hide the open ones (audit). Used by recommendations.php, which bootstrap loads first.
const INSIGHTWEB_REC_LOG         = 'insightweb_rec_log'; // The earlier option: copied once by the migration, read only as the fallback before it.
const INSIGHTWEB_REC_CHECK_WINDOW_DAYS = 14; // length of each window the check compares, before and after (B2, owner-approved 11 Dec 2026)
const INSIGHTWEB_REC_CHECK_LAG_DAYS    = 3; // Search Console's data lag: the after-window starts this long after done, and the check waits this long after it
const INSIGHTWEB_REC_CHECK_DAYS        = INSIGHTWEB_REC_CHECK_WINDOW_DAYS; // alias for the window, kept for code and filters that name it
// INSIGHTWEB_REC_WINDOW_DAYS (28) is defined in rec-sources.php, which the bootstrap loads before this file.
const INSIGHTWEB_REC_MATERIAL    = 0.2; // a change in impact of this share or more is material

/** Length of each comparison window in days; a site can change it with the filter insightweb_rec_check_days. */
function insightweb_rec_check_days(): int {
	return max( 1, (int) apply_filters( 'insightweb_rec_check_days', INSIGHTWEB_REC_CHECK_WINDOW_DAYS ) );
}

/** Days of Search Console lag; a site can change it with the filter insightweb_rec_check_lag. */
function insightweb_rec_check_lag(): int {
	return max( 0, (int) apply_filters( 'insightweb_rec_check_lag', INSIGHTWEB_REC_CHECK_LAG_DAYS ) );
}

/** Days from marking done to the check: lag + window + lag (20 with the defaults). */
function insightweb_rec_check_wait_days(): int {
	return insightweb_rec_check_due_days( insightweb_rec_check_days(), insightweb_rec_check_lag() );
}

/** The reasons offered when a recommendation is rejected: key => label. */
function insightweb_rec_reasons(): array {
	return array(
		'not-relevant' => __( 'Not relevant', 'insightweb' ),
		'already-done' => __( 'Already done', 'insightweb' ),
		'wrong-data'   => __( 'The figures are wrong', 'insightweb' ),
		'later'        => __( 'Not now', 'insightweb' ),
		'other'        => __( 'Other', 'insightweb' ),
	);
}

/* ---------------------------------------------------------------------------------------------------------------------
 * States, decisions and the moves between them (pure).
 * ------------------------------------------------------------------------------------------------------------------- */

/** The lifecycle states. */
function insightweb_rec_states(): array {
	return array( 'open', 'deferred', 'rejected', 'done', 'checked', 'no-longer-applies' );
}

/** The moves allowed from each lifecycle state. */
function insightweb_rec_moves(): array {
	return array(
		'open'              => array( 'deferred', 'rejected', 'done', 'no-longer-applies' ),
		'deferred'          => array( 'open', 'rejected' ),
		'rejected'          => array( 'open' ),
		'done'              => array( 'checked', 'open' ),
		'checked'           => array( 'open' ),
		'no-longer-applies' => array( 'open' ),
	);
}

/** Whether a lifecycle state may move to another. */
function insightweb_rec_can_move( string $from, string $to ): bool {
	return in_array( $to, insightweb_rec_moves()[ $from ] ?? array(), true );
}

/** The decisions an open or deferred issue can carry. */
function insightweb_rec_decisions(): array {
	return array( 'none', 'act', 'investigate', 'monitor', 'hold' );
}

/**
 * The lifecycle state a decision leads to: hold defers the issue, any other decision on a deferred issue reopens it.
 * Returns the state unchanged for every other case. The caller checks the move with insightweb_rec_can_move().
 */
function insightweb_rec_decision_moves_to( string $state, string $decision ): string {
	if ( 'hold' === $decision ) {
		return 'deferred';
	}
	return 'deferred' === $state ? 'open' : $state;
}

/** Whether a decision may be set on an issue in this state (only open or deferred issues carry one). */
function insightweb_rec_can_decide( string $state, string $decision ): bool {
	return in_array( $decision, insightweb_rec_decisions(), true ) && in_array( $state, array( 'open', 'deferred' ), true );
}

/** The review date a decision gets when none is given: hold uses the caller's date, monitor one window from now. */
function insightweb_rec_default_review( string $decision, int $now ): string {
	return 'monitor' === $decision || 'hold' === $decision ? gmdate( 'Y-m-d', $now + INSIGHTWEB_REC_WINDOW_DAYS * DAY_IN_SECONDS ) : '';
}

/** Whether a deferred issue's review date has come: a valid Y-m-d on or before today (both UTC dates). */
function insightweb_rec_review_due( string $review_date, string $today ): bool {
	if ( 1 !== preg_match( '/^\d{4}-\d{2}-\d{2}$/', $review_date ) || 1 !== preg_match( '/^\d{4}-\d{2}-\d{2}$/', $today ) ) {
		return false;
	}
	return $review_date <= $today;
}

/** Label of a lifecycle state (a visible string). */
function insightweb_rec_state_label( string $state ): string {
	switch ( $state ) {
		case 'open':
			return __( 'Open', 'insightweb' );
		case 'deferred':
			return __( 'Deferred', 'insightweb' );
		case 'rejected':
			return __( 'Rejected', 'insightweb' );
		case 'done':
			return __( 'Done', 'insightweb' );
		case 'checked':
			return __( 'Checked', 'insightweb' );
		case 'no-longer-applies':
			return __( 'No longer applies', 'insightweb' );
	}
	return $state;
}

/** Label of a decision (a visible string). */
function insightweb_rec_decision_label( string $decision ): string {
	switch ( $decision ) {
		case 'act':
			return __( 'Act', 'insightweb' );
		case 'investigate':
			return __( 'Investigate', 'insightweb' );
		case 'monitor':
			return __( 'Monitor', 'insightweb' );
		case 'hold':
			return __( 'Hold', 'insightweb' );
	}
	return __( 'No decision yet', 'insightweb' );
}

/* ---------------------------------------------------------------------------------------------------------------------
 * Ids (pure).
 * ------------------------------------------------------------------------------------------------------------------- */

/** The issue id: 12 hex characters of md5 of the type and the target. Duplicate groups use the shared normalised key as target. */
function insightweb_rec_issue_id( string $type, string $target ): string {
	return substr( md5( $type . '|' . $target ), 0, 12 );
}

/** The run id: the rule set version and the end date of the 28-day window (Y-m-d). */
function insightweb_rec_run_id( int $rule_version, string $end_date ): string {
	return 'v' . $rule_version . ':' . $end_date;
}

/** The attempt id: the run id and the time the attempt ran; seq tells apart two attempts in the same second. */
function insightweb_rec_attempt_id( string $run_id, int $time, int $seq = 0 ): string {
	return $run_id . '@' . $time . ( $seq > 0 ? '.' . $seq : '' );
}

/** The bundle id: the same for the same set of issues, whatever the order they are given in. */
function insightweb_rec_bundle_id( array $member_ids ): string {
	$ids = array_values( array_unique( array_map( 'strval', $member_ids ) ) );
	sort( $ids, SORT_STRING );
	return 'bn' . substr( md5( implode( '|', $ids ) ), 0, 10 );
}

/**
 * The issue id of an engine item: its own id when it is 12 hex characters, else built from its type and target.
 *
 * @param array $item Engine item.
 */
function insightweb_rec_item_id( array $item ): string {
	$id = (string) ( $item['id'] ?? '' );
	if ( 1 === preg_match( '/^[a-f0-9]{12}$/', $id ) ) {
		return $id;
	}
	$type   = (string) ( $item['type'] ?? '' );
	$target = (string) ( $item['target'] ?? '' );
	return '' === $type || '' === $target ? '' : insightweb_rec_issue_id( $type, $target );
}

/* ---------------------------------------------------------------------------------------------------------------------
 * Attempts (pure).
 * ------------------------------------------------------------------------------------------------------------------- */

/**
 * The accepted attempt of each run: the latest complete one. A failed or partial attempt is never accepted.
 *
 * @param array $attempts Rows with attempt_id, run_id, status and ran_at (unix time).
 * @return array<string,string> run_id => attempt_id.
 */
function insightweb_rec_accepted_attempts( array $attempts ): array {
	$best = array();
	foreach ( $attempts as $a ) {
		if ( ! in_array( (string) ( $a['status'] ?? '' ), array( 'complete', 'partial' ), true ) ) {
			continue;
		}
		$run = (string) ( $a['run_id'] ?? '' );
		$at  = (int) ( $a['ran_at'] ?? 0 );
		$aid = (string) ( $a['attempt_id'] ?? '' );
		if ( ! isset( $best[ $run ] ) || $at > $best[ $run ][1] || ( $at === $best[ $run ][1] && $aid > $best[ $run ][0] ) ) {
			$best[ $run ] = array( $aid, $at );
		}
	}
	return array_map( fn( $b ) => $b[0], $best );
}

/**
 * The expiry of an open issue, for one attempt: keep it when the attempt found it; "no longer applies" only when the
 * attempt was complete and did not find it; otherwise "not evaluated" (the state stays, flagged).
 *
 * @param bool   $present        Whether the attempt found the issue.
 * @param string $attempt_status complete, or failed.
 * @return string keep, no-longer-applies or not-evaluated.
 */
function insightweb_rec_expiry( bool $present, string $attempt_status ): string {
	if ( $present ) {
		return 'keep';
	}
	return 'complete' === $attempt_status ? 'no-longer-applies' : 'not-evaluated';
}

/**
 * The expiry of an open issue, judged per rule and by the issue's own id (pure). An issue the run found is kept, whether
 * the per-rule quota kept it in the list or cut it. One the run did not find at all is gone when the run judged its rule
 * (every source of the rule working and fresh, or stopped); when its rule could not be judged today it stays and is
 * flagged. How many items the quota cut decides nothing: a rule over its quota every day still expires what it no
 * longer finds.
 *
 * @param bool $present   Whether the attempt kept the issue in its list.
 * @param bool $evaluated Whether the attempt judged the issue's rule (insightweb_rec_rule_eval()).
 * @param bool $cut       Whether the attempt found the issue but the quota left it out of the list.
 * @return string keep, no-longer-applies or not-evaluated.
 */
function insightweb_rec_rule_expiry( bool $present, bool $evaluated, bool $cut ): string {
	if ( $present || $cut ) {
		return 'keep';
	}
	return $evaluated ? 'no-longer-applies' : 'not-evaluated';
}

/** Whether an issue's last run is older than the 28-day window, so it is shown as stale. Never run means stale. */
function insightweb_rec_is_stale( int $last_ran, int $now ): bool {
	return $last_ran <= 0 || $now - $last_ran > INSIGHTWEB_REC_WINDOW_DAYS * DAY_IN_SECONDS;
}

/* ---------------------------------------------------------------------------------------------------------------------
 * Material change and the decision snapshot (pure).
 * ------------------------------------------------------------------------------------------------------------------- */

/**
 * Whether a material change reopens a decided issue (pure): a held or rejected issue, with at least one material reason
 * (docs/insightweb/recommendations-spec.md at the repository root, "Material change"). An open issue has no reopen step; done and checked are not decided
 * by this rule.
 *
 * @param string   $state The issue's state.
 * @param string[] $why   The reasons from insightweb_rec_material_change().
 */
function insightweb_rec_material_reopens( string $state, array $why ): bool {
	return in_array( $state, array( 'deferred', 'rejected' ), true ) && array() !== $why;
}

/**
 * What has changed since the decision, against the figures recorded then: 'impact', 'trigger', 'evidence'. Empty when
 * nothing is material. Impact moves by a fifth or more (or becomes known, or is lost); the trigger value crosses one of
 * the thresholds; a source or pattern appears that was not there.
 *
 * @param array $then       Snapshot at the decision: impact (float|null), trigger (float|null), evidence (string[]).
 * @param array $now        The same now.
 * @param float[] $thresholds Trigger values where crossing counts (for example position 4 and 21).
 * @return string[]
 */
function insightweb_rec_material_change( array $then, array $now, array $thresholds = array() ): array {
	$out = array();
	$b   = $then['impact'] ?? null;
	$a   = $now['impact'] ?? null;
	if ( null === $b || null === $a ) {
		if ( $b !== $a ) {
			$out[] = 'impact';
		}
	} elseif ( 0.0 === (float) $b ) {
		if ( (float) $a > 0.0 ) {
			$out[] = 'impact';
		}
	} elseif ( abs( (float) $a - (float) $b ) / abs( (float) $b ) >= INSIGHTWEB_REC_MATERIAL - 1e-9 ) {
		$out[] = 'impact';
	}
	$tb = $then['trigger'] ?? null;
	$ta = $now['trigger'] ?? null;
	if ( null !== $tb && null !== $ta ) {
		foreach ( $thresholds as $t ) {
			if ( ( (float) $tb >= (float) $t ) !== ( (float) $ta >= (float) $t ) ) {
				$out[] = 'trigger';
				break;
			}
		}
	}
	$eb = array_map( 'strval', array_filter( (array) ( $then['evidence'] ?? array() ), 'is_scalar' ) );
	$ea = array_map( 'strval', array_filter( (array) ( $now['evidence'] ?? array() ), 'is_scalar' ) );
	if ( array_diff( $ea, $eb ) ) {
		$out[] = 'evidence';
	}
	return $out;
}

/** The trigger thresholds of a type: where the trigger value crossing counts as material. */
function insightweb_rec_trigger_thresholds( string $type ): array {
	switch ( $type ) {
		case 'striking':
			return array( 3.5, 20.5 ); // the term moves into or out of positions 4 to 20
		case 'duplicate':
			return array( 1.5 ); // one address left or more than one
	}
	return array();
}

/**
 * The snapshot of an issue at a decision: impact, trigger value and evidence keys, as material change reads them.
 *
 * @param array $issue Issue with impact (float|null) and payload (the latest accepted item).
 */
function insightweb_rec_snapshot( array $issue ): array {
	$payload  = (array) ( $issue['payload'] ?? array() );
	$trigger  = $payload['trigger'] ?? null;
	$evidence = array_merge(
		array_values( array_filter( (array) ( $payload['sources'] ?? array() ), 'is_scalar' ) ),
		isset( $payload['pattern'] ) && is_scalar( $payload['pattern'] ) && '' !== (string) $payload['pattern'] ? array( 'pattern:' . $payload['pattern'] ) : array()
	);
	return array(
		'impact'   => isset( $issue['impact'] ) && null !== $issue['impact'] ? (float) $issue['impact'] : null,
		'trigger'  => is_numeric( $trigger ) ? (float) $trigger : null,
		'evidence' => array_map( 'strval', $evidence ),
	);
}

/**
 * The explanation record of a decision: the facts, sources, window, rule version and the evidence for and against.
 *
 * @param array $item Engine item (or the stored payload).
 */
function insightweb_rec_explanation( array $item ): array {
	return array(
		'facts'           => $item['facts'] ?? null,
		'sources'         => array_values( (array) ( $item['sources'] ?? array() ) ),
		'window_days'     => INSIGHTWEB_REC_WINDOW_DAYS,
		'rule_id'         => (string) ( $item['rule_id'] ?? '' ),
		'rule_version'    => (int) ( $item['rule_version'] ?? 0 ),
		'context'         => $item['context'] ?? null,
		'counter_signals' => $item['counter_signals'] ?? null,
		'evidence_state'  => $item['evidence_state'] ?? null,
	);
}

/* ---------------------------------------------------------------------------------------------------------------------
 * Dependencies and bundles (pure).
 * ------------------------------------------------------------------------------------------------------------------- */

/**
 * Whether "$dependant depends on $prerequisite" would close a loop: the prerequisite already depends on the dependant,
 * directly or through others. $edges: list of [dependant, prerequisite].
 *
 * @param array[] $edges Pairs of issue ids.
 */
function insightweb_rec_would_loop( array $edges, string $dependant, string $prerequisite ): bool {
	if ( $dependant === $prerequisite ) {
		return true;
	}
	$by = array();
	foreach ( $edges as $e ) {
		$by[ (string) $e[0] ][] = (string) $e[1];
	}
	$seen  = array();
	$stack = array( $prerequisite );
	while ( $stack ) {
		$n = array_pop( $stack );
		if ( $n === $dependant ) {
			return true;
		}
		if ( isset( $seen[ $n ] ) ) {
			continue;
		}
		$seen[ $n ] = true;
		foreach ( $by[ $n ] ?? array() as $m ) {
			$stack[] = $m;
		}
	}
	return false;
}

/**
 * The prerequisites an issue is waiting on: those still open or deferred. A rejected or no longer applicable one is
 * dropped from the wait, and so is a done one.
 *
 * @param array[]              $edges  Pairs of [dependant, prerequisite].
 * @param array<string,string> $states Issue id => lifecycle state.
 * @return string[]
 */
function insightweb_rec_waiting_on( string $id, array $edges, array $states ): array {
	$out = array();
	foreach ( $edges as $e ) {
		if ( (string) $e[0] !== $id ) {
			continue;
		}
		$p = (string) $e[1];
		if ( in_array( $states[ $p ] ?? 'open', array( 'open', 'deferred' ), true ) ) {
			$out[] = $p;
		}
	}
	return $out;
}

/** A bundle is done when every issue in it is done (checked counts as done). An empty bundle is not. */
function insightweb_rec_bundle_done( array $states ): bool {
	if ( ! $states ) {
		return false;
	}
	foreach ( $states as $s ) {
		if ( ! in_array( $s, array( 'done', 'checked' ), true ) ) {
			return false;
		}
	}
	return true;
}

/* ---------------------------------------------------------------------------------------------------------------------
 * The check and the history (pure).
 * ------------------------------------------------------------------------------------------------------------------- */

/** The state after a check: worse reopens the issue on its own; helped and same stay checked. */
function insightweb_rec_after_check( string $result ): string {
	return 'worse' === $result ? 'open' : 'checked';
}

/** Which addresses a duplicate group gained and lost. */
function insightweb_rec_membership_diff( array $old, array $new ): array {
	$o = array_values( array_unique( array_map( 'strval', $old ) ) );
	$n = array_values( array_unique( array_map( 'strval', $new ) ) );
	return array(
		'added'   => array_values( array_diff( $n, $o ) ),
		'removed' => array_values( array_diff( $o, $n ) ),
	);
}

/**
 * A group's member summary (pure): the true count, a hash of the full sorted list, and the list it keeps. A group keeps at
 * most 50 addresses, so the list is complete only when it has 50 or fewer. Change is read from the count and the hash.
 *
 * @param array $item An engine item, or a stored payload. Legacy rows have the full list and no count or hash.
 * @return array{count:int,hash:string,list:array,complete:bool}
 */
function insightweb_rec_member_meta( array $item ): array {
	$list = array_values( array_map( 'strval', (array) ( $item['members'] ?? array() ) ) );
	sort( $list );
	$count = isset( $item['member_count'] ) && is_numeric( $item['member_count'] ) ? (int) $item['member_count'] : count( $list );
	$hash  = isset( $item['members_hash'] ) && is_string( $item['members_hash'] ) && '' !== $item['members_hash']
		? $item['members_hash']
		: md5( implode( "\n", $list ) );
	return array(
		'count'    => $count,
		'hash'     => $hash,
		'list'     => $list,
		'complete' => $count <= 50 && count( $list ) === $count,
	);
}

/**
 * What changed in a group since the last run (pure). Null when the count and the hash are the same. The counts before and
 * after are always given; the pages that joined and left only when both lists are complete.
 *
 * @param array $old The stored group's summary (insightweb_rec_member_meta).
 * @param array $new This run's summary.
 */
function insightweb_rec_membership_change( array $old, array $new ): ?array {
	if ( $old['count'] === $new['count'] && $old['hash'] === $new['hash'] ) {
		return null;
	}
	$change = array(
		'from' => (int) $old['count'],
		'to'   => (int) $new['count'],
	);
	if ( $old['complete'] && $new['complete'] ) {
		$change += insightweb_rec_membership_diff( $old['list'], $new['list'] );
	}
	return $change;
}

/**
 * The result of one round, read from its figures: the earlier verdict's rules, by type. (Kept for the check.)
 *
 * @param string $type   striking, low-ctr or duplicate.
 * @param array  $before Figures when marked done.
 * @param array  $after  Figures now.
 */
function insightweb_rec_verdict( string $type, array $before, array $after ): string {
	if ( 'decay' === $type ) {
		// Plan B9: judged on clicks scaled by the site, never on CTR. Only "helped" is a verdict the plan defines.
		$j = insightweb_rec_decay_judge( (int) ( $before['clicks'] ?? 0 ), (int) ( $after['clicks'] ?? 0 ), (int) ( $before['site'] ?? 0 ), (int) ( $after['site'] ?? 0 ) );
		return 'helped' === $j['result'] ? 'helped' : 'same';
	}
	if ( 'duplicate' === $type ) {
		return (int) ( $after['addresses'] ?? 2 ) <= 1 ? 'helped' : 'same';
	}
	if ( 'striking' === $type ) {
		$b = $before['pos'] ?? null;
		$a = $after['pos'] ?? null;
		if ( null === $b || null === $a ) {
			return 'same';
		}
		if ( $a <= $b - 1 || ( $a <= 10 && $b > 10 ) ) {
			return 'helped';
		}
		return $a >= $b + 1 ? 'worse' : 'same';
	}
	$ctr = fn( array $f ) => (int) ( $f['impr'] ?? 0 ) > 0 ? (int) ( $f['clicks'] ?? 0 ) / (int) $f['impr'] : 0.0;
	$b   = $ctr( $before );
	$a   = $ctr( $after );
	if ( $a >= $b * 1.25 && $a - $b >= 0.002 ) {
		return 'helped';
	}
	return ( $a <= $b * 0.75 && $b - $a >= 0.002 ) ? 'worse' : 'same';
}

/** Mysql datetime (UTC) of a unix time, as the tables store it. */
function insightweb_rec_mysql( int $t ): string {
	return gmdate( 'Y-m-d H:i:s', $t );
}

/** Unix time of a stored datetime (UTC); 0 when empty. */
function insightweb_rec_unix( ?string $s ): int {
	return $s ? (int) strtotime( $s . ' UTC' ) : 0;
}

/**
 * A stored row with its JSON columns read back: payload, figures, decided, members. Times become unix seconds in
 * state_at, created, updated, last_ran. Unknown keys inside payload are kept as they are.
 *
 * @param array $row Row as the database returns it.
 */
function insightweb_rec_decode_row( array $row ): array {
	foreach ( array( 'payload', 'figures', 'decided', 'members' ) as $k ) {
		$v       = is_string( $row[ $k ] ?? null ) && '' !== $row[ $k ] ? json_decode( $row[ $k ], true ) : null;
		$row[ $k ] = is_array( $v ) ? $v : array();
	}
	foreach ( array( 'state_at', 'created', 'updated', 'last_ran' ) as $k ) {
		$row[ $k ] = insightweb_rec_unix( isset( $row[ $k ] ) ? (string) $row[ $k ] : null );
	}
	return $row;
}

/**
 * The columns an engine item sets on its issue when it is stored (identity: set once; the figures: set when the
 * attempt is accepted). Unknown keys go into payload, so nothing the engine sends is dropped.
 *
 * @param array $item Engine item.
 * @return array{identity:array,current:array}
 */
function insightweb_rec_item_columns( array $item ): array {
	$place = (string) ( $item['place'] ?? '' );
	$place = in_array( $place, array( 'ranked', 'fix_first', 'investigate' ), true ) ? $place : 'ranked';
	$type  = (string) ( $item['type'] ?? '' );
	$trig  = $item['trigger'] ?? null;
	$members = array_values( array_map( 'strval', array_filter( (array) ( $item['members'] ?? array() ), 'is_scalar' ) ) );
	return array(
		'identity' => array(
			'type'   => substr( $type, 0, 16 ),
			'cohort' => substr( (string) ( $item['cohort'] ?? '' ), 0, 16 ),
			'target' => mb_substr( (string) ( $item['target'] ?? '' ), 0, 191 ),
			'title'  => mb_substr( (string) ( $item['title'] ?? '' ), 0, 255 ),
			'detail' => (string) ( $item['detail'] ?? '' ),
		),
		'current'  => array(
			'place'        => $place,
			'impact'       => isset( $item['impact'] ) && is_numeric( $item['impact'] ) ? (float) $item['impact'] : null,
			'impact_kind'  => substr( (string) ( $item['impact_kind'] ?? '' ), 0, 16 ),
			'confidence'   => isset( $item['confidence'] ) && is_numeric( $item['confidence'] ) ? (float) $item['confidence'] : null,
			'ease'         => isset( $item['ease'] ) && is_numeric( $item['ease'] ) ? (float) $item['ease'] : null,
			'priority'     => isset( $item['priority'] ) && is_numeric( $item['priority'] ) ? (float) $item['priority'] : null,
			'rule_id'      => substr( (string) ( $item['rule_id'] ?? '' ), 0, 32 ),
			'rule_version' => (int) ( $item['rule_version'] ?? 0 ),
			'group_key'    => mb_substr( (string) ( $item['group_key'] ?? '' ), 0, 191 ),
			'members'      => $members,
			'figures'      => is_array( $item['figures'] ?? null ) ? $item['figures'] : array(),
			'trigger'      => is_numeric( $trig ) ? (float) $trig : null,
			'payload'      => $item,
		),
	);
}

/* ---------------------------------------------------------------------------------------------------------------------
 * The earlier log: its mapping to the records and back (pure).
 * ------------------------------------------------------------------------------------------------------------------- */

/**
 * The rows one entry of the earlier option becomes: the issue (identity and current state) and its history, in order.
 * A round is a marked-done (before figures); a check is the 14-day result of that round. Round references are resolved
 * by the writer. Nothing in the entry is dropped: the whole entry is kept in the payload under "legacy".
 *
 * @param string $id Entry key.
 * @param array  $e  The entry.
 * @return array{issue:array,history:array[]}
 */
function insightweb_rec_from_legacy( string $id, array $e ): array {
	$state  = (string) ( $e['state'] ?? '' );
	$type   = (string) ( $e['type'] ?? '' );
	$at     = (int) ( $e['at'] ?? 0 ) ?: time();
	$result = (string) ( $e['result'] ?? '' );
	$stored = 'done' === $state && '' !== $result ? 'checked' : ( 'done' === $state ? 'done' : ( 'rejected' === $state ? 'rejected' : 'open' ) );
	$issue  = array(
		'id'     => $id,
		'type'   => $type,
		'target' => (string) ( $e['target'] ?? '' ),
		'title'  => (string) ( $e['title'] ?? '' ),
		'detail' => (string) ( $e['detail'] ?? '' ),
		'state'  => $stored,
		'reason' => 'rejected' === $stored ? (string) ( $e['reason'] ?? '' ) : '',
		'place'  => 'duplicate' === $type ? 'fix_first' : 'ranked',
	);
	$history = array();
	if ( 'rejected' === $stored ) {
		$history[] = array(
			'kind'       => 'state',
			'at'         => $at,
			'from_value' => 'open',
			'to_value'   => 'rejected',
			'reason'     => $issue['reason'],
		);
	}
	if ( in_array( $stored, array( 'done', 'checked' ), true ) ) {
		$history[] = array(
			'kind'       => 'state',
			'at'         => $at,
			'from_value' => 'open',
			'to_value'   => 'done',
		);
		$history[] = array(
			'kind'         => 'round',
			'at'           => $at,
			'round_no'     => 1,
			'before'       => (array) ( $e['before'] ?? array() ),
			'what_changed' => __( 'Marked done (copied from the earlier log)', 'insightweb' ),
		);
	}
	if ( 'checked' === $stored ) {
		$checked   = (int) ( $e['checked'] ?? 0 ) ?: $at;
		$history[] = array(
			'kind'       => 'check',
			'at'         => $checked,
			'round_ref'  => 'round',
			'after'      => (array) ( $e['after'] ?? array() ),
			'result'     => $result,
		);
		$history[] = array(
			'kind'       => 'state',
			'at'         => $checked,
			'from_value' => 'done',
			'to_value'   => 'checked',
		);
		$issue['checked_at'] = $checked;
	}
	$issue['state_at'] = end( $history )['at'] ?? $at;
	$issue['figures']  = (array) ( $e['after'] ?? ( $e['before'] ?? array() ) );
	$issue['payload']  = array( 'legacy' => $e );
	return array(
		'issue'   => $issue,
		'history' => $history,
	);
}

/**
 * Whether an issue the records hold gets its history copied from the earlier log: only when the entry has a history and
 * the issue has none at all. Schema 6 copied issues on MySQL without the history table (7 Dec 2026); this keeps the
 * repair to those issues and never adds a row twice.
 *
 * @param array[] $legacy_history insightweb_rec_from_legacy()['history'].
 * @param int     $stored_rows    History rows the issue has.
 */
function insightweb_rec_needs_history_fill( array $legacy_history, int $stored_rows ): bool {
	return array() !== $legacy_history && 0 === $stored_rows;
}

/**
 * The earlier entry shape of an issue, for the screens: done (with its result when checked), rejected, or deferred. Open
 * and no-longer-applies issues are not in the earlier log, so null for them.
 *
 * @param array      $issue Issue row (state, type, title, detail, target, reason, state_at).
 * @param array|null $round The round of the current done cycle (at, before) or null.
 * @param array|null $check The check of that round (at, after, result) or null.
 */
function insightweb_rec_to_legacy( array $issue, ?array $round, ?array $check ): ?array {
	$state = (string) ( $issue['state'] ?? '' );
	if ( ! in_array( $state, array( 'done', 'checked', 'rejected', 'deferred' ), true ) ) {
		return null;
	}
	$done = in_array( $state, array( 'done', 'checked' ), true );
	$out  = array(
		'state'  => $done ? 'done' : $state,
		'type'   => (string) ( $issue['type'] ?? '' ),
		'title'  => (string) ( $issue['title'] ?? '' ),
		'detail' => (string) ( $issue['detail'] ?? '' ),
		'target' => (string) ( $issue['target'] ?? '' ),
		'at'     => $done && $round ? (int) $round['at'] : (int) ( $issue['state_at'] ?? 0 ),
		'reason' => (string) ( $issue['reason'] ?? '' ),
		'before' => $done && $round ? (array) ( $round['before'] ?? array() ) : array(),
	);
	if ( 'checked' === $state && $check ) {
		$out['after']   = (array) ( $check['after'] ?? array() );
		$out['result']  = (string) ( $check['result'] ?? '' );
		if ( '' !== (string) ( $check['note'] ?? '' ) ) {
			$out['note'] = (string) $check['note']; // the check's sentence (B2); earlier checks have none
		}
		$out['checked'] = (int) ( $check['at'] ?? 0 );
	}
	return $out;
}

/* ---------------------------------------------------------------------------------------------------------------------
 * Figures and the earlier public functions (kept with the same names and shapes for the screens).
 * ------------------------------------------------------------------------------------------------------------------- */

/**
 * The earlier log: id => entry, for the screens (done, checked, rejected and deferred issues). Read only: before the
 * records exist it reads the earlier option, which the migration has not yet copied.
 */
function insightweb_rec_log(): array {
	if ( insightweb_rec_ready() ) {
		return insightweb_rec_legacy_entries();
	}
	$log = get_option( INSIGHTWEB_REC_LOG, array() );
	return is_array( $log ) ? $log : array();
}

/**
 * The figures a recommendation is judged by, read now: pos, impr, clicks (and addresses for a split page). Empty when
 * Search Console has nothing for it.
 *
 * @param string $type   striking, low-ctr or duplicate.
 * @param string $target The search term, the page path or the page key.
 */
function insightweb_rec_figures( string $type, string $target ): array {
	global $wpdb;
	if ( ! function_exists( 'insightweb_si_ready' ) || ! insightweb_si_ready() ) {
		return array();
	}
	if ( 'striking' === $type ) {
		$r = $wpdb->get_row( $wpdb->prepare( 'SELECT impr28, clicks28, pos28 FROM %i WHERE label = %s LIMIT 1', insightweb_si_table( 'keywords' ), $target ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $r ? array(
			'pos'    => null === $r->pos28 ? null : round( (float) $r->pos28, 1 ),
			'impr'   => (int) $r->impr28,
			'clicks' => (int) $r->clicks28,
		) : array();
	}
	if ( 'low-ctr' === $type ) {
		$f = insightweb_si_page_metrics( array( $target ), 28 )[ $target ] ?? null;
		return is_array( $f ) ? array(
			'pos'    => isset( $f['pos'] ) && null !== $f['pos'] ? round( (float) $f['pos'], 1 ) : null,
			'impr'   => (int) ( $f['impr'] ?? 0 ),
			'clicks' => (int) ( $f['clicks'] ?? 0 ),
		) : array();
	}
	if ( 'duplicate' === $type ) {
		$n = 0;
		foreach ( array_keys( insightweb_si_page_metrics( array(), 28 ) ) as $path ) {
			$n += insightweb_rec_path_key( (string) $path ) === $target ? 1 : 0;
		}
		return array( 'addresses' => $n );
	}
	return array();
}

/**
 * Search Console daily rows summed over a window: the days present, impressions, clicks and position times impressions.
 * Reads only the days in the window, which the check only asks for once they are final.
 *
 * @param string $metric 'p' (pages, keyed by page_key) or 'q' (queries, keyed by txt).
 * @param array  $win    array{from: string, to: string} Y-m-d.
 * @param string $where  Extra condition: '', ' AND page_key = %s' or ' AND txt = %s' (nothing else is read).
 * @param array  $args   Values for the placeholders in $where.
 * @return array{days: int, impr: int, clicks: int, pos_x_impr: float}
 */
function insightweb_rec_window_sums( string $metric, array $win, string $where = '', array $args = array() ): array {
	global $wpdb;
	$zero = array( 'days' => 0, 'impr' => 0, 'clicks' => 0, 'pos_x_impr' => 0.0 );
	if ( ! function_exists( 'insightweb_si_ready' ) || ! insightweb_si_ready() ) {
		return $zero;
	}
	$args = array_merge( array( insightweb_si_table( 'obs' ), $metric, $win['from'], $win['to'] ), $args );
	// The only conditions callers add, each written whole so every statement is a literal.
	if ( '' === $where ) {
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(DISTINCT d) AS days, SUM(impr) AS impr, SUM(clicks) AS clicks, SUM(pos * impr) AS pos_x FROM %i WHERE src = 'gsc' AND metric = %s AND period = 'day' AND d BETWEEN %s AND %s", $args ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	} elseif ( ' AND page_key = %s' === $where ) {
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(DISTINCT d) AS days, SUM(impr) AS impr, SUM(clicks) AS clicks, SUM(pos * impr) AS pos_x FROM %i WHERE src = 'gsc' AND metric = %s AND period = 'day' AND d BETWEEN %s AND %s AND page_key = %s", $args ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	} elseif ( ' AND txt = %s' === $where ) {
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(DISTINCT d) AS days, SUM(impr) AS impr, SUM(clicks) AS clicks, SUM(pos * impr) AS pos_x FROM %i WHERE src = 'gsc' AND metric = %s AND period = 'day' AND d BETWEEN %s AND %s AND txt = %s", $args ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	} else {
		return $zero; // No other condition is supported.
	}
	if ( ! is_array( $row ) ) {
		return $zero;
	}
	return array(
		'days'       => (int) $row['days'],
		'impr'       => (int) $row['impr'],
		'clicks'     => (int) $row['clicks'],
		'pos_x_impr' => (float) $row['pos_x'],
	);
}

/**
 * The inputs of one check, read from the two windows: the target's summaries, the rest of the site's (all rows minus the
 * target's, in the same windows) and the scorer's options. A type with no reader yet gets no options, so the scorer says
 * "too little data" for it rather than guessing.
 *
 * @param string $type   The recommendation type.
 * @param string $target The page key or search term it is about.
 * @param array  $wins    insightweb_rec_check_windows() result.
 * @param int    $done_at Unix time the item was marked done (the readers that need a read after done use it).
 * @return array{target: array, control: array, opts: array}
 */
function insightweb_rec_check_inputs( string $type, string $target, array $wins, int $done_at = 0 ): array {
	$out = array( 'target' => array(), 'control' => array(), 'opts' => array() );
	if ( 'decay' === $type ) {
		// Plan B9: the page's clicks (page_key) against the whole site's, the page included, in each window.
		foreach ( array( 'before', 'after' ) as $side ) {
			$out['target'][ $side ]  = insightweb_rec_window_sums( 'p', $wins[ $side ], ' AND page_key = %s', array( md5( $target ) ) );
			$out['control'][ $side ] = insightweb_rec_window_sums( 'p', $wins[ $side ] );
		}
		return $out;
	}
	if ( 'low-ctr' === $type || 'striking' === $type ) {
		$metric = 'low-ctr' === $type ? 'p' : 'q';
		$where  = 'low-ctr' === $type ? ' AND page_key = %s' : ' AND txt = %s';
		$key    = 'low-ctr' === $type ? md5( $target ) : $target;
		foreach ( array( 'before', 'after' ) as $side ) {
			$t   = insightweb_rec_window_sums( $metric, $wins[ $side ], $where, array( $key ) );
			$all = insightweb_rec_window_sums( $metric, $wins[ $side ] );
			$out['target'][ $side ]  = $t;
			$out['control'][ $side ] = array(
				'days'       => $all['days'],
				'impr'       => $all['impr'] - $t['impr'],
				'clicks'     => $all['clicks'] - $t['clicks'],
				'pos_x_impr' => $all['pos_x_impr'] - $t['pos_x_impr'],
			);
		}
		return $out;
	}
	if ( 'duplicate' === $type ) {
		$out['opts']['addresses'] = (int) ( insightweb_rec_figures( 'duplicate', $target )['addresses'] ?? 2 );
	}
	if ( in_array( $type, array( 'gap', 'not-indexed', 'crawler-access', 'bing-crawl', 'clarity-flag', 'pagespeed-flag' ), true ) ) {
		$out['opts'] = insightweb_rec_check_opts( $type, $target, $wins, $done_at );
	}
	// The scorer reads these types from opts only; their windows stay empty.
	foreach ( array( 'before', 'after' ) as $side ) {
		$out['target'][ $side ]  = array( 'days' => 0, 'impr' => 0, 'clicks' => 0, 'pos_x_impr' => 0.0 );
		$out['control'][ $side ] = array( 'days' => 0, 'impr' => 0, 'clicks' => 0, 'pos_x_impr' => 0.0 );
	}
	return $out;
}

/**
 * The scorer's options for the rule types, read from the rows already stored (no provider is called, and nothing is asked
 * for again). Each reader says "not evaluated" when its rows are not there after the item was done, so the scorer says
 * "too little data" rather than reading absence as a fix. The done day is the day before the before-window ends, plus one.
 *
 * @param string $type    The recommendation type.
 * @param string $target  The page path, the term, or the item's group.
 * @param array  $wins    insightweb_rec_check_windows() result.
 * @param int    $done_at Unix time the item was marked done.
 * @return array<string, mixed> The scorer's opts for this type.
 */
function insightweb_rec_check_opts( string $type, string $target, array $wins, int $done_at ): array {
	global $wpdb;
	if ( ! function_exists( 'insightweb_si_ready' ) || ! insightweb_si_ready() ) {
		return array( 'evaluated' => false );
	}
	$a        = $wins['after'];
	$o        = insightweb_si_table( 'obs' );
	$done_day = ( new DateTimeImmutable( (string) $wins['before']['to'] ) )->modify( '+1 day' )->format( 'Y-m-d' );
	switch ( $type ) {
		case 'gap':
			$site = insightweb_rec_window_sums( 'q', $a );
			$term = insightweb_rec_window_sums( 'q', $a, ' AND txt = %s', array( $target ) );
			return insightweb_rec_check_read_gap( (int) $site['days'], (int) $term['impr'] );

		case 'not-indexed':
			$row = null;
			if ( '/' === substr( $target, 0, 1 ) ) {
				$r = $wpdb->get_row( $wpdb->prepare( "SELECT value, fetched FROM %i WHERE src = 'inspect' AND metric = 'index' AND period = 'state' AND page = %s LIMIT 1", $o, $target ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				if ( is_array( $r ) ) {
					$row = array( 'value' => (float) $r['value'], 'fetched' => insightweb_rec_unix( (string) $r['fetched'] ) );
				}
			}
			return insightweb_rec_check_read_not_indexed( $target, $row, $done_at );

		case 'crawler-access':
			$runs = array();
			foreach ( array( 'insightweb_crawl_inside' => 'server', 'insightweb_crawl_outside' => 'outside' ) as $opt => $runner ) {
				if ( ! function_exists( 'insightweb_si_crawl_last' ) ) {
					break;
				}
				$run = insightweb_si_crawl_last( $opt );
				if ( empty( $run ) ) {
					continue;
				}
				$checks = array();
				foreach ( (array) ( $run['checks'] ?? array() ) as $c ) {
					$c['path']     = function_exists( 'insightweb_rec_path' ) ? insightweb_rec_path( (string) ( $c['url'] ?? '' ) ) : '';
					$c['expected'] = function_exists( 'insightweb_si_crawl_expected' ) ? insightweb_si_crawl_expected( $run + array( 'runner' => $runner ), $c ) : false;
					$checks[]      = $c;
				}
				$runs[] = array( 'at' => (int) ( $run['at'] ?? 0 ), 'checks' => $checks );
			}
			return insightweb_rec_check_read_crawl( $runs, $target, $done_at );

		case 'bing-crawl':
			$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT metric, d, value FROM %i WHERE src = 'bing' AND period = 'day' AND page = '' AND kw_id = 0 AND metric IN ('code-4xx', 'code-5xx', 'robots-blocked') AND d BETWEEN %s AND %s", $o, $a['from'], $a['to'] ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			return insightweb_rec_check_read_bing( $rows, $a['from'], $a['to'] );

		case 'clarity-flag':
			$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT metric, d, value FROM %i WHERE src = 'clarity' AND page = %s AND kw_id = 0 AND period = 'day' AND d BETWEEN %s AND %s", $o, $target, $done_day, $a['to'] ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			return insightweb_rec_check_read_clarity( $rows, $done_day, $a['to'] );

		case 'pagespeed-flag':
			$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT metric, d, value FROM %i WHERE src = 'psi' AND page = %s AND period = 'day' AND metric IN ('flag', 'score-mobile') AND d BETWEEN %s AND %s", $o, $target, $done_day, $a['to'] ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			return insightweb_rec_check_read_psi( $rows, $done_day, $a['to'] );
	}
	return array( 'evaluated' => false );
}

/**
 * Set a recommendation's state. Done keeps today's figures and starts a round; rejected keeps the reason; open puts it
 * back (the entry stays, with the change in its history). Returns whether it changed.
 *
 * @param string $id     Recommendation id.
 * @param string $state  open, done or rejected.
 * @param string $reason A key of insightweb_rec_reasons() (rejected only).
 */
function insightweb_rec_set( string $id, string $state, string $reason = '' ): bool {
	if ( ! insightweb_rec_ensure() ) {
		return false;
	}
	if ( 'open' === $state ) {
		return insightweb_rec_put_back( $id );
	}
	if ( ! in_array( $state, array( 'done', 'rejected' ), true ) ) {
		return false;
	}
	if ( ! insightweb_rec_issue( $id ) ) {
		$rec = null;
		foreach ( insightweb_recommendations( INSIGHTWEB_REC_SCAN ) as $r ) {
			if ( $r['id'] === $id ) {
				$rec = $r;
				break;
			}
		}
		if ( ! $rec || '' === insightweb_rec_upsert_issue( $rec ) ) {
			return false;
		}
	}
	return insightweb_rec_set_state( $id, $state, array( 'reason' => $reason ) );
}

/** Check every done recommendation whose waiting time is over. Returns the number checked. The daily job calls insightweb_rec_run_checks() itself; opening the tab no longer runs a check. */
function insightweb_rec_check_due(): int {
	if ( ! insightweb_rec_ready() ) {
		return 0; // Reads only until the records exist; the migration makes them.
	}
	return insightweb_rec_run_checks( time(), insightweb_rec_check_wait_days() );
}
// The daily job (includes/cron/rec-daily.php) stores the attempt, then brings held issues back on their review date and
// runs the check, in that order. Nothing else runs them on the daily schedule.

/** The Opportunity Intelligence keys an engine item may carry (the rule builder sets them when it has the evidence). */
function insightweb_rec_oi_keys(): array {
	return array( 'trigger', 'context', 'pattern', 'interpretation', 'counter_signals', 'evidence_state', 'recommended_action', 'hold_reason', 'verification_plan' );
}

/**
 * The Opportunity Intelligence part of an engine item, stored with each observation. The rules' decision is kept as
 * rule_decision: it is the rules' own choice, never the owner's. Keys the item does not carry are left out (pure).
 *
 * @param array $item Engine item.
 * @return array
 */
function insightweb_rec_oi_of( array $item ): array {
	$out = array();
	foreach ( insightweb_rec_oi_keys() as $k ) {
		if ( array_key_exists( $k, $item ) ) {
			$out[ $k ] = $item[ $k ];
		}
	}
	if ( array_key_exists( 'decision', $item ) ) {
		$out['rule_decision'] = (string) $item['decision'];
	}
	return $out;
}

/** The engine sources the rules need: every source named in the rule registry (pure). */
function insightweb_rec_needed_sources(): array {
	$out = array();
	foreach ( insightweb_rec_registry() as $rule ) {
		foreach ( (array) ( $rule['sources'] ?? array() ) as $s ) {
			$out[ (string) $s ] = true;
		}
	}
	return array_keys( $out );
}

/**
 * Engine source => fresh, from the raw source states of the sources feed. A bare state (no fresh key) counts as fresh.
 * Two raw sources that map to one engine source (crawl_inside, crawl_outside) are combined by insightweb_rec_crawler_access() (pure).
 *
 * @param array $raw Raw source key => state string or array with state and fresh.
 * @return array<string,bool>
 */
function insightweb_rec_daily_fresh_map( array $raw ): array {
	$map = array(
		'gsc'         => 'search_console',
		'inspect'     => 'url_inspection',
		'crawl_inside'  => 'crawler_access',
		'crawl_outside' => 'crawler_access',
		'bing_crawl'  => 'bing_crawl',
		'bing_kw'     => 'volume',
		'clarity'     => 'clarity',
		'psi'         => 'pagespeed',
		'rising'      => 'rising',
		'redirects'   => 'redirects',
	);
	$out = array();
	foreach ( $raw as $key => $v ) {
		if ( ! isset( $map[ $key ] ) || 'crawler_access' === $map[ $key ] ) {
			continue; // crawler access combines its two checks in one helper, below
		}
		$engine         = $map[ $key ];
		$fresh          = is_array( $v ) ? (bool) ( $v['fresh'] ?? true ) : true;
		$out[ $engine ] = ( $out[ $engine ] ?? true ) && $fresh;
	}
	$crawl = insightweb_rec_crawler_access( $raw );
	if ( null !== $crawl ) {
		$out['crawler_access'] = $crawl['fresh'];
	}
	return $out;
}

/**
 * Whether one source lets a rule be judged today: stopped (not installed, switched off, never connected), or ok and
 * fresh (pure). A source the owner never connected is a choice, like switched off: its rule runs with no items, so its
 * old issues expire once, and the run is not partial for it every day.
 *
 * @param string $src    Engine source.
 * @param array  $states Engine source => engine state.
 * @param array  $fresh  Engine source => bool.
 */
function insightweb_rec_source_judged( string $src, array $states, array $fresh ): bool {
	$state = (string) ( $states[ $src ] ?? 'not_yet' );
	if ( in_array( $state, array( 'not_installed', 'switched_off', 'not_connected' ), true ) ) {
		return true;
	}
	return 'ok' === $state && ! empty( $fresh[ $src ] );
}

/**
 * Which rules a run can judge (pure): a rule is evaluated when each source it names is not installed, switched off, not
 * connected, or ok and fresh. A rule with a stopped source runs with no items, so its old open issues expire once; a rule with a
 * failed, late or missing source is not judged, so its open issues stay and are flagged "not evaluated".
 *
 * @param array $states   Engine source => engine state (insightweb_rec_norm_states()).
 * @param array $fresh    Engine source => bool (insightweb_rec_daily_fresh_map()).
 * @param array $registry The rule registry (insightweb_rec_registry()).
 * @return array<string,bool> Rule id => evaluated, in the registry's order.
 */
function insightweb_rec_rule_eval( array $states, array $fresh, array $registry ): array {
	$out = array();
	foreach ( $registry as $rule => $def ) {
		$ok = true;
		foreach ( (array) ( $def['sources'] ?? array() ) as $src ) {
			if ( ! insightweb_rec_source_judged( (string) $src, $states, $fresh ) ) {
				$ok = false;
				break;
			}
		}
		$out[ (string) $rule ] = $ok;
	}
	return $out;
}

/**
 * The status of an attempt (pure): complete when every source the rules need is ok and fresh (or stopped); partial when
 * some are not, so the rules that read only working sources can still be judged; failed whenever Search Console is not
 * ok and fresh (a site with no Search Console, too).
 *
 * @param array    $states Engine source => engine state (insightweb_rec_norm_states()).
 * @param array    $fresh  Engine source => bool (insightweb_rec_daily_fresh_map()).
 * @param string[] $needed Sources the rules need (insightweb_rec_needed_sources()).
 * @return string complete, partial or failed.
 */
function insightweb_rec_attempt_status( array $states, array $fresh, array $needed ): string {
	$all = true;
	foreach ( $needed as $src ) {
		if ( ! insightweb_rec_source_judged( (string) $src, $states, $fresh ) ) {
			$all = false;
			break;
		}
	}
	// Search Console carries every ranked rule: without it working and fresh no attempt is accepted.
	if ( 'ok' !== (string) ( $states['search_console'] ?? 'not_yet' ) || empty( $fresh['search_console'] ) ) {
		return 'failed';
	}
	return $all ? 'complete' : 'partial';
}

/** The option that keeps, per attempt, which rules the run judged and how many items the quota cut per rule. */
const INSIGHTWEB_REC_ATTEMPT_RULES_OPTION = 'insightweb_rec_attempt_rules';

/** How many attempts the per-rule option keeps; the oldest go first. */
const INSIGHTWEB_REC_ATTEMPT_RULES_KEEP = 60;

/**
 * Add one attempt's per-rule map to the kept list (pure). Writing an attempt that is already there replaces it and makes
 * it the latest; the list keeps the latest $keep attempts, the oldest pruned.
 *
 * @param array  $log   Attempt id => array( rules => rule id => bool, cut => rule id => int ).
 * @param string $aid   Attempt id.
 * @param array  $rules Rule id => evaluated.
 * @param array  $cut   Rule id => items the quota left out.
 * @param int    $keep  How many attempts to keep.
 * @param array  $extra What the screen says about the run: why (engine source => state that stopped a rule) and
 *                      per_rule (the quota).
 * @return array The list, oldest first.
 */
function insightweb_rec_attempt_rules_add( array $log, string $aid, array $rules, array $cut, int $keep = INSIGHTWEB_REC_ATTEMPT_RULES_KEEP, array $extra = array() ): array {
	unset( $log[ $aid ] );
	$log[ $aid ] = array(
		'rules' => array_map( 'boolval', $rules ),
		'cut'   => array_map( 'intval', array_filter( $cut ) ),
	) + array_intersect_key( $extra, array_flip( array( 'why', 'per_rule' ) ) );
	return array_slice( $log, -max( 1, $keep ), null, true );
}

/** The kept per-rule map of one attempt; rules, cut and why are empty and per_rule 0 when it is not kept. */
function insightweb_rec_attempt_rules( string $aid ): array {
	$log = function_exists( 'get_option' ) ? get_option( INSIGHTWEB_REC_ATTEMPT_RULES_OPTION, array() ) : array();
	$e   = is_array( $log ) && isset( $log[ $aid ] ) && is_array( $log[ $aid ] ) ? $log[ $aid ] : array();
	return array(
		'rules'    => (array) ( $e['rules'] ?? array() ),
		'cut'      => (array) ( $e['cut'] ?? array() ),
		'why'      => (array) ( $e['why'] ?? array() ),
		'per_rule' => (int) ( $e['per_rule'] ?? 0 ),
	);
}

/**
 * The sources that stop a rule today, each with the state that stops it (pure): late for ok but not fresh, else the
 * state itself (failed, not connected, no data yet).
 *
 * @param string[] $needed Sources the rules need.
 * @param array    $states Engine source => engine state.
 * @param array    $fresh  Engine source => bool.
 * @return array<string,string>
 */
function insightweb_rec_source_why( array $needed, array $states, array $fresh ): array {
	$out = array();
	foreach ( $needed as $src ) {
		if ( insightweb_rec_source_judged( (string) $src, $states, $fresh ) ) {
			continue;
		}
		$state             = (string) ( $states[ $src ] ?? 'not_yet' );
		$out[ (string) $src ] = 'ok' === $state ? 'late' : $state;
	}
	return $out;
}

/** The track record: counts per result, overall and per type. */
function insightweb_rec_record(): array {
	$out = array(
		'all'  => array(
			'helped'  => 0,
			'same'    => 0,
			'worse'   => 0,
			'unclear' => 0, // too little data to tell: its own number, never counted as helped
		),
		'type' => array(),
	);
	foreach ( insightweb_rec_log() as $e ) {
		$r = (string) ( $e['result'] ?? '' );
		if ( isset( $out['all'][ $r ] ) ) {
			++$out['all'][ $r ];
			$t = (string) ( $e['type'] ?? '' );
			$out['type'][ $t ][ $r ] = ( $out['type'][ $t ][ $r ] ?? 0 ) + 1;
		}
	}
	return $out;
}

/** The open recommendations: the current list without the ones in the log (done, checked, rejected and deferred). */
function insightweb_rec_open( int $limit = 50 ): array {
	$log = insightweb_rec_log();
	return array_slice( array_values( array_filter( insightweb_recommendations( INSIGHTWEB_REC_SCAN ), fn( $r ) => ! isset( $log[ $r['id'] ] ) ) ), 0, max( 1, $limit ) );
}

add_action(
	'admin_post_insightweb_rec',
	function () {
		check_admin_referer( 'insightweb_rec' );
		if ( ! current_user_can( function_exists( 'insightweb_si_cap' ) ? insightweb_si_cap() : 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'insightweb' ), '', array( 'response' => 403 ) );
		}
		$id    = isset( $_POST['rec'] ) ? preg_replace( '/[^a-f0-9]/', '', sanitize_text_field( wp_unslash( $_POST['rec'] ) ) ) : '';
		$state = isset( $_POST['state'] ) ? sanitize_key( wp_unslash( $_POST['state'] ) ) : '';
		$why   = isset( $_POST['reason'] ) ? sanitize_key( wp_unslash( $_POST['reason'] ) ) : '';
		$view  = isset( $_POST['view'] ) ? sanitize_key( wp_unslash( $_POST['view'] ) ) : '';
		$ok    = '' !== $id && insightweb_rec_set( $id, $state, $why );
		$args  = array( 'rec_saved' => $ok ? $state : 'none' );
		if ( '' !== $view ) {
			$args['view'] = $view;
		}
		wp_safe_redirect( add_query_arg( $args, insightweb_si_url( 'recommendations' ) ) );
		exit;
	}
);
