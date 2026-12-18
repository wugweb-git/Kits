<?php
/**
 * InsightWeb
 *
 * Search Insights, moved out of RankWeb on 11 Nov 2026 with no other change: the same screen, names, tables, options,
 * scheduled jobs and routes (docs/plugins/insightweb-plan.md). Rank Math is optional: its scores and Search Console
 * rows are read only when it is active (INSIGHTWEB_RANKMATH_ACTIVE, set in includes/core/bootstrap.php). It also
 * owns the keyword table SourceWeb shares (includes/db/keyword-loader.php, the table is kept in this plugin), loaded first.
 *
 * @package           insightweb
 * @author            Wugweb
 * @copyright         Copyright (C) 2020-2026, Wugweb | Digital Experience Agency - admin@wugweb.com
 * @license           GPL-3.0-or-later
 *
 * @wordpress-plugin
 * Plugin Name:       InsightWeb
 * Plugin URI:        https://wugweb-git.github.io/Kits/plugins/insightweb/
 * Description:       Search Console, GA4, Clarity, PageSpeed, Bing, keywords and rising terms for Kits sites.
 * Version:           1.7.0
 * Update URI:        https://wugweb-git.github.io/Kits/plugins/insightweb/
 * Requires at least: 7.1
 * Requires PHP:      8.0
 * Author:            Wugweb
 * Author URI:        https://wugweb.com/
 * License:           GPL-3.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain:       insightweb
 * Domain Path:       /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'INSIGHTWEB_VERSION', '1.7.0' ); // equal to the header's Version.
define( 'INSIGHTWEB_FILE', __FILE__ ); // RankWeb's bridge loads Search Insights only while this is not defined.
if ( ! defined( 'INSIGHTWEB_DIR' ) ) { // already set by the bootstrap on the request that activates InsightWeb
	define( 'INSIGHTWEB_DIR', plugin_dir_path( __FILE__ ) );
}

require_once INSIGHTWEB_DIR . 'includes/insightweb-icons.php'; // InsightWeb's own icon set and brand marks (generated).
require_once INSIGHTWEB_DIR . 'includes/db/keyword-loader.php'; // the keyword table SourceWeb shares; needs no other plugin
require_once INSIGHTWEB_DIR . 'includes/integrations/search-data-provider.php'; // answers other plugins' search data filters (optional; hooks filter names only)
require_once INSIGHTWEB_DIR . 'includes/core/caps.php'; // InsightWeb's own capability, manage_insightweb (granted from manage_options).
require_once INSIGHTWEB_DIR . 'includes/core/multisite.php'; // A27: a network activation and a new site set up each site (tables, capability).
if ( file_exists( INSIGHTWEB_DIR . 'includes/plugin-info.php' ) ) { // the direct build only; the WordPress.org build has no such file.
	require_once INSIGHTWEB_DIR . 'includes/plugin-info.php'; // icon, banner and View details on the Plugins screen.
}
// Its own update check against the registry (the direct build only; the WordPress.org build leaves the file out).
if ( file_exists( INSIGHTWEB_DIR . 'includes/registry-updates.php' ) ) {
	require_once INSIGHTWEB_DIR . 'includes/registry-updates.php';
}

// Priority 5, as Search Insights loaded inside RankWeb. The bootstrap loads once, whoever calls it first.
add_action(
	'plugins_loaded',
	function () {
		require_once INSIGHTWEB_DIR . 'includes/core/bootstrap.php';
	},
	5
);

// Deactivation clears InsightWeb's scheduled events (bug 2, 18 Dec 2026). Data, options and keys are kept, and
// reactivation books the events again.
require_once INSIGHTWEB_DIR . 'includes/core/deactivate.php';
register_deactivation_hook( __FILE__, 'insightweb_deactivate_cron' );

// More from Kits: one quiet page that lists the other Kits plugins. The WordPress.org build leaves this file out.
if ( file_exists( __DIR__ . '/includes/more-from-kits.php' ) ) {
	require_once __DIR__ . '/includes/more-from-kits.php';
}
