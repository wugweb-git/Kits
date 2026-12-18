<?php
/**
 * The carry-over on a WordPress install (bug 12 follow-up): when a rule-set 2 run creates intended:<section>, the owner's
 * state on unknown:<section> is carried to it (includes/db/rec-store.php, insightweb_rec_upsert_issue()). The case reproduces
 * the test session's upgrade check: a version 1 run, owner decisions, then a version 2 run.
 *
 * RUN ON A THROWAWAY INSTALL ONLY. It clears and writes the insightweb_rec_* tables and options:
 *   wp --path=/path/to/throwaway eval-file plugins/insightweb/tests/bug-intended-carry-wp-test.php
 *
 * It proves: the intended item for a rejected unknown page is rejected with its reason; the held one is held with its hold
 * reason and review date; the done one is done; the open undecided one is new and open, and its old row closes as before;
 * the old rows are not changed by the carry; the carry happens once, so a later owner change on the new item is kept.
 *
 * @package insightweb
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput, WordPress.DB, PluginCheck.Security.DirectDB -- a command-line test runner.

if ( ! defined( 'ABSPATH' ) || ! function_exists( 'add_filter' ) ) {
	fwrite( STDERR, "Run with wp eval-file, on a throwaway install.\n" );
	exit( 1 );
}

$fail = 0;
$ok   = function ( $cond, $name ) use ( &$fail ) {
	echo ( $cond ? 'ok   ' : 'FAIL ' ) . $name . "\n";
	if ( ! $cond ) {
		++$fail;
	}
};

global $wpdb;
insightweb_si_install();
foreach ( array( 'rec_links', 'rec_history', 'rec_observations', 'rec_attempts', 'rec_issues' ) as $t ) {
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', insightweb_si_table( $t ) ) );
}
delete_option( INSIGHTWEB_REC_STORE_OPTION );

$issues = insightweb_rec_table( 'issues' );
$hist   = insightweb_rec_table( 'history' );

/** The not-indexed group item for a key (unknown:<section> or intended:<section>), as the builder makes it. */
$group = function ( string $key, string $place, int $rv ) {
	return array(
		'id'          => insightweb_rec_id( 'not-indexed', $key ),
		'rule_version' => $rv,
		'type'        => 'not-indexed',
		'cohort'      => 'REC-C4',
		'target'      => $key,
		'group_key'   => $key,
		'title'       => 'Group ' . $key,
		'detail'      => 'd',
		'place'       => $place,
		'impact'      => null,
		'impact_kind' => 'indexing',
		'confidence'  => 1.0,
		'rule_id'     => 'not-indexed',
		'sources'     => array( 'url_inspection' ),
		'fix_tier'    => 1,
		'severity'    => 'high',
		'index_class' => strstr( $key, ':', true ),
	);
};

/** Every issue row, raw, as JSON lines (for the report). */
$dump = function () use ( $wpdb, $issues ) {
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, target, state, decision, reason, hold_reason, review_date, place, rule_version, state_at FROM %i ORDER BY target', $issues ), ARRAY_A );
	return $rows;
};
$by_target = function ( array $rows, string $target ) {
	foreach ( $rows as $r ) {
		if ( $r['target'] === $target ) {
			return $r;
		}
	}
	return null;
};

// Version 1: four unknown groups, one per section.
$v1 = array(
	$group( 'unknown:thank-you', 'fix_first', 1 ),
	$group( 'unknown:nx-held', 'fix_first', 1 ),
	$group( 'unknown:nx-done', 'fix_first', 1 ),
	$group( 'unknown:nx-open', 'fix_first', 1 ),
);
insightweb_rec_store_attempt( 'v1:2026-12-15', $v1, 'complete', 1, time() - 100 );

// Owner decisions: thank-you rejected as already done; the held one on hold with a reason and a review date; one done;
// one left open and undecided.
$ok( insightweb_rec_set_state( insightweb_rec_id( 'not-indexed', 'unknown:thank-you' ), 'rejected', array( 'reason' => 'already-done' ) ), 'the thank-you page is rejected as already done' );
$ok( insightweb_rec_set_decision( insightweb_rec_id( 'not-indexed', 'unknown:nx-held' ), 'hold', array( 'hold_reason' => 'Noindex on purpose: members only', 'review' => '2027-02-01' ) ), 'the no-index page is held with a reason and a review date' );
$ok( insightweb_rec_set_state( insightweb_rec_id( 'not-indexed', 'unknown:nx-done' ), 'done', array( 'what' => 'Added a canonical' ) ), 'one page is marked done' );

$before = $dump();

// Version 2: the same sections are now intended (left out on purpose), plus the open one as intended too.
$v2 = array(
	$group( 'intended:thank-you', 'investigate', 2 ),
	$group( 'intended:nx-held', 'investigate', 2 ),
	$group( 'intended:nx-done', 'investigate', 2 ),
	$group( 'intended:nx-open', 'investigate', 2 ),
);
insightweb_rec_store_attempt( 'v2:2026-12-16', $v2, 'complete', 2, time() - 50 );

$after = $dump();
echo "--- before (v1 run, owner decisions)\n";
foreach ( $before as $r ) {
	echo json_encode( $r ) . "\n";
}
echo "--- after (v2 run)\n";
foreach ( $after as $r ) {
	echo json_encode( $r ) . "\n";
}

