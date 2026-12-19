<?php
/**
 * RankWeb's sidebar menu: its own item in the Wugweb block and the Dashboard, Insights, Modules and Skills entries, and
 * the screen each entry opens (rankweb_screen_{tab}(), drawn by rankweb_ui_page(), tabs.php). FAQ, Settings and the
 * tools add their own entries (pages/faq.php, includes/settings/settings.php, each tool's module file).
 *
 * @package rankweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const RANKWEB_SEO_MENU = 'rankweb';

require_once __DIR__ . '/tables/simple-table.php'; // rankweb_seo_extras_simple_table()
require_once __DIR__ . '/plugin-links.php'; // the Plugins-screen row links

add_action(
	'admin_menu',
	function () {
		// RankWeb's own top-level menu in the Wugweb block, opening the Dashboard; FAQ and
		// Settings are its tabs. It is a menu of its own.
		// Screen ids of the screens under this menu start with its hook prefix, "rankweb" (rankweb_page_…).
		// The Wugweb block (owner, 12 Nov 2026): Kits, DirectoryWeb, SourceWeb, RankWeb, InsightWeb, MailWeb, PlanWeb at 58.1-58.7,
		// after one separator (58.05), before WordPress's second separator (59).
		// The icon is the plugin's one-colour SVG as a data URI, which WordPress paints in the admin colour scheme.
		$icon = dirname( __DIR__ ) . '/assets/menu-icon.svg';
		$icon = is_readable( $icon ) ? 'data:image/svg+xml;base64,' . base64_encode( (string) file_get_contents( $icon ) ) : 'dashicons-search'; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- the plugin's own small SVG file.
		add_menu_page( 'RankWeb', 'RankWeb', RANKWEB_CAP, RANKWEB_SEO_MENU, 'rankweb_screen_dashboard', $icon, '58.4' );
		$GLOBALS['admin_page_hooks'][ RANKWEB_SEO_MENU ] = 'rankweb'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the screens' hook prefix (rankweb_page_…), whatever the title.
		if ( ! isset( $GLOBALS['menu']['58.05'] ) ) {
			$GLOBALS['menu']['58.05'] = array( '', 'read', 'separator-wugweb', '', 'wp-menu-separator', 'separator-wugweb' ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- one separator above the block, as core adds its own.
		}
		add_submenu_page( RANKWEB_SEO_MENU, 'RankWeb', 'Dashboard', RANKWEB_CAP, RANKWEB_SEO_MENU, 'rankweb_screen_dashboard' );
		// The Dashboard's other two pages (trends and gaps; module switches and reference tables), so no page is long.
		add_submenu_page( RANKWEB_SEO_MENU, 'RankWeb insights', 'Insights', RANKWEB_CAP, 'rankweb-insights', 'rankweb_screen_insights' );
		add_submenu_page( RANKWEB_SEO_MENU, 'RankWeb SEO Score', 'SEO Score', RANKWEB_CAP, 'rankweb-score', 'rankweb_screen_score' );
		if ( function_exists( 'rankweb_skills_enabled' ) && rankweb_skills_enabled() ) {
			add_submenu_page( RANKWEB_SEO_MENU, 'RankWeb skills', 'Skills', RANKWEB_CAP, 'rankweb-skills', 'rankweb_screen_skills' );
		}
	},
	9 // Before FAQ (10), so Overview is the first item.
);

/** RankWeb → Dashboard (pages/dashboard.php). */
function rankweb_screen_dashboard() {
	rankweb_ui_page( 'dashboard' );
}

/** RankWeb → Insights: the trends, where the gaps are, what is kept out of search. */
function rankweb_screen_insights() {
	rankweb_ui_page( 'insights' );
}

/** RankWeb → SEO Score: the site's score, its six parts, the lowest pages and every page (pages/score.php). */
function rankweb_screen_score() {
	rankweb_ui_page( 'score' );
}

/** RankWeb → Skills: what RankWeb does, and the same list as a SKILL.md file. */
function rankweb_screen_skills() {
	rankweb_ui_page( 'skills' );
}

/**
 * The Modules page moved into Settings (19 Dec 2026). Its old address stays registered, hidden from the menu (no parent), and
 * opens Settings → Modules. It is registered, not a plain admin_init redirect, because WordPress refuses an unregistered page first.
 */
function rankweb_screen_modules_moved() {
	wp_safe_redirect( rankweb_admin_page_url( 'rankweb-settings', array( 'tab' => 'modules' ) ) );
	exit;
}
add_action(
	'admin_menu',
	function () {
		add_submenu_page( '', 'RankWeb modules', '', RANKWEB_CAP, 'rankweb-modules', 'rankweb_screen_modules_moved' );
	},
	11
);
// Redirect before any output: admin_init runs before the page is drawn, so the redirect can be sent.
add_action(
	'admin_init',
	function () {
		if ( 'rankweb-modules' === sanitize_key( wp_unslash( $_GET['page'] ?? '' ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a redirect; nothing is saved here.
			rankweb_screen_modules_moved();
		}
	}
);
