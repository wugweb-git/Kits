<?php
/**
 * The old aw-sourcing-menu and aw-sourcing screen addresses (includes/admin/legacy-slugs.php): each opens the new slug
 * with the other query arguments kept; anything else is left alone.
 *
 * Usage: php plugins/sourceweb/tests/legacy-slugs-test.php
 *
 * @package sourceweb
 */

if ( ! defined( 'ABSPATH' ) && 'cli' === PHP_SAPI ) {
	define( 'ABSPATH', __DIR__ . '/' );
}
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable -- a command-line test.

function add_action() {}

require_once dirname( __DIR__ ) . '/includes/admin/legacy-slugs.php';
require_once dirname( __DIR__ ) . '/includes/admin/menu-model.php';

$fails = 0;
$t     = function ( $ok, $what ) use ( &$fails ) {
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n";
	if ( ! $ok ) {
		++$fails;
	}
};
$base = 'http://example.test/wp-admin/admin.php';

$t( array( 'aw-sourcing-menu' => 'sourceweb', 'aw-sourcing' => 'sourceweb-sourcing' ) === sourceweb_legacy_page_map(), 'the map is the two renamed slugs' );
$t( $base . '?page=sourceweb' === sourceweb_legacy_redirect_url( array( 'page' => 'aw-sourcing-menu' ), $base ), 'aw-sourcing-menu opens sourceweb' );
$t( $base . '?page=sourceweb-sourcing' === sourceweb_legacy_redirect_url( array( 'page' => 'aw-sourcing' ), $base ), 'aw-sourcing opens sourceweb-sourcing' );
$t( $base . '?page=sourceweb-sourcing&tab=workers&runs=7&edit=a%20b.org' === sourceweb_legacy_redirect_url( array( 'page' => 'aw-sourcing', 'tab' => 'workers', 'runs' => '7', 'edit' => 'a b.org' ), $base ), 'tab and the other arguments are kept, in order' );
$t( '' === sourceweb_legacy_redirect_url( array( 'page' => 'sourceweb' ), $base ), 'the new menu slug is left alone' );
$t( '' === sourceweb_legacy_redirect_url( array( 'page' => 'sourceweb-sourcing', 'tab' => 'rules' ), $base ), 'the new page slug is left alone' );
$t( '' === sourceweb_legacy_redirect_url( array( 'page' => 'aw-review' ), $base ), 'To review keeps its slug' );
$t( '' === sourceweb_legacy_redirect_url( array(), $base ), 'no page, no redirect' );
$t( '' === sourceweb_legacy_redirect_url( array( 'page' => array( 'aw-sourcing' ) ), $base ), 'an array page is ignored' );
$t( array() === array_intersect( array_values( sourceweb_legacy_page_map() ), array_keys( sourceweb_legacy_page_map() ) ), 'no target is itself an old slug (no loop)' );
$t( array_values( sourceweb_legacy_page_map() ) === array( SOURCEWEB_SRC_MENU, SOURCEWEB_SRC_PAGE ), 'the targets are the live constants' );

echo $fails ? "$fails failed\n" : "all passed\n";
exit( $fails ? 1 : 0 );
