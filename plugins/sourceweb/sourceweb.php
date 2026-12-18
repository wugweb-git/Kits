<?php
/**
 * SourceWeb
 *
 * @package           sourceweb
 * @author            Wugweb
 * @copyright         Copyright (C) 2020-2026, Wugweb | Digital Experience Agency - admin@wugweb.com
 * @license           GPL-3.0-or-later
 *
 * @wordpress-plugin
 * Plugin Name: SourceWeb
 * Plugin URI:        https://wugweb-git.github.io/Kits/plugins/sourceweb/
 * Description: What the workers fetch and how it arrives, in its own SourceWeb menu: Overview, To review, Enrichment review, the settings screens (sources with their feeds and relay, keywords, rules, press queries, categories, AI models), the reports and jobs (workers, rejected items, relay log, change log) and Settings; the worker endpoints (ingest, relay, sourcing policy, relevance, same story, summaries, enrichment) and auto-review. Works on its own; DirectoryWeb adds to it when active.
 * Version: 0.8.0
 * Update URI: https://wugweb-git.github.io/Kits/plugins/sourceweb/
 * Requires at least: 7.1
 * Requires PHP: 8.0
 * Author: Wugweb
 * Author URI: https://wugweb.com
 * License: GPLv3 or later
 * License URI: https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain: sourceweb
 * Domain Path: /languages
 *
 * This file only defines and includes (no functions).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

defined( 'SOURCEWEB_VERSION' ) || define( 'SOURCEWEB_VERSION', '0.8.0' ); // keep equal to the Version header above
// A second load of this file stops here.
if ( defined( 'SOURCEWEB_SOURCING_LOADED' ) ) {
	return;
}
define( 'SOURCEWEB_DIR', plugin_dir_path( __FILE__ ) );
define( 'SOURCEWEB_FILE', __FILE__ );
if ( ! defined( 'SOURCEWEB_SOURCING_DIR' ) ) {
	define( 'SOURCEWEB_SOURCING_DIR', SOURCEWEB_DIR );
}
if ( ! defined( 'SOURCEWEB_SOURCING_FILE' ) ) {
	define( 'SOURCEWEB_SOURCING_FILE', SOURCEWEB_FILE );
}
// Track active integrations.
add_action(
	'plugins_loaded',
	function () {
		if ( ! defined( 'SOURCEWEB_DIRECTORY_ACTIVE' ) ) {
			define( 'SOURCEWEB_DIRECTORY_ACTIVE', defined( 'DIRECTORYWEB_LOADED' ) );
		}
	},
	1
);

if ( ! defined( 'MB_IN_BYTES' ) ) {
	define( 'MB_IN_BYTES', 1048576 );
}

// Keyword role bitmasks used by Sourcing (stored in SourceWeb's own keyword table). Bit 32 is unused.
if ( ! defined( 'SOURCEWEB_KW_ROLE_INCLUDE' ) ) {
	define( 'SOURCEWEB_KW_ROLE_INCLUDE', 1 );
	define( 'SOURCEWEB_KW_ROLE_CONTEXT', 64 );
	define( 'SOURCEWEB_KW_ROLE_EXCLUDE', 128 );
	define( 'SOURCEWEB_KW_ROLE_SEARCH', 256 );
	define( 'SOURCEWEB_KW_ROLE_PRESS', 512 );
	define( 'SOURCEWEB_KW_ROLE_CATEGORY', 1024 );
	define( 'SOURCEWEB_KW_SOURCING_ROLES', SOURCEWEB_KW_ROLE_INCLUDE | SOURCEWEB_KW_ROLE_CONTEXT | SOURCEWEB_KW_ROLE_EXCLUDE | SOURCEWEB_KW_ROLE_SEARCH | SOURCEWEB_KW_ROLE_CATEGORY );
	define( 'SOURCEWEB_KW_WORKER_ROLES', SOURCEWEB_KW_SOURCING_ROLES | SOURCEWEB_KW_ROLE_PRESS );
}

// Which content type plays which role (news, library, campaign, opportunity, listing, press): the site answers through a filter, never named here.
require_once __DIR__ . '/includes/core/icons.php'; // SourceWeb's own icon set and brand marks (generated).
require_once __DIR__ . '/includes/models/post-type-roles.php';
// The market (country, language, time zone) and the lists a site supplies through filters; plain functions, no WordPress needed.
require_once __DIR__ . '/includes/sources/market.php';
// The host and publisher helpers first, before the check: the site layer and other plugins call sourceweb_host() and sourceweb_publishers().
require_once __DIR__ . '/includes/sources/sourcing-basics.php';
// The issuer label too (no dependency): the site layer's Library item box and card chips call sourceweb_issuer_short() and sourceweb_issuer_box().
require_once __DIR__ . '/includes/enhance/issuers.php';
define( 'SOURCEWEB_SOURCING_LOADED', '0.1.0' );
if ( ! defined( 'SOURCEWEB_SOURCING_DIR' ) ) {
	define( 'SOURCEWEB_SOURCING_DIR', __DIR__ . '/' );
}

// The menu's shape and the Sources model (plain functions, tested without WordPress by tests/run.php) first.
require_once SOURCEWEB_SOURCING_DIR . 'includes/core/context.php'; // who may push items in, whether items may go live unreviewed, the publishing switch (off by default)
require_once SOURCEWEB_SOURCING_DIR . 'includes/core/caps.php'; // SourceWeb's own capability, manage_sourceweb (granted from edit_others_posts)
require_once SOURCEWEB_SOURCING_DIR . 'includes/core/migrate.php'; // copies the options, worker logs and enrichment table stored under the earlier names to the current ones (never drops)
require_once SOURCEWEB_SOURCING_DIR . 'includes/enhance/content-helpers.php'; // section lists, item tags and meta rules
require_once SOURCEWEB_SOURCING_DIR . 'includes/enhance/research-citation.php'; // research papers' credit: study title, authors, journal
require_once SOURCEWEB_SOURCING_DIR . 'includes/sources/sources-config.php'; // the sourcing lists, option sourceweb_sources
require_once SOURCEWEB_SOURCING_DIR . 'includes/enhance/attribution.php'; // [sourceweb_source_row], publisher icons and the favicon run, news slugs
require_once SOURCEWEB_SOURCING_DIR . 'includes/enhance/summary-rules.php'; // the summary rules (option sourceweb_summary_rules)
require_once SOURCEWEB_SOURCING_DIR . 'admin/help-tab.php';
if ( file_exists( SOURCEWEB_SOURCING_DIR . 'includes/plugin-info.php' ) ) { // the direct build only; the WordPress.org build has no such file.
	require_once SOURCEWEB_SOURCING_DIR . 'includes/plugin-info.php';
}
// Its own update check against the registry (the direct build only; the WordPress.org build leaves the file out).
if ( file_exists( SOURCEWEB_SOURCING_DIR . 'includes/registry-updates.php' ) ) {
	require_once SOURCEWEB_SOURCING_DIR . 'includes/registry-updates.php';
}
require_once SOURCEWEB_SOURCING_DIR . 'admin/menu-addresses.php'; // the Sourcing menu: slugs, screen id, order (menu.php registers it)
require_once SOURCEWEB_SOURCING_DIR . 'includes/sources/sources-model.php';
require_once SOURCEWEB_SOURCING_DIR . 'includes/keywords/keywords-model.php'; // phase 2: the lists in the keyword table
require_once SOURCEWEB_SOURCING_DIR . 'includes/core/retire-model.php'; // phase 4: what stops being used, the policy without v1 keys
// Order matters for the Sourcing screens (Sources, Keywords, then these in this order; reports and Settings go last, menu-addresses.php).
require_once SOURCEWEB_SOURCING_DIR . 'includes/sources/sourcing-policy.php';
require_once SOURCEWEB_SOURCING_DIR . 'includes/integrations/search-data.php'; // optional search data: the three filters, the Manual import provider (loaded before the code that asks)
require_once SOURCEWEB_SOURCING_DIR . 'includes/sources/source-sites.php';
require_once SOURCEWEB_SOURCING_DIR . 'includes/sources/source-icons.php';
require_once SOURCEWEB_SOURCING_DIR . 'includes/enhance/cc0-images.php'; // publisher images (check, og:image, keep a copy) and the CC0 photo fetch from Openverse
require_once SOURCEWEB_SOURCING_DIR . 'includes/enhance/library-pdfs.php'; // which government PDFs we may host and the mirror that copies them
require_once SOURCEWEB_SOURCING_DIR . 'includes/sources/sourcing-lists.php';
require_once SOURCEWEB_SOURCING_DIR . 'includes/enhance/summary-rules-route.php'; // GET summary-rules for the workers, and the option's save check
require_once SOURCEWEB_SOURCING_DIR . 'includes/rules/relevance.php';
require_once SOURCEWEB_SOURCING_DIR . 'includes/sources/external-services-model.php'; // every outside service, for the readme check (pure)
require_once SOURCEWEB_SOURCING_DIR . 'includes/sources/source-types-model.php'; // the ways an item enters (pure)
require_once SOURCEWEB_SOURCING_DIR . 'includes/places/places-model.php'; // where an item goes: places, routes, boolean tests (pure)
require_once SOURCEWEB_SOURCING_DIR . 'includes/places/places.php'; // the registry other plugins add to, and the routes from settings
require_once SOURCEWEB_SOURCING_DIR . 'includes/workers/ingest.php';
require_once SOURCEWEB_SOURCING_DIR . 'includes/sources/opportunities-site.php';
require_once SOURCEWEB_SOURCING_DIR . 'includes/rules/auto-review.php';
require_once SOURCEWEB_SOURCING_DIR . 'includes/rules/same-story.php';
require_once SOURCEWEB_SOURCING_DIR . 'includes/enhance/summary-rewrite.php';
require_once SOURCEWEB_SOURCING_DIR . 'includes/enhance/news-titles.php';
require_once SOURCEWEB_SOURCING_DIR . 'includes/integrations/adapters/directoryweb.php'; // adapter: DirectoryWeb listings (only when it is active)
require_once SOURCEWEB_SOURCING_DIR . 'includes/enhance/directory/enrichment.php';
require_once SOURCEWEB_SOURCING_DIR . 'includes/rules/autoresolve.php'; // the review-queue rules applied when a value is queued (14 Nov 2026)
require_once SOURCEWEB_SOURCING_DIR . 'includes/enhance/directory/enrichment-cleanup.php';
require_once SOURCEWEB_SOURCING_DIR . 'admin/enrichment.php'; // Enrichment review's menu item and filter, the enrichment settings' checks, the source beside each listing field
require_once SOURCEWEB_SOURCING_DIR . 'includes/rules/rules-model.php'; // sourcing restructure phase 3: Rules
require_once SOURCEWEB_SOURCING_DIR . 'includes/rules/rules.php';
require_once SOURCEWEB_SOURCING_DIR . 'includes/rules/rule-saves.php'; // the Rules tab's saves, the old tabs' redirect, help tabs
require_once SOURCEWEB_SOURCING_DIR . 'public/enrichment.php';
require_once SOURCEWEB_SOURCING_DIR . 'includes/review/review-queue.php';
require_once SOURCEWEB_SOURCING_DIR . 'includes/keywords/keyword-store.php'; // SourceWeb's own keyword table and its functions (sourceweb_kw_*)
require_once SOURCEWEB_SOURCING_DIR . 'includes/keywords/keyword-suggestions.php';
require_once SOURCEWEB_SOURCING_DIR . 'includes/integrations/ai/jobs.php'; // what each AI job needs (pure)
require_once SOURCEWEB_SOURCING_DIR . 'includes/integrations/ai/keys.php';
require_once SOURCEWEB_SOURCING_DIR . 'includes/integrations/ai/core-client.php'; // text tasks: the WordPress AI client first (7.0+), else the saved connection
require_once SOURCEWEB_SOURCING_DIR . 'admin/site-health.php';
require_once SOURCEWEB_SOURCING_DIR . 'includes/workers/relay.php';
require_once SOURCEWEB_SOURCING_DIR . 'includes/keywords/keyword-stats.php';
require_once SOURCEWEB_SOURCING_DIR . 'includes/keywords/keyword-results.php';
require_once SOURCEWEB_SOURCING_DIR . 'includes/workers/workers.php';
require_once SOURCEWEB_SOURCING_DIR . 'includes/workers/workers-tick.php'; // WP-CLI: wp sourceweb workers-tick (hPanel cron every 15 minutes)
require_once SOURCEWEB_SOURCING_DIR . 'includes/rules/section-rules-save.php'; // Section rules' save
require_once SOURCEWEB_SOURCING_DIR . 'includes/keywords/keyword-saves.php'; // phase 2: the Keywords tab's saves on the keyword table
require_once SOURCEWEB_SOURCING_DIR . 'includes/keywords/keyword-push.php'; // receive keyword candidates pushed by any plugin (sourceweb_push_keywords)
require_once SOURCEWEB_SOURCING_DIR . 'includes/keywords/keyword-routing.php'; // route a pushed candidate on approval; owner auto-approve rules
// Workers you can organise and AI keys attached to workers (owner, 24 Oct 2026).
require_once SOURCEWEB_SOURCING_DIR . 'includes/workers/workers-meta.php';
require_once SOURCEWEB_SOURCING_DIR . 'includes/workers/worker-union-model.php'; // one definition for every worker (pure)
require_once SOURCEWEB_SOURCING_DIR . 'includes/workers/worker-union.php'; // the list, and the filter plugins add workers through
require_once SOURCEWEB_SOURCING_DIR . 'includes/workers/worker-saves.php'; // the Workers tab's rows and saves
require_once SOURCEWEB_SOURCING_DIR . 'includes/integrations/ai/provider-icons.php';
// The Dashboard tab and the Plugins screen links (owner, 25 Oct 2026).
require_once SOURCEWEB_SOURCING_DIR . 'admin/pages/dashboard.php';
require_once SOURCEWEB_SOURCING_DIR . 'admin/pages/dashboard-model.php'; // the Dashboard's figures, also for a site's own Dashboard box
// The pages (admin/screen.php draws them), and their sourceweb/v1 routes.
require_once SOURCEWEB_SOURCING_DIR . 'admin/screen-model.php';
require_once SOURCEWEB_SOURCING_DIR . 'includes/cron/dashboard-counts.php';
require_once SOURCEWEB_SOURCING_DIR . 'admin/widgets/dashboard-model.php'; // the WordPress Dashboard widget: what each line says (pure)
require_once SOURCEWEB_SOURCING_DIR . 'admin/widgets/dashboard.php'; // the WordPress Dashboard widget sourceweb_dashboard (no other plugin needed)
require_once SOURCEWEB_SOURCING_DIR . 'includes/rest/routes.php';
require_once SOURCEWEB_SOURCING_DIR . 'includes/rest/pages.php'; // the routes of Sources, Keywords, Rules, Workers, Settings
require_once SOURCEWEB_SOURCING_DIR . 'includes/rest/workers.php';
require_once SOURCEWEB_SOURCING_DIR . 'includes/rest/sources.php';
require_once SOURCEWEB_SOURCING_DIR . 'includes/rest/keywords.php';
require_once SOURCEWEB_SOURCING_DIR . 'includes/rest/rules.php';
require_once SOURCEWEB_SOURCING_DIR . 'includes/rest/ai.php'; // AI models
require_once SOURCEWEB_SOURCING_DIR . 'includes/rest/logs.php'; // Rejected, Relay log, Change log
require_once SOURCEWEB_SOURCING_DIR . 'includes/rest/tools.php'; // manual tools: re-check published items
require_once SOURCEWEB_SOURCING_DIR . 'admin/components.php'; // the shared building blocks: buttons, pills, states, charts, brand chips, field rows, table toolbar
require_once SOURCEWEB_SOURCING_DIR . 'admin/sections/settings/logos.php'; // sources' and AI models' logos from the Media Library
require_once SOURCEWEB_SOURCING_DIR . 'admin/screen.php'; // the frame: header, tab bar, notices, then the page
require_once SOURCEWEB_SOURCING_DIR . 'admin/pages/settings.php';
require_once SOURCEWEB_SOURCING_DIR . 'admin/pages/skills.php'; // the Skills tab and its SKILL.md download
require_once SOURCEWEB_SOURCING_DIR . 'admin/menu.php'; // Plugins → SourceWeb and its screens
require_once SOURCEWEB_SOURCING_DIR . 'admin/plugin-links.php'; // links on the Plugins screen
require_once SOURCEWEB_SOURCING_DIR . 'admin/tab-nav.php'; // the tab bar
require_once SOURCEWEB_SOURCING_DIR . 'admin/header.php'; // the screen header
require_once SOURCEWEB_SOURCING_DIR . 'admin/assets.php'; // admin CSS and JS on own screens
require_once SOURCEWEB_SOURCING_DIR . 'admin/page-helpers.php'; // what every page uses: the tab dispatch, addresses, notices, the form guard, lists
require_once SOURCEWEB_SOURCING_DIR . 'admin/pages/sources.php';
require_once SOURCEWEB_SOURCING_DIR . 'admin/pages/ai.php'; // AI models
require_once SOURCEWEB_SOURCING_DIR . 'admin/pages/review.php'; // To review and its Enrichment review view
require_once SOURCEWEB_SOURCING_DIR . 'admin/pages/logs.php'; // Rejected, Relay log and Change log
require_once SOURCEWEB_SOURCING_DIR . 'admin/pages/keywords.php';
require_once SOURCEWEB_SOURCING_DIR . 'admin/pages/rules.php';
require_once SOURCEWEB_SOURCING_DIR . 'admin/pages/places.php';
require_once SOURCEWEB_SOURCING_DIR . 'admin/pages/workers.php';

// More from Kits: one quiet page that lists the other Kits plugins. The WordPress.org build leaves this file out.
if ( file_exists( __DIR__ . '/includes/more-from-kits.php' ) ) {
	require_once __DIR__ . '/includes/more-from-kits.php';
}
