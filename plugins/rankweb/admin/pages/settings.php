<?php
/**
 * The Settings tab (admin.php?page=rankweb-settings&tab={group}): the Rank Math card and one settings group at a time;
 * the row of groups is its sub-navigation.
 *
 * @package rankweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The row of Settings groups (titles, indexing and so on), one button each; the open one is marked. */
function rankweb_settings_nav(): array {
	$tab  = sanitize_key( wp_unslash( $_GET['tab'] ?? 'titles' ) ); // phpcs:ignore WordPress.Security.NonceVerification -- which group; nothing is saved here.
	$tabs = rankweb_seo_setting_tabs();
	$tab  = isset( $tabs[ $tab ] ) && 'modules' !== $tab ? $tab : 'titles';
	$out  = array();
	foreach ( $tabs as $k => $t ) {
		if ( 'modules' === $k ) {
			continue;
		}
		$out[] = array(
			'url'     => rankweb_admin_page_url( 'rankweb-settings', array( 'tab' => $k ) ),
			'label'   => (string) $t['label'],
			'icon'    => 'settings',
			'current' => $k === $tab,
		);
	}
	return $out;
}

/** The Settings tab: the Rank Math card and the open group's fields (sections/settings/form.php). */
function rankweb_page_settings(): void {
	rankweb_section_settings_form( false );
}
