<?php
/**
 * RankWeb's sidebar menu: its own item in the Wugweb block and the Dashboard, Insights and Modules entries.
 *
 * @package rankweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const RANKWEB_SEO_MENU = 'rankweb';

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
		add_menu_page( 'RankWeb', 'RankWeb', RANKWEB_CAP, RANKWEB_SEO_MENU, 'rankweb_seo_overview_page', $icon, '58.4' );
		$GLOBALS['admin_page_hooks'][ RANKWEB_SEO_MENU ] = 'rankweb'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the screens' hook prefix (rankweb_page_…), whatever the title.
		if ( ! isset( $GLOBALS['menu']['58.05'] ) ) {
			$GLOBALS['menu']['58.05'] = array( '', 'read', 'separator-wugweb', '', 'wp-menu-separator', 'separator-wugweb' ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- one separator above the block, as core adds its own.
		}
		add_submenu_page( RANKWEB_SEO_MENU, 'RankWeb', 'Dashboard', RANKWEB_CAP, RANKWEB_SEO_MENU, 'rankweb_seo_overview_page' );
		// The Dashboard's other two pages (trends and gaps; module switches and reference tables), so no page is long.
		add_submenu_page( RANKWEB_SEO_MENU, 'RankWeb insights', 'Insights', RANKWEB_CAP, 'rankweb-insights', 'rankweb_seo_insights_page' );
		add_submenu_page( RANKWEB_SEO_MENU, 'RankWeb modules', 'Modules', RANKWEB_CAP, 'rankweb-modules', 'rankweb_seo_modules_page' );
		add_submenu_page( RANKWEB_SEO_MENU, 'RankWeb skills', 'Skills', RANKWEB_CAP, 'rankweb-skills', 'rankweb_seo_skills_page' );
	},
	9 // Before FAQ (10), so Overview is the first item.
);
