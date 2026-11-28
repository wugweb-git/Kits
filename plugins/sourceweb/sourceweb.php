<?php
/**
 * Plugin Name: SourceWeb
 * Plugin URI:        https://wugweb-git.github.io/Kits/plugins/sourceweb/
 * Description: What the workers fetch and how it arrives, in its own SourceWeb menu: Overview, To review, Enrichment review, the settings screens (sources with their feeds and relay, keywords, rules, press queries, categories, AI models), the reports and jobs (workers, rejected items, relay log, change log) and Settings; the worker endpoints (ingest, relay, sourcing policy, relevance, same story, summaries, enrichment) and auto-review. Enhanced by Kits Core, DirectoryWeb and InsightWeb.
 * Version: 0.7.5
 * Update URI: https://wugweb-git.github.io/Kits/plugins/sourceweb/
 * Requires at least: 7.1
 * Requires PHP: 8.0
 * Author: Wugweb
 * Author URI: https://wugweb.com
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: sourceweb
 * Domain Path: /languages
 *
 * Moved out of a site core plugin and Kits Core on 24 Oct 2026 with no change in behaviour: the same option keys,
 * REST routes, cron hooks, admin pages and actions. Core keeps the content types and templates.
 *
 * This file only defines and includes (no functions): it may be reached twice, from Core and as an active plugin.
 *
 * @package sourceweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

defined( 'SOURCEWEB_VERSION' ) || define( 'SOURCEWEB_VERSION', '0.7.5' ); // keep equal to the Version header above
// Core loads this file; if it is also active on its own, the second load stops here.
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
// Track active integrations without blocking standalone operation.
add_action(
	'plugins_loaded',
	function () {
		if ( ! defined( 'SOURCEWEB_STANDALONE' ) ) {
			define( 'SOURCEWEB_STANDALONE', ! defined( 'KITS_CORE_LOADED' ) );
		}
		if ( ! defined( 'SOURCEWEB_DIRECTORY_ACTIVE' ) ) {
			define( 'SOURCEWEB_DIRECTORY_ACTIVE', defined( 'DIRECTORYWEB_LOADED' ) );
		}
		if ( ! defined( 'SOURCEWEB_INSIGHTS_ACTIVE' ) ) {
			define( 'SOURCEWEB_INSIGHTS_ACTIVE', defined( 'INSIGHTWEB_KEYWORDS_LOADED' ) );
		}
	},
	1
);

if ( ! defined( 'MB_IN_BYTES' ) ) {
	define( 'MB_IN_BYTES', 1048576 );
}

// Keyword role bitmasks used by Sourcing (shared with InsightWeb when active).
if ( ! defined( 'SOURCEWEB_KW_ROLE_INCLUDE' ) ) {
	define( 'SOURCEWEB_KW_ROLE_INCLUDE', 1 );
	define( 'SOURCEWEB_KW_ROLE_ANIMAL', 32 );
	define( 'SOURCEWEB_KW_ROLE_CONTEXT', 64 );
	define( 'SOURCEWEB_KW_ROLE_EXCLUDE', 128 );
	define( 'SOURCEWEB_KW_ROLE_SEARCH', 256 );
	define( 'SOURCEWEB_KW_ROLE_PRESS', 512 );
	define( 'SOURCEWEB_KW_ROLE_CATEGORY', 1024 );
	define( 'SOURCEWEB_KW_SOURCING_ROLES', SOURCEWEB_KW_ROLE_INCLUDE | SOURCEWEB_KW_ROLE_ANIMAL | SOURCEWEB_KW_ROLE_CONTEXT | SOURCEWEB_KW_ROLE_EXCLUDE | SOURCEWEB_KW_ROLE_SEARCH | SOURCEWEB_KW_ROLE_CATEGORY );
	define( 'SOURCEWEB_KW_WORKER_ROLES', SOURCEWEB_KW_SOURCING_ROLES | SOURCEWEB_KW_ROLE_PRESS );
}

// Which content type plays which role (news, library, campaign, opportunity, listing, press): the site answers through a filter, never named here.
require_once __DIR__ . '/includes/compat/post-type-roles.php';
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
require_once SOURCEWEB_SOURCING_DIR . 'includes/admin/sourceweb-context.php'; // who may push items in, whether items may go live unreviewed, the publishing switch (off by default)
require_once SOURCEWEB_SOURCING_DIR . 'includes/admin/sourceweb-caps.php'; // SourceWeb's own capability, manage_sourceweb (granted from edit_others_posts)
require_once SOURCEWEB_SOURCING_DIR . 'includes/enhance/content-helpers.php'; // section lists, item tags and meta rules it used from Core (18 Nov 2026)
require_once SOURCEWEB_SOURCING_DIR . 'includes/enhance/research-citation.php'; // research papers' credit: study title, authors, journal (moved from Core, 19 Nov 2026)
require_once SOURCEWEB_SOURCING_DIR . 'includes/sources/sources-config.php'; // the sourcing lists, option aw_sources (moved from Kits Core, 18 Nov 2026)
require_once SOURCEWEB_SOURCING_DIR . 'includes/enhance/attribution.php'; // [aw_source_row], publisher icons and the favicon run, news slugs (moved from Kits Core, 18 Nov 2026)
require_once SOURCEWEB_SOURCING_DIR . 'includes/enhance/summary-rules.php'; // the summary rules (option sourceweb_summary_rules); moved from Core 12 Nov 2026
require_once SOURCEWEB_SOURCING_DIR . 'includes/admin/help-tab.php';
require_once SOURCEWEB_SOURCING_DIR . 'includes/admin/plugin-info.php';
// Its own update check against the registry (the direct build only; the WordPress.org build leaves the file out).
if ( file_exists( SOURCEWEB_SOURCING_DIR . 'includes/admin/registry-updates.php' ) ) {
	require_once SOURCEWEB_SOURCING_DIR . 'includes/admin/registry-updates.php';
}
require_once SOURCEWEB_SOURCING_DIR . 'includes/admin/menu-model.php'; // the Sourcing menu: slugs, screen id, order (admin-menu.php registers it)
require_once SOURCEWEB_SOURCING_DIR . 'includes/admin/legacy-slugs.php'; // the old aw-sourcing-menu and aw-sourcing addresses open the new ones
require_once SOURCEWEB_SOURCING_DIR . 'includes/sources/sources-model.php';
require_once SOURCEWEB_SOURCING_DIR . 'includes/keywords/keywords-model.php'; // phase 2: the lists in the keyword table (Core's)
require_once SOURCEWEB_SOURCING_DIR . 'includes/lifecycle/retire-model.php'; // phase 4: what stops being used, the policy without v1 keys
// Order matters for the Sourcing screens (Sources, Keywords, then these in this order; reports and Settings go last, menu-model.php).
require_once SOURCEWEB_SOURCING_DIR . 'includes/sources/sourcing-policy.php';
require_once SOURCEWEB_SOURCING_DIR . 'includes/sources/source-sites.php';
require_once SOURCEWEB_SOURCING_DIR . 'includes/sources/source-icons.php';
require_once SOURCEWEB_SOURCING_DIR . 'includes/enhance/cc0-images.php'; // publisher images (check, og:image, keep a copy) and the CC0 photo fetch from Openverse (moved from Core, 18 Nov 2026)
require_once SOURCEWEB_SOURCING_DIR . 'includes/enhance/library-pdfs.php'; // which government PDFs we may host and the mirror that copies them (moved from Core, 18 Nov 2026)
require_once SOURCEWEB_SOURCING_DIR . 'includes/sources/sourcing-lists.php';
require_once SOURCEWEB_SOURCING_DIR . 'includes/enhance/summary-rules-admin.php';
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
require_once SOURCEWEB_SOURCING_DIR . 'includes/enhance/directory/enrichment.php';
require_once SOURCEWEB_SOURCING_DIR . 'includes/rules/autoresolve.php'; // the review-queue rules applied when a value is queued (14 Nov 2026)
require_once SOURCEWEB_SOURCING_DIR . 'includes/enhance/directory/enrichment-cleanup.php';
require_once SOURCEWEB_SOURCING_DIR . 'includes/enhance/directory/enrichment-admin.php';
require_once SOURCEWEB_SOURCING_DIR . 'includes/rules/rules-model.php'; // sourcing restructure phase 3: Rules
require_once SOURCEWEB_SOURCING_DIR . 'includes/rules/rules.php';
require_once SOURCEWEB_SOURCING_DIR . 'includes/rules/rules-admin.php';
require_once SOURCEWEB_SOURCING_DIR . 'includes/enhance/directory/enrichment-front.php';
require_once SOURCEWEB_SOURCING_DIR . 'includes/review/review-queue.php';
require_once SOURCEWEB_SOURCING_DIR . 'includes/keywords/keyword-suggestions.php';
require_once SOURCEWEB_SOURCING_DIR . 'includes/ai/ai-jobs.php'; // what each AI job needs (pure)
require_once SOURCEWEB_SOURCING_DIR . 'includes/ai/ai-keys.php';
require_once SOURCEWEB_SOURCING_DIR . 'includes/ai/ai-core-client.php'; // text tasks: the WordPress AI client first (7.0+), else the saved connection
require_once SOURCEWEB_SOURCING_DIR . 'includes/lifecycle/ai-connection-migrate.php'; // one-time: saved key rows to the generic connection fields (removable)
require_once SOURCEWEB_SOURCING_DIR . 'includes/admin/site-health.php';
require_once SOURCEWEB_SOURCING_DIR . 'includes/workers/relay.php';
require_once SOURCEWEB_SOURCING_DIR . 'includes/keywords/keyword-stats.php';
require_once SOURCEWEB_SOURCING_DIR . 'includes/keywords/search-insights-tab.php';
require_once SOURCEWEB_SOURCING_DIR . 'includes/workers/workers.php';
require_once SOURCEWEB_SOURCING_DIR . 'includes/workers/workers-tick.php'; // WP-CLI: wp aw workers-tick (hPanel cron every 15 minutes)
require_once SOURCEWEB_SOURCING_DIR . 'includes/rules/sourcing-terms-admin.php';
require_once SOURCEWEB_SOURCING_DIR . 'includes/keywords/keywords-admin.php'; // phase 2: Keywords on the keyword table
require_once SOURCEWEB_SOURCING_DIR . 'includes/keywords/keyword-push.php'; // receive keyword candidates pushed by InsightWeb (sourceweb_push_keywords)
require_once SOURCEWEB_SOURCING_DIR . 'includes/keywords/keyword-routing.php'; // route a pushed candidate on approval; owner auto-approve rules
// Workers you can organise and AI keys attached to workers (owner, 24 Oct 2026).
require_once SOURCEWEB_SOURCING_DIR . 'includes/workers/workers-meta.php';
require_once SOURCEWEB_SOURCING_DIR . 'includes/workers/worker-union-model.php'; // one definition for every worker (pure)
require_once SOURCEWEB_SOURCING_DIR . 'includes/workers/worker-union.php'; // the list, and the filter plugins add workers through
require_once SOURCEWEB_SOURCING_DIR . 'includes/workers/workers-admin.php';
require_once SOURCEWEB_SOURCING_DIR . 'includes/ai/ai-provider-icons.php';
// The Sourcing menu, its Overview and the Plugins screen links (owner, 25 Oct 2026).
require_once SOURCEWEB_SOURCING_DIR . 'includes/admin/admin-menu.php';
require_once SOURCEWEB_SOURCING_DIR . 'includes/admin/dashboard.php'; // helpers for the Overview and for a site's own Dashboard box
// The screens, on the Kits admin shell (sourceweb-ui.php), and their sourceweb/v1 routes.
require_once SOURCEWEB_SOURCING_DIR . 'includes/admin/sourceweb-model.php';
require_once SOURCEWEB_SOURCING_DIR . 'includes/admin/sourceweb-dashboard.php';
require_once SOURCEWEB_SOURCING_DIR . 'includes/admin/dashboard-widget-model.php'; // the WordPress Dashboard widget: what each line says (pure)
require_once SOURCEWEB_SOURCING_DIR . 'includes/admin/dashboard-widget.php'; // the WordPress Dashboard widget sourceweb_dashboard (no other plugin needed)
require_once SOURCEWEB_SOURCING_DIR . 'includes/rest/sourceweb-rest.php';
require_once SOURCEWEB_SOURCING_DIR . 'includes/rest/sourceweb-rest-pages.php'; // the routes of Sources, Keywords, Rules, Workers, Settings
require_once SOURCEWEB_SOURCING_DIR . 'includes/rest/sourceweb-rest-workers.php';
require_once SOURCEWEB_SOURCING_DIR . 'includes/rest/sourceweb-rest-sources.php';
require_once SOURCEWEB_SOURCING_DIR . 'includes/rest/sourceweb-rest-keywords.php';
require_once SOURCEWEB_SOURCING_DIR . 'includes/rest/sourceweb-rest-rules.php';
require_once SOURCEWEB_SOURCING_DIR . 'includes/rest/sourceweb-rest-ai.php'; // AI models
require_once SOURCEWEB_SOURCING_DIR . 'includes/rest/sourceweb-rest-logs.php'; // Rejected, Relay log, Change log
require_once SOURCEWEB_SOURCING_DIR . 'includes/rest/sourceweb-rest-tools.php'; // manual tools: re-check published items
require_once SOURCEWEB_SOURCING_DIR . 'includes/compat/worker-routes-model.php';
require_once SOURCEWEB_SOURCING_DIR . 'includes/compat/worker-routes.php'; // the workers' routes also at sourceweb/v1/worker-api
require_once SOURCEWEB_SOURCING_DIR . 'includes/admin/sourceweb-ui.php';
require_once SOURCEWEB_SOURCING_DIR . 'includes/admin/sourceweb-standalone.php'; // Sources and AI models as plain admin screens, for a site without Kits Core
require_once SOURCEWEB_SOURCING_DIR . 'includes/admin/sourceweb-standalone-screens.php'; // To review, Enrichment review, Rejected, Relay log and Change log as plain admin screens (0.3.0)
require_once SOURCEWEB_SOURCING_DIR . 'includes/admin/sourceweb-standalone-config.php'; // Keywords, Rules, Places and Workers as plain admin screens (0.3.0)

// More from Kits: one quiet page that lists the other Kits plugins. The WordPress.org build leaves this file out.
if ( file_exists( __DIR__ . '/includes/more-from-kits.php' ) ) {
	require_once __DIR__ . '/includes/more-from-kits.php';
}
