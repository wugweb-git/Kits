<?php
/**
 * The carry-over of the earlier aw_si_ names, on a WordPress site (sqlite or MySQL), with throwaway tables and options
 * (names zt_*), so the site's own InsightWeb data is not touched:
 *   ~/bin/wpc --path=$HOME/wp-plugincheck/wp eval-file plugins/insightweb/tests/migrate-wp-test.php
 *
 * It proves row counts before and after, that the old tables and options stay, that a table the new name already fills
 * is left alone, that a second run copies nothing, and that the AW_ keys inside an array gain their INSIGHTWEB_ twin.
 *
 * @package insightweb
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput, WordPress.DB, PluginCheck.Security.DirectDB -- a command-line test runner.

if ( ! defined( 'ABSPATH' ) || ! function_exists( 'add_filter' ) ) {
	fwrite( STDERR, "Run with wp eval-file.\n" );
	exit( 1 );
}
require_once ( defined( 'INSIGHTWEB_DIR' ) ? INSIGHTWEB_DIR : dirname( __DIR__ ) . '/' ) . 'includes/core/migrate.php';

global $wpdb;
$fail = 0;
$ok   = function ( $name, $cond ) use ( &$fail ) {
	echo ( $cond ? 'ok   ' : 'FAIL ' ) . $name . "\n";
	if ( ! $cond ) {
		++$fail;
	}
};
$p = $wpdb->prefix;

// Old tables (one has a column the new one lacks), new tables (one missing, one already holding a row).
foreach ( array( 'zt_old_a', 'zt_old_b', 'zt_old_c', 'zt_new_a', 'zt_new_c' ) as $t ) {
	$wpdb->query( "DROP TABLE IF EXISTS `{$p}{$t}`" );
}
$wpdb->query( "CREATE TABLE `{$p}zt_old_a` (id INTEGER PRIMARY KEY, kw VARCHAR(50), lang VARCHAR(5))" );
$wpdb->query( "CREATE TABLE `{$p}zt_old_b` (id INTEGER PRIMARY KEY, kw VARCHAR(50))" );
$wpdb->query( "CREATE TABLE `{$p}zt_old_c` (id INTEGER PRIMARY KEY, kw VARCHAR(50))" );
$wpdb->query( "CREATE TABLE `{$p}zt_new_a` (id INTEGER PRIMARY KEY, kw VARCHAR(50))" );
$wpdb->query( "CREATE TABLE `{$p}zt_new_c` (id INTEGER PRIMARY KEY, kw VARCHAR(50))" );
for ( $i = 1; $i <= 7; $i++ ) {
	$wpdb->query( $wpdb->prepare( "INSERT INTO `{$p}zt_old_a` (id, kw, lang) VALUES (%d, %s, 'en')", $i, "k$i" ) );
}
for ( $i = 1; $i <= 3; $i++ ) {
	$wpdb->query( $wpdb->prepare( "INSERT INTO `{$p}zt_old_b` (id, kw) VALUES (%d, %s)", $i, "b$i" ) );
	$wpdb->query( $wpdb->prepare( "INSERT INTO `{$p}zt_old_c` (id, kw) VALUES (%d, %s)", $i, "c$i" ) );
}
$wpdb->query( "INSERT INTO `{$p}zt_new_c` (id, kw) VALUES (99, 'keep')" );
$count = fn( $t ) => (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$p}{$t}`" );

$keep = array();
foreach ( array( 'zt_o_runs', 'zt_o_empty', 'zt_o_full', 'zt_o_full_new', INSIGHTWEB_MIGRATED_OPTION, 'insightweb_numbers', 'insightweb_keys' ) as $o ) {
	$keep[ $o ] = get_option( $o, null );
}
update_option( 'zt_o_runs', array( 'a' => 1 ), false );
update_option( 'zt_o_full', 'old', false );
update_option( 'zt_o_full_new', 'mine', false );
update_option( 'zt_o_empty_new', '', false );
update_option( 'zt_o_empty', 'old-empty-case', false );
update_option( 'insightweb_numbers', array( 'AW_SI_X' => 5 ), true );
update_option( 'insightweb_keys', array( 'AW_PSI_KEY' => 'abc', 'INSIGHTWEB_PSI_KEY' => 'new' ), false );
delete_option( 'zt_o_runs_new' );
delete_option( INSIGHTWEB_MIGRATED_OPTION );

add_filter( 'insightweb_migrate_tables', fn() => array( 'zt_old_a' => 'zt_new_a', 'zt_old_b' => 'zt_new_b', 'zt_old_c' => 'zt_new_c' ) );
add_filter( 'insightweb_migrate_options', fn() => array( 'zt_o_runs' => 'zt_o_runs_new', 'zt_o_full' => 'zt_o_full_new', 'zt_o_empty' => 'zt_o_empty_new' ) );

$ok( 'before: old tables hold 7, 3, 3; new a and b are empty or missing, new c holds 1', 7 === $count( 'zt_old_a' ) && 3 === $count( 'zt_old_b' ) && 3 === $count( 'zt_old_c' ) && 0 === $count( 'zt_new_a' ) && 1 === $count( 'zt_new_c' ) );

$r1 = insightweb_migrate_run( true );
$ok( 'run 1: new a has 7 rows (extra old column ignored)', 7 === $count( 'zt_new_a' ) );
$ok( 'run 1: new c is left alone (still 1 row, the old 3 are not mixed in)', 1 === $count( 'zt_new_c' ) );
$ok( 'run 1: new b is missing, so it is reported pending and the finished marker is not set', array( $p . 'zt_new_b' ) === $r1['pending'] && ! get_option( INSIGHTWEB_MIGRATED_OPTION ) );
$ok( 'run 1: the old tables are untouched (7, 3, 3)', 7 === $count( 'zt_old_a' ) && 3 === $count( 'zt_old_b' ) && 3 === $count( 'zt_old_c' ) );
$ok( 'run 1: an option is copied to an absent name; a filled one is not overwritten; an empty one is filled', array( 'a' => 1 ) === get_option( 'zt_o_runs_new' ) && 'mine' === get_option( 'zt_o_full_new' ) && 'old-empty-case' === get_option( 'zt_o_empty_new' ) );
$ok( 'run 1: the old options stay', array( 'a' => 1 ) === get_option( 'zt_o_runs' ) && 'old' === get_option( 'zt_o_full' ) );
$n = get_option( 'insightweb_numbers' );
$k = get_option( 'insightweb_keys' );
$ok( 'run 1: AW_ keys gain an INSIGHTWEB_ twin, the old key stays, an existing twin is not overwritten', 5 === ( $n['INSIGHTWEB_SI_X'] ?? null ) && 5 === ( $n['AW_SI_X'] ?? null ) && 'new' === ( $k['INSIGHTWEB_PSI_KEY'] ?? null ) );

$wpdb->query( "CREATE TABLE `{$p}zt_new_b` (id INTEGER PRIMARY KEY, kw VARCHAR(50))" );
$r2 = insightweb_migrate_run( true );
$ok( 'run 2: new b now has 3 rows, new a is not copied again (still 7)', 3 === $count( 'zt_new_b' ) && 7 === $count( 'zt_new_a' ) && array() === $r2['pending'] );
$ok( 'run 2: finished marker set', (int) get_option( INSIGHTWEB_MIGRATED_OPTION ) === INSIGHTWEB_MIGRATED_VERSION );
$r3 = insightweb_migrate_run();
$ok( 'run 3: nothing to do once finished', 'done' === $r3['skipped'] && 7 === $count( 'zt_new_a' ) && 3 === $count( 'zt_new_b' ) );
$r4 = insightweb_migrate_run( true );
$ok( 'run 4 (forced): copies nothing more', array() === $r4['tables'] && 0 === $r4['options'] && 0 === $r4['keys'] && 7 === $count( 'zt_new_a' ) );
update_option( 'insightweb_off', time(), false );
delete_option( INSIGHTWEB_MIGRATED_OPTION );
$wpdb->query( "DELETE FROM `{$p}zt_new_a`" );
$r5 = insightweb_migrate_run();
$ok( 'data deleted by the owner (insightweb_off): nothing is brought back', 0 === $count( 'zt_new_a' ) && '' !== $r5['skipped'] );
delete_option( 'insightweb_off' );

// Clean up.
foreach ( array( 'zt_old_a', 'zt_old_b', 'zt_old_c', 'zt_new_a', 'zt_new_b', 'zt_new_c' ) as $t ) {
	$wpdb->query( "DROP TABLE IF EXISTS `{$p}{$t}`" );
}
foreach ( array( 'zt_o_runs', 'zt_o_runs_new', 'zt_o_empty', 'zt_o_empty_new', 'zt_o_full', 'zt_o_full_new' ) as $o ) {
	delete_option( $o );
}
foreach ( $keep as $o => $v ) {
	if ( null === $v ) {
		delete_option( $o );
	} else {
		update_option( $o, $v );
	}
}
echo $fail ? "\n$fail FAILED\n" : "\nAll passed\n";
exit( $fail ? 1 : 0 );
