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
 * Version:           0.9.0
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
// Activating PlanWeb switches it on; deactivating switches it off. The hook names are fixed, not built from __FILE__:
// A host can load this file before WordPress maps a symlinked plugin folder, so __FILE__ can give a
// name WordPress never fires (the Deploy check's WordPress links plugins in this way).
add_action( 'activate_planweb/planweb.php', 'planweb_activate' );
add_action( 'deactivate_planweb/planweb.php', 'planweb_deactivate' );

if ( defined( 'PLANWEB_VERSION' ) ) {
	return; // Loaded already.
}

define( 'PLANWEB_VERSION', '0.9.0' );
define( 'PLANWEB_FILE', __FILE__ );
define( 'PLANWEB_DIR', plugin_dir_path( __FILE__ ) );
define( 'PLANWEB_URL', plugin_dir_url( __FILE__ ) );

require_once PLANWEB_DIR . 'includes/core/icons.php'; // PlanWeb's own icon set and brand marks (generated).
require_once PLANWEB_DIR . 'admin/components.php'; // the screen components: header, labels, buttons, pills, states, fields, brand chips
require_once PLANWEB_DIR . 'admin/sections/settings/logos.php'; // channel logos from the Media Library
require_once PLANWEB_DIR . 'includes/models/entries-model.php';
require_once PLANWEB_DIR . 'includes/models/counts-model.php';
require_once PLANWEB_DIR . 'includes/core/switch.php';
require_once PLANWEB_DIR . 'includes/core/store.php';
require_once PLANWEB_DIR . 'includes/modules/import/import.php';
require_once PLANWEB_DIR . 'admin/tables/simple-table.php';
require_once PLANWEB_DIR . 'admin/menu.php';
require_once PLANWEB_DIR . 'admin/screen.php'; // the one page: the tab the request asks for
require_once PLANWEB_DIR . 'admin/pages/dashboard.php';
require_once PLANWEB_DIR . 'admin/pages/entries.php';
require_once PLANWEB_DIR . 'admin/pages/calendar.php'; // the month, week and timeline, the add and edit form, the import check
require_once PLANWEB_DIR . 'admin/pages/settings.php';
require_once PLANWEB_DIR . 'admin/sections/settings/jobs.php'; // the Scheduled jobs form (Settings and the Calendar)
require_once PLANWEB_DIR . 'admin/pages/skills.php'; // the Skills tab, its entries and the owner's own
require_once PLANWEB_DIR . 'admin/help-tab.php';
if ( file_exists( PLANWEB_DIR . 'includes/plugin-info.php' ) ) { // the direct build only; the WordPress.org build has no such file.
	require_once PLANWEB_DIR . 'includes/plugin-info.php';
}
// Its own update check against the registry (the direct build only; the WordPress.org build leaves the file out).
if ( file_exists( PLANWEB_DIR . 'includes/registry-updates.php' ) ) {
	require_once PLANWEB_DIR . 'includes/registry-updates.php';
}
require_once PLANWEB_DIR . 'admin/widgets/next-cards.php'; // the dashboard cards, PlanWeb's own.
require_once PLANWEB_DIR . 'admin/widgets/next.php';
require_once PLANWEB_DIR . 'includes/cron/dashboard-counts.php';
require_once PLANWEB_DIR . 'includes/rest/rest.php';
require_once PLANWEB_DIR . 'includes/models/jobs-model.php';
require_once PLANWEB_DIR . 'includes/modules/jobs/jobs.php';
require_once PLANWEB_DIR . 'includes/modules/jobs/site-schedule.php';
require_once PLANWEB_DIR . 'includes/models/feed-model.php';
require_once PLANWEB_DIR . 'includes/modules/feed/feed.php';
// admin/sections/calendar/views.php is written but not wired (no caller, no script; its author/category/tag fields exist on no entry): not loaded. The Timeline and date-range filter are in includes/models/entries-model.php and admin/pages/calendar.php.
require_once PLANWEB_DIR . 'admin/tab-nav.php';
if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once PLANWEB_DIR . 'includes/cli/class-planweb-cli.php';
}

// More from Kits: one quiet page that lists the other Kits plugins. The WordPress.org build leaves this file out.
if ( file_exists( __DIR__ . '/includes/more-from-kits.php' ) ) {
	require_once __DIR__ . '/includes/more-from-kits.php';
}
