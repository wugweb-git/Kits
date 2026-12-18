<?php
/**
 * The export boot (admin/tables/bulk-export.php): an "Export selected (CSV)" request draws an Overview box only for a user who may
 * view the screen and with the nonce of the table that asked, and reads back only table-state args from the referer.
 * Run on a throwaway install: wp eval-file plugins/insightweb/tests/export-boot-wp-test.php
 *
 * @package insightweb
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput, WordPress.DB, WordPress.Security.NonceVerification -- a command-line test runner.

if ( ! defined( 'ABSPATH' ) || ! function_exists( 'insightweb_si_export_boot' ) && ! file_exists( INSIGHTWEB_DIR . 'admin/tables/bulk-export.php' ) ) {
	fwrite( STDOUT, "FAIL setup: run with wp eval-file, on a throwaway install with InsightWeb active.\n" );
	exit( 1 );
}
require_once INSIGHTWEB_DIR . 'admin/tables/bulk-export.php';
$fail = 0;
$ok   = function ( $cond, $name ) use ( &$fail ) {
	echo ( $cond ? 'ok   ' : 'FAIL ' ) . $name . "\n";
	if ( ! $cond ) {
		++$fail;
	}
};
global $wpdb;
insightweb_si_install();
wp_set_current_user( 1 );
$queries = 0;
add_filter(
	'query',
	function ( $q ) use ( &$queries ) {
		if ( false !== strpos( (string) $q, 'insightweb_' ) ) {
			++$queries;
		}
		return $q;
	}
);
$boot = function ( array $req ) use ( &$queries ) {
	$_REQUEST = $_GET = $req;
	$queries  = 0;
	$lvl      = ob_get_level();
	insightweb_si_export_boot();
	$buffering = ob_get_level() > $lvl;
	while ( ob_get_level() > $lvl ) {
		ob_end_clean();
	}
	return array( 'buffering' => $buffering, 'queries' => $queries );
};
$base = array( 'action' => 'export_csv', 'insightweb_box' => 'priorities', 'insightweb_table' => 'priorities-table' );
$good = $base + array( '_wpnonce' => wp_create_nonce( 'bulk-priorities-table' ) );

$r = $boot( array( 'page' => 'x' ) );
$ok( ! $r['buffering'], 'not an export: nothing started' );
$r = $boot( $base );
$ok( ! $r['buffering'], 'an export without a nonce: nothing started' );
$r = $boot( $good );
$ok( $r['buffering'] && $r['queries'] > 0, 'a box export with its table\'s nonce draws the box (' . $r['queries'] . ' plugin queries)' );
$r = $boot( $base + array( '_wpnonce' => 'zzzzzzzzzz' ) );
$ok( $r['buffering'] && 0 === $r['queries'], 'a wrong nonce: the box is not drawn, no rows read' );
$r = $boot( $base + array( '_wpnonce' => wp_create_nonce( 'bulk-some-other-table' ) ) );
$ok( 0 === $r['queries'], 'the nonce of another table: the box is not drawn' );
$noplural = $good;
unset( $noplural['insightweb_table'] );
$r = $boot( $noplural );
$ok( 0 === $r['queries'], 'no table named: the box is not drawn' );
$sub = wp_insert_user( array( 'user_login' => 'eb_sub_' . wp_generate_password( 6, false ), 'user_pass' => wp_generate_password( 20 ), 'role' => 'subscriber' ) );
wp_set_current_user( $sub );
$r = $boot( $base + array( '_wpnonce' => wp_create_nonce( 'bulk-priorities-table' ) ) );
$ok( 0 === $r['queries'], 'a user who cannot view the screen: the box is not drawn, even with a valid nonce' );
wp_set_current_user( 1 );

// The referer: only table-state args are copied.
$_REQUEST = $_GET = array( 'action' => 'export_csv', '_wpnonce' => wp_create_nonce( 'bulk-x' ), '_wp_http_referer' => '/wp-admin/admin.php?page=insightweb&tab=keywords&orderby=a&paged=2&s=hi&evil=1&insightweb_box=jobs&action=delete&unknown[]=1' );
$lvl = ob_get_level();
insightweb_si_export_boot();
while ( ob_get_level() > $lvl ) {
	ob_end_clean();
}
$ok( 'a' === ( $_REQUEST['orderby'] ?? '' ) && '2' === ( $_REQUEST['paged'] ?? '' ) && 'hi' === ( $_REQUEST['s'] ?? '' ), 'the referer\'s sort, page and search are read back' );
$ok( ! isset( $_REQUEST['evil'] ) && ! isset( $_REQUEST['insightweb_box'] ) && 'export_csv' === $_REQUEST['action'] && ! isset( $_REQUEST['unknown'] ), 'other args, the box and the action are not copied' );
echo $fail ? "FAILED: {$fail}\n" : "all ok\n";
