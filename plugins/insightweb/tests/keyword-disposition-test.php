<?php
/**
 * Keyword disposition (owner item 5, approved 11 Dec 2026): a decided keyword stays tracked and only stops showing as
 * open; a fixed reason (or an "other" note) is required; it reopens on the same material change the recommendations use.
 * Plain PHP, no WordPress needed.
 *
 * Usage: php plugins/insightweb/tests/keyword-disposition-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}
if ( ! function_exists( '__' ) ) {
	function __( $s ) {
		return $s;
	}
}
if ( ! function_exists( 'wp_strip_all_tags' ) ) {
	function wp_strip_all_tags( $s ) {
		return strip_tags( (string) $s );
	}
}
if ( ! function_exists( 'wp_json_encode' ) ) {
	function wp_json_encode( $v ) {
		return json_encode( $v );
	}
}
if ( ! function_exists( 'add_action' ) ) {
	function add_action() {} // recommendation-log.php registers a hook when it loads.
}
require_once __DIR__ . '/../includes/functions/recommendation-log.php'; // insightweb_rec_material_change() and the thresholds: the same test
require_once __DIR__ . '/../includes/functions/keyword-disposition.php';

$kd_fail = 0;
$kd_chk  = function ( bool $ok, string $what ) use ( &$kd_fail ) {
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n";
	if ( ! $ok ) {
		++$kd_fail;
	}
};

// 1. The four reasons, as the owner set them.
$kd_r = insightweb_kw_disposition_reasons();
$kd_chk( array( 'brand', 'not_worth', 'other_page', 'other' ) === array_keys( $kd_r ), 'the reasons are brand, not_worth, other_page and other, in that order' );

// 2. Brand and not-worth take no note; a note typed with them is dropped.
$kd_chk( array( 'reason' => 'brand', 'note' => '' ) === insightweb_kw_disposition_clean( 'brand', 'typed by mistake' ), 'a brand decision keeps no note' );
$kd_chk( array( 'reason' => 'not_worth', 'note' => '' ) === insightweb_kw_disposition_clean( 'not_worth', '' ), 'a not-worth decision needs no note' );

// 3. Another page covers it: the note is that page's path.
$kd_chk( array( 'reason' => 'other_page', 'note' => '/guide/agra/' ) === insightweb_kw_disposition_clean( 'other_page', '/guide/agra/' ), 'another page: the path is kept' );
$kd_chk( null === insightweb_kw_disposition_clean( 'other_page', '' ), 'another page: a path is required' );
$kd_chk( null === insightweb_kw_disposition_clean( 'other_page', 'guide/agra' ), 'another page: a path starts with a slash' );
$kd_chk( null === insightweb_kw_disposition_clean( 'other_page', '/guide/a b/' ), 'another page: a path has no spaces' );

// 4. Other: a note of 3 to 200 characters.
$kd_chk( array( 'reason' => 'other', 'note' => 'covered by the guide' ) === insightweb_kw_disposition_clean( 'other', '  covered   by the guide ' ), 'other: a note is kept, with extra spaces removed' );
$kd_chk( null === insightweb_kw_disposition_clean( 'other', 'ab' ), 'other: a note under 3 characters is refused' );
$kd_chk( null === insightweb_kw_disposition_clean( 'other', str_repeat( 'x', 201 ) ), 'other: a note over 200 characters is refused' );
$kd_chk( null !== insightweb_kw_disposition_clean( 'other', str_repeat( 'x', 200 ) ), 'other: a note of exactly 200 characters is kept' );

// 5. An unknown reason is refused.
$kd_chk( null === insightweb_kw_disposition_clean( 'because', 'why' ), 'an unknown reason is refused' );

// 6. Reopening: the same material change test as the recommendations (impact a fifth, position across 3.5 or 20.5, new evidence).
$kd_snap = insightweb_kw_disposition_fig( 10, 5.0, 'has-page' );
$kd_chk( is_string( $kd_snap ) && '' !== $kd_snap, 'a decision takes a snapshot of its figures' );
$kd_n = insightweb_kw_disposition_next( $kd_snap, 11, 5.2, 'has-page' );
$kd_chk( false === $kd_n['reopen'] && $kd_snap === $kd_n['fig'] && '' === $kd_n['why'], 'a small move keeps the decision and the snapshot' );
$kd_n = insightweb_kw_disposition_next( $kd_snap, 30, 5.0, 'has-page' );
$kd_chk( true === $kd_n['reopen'] && 'figures changed' === $kd_n['why'], 'impressions up by two thirds reopen it: figures changed' );
$kd_n = insightweb_kw_disposition_next( $kd_snap, 10, 3.0, 'has-page' );
$kd_chk( true === $kd_n['reopen'], 'position crossing 3.5 reopens it' );
$kd_n = insightweb_kw_disposition_next( $kd_snap, 10, 5.0, 'conflict' );
$kd_chk( true === $kd_n['reopen'], 'a new conflict on the keyword reopens it' );
$kd_n = insightweb_kw_disposition_next( '', 10, 5.0, 'has-page' );
$kd_chk( false === $kd_n['reopen'] && '' !== $kd_n['fig'], 'a decision made before snapshots is given one now, and is not reopened' );

// Run directly: print the summary and exit. Required from tests/run.php: add the failures to its count.
echo $kd_fail ? $kd_fail . " failed\n" : "all ok\n";
if ( basename( __FILE__ ) === basename( (string) ( $_SERVER['SCRIPT_FILENAME'] ?? '' ) ) ) {
	exit( $kd_fail ? 1 : 0 );
}
$GLOBALS['iw_fail'] = (int) ( $GLOBALS['iw_fail'] ?? 0 ) + (int) $kd_fail;
