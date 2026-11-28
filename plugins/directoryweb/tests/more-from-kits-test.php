<?php
/**
 * More from Kits: no menu entry, the last tab of the plugin's tab bar, the other six plugins and not itself.
 * Runs tools/validate/more-page-test.php for this plugin. Usage: php plugins/directoryweb/tests/more-from-kits-test.php
 */
// phpcs:disable -- a command-line test runner with WordPress stubs.
if ( 'cli' !== PHP_SAPI ) {
	exit;
}

function more_test_stubs() {
	define( 'DIRECTORYWEB_LISTINGS_CAP', 'edit_posts' );
	function directoryweb_ui_url( $s ) { return "http://example.test/wp-admin/admin.php?page=directoryweb&tab=$s"; }
	function directoryweb_post_type() { return 'listing'; }
	function directoryweb_place_intros_url() { return 'http://example.test/wp-admin/admin.php?page=place-intros'; }
}
$argv = array( '', 'directoryweb', 'directoryweb', 'includes/more-from-kits.php', 'directoryweb_ui_tabs', 'includes/directoryweb-ui.php' );
require dirname( __DIR__, 3 ) . '/tools/validate/more-page-test.php';
