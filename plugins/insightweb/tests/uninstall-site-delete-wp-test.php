<?php
/**
 * Site deletion on a network, against a real multisite database. Pins what includes/core/multisite.php already does when a
 * site is deleted (wpmu_drop_tables: the visitor table always, the report tables only when the site's own switch is on,
 * the keyword tables never), that the control site is untouched, and that the current site is restored. Then one real
 * uninstall clean-up of a throwaway site: insightweb_kw_db is kept with the keyword tables, insightweb_db is deleted.
 * Runs in a multisite install with InsightWeb network-active, under a runner that loads WordPress.
 *
 * @package insightweb
 */

// phpcs:disable -- a runner-driven test with WordPress loaded.
if ( ! function_exists( 'wp_insert_site' ) || ! is_multisite() ) {
	echo "SKIP: needs a multisite WordPress\n";
	return;
}

global $wpdb;
$fail = 0;
$ok   = function ( $cond, $name ) use ( &$fail ) {
	echo ( $cond ? 'ok   ' : 'FAIL ' ) . $name . "\n";
	if ( ! $cond ) {
		++$fail;
	}
};
$tables_of = function ( int $blog ) use ( $wpdb ) {
	$prefix = 1 === $blog ? $wpdb->base_prefix : $wpdb->base_prefix . $blog . '_';
	$rows   = $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $prefix . 'insightweb_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	return is_array( $rows ) ? $rows : array();
};
$make     = function ( string $slug ) {
	$id = wp_insert_site(
		array(
			'domain'     => get_network()->domain,
			'path'       => '/' . $slug . '/',
			'network_id' => get_network()->id,
			'user_id'    => 1,
			'title'      => 'IW ' . $slug,
		)
	);
	return is_wp_error( $id ) ? 0 : (int) $id;
};
$origin = get_current_blog_id();

// A control site (kept) and a site with the switch off.
$control = $make( 'iwcontrol' );
$off     = $make( 'iwoff' );
$on      = $make( 'iwon' );
$ok( $control && $off && $on, 'three sites created' );

foreach ( array( $control, $off, $on ) as $blog ) {
	switch_to_blog( $blog );
	update_option( 'insightweb_delete_data', $blog === $on ? 1 : 0 );
	restore_current_blog();
}
$before_off     = $tables_of( $off );
$before_on      = $tables_of( $on );
$before_control = $tables_of( $control );
$ok( in_array( $wpdb->base_prefix . $off . '_insightweb_kw_pages', $before_off, true ) || count( $before_off ) > 0, 'precondition: the switched-off site has InsightWeb tables' );
$ok( count( $before_on ) > 0, 'precondition: the switched-on site has InsightWeb tables' );

// Off: delete the site; its report tables stay, the control site is untouched.
wp_delete_site( $off );
$after_off = $tables_of( $off );
$ok( ! in_array( $wpdb->base_prefix . $off . '_insightweb_visits', $after_off, true ), 'off: the visitor table of the deleted site is dropped' );
$ok( count( array_diff( $before_off, $after_off ) ) <= 1, 'off: only the visitor table went (report tables kept)' );
$ok( $tables_of( $control ) === $before_control, 'off: the control site keeps all its tables' );
$ok( get_current_blog_id() === $origin, 'off: the current site is restored' );

// On: delete the site; its report tables go, the keyword tables stay, the control site is still whole.
wp_delete_site( $on );
$after_on = $tables_of( $on );
$gone     = array_diff( $before_on, $after_on );
$ok( count( $gone ) > 1, 'on: the deleted site\'s InsightWeb tables are dropped (' . count( $gone ) . ')' );
$ok( ! in_array( $wpdb->base_prefix . $on . '_insightweb_keywords', $gone, true ), 'on: the keyword table is kept' );
$ok( ! in_array( $wpdb->base_prefix . $on . '_insightweb_kw_map', $gone, true ), 'on: the keyword map is kept' );
$ok( $tables_of( $control ) === $before_control, 'on: the control site still keeps all its tables' );
$ok( get_current_blog_id() === $origin, 'on: the current site is restored' );

// Real clean-up on a throwaway site: the keyword option survives the uninstall clean-up, the other InsightWeb options go.
require_once WP_PLUGIN_DIR . '/insightweb/includes/core/site-cleanup.php';
$real = $make( 'iwreal' );
switch_to_blog( $real );
update_option( 'insightweb_delete_data', 1 );
update_option( 'insightweb_kw_db', '2', false );
update_option( 'insightweb_db', array( 'x' => 1 ), false );
$kw_table_before = in_array( $wpdb->prefix . 'insightweb_keywords', $tables_of( $real ), true );
insightweb_uninstall_site();
$ok( '2' === get_option( 'insightweb_kw_db' ), 'real: insightweb_kw_db is kept with the keyword tables' );
$ok( false === get_option( 'insightweb_db' ), 'real: insightweb_db is deleted' );
$ok( $kw_table_before === in_array( $wpdb->prefix . 'insightweb_keywords', $tables_of( $real ), true ), 'real: the keyword table is not dropped (present before: ' . ( $kw_table_before ? 'yes' : 'no' ) . ')' );
restore_current_blog();
wp_delete_site( $real );

wp_delete_site( $control );
echo $fail ? "\n$fail failed\n" : "\nAll passed\n";
