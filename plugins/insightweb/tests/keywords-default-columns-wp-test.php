<?php
/**
 * Keyword Rank G9 follow-up: on the Keywords table Coverage starts hidden (Screen Options → Columns shows it), so the default
 * columns fit at 1280 px. Three things are pinned: with no saved choice Coverage is hidden; a user's saved choice wins (ticking
 * Coverage shows it, and clearing the choice hides it again); and Coverage is still offered in Screen Options. Runs on a
 * WordPress install; reads nothing from the database except the current user's own screen option.
 *
 *   wp --path=/path/to/throwaway eval-file plugins/insightweb/tests/keywords-default-columns-wp-test.php
 *
 * @package insightweb
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput -- a command-line test runner.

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

// The screen and list-table classes are loaded on admin requests only; a command-line run loads them here.
require_once ABSPATH . 'wp-admin/includes/admin.php';
require_once dirname( __DIR__ ) . '/admin/tables/class-insightweb-keywords-table.php';

$admin = get_users( array( 'role' => 'administrator', 'number' => 1 ) );
if ( ! $admin ) {
	echo "FAIL no administrator on this install\n";
	exit( 1 );
}
wp_set_current_user( $admin[0]->ID );
$uid = (int) $admin[0]->ID;

$_GET['tab'] = 'keywords';
set_current_screen( 'toplevel_page_' . INSIGHTWEB_SI_SLUG );
$screen = get_current_screen();
$key    = 'manage' . $screen->id . 'columnshidden';
$cols   = (new InsightWeb_SI_Keywords_Table())->get_columns();
$shown  = insightweb_column_option( 'keywords', 'coverage' );

delete_user_option( $uid, $key ); // no saved choice: the default applies.
$hidden = insightweb_hidden_columns( $cols );
$ok( in_array( 'coverage', $hidden, true ), 'no saved choice: Coverage is hidden by default' );
$ok( in_array( 'live', $hidden, true ), 'no saved choice: the other default hidden columns stay hidden' );
$offered = array_keys( (array) apply_filters( 'manage_' . $screen->id . '_columns', array() ) );
$ok( in_array( $shown, $offered, true ), 'Screen Options offers Coverage' );

// WordPress saves the hidden columns. A saved list without Coverage (the others still hidden) shows Coverage: the choice wins.
update_user_option( $uid, $key, array( insightweb_column_option( 'keywords', 'live' ) ) );
$hidden = insightweb_hidden_columns( $cols );
$ok( ! in_array( 'coverage', $hidden, true ), 'a saved choice that leaves Coverage out of the hidden list shows it' );
$ok( in_array( 'live', $hidden, true ), 'the saved choice keeps the columns it hides hidden' );
update_user_option( $uid, $key, array( $shown ) ); // a saved list that hides Coverage wins as well.
$hidden = insightweb_hidden_columns( $cols );
$ok( in_array( 'coverage', $hidden, true ), 'a saved choice that hides Coverage hides it' );

update_user_option( $uid, $key, array() ); // a saved empty choice (everything shown) wins too.
$hidden = insightweb_hidden_columns( $cols );
$ok( ! in_array( 'coverage', $hidden, true ), 'a saved empty choice shows Coverage (the saved choice wins over the default)' );

delete_user_option( $uid, $key );
$hidden = insightweb_hidden_columns( $cols );
$ok( in_array( 'coverage', $hidden, true ), 'after the choice is removed, Coverage is hidden again' );

echo $fail ? "FAILED: $fail\n" : "All passed\n";
exit( $fail ? 1 : 0 );
