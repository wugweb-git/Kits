<?php
/**
 * The old aw-claims address (includes/legacy-slugs.php): it opens the new slug on edit.php (or admin.php) with the other
 * query arguments kept (post_type, entry, done); anything else is left alone.
 *
 * Usage: php plugins/directoryweb/tests/legacy-slugs-test.php
 *
 * @package directoryweb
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
$edit = 'http://example.test/wp-admin/edit.php';

$t( array( 'aw-claims' => 'directoryweb-claims' ) === directoryweb_legacy_page_map(), 'the map is the one renamed slug' );
$t( $edit . '?post_type=aw_listing&page=directoryweb-claims' === directoryweb_legacy_redirect_url( array( 'post_type' => 'aw_listing', 'page' => 'aw-claims' ), $edit ), 'aw-claims opens directoryweb-claims under the listing type' );
$t( $edit . '?post_type=aw_listing&page=directoryweb-claims&entry=41&done=approved' === directoryweb_legacy_redirect_url( array( 'post_type' => 'aw_listing', 'page' => 'aw-claims', 'entry' => '41', 'done' => 'approved' ), $edit ), 'the entry and the notice are kept, in order' );
$t( '' === directoryweb_legacy_redirect_url( array( 'post_type' => 'aw_listing', 'page' => 'directoryweb-claims' ), $edit ), 'the new slug is left alone' );
$t( '' === directoryweb_legacy_redirect_url( array(), $edit ), 'no page, no redirect' );
$t( '' === directoryweb_legacy_redirect_url( array( 'page' => array( 'aw-claims' ) ), $edit ), 'an array page is ignored' );
$t( 0 === strpos( directoryweb_legacy_redirect_url( array( 'page' => 'AW-CLAIMS' ), $edit ), $edit . '?page=directoryweb-claims' ), 'the slug is matched as WordPress reads it (lower case)' );
$t( array() === array_intersect( array_values( directoryweb_legacy_page_map() ), array_keys( directoryweb_legacy_page_map() ) ), 'no target is itself an old slug (no loop)' );

echo $fails ? "$fails failed\n" : "all passed\n";
exit( $fails ? 1 : 0 );
