<?php
/**
 * More from Kits: no menu entry, the last tab of the plugin's tab bar, the other six plugins and not itself.
 * Runs tools/validate/more-page-test.php for this plugin. Usage: php plugins/insightweb/tests/more-from-kits-test.php
 */
// phpcs:disable -- a command-line test runner with WordPress stubs.
if ( 'cli' !== PHP_SAPI ) {
	exit;
}

// InsightWeb's tab list is the Search Insights tab list: More from Kits is a tab of it, after Settings, never in the middle.
$gen = file_get_contents( dirname( __DIR__ ) . '/includes/more-from-kits.php' );
$bad = 0;
$chk = function ( $n, $c ) use ( &$bad ) { if ( ! $c ) { $bad++; echo "FAIL: insightweb: $n\n"; } };
$chk( 'the tab is added through the existing insightweb_si_tabs filter, late', (bool) preg_match( "/add_filter\(\s*'insightweb_si_tabs'.*?9999\s*\);/s", $gen ) );
$chk( 'the tab draws the cards on its tab action', false !== strpos( $gen, "'insightweb_si_tab_more'" ) );
$chk( 'no submenu entry', false === strpos( $gen, 'add_submenu_page' ) );
$ui = file_get_contents( dirname( __DIR__ ) . '/includes/insightweb-ui.php' );
$chk( 'the shell moves the tab after Settings before drawing', strpos( $ui, 'insightweb_more_last(' ) < strpos( $ui, 'kits_shell_app(' ) );
if ( $bad ) {
	echo "$bad failed\n";
	exit( 1 );
}
$argv = array( '', 'insightweb', 'insightweb', 'includes/more-from-kits.php' );
require dirname( __DIR__, 3 ) . '/tools/validate/more-page-test.php';
