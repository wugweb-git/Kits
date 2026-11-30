<?php
/**
 * RankWeb's Overview screen (the menu is admin/menu.php) (owner, 25 Oct 2026: one menu, organised like any other plugin).
 *
 * RankWeb opens the Dashboard (this file's page; drawn on the Kits shell, main-page.php); its tabs are Dashboard, FAQ
 * (faq.php) and Settings (settings.php: every module's rules and switches), each at its own admin.php?page= address.
 * The Modules page lists every module of the plugin from GET rankweb/v1/modules (modules.php): its switch, where
 * it is set up (here or in Rank Math) and its status from the checks that already run; the status helpers below feed it.
 * The edit-screen boxes and WP-CLI commands are on the Modules page too ('Where things are', routes.php).
 *
 * @package rankweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/../tables/admin-table.php';
require_once __DIR__ . '/../menu.php'; // the sidebar menu
require_once __DIR__ . '/../plugin-links.php'; // the Plugins-screen row links

/** A Rank Math screen's address. */
function rankweb_seo_rank_math_url( string $page ): string {
	return add_query_arg( 'page', $page, admin_url( 'admin.php' ) );
}

/** One "where to set it up" link. */
function rankweb_seo_overview_link( string $label, string $url ): string {
	return '<a href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
}

/** Status of the sitemap and llms.txt from the hourly check (health-watchdog.php). */
function rankweb_seo_overview_endpoints_status(): string {
	$last = (array) get_option( 'rankweb_seo_endpoints_last', array() );
	if ( empty( $last['at'] ) ) {
		return esc_html__( 'Not checked yet (hourly check).', 'rankweb' );
	}
	$when = wp_date( 'j M Y, g:i a', (int) $last['at'] );
	if ( ! empty( $last['problems'] ) ) {
		return '<span class="dashicons dashicons-warning" aria-hidden="true"></span> ' . esc_html( implode( ' ', (array) $last['problems'] ) . ' ' . sprintf( 'Checked %s.', $when ) );
	}
	return '<span class="dashicons dashicons-yes" aria-hidden="true"></span> ' . esc_html( sprintf( 'Both answer. Checked %s.', $when ) );
}

/** Status of Search Insights from its Site Health test. */
function rankweb_seo_overview_si_status(): string {
	if ( ! function_exists( 'insightweb_si_health_test' ) ) {
		return '';
	}
	$t = insightweb_si_health_test();
	return '<span class="dashicons dashicons-' . ( 'good' === $t['status'] ? 'yes' : 'warning' ) . '" aria-hidden="true"></span> ' . esc_html( $t['label'] );
}

/** Status of the FAQ: pages with one and drafts waiting (from the FAQ screen's hourly count, when there is one). */
function rankweb_seo_overview_faq_status(): string {
	$ix = get_transient( 'rankweb_faq_index' );
	if ( ! is_array( $ix ) || ! isset( $ix['counts'] ) ) {
		// The count is kept for an hour after RankWeb → FAQ builds it; rebuild it in the background, not on this view.
		if ( function_exists( 'rankweb_faq_index' ) && ! wp_next_scheduled( 'rankweb_faq_index_build' ) ) {
			wp_schedule_single_event( time(), 'rankweb_faq_index_build' );
		}
		return '';
	}
	$faq    = array_sum( wp_list_pluck( $ix['counts'], 'faq' ) );
	$drafts = array_sum( wp_list_pluck( $ix['counts'], 'drafts' ) );
	return esc_html( sprintf( '%s pages show an FAQ. %s', number_format_i18n( $faq ), $drafts ? sprintf( '%d draft questions waiting.', $drafts ) : 'No drafts waiting.' ) );
}

/** RankWeb → Dashboard (main-page.php). */
function rankweb_seo_overview_page() {
	rankweb_ui_page( 'dashboard' );
}

/** RankWeb → Insights: the trends, where the gaps are, what is kept out of search. */
function rankweb_seo_insights_page() {
	rankweb_ui_page( 'insights' );
}

/** RankWeb → Skills: what RankWeb does, and the same list as a SKILL.md file. */
function rankweb_seo_skills_page() {
	rankweb_ui_page( 'skills' );
}

/** RankWeb → Modules: the module switches, the modules table, where things are. */
function rankweb_seo_modules_page() {
	rankweb_ui_page( 'modules' );
}
