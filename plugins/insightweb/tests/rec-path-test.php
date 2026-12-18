<?php
/**
 * The page path a recommendation targets (bug 1 of the 18 Dec list): insightweb_rec_path() keeps the query only where the
 * address is a plain-permalink page (?p=, ?page_id=), and drops tracking and search parameters, fragments and empty values.
 * The path key keeps the same query, so two plain-permalink pages are not merged into one target.
 *
 * Usage: php plugins/insightweb/tests/rec-path-test.php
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
require_once __DIR__ . '/../includes/functions/rec-sources.php';
require_once __DIR__ . '/../includes/functions/recommendations.php';

$fail = 0;
$n    = 0;
function rp_check( $ok, $what ) {
	global $fail, $n;
	++$n;
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n";
	if ( ! $ok ) {
		++$fail;
	}
}

// 1. The path a target is stored with.
$cases = array(
	'https://example.test/news/x/'                  => '/news/x/',
	'https://example.test/news/x/?utm_source=mail#top' => '/news/x/',
	'https://example.test/news/x/?gclid=abc'        => '/news/x/',
	'https://example.test'                          => '/',
	'https://example.test/?s=term'                  => '/',
	'https://example.test/?p=12'                    => '/?p=12',
	'https://example.test/?p=12&utm_source=mail'    => '/?p=12',
	'https://example.test/?p=12#comments'           => '/?p=12',
	'https://example.test/?page_id=7&fbclid=z'      => '/?page_id=7',
	'https://example.test/?p='                      => '/',
	'/?p=13'                                        => '/?p=13',
	'https://example.test/news/x/?p=12'             => '/news/x/?p=12',
);
foreach ( $cases as $url => $want ) {
	$got = insightweb_rec_path( $url );
	rp_check( $got === $want, 'path of ' . $url . ' is ' . $want . ( $got === $want ? '' : ' (got ' . $got . ')' ) );
}

// 2. Two plain-permalink pages are two targets, and a page with its tracking parameter is the same target as without it.
rp_check( insightweb_rec_path_key( '/?p=12' ) !== insightweb_rec_path_key( '/?p=13' ), 'key: ?p=12 and ?p=13 are different targets' );
rp_check( insightweb_rec_path_key( '/?page_id=7' ) !== insightweb_rec_path_key( '/' ), 'key: ?page_id=7 is not the home page' );
rp_check( insightweb_rec_path_key( '/?p=12&utm_source=mail' ) === insightweb_rec_path_key( '/?p=12' ), 'key: a tracking parameter is ignored' );
rp_check( insightweb_rec_path_key( '/news/x/?utm=1' ) === '/news/x', 'key: a tracking query on a normal page gives the plain path (no trailing slash, as before)' );
rp_check( insightweb_rec_path_key( '/index.html' ) === '/' && insightweb_rec_path_key( '/A/b/index.php?x=1' ) === '/a/b', 'key: the existing spelling rules are unchanged' );

echo $fail ? "$fail of $n failed\n" : "All $n passed\n";
exit( $fail ? 1 : 0 );
