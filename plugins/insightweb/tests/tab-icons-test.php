<?php
/**
 * Test (no WordPress): every tab in the tab bar has an icon from the plugin's own set, never the plain dot. The tab keys are
 * listed here.
 *
 * Usage: php plugins/insightweb/tests/tab-icons-test.php
 *
 * @package insightweb
 */

define( 'ABSPATH', '/' );
function __( $s ) { return $s; }
function esc_html( $s ) { return $s; }
function add_filter() {}
function add_action() {}
require_once dirname( __DIR__ ) . '/includes/insightweb-icons.php';
require_once dirname( __DIR__ ) . '/admin/components.php';

$fails = 0;
function t( $ok, $name ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { ++$fails; } }

// Every tab: the three fixed ones and each one a file adds through insightweb_si_tabs.
$keys = array( 'overview', 'recommendations', 'keywords', 'rising', 'pages', 'links', 'clarity', 'server', 'checklist', 'skills', 'more', 'settings' );
foreach ( $keys as $k ) {
	$hit = false;
	foreach ( array_merge( glob( dirname( __DIR__ ) . '/admin/pages/*.php' ), array( dirname( __DIR__ ) . '/includes/more-from-kits.php' ) ) as $f ) {
		$hit = $hit || ( false !== strpos( (string) file_get_contents( $f ), "'$k'" ) );
	}
	t( $hit || in_array( $k, array( 'overview', 'keywords', 'settings' ), true ), "tab $k exists in the plugin" );
}
$set = insightweb_icon_set();
foreach ( $keys as $k ) {
	$icon = insightweb_tab_icon( $k );
	t( 'dot' !== $icon && isset( $set[ $icon ] ), "tab $k has an icon from the set ($icon)" );
}
echo $fails ? "\n$fails failed\n" : "\nall ok\n";
exit( $fails ? 1 : 0 );
