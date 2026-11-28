<?php
/**
 * PlanWeb
 *
 * @package           planweb
 * @author            Wugweb
 * @copyright         2026 Wugweb
 * @license           GPL-2.0-or-later
 *
 * @wordpress-plugin
 * Plugin Name:       PlanWeb
 * Plugin URI:        https://wugweb-git.github.io/Kits/plugins/planweb/
 * Description:       The team's calendar in WordPress: dates and content, social, email and campaign plans. Posts nothing to social networks; emails site users only if you switch reminders or the digest on.
 * Version:           0.7.4
 * Update URI:           https://wugweb-git.github.io/Kits/plugins/planweb/
 * Requires at least: 7.1
 * Requires PHP:      8.0
 * Author:            Wugweb
 * Author URI:        https://wugweb.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       planweb
 * Domain Path:       /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// Standalone compatibility layer: provides fallback implementations when Kits Core is inactive.
require_once __DIR__ . '/includes/standalone-fallback.php';

// Track standalone mode dynamically on plugins_loaded so boot order between plugins does not matter.
add_action(
	'plugins_loaded',
	function () {
		if ( ! defined( 'PLANWEB_STANDALONE' ) ) {
			define( 'PLANWEB_STANDALONE', ! defined( 'KITS_CORE_LOADED' ) );
		}
	},
	1
);

// Activating PlanWeb switches it on; deactivating switches it off. The hook names are fixed, not built from __FILE__:
// A host can load this file before WordPress maps a symlinked plugin folder, so __FILE__ can give a
// name WordPress never fires (the Deploy check's WordPress links plugins in this way).
add_action( 'activate_planweb/planweb.php', 'planweb_activate' );
add_action( 'deactivate_planweb/planweb.php', 'planweb_deactivate' );

if ( defined( 'PLANWEB_VERSION' ) ) {
	return; // Loaded already.
}

define( 'PLANWEB_VERSION', '0.7.4' );
define( 'PLANWEB_FILE', __FILE__ );
define( 'PLANWEB_DIR', plugin_dir_path( __FILE__ ) );
define( 'PLANWEB_URL', plugin_dir_url( __FILE__ ) );

require_once PLANWEB_DIR . 'includes/model.php';
require_once PLANWEB_DIR . 'includes/ui-model.php';
require_once PLANWEB_DIR . 'includes/switch.php';
require_once PLANWEB_DIR . 'includes/store.php';
require_once PLANWEB_DIR . 'includes/import.php';
require_once PLANWEB_DIR . 'includes/admin-table.php';
require_once PLANWEB_DIR . 'includes/admin.php';
require_once PLANWEB_DIR . 'includes/legacy-slugs.php'; // the old aw-dates address (28 Nov 2026)
require_once PLANWEB_DIR . 'includes/help-tab.php';
require_once PLANWEB_DIR . 'includes/plugin-info.php';
// Its own update check against the registry (the direct build only; the WordPress.org build leaves the file out).
if ( file_exists( PLANWEB_DIR . 'includes/registry-updates.php' ) ) {
	require_once PLANWEB_DIR . 'includes/registry-updates.php';
}
require_once PLANWEB_DIR . 'includes/planweb-cards.php'; // the dashboard cards, PlanWeb's own.
require_once PLANWEB_DIR . 'includes/dashboard.php';
require_once PLANWEB_DIR . 'includes/kits-hub.php';
require_once PLANWEB_DIR . 'includes/planweb-dashboard.php';
require_once PLANWEB_DIR . 'includes/planweb-rest.php';
require_once PLANWEB_DIR . 'includes/jobs-model.php';
require_once PLANWEB_DIR . 'includes/jobs.php';
require_once PLANWEB_DIR . 'includes/site-schedule.php';
require_once PLANWEB_DIR . 'includes/feed-model.php';
require_once PLANWEB_DIR . 'includes/feed.php';
// includes/calendar-views.php is written but not wired (no caller, no script; its author/category/tag fields exist on no entry): not loaded. The Timeline and date-range filter are in model.php and admin.php.
require_once PLANWEB_DIR . 'includes/planweb-ui.php';
if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once PLANWEB_DIR . 'includes/class-planweb-cli.php';
}

// More from Kits: one quiet page that lists the other Kits plugins. The WordPress.org build leaves this file out.
if ( file_exists( __DIR__ . '/includes/more-from-kits.php' ) ) {
	require_once __DIR__ . '/includes/more-from-kits.php';
}
