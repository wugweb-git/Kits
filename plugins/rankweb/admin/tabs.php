<?php
/**
 * RankWeb's screens: admin.php?page=rankweb (Dashboard: the counts and the tools), rankweb-insights (Insights: trends
 * and gaps), rankweb-modules (Modules: switches), rankweb-settings (Settings) and the working tools rankweb-faq (FAQ),
 * rankweb-links (Internal links), rankweb-images (Image SEO), rankweb-csv (SEO CSV), rankweb-redirects (Redirect tools),
 * rankweb-transport (Transport) and rankweb-webp (WebP). Every screen is a plain, server-rendered WordPress page
 * (screen.php and the page files in pages/); nothing here needs a script, Rank Math or another plugin.
 *
 * @package rankweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The top-level screens, one entry each: the screen's name, its menu page, its title and the capability it needs. The page slug,
 * the address, the title and the capability are read from here, so a screen is named once. The tools and More from Kits are
 * listed where they are built (rankweb_ui_tool_screens(), more-from-kits.php).
 *
 * @return array<string,array{page:string,label:string,cap:string}>
 */
function rankweb_screen_registry(): array {
	return array(
		'dashboard' => array( 'page' => RANKWEB_SEO_MENU, 'label' => __( 'Dashboard', 'rankweb' ), 'cap' => RANKWEB_CAP ),
		'insights'  => array( 'page' => 'rankweb-insights', 'label' => __( 'Insights', 'rankweb' ), 'cap' => RANKWEB_CAP ),
		'score'     => array( 'page' => 'rankweb-score', 'label' => __( 'SEO Score', 'rankweb' ), 'cap' => RANKWEB_CAP ),
		'faq'       => array( 'page' => 'rankweb-faq', 'label' => __( 'FAQ', 'rankweb' ), 'cap' => RANKWEB_CAP ),
		'settings'  => array( 'page' => 'rankweb-settings', 'label' => __( 'Settings', 'rankweb' ), 'cap' => 'manage_options' ),
		'skills'    => array( 'page' => 'rankweb-skills', 'label' => __( 'Skills', 'rankweb' ), 'cap' => RANKWEB_CAP ),
	);
}

/**
 * Which screen this request asks for: 'dashboard', 'insights', 'modules', 'faq', 'settings', 'links', 'images', 'csv', 'redirects', 'transport', 'webp' or ''.
 */
function rankweb_ui_wanted(): string {
	$page = sanitize_key( wp_unslash( $_GET['page'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen to show; nothing is saved here
	foreach ( rankweb_screen_registry() as $screen => $r ) {
		if ( $r['page'] === $page ) {
			return $screen;
		}
	}
	$screens = array(
		'rankweb-links'     => 'links',
		'rankweb-images'    => 'images',
		'rankweb-csv'       => 'csv',
		'rankweb-redirects' => 'redirects',
		'rankweb-transport' => 'transport',
		'rankweb-webp'      => 'webp',
	);
	return $screens[ $page ] ?? '';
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
	$r    = rankweb_screen_registry()[ $screen ] ?? null;
	$page = $r ? $r['page'] : RANKWEB_SEO_MENU;
	return add_query_arg( 'page', $page, admin_url( 'admin.php' ) );
}

/**
 * The working tools: screen => { label, desc, url }, the ones the current user can open. Read from the menu itself, so a screen
 * of a module switched off is not listed. They are the Tools drop-down of the navigation bar (rankweb_nav_tree()).
 *
 * @return array[] Keyed by screen ('images', 'csv', 'transport', 'webp', 'links', 'redirects'); each has a group ('content' or 'site').
 */
function rankweb_ui_tool_screens(): array {
	// Grouped as the drop-down shows them: Content first, then Site (19 Dec 2026).
	$tools = array(
		'rankweb-images'    => array( 'images', __( 'Image SEO', 'rankweb' ), __( 'Find and replace alt text, titles and captions across the media library.', 'rankweb' ), 'content' ),
		'rankweb-csv'       => array( 'csv', __( 'SEO CSV', 'rankweb' ), __( 'Export and import SEO fields as a CSV file.', 'rankweb' ), 'content' ),
		'rankweb-transport' => array( 'transport', __( 'Transport', 'rankweb' ), __( 'Copy titles, descriptions and robots settings from Yoast, Rank Math or All in One SEO.', 'rankweb' ), 'content' ),
		'rankweb-webp'      => array( 'webp', __( 'Convert to WebP', 'rankweb' ), __( 'Make WebP copies of the media library images.', 'rankweb' ), 'content' ),
		'rankweb-links'     => array( 'links', __( 'Internal links', 'rankweb' ), __( 'The internal-link audit, anchor mix and silos.', 'rankweb' ), 'site' ),
		'rankweb-redirects' => array( 'redirects', __( 'Redirect tools', 'rankweb' ), __( 'Redirect imports, exports and the 404 log.', 'rankweb' ), 'site' ),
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
					'group' => $t[3],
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
 * The name of a screen, for the page title and the browser tab title.
 *
 * @param string $screen A screen from rankweb_ui_wanted(), or 'more'.
 */
function rankweb_ui_screen_label( string $screen ): string {
	$tools = rankweb_ui_tool_screens();
	if ( isset( $tools[ $screen ] ) ) {
		return $tools[ $screen ]['label'];
	}
	$r = rankweb_screen_registry()[ $screen ] ?? null;
	if ( $r ) {
		return $r['label'];
	}
	return array(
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
 * Draw a screen (screen.php). The page callbacks call this.
 *
 * @param string $screen 'dashboard', 'insights', 'modules', 'faq', 'settings' or a tool.
 */
function rankweb_ui_page( string $screen ): void {
	$title = rankweb_ui_screen_label( $screen );
	if ( function_exists( 'rankweb_draw_screen' ) ) {
		rankweb_draw_screen( $screen, '' !== $title ? $title : __( 'RankWeb', 'rankweb' ) );
		return;
	}
	echo '<div class="wrap"><h1>' . esc_html__( 'RankWeb', 'rankweb' ) . '</h1>';
	wp_admin_notice( esc_html__( 'This screen could not be opened. Go back to the Dashboard and try again.', 'rankweb' ), array( 'type' => 'error' ) );
	echo '</div>';
}
