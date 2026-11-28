<?php
/**
 * The old aw-dates address (includes/legacy-slugs.php): it opens planweb-dates (which opens the Calendar) with the month
 * and every other query argument kept; anything else is left alone.
 *
 * Usage: php plugins/planweb/tests/legacy-slugs-test.php
 *
 * @package planweb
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

$t( array( 'aw-dates' => 'planweb-dates' ) === planweb_legacy_page_map(), 'the map is the one renamed slug' );
$t( $base . '?page=planweb-dates' === planweb_legacy_redirect_url( array( 'page' => 'aw-dates' ), $base ), 'aw-dates opens planweb-dates' );
$t( $base . '?page=planweb-dates&m=2026-11' === planweb_legacy_redirect_url( array( 'page' => 'aw-dates', 'm' => '2026-11' ), $base ), 'the month is kept' );
$t( '' === planweb_legacy_redirect_url( array( 'page' => 'planweb-dates' ), $base ), 'the new slug is left alone' );
$t( '' === planweb_legacy_redirect_url( array( 'page' => 'planweb' ), $base ), 'the Calendar slug is left alone' );
$t( '' === planweb_legacy_redirect_url( array(), $base ), 'no page, no redirect' );
$t( '' === planweb_legacy_redirect_url( array( 'page' => array( 'aw-dates' ) ), $base ), 'an array page is ignored' );
$t( array() === array_intersect( array_values( planweb_legacy_page_map() ), array_keys( planweb_legacy_page_map() ) ), 'no target is itself an old slug (no loop)' );

echo $fails ? "$fails failed\n" : "all passed\n";
exit( $fails ? 1 : 0 );
