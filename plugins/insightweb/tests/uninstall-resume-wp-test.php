<?php
/**
 * Resumable uninstall on a real multisite database. The time budget is forced to 0, so each delete cleans one site and stops
 * between two sites (wp_die); the test catches each stop and deletes again, as the admin would. It checks that every site is
 * cleaned exactly by the sequence of deletes (none skipped, the progress option gone at the end), that a site switched off
 * keeps its data, and that the user-wide settings stay because one site is off. Runs in a multisite install with InsightWeb
 * network-active, under a runner that loads WordPress.
 *
 * @package insightweb
 */

// phpcs:disable -- a runner-driven test with WordPress loaded.
if ( ! function_exists( 'wp_insert_site' ) || ! is_multisite() ) {
	echo "SKIP: needs a multisite WordPress\n";
	return;
}

global $wpdb;
$fail = 0;
$ok   = function ( $cond, $name ) use ( &$fail ) {
	echo ( $cond ? 'ok   ' : 'FAIL ' ) . $name . "\n";
	if ( ! $cond ) {
		++$fail;
	}
};

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	define( 'WP_UNINSTALL_PLUGIN', 'insightweb/insightweb.php' ); // uninstall.php exits unless WordPress has defined this.
}
require_once WP_PLUGIN_DIR . '/insightweb/includes/core/site-cleanup.php';
require_once WP_PLUGIN_DIR . '/insightweb/includes/core/uninstall-network.php'; // the functions only: this file calls them itself, and uninstall.php is not run here.

$make = function ( string $slug ) {
	$id = wp_insert_site(
		array(
			'domain'     => get_network()->domain,
			'path'       => '/' . $slug . '/',
			'network_id' => get_network()->id,
			'user_id'    => 1,
			'title'      => 'IW ' . $slug,
		)
	);
	return is_wp_error( $id ) ? 0 : (int) $id;
};

// Four sites with their data on (the switch on), one with its switch off, and the main site (switch off by default).
$on_sites = array( $make( 'iwresa' ), $make( 'iwresb' ), $make( 'iwresc' ), $make( 'iwresd' ) );
$off_site = $make( 'iwresoff' );
$ok( ! in_array( 0, array_merge( $on_sites, array( $off_site ) ), true ), 'five sites created' );

foreach ( $on_sites as $blog ) {
	switch_to_blog( $blog );
	update_option( 'insightweb_delete_data', 1 );
	update_option( 'insightweb_db', 'data-' . $blog );
	update_option( 'insightweb_keys', 'SECRET-' . $blog );
	restore_current_blog();
}
switch_to_blog( $off_site );
update_option( 'insightweb_delete_data', 0 );
update_option( 'insightweb_db', 'kept-' . $off_site );
restore_current_blog();

// The user-wide settings: a value for the user (core's unprefixed key), which must stay because the switched-off site keeps its data.
update_user_meta( 1, 'managetoplevel_page_insightwebcolumnshidden', array( 'x' ) );

// The budget runs out after every site: one site per delete. A stop is a wp_die, caught here as the admin's stop page.
add_filter( 'insightweb_uninstall_budget', function () {
	return 0.0;
} );
add_filter( 'wp_die_handler', function () {
	return function ( $message ) {
		throw new RuntimeException( wp_strip_all_tags( (string) $message ) );
	};
} );

$total  = count( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) );
$passes = 0;
$stops  = array();
$done   = false;
do {
	++$passes;
	try {
		insightweb_uninstall_network();
		$done = true;
	} catch ( RuntimeException $stop ) {
		$stops[] = $stop->getMessage();
	}
} while ( ! $done && $passes < 50 );

$ok( $done, 'the deletes finish (' . $passes . ' deletes, ' . ( $passes - 1 ) . ' stops)' );
$ok( $passes === $total, 'one site per delete: ' . $total . ' sites, ' . $passes . ' deletes' );
$ok( count( $stops ) === $total - 1, 'each delete but the last stops with a message' );
$ok( ! empty( $stops[0] ) && false !== strpos( $stops[0], 'data removed from 1 of ' . $total . ' sites' ), 'the first stop says how far it got: "' . ( $stops[0] ?? '' ) . '"' );
$ok( get_current_blog_id() === get_main_site_id(), 'the current site is restored after the deletes' );

foreach ( $on_sites as $blog ) {
	switch_to_blog( $blog );
	$ok( false === get_option( 'insightweb_db', false ) && false === get_option( 'insightweb_keys', false ), 'site ' . $blog . ' (switch on): its data and its service key are gone' );
	restore_current_blog();
}
switch_to_blog( $off_site );
$ok( 'kept-' . $off_site === get_option( 'insightweb_db', false ), 'the switched-off site keeps its data' );
restore_current_blog();
$ok( false === get_site_option( 'insightweb_uninstall_progress', false ), 'the progress option is gone after the last delete' );
$ok( null !== get_user_meta( 1, 'managetoplevel_page_insightwebcolumnshidden', true ) && '' !== get_user_meta( 1, 'managetoplevel_page_insightwebcolumnshidden', true ), 'the user-wide settings stay: one site was switched off' );

echo $fail ? "$fail FAILED\n" : "all ok\n";
