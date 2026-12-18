<?php
/**
 * Acceptance cases for the real-conflict rule (B8, rule set 2), one per condition the rule detects. Each condition has a
 * seeded case that must be reported and a near miss that must not:
 *
 * 1. Click floor: 20 clicks in the window fire; 19 do not.
 * 2. Split: the leader holds 65% of the clicks and fires; 66% does not.
 * 3. Lead changes: two changes of the leader fire; one change does not.
 * 4. Head term: titles that both hold the query's head words fire; a title that lacks one does not.
 * 5. No conflict: one address with all the clicks is no item at all (the rule returns null).
 *
 * Pure: the caller passes clicks, daily leaders and titles, as the feed does (insightweb_rec_feed_query_pages()).
 * Usage: php plugins/insightweb/tests/real-conflict-acceptance-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
function __( $s, $d = '' ) { return $s; }
require dirname( __DIR__ ) . '/includes/functions/rec-conflicts.php';

$fail = 0;
function rca_chk( $ok, $what ) {
	global $fail;
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n";
	if ( ! $ok ) {
		++$fail;
	}
}

$query  = 'running shoes';
$titles = array( '/a/' => 'Best Running Shoes', '/b/' => 'Running Shoes Guide' );
// Two leader changes across three days with rows; the day totals match the clicks given to each case.
$swap = array(
	'2026-12-01' => array( '/a/' => 10, '/b/' => 5 ),
	'2026-12-02' => array( '/a/' => 3, '/b/' => 12 ),
	'2026-12-03' => array( '/a/' => 8, '/b/' => 7 ),
);
// One change only: the leader is /a/ on every day that has rows.
$steady = array(
	'2026-12-01' => array( '/a/' => 10, '/b/' => 5 ),
	'2026-12-02' => array( '/a/' => 9, '/b/' => 4 ),
	'2026-12-03' => array( '/a/' => 12, '/b/' => 2 ),
);

// 1. Click floor. 20 clicks in total: report. 19: near miss.
rca_chk( is_array( insightweb_rec_real_conflict( $query, array( '/a/' => 12, '/b/' => 8 ), $swap, $titles ) ), 'click floor: 20 clicks in the window are reported' );
rca_chk( null === insightweb_rec_real_conflict( $query, array( '/a/' => 11, '/b/' => 8 ), $swap, $titles ), 'click floor: 19 clicks are a near miss, not reported' );

// 2. Split. The leader with exactly 65% is reported; with 66% it is a near miss (a single page holding most clicks is no conflict).
rca_chk( is_array( insightweb_rec_real_conflict( $query, array( '/a/' => 65, '/b/' => 35 ), $swap, $titles ) ), 'split: leader at 65% is reported' );
rca_chk( null === insightweb_rec_real_conflict( $query, array( '/a/' => 66, '/b/' => 34 ), $swap, $titles ), 'split: leader at 66% is a near miss, not reported' );

// 3. Lead changes. Two changes fire; one change does not.
$hit = insightweb_rec_real_conflict( $query, array( '/a/' => 40, '/b/' => 30 ), $swap, $titles );
rca_chk( is_array( $hit ) && 2 === $hit['changes'], 'lead changes: two changes of the leader are reported' );
rca_chk( null === insightweb_rec_real_conflict( $query, array( '/a/' => 40, '/b/' => 30 ), $steady, $titles ), 'lead changes: one leader throughout is a near miss, not reported' );

// 4. Head term. Both titles hold the head words: reported. One title lacks a head word: near miss.
rca_chk( is_array( insightweb_rec_real_conflict( $query, array( '/a/' => 40, '/b/' => 30 ), $swap, $titles ) ), 'head term: both titles hold the head words, reported' );
rca_chk( null === insightweb_rec_real_conflict( $query, array( '/a/' => 40, '/b/' => 30 ), $swap, array( '/a/' => 'Best Running Shoes', '/b/' => 'Kitchen Knives Guide' ) ), 'head term: a title without the head words is a near miss, not reported' );

// 5. No conflict. One address holds all the clicks, so there is no split: no item.
rca_chk( null === insightweb_rec_real_conflict( $query, array( '/a/' => 50 ), $swap, $titles ), 'no conflict: one address with all the clicks gives no item' );
rca_chk( null === insightweb_rec_real_conflict( $query, array(), $swap, $titles ), 'no conflict: no clicks gives no item' );

echo $fail ? "$fail failed\n" : "All passed\n";
exit( $fail ? 1 : 0 );
