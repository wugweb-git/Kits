<?php
/**
 * Tables option A: every column of every list table stays (nothing folds behind a toggle at any width), each scroll
 * wrapper is named after its table, and the stylesheet carries no folding rules. Runs on a WordPress install.
 *
 *   wp --path=/path/to/throwaway eval-file plugins/insightweb/tests/table-fit-wp-test.php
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
$GLOBALS['hook_suffix'] = 'toplevel_page_insightweb';
require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
require_once ABSPATH . 'wp-admin/includes/screen.php';
require_once ABSPATH . 'wp-admin/includes/template.php';
if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}
$dir = defined( 'INSIGHTWEB_DIR' ) ? INSIGHTWEB_DIR : dirname( __DIR__ ) . '/';
$map = array( 'keywords' => 'Keywords', 'links' => 'Links', 'rising' => 'Rising', 'checklist' => 'Checklist', 'pages' => 'Pages', 'clarity' => 'Clarity' );
foreach ( $map as $f => $n ) {
	require_once $dir . 'admin/tables/class-insightweb-' . $f . '-table.php';
	$class = 'InsightWeb_SI_' . $n . '_Table';
	$t     = new $class();
	$m     = new ReflectionMethod( $class, 'get_table_classes' );
	$m->setAccessible( true );
	$ok( false === strpos( implode( ' ', $m->invoke( $t ) ), 'insightweb-responsive' ), $n . ': no folding class on the table' );
	$h = new ReflectionMethod( $class, 'handle_row_actions' );
	$h->setAccessible( true );
	$ok( '' === $h->invoke( $t, (object) array( 'id' => 1 ), 'label', 'label' ), $n . ': no "Show more details" toggle is printed' );
}
require_once $dir . 'admin/tables/class-insightweb-simple-table.php';
$st = new InsightWeb_SI_Simple_Table( 'server', array( 'day' => 'Day' ), array(), array() );
$h  = new ReflectionMethod( 'InsightWeb_SI_Simple_Table', 'handle_row_actions' );
$h->setAccessible( true );
$ok( '' === $h->invoke( $st, array(), 'day', 'day' ), 'Server and the simple tables: no toggle is printed' );
$ok( ! function_exists( 'insightweb_row_toggle' ), 'the row toggle helper is gone' );
$ok( '' === insightweb_row_menu( array() ) && false === strpos( insightweb_row_menu( array( 'a' => '<a href="#">A</a>' ) ), 'toggle-row' ), 'the row menu prints no toggle' );

// Wrappers are named after their table.
$out = insightweb_wrap_tables( '<h2>Alpha tab</h2><table class="wp-list-table"><tr><td>1</td></tr></table><h2>Beta list</h2><table class="wp-list-table"><tr><td>2</td></tr></table><table class="wp-list-table"><tr><td>3</td></tr></table>' );
preg_match_all( '/<div class="insightweb-table-wrap[^"]*" tabindex="0" role="region" aria-label="([^"]*)"/', $out, $mm );
$names = $mm[1] ?? array();
$ok( 3 === count( $names ), 'three wrappers, each focusable with role region' );
$ok( 3 === count( array_unique( $names ) ), 'the three names differ: ' . implode( ' | ', $names ) );
$ok( isset( $names[0] ) && false !== strpos( $names[0], 'Alpha tab' ) && isset( $names[1] ) && false !== strpos( $names[1], 'Beta list' ), 'each name comes from the heading above its table' );
$ok( false === strpos( $out, 'scrolls sideways' ), 'no wrapper claims to scroll sideways' );
$ok( isset( $names[2] ) && false === strpos( $names[2], 'Beta list' ) && false === strpos( $names[2], 'Alpha' ), 'a second table under one heading does not borrow it: ' . ( $names[2] ?? '' ) );

// Stylesheet: no folding rules; numbers never wrap.
$css = (string) file_get_contents( $dir . 'assets/admin.css' );
$ok( false === strpos( $css, 'insightweb-responsive' ) && false === strpos( $css, 'insightweb-toggle' ), 'the stylesheet has no folding or toggle rules' );
$ok( 1 === preg_match( '/column-impr28[^{]*\{[^}]*white-space:\s*nowrap/', $css ), 'number columns do not wrap (Impressions)' );
$ok( 1 === preg_match( '/:is\\(th, td\\)\\.hidden\\s*\\{\\s*display:\\s*none/', $css ), 'a column hidden in Screen Options stays hidden on a narrow screen (InsightWeb own rule)' );
echo $fail ? "\n{$fail} FAILED\n" : "\nAll passed\n";
