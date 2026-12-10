<?php
/**
 * Keyword disposition, on the database (owner item 5): the version 4 upgrade keeps a dismissed suggestion as a decision
 * with reason "other"; a decision stores its reason, note and snapshot; a material change reopens it once, with a
 * history line; the owner's reopen clears the reason. Run with wp eval-file on a throwaway install.
 *
 * @package insightweb
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput, WordPress.DB, PluginCheck.Security.DirectDB -- a command-line test runner.

// A missing setup is a loud failure on stdout with exit 1 (11 Dec 2026). Without this, a run with InsightWeb inactive died on
// its first call into the plugin, an undefined function, and left only the fatal, which error display can hide.
set_exception_handler(
	function ( $e ) {
		fwrite( STDOUT, 'FAIL setup: ' . $e->getMessage() . "\n" );
		exit( 1 );
	}
);
if ( ! defined( 'ABSPATH' ) || ! function_exists( 'add_filter' ) ) {
	fwrite( STDOUT, "FAIL setup: run with wp eval-file, on a throwaway install.\n" );
	exit( 1 );
}
if ( ! function_exists( 'insightweb_kw_install' ) || ! function_exists( 'insightweb_si_table' ) ) {
	fwrite( STDOUT, "FAIL setup: InsightWeb is not active on this install.\n" );
	exit( 1 );
}
$dir = defined( 'INSIGHTWEB_DIR' ) ? INSIGHTWEB_DIR : dirname( __DIR__ ) . '/';
require_once $dir . 'includes/functions/recommendation-log.php';
require_once $dir . 'includes/functions/keyword-disposition.php';

$fail = 0;
$ok   = function ( $cond, $name ) use ( &$fail ) {
	echo ( $cond ? 'ok   ' : 'FAIL ' ) . $name . "\n";
	if ( ! $cond ) {
		++$fail;
	}
};

global $wpdb;
insightweb_kw_install(); // Creates or upgrades the table to version 4.
$k = insightweb_si_table( 'keywords' );
$ok( '4' === (string) get_option( INSIGHTWEB_KW_DB_OPTION ), 'the keyword table is at version 4' );
$ok( in_array( 'disposition_reason', array_column( $wpdb->get_results( "SHOW COLUMNS FROM {$k}", ARRAY_A ), 'Field' ), true ), 'the version 4 columns exist' );

// 1. Upgrade: a dismissed suggestion from before becomes a decision with reason "other".
$legacy = insightweb_kw_create( 'kd legacy term', array( 'impr28' => 40, 'pos28' => 6.0, 'status' => 'has-page' ) );
$wpdb->update( $k, array( 'dismissed' => 1, 'disposition_reason' => '', 'disposition_note' => '' ), array( 'id' => $legacy ) );
update_option( INSIGHTWEB_KW_DB_OPTION, '3' );
insightweb_kw_install();
$leg = $wpdb->get_row( $wpdb->prepare( "SELECT dismissed, disposition_reason, disposition_note FROM {$k} WHERE id = %d", $legacy ), ARRAY_A );
$ok( 1 === (int) $leg['dismissed'] && 'other' === $leg['disposition_reason'] && 'dismissed suggestion' === $leg['disposition_note'], 'upgrade: a dismissed suggestion is a decision with reason other and the note "dismissed suggestion"' );

// 2. A decision stores its reason, note and the figures it was decided on.
$id = insightweb_kw_create( 'kd brand term', array( 'impr28' => 10, 'pos28' => 5.0, 'status' => 'has-page' ) );
$wpdb->update( $k, array( 'impr28' => 10, 'pos28' => 5.0, 'status' => 'has-page' ), array( 'id' => $id ) );
$ok( insightweb_kw_decide( $id, array( 'reason' => 'brand', 'note' => '' ) ), 'a decision is saved' );
$row = $wpdb->get_row( $wpdb->prepare( "SELECT dismissed, disposition_reason, disposition_fig, disposition_at FROM {$k} WHERE id = %d", $id ), ARRAY_A );
$ok( 1 === (int) $row['dismissed'] && 'brand' === $row['disposition_reason'] && '' !== $row['disposition_fig'] && ! empty( $row['disposition_at'] ), 'a decision keeps its reason, its figures and its date' );

// 3. A material change reopens it: the reason is cleared, the one-time notice is set, and the history gets the line.
insightweb_kw_reopen( $id, 'figures changed' );
$re = $wpdb->get_row( $wpdb->prepare( "SELECT dismissed, disposition_reason, disposition_fig, reopen_notice FROM {$k} WHERE id = %d", $id ), ARRAY_A );
$ok( 0 === (int) $re['dismissed'] && '' === $re['disposition_reason'] && '' === $re['disposition_fig'] && 1 === (int) $re['reopen_notice'], 'a reopened keyword is open again, with the one-time notice set' );
$hist = (array) $wpdb->get_col( $wpdb->prepare( "SELECT txt FROM %i WHERE kw_id = %d AND metric = 'decision' ORDER BY id", insightweb_si_table( 'obs' ), $id ) );
$ok( in_array( 'reopened: figures changed', $hist, true ), 'the reopening is in the history' );

// 4. The owner's reopen sets no notice.
$id2 = insightweb_kw_create( 'kd owner term', array( 'impr28' => 4, 'pos28' => 9.0, 'status' => 'has-page' ) );
insightweb_kw_decide( $id2, array( 'reason' => 'not_worth', 'note' => '' ) );
insightweb_kw_reopen( $id2, 'owner' );
$o = $wpdb->get_row( $wpdb->prepare( "SELECT dismissed, reopen_notice FROM {$k} WHERE id = %d", $id2 ), ARRAY_A );
$ok( 0 === (int) $o['dismissed'] && 0 === (int) $o['reopen_notice'], 'an owner reopen clears the decision and sets no notice' );

// Clean up the test rows.
$wpdb->query( $wpdb->prepare( "DELETE FROM {$k} WHERE id IN (%d, %d, %d)", $legacy, $id, $id2 ) );

echo $fail ? "$fail failed\n" : "all ok\n";
exit( $fail ? 1 : 0 );
