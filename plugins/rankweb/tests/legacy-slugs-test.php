<?php
/**
 * The old aw-seo-* screen addresses and the six tool screens' aw-* ones (includes/legacy-slugs.php): each opens the new slug with the other query
 * arguments kept; anything else is left alone; the map has no old slug as a target.
 *
 * Usage: php plugins/rankweb/tests/legacy-slugs-test.php
 *
 * @package rankweb
 */

if ( ! defined( 'ABSPATH' ) && 'cli' === PHP_SAPI ) {
	define( 'ABSPATH', __DIR__ . '/' );
}
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable -- a command-line test.

function add_action() {}

require_once dirname( __DIR__ ) . '/includes/legacy-slugs.php';

$fails = 0;
$t     = function ( $ok, $what ) use ( &$fails ) {
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n";
	if ( ! $ok ) {
		++$fails;
	}
};
$base = 'http://example.test/wp-admin/admin.php';

$want = array(
	'aw-seo-plus'     => 'rankweb',
	'aw-seo-insights' => 'rankweb-insights',
	'aw-seo-modules'  => 'rankweb-modules',
	'aw-seo-settings' => 'rankweb-settings',
	'aw-seo-csv'      => 'rankweb-csv',
	'aw-faq'          => 'rankweb-faq',
	'aw-links'        => 'rankweb-links',
	'aw-images'       => 'rankweb-images',
	'aw-redirects'    => 'rankweb-redirects',
	'aw-transport'    => 'rankweb-transport',
	'aw-webp'         => 'rankweb-webp',
);
$t( $want === rankweb_legacy_page_map(), 'the map is the eleven renamed screens' );
foreach ( $want as $old => $new ) {
	$t( $base . '?page=' . $new === rankweb_legacy_redirect_url( array( 'page' => $old ), $base ), "$old opens $new" );
}
$t( $base . '?page=rankweb-settings&tab=search-insights&x=a%20b' === rankweb_legacy_redirect_url( array( 'page' => 'aw-seo-settings', 'tab' => 'search-insights', 'x' => 'a b' ), $base ), 'other query arguments are kept, in order' );
$t( $base . '?imported=1&page=rankweb-csv' === rankweb_legacy_redirect_url( array( 'imported' => '1', 'page' => 'aw-seo-csv' ), $base ), 'an argument before page is kept' );
$t( '' === rankweb_legacy_redirect_url( array( 'page' => 'rankweb' ), $base ), 'the new slug is left alone' );
$t( $base . '?page=rankweb-links&view=silos' === rankweb_legacy_redirect_url( array( 'page' => 'aw-links', 'view' => 'silos' ), $base ), 'a tool screen keeps its view' );
$t( '' === rankweb_legacy_redirect_url( array( 'page' => 'rankweb-faq' ), $base ), 'a new tool screen slug is left alone' );
$t( '' === rankweb_legacy_redirect_url( array(), $base ), 'no page, no redirect' );
$t( '' === rankweb_legacy_redirect_url( array( 'page' => array( 'aw-seo-plus' ) ), $base ), 'an array page is ignored' );
$t( 0 === strpos( (string) rankweb_legacy_redirect_url( array( 'page' => 'AW-SEO-PLUS' ), $base ), $base . '?page=rankweb' ), 'the slug is matched as WordPress reads it (lower case)' );
$t( array() === array_intersect( array_values( rankweb_legacy_page_map() ), array_keys( rankweb_legacy_page_map() ) ), 'no target is itself an old slug (no loop)' );

echo $fails ? "$fails failed\n" : "all passed\n";
exit( $fails ? 1 : 0 );
