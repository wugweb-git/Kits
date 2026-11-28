<?php
/**
 * More from Kits: no menu entry, the last tab of the plugin's tab bar, the other six plugins and not itself.
 * Runs tools/validate/more-page-test.php for this plugin. Usage: php plugins/rankweb/tests/more-from-kits-test.php
 */
// phpcs:disable -- a command-line test runner with WordPress stubs.
if ( 'cli' !== PHP_SAPI ) {
	exit;
}

function more_test_stubs() {
	function rankweb_ui_url( $s ) { return "http://example.test/wp-admin/admin.php?page=rankweb&tab=$s"; }
}
$argv = array( '', 'rankweb', 'rankweb', 'includes/more-from-kits.php', 'rankweb_ui_tabs', 'includes/rankweb-ui.php' );
require dirname( __DIR__, 3 ) . '/tools/validate/more-page-test.php';
