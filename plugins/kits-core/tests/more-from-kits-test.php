<?php
/**
 * More from Kits: no menu entry, the last tab of the plugin's tab bar, the other six plugins and not itself.
 * Runs tools/validate/more-page-test.php for this plugin. Usage: php plugins/kits-core/tests/more-from-kits-test.php
 */
// phpcs:disable -- a command-line test runner with WordPress stubs.
if ( 'cli' !== PHP_SAPI ) {
	exit;
}

function more_test_stubs() {
	function kits_admin_tabs_list() {
		$out = array();
		foreach ( array( 'kits' => 'Home', 'kits-options' => 'Theme Options', 'kits-settings' => 'Settings', 'kits-tools' => 'Tools', 'kits-help' => 'Help' ) as $k => $l ) {
			$out[ $k ] = array( $l, 'admin.php?page=' . $k, 'read' );
		}
		return $out;
	}
}
$argv = array( '', 'kits-core', 'kits', 'includes/more-products.php', 'kits_frame_tabs', 'includes/admin-kits-frame.php' );
require dirname( __DIR__, 3 ) . '/tools/validate/more-page-test.php';
