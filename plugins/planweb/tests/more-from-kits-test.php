<?php
/**
 * More from Kits: no menu entry, the last tab of the plugin's tab bar, the other six plugins and not itself.
 * Runs tools/validate/more-page-test.php for this plugin. Usage: php plugins/planweb/tests/more-from-kits-test.php
 */
// phpcs:disable -- a command-line test runner with WordPress stubs.
if ( 'cli' !== PHP_SAPI ) {
	exit;
}

function more_test_stubs() {
	function planweb_ui_cap( $s ) { return 'read'; }
	function planweb_url( $a = array() ) { return 'http://example.test/wp-admin/admin.php?page=planweb&' . http_build_query( $a ); }
	function wp_date( $f ) { return gmdate( $f ); }
	function planweb_ui_url( $s ) { return "http://example.test/wp-admin/admin.php?page=planweb&tab=$s"; }
}
$argv = array( '', 'planweb', 'planweb', 'includes/more-from-kits.php', 'planweb_ui_tabs', 'includes/planweb-ui.php' );
require dirname( __DIR__, 3 ) . '/tools/validate/more-page-test.php';
