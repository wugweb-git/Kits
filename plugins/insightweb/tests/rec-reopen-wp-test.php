<?php
/**
 * A material change on a decided issue, in the records (bug 14): a rejected issue with a material change becomes open with
 * its decision reset to none and a history line; a rejected issue without one stays rejected; a held issue keeps its hold.
 *
 * RUN ON A THROWAWAY INSTALL ONLY. It creates and writes the insightweb_rec_* tables and sets options. Do not run it on a
 * site with data you keep, and not on any staging or production site:
 *   wp --path=/path/to/throwaway eval-file plugins/insightweb/tests/rec-reopen-wp-test.php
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

global $wpdb;
$clean = function () use ( $wpdb ) {
	foreach ( array( 'rec_links', 'rec_history', 'rec_observations', 'rec_attempts', 'rec_issues' ) as $t ) {
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', insightweb_si_table( $t ) ) );
	}
	delete_option( INSIGHTWEB_REC_STORE_OPTION );
};
insightweb_si_install();
$clean();
update_option( INSIGHTWEB_REC_LOG, array(), false );
insightweb_migrate_rec_log();

// Three issues. Each is decided, then a later run changes its impact by more than a fifth (material), or not at all.
$R = insightweb_rec_id( 'striking', 'term rrrrrrrrrrr1' ); // the issue id is a hash of the type and target
$S = insightweb_rec_id( 'striking', 'term ssssssssssss' );
$H = insightweb_rec_id( 'striking', 'term hhhhhhhhhhhh' );
$item = function ( string $id, string $title, float $impact ) {
	return array( 'id' => $id, 'type' => 'striking', 'target' => 'term ' . $id, 'title' => $title, 'place' => 'ranked', 'impact' => $impact, 'trigger' => 12.0, 'sources' => array( 'gsc' ) );
};
$first  = array( $item( 'rrrrrrrrrrr1', 'Rejected, then material', 10.0 ), $item( 'ssssssssssss', 'Rejected, no change', 10.0 ), $item( 'hhhhhhhhhhhh', 'Held, then material', 10.0 ) );
$second = array( $item( 'rrrrrrrrrrr1', 'Rejected, then material', 20.0 ), $item( 'ssssssssssss', 'Rejected, no change', 10.0 ), $item( 'hhhhhhhhhhhh', 'Held, then material', 20.0 ) );

insightweb_rec_store_attempt( 'v1:2026-12-06', $first, 'complete', 1, time() - 200 );

// Decide: R is acted on, then rejected; S is rejected; H is held with a reason (open to deferred).
$ok( insightweb_rec_set_decision( $R, 'act' ), 'R: decision act on the open issue' );
$ok( insightweb_rec_set_state( $R, 'rejected', array( 'reason' => 'not-relevant' ) ), 'R: rejected' );
$ok( insightweb_rec_set_state( $S, 'rejected', array( 'reason' => 'not-relevant' ) ), 'S: rejected' );
$ok( insightweb_rec_set_decision( $H, 'hold', array( 'hold_reason' => 'waiting for copy' ) ), 'H: held with a reason (deferred)' );

// A later run: R's impact doubles and H's too (material); S is unchanged.
insightweb_rec_store_attempt( 'v1:2026-12-13', $second, 'complete', 1, time() - 100 );

// 1. A rejected issue with a material change becomes open, with its decision reset to none and a history line.
$r = insightweb_rec_issue( $R );
$ok( 'open' === $r['state'], 'rejected + material: the issue is open again' );
$ok( 'none' === $r['decision'], 'rejected + material: the decision is reset to none' );
$ok( '' === (string) $r['reason'], 'rejected + material: the rejection reason is cleared' );
$r_hist = (array) $wpdb->get_results( $wpdb->prepare( "SELECT from_value, to_value, reason FROM %i WHERE issue_id = %s AND kind = 'state' ORDER BY id DESC LIMIT 1", insightweb_si_table( 'rec_history' ), $R ), ARRAY_A );
$ok( 1 === count( $r_hist ) && 'rejected' === $r_hist[0]['from_value'] && 'open' === $r_hist[0]['to_value'] && 'material' === $r_hist[0]['reason'], 'rejected + material: one history line, rejected to open, reason material' );

// 2. A rejected issue without a material change stays rejected, with no reopen line.
$s = insightweb_rec_issue( $S );
$ok( 'rejected' === $s['state'], 'rejected, no change: the issue stays rejected' );
$s_reopen = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE issue_id = %s AND kind = 'state' AND to_value = 'open'", insightweb_si_table( 'rec_history' ), $S ) );
$ok( 0 === $s_reopen, 'rejected, no change: no reopen line is written' );

// 3. A held issue with a material change keeps its hold: open, decision hold, reason and review date kept.
$h = insightweb_rec_issue( $H );
$ok( 'open' === $h['state'], 'held + material: the issue is open again' );
$ok( 'hold' === $h['decision'], 'held + material: the owner decision hold is kept' );
$ok( 'waiting for copy' === (string) $h['hold_reason'], 'held + material: the hold reason is kept' );

// 4. Each material reopen says what changed, with the figures before and after, and the summary counts it (bug 14).
$r_det = (array) $wpdb->get_row( $wpdb->prepare( "SELECT what_changed, before_json, after_json FROM %i WHERE issue_id = %s AND kind = 'state' AND reason = 'material' ORDER BY id DESC LIMIT 1", insightweb_si_table( 'rec_history' ), $R ), ARRAY_A );
$ok( 'impact' === (string) ( $r_det['what_changed'] ?? '' ), 'material reopen: what_changed names the figure that moved' );
$r_before = json_decode( (string) ( $r_det['before_json'] ?? '' ), true );
$r_after  = json_decode( (string) ( $r_det['after_json'] ?? '' ), true );
$ok( is_array( $r_before ) && 10.0 === (float) ( $r_before['impact'] ?? 0 ), 'material reopen: before_json holds the impact at the decision' );
$ok( is_array( $r_after ) && 20.0 === (float) ( $r_after['impact'] ?? 0 ), 'material reopen: after_json holds the impact now' );
$ok( function_exists( 'insightweb_rec_count_material_reopens' ) && 2 === insightweb_rec_count_material_reopens( time() - 150 ), 'summary: the two material reopens of the later run are counted' );
$ok( function_exists( 'insightweb_rec_count_material_reopens' ) && 0 === insightweb_rec_count_material_reopens( time() - 10 ), 'summary: no material reopen is counted for a later time' );

// Clean up this test's records only.
$clean();
delete_option( INSIGHTWEB_REC_LOG );

echo $fail ? "$fail failed\n" : "all ok\n";
exit( $fail ? 1 : 0 );
