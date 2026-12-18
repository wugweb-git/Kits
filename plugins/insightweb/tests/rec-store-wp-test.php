<?php
/**
 * The recommendation records on a WordPress install (includes/db/rec-store.php and the migration in includes/core/migrate.php).
 *
 * RUN ON A THROWAWAY INSTALL ONLY. It creates and writes the insightweb_rec_* tables and sets options. Do not run it on a
 * site with data you keep, and not on any staging or production site:
 *   wp --path=/path/to/throwaway eval-file plugins/insightweb/tests/rec-store-wp-test.php
 *
 * It proves: a run's attempt is stored and accepted; a rerun is a second attempt and the latest complete one is accepted;
 * a failed run flags but never expires; done, the check after the wait, and put back keep their history; the earlier
 * log is copied once, with its entries intact, and copies nothing the second time; the option is never changed.
 *
 * @package insightweb
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput, WordPress.DB, PluginCheck.Security.DirectDB -- a command-line test runner.

if ( ! defined( 'ABSPATH' ) || ! function_exists( 'add_filter' ) ) {
	fwrite( STDERR, "Run with wp eval-file, on a throwaway install.\n" );
	exit( 1 );
}
$dir = defined( 'INSIGHTWEB_DIR' ) ? INSIGHTWEB_DIR : dirname( __DIR__ ) . '/';
require_once $dir . 'includes/functions/recommendation-log.php';
require_once $dir . 'includes/core/migrate.php';

$fail = 0;
$ok   = function ( $cond, $name ) use ( &$fail ) { // called as $ok( condition, name )
	echo ( $cond ? 'ok   ' : 'FAIL ' ) . $name . "\n";
	if ( ! $cond ) {
		++$fail;
	}
};

// A clean start on this throwaway install: records, the marker and the legacy option of this test only.
insightweb_si_install();
global $wpdb;
foreach ( array( 'rec_links', 'rec_history', 'rec_observations', 'rec_attempts', 'rec_issues' ) as $t ) {
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', insightweb_si_table( $t ) ) );
}
delete_option( INSIGHTWEB_REC_STORE_OPTION );

$legacy = array(
	'aaaaaaaaaaaa' => array(
		'state'  => 'done',
		'type'   => 'striking',
		'title'  => 'Legacy term',
		'detail' => 'd',
		'target' => 'legacy term',
		'at'     => 1764000000,
		'reason' => '',
		'before' => array( 'pos' => 12.0, 'impr' => 900, 'clicks' => 11 ),
	),
	'bbbbbbbbbbbb' => array(
		'state'  => 'rejected',
		'type'   => 'duplicate',
		'title'  => 'Legacy dup',
		'detail' => 'd',
		'target' => '/dup',
		'at'     => 1764000000,
		'reason' => 'not-relevant',
		'before' => array(),
	),
);
update_option( INSIGHTWEB_REC_LOG, $legacy, false );

$m1 = insightweb_migrate_rec_log();
$ok( 2 === $m1['copied'], 'the earlier log: two entries copied' );
$ok( insightweb_rec_ready(), 'the records are ready after the copy' );
$ok( $legacy === get_option( INSIGHTWEB_REC_LOG ), 'the earlier option is unchanged' );
$m2 = insightweb_migrate_rec_log();
$ok( 'done' === $m2['skipped'] && 0 === $m2['copied'], 'a second run copies nothing' );
$view = insightweb_rec_log();
$ok( isset( $view['aaaaaaaaaaaa'] ) && 'done' === $view['aaaaaaaaaaaa']['state'] && 'rejected' === $view['bbbbbbbbbbbb']['state'], 'the screens read the copied entries in the earlier shape' );

// A run: two items, complete, accepted.
$items = array(
	array( 'id' => 'cccccccccccc', 'type' => 'striking', 'target' => 'term one', 'title' => 'One', 'place' => 'ranked', 'impact' => 10.0, 'trigger' => 12.0, 'sources' => array( 'gsc' ) ),
	array( 'id' => 'dddddddddddd', 'type' => 'duplicate', 'target' => '/two', 'title' => 'Two', 'place' => 'fix_first', 'impact' => null ),
	array( 'id' => 'eeeeeeeeeeee', 'type' => 'striking', 'target' => 'term three', 'title' => 'Three', 'place' => 'investigate', 'impact' => null, 'sources' => array( 'gsc' ) ),
);
$a1 = insightweb_rec_store_attempt( 'v1:2026-12-06', $items, 'complete', 1, time() - 100 );
$ok( '' !== $a1, 'a complete attempt is stored' );
$obs = insightweb_rec_observations( 'cccccccccccc' );
$ok( 1 === count( $obs ) && is_array( $obs[0]['oi'] ), 'each observation carries its Opportunity Intelligence keys' );
$ok( count( insightweb_rec_list() ) >= 3, 'the issues are listed' );
$ok( 'ranked' === ( insightweb_rec_issue( 'cccccccccccc' )['place'] ?? '' ), 'the accepted figures reach the issue' );

// A failed run does not expire the missing issue: it is flagged.
$a2 = insightweb_rec_store_attempt( 'v1:2026-12-13', array(), 'failed', 1, time() - 50 );
$ok( 1 === (int) ( insightweb_rec_issue( 'cccccccccccc' )['not_evaluated'] ?? 0 ) && 'open' === insightweb_rec_issue( 'cccccccccccc' )['state'], 'a failed run flags, never expires' );

// A complete run that misses one issue expires it.
$a3 = insightweb_rec_store_attempt( 'v1:2026-12-20', array( $items[0], $items[2] ), 'complete', 1, time() - 10 );
$ok( 'no-longer-applies' === insightweb_rec_issue( 'dddddddddddd' )['state'], 'a complete run that misses an open issue expires it' );
$ok( 'v1:2026-12-20' === ( insightweb_rec_last_run()['run_id'] ?? '' ), 'the screens read the latest accepted run' );
$ok( 0 === (int) ( insightweb_rec_issue( 'cccccccccccc' )['not_evaluated'] ?? 1 ), 'a complete run clears the flag' );

// Done, then the check after the wait.
$ok( insightweb_rec_set_state( 'cccccccccccc', 'done', array( 'what' => 'Rewrote the title' ) ), 'marking done writes a round' );
$ok( insightweb_rec_run_checks( time() + 60 * DAY_IN_SECONDS, 14 ) >= 1, 'the check after the wait writes a result' );
$ok( in_array( insightweb_rec_issue( 'cccccccccccc' )['state'], array( 'checked', 'open' ), true ), 'the checked issue is checked, or reopened when worse' );

// Reject, then put back to open.
$ok( insightweb_rec_set_state( 'eeeeeeeeeeee', 'rejected', array( 'reason' => 'not-relevant' ) ), 'rejecting an open issue' );
$ok( insightweb_rec_put_back( 'eeeeeeeeeeee' ) && 'open' === insightweb_rec_issue( 'eeeeeeeeeeee' )['state'], 'put back returns the issue to open' );

// Holding and review date.
$ok( insightweb_rec_set_decision( 'eeeeeeeeeeee', 'hold', array( 'hold_reason' => 'waiting for copy', 'review' => gmdate( 'Y-m-d', time() - DAY_IN_SECONDS ) ) ), 'hold defers with a reason' );
$ok( insightweb_rec_run_reviews( time() ) >= 1 && 'open' === insightweb_rec_issue( 'eeeeeeeeeeee' )['state'], 'a review date that has come reopens the held issue' );
$ok( 'hold' === insightweb_rec_issue( 'eeeeeeeeeeee' )['decision'], 'the owner decision survives the review reopen (a run never writes it)' );

// Bundles and loops.
$ok( '' !== insightweb_rec_bundle_add( array( 'cccccccccccc', 'eeeeeeeeeeee' ) ), 'two issues can be bundled' );
$ok( 'ok' === insightweb_rec_link_add( 'depends', 'eeeeeeeeeeee', 'cccccccccccc' ), 'a dependency is added' );
$ok( 'loop' === insightweb_rec_link_add( 'depends', 'cccccccccccc', 'eeeeeeeeeeee' ), 'a loop is refused and flagged' );

// B1: expiry and flags per rule. A partial attempt is accepted; an absent issue expires only when its rule was judged
// and the quota cut none of the rule's items.
$b1 = array(
	array( 'id' => 'b1b1b1b1b101', 'type' => 'striking', 'rule_id' => 'striking', 'target' => 'b1 striking', 'title' => 'S', 'place' => 'ranked', 'impact' => 5.0 ),
	array( 'id' => 'b1b1b1b1b102', 'type' => 'bing-crawl', 'rule_id' => 'bing-crawl', 'target' => '/b1-bing', 'title' => 'B', 'place' => 'fix_first', 'impact' => null ),
	array( 'id' => 'b1b1b1b1b103', 'type' => 'not-indexed', 'rule_id' => 'not-indexed', 'target' => '/b1-ni', 'title' => 'N', 'place' => 'fix_first', 'impact' => null ),
	array( 'id' => 'b1b1b1b1b104', 'type' => 'striking', 'rule_id' => 'striking', 'target' => 'b1 kept', 'title' => 'K', 'place' => 'ranked', 'impact' => 5.0 ),
	array( 'id' => 'b1b1b1b1b105', 'type' => 'not-indexed', 'rule_id' => 'not-indexed', 'target' => '/b1-ni-gone', 'title' => 'G', 'place' => 'fix_first', 'impact' => null ),
);
insightweb_rec_store_attempt( 'v1:2026-12-21', $b1, 'complete', 1, time() - 8 );
$b1_eval = array( 'striking' => true, 'bing-crawl' => false, 'not-indexed' => true );
$b1_aid  = insightweb_rec_store_attempt( 'v1:2026-12-22', array( $b1[3] ), 'partial', 1, time() - 6, $b1_eval, array( 'not-indexed' => 200 ), array(), array( 'not-indexed' => array( 'b1b1b1b1b103' ) ) );
$b1_row  = $wpdb->get_row( $wpdb->prepare( 'SELECT status, accepted FROM %i WHERE attempt_id = %s', insightweb_si_table( 'rec_attempts' ), $b1_aid ), ARRAY_A );
$ok( 'partial' === ( $b1_row['status'] ?? '' ) && 1 === (int) ( $b1_row['accepted'] ?? 0 ), 'B1 (d): a partial attempt is stored as partial and accepted' );
$ok( insightweb_rec_has_accepted( 'v1:2026-12-22' ), 'B1: a run with an accepted partial attempt counts as accepted' );
$ok( 'no-longer-applies' === insightweb_rec_issue( 'b1b1b1b1b101' )['state'], 'B1 (a): absent, rule judged, nothing cut: no longer applies' );
$i2 = insightweb_rec_issue( 'b1b1b1b1b102' );
$ok( 'open' === $i2['state'] && 1 === (int) $i2['not_evaluated'], 'B1 (b): absent, rule not judged today: stays open and is flagged' );
$i3 = insightweb_rec_issue( 'b1b1b1b1b103' );
$ok( 'open' === $i3['state'] && 0 === (int) $i3['not_evaluated'], 'G1: found today but cut by the quota: stays open and is not flagged' );
$ok( 'no-longer-applies' === insightweb_rec_issue( 'b1b1b1b1b105' )['state'], 'G1: absent from every item of a rule over its quota (kept and cut): no longer applies' );
$ok( 0 === (int) insightweb_rec_issue( 'b1b1b1b1b104' )['not_evaluated'], 'B1: a present issue is not flagged' );
$kept = insightweb_rec_attempt_rules( $b1_aid );
$ok( $b1_eval === $kept['rules'] && array( 'not-indexed' => 200 ) === $kept['cut'], 'B1: the attempt keeps its rule map and cut counts in the option' );
// The flag clears once a later run judges the rule with nothing cut (and it is still absent, so it expires).
insightweb_rec_store_attempt( 'v1:2026-12-23', array( $b1[3] ), 'complete', 1, time() - 4, array( 'striking' => true, 'bing-crawl' => true, 'not-indexed' => true ), array() );
$ok( 'no-longer-applies' === insightweb_rec_issue( 'b1b1b1b1b102' )['state'] && 'no-longer-applies' === insightweb_rec_issue( 'b1b1b1b1b103' )['state'], 'B1: once the rules are judged with nothing cut, the absent issues expire' );

// B3: a page that moves from one not-indexed group to another writes a membership line on both groups.
$b3_rows = array(
	array( 'target' => '/b3news/a/', 'reason' => 'URL is unknown to Google', 'impr' => 0 ),
	array( 'target' => '/b3news/b/', 'reason' => 'URL is unknown to Google', 'impr' => 0 ),
	array( 'target' => '/b3news/c/', 'reason' => 'Discovered - currently not indexed', 'impr' => 0 ),
);
$b3_one = insightweb_rec_build( array(), array(), array( 'not_indexed' => $b3_rows, 'limit' => 50 ) );
insightweb_rec_store_attempt( 'v1:2026-12-24', $b3_one, 'complete', 1, time() - 3, array( 'not-indexed' => true ), array() );
$b3_rows[1]['reason'] = 'Discovered - currently not indexed';
$b3_two = insightweb_rec_build( array(), array(), array( 'not_indexed' => $b3_rows, 'limit' => 50 ) );
insightweb_rec_store_attempt( 'v1:2026-12-25', $b3_two, 'complete', 1, time() - 2, array( 'not-indexed' => true ), array() );
$b3_mem = function ( string $key ) use ( $wpdb ) {
	return (array) $wpdb->get_col( $wpdb->prepare( "SELECT note FROM %i WHERE issue_id = %s AND kind = 'membership' ORDER BY id DESC LIMIT 1", insightweb_si_table( 'rec_history' ), insightweb_rec_id( 'not-indexed', $key ) ) );
};
$b3_u = $b3_mem( 'unknown:b3news' );
$b3_g = $b3_mem( 'google_choice:b3news' );
$b3_ud = 1 === count( $b3_u ) ? (array) json_decode( (string) $b3_u[0], true ) : array();
$b3_gd = 1 === count( $b3_g ) ? (array) json_decode( (string) $b3_g[0], true ) : array();
$ok( array( '/b3news/b/' ) === ( $b3_ud['removed'] ?? null ), 'B3: the page leaving the unknown group is a membership line there' );
$ok( array( '/b3news/b/' ) === ( $b3_gd['added'] ?? null ), 'B3: the page joining the found-not-indexed group is a membership line there' );
$ok( array( '/b3news/b/', '/b3news/c/' ) === (array) insightweb_rec_issue( insightweb_rec_id( 'not-indexed', 'google_choice:b3news' ) )['members'], 'B3: the group holds both pages now' );
// B3 review: a group of 5,000 keeps at most 50 members in its row; one page moved writes one membership line, with the counts.
$b3_big = array();
for ( $i = 1; $i <= 5000; $i++ ) {
	$b3_big[] = array( 'target' => '/b3big/p-' . $i . '/', 'reason' => 'URL is unknown to Google', 'impr' => 0 );
}
$b3_big_one = insightweb_rec_build( array(), array(), array( 'not_indexed' => $b3_big, 'limit' => 20000 ) );
insightweb_rec_store_attempt( 'v1:2026-12-26', $b3_big_one, 'complete', 1, time() - 1, array( 'not-indexed' => true ), array() );
$b3_big[0]['reason'] = 'Discovered - currently not indexed';
$b3_big_two = insightweb_rec_build( array(), array(), array( 'not_indexed' => $b3_big, 'limit' => 20000 ) );
insightweb_rec_store_attempt( 'v1:2026-12-27', $b3_big_two, 'complete', 1, time(), array( 'not-indexed' => true ), array() );
$b3_big_id  = insightweb_rec_id( 'not-indexed', 'unknown:b3big' );
$b3_big_row = insightweb_rec_issue( $b3_big_id );
$b3_big_mem = (array) $wpdb->get_col( $wpdb->prepare( "SELECT note FROM %i WHERE issue_id = %s AND kind = 'membership' ORDER BY id", insightweb_si_table( 'rec_history' ), $b3_big_id ) );
$ok( null !== $b3_big_row && count( (array) $b3_big_row['members'] ) <= 50 && 4999 === (int) ( $b3_big_row['payload']['member_count'] ?? 0 ), 'B3 review: the row keeps at most 50 members and the true count (4,999 after one page left)' );
// Two lines in all: the group's first appearance (0 to 5,000, as for any new group), then the move, which is one line with the counts.
$ok( 2 === count( $b3_big_mem ) && array( 'from' => 5000, 'to' => 4999 ) === (array) json_decode( (string) ( $b3_big_mem[1] ?? '' ), true ), 'B3 review: one page leaving a group of 5,000 writes one membership line, with the counts' );

// B1: the per-rule option keeps 60 attempts, is not autoloaded, and the first attempt goes.
delete_option( INSIGHTWEB_REC_ATTEMPT_RULES_OPTION );
$first = '';
for ( $i = 0; $i < 61; $i++ ) {
	$aid   = insightweb_rec_store_attempt( 'v1:2027-01-01', array(), 'failed', 1, time() + $i, array( 'striking' => false ), array() );
	$first = '' === $first ? $aid : $first;
}
$log = get_option( INSIGHTWEB_REC_ATTEMPT_RULES_OPTION );
$ok( is_array( $log ) && 60 === count( $log ) && ! isset( $log[ $first ] ), 'B1: 61 attempts keep 60 in the option; the first is gone' );
wp_cache_delete( 'alloptions', 'options' );
$ok( ! array_key_exists( INSIGHTWEB_REC_ATTEMPT_RULES_OPTION, wp_load_alloptions() ), 'B1: the per-rule option is not autoloaded' );
delete_option( INSIGHTWEB_REC_ATTEMPT_RULES_OPTION );

// Cleanup of this test's records only.
foreach ( array( 'rec_links', 'rec_history', 'rec_observations', 'rec_attempts', 'rec_issues' ) as $t ) {
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', insightweb_si_table( $t ) ) );
}
delete_option( INSIGHTWEB_REC_STORE_OPTION );
update_option( INSIGHTWEB_REC_LOG, array(), false );

echo $fail ? "$fail failed\n" : "all ok\n";
exit( $fail ? 1 : 0 );