$in_ty = $by_target( $after, 'intended:thank-you' );
$in_nh = $by_target( $after, 'intended:nx-held' );
$in_nd = $by_target( $after, 'intended:nx-done' );
$in_no = $by_target( $after, 'intended:nx-open' );

$ok( is_array( $in_ty ) && 'rejected' === $in_ty['state'] && 'already-done' === $in_ty['reason'] && 'none' === $in_ty['decision'], 'intended:thank-you is rejected as already done (carried)' );
$ok( is_array( $in_nh ) && 'deferred' === $in_nh['state'] && 'hold' === $in_nh['decision'] && 'Noindex on purpose: members only' === $in_nh['hold_reason'] && '2027-02-01' === $in_nh['review_date'], 'intended:nx-held is held with its reason and review date (carried)' );
$ok( is_array( $in_nd ) && 'done' === $in_nd['state'], 'intended:nx-done is done (carried)' );
$ok( is_array( $in_no ) && 'open' === $in_no['state'] && 'none' === $in_no['decision'] && 'investigate' === $in_no['place'], 'intended:nx-open is new, open and undecided, as before' );

// The carry is written once, as a history line that names the old item and the date.
$carried = $wpdb->get_results( $wpdb->prepare( "SELECT issue_id, note FROM %i WHERE kind = 'carried'", $hist ), ARRAY_A );
$ok( 3 === count( $carried ), 'three history lines record the carry (thank-you, held, done)' );
$ty_id   = (string) ( $in_ty['id'] ?? '' );
$ty_line = '';
foreach ( $carried as $c ) {
	if ( $c['issue_id'] === $ty_id ) {
		$ty_line = (string) $c['note'];
	}
}
$ok( false !== strpos( $ty_line, 'unknown:thank-you' ) && false !== strpos( $ty_line, insightweb_rec_id( 'not-indexed', 'unknown:thank-you' ) ), 'the carry line names the old unknown item and its id' );
$ok( 1 === preg_match( '/\d{4}-\d{2}-\d{2}/', $ty_line ), 'the carry line says when it was carried (a date)' );
$ok( ! in_array( $in_no['id'], array_column( $carried, 'issue_id' ), true ), 'the open undecided item has no carry line' );

// Old rows: the rejected, held and done unknown rows are the same as before; the open one closes, as it did before.
$old_unchanged = true;
foreach ( array( 'unknown:thank-you', 'unknown:nx-held', 'unknown:nx-done' ) as $target ) {
	$b = $by_target( $before, $target );
	$a = $by_target( $after, $target );
	foreach ( array( 'state', 'decision', 'reason', 'hold_reason', 'review_date', 'place' ) as $k ) {
		if ( ( $b[ $k ] ?? null ) !== ( $a[ $k ] ?? null ) ) {
			$old_unchanged = false;
		}
	}
}
$ok( $old_unchanged, 'the old unknown rows (rejected, held, done) are unchanged by the carry' );
$ok( 'no-longer-applies' === ( $by_target( $after, 'unknown:nx-open' )['state'] ?? '' ), 'the old open undecided unknown row closes as no longer applies, as before' );

// Nothing else moves: eight rows now, the old ones kept.
$ok( 4 === count( $before ) && 8 === count( $after ), 'eight rows after the run: four old, four new' );

// The carry happens once: an owner change on the new held item is not overwritten by a later run.
$held_id = insightweb_rec_id( 'not-indexed', 'intended:nx-held' );
$ok( insightweb_rec_set_decision( $held_id, 'monitor', array( 'review' => '2027-03-01' ) ), 'the owner changes the carried held item to monitor' );
insightweb_rec_store_attempt( 'v2:2026-12-17', $v2, 'complete', 2, time() - 20 );
$held_now = $by_target( $dump(), 'intended:nx-held' );
$ok( 'monitor' === ( $held_now['decision'] ?? '' ) && '2027-03-01' === ( $held_now['review_date'] ?? '' ), 'a later run does not overwrite the owner change on the carried item' );
$carried_again = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE kind = 'carried' AND issue_id = %s", $hist, $held_id ) );
$ok( 1 === $carried_again, 'the carry line for the held item is written once' );

// Afterwards the material-reopen rule (bug 14) still applies to the carried item: a real change (a second source appears)
// reopens the rejected item, with a history line for it.
$v2b    = $v2;
$v2b[0]['sources'] = array( 'url_inspection', 'gsc' );
insightweb_rec_store_attempt( 'v2:2026-12-18', $v2b, 'complete', 2, time() - 10 );
$thank_now = $by_target( $dump(), 'intended:thank-you' );
$ok( 'open' === ( $thank_now['state'] ?? '' ) && 'none' === ( $thank_now['decision'] ?? '' ), 'a real material change reopens the carried rejected item (bug 14 rule)' );
$reopen_line = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE issue_id = %s AND reason = 'material'", $hist, (string) ( $in_ty['id'] ?? '' ) ) );
$ok( $reopen_line >= 1, 'the material reopen of the carried item has its own history line' );

echo $fail ? "$fail failed\n" : "All passed\n";
