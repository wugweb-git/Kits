<?php
/**
 * The tab bar of SourceWeb's screens and the icon of each tab.
 *
 * @package sourceweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The icon of each tab. */
function sourceweb_tab_icon( string $key ): string {
	return array(
		'dashboard'  => 'dashboard',
		'review'     => 'clipboard',
		'enrichment' => 'sparkles',
		'sources'    => 'rss',
		'keywords'   => 'search',
		'setup'      => 'server',
		'rules'      => 'checklist',
		'ai'         => 'cpu',
		'places'     => 'map-pin',
		'workers'    => 'bot',
		'logs'       => 'file-text',
		'skills'     => 'list',
		'settings'   => 'settings',
		'more'       => 'sparkles',
	)[ $key ] ?? 'dot';
}

/**
 * The plugin's tab bar, in menu order, with More from Kits last (more-from-kits.php). Enrichment review is not a tab: it is
 * a view of To review (sourceweb_ui_review_nav()), so the bar stays on one row.
 *
 * @param string $screen The open screen's slug ('' when none of them is open).
 * @return array [ { slug, label, url, current } ].
 */
function sourceweb_ui_tabs( string $screen ): array {
	// The tabs, with the menu's names (menu.php, menu-addresses.php); Setup second (owner, 30 Nov 2026).
	$order = array(
		'dashboard'  => __( 'Dashboard', 'sourceweb' ),
		'setup'      => __( 'Setup', 'sourceweb' ), // Rules, Places, AI models and Workers (sourceweb_ui_setup_screens()), one tab with a sub-navigation
		'review'     => __( 'To review', 'sourceweb' ), // also the tab of its Enrichment review view
		'sources'    => __( 'Sources', 'sourceweb' ),
		'keywords'   => __( 'Keywords', 'sourceweb' ),
		'logs'       => __( 'Logs', 'sourceweb' ),
		'skills'     => __( 'Skills', 'sourceweb' ),
		'settings'   => __( 'Settings', 'sourceweb' ),
	);
	$caps  = sourceweb_ui_caps() + array( 'setup' => SOURCEWEB_SRC_CAP );
	$tabs  = array();
	foreach ( $order as $slug => $label ) {
		if ( ! current_user_can( $caps[ $slug ] ) ) {
			continue;
		}
		$tabs[] = array(
			'slug'    => $slug,
			'label'   => $label,
			'url'     => sourceweb_ui_url( 'setup' === $slug ? 'rules' : $slug ),
			'current' => $slug === $screen || ( 'review' === $slug && 'enrichment' === $screen ) || ( 'setup' === $slug && isset( sourceweb_ui_setup_screens()[ $screen ] ) ),
		);
	}
	return function_exists( 'sourceweb_more_tab' ) ? sourceweb_more_tab( $tabs, 'more' === $screen ) : $tabs;
}
