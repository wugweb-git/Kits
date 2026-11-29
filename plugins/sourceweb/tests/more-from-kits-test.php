<?php
/**
 * More from Kits: no menu entry, the last tab of the plugin's tab bar, the other six plugins and not itself.
 * Runs tools/validate/more-page-test.php for this plugin. Usage: php plugins/sourceweb/tests/more-from-kits-test.php
 */
// phpcs:disable -- a command-line test runner with WordPress stubs.
if ( 'cli' !== PHP_SAPI ) {
	exit;
}

function more_test_stubs() {
	define( 'SOURCEWEB_SRC_CAP', 'read' );
	function sourceweb_ui_setup_screens() { return array( 'rules' => 'Rules', 'places' => 'Places', 'ai' => 'AI models', 'workers' => 'Workers' ); }
	function sourceweb_ui_caps() { return array_fill_keys( array( 'dashboard', 'review', 'enrichment', 'sources', 'keywords', 'rules', 'ai', 'places', 'workers', 'logs', 'settings' ), 'read' ); }
	function sourceweb_ui_url( $s ) { return "http://example.test/wp-admin/admin.php?page=sourceweb&tab=$s"; }
}
$argv = array( '', 'sourceweb', 'sourceweb', 'includes/more-from-kits.php', 'sourceweb_ui_tabs', 'includes/admin/sourceweb-ui.php' );
require dirname( __DIR__, 3 ) . '/tools/validate/more-page-test.php';
