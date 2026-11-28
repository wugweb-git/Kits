<?php
/**
 * RankWeb's screens: admin.php?page=rankweb (Dashboard: the counts and the tools), rankweb-insights (Insights: trends
 * and gaps), rankweb-modules (Modules: switches), rankweb-settings (Settings) and the working tools rankweb-faq (FAQ),
 * rankweb-links (Internal links), rankweb-images (Image SEO), rankweb-csv (SEO CSV), rankweb-redirects (Redirect tools),
 * rankweb-transport (Transport) and rankweb-webp (WebP). Every screen is a plain, server-rendered WordPress page
 * (rankweb-native-admin.php and the tool files); nothing here needs a script, Kits Core, Rank Math or another plugin.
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
 * RankWeb's working screens (the classic pages under the RankWeb menu) the current user can open, for the Dashboard's
 * Tools card. Read from the menu itself, so a screen of a module switched off is not listed.
 *
 * @return array[] [ { label, desc, url } ].
 */
function rankweb_ui_tools(): array {
	$about = array(
		'rankweb-links'     => __( 'The internal-link audit, anchor mix and silos.', 'rankweb' ),
		'rankweb-images'    => __( 'Find and replace alt text, titles and captions across the media library.', 'rankweb' ),
		'rankweb-csv'       => __( 'Export and import SEO fields as a CSV file.', 'rankweb' ),
		'rankweb-redirects' => __( 'Redirect imports, exports and the 404 log.', 'rankweb' ),
		'rankweb-webp'      => __( 'Make WebP copies of the media library images.', 'rankweb' ),
		'rankweb-transport' => __( 'Copy titles, descriptions and robots settings from Yoast, Rank Math or All in One SEO.', 'rankweb' ),
	);
	$items = (array) ( $GLOBALS['submenu'][ RANKWEB_SEO_MENU ] ?? array() );
	$tools = array();
	foreach ( $about as $slug => $desc ) {
		foreach ( $items as $item ) {
			if ( ( $item[2] ?? '' ) === $slug && current_user_can( (string) $item[1] ) ) {
				$tools[] = array(
					'label' => wp_strip_all_tags( (string) $item[0] ),
					'desc'  => $desc,
					'url'   => add_query_arg( 'page', $slug, admin_url( 'admin.php' ) ),
				);
				break;
			}
		}
	}
	return $tools;
}

/**
 * The plugin's tab bar, which More from Kits also shows on its own screen. More from Kits is always
 * last (more-from-kits.php).
 *
 * @param string $screen The open screen's slug ('' when none of them is open).
 * @return array [ { slug, label, url, current } ].
 */
function rankweb_ui_tabs( string $screen ): array {
	$tabs = array(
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
	// No Search Insights tab: it is InsightWeb's, with its own menu (owner, 11 Nov 2026).
	if ( current_user_can( 'manage_options' ) ) {
		$tabs[] = array(
			'slug'    => 'settings',
			'label'   => __( 'Settings', 'rankweb' ),
			'url'     => rankweb_ui_url( 'settings' ),
			'current' => 'settings' === $screen,
		);
	}
	return function_exists( 'rankweb_more_tab' ) ? rankweb_more_tab( $tabs ) : $tabs;
}

/**
 * Draw a screen (rankweb-native-admin.php). The page callbacks call this.
 *
 * @param string $screen 'dashboard', 'insights', 'modules', 'faq' or 'settings'.
 */
function rankweb_ui_page( string $screen ): void {
	$title = array(
		'settings' => __( 'RankWeb settings', 'rankweb' ),
		'faq'      => __( 'FAQ', 'rankweb' ),
		'insights' => __( 'RankWeb insights', 'rankweb' ),
		'modules'  => __( 'RankWeb modules', 'rankweb' ),
		'links'    => __( 'Internal links', 'rankweb' ),
		'images'   => __( 'Image SEO', 'rankweb' ),
		'csv'      => __( 'SEO CSV', 'rankweb' ),
		'redirects' => __( 'Redirect tools', 'rankweb' ),
		'transport' => __( 'Transport', 'rankweb' ),
		'webp'      => __( 'Convert to WebP', 'rankweb' ),
	)[ $screen ] ?? __( 'RankWeb', 'rankweb' );
	if ( function_exists( 'rankweb_native_screen' ) ) { 
		rankweb_native_screen( $screen, $title );
		return;
	}
	echo '<div class="wrap"><h1>' . esc_html( $title ) . '</h1>';
	wp_admin_notice( esc_html__( 'This screen is not available right now.', 'rankweb' ), array( 'type' => 'error' ) );
	echo '</div>';
}

// Checkboxes and radios on this plugin's classic admin screens: a label that wraps one is at least 24 x 24 px to hit
// (WCAG 2.5.8). The input keeps WordPress's look, and a core list table's own check column is left as it is.
add_action(
	'admin_enqueue_scripts',
	function () {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen is open; nothing is saved here.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( '' === $page || 0 !== strpos( $page, 'rankweb-' ) ) {
			return;
		}
		wp_register_style( 'rankweb-hit-area', false, array(), '1' );
		wp_enqueue_style( 'rankweb-hit-area' );
		wp_add_inline_style( 'rankweb-hit-area', '.wrap label:has(> input[type=checkbox]):not(.screen-reader-text),.wrap label:has(> input[type=radio]):not(.screen-reader-text){display:inline-flex;align-items:center;gap:6px;min-height:24px;min-width:24px;padding-block:4px;box-sizing:border-box}.wrap .wp-list-table label:has(> input[type=checkbox]),.wrap .wp-list-table label:has(> input[type=radio]){display:revert;min-height:0;min-width:0;padding-block:0;gap:0}' );
	}
);
