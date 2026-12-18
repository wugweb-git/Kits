<?php
/**
 * A material change reopens a rejected issue (bug 14 of the 18 Dec list; docs/insightweb/recommendations-spec.md at the repository root, "Material change":
 * "A material change reopens a rejected or deferred issue (decision reset to none)"). Only those two states, and only
 * with at least one material reason.
 *
 * Usage: php plugins/insightweb/tests/material-reopen-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}
if ( ! function_exists( '__' ) ) {
	/** Stub: translation passthrough. */
	function __( $s, $d = '' ) {
		unset( $d );
		return $s;
	}
}
if ( ! function_exists( 'add_action' ) ) {
	/** Stub: hooks are not run here. */
	function add_action() {}
}
if ( ! function_exists( 'add_filter' ) ) {
	/** Stub: filters are not run here. */
	function add_filter() {}
}
require_once __DIR__ . '/../includes/functions/recommendation-log.php';

$fail = 0;
$n    = 0;
function mr_check( $ok, $what ) {
	global $fail, $n;
	++$n;
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n";
	if ( ! $ok ) {
		++$fail;
	}
}

mr_check( true === insightweb_rec_material_reopens( 'rejected', array( 'impact' ) ), 'a rejected issue with a material impact change reopens' );
mr_check( true === insightweb_rec_material_reopens( 'rejected', array( 'trigger', 'evidence' ) ), 'a rejected issue with two material reasons reopens' );
mr_check( true === insightweb_rec_material_reopens( 'deferred', array( 'evidence' ) ), 'a held issue with a material change reopens (as before)' );
mr_check( false === insightweb_rec_material_reopens( 'rejected', array() ), 'a rejected issue with no material change stays rejected' );
mr_check( false === insightweb_rec_material_reopens( 'open', array( 'impact' ) ), 'an open issue is not reopened (it has no reopen step)' );
mr_check( false === insightweb_rec_material_reopens( 'done', array( 'impact' ) ), 'a done issue is not reopened by this rule' );
mr_check( false === insightweb_rec_material_reopens( 'checked', array( 'impact' ) ), 'a checked issue is not reopened by this rule' );

echo $fail ? "$fail of $n failed\n" : "All $n passed\n";
exit( $fail ? 1 : 0 );
