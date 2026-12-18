<?php
/**
 * Redirected pages (owner observation 14, 11 Dec 2026): a Search Console address with no Analytics row of its own follows its
 * redirects to the final page, so its Analytics come from there. Plain PHP, no WordPress needed.
 *
 * Usage: php plugins/insightweb/tests/redirect-follow-test.php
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
require_once __DIR__ . '/../includes/functions/observations.php';

$rf_fail = 0;
$rf_chk  = function ( bool $ok, string $what ) use ( &$rf_fail ) {
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n";
	if ( ! $ok ) {
		++$rf_fail;
	}
};

// The Agra pair: Search Console still reports /directory/agra/, which redirects to /directory/uttar-pradesh/agra/.
$rf_from = insightweb_si_page_join_key( '/directory/agra/', 'add' );
$rf_to   = insightweb_si_page_join_key( '/directory/uttar-pradesh/agra/', 'add' );
$rf_map  = array( $rf_from => $rf_to );

// 1. The redirected address resolves to the page its visitors land on.
$rf_chk( $rf_to === insightweb_si_follow_redirects( $rf_from, $rf_map ), 'agra: /directory/agra/ follows its redirect to /directory/uttar-pradesh/agra/' );

// 2. An address with no redirect is returned unchanged.
$rf_chk( $rf_to === insightweb_si_follow_redirects( $rf_to, $rf_map ), 'a page with no redirect is returned as it is' );

// 3. A chain resolves to its last page, and a loop stops instead of running on.
$rf_chain = array( '/a/' => '/b/', '/b/' => '/c/' );
$rf_chk( '/c/' === insightweb_si_follow_redirects( '/a/', $rf_chain ), 'a chain of two redirects resolves to the last page' );
$rf_loop  = array( '/a/' => '/b/', '/b/' => '/a/' );
$rf_chk( in_array( insightweb_si_follow_redirects( '/a/', $rf_loop ), array( '/a/', '/b/' ), true ), 'a loop of redirects stops' );

// 4. At most five hops are followed.
$rf_long = array();
for ( $rf_i = 0; $rf_i < 7; $rf_i++ ) {
	$rf_long[ "/p{$rf_i}/" ] = '/p' . ( $rf_i + 1 ) . '/';
}
$rf_chk( '/p5/' === insightweb_si_follow_redirects( '/p0/', $rf_long, 5 ), 'at most five hops are followed (stops at /p5/)' );

// 5. The uttarakhand pair: both addresses join to one key, so Search Console and Analytics meet on it.
$rf_chk( insightweb_si_page_join_key( '/directory/uttarakhand', 'add' ) === insightweb_si_page_join_key( '/directory/uttarakhand/', 'add' ), 'uttarakhand: with and without the trailing slash, one join key' );

echo $rf_fail ? "$rf_fail failed\n" : "all ok\n";
if ( basename( __FILE__ ) === basename( (string) ( $_SERVER['SCRIPT_FILENAME'] ?? '' ) ) ) {
	exit( $rf_fail ? 1 : 0 );
}
