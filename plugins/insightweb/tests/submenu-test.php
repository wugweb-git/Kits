<?php
/**
 * The InsightWeb submenu: one entry per tab, in the order of the tab bar, no "More from Kits", no Sourcing keywords, the
 * tab's own capability, and every entry links to its tab's address. Loads only the functions under test.
 *
 * Usage: php plugins/insightweb/tests/submenu-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
const INSIGHTWEB_SI_SLUG = 'insightweb';
$GLOBALS['TABS'] = array();
function __( $s ) { return $s; }
function add_filter() {}
function add_action() {}
function apply_filters( $t, $v ) { return 'insightweb_si_tabs' === $t ? $GLOBALS['TABS'] : $v; }
function sanitize_key( $k ) { return strtolower( preg_replace( '/[^a-z0-9_\-]/i', '', (string) $k ) ); }

$src = file_get_contents( dirname( __DIR__ ) . '/admin/menu.php' ) . file_get_contents( dirname( __DIR__ ) . '/admin/tab-nav.php' );
foreach ( array( 'insightweb_si_extra_tabs', 'insightweb_si_submenu_items', 'insightweb_si_submenu_slug' ) as $fn ) {
	preg_match( '/\nfunction ' . $fn . '\(.*?\n}\n/s', $src, $m );
	eval( $m[0] );
}
$tabs = file_get_contents( dirname( __DIR__ ) . '/includes/core/tabs.php' );
preg_match( '/\nfunction insightweb_tab_order\(.*?\n}\n/s', $tabs, $m );
eval( $m[0] );

$fails = 0;
function t( $ok, $name ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { ++$fails; } }

$GLOBALS['TABS'] = array(
	'checklist' => 'Check list', 'server' => 'Server', 'clarity' => 'Clarity', 'links' => 'Backlinks', 'pages' => 'Pages', 'rising' => 'Rising',
	'more' => 'More from Kits', 'sourcing' => 'Sourcing keywords',
);
$items = insightweb_si_submenu_items();
t( array( 'overview', 'keywords', 'rising', 'pages', 'links', 'clarity', 'server', 'checklist', 'settings' ) === array_keys( $items ), 'submenu order = tab bar order, Settings last' );
t( ! isset( $items['more'] ) && ! isset( $items['sourcing'] ), 'no More from Kits and no Sourcing keywords entry' );
t( 'insightweb' === insightweb_si_submenu_slug( 'overview' ) && 'admin.php?page=insightweb&tab=server' === insightweb_si_submenu_slug( 'server' ), 'entries link to their tab address' );
$menu = file_get_contents( dirname( __DIR__ ) . '/admin/menu.php' );
t( 1 === substr_count( $menu, 'add_submenu_page(' ) && false !== strpos( $menu, 'insightweb_si_cap(), INSIGHTWEB_SI_SLUG' ), 'one submenu entry only (the tab bar on the page is the one menu), with the tab capability (insightweb_si_cap())' );
$GLOBALS['TABS'] = array();
t( array( 'overview', 'keywords', 'settings' ) === array_keys( insightweb_si_submenu_items() ), 'with no other tabs: Overview, Keywords, Settings' );
echo $fails ? "\n$fails failed\n" : "\nall ok\n";
exit( $fails ? 1 : 0 );
