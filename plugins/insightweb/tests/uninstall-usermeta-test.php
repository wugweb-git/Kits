<?php
/**
 * Uninstall with "Delete this plugin's data" on removes InsightWeb's per-user settings, with the keys as WordPress stores
 * them. update_user_option() stores a key under the site's table prefix (wp_insightweb_keywords_per_page on the first site,
 * wp_3_insightweb_keywords_per_page on site 3 of a network), so each site removes its own prefixed keys and no other site's.
 * Two keys are not per site: insightweb_seo_dash_range (update_user_meta, one value for the user across the network).
 * It is removed only when every site of the network has the switch on, because another site may still keep its data.
 *
 * Usage: php plugins/insightweb/tests/uninstall-usermeta-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
$root = dirname( __DIR__ );
define( 'ABSPATH', $root . '/' );
require_once __DIR__ . '/uninstall-standins.php';
require_once $root . '/includes/core/site-cleanup.php';

$failed = 0;
$check  = function ( bool $ok, string $what ) use ( &$failed ): void {
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n";
	if ( ! $ok ) {
		++$failed;
	}
};
$backup = static function () { return true; }; // the backup is written; a stand-in stands for it.

// The keys one site's Screen Options and hidden columns are stored under, with the first site's prefix (wp_).
$own_keys = array(
	'insightweb_keywords_per_page',
	'insightweb_sourcing_keywords_per_page',
	'insightweb_server_per_page',
	'insightweb_rising_per_page',
	'insightweb_links_per_page',
	'insightweb_clarity_per_page',
	'insightweb_pages_per_page',
	'insightweb_checklist_per_page',
	'managetoplevel_page_insightwebcolumnshidden',
);
// Keys that belong to WordPress or another plugin, and must stay.
$menu = file_get_contents( $root . '/admin/menu.php' );
$check( false !== strpos( $menu, "const INSIGHTWEB_SI_SLUG = 'insightweb';" ), 'the screen ids the uninstall deletes use the slug of admin/menu.php' );
$others = array( 'wp_capabilities', 'wp_rankweb_seo', 'wp_managedashboardcolumnshidden', 'nickname', 'wp_2_insightweb_unrelated_setting' );
$range  = 'insightweb_seo_dash_range';

$fill = function ( string $prefix ) use ( $own_keys ) {
	$GLOBALS['iw_usermeta'] = array();
	foreach ( $own_keys as $k ) {
		$GLOBALS['iw_usermeta'][ $prefix . $k ] = 'x';
	}
	foreach ( array( 'wp_capabilities', 'wp_rankweb_seo', 'wp_managedashboardcolumnshidden', 'nickname', 'wp_2_insightweb_unrelated_setting' ) as $k ) {
		$GLOBALS['iw_usermeta'][ $k ] = 'x';
	}
	$GLOBALS['iw_usermeta'][ 'insightweb_seo_dash_range' ] = 'x';
};

// 1. A single site, switch on: its keys go, the user-wide range goes (this is the only site), others stay.
$fill( 'wp_' );
$GLOBALS['iw_opts'][1] = array( 'insightweb_delete_data' => 1, 'insightweb_db' => array( 'x' => 1 ) );
iw_set_blog( 1 );
insightweb_uninstall_site( $backup, true );
$left = array_keys( $GLOBALS['iw_usermeta'] );
$check( 0 === count( array_intersect( $left, array_map( fn( $k ) => 'wp_' . $k, $own_keys ) ) ), 'single site: all eight per-page keys and the hidden-column key are deleted (wp_ prefix)' );
$check( ! in_array( $range, $left, true ), 'single site: the user-wide dashboard range is deleted' );
$check( count( array_intersect( $left, $others ) ) === count( $others ), 'single site: WordPress and other plugins\' user meta is kept' );

// 2. A network, switch on at site 1 and off at site 3. Only site 1 is cleaned, and the range is not removed.
$fill( 'wp_' );
foreach ( $own_keys as $k ) {
	$GLOBALS['iw_usermeta'][ 'wp_3_' . $k ] = 'x'; // site 3's own settings
}
$GLOBALS['iw_opts'][1] = array( 'insightweb_delete_data' => 1 );
$GLOBALS['iw_opts'][3] = array( 'insightweb_delete_data' => 0 );
$check( function_exists( 'insightweb_delete_data_everywhere' ) && false === insightweb_delete_data_everywhere( array( 1, 3 ) ), 'network: not every site has the switch on, so the user-wide range is kept (helper says false)' );
iw_set_blog( 1 );
insightweb_uninstall_site( $backup, false );
iw_set_blog( 3 );
insightweb_uninstall_site( $backup, false ); // switch off on site 3: nothing of its goes
$left = array_keys( $GLOBALS['iw_usermeta'] );
$check( 0 === count( array_intersect( $left, array_map( fn( $k ) => 'wp_' . $k, $own_keys ) ) ), 'network, site 1 on: site 1\'s prefixed keys are deleted' );
$check( count( array_intersect( $left, array_map( fn( $k ) => 'wp_3_' . $k, $own_keys ) ) ) === count( $own_keys ), 'network, site 1 on: site 3 with the switch off keeps its own settings' );
$check( in_array( $range, $left, true ), 'network, site 1 on only: the user-wide dashboard range is kept' );
$check( count( array_intersect( $left, $others ) ) === count( $others ), 'network: WordPress and other plugins\' user meta is kept' );

// 3. A network, switch on at every site: every site's keys go, and the range goes with them.
$fill( 'wp_' );
foreach ( $own_keys as $k ) {
	$GLOBALS['iw_usermeta'][ 'wp_3_' . $k ] = 'x';
}
$GLOBALS['iw_opts'][1] = array( 'insightweb_delete_data' => 1 );
$GLOBALS['iw_opts'][3] = array( 'insightweb_delete_data' => 1 );
$check( function_exists( 'insightweb_delete_data_everywhere' ) && true === insightweb_delete_data_everywhere( array( 1, 3 ) ), 'network: every site has the switch on (helper says true)' );
iw_set_blog( 1 );
insightweb_uninstall_site( $backup, true );
iw_set_blog( 3 );
insightweb_uninstall_site( $backup, true );
$left = array_keys( $GLOBALS['iw_usermeta'] );
$check( 0 === count( array_intersect( $left, array_merge( array_map( fn( $k ) => 'wp_' . $k, $own_keys ), array_map( fn( $k ) => 'wp_3_' . $k, $own_keys ) ) ) ), 'network, all on: every site\'s keys are deleted' );
$check( ! in_array( $range, $left, true ), 'network, all on: the user-wide dashboard range is deleted' );

// 4. WordPress core saves the hidden columns UNPREFIXED: update_user_meta( $id, "manage{$page}columnshidden" ) in
// wp-admin/includes/ajax-actions.php, so the key is managetoplevel_page_insightwebcolumnshidden on every site. It is user-wide
// like the dashboard range: it goes with the user-wide step only, so a mixed network keeps it.
$core_key = 'managetoplevel_page_insightwebcolumnshidden';
$fill_core = function () use ( $core_key ) {
	$GLOBALS['iw_usermeta'] = array( $core_key => 'x', 'managedashboardcolumnshidden' => 'x', 'nickname' => 'x' );
};

$fill_core();
$GLOBALS['iw_opts'][1] = array( 'insightweb_delete_data' => 1 );
iw_set_blog( 1 );
insightweb_uninstall_site( $backup, true );
$check( ! array_key_exists( $core_key, $GLOBALS['iw_usermeta'] ), 'core-written hidden columns key is deleted on a single site with the switch on' );
$check( array_key_exists( 'managedashboardcolumnshidden', $GLOBALS['iw_usermeta'] ) && array_key_exists( 'nickname', $GLOBALS['iw_usermeta'] ), 'core-written key: other users\' meta (dashboard columns, nickname) is kept' );

$fill_core();
$GLOBALS['iw_opts'][1] = array( 'insightweb_delete_data' => 1 );
$GLOBALS['iw_opts'][3] = array( 'insightweb_delete_data' => 0 );
iw_set_blog( 1 );
insightweb_uninstall_site( $backup, false );
$check( array_key_exists( $core_key, $GLOBALS['iw_usermeta'] ), 'core-written key: a mixed network keeps it (the switch is off at site 3)' );

$fill_core();
$GLOBALS['iw_opts'][1] = array( 'insightweb_delete_data' => 1 );
$GLOBALS['iw_opts'][3] = array( 'insightweb_delete_data' => 1 );
iw_set_blog( 1 );
insightweb_uninstall_site( $backup, true );
$check( ! array_key_exists( $core_key, $GLOBALS['iw_usermeta'] ), 'core-written key: deleted when every site of the network has the switch on' );

// The submenu entry (same slug) is a second screen id InsightWeb registers: its unprefixed key goes with the user-wide step too.
$GLOBALS['iw_usermeta'] = array( 'manageinsightweb_page_insightwebcolumnshidden' => 'x', 'nickname' => 'x' );
$GLOBALS['iw_opts'][1] = array( 'insightweb_delete_data' => 1 );
iw_set_blog( 1 );
insightweb_uninstall_site( $backup, true );
$check( ! array_key_exists( 'manageinsightweb_page_insightwebcolumnshidden', $GLOBALS['iw_usermeta'] ) && array_key_exists( 'nickname', $GLOBALS['iw_usermeta'] ), 'submenu screen id: its unprefixed hidden-columns key is deleted, other meta kept' );

// 5. Lookalikes: another plugin's keys that resemble ours must survive every case. Our keys are exact (the screen ids
// InsightWeb registers and the eight per-page options), so no wildcard may reach a key that merely contains "insightweb".
$lookalikes = array(
	'managetoplevel_page_acme-insightweb-addoncolumnshidden',
	'wp_managetoplevel_page_acme-insightweb-addoncolumnshidden',
	'managetoplevel_page_insightweb-addoncolumnshidden',
	'managesomething_else_insightweb_columnshidden',
	'wp_insightweb_acme_addon_per_page',
	'wp_insightweb-keywords_per_page',
	'wp_acme_insightweb_keywords_per_page',
	'insightweb_acme_setting',
	'insightweb_seo_dash_range_acme',
);
$fill_look = function () use ( $lookalikes, $core_key, $own_keys ) {
	$GLOBALS['iw_usermeta'] = array();
	foreach ( $lookalikes as $k ) {
		$GLOBALS['iw_usermeta'][ $k ] = 'x';
	}
	$GLOBALS['iw_usermeta'][ $core_key ] = 'x';
	foreach ( $own_keys as $k ) {
		$GLOBALS['iw_usermeta'][ 'wp_' . $k ] = 'x';
	}
};
$survived = function () use ( $lookalikes ) {
	return 0 === count( array_diff( $lookalikes, array_keys( $GLOBALS['iw_usermeta'] ) ) );
};

$fill_look();
$GLOBALS['iw_opts'][1] = array( 'insightweb_delete_data' => 1 );
iw_set_blog( 1 );
insightweb_uninstall_site( $backup, true );
$check( $survived(), 'lookalike keys survive: single site, switch on' );

$fill_look();
$GLOBALS['iw_opts'][1] = array( 'insightweb_delete_data' => 1 );
$GLOBALS['iw_opts'][3] = array( 'insightweb_delete_data' => 0 );
iw_set_blog( 1 );
insightweb_uninstall_site( $backup, false );
$check( $survived(), 'lookalike keys survive: mixed network, site 1 on' );

$fill_look();
$GLOBALS['iw_opts'][1] = array( 'insightweb_delete_data' => 1 );
$GLOBALS['iw_opts'][3] = array( 'insightweb_delete_data' => 1 );
iw_set_blog( 1 );
insightweb_uninstall_site( $backup, true );
iw_set_blog( 3 );
insightweb_uninstall_site( $backup, true );
$check( $survived(), 'lookalike keys survive: network with every site on' );

echo $failed ? "\n$failed FAILED\n" : "\nall ok\n";
exit( $failed ? 1 : 0 );
