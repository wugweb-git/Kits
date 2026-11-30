<?php
/**
 * The tab bar's tabs (Dashboard, Insights, Modules, FAQ, Tools, Skills, Settings, More from Kits) and each tab's icon.
 *
 * @package rankweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The icon of each tab. */
function rankweb_tab_icon( string $key ): string {
	return array(
		'dashboard' => 'dashboard',
		'insights'  => 'line-chart',
		'modules'   => 'plug',
		'faq'       => 'help',
		'tools'     => 'zap',
		'settings'  => 'settings',
		'skills'    => 'file-text',
		'more'      => 'sparkles',
		'links'     => 'link',
		'images'    => 'image',
		'csv'       => 'file-text',
		'redirects' => 'arrow-right',
		'transport' => 'import',
		'webp'      => 'image',
	)[ $key ] ?? 'dot';
}

/**
 * The plugin's tab bar: Dashboard, Insights, Modules, FAQ, Tools (the tools are its sub-navigation), Settings, then More from Kits
 * last (more-from-kits.php). One row; the bar scrolls sideways when the window is narrow.
 *
 * @param string $screen The open screen's slug ('' when none of them is open).
 * @return array [ { slug, label, url, current } ].
 */
function rankweb_ui_tabs( string $screen ): array {
	$tabs  = array(
		array(
			'slug'    => 'dashboard',
			'label'   => __( 'Dashboard', 'rankweb' ),
			'url'     => rankweb_ui_url( 'dashboard' ),
			'current' => 'dashboard' === $screen,
		),
		array(
			'slug'    => 'insights',
			'label'   => __( 'Insights', 'rankweb' ),
			'url'     => rankweb_ui_url( 'insights' ),
			'current' => 'insights' === $screen,
		),
		array(
			'slug'    => 'modules',
			'label'   => __( 'Modules', 'rankweb' ),
			'url'     => rankweb_ui_url( 'modules' ),
			'current' => 'modules' === $screen,
		),
		array(
			'slug'    => 'faq',
			'label'   => __( 'FAQ', 'rankweb' ),
			'url'     => add_query_arg( 'page', 'rankweb-faq', admin_url( 'admin.php' ) ),
			'current' => 'faq' === $screen,
		),
	);
	$tools = function_exists( 'rankweb_ui_tool_screens' ) ? rankweb_ui_tool_screens() : array();
	if ( $tools ) {
		$first  = reset( $tools );
		$tabs[] = array(
			'slug'    => 'tools',
			'label'   => __( 'Tools', 'rankweb' ),
			'url'     => $first['url'],
			'current' => isset( $tools[ $screen ] ),
		);
	}
	$tabs[] = array(
		'slug'    => 'skills',
		'label'   => __( 'Skills', 'rankweb' ),
		'url'     => rankweb_ui_url( 'skills' ),
		'current' => 'skills' === $screen,
	);
	// No Search Insights tab: it is InsightWeb's, with its own menu (owner, 11 Nov 2026).
	if ( current_user_can( 'manage_options' ) ) {
		$tabs[] = array(
			'slug'    => 'settings',
			'label'   => __( 'Settings', 'rankweb' ),
			'url'     => rankweb_ui_url( 'settings' ),
			'current' => 'settings' === $screen,
		);
	}
	return function_exists( 'rankweb_more_tab' ) ? rankweb_more_tab( $tabs, 'more' === $screen ) : $tabs;
}
