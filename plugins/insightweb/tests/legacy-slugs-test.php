<?php
/**
 * The old aw-search-insights address (includes/legacy-slugs.php) opens the new slug with the other query arguments
 * kept; anything else is left alone.
 *
 * Usage: php plugins/insightweb/tests/legacy-slugs-test.php
 *
 * @package insightweb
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

$t( array( 'aw-search-insights' => 'insightweb' ) === insightweb_legacy_page_map(), 'the map is the one renamed screen' );
$t( $base . '?page=insightweb' === insightweb_legacy_redirect_url( array( 'page' => 'aw-search-insights' ), $base ), 'the old address opens the new slug' );
$t( $base . '?page=insightweb&tab=settings&x=a%20b' === insightweb_legacy_redirect_url( array( 'page' => 'aw-search-insights', 'tab' => 'settings', 'x' => 'a b' ), $base ), 'other query arguments are kept, in order' );
$t( '' === insightweb_legacy_redirect_url( array( 'page' => 'insightweb' ), $base ), 'the new slug is left alone' );
$t( '' === insightweb_legacy_redirect_url( array(), $base ), 'no page, no redirect' );
$t( '' === insightweb_legacy_redirect_url( array( 'page' => array( 'aw-search-insights' ) ), $base ), 'an array page is ignored' );
$t( 0 === strpos( (string) insightweb_legacy_redirect_url( array( 'page' => 'AW-Search-Insights' ), $base ), $base . '?page=insightweb' ), 'matched in lower case' );

echo $fails ? "\n$fails FAILED\n" : "\nall passed\n";
exit( $fails ? 1 : 0 );
