<?php
/**
 * The screen: the frame every RankWeb tab is drawn in (the shared top: the tab name as the title and the screen's own
 * sub-navigation; the quiet footer line), then the open tab's page. The navigation bar prints in the admin header (tab-nav.php). rankweb_ui_page() (tabs.php) calls rankweb_draw_screen() here. Each tab is one file in pages/
 * (dashboard.php, insights.php, modules.php, settings.php, skills.php here; faq.php and the tools are loaded by their
 * own modules). Plain, server-rendered WordPress pages: nothing here needs a script, Rank Math or any sibling plugin.
 *
 * @package rankweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/assets.php'; // the admin styles and scripts

require_once __DIR__ . '/widgets/counts-cards.php'; // the stat cards and bar chart

require_once __DIR__ . '/pages/dashboard.php'; // the Dashboard tab
require_once __DIR__ . '/pages/insights.php'; // the Insights tab
require_once __DIR__ . '/pages/score.php'; // the SEO Score tab
require_once __DIR__ . '/pages/settings.php'; // the Settings tab
require_once __DIR__ . '/sections/settings/form.php'; // the Settings and Modules form
require_once __DIR__ . '/pages/skills.php'; // the Skills tab

/** The address of a RankWeb screen. */
function rankweb_admin_page_url( string $page, array $args = array() ): string {
	return add_query_arg( array_merge( array( 'page' => $page ), $args ), admin_url( 'admin.php' ) );
}

/**
 * One screen: the shared top (the tab name as the title, the Settings groups on Settings), then the body and the footer line.
 * Every screen goes through here.
 *
 * @param string $screen A screen from rankweb_ui_wanted().
 * @param string $title  The screen's name.
 */
function rankweb_draw_screen( string $screen, string $title ): void {
	$extra       = array();
	$extra_label = '';
	if ( 'settings' === $screen ) {
		$extra       = rankweb_settings_nav();
		$extra_label = __( 'Settings groups', 'rankweb' );
	}
	// Explanatory text is a "?" tip beside the title, not a paragraph (owner rule, 19 Dec 2026). State notices stay on the page.
	$help = array(
		'csv'       => __( 'Upload a CSV with an "id" column. Only the columns in the file are written; a blank cell clears that field. The dry run reports what would change and writes nothing.', 'rankweb' ),
		'transport' => __( 'Copy SEO titles, descriptions, focus keywords and robots settings from another SEO plugin. A field that already has a value is never overwritten. Nothing is deleted from the other plugin.', 'rankweb' ),
		'webp'      => __( 'Makes a .webp copy next to each JPEG and PNG in the media library. Originals are never changed. Turn on "Serve WebP copies of images" in Settings → Page speed to use them.', 'rankweb' ),
	)[ $screen ] ?? '';
	rankweb_screen(
		$screen,
		$title,
		function () use ( $screen ) {
			switch ( $screen ) {
				case 'settings':
					rankweb_page_settings();
					break;
				case 'faq':
					if ( function_exists( 'rankweb_page_faq' ) ) {
						rankweb_page_faq();
					}
					break;
				case 'links':
				case 'images':
				case 'csv':
				case 'webp':
				case 'transport':
				case 'redirects':
					$body = array(
						'links'     => 'rankweb_page_links',
						'images'    => 'rankweb_page_images',
						'csv'       => 'rankweb_page_csv',
						'redirects' => 'rankweb_page_redirects',
						'transport' => 'rankweb_page_transport',
						'webp'      => 'rankweb_page_webp',
					)[ $screen ];
					if ( function_exists( $body ) ) {
						$body();
					}
					break;
				case 'insights':
					rankweb_page_insights();
					break;
				case 'score':
					rankweb_page_score();
					break;
				case 'skills':
					rankweb_page_skills();
					break;
				default:
					rankweb_page_dashboard();
			}
		},
		$extra,
		$extra_label,
		$help
	);
}

/** The stored counts the Dashboard and Insights tabs show (nothing is counted while the page loads). */
function rankweb_stored_counts(): array {
	return function_exists( 'rankweb_dashboard_payload' ) ? rankweb_dashboard_payload() : array();
}
