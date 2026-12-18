<?php
/**
 * Owner item 5 follow-ups, on the database (11 Dec 2026). Run with wp eval-file on a throwaway install with InsightWeb
 * active:
 *
 *   wp eval-file plugins/insightweb/tests/keyword-followups-wp-test.php
 *
 * 1. A rising term linked to a decided keyword leaves the Rising list and reads "dismissed"; reopening the keyword brings
 *    it back as new.
 * 2. The daily check of a decided keyword (insightweb_kw_daily_decision(), called by the compute loop): unchanged figures
 *    keep the decision; a material change reopens it once, with the notice and the reopen line.
 *
 * @package insightweb
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput, WordPress.DB, PluginCheck.Security.DirectDB -- a command-line test runner.

if ( ! defined( 'ABSPATH' ) || ! function_exists( 'add_filter' ) ) {
	fwrite( STDERR, "Run with wp eval-file, on a throwaway install with InsightWeb active.\n" );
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
if ( ! function_exists( 'insightweb_kw_decide' ) || ! function_exists( 'insightweb_si_ready' ) || ! insightweb_si_ready() ) {
	$ok( false, 'the InsightWeb tables are ready (install the plugin first)' );
	echo "$fail failed\n";
	exit( 1 );
}
insightweb_kw_install();
$k   = insightweb_si_table( 'keywords' );
$ti  = insightweb_si_table( 'rising' );
$tag = 'kf-' . substr( md5( (string) microtime( true ) ), 0, 8 );
$today = wp_date( 'Y-m-d' );

// A keyword with figures, and a rising term linked to it.
$wpdb->insert( $k, array( 'norm' => $tag . ' court order', 'label' => $tag . ' court order', 'status' => 'ok', 'impr28' => 100, 'pos28' => 10.0, 'dismissed' => 0 ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
$kid = (int) $wpdb->insert_id;
$wpdb->insert( $ti, array( 'term' => $tag . ' court order', 'norm' => $tag . ' court order', 'sources' => 'trends_rss', 'growth' => 3.5, 'first_seen' => $today, 'last_seen' => $today, 'kw_id' => $kid, 'page' => '/library/' . $tag . '/', 'action' => 'guide-update', 'status' => 'new' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
$rid = (int) $wpdb->insert_id;

// 1. Inheritance.
$shown = function () use ( $tag ) {
	foreach ( insightweb_si_rising_top( 50, '' ) as $r ) {
		if ( 0 === strpos( (string) $r['term'], $tag ) ) {
			return true;
		}
	}
	return false;
};
$state = function () use ( $tag ) {
	foreach ( insightweb_rec_feed_rising() as $r ) {
		if ( 0 === strpos( (string) $r['target'], $tag ) ) {
			return (string) $r['state'];
		}
	}
	return 'missing';
};
$ok( $shown() && 'new' === $state(), 'before the decision: the rising term is listed and new' );
insightweb_kw_decide( $kid, array( 'reason' => 'other_page', 'note' => '/library/' . $tag . '/' ) );
$ok( ! $shown() && 'dismissed' === $state(), 'decided keyword: the rising term leaves the Rising list and reads dismissed' );
$eff = function () use ( $wpdb, $ti, $rid ) {
	return (string) $wpdb->get_var( $wpdb->prepare( 'SELECT ' . insightweb_rising_status_sql() . ' FROM %i WHERE id = %d', $ti, $rid ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- the status expression is ours.
};
$ok( 'dismissed' === $eff(), 'Rising screen: the term reads dismissed while its keyword is decided (its view and count follow)' );
insightweb_kw_reopen( $kid, 'owner' );
$ok( $shown() && 'new' === $state(), 'reopened keyword: the rising term is listed and new again' );
$ok( 'new' === $eff(), 'Rising screen: after the reopen the term reads new again' );

// 2. The daily check. Decide at 100 impressions and position 10, then run the daily check with the same figures and then a material change.
$row = (object) array( 'dismissed' => 0 );
insightweb_kw_decide( $kid, array( 'reason' => 'brand', 'note' => '' ) );
$row = $wpdb->get_row( $wpdb->prepare( "SELECT id, dismissed, disposition_fig FROM %i WHERE id = %d", $k, $kid ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
$set = array();
insightweb_kw_daily_decision( $kid, $row, 100, 10.0, 'ok', $set );
$still = (int) $wpdb->get_var( $wpdb->prepare( "SELECT dismissed FROM %i WHERE id = %d", $k, $kid ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
$ok( 1 === $still, 'daily check, same figures: the decision stays' );

$row = $wpdb->get_row( $wpdb->prepare( "SELECT id, dismissed, disposition_fig FROM %i WHERE id = %d", $k, $kid ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
$set = array();
insightweb_kw_daily_decision( $kid, $row, 400, 10.0, 'ok', $set );
$after = $wpdb->get_row( $wpdb->prepare( "SELECT dismissed, disposition_reason, reopen_notice FROM %i WHERE id = %d", $k, $kid ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
$ok( 0 === (int) $after['dismissed'] && '' === (string) $after['disposition_reason'] && 1 === (int) $after['reopen_notice'], 'daily check, impressions 100 to 400: reopened once, with the notice' );
$line = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE src = 'owner' AND metric = 'decision' AND kw_id = %d AND txt = %s", insightweb_si_table( 'obs' ), $kid, 'reopened: figures changed' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
$ok( $line >= 1, 'daily check: the reopen is recorded on the keyword\'s history line' );

// Tidy: the test keyword and its rising term.
$wpdb->delete( $ti, array( 'id' => $rid ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
$wpdb->delete( $k, array( 'id' => $kid ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

echo $fail ? "$fail failed\n" : "all ok\n";
exit( $fail ? 1 : 0 );
