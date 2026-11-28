<?php
/**
 * The old aw-* page slugs of Kits Core's screens (includes/legacy-slugs.php): each opens the new slug with the other
 * query arguments kept, on admin.php, upload.php or edit.php; anything else is left alone; a site layer adds its own
 * through kits_legacy_page_map; the map has no old slug as a target.
 *
 * Usage: php plugins/kits-core/tests/legacy-slugs-tests.php
 *
 * @package kits-core
 */

if ( ! defined( 'ABSPATH' ) && 'cli' === PHP_SAPI ) {
	define( 'ABSPATH', __DIR__ . '/' );
}
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable -- a command-line test.

function add_action() {}

$GLOBALS['t_filters'] = array();
function add_filter( $hook, $cb ) {
	$GLOBALS['t_filters'][ $hook ][] = $cb;
}
function apply_filters( $hook, $value ) {
	foreach ( $GLOBALS['t_filters'][ $hook ] ?? array() as $cb ) {
		$value = $cb( $value );
	}
	return $value;
}

require_once dirname( __DIR__ ) . '/includes/legacy-slugs.php';

$fails = 0;
$t     = function ( $ok, $what ) use ( &$fails ) {
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n";
	if ( ! $ok ) {
		++$fails;
	}
};
$admin  = 'http://example.test/wp-admin/admin.php';
$upload = 'http://example.test/wp-admin/upload.php';

$want = array(
	'aw-classification'   => 'kits-classification',
	'aw-media-webp'       => 'kits-media-webp',
	'aw-media-duplicates' => 'kits-media-duplicates',
	'aw-modules'          => 'kits-modules',
	'aw-dates'            => 'planweb-dates',
);
$t( $want === kits_legacy_page_map(), 'the map is the five renamed screens' );
foreach ( $want as $old => $new ) {
	$t( $admin . '?page=' . $new === kits_legacy_redirect_url( array( 'page' => $old ), $admin ), "$old opens $new" );
}
$t( $upload . '?page=kits-media-duplicates&group=3&paged=2' === kits_legacy_redirect_url( array( 'page' => 'aw-media-duplicates', 'group' => '3', 'paged' => '2' ), $upload ), 'the other arguments are kept, in order, on upload.php' );
$t( $admin . '?m=2026-11&page=planweb-dates' === kits_legacy_redirect_url( array( 'm' => '2026-11', 'page' => 'aw-dates' ), $admin ), 'an argument before page is kept' );
$t( '' === kits_legacy_redirect_url( array( 'page' => 'kits-media-webp' ), $upload ), 'the new slug is left alone' );
$t( '' === kits_legacy_redirect_url( array( 'page' => 'aw-site-check' ), $admin ), 'the older redirects (admin-menu.php) are not repeated here' );
$t( '' === kits_legacy_redirect_url( array(), $admin ), 'no page, no redirect' );
$t( '' === kits_legacy_redirect_url( array( 'page' => array( 'aw-modules' ) ), $admin ), 'an array page is ignored' );
$t( 0 === strpos( kits_legacy_redirect_url( array( 'page' => 'AW-MODULES' ), $admin ), $admin . '?page=kits-modules' ), 'the slug is matched as WordPress reads it (lower case)' );
$t( array() === array_intersect( array_values( kits_legacy_page_map() ), array_keys( kits_legacy_page_map() ) ), 'no target is itself an old slug (no loop)' );

add_filter( 'kits_legacy_page_map', fn( $m ) => $m + array( 'aw-media-reuse' => 'kits-media-reuse' ) );
$t( $upload . '?page=kits-media-reuse' === kits_legacy_redirect_url( array( 'page' => 'aw-media-reuse' ), $upload ), 'a site layer adds its own old slug through the filter' );

echo $fails ? "$fails failed\n" : "all passed\n";
exit( $fails ? 1 : 0 );
