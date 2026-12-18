<?php
/**
 * The recommendation rules, without WordPress or a database (includes/functions/recommendation-log.php): ids, attempts,
 * lifecycle states and decisions, material change, expiry, staleness, loops, waiting, bundles, the check's result,
 * decode of a stored row, the engine item's columns, and the copy of the earlier log in both directions. A legacy entry
 * read back from its records must come out as it went in.
 *
 * Usage: php plugins/insightweb/tests/rec-store-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', '/' );
}
if ( ! defined( 'DAY_IN_SECONDS' ) ) {
	define( 'DAY_IN_SECONDS', 86400 );
}
if ( ! function_exists( '__' ) ) {
	function __( $s ) {
		return $s;
	}
}
if ( ! function_exists( 'add_action' ) ) {
	function add_action() {}
}
if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( $hook, $value ) {
		return $value;
	}
}
require_once __DIR__ . '/../includes/functions/rec-sources.php'; // defines the window constant, used by the stale check
require_once __DIR__ . '/../includes/functions/recommendation-log.php';

$rs_fail = 0;
function rs_chk( $ok, $what ) {
	global $rs_fail;
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n";
	$rs_fail += $ok ? 0 : 1;
}

// 1. Ids.
rs_chk( 12 === strlen( insightweb_rec_issue_id( 'striking', 'best term' ) ) && 1 === preg_match( '/^[a-f0-9]{12}$/', insightweb_rec_issue_id( 'striking', 'best term' ) ), 'an issue id is 12 hex characters' );
rs_chk( insightweb_rec_issue_id( 'striking', 'a' ) !== insightweb_rec_issue_id( 'low-ctr', 'a' ), 'the same target under two types is two issues' );
rs_chk( insightweb_rec_issue_id( 'dup', '/x' ) === insightweb_rec_item_id( array( 'type' => 'dup', 'target' => '/x' ) ), 'an item without an id gets the type and target id' );
rs_chk( 'abcdef012345' === insightweb_rec_item_id( array( 'id' => 'abcdef012345', 'type' => 'striking', 'target' => 't' ) ), 'an engine id of 12 hex is kept as it is' );
rs_chk( '' === insightweb_rec_item_id( array( 'id' => 'NOT-HEX', 'target' => 'x' ) ), 'an item with no type cannot get an id' );
rs_chk( 'v3:2026-12-06' === insightweb_rec_run_id( 3, '2026-12-06' ), 'the run id is the rule set version and the window end' );
$a1 = insightweb_rec_attempt_id( 'v3:2026-12-06', 1765000000 );
$a2 = insightweb_rec_attempt_id( 'v3:2026-12-06', 1765000000, 1 );
rs_chk( $a1 !== $a2 && 0 === strpos( $a1, 'v3:2026-12-06@' ), 'an attempt id is the run id and the time, and a second one in the same second differs' );
rs_chk( insightweb_rec_bundle_id( array( 'aaaaaaaaaaaa', 'bbbbbbbbbbbb' ) ) === insightweb_rec_bundle_id( array( 'bbbbbbbbbbbb', 'aaaaaaaaaaaa' ) ), 'a bundle id does not depend on the order of its members' );

// 2. Accepted attempt: the latest complete one per run id.
$att = array(
	array( 'attempt_id' => 'r1@100', 'run_id' => 'r1', 'status' => 'complete', 'ran_at' => 100 ),
	array( 'attempt_id' => 'r1@200', 'run_id' => 'r1', 'status' => 'failed', 'ran_at' => 200 ),
	array( 'attempt_id' => 'r1@300', 'run_id' => 'r1', 'status' => 'complete', 'ran_at' => 300 ),
	array( 'attempt_id' => 'r2@50', 'run_id' => 'r2', 'status' => 'failed', 'ran_at' => 50 ),
);
$acc = insightweb_rec_accepted_attempts( $att );
rs_chk( array( 'r1' => 'r1@300' ) === $acc, 'the latest complete attempt is accepted; a failed later one is not, and a run with none has none' );

// 3. Lifecycle moves.
rs_chk( insightweb_rec_can_move( 'open', 'done' ) && insightweb_rec_can_move( 'done', 'checked' ), 'open to done and done to checked are allowed' );
rs_chk( ! insightweb_rec_can_move( 'checked', 'done' ) && ! insightweb_rec_can_move( 'rejected', 'done' ), 'checked cannot go back to done, and rejected cannot go to done' );
rs_chk( insightweb_rec_can_move( 'rejected', 'open' ) && insightweb_rec_can_move( 'done', 'open' ) && insightweb_rec_can_move( 'checked', 'open' ), 'put back (open) is allowed from rejected, done and checked' );
rs_chk( insightweb_rec_can_move( 'no-longer-applies', 'open' ) && ! insightweb_rec_can_move( 'no-longer-applies', 'done' ), 'no longer applies only comes back to open' );
rs_chk( insightweb_rec_can_move( 'deferred', 'rejected' ) && ! insightweb_rec_can_move( 'deferred', 'checked' ), 'a deferred issue can be rejected, not checked' );

// 4. Decisions.
rs_chk( insightweb_rec_can_decide( 'open', 'act' ) && insightweb_rec_can_decide( 'deferred', 'monitor' ) && ! insightweb_rec_can_decide( 'done', 'act' ), 'decisions are set on open or deferred issues only' );
rs_chk( ! insightweb_rec_can_decide( 'open', 'maybe' ), 'an unknown decision is refused' );
rs_chk( 'deferred' === insightweb_rec_decision_moves_to( 'open', 'hold' ) && 'open' === insightweb_rec_decision_moves_to( 'deferred', 'act' ) && 'open' === insightweb_rec_decision_moves_to( 'open', 'monitor' ), 'hold defers, another decision reopens a deferred issue, the rest stay' );
rs_chk( gmdate( 'Y-m-d', 1765000000 + 28 * DAY_IN_SECONDS ) === insightweb_rec_default_review( 'monitor', 1765000000 ) && '' === insightweb_rec_default_review( 'act', 1765000000 ), 'monitor gets a review date one window ahead; act gets none' );

// 5. Material change.
$base = array( 'impact' => 100.0, 'trigger' => 5.0, 'evidence' => array( 'gsc' ) );
rs_chk( array() === insightweb_rec_material_change( $base, array( 'impact' => 110.0, 'trigger' => 5.0, 'evidence' => array( 'gsc' ) ), array( 3.5, 20.5 ) ), 'a 10% move in impact is not material' );
rs_chk( array( 'impact' ) === insightweb_rec_material_change( $base, array( 'impact' => 120.0, 'trigger' => 5.0, 'evidence' => array( 'gsc' ) ) ), 'a 20% move in impact is material' );
rs_chk( array( 'impact' ) === insightweb_rec_material_change( $base, array( 'impact' => 80.0, 'trigger' => 5.0, 'evidence' => array( 'gsc' ) ) ), 'a 20% fall in impact is material too' );
rs_chk( array( 'impact' ) === insightweb_rec_material_change( array( 'impact' => null, 'trigger' => null, 'evidence' => array() ), array( 'impact' => 10.0, 'trigger' => null, 'evidence' => array() ) ), 'an impact that can now be worked out is material' );
rs_chk( array( 'impact' ) === insightweb_rec_material_change( array( 'impact' => 0.0, 'trigger' => null, 'evidence' => array() ), array( 'impact' => 4.0, 'trigger' => null, 'evidence' => array() ) ), 'an impact from a known zero to a value is material' );
rs_chk( array( 'trigger' ) === insightweb_rec_material_change( array( 'impact' => 1.0, 'trigger' => 3.0, 'evidence' => array() ), array( 'impact' => 1.0, 'trigger' => 4.0, 'evidence' => array() ), array( 3.5, 20.5 ) ), 'a term moving into position 4 crosses the trigger' );
rs_chk( array() === insightweb_rec_material_change( array( 'impact' => 1.0, 'trigger' => 5.0, 'evidence' => array() ), array( 'impact' => 1.0, 'trigger' => 6.0, 'evidence' => array() ), array( 3.5, 20.5 ) ), 'a move inside the range does not cross' );
rs_chk( array( 'trigger' ) === insightweb_rec_material_change( array( 'impact' => 1.0, 'trigger' => 20.0, 'evidence' => array() ), array( 'impact' => 1.0, 'trigger' => 21.0, 'evidence' => array() ), array( 3.5, 20.5 ) ), 'a term leaving position 20 crosses the trigger' );
rs_chk( array( 'evidence' ) === insightweb_rec_material_change( array( 'impact' => 1.0, 'trigger' => null, 'evidence' => array( 'gsc' ) ), array( 'impact' => 1.0, 'trigger' => null, 'evidence' => array( 'gsc', 'clarity' ) ) ), 'a new source is new evidence' );
rs_chk( array() === insightweb_rec_material_change( array( 'impact' => 1.0, 'trigger' => null, 'evidence' => array( 'gsc', 'clarity' ) ), array( 'impact' => 1.0, 'trigger' => null, 'evidence' => array( 'clarity' ) ) ), 'a source that went away is not new evidence' );

// 6. Expiry, staleness.
rs_chk( 'keep' === insightweb_rec_expiry( true, 'failed' ) && 'no-longer-applies' === insightweb_rec_expiry( false, 'complete' ) && 'not-evaluated' === insightweb_rec_expiry( false, 'failed' ), 'found: keep; missing from a complete run: no longer applies; missing from a failed run: not evaluated' );
rs_chk( insightweb_rec_is_stale( 0, 1765000000 ) && ! insightweb_rec_is_stale( 1765000000 - 27 * DAY_IN_SECONDS, 1765000000 ) && insightweb_rec_is_stale( 1765000000 - 29 * DAY_IN_SECONDS, 1765000000 ), 'never run is stale; within 28 days is fresh; older is stale' );

// 7. Loops, waiting, bundles.
$edges = array( array( 'b', 'a' ), array( 'c', 'b' ) ); // b depends on a; c depends on b.
rs_chk( insightweb_rec_would_loop( $edges, 'a', 'c' ), 'a depending on c closes the loop a, c, b' );
rs_chk( insightweb_rec_would_loop( $edges, 'a', 'a' ), 'an issue depending on itself is a loop' );
rs_chk( ! insightweb_rec_would_loop( $edges, 'd', 'c' ), 'a new dependant with no path back is fine' );
rs_chk( array( 'a' ) === insightweb_rec_waiting_on( 'b', $edges, array( 'a' => 'open' ) ), 'an open prerequisite is waited on' );
rs_chk( array() === insightweb_rec_waiting_on( 'b', $edges, array( 'a' => 'rejected' ) ), 'a rejected prerequisite drops the wait' );
rs_chk( array() === insightweb_rec_waiting_on( 'b', $edges, array( 'a' => 'done' ) ), 'a done prerequisite is not waited on' );
rs_chk( array( 'a' ) === insightweb_rec_waiting_on( 'b', $edges, array( 'a' => 'deferred' ) ), 'a deferred prerequisite is waited on' );
rs_chk( insightweb_rec_bundle_done( array( 'done', 'checked' ) ) && ! insightweb_rec_bundle_done( array( 'done', 'open' ) ) && ! insightweb_rec_bundle_done( array() ), 'a bundle is done only when every member is done, and never when empty' );

// 8. The check and membership.
rs_chk( 'open' === insightweb_rec_after_check( 'worse' ) && 'checked' === insightweb_rec_after_check( 'helped' ) && 'checked' === insightweb_rec_after_check( 'same' ), 'a worse result reopens the issue; helped and same stay checked' );
rs_chk( array( 'added' => array( 'x' ), 'removed' => array( 'b' ) ) === insightweb_rec_membership_diff( array( 'a', 'b' ), array( 'a', 'x' ) ), 'membership change lists what a duplicate group gained and lost' );
rs_chk( 'helped' === insightweb_rec_verdict( 'duplicate', array( 'addresses' => 3 ), array( 'addresses' => 1 ) ), 'the verdict is unchanged for a duplicate group' );
rs_chk( array( 3.5, 20.5 ) === insightweb_rec_trigger_thresholds( 'striking' ) && array() === insightweb_rec_trigger_thresholds( 'low-ctr' ), 'the trigger thresholds are by type' );

// 8b. Review dates of held issues.
rs_chk( insightweb_rec_review_due( '2026-12-06', '2026-12-06' ) && insightweb_rec_review_due( '2026-12-05', '2026-12-06' ), 'a review date on or before today is due' );
rs_chk( ! insightweb_rec_review_due( '2026-12-07', '2026-12-06' ) && ! insightweb_rec_review_due( '', '2026-12-06' ) && ! insightweb_rec_review_due( 'soon', '2026-12-06' ), 'a later, empty or invalid review date is not due' );

// 9. Times.
$t = 1765000000;
rs_chk( $t === insightweb_rec_unix( insightweb_rec_mysql( $t ) ) && 0 === insightweb_rec_unix( null ), 'a stored time reads back to the same unix time (UTC)' );

// 10. A stored row decodes its JSON and keeps unknown keys.
$row = insightweb_rec_decode_row(
	array(
		'id'      => 'abcdef012345',
		'payload' => '{"title":"T","counter_signals":["ctr down"],"novel":{"k":1}}',
		'figures' => null,
		'decided' => '',
		'members' => '["a","b"]',
		'state_at' => '2026-12-06 10:00:00',
		'last_ran' => null,
	)
);
rs_chk( 'ctr down' === $row['payload']['counter_signals'][0] && 1 === $row['payload']['novel']['k'], 'a payload keeps keys the rules do not know' );
rs_chk( array() === $row['figures'] && array() === $row['decided'] && array( 'a', 'b' ) === $row['members'], 'empty JSON columns read as empty arrays; members decode' );
rs_chk( insightweb_rec_unix( '2026-12-06 10:00:00' ) === $row['state_at'] && 0 === $row['last_ran'], 'state time is unix; a missing run time is 0' );

// 11. Engine item to columns: identity and current figures, unknown keys go to the payload.
$item = array(
	'id'           => 'abcdef012345',
	'type'         => 'low-ctr',
	'cohort'       => 'REC-C2',
	'target'       => '/guide/',
	'title'        => 'Guide',
	'detail'       => 'Detail',
	'place'        => 'bogus',
	'impact'       => 12.5,
	'impact_kind'  => 'clicks',
	'confidence'   => 1.0,
	'ease'         => 1,
	'priority'     => 12.5,
	'rule_id'      => 'low-ctr',
	'rule_version' => 2,
	'sources'      => array( 'gsc' ),
	'pattern'      => 'ctr_down_engagement_up',
	'trigger'      => 0.012,
	'fix_tier'     => 'first',
	'na'           => array( 'clarity' ),
);
$cols = insightweb_rec_item_columns( $item );
rs_chk( 'ranked' === $cols['current']['place'] && 12.5 === $cols['current']['impact'] && 'low-ctr' === $cols['identity']['type'], 'an unknown place becomes ranked; identity and impact are read' );
rs_chk( 'first' === $cols['current']['payload']['fix_tier'] && array( 'clarity' ) === $cols['current']['payload']['na'], 'every engine key is kept in the payload' );
rs_chk( null === insightweb_rec_item_columns( array( 'type' => 'striking', 'target' => 'x' ) )['current']['impact'], 'an item with no impact keeps it unknown, not zero' );
rs_chk( 'striking' === insightweb_rec_item_columns( array( 'type' => 'striking', 'target' => str_repeat( 'x', 300 ) ) )['identity']['type'] && 191 === strlen( insightweb_rec_item_columns( array( 'target' => str_repeat( 'x', 300 ) ) )['identity']['target'] ), 'text is cut to its column width' );

// 12. Snapshot and explanation.
$snap = insightweb_rec_snapshot( array( 'impact' => 12.5, 'payload' => $item ) );
rs_chk( 12.5 === $snap['impact'] && 0.012 === $snap['trigger'] && array( 'gsc', 'pattern:ctr_down_engagement_up' ) === $snap['evidence'], 'the snapshot holds impact, trigger and the evidence keys' );
$ex = insightweb_rec_explanation( $item );
rs_chk( 28 === $ex['window_days'] && 'low-ctr' === $ex['rule_id'] && 2 === $ex['rule_version'] && array( 'gsc' ) === $ex['sources'], 'the explanation record keeps the window, the rule version and the sources' );

// 13. The earlier log, both ways.
$legacy_done_checked = array(
	'state'  => 'done',
	'type'   => 'striking',
	'title'  => 'Best term',
	'detail' => 'Detail',
	'target' => 'best term',
	'at'     => 1764000000,
	'reason' => '',
	'before' => array( 'pos' => 12.0, 'impr' => 900, 'clicks' => 11 ),
	'after'  => array( 'pos' => 9.5, 'impr' => 1000, 'clicks' => 30 ),
	'result' => 'helped',
	'checked' => 1764500000,
);
$m = insightweb_rec_from_legacy( 'abcdef012345', $legacy_done_checked );
rs_chk( 'checked' === $m['issue']['state'] && 'ranked' === $m['issue']['place'] && 'helped' === $m['history'][2]['result'], 'a checked entry becomes a checked issue with its round and check' );
rs_chk( array( 'state', 'round', 'check', 'state' ) === array_column( $m['history'], 'kind' ), 'the history of a checked entry runs open to done, round, check, done to checked' );
// Read back from its records, the entry must come out as it went in (the screens read this shape).
$round = array( 'at' => 1764000000, 'before' => $legacy_done_checked['before'] );
$check = array( 'at' => 1764500000, 'after' => $legacy_done_checked['after'], 'result' => 'helped' );
$back  = insightweb_rec_to_legacy( $m['issue'] + array( 'state' => 'checked', 'state_at' => 1764500000 ), $round, $check );
rs_chk( $legacy_done_checked === $back, 'a checked entry read back from its records is the same entry' );

$legacy_rej = array(
	'state'  => 'rejected',
	'type'   => 'duplicate',
	'title'  => 'Dup',
	'detail' => 'd',
	'target' => '/x',
	'at'     => 1764000000,
	'reason' => 'not-relevant',
	'before' => array(),
);
$mr   = insightweb_rec_from_legacy( '123456789abc', $legacy_rej );
$back = insightweb_rec_to_legacy( $mr['issue'] + array( 'state_at' => 1764000000 ), null, null );
rs_chk( 'fix_first' === $mr['issue']['place'] && 'rejected' === $mr['issue']['state'] && 'not-relevant' === $mr['issue']['reason'], 'a rejected duplicate is in fix first, rejected, with its reason' );
rs_chk( $legacy_rej === $back, 'a rejected entry read back is the same entry' );
rs_chk( null === insightweb_rec_to_legacy( array( 'state' => 'open', 'type' => 'striking' ), null, null ), 'an open issue is not in the earlier log, so the screens show it as open' );
rs_chk( null === insightweb_rec_to_legacy( array( 'state' => 'no-longer-applies' ), null, null ), 'a no longer applying issue is not in the earlier log' );
$deferred = insightweb_rec_to_legacy( array( 'state' => 'deferred', 'type' => 'striking', 'title' => 'x', 'detail' => '', 'target' => 'y', 'state_at' => 5, 'reason' => '' ), null, null );
rs_chk( 'deferred' === $deferred['state'] && 5 === $deferred['at'] && array() === $deferred['before'], 'a deferred issue shows as deferred, and is left out of the open list by the screens' );
$done_only = insightweb_rec_to_legacy( array( 'state' => 'done', 'type' => 'low-ctr', 'title' => 't', 'detail' => '', 'target' => '/a', 'state_at' => 7, 'reason' => '' ), null, null );
rs_chk( 'done' === $done_only['state'] && 7 === $done_only['at'] && ! isset( $done_only['result'] ), 'a done issue with no round yet still reads as done' );

// The migration keeps an entry's own extra keys and its legacy data in the payload.
$odd = array( 'state' => 'done', 'type' => 'striking', 'title' => 't', 'detail' => '', 'target' => 'x', 'at' => 9, 'extra' => 'kept' );
$mo  = insightweb_rec_from_legacy( 'aaaaaaaaaaaa', $odd );
rs_chk( 'kept' === $mo['issue']['payload']['legacy']['extra'], 'an earlier entry keeps its unknown keys in the payload, so nothing is lost' );

// Run on its own, or from tests/run.php (which keeps the count in $GLOBALS['iw_fail']).
if ( isset( $GLOBALS['iw_fail'] ) ) {
	$GLOBALS['iw_fail'] += $rs_fail;
	echo $rs_fail ? "$rs_fail failed (recommendation records)\n" : "recommendation records: all ok\n";
} else {
	echo $rs_fail ? "$rs_fail failed\n" : "all ok\n";
	exit( $rs_fail ? 1 : 0 );
}
