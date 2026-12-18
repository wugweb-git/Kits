<?php
/**
 * The daily check after "mark done" (B2), on a WordPress install with the recommendation records and Search Console rows.
 *
 * RUN ON A THROWAWAY INSTALL ONLY. It writes the insightweb_rec_* tables and daily rows into the obs table, for dates in 2026.
 * Run with wp eval-file on a throwaway install with InsightWeb active:
 *
 *   wp eval-file plugins/insightweb/tests/rec-check-wp-test.php
 *
 * It proves: a round is not checked before day 20 (even with data); on day 20 it is checked against equal windows and the
 * rest of the site, and a flat rest-of-site with a rising target reads helped; a result that is "too little data" leaves the
 * item checked; a round that already has a check (the 14-day rule's) is not judged again.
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
require_once $dir . 'includes/functions/rec-check.php';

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
$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE src = 'gsc' AND d BETWEEN '2026-01-01' AND '2026-12-31'", insightweb_si_table( 'obs' ) ) );

// One complete attempt with one low-CTR item, then done.
$target = '/directory/check-target/';
$item   = array( 'id' => 'ffffffffffff', 'type' => 'low-ctr', 'target' => $target, 'title' => 'Check target', 'place' => 'fix_first', 'impact' => null, 'sources' => array( 'gsc' ) );
insightweb_rec_store_attempt( 'v1:check', array( $item ), 'complete', 1, time() - 100 );
insightweb_rec_set_state( 'ffffffffffff', 'done', array( 'what' => 'Rewrote the title' ) );
$round = $wpdb->get_row( $wpdb->prepare( "SELECT id, at FROM %i WHERE issue_id = 'ffffffffffff' AND kind = 'round' ORDER BY id DESC LIMIT 1", insightweb_rec_table( 'history' ) ), ARRAY_A );
$at    = insightweb_rec_unix( (string) $round['at'] );
$due   = $at + insightweb_rec_check_wait_days() * DAY_IN_SECONDS;

// Not yet due: day 15 and day 19 check nothing, even with figures present.
$ok( 0 === insightweb_rec_run_checks( $at + 15 * DAY_IN_SECONDS, insightweb_rec_check_wait_days() ), 'day 15: not checked (due is day 20)' );
$ok( 0 === insightweb_rec_run_checks( $at + 19 * DAY_IN_SECONDS, insightweb_rec_check_wait_days() ), 'day 19: not checked, the after-window is not final yet' );

// Figures for the two windows: the target's click rate rises 4-fold; the rest of the site is flat.
$w   = insightweb_rec_check_windows( $at, insightweb_rec_check_days(), insightweb_rec_check_lag() );
$row = function ( $page, $d, $impr, $clicks ) use ( $wpdb ) {
	$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		insightweb_si_table( 'obs' ),
		array( 'kw_id' => 0, 'page' => $page, 'page_key' => md5( $page ), 'src' => 'gsc', 'metric' => 'p', 'period' => 'day', 'd' => $d, 'clicks' => $clicks, 'impr' => $impr, 'pos' => 5.0, 'fetched' => '2026-12-31 00:00:00' )
	);
};
foreach ( array( 'before', 'after' ) as $side ) {
	$from = new DateTimeImmutable( $w[ $side ]['from'] );
	for ( $i = 0; $i < 14; $i++ ) {
		$day = $from->modify( '+' . $i . ' days' )->format( 'Y-m-d' );
		$row( $target, $day, 72, 'before' === $side ? 1 : 4 );
		$row( '/other/', $day, 7000, 100 );
	}
}

// Day 20 reads the windows and judges the item: helped, with the rest of the site named in the note.
$checked = insightweb_rec_run_checks( $due, insightweb_rec_check_wait_days() );
$ok( $checked >= 1, 'day 20: the check runs' );
$ok( 'checked' === insightweb_rec_issue( 'ffffffffffff' )['state'], 'a helped check leaves the item checked' );
$hist = $wpdb->get_row( $wpdb->prepare( "SELECT result, note, after_json FROM %i WHERE issue_id = 'ffffffffffff' AND kind = 'check' ORDER BY id DESC LIMIT 1", insightweb_rec_table( 'history' ) ), ARRAY_A );
$ok( 'helped' === ( $hist['result'] ?? '' ), 'the stored result is helped' );
$ok( false !== stripos( (string) ( $hist['note'] ?? '' ), 'click rate' ) && false !== stripos( (string) ( $hist['note'] ?? '' ), 'rest of the site' ), 'the note names the click rate and the rest of the site' );
$after = json_decode( (string) ( $hist['after_json'] ?? '' ), true );
$ok( isset( $after['windows']['before']['from'], $after['target']['before'], $after['control']['after'] ), 'the check stores both windows and the summaries' );

// A round is judged once: a second run on a later day checks nothing for this round.
$ok( 0 === insightweb_rec_run_checks( $due + 10 * DAY_IN_SECONDS, insightweb_rec_check_wait_days() ), 'a later run does not judge the same round again' );

// "Too little data" leaves the item checked: a second item with no figures.
$item2 = array( 'id' => 'eeeeeeeeeeee', 'type' => 'low-ctr', 'target' => '/directory/no-data/', 'title' => 'No data', 'place' => 'fix_first', 'impact' => null, 'sources' => array( 'gsc' ) );
insightweb_rec_store_attempt( 'v1:check2', array( $item2 ), 'complete', 1, time() - 100 );
insightweb_rec_set_state( 'eeeeeeeeeeee', 'done', array( 'what' => 'Changed the page' ) );
$r2  = $wpdb->get_row( $wpdb->prepare( "SELECT at FROM %i WHERE issue_id = 'eeeeeeeeeeee' AND kind = 'round' ORDER BY id DESC LIMIT 1", insightweb_rec_table( 'history' ) ), ARRAY_A );
insightweb_rec_run_checks( insightweb_rec_unix( (string) $r2['at'] ) + 20 * DAY_IN_SECONDS, insightweb_rec_check_wait_days() );
$h2  = $wpdb->get_var( $wpdb->prepare( "SELECT result FROM %i WHERE issue_id = 'eeeeeeeeeeee' AND kind = 'check' ORDER BY id DESC LIMIT 1", insightweb_rec_table( 'history' ) ) );
$ok( 'unclear' === $h2, 'no figures: the check says unclear' );
$ok( 'checked' === insightweb_rec_issue( 'eeeeeeeeeeee' )['state'], '"too little data" leaves the item checked' );

// A round that already has a check (written under the old 14-day rule) is not judged again.
$item3 = array( 'id' => 'dddddddddddd', 'type' => 'low-ctr', 'target' => '/directory/old-rule/', 'title' => 'Old rule', 'place' => 'fix_first', 'impact' => null, 'sources' => array( 'gsc' ) );
insightweb_rec_store_attempt( 'v1:check3', array( $item3 ), 'complete', 1, time() - 100 );
insightweb_rec_set_state( 'dddddddddddd', 'done', array( 'what' => 'Changed' ) );
$r3 = $wpdb->get_row( $wpdb->prepare( "SELECT id, at FROM %i WHERE issue_id = 'dddddddddddd' AND kind = 'round' ORDER BY id DESC LIMIT 1", insightweb_rec_table( 'history' ) ), ARRAY_A );
insightweb_rec_history_add( array( 'issue_id' => 'dddddddddddd', 'kind' => 'check', 'at' => insightweb_rec_unix( (string) $r3['at'] ) + 14 * DAY_IN_SECONDS, 'round_ref' => (int) $r3['id'], 'result' => 'same' ) );
$ok( 0 === insightweb_rec_run_checks( insightweb_rec_unix( (string) $r3['at'] ) + 25 * DAY_IN_SECONDS, insightweb_rec_check_wait_days() ), 'day 25: the round with an earlier check is not judged again' );
$n3 = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE issue_id = 'dddddddddddd' AND kind = 'check'", insightweb_rec_table( 'history' ) ) );
$ok( 1 === $n3, 'a round with an earlier check gets no second check' );

echo $fail ? "$fail failed\n" : "all ok\n";
exit( $fail ? 1 : 0 );
