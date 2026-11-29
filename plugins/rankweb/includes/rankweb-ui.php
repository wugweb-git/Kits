<?php
/**
 * RankWeb's screens: admin.php?page=rankweb (Dashboard: the counts and the tools), rankweb-insights (Insights: trends
 * and gaps), rankweb-modules (Modules: switches), rankweb-settings (Settings) and the working tools rankweb-faq (FAQ),
 * rankweb-links (Internal links), rankweb-images (Image SEO), rankweb-csv (SEO CSV), rankweb-redirects (Redirect tools),
 * rankweb-transport (Transport) and rankweb-webp (WebP). Every screen is a plain, server-rendered WordPress page
 * (rankweb-native-admin.php and the tool files); nothing here needs a script, Rank Math or another plugin.
 *
 * @package rankweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Which screen this request asks for: 'dashboard', 'insights', 'modules', 'faq', 'settings', 'links', 'images', 'csv', 'redirects', 'transport', 'webp' or ''.
 */
function rankweb_ui_wanted(): string {
	$page = sanitize_key( wp_unslash( $_GET['page'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen to show; nothing is saved here
	return array(
		RANKWEB_SEO_MENU    => 'dashboard',
		'rankweb-insights'  => 'insights',
		'rankweb-modules'   => 'modules',
		'rankweb-faq'       => 'faq',
		'rankweb-settings'  => 'settings',
		'rankweb-links'     => 'links',
		'rankweb-images'    => 'images',
		'rankweb-csv'       => 'csv',
		'rankweb-redirects' => 'redirects',
		'rankweb-transport' => 'transport',
		'rankweb-webp'      => 'webp',
	)[ $page ] ?? '';
}

/**
 * The capability a screen needs: the menu entry's own (Settings, Images, SEO CSV and Redirect tools are manage_options;
 * the rest manage_rankweb). The script is enqueued only for a user who has it, and each screen's REST routes check the
 * same one (rankweb_rest_can()).
 *
 * @param string $screen A screen from rankweb_ui_wanted().
 */
function rankweb_ui_cap( string $screen ): string {
	return in_array( $screen, array( 'settings', 'images', 'csv', 'redirects', 'transport', 'webp' ), true ) ? 'manage_options' : RANKWEB_CAP;
}

/**
 * The views of the Internal links screen that are available: the audit always, the anchor mix and the silos when their
 * files are loaded.
 *
 * @return string[] 'audit', 'anchors', 'silos'.
 */
function rankweb_ui_link_views(): array {
	return array_values(
		array_filter(
			array(
				'audit',
				function_exists( 'rankweb_anchor_page' ) ? 'anchors' : '',
				function_exists( 'rankweb_silo_payload' ) ? 'silos' : '',
			)
		)
	);
}

/**
 * The address of a screen.
 *
 * @param string $screen 'dashboard', 'insights', 'modules' or 'settings'.
 */
function rankweb_ui_url( string $screen ): string {
	$page = array(
		'settings' => 'rankweb-settings',
		'insights' => 'rankweb-insights',
		'modules'  => 'rankweb-modules',
	)[ $screen ] ?? RANKWEB_SEO_MENU;
	return add_query_arg( 'page', $page, admin_url( 'admin.php' ) );
}

/**
 * The working tools: screen => { label, desc, url }, the ones the current user can open. Read from the menu itself, so a screen
 * of a module switched off is not listed. They are one tab of the tab bar (Tools) with a row of buttons under it.
 *
 * @return array[] Keyed by screen ('links', 'images', 'csv', 'redirects', 'transport', 'webp').
 */
function rankweb_ui_tool_screens(): array {
	$tools = array(
		'rankweb-links'     => array( 'links', __( 'Internal links', 'rankweb' ), __( 'The internal-link audit, anchor mix and silos.', 'rankweb' ) ),
		'rankweb-images'    => array( 'images', __( 'Image SEO', 'rankweb' ), __( 'Find and replace alt text, titles and captions across the media library.', 'rankweb' ) ),
		'rankweb-csv'       => array( 'csv', __( 'SEO CSV', 'rankweb' ), __( 'Export and import SEO fields as a CSV file.', 'rankweb' ) ),
		'rankweb-redirects' => array( 'redirects', __( 'Redirect tools', 'rankweb' ), __( 'Redirect imports, exports and the 404 log.', 'rankweb' ) ),
		'rankweb-transport' => array( 'transport', __( 'Transport', 'rankweb' ), __( 'Copy titles, descriptions and robots settings from Yoast, Rank Math or All in One SEO.', 'rankweb' ) ),
		'rankweb-webp'      => array( 'webp', __( 'Convert to WebP', 'rankweb' ), __( 'Make WebP copies of the media library images.', 'rankweb' ) ),
	);
	$items = (array) ( $GLOBALS['submenu'][ RANKWEB_SEO_MENU ] ?? array() );
	$out   = array();
	foreach ( $tools as $slug => $t ) {
		foreach ( $items as $item ) {
			if ( ( $item[2] ?? '' ) === $slug && current_user_can( (string) $item[1] ) ) {
				$out[ $t[0] ] = array(
					'label' => $t[1],
					'desc'  => $t[2],
					'url'   => add_query_arg( 'page', $slug, admin_url( 'admin.php' ) ),
				);
				break;
			}
		}
	}
	return $out;
}

/**
 * The tools as a flat list for the Dashboard card (label, desc, url).
 *
 * @return array[] [ { label, desc, url } ].
 */
function rankweb_ui_tools(): array {
	return array_values( rankweb_ui_tool_screens() );
}

/**
 * The name of a screen, for the meta line and the browser tab title.
 *
 * @param string $screen A screen from rankweb_ui_wanted(), or 'more'.
 */
function rankweb_ui_screen_label( string $screen ): string {
	$tools = rankweb_ui_tool_screens();
	if ( isset( $tools[ $screen ] ) ) {
		return $tools[ $screen ]['label'];
	}
	return array(
		'dashboard' => __( 'Dashboard', 'rankweb' ),
		'insights'  => __( 'Insights', 'rankweb' ),
		'modules'   => __( 'Modules', 'rankweb' ),
		'faq'       => __( 'FAQ', 'rankweb' ),
		'settings'  => __( 'Settings', 'rankweb' ),
		'more'      => __( 'More from Kits', 'rankweb' ),
		'links'     => __( 'Internal links', 'rankweb' ),
		'images'    => __( 'Image SEO', 'rankweb' ),
		'csv'       => __( 'SEO CSV', 'rankweb' ),
		'redirects' => __( 'Redirect tools', 'rankweb' ),
		'transport' => __( 'Transport', 'rankweb' ),
		'webp'      => __( 'Convert to WebP', 'rankweb' ),
	)[ $screen ] ?? '';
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

/**
 * Draw a screen (rankweb-native-admin.php). The page callbacks call this.
 *
 * @param string $screen 'dashboard', 'insights', 'modules', 'faq', 'settings' or a tool.
 */
function rankweb_ui_page( string $screen ): void {
	$title = rankweb_ui_screen_label( $screen );
	if ( function_exists( 'rankweb_native_screen' ) ) {
		rankweb_native_screen( $screen, '' !== $title ? $title : __( 'RankWeb', 'rankweb' ) );
		return;
	}
	echo '<div class="wrap"><h1>' . esc_html__( 'RankWeb', 'rankweb' ) . '</h1>';
	wp_admin_notice( esc_html__( 'This screen is not available right now.', 'rankweb' ), array( 'type' => 'error' ) );
	echo '</div>';
}
