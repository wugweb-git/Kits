<?php
/**
 * The Sourcing menu's shape (owner, 25 Oct 2026: SourceWeb works like any other plugin: one menu, an Overview, links
 * from the Plugins screen). Plain constants and functions with no WordPress, so tests/run.php checks them; the menu
 * itself is registered in admin-menu.php.
 *
 * Sourcing → Overview (the menu's own page), To review, Enrichment review, then one item per screen of the Sourcing
 * page (admin.php?page=sourceweb-sourcing&tab=…): the settings screens in their order, then the reports and jobs (Workers,
 * Logs), then Settings. Logs is one tab with three views (Rejected, Relay log, Change log: &tab=logs&view=…).
 *
 * @package sourceweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The menu's slug: its Overview (no other screen uses it). */
const SOURCEWEB_SRC_MENU = 'sourceweb';

/** The Sourcing page: every settings screen, report and job, one per tab (admin.php?page=sourceweb-sourcing&tab=…). */
const SOURCEWEB_SRC_PAGE = 'sourceweb-sourcing';

/**
 * WordPress's screen id of the Sourcing page under the menu: the menu title "Sourcing" sanitised, "_page_", the page.
 * admin-menu.php registers the menu with exactly that title, so the id stays this.
 */
const SOURCEWEB_SRC_SCREEN = 'sourcing_page_sourceweb-sourcing';

/** The tabs that are reports or jobs, not settings, in their menu order. */
const SOURCEWEB_SRC_REPORT_TABS = array( 'workers', 'logs' );

/** The tab of the log screens, and its views (&view=…): the refused items, the workers' relay requests, the change log. */
const SOURCEWEB_SRC_LOGS_TAB   = 'logs';
const SOURCEWEB_SRC_LOG_VIEWS = array( 'rejected', 'relay-log', 'log' );

/** The tab with the plugin's own switches; always the last item. */
const SOURCEWEB_SRC_SETTINGS_TAB = 'settings';

/**
 * The page's tabs in menu order: settings screens as given, then the reports and jobs, then Settings.
 *
 * @param array $tabs Tab => label, in the order they were registered.
 * @return array Tab => label.
 */
function sourceweb_src_menu_order( array $tabs ): array {
	$settings = array();
	$reports  = array();
	foreach ( $tabs as $k => $label ) {
		if ( SOURCEWEB_SRC_SETTINGS_TAB === $k || in_array( $k, SOURCEWEB_SRC_REPORT_TABS, true ) ) {
			continue;
		}
		$settings[ $k ] = $label;
	}
	foreach ( SOURCEWEB_SRC_REPORT_TABS as $k ) {
		if ( isset( $tabs[ $k ] ) ) {
			$reports[ $k ] = $tabs[ $k ];
		}
	}
	$last = isset( $tabs[ SOURCEWEB_SRC_SETTINGS_TAB ] ) ? array( SOURCEWEB_SRC_SETTINGS_TAB => $tabs[ SOURCEWEB_SRC_SETTINGS_TAB ] ) : array();
	return $settings + $reports + $last;
}

/**
 * A tab's address relative to wp-admin (also its menu item's slug). Sources is the page's first screen, so its address
 * has no tab.
 *
 * @param string $tab  Tab.
 * @param array  $args More query arguments (already encoded).
 * @return string
 */
function sourceweb_src_tab_path( string $tab = '', array $args = array() ): string {
	$q = array( 'page' => SOURCEWEB_SRC_PAGE );
	if ( in_array( $tab, SOURCEWEB_SRC_LOG_VIEWS, true ) ) { // a log view is a view of the Logs tab
		$q['tab']  = SOURCEWEB_SRC_LOGS_TAB;
		$q['view'] = $tab;
	} elseif ( '' !== $tab && 'sources' !== $tab ) {
		$q['tab'] = $tab;
	}
	return 'admin.php?' . http_build_query( $q + $args, '', '&' );
}

/** The menu item a tab belongs to: the page's own slug for Sources, the tab's address for the others (a log view: Logs). */
function sourceweb_src_tab_menu_slug( string $tab ): string {
	if ( in_array( $tab, SOURCEWEB_SRC_LOG_VIEWS, true ) ) {
		$tab = SOURCEWEB_SRC_LOGS_TAB;
	}
	return '' === $tab || 'sources' === $tab ? SOURCEWEB_SRC_PAGE : sourceweb_src_tab_path( $tab );
}

/** The Overview's address relative to wp-admin. */
function sourceweb_src_overview_path(): string {
	return 'admin.php?page=' . SOURCEWEB_SRC_MENU;
}

/** The Plugins screen's links under the plugin's name, label => address relative to wp-admin. */
function sourceweb_src_action_link_paths(): array {
	return array(
		'Overview' => sourceweb_src_overview_path(),
		'Settings' => sourceweb_src_tab_path( SOURCEWEB_SRC_SETTINGS_TAB ),
	);
}
