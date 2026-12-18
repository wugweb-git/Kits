<?php
/**
 * Multisite (audit A27). What a network activation and a new site do for InsightWeb.
 *
 * Each site keeps its own tables, options, transients and scheduled events, as on a single site. Nothing here changes a
 * single site: every function returns at once when the install is not a network.
 *
 * - Network activation: WordPress runs the activation hooks of schema.php (tables) and caps.php (capability) for the
 *   current site only. insightweb_si_network_activate() sets up the other sites, at most 100 in the pass; a site it does
 *   not reach gets its tables on its first load (bootstrap.php checks them on init, any request) and its capability on its
 *   first admin request (the admin_init upgrade check in caps.php, since the option is not yet set). Until then a user with
 *   manage_options keeps InsightWeb through the user_has_cap fallback, so nobody loses access in the gap.
 * - A new site: insightweb_si_new_site() sets it up as it is created (wp_initialize_site).
 * - Scheduled events: the init hooks of each module schedule their events on the site that loads, so each site gets its
 *   own events. WordPress keeps the cron list per site and runs each site's events in that site's request.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The sites a network pass sets up: up to 100 of them, not counting the current site (its own hooks set it up).
 *
 * @return int[]
 */
function insightweb_si_network_pass_sites(): array {
	$ids  = array_map( 'intval', (array) get_sites( array( 'number' => 100, 'fields' => 'ids' ) ) );
	$here = (int) get_current_blog_id();
	return array_values( array_filter( $ids, fn( $id ) => $id !== $here ) );
}

/**
 * Loads the files the table install needs, for a request where bootstrap.php has not run. The network activation request is
 * one: WordPress includes the plugin file and calls the activation hooks after plugins_loaded has already fired, so the
 * bootstrap (and with it schema.php) is not loaded there. The same files as bootstrap.php, in the same order, once only.
 */
function insightweb_si_load_install(): void {
	if ( function_exists( 'insightweb_si_install' ) ) {
		return; // already loaded: the bootstrap ran on this request
	}
	foreach ( array( 'includes/db/dialect.php', 'includes/db/keyword-loader.php', 'includes/db/schema.php' ) as $file ) {
		require_once INSIGHTWEB_DIR . $file;
	}
}

/**
 * Installs InsightWeb's tables and capability on the current site.
 */
function insightweb_si_set_up_site(): void {
	insightweb_si_load_install();
	insightweb_si_install();
	insightweb_caps_grant();
}

/**
 * Network activation: sets up the other sites of the network, each while it is the current site.
 *
 * @param bool $network_wide Whether WordPress activated the plugin for the whole network.
 */
function insightweb_si_network_activate( $network_wide = false ): void {
	if ( ! $network_wide || ! is_multisite() ) {
		return; // The current site was set up by the activation hooks of schema.php and caps.php.
	}
	foreach ( insightweb_si_network_pass_sites() as $insightweb_site ) {
		switch_to_blog( $insightweb_site );
		try {
			insightweb_si_set_up_site();
		} finally {
			restore_current_blog();
		}
	}
}

/**
 * Whether InsightWeb is network-active. Only then does a new site get set up here: a plugin active on one site alone
 * does not follow the network's new sites.
 */
function insightweb_si_network_active(): bool {
	if ( ! function_exists( 'is_plugin_active_for_network' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	return is_plugin_active_for_network( plugin_basename( dirname( __DIR__, 2 ) . '/insightweb.php' ) );
}

/**
 * A site is created: sets it up, when InsightWeb is network-active.
 *
 * @param WP_Site|int $new_site The new site (wp_initialize_site passes the site object).
 */
function insightweb_si_new_site( $new_site ): void {
	if ( ! insightweb_si_network_active() ) {
		return;
	}
	$insightweb_id = (int) ( is_object( $new_site ) ? $new_site->blog_id : $new_site );
	if ( $insightweb_id < 1 ) {
		return;
	}
	switch_to_blog( $insightweb_id );
	try {
		insightweb_si_set_up_site();
	} finally {
		restore_current_blog();
	}
}

if ( function_exists( 'register_activation_hook' ) ) { // the plain tests load this file without WordPress
	register_activation_hook( dirname( __DIR__, 2 ) . '/insightweb.php', 'insightweb_si_network_activate' );
}
/**
 * InsightWeb's own tables of a site, without the prefix. The same names uninstall.php drops (tests/multisite-test.php checks it).
 * The keyword tables are SourceWeb's too and are never here.
 *
 * @return string[]
 */
function insightweb_si_site_table_names(): array {
	return array( 'kw_pages', 'obs', 'rising', 'links', 'scores', 'rec_issues', 'rec_attempts', 'rec_observations', 'rec_history', 'rec_links', 'psi_backup' );
}

/**
 * The tables WordPress drops with a deleted site. WordPress has switched to that site by now, so its prefix and options are
 * the site's own. The visitor-counting table goes whatever the switch says (as on uninstall); the site's other tables go only
 * when its "Delete this plugin's data" switch is on, the same rule as uninstall.
 *
 * @param string[] $tables  Full names of the tables WordPress drops for the site.
 * @param int      $site_id The deleted site.
 * @return string[]
 */
function insightweb_si_drop_site_tables( $tables, $site_id = 0 ) {
	global $wpdb;
	$prefix   = $wpdb->prefix;
	$tables   = (array) $tables;
	$tables[] = $prefix . 'insightweb_visits';
	if ( get_option( 'insightweb_delete_data', 0 ) ) {
		foreach ( insightweb_si_site_table_names() as $name ) {
			$tables[] = $prefix . 'insightweb_' . $name;
		}
	}
	return $tables;
}

// Priority 20: core's own wp_initialize_site callback runs at 10 and creates the site's tables and roles. Ours needs the
// roles (insightweb_caps_grant), so it must run after that whatever order the callbacks were added in.
add_action( 'wp_initialize_site', 'insightweb_si_new_site', 20 );
add_filter( 'wpmu_drop_tables', 'insightweb_si_drop_site_tables', 10, 2 );
