<?php
/**
 * InsightWeb's bootstrap: Search Insights (owner, 24 Oct 2026; plan in docs/org/insightweb-org-plan.md). One record
 * per keyword, with its roles, owning pages, Search Console figures by day, priority and a suggested action. Read-only
 * data and suggestions: nothing here edits Rank Math keyphrases or the Sourcing lists.
 *
 * Moved out of RankWeb on 11 Nov 2026 with no other change (docs/plugins/insightweb-plan.md). Called on plugins_loaded by
 * insightweb.php, or by RankWeb's bridge while InsightWeb is not active yet; whichever calls first loads it, once.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( defined( 'INSIGHTWEB_LOADED' ) ) {
	return; // Already loaded on this request (InsightWeb or RankWeb's bridge, whichever came first).
}
define( 'INSIGHTWEB_LOADED', true );
if ( ! defined( 'INSIGHTWEB_DIR' ) ) {
	define( 'INSIGHTWEB_DIR', dirname( __DIR__, 2 ) . '/' );
}

// The keyword table and its rules are InsightWeb's. Loaded before the checks
// below: SourceWeb uses them even when Search Insights is off.
require_once INSIGHTWEB_DIR . 'includes/models/post-type-roles.php'; // which content type plays news, library, campaign, opportunity, listing (the site says: filter insightweb_post_type_roles)
require_once INSIGHTWEB_DIR . 'includes/db/keyword-loader.php';

define( 'INSIGHTWEB_RANKMATH_ACTIVE', ( defined( 'RANK_MATH_VERSION' ) && class_exists( '\RankMath\Helper' ) ) );

if ( ! function_exists( 'insightweb_caps_grant' ) ) { // Loaded by insightweb.php; here for RankWeb's bridge.
	require_once INSIGHTWEB_DIR . 'includes/core/caps.php';
}
require_once INSIGHTWEB_DIR . 'includes/core/missing.php'; // the words for a missing value (REST, email and screens print them)
require_once INSIGHTWEB_DIR . 'includes/insightweb-icons.php'; // the icon set and brand marks; once only, whoever loads first
require_once INSIGHTWEB_DIR . 'admin/components.php'; // the screen components: header, labels, buttons, pills, states, charts, brand chips
require_once INSIGHTWEB_DIR . 'includes/settings/settings.php'; // the seven numbers (constants) and the API rule, first
require_once INSIGHTWEB_DIR . 'includes/integrations/ai.php'; // the AI adapter: WordPress's AI client, else the connection saved under Keys (off until set up)
require_once INSIGHTWEB_DIR . 'admin/sections/settings/keys.php'; // InsightWeb's own service keys (Settings → Connections), before anything reads one
require_once INSIGHTWEB_DIR . 'admin/sections/settings/icons.php'; // icons for services: shipped icon, else one fetched on save (Context.dev or favicon), else a monogram
require_once INSIGHTWEB_DIR . 'admin/sections/settings/content-types.php'; // Settings → Content types: the owner picks each role, synced options first
require_once INSIGHTWEB_DIR . 'includes/integrations/custom-integrations.php'; // integrations the owner adds on Settings → Connections (stored, tested, read through a filter)
require_once INSIGHTWEB_DIR . 'includes/integrations/integration-drivers.php'; // what each kind of added integration provides, and how its rows are written
require_once INSIGHTWEB_DIR . 'includes/integrations/rest-reader.php'; // reads an added integration through a saved address and field mapping, daily
require_once INSIGHTWEB_DIR . 'includes/integrations/connection-actions.php'; // which actions a connected row offers, and the usage share (pure)
require_once INSIGHTWEB_DIR . 'admin/sections/settings/connections.php'; // the registry of connected services (filter insightweb_connections) and their on/off flags
require_once INSIGHTWEB_DIR . 'admin/sections/settings/schedule.php'; // the registry of scheduled jobs (filter insightweb_jobs) behind Settings → Schedule

require_once INSIGHTWEB_DIR . 'includes/core/migrate.php'; // copies the earlier aw_si_ tables and options to the current names (never drops)
foreach ( array(
	'includes/db/dialect.php', // the database the connection is: MySQL statements stay as they are (A28)
	'includes/db/schema.php',
	'includes/db/run-log.php',
	'includes/functions/run-words.php', // the plain run lines, read by the Connections card and the run log (tests/run-words-test.php)
	'includes/integrations/google-sa.php',
	'includes/integrations/site-kit.php',
	'includes/db/keyword-sync.php',
	'includes/db/ga4-keys.php', // the GA4 day rows keyed in the writer's form (owner observation 14; tests/ga4-keys-wp-test.php)
	'includes/db/path-merge.php',
	'includes/integrations/search-console.php',
	'includes/functions/compute.php',
	'includes/functions/table-export.php', // Export selected (CSV): the pure part (tests/table-export-test.php)
	'includes/functions/sourcing-keywords.php', // the Sourcing keywords sub-tab of Keywords: columns, join, sums (tests/sourcing-keywords-*-test.php)
	'includes/functions/view-aliases.php', // accepted spellings of a view in a link (tests/view-alias-test.php)
	'includes/functions/inspect-order.php', // URL Inspection order (tests/inspect-order-test.php)
	'includes/functions/index-coverage.php', // not-indexed coverage lines (tests/index-coverage-test.php)
	'includes/functions/request-list.php', // Request indexing hand-list: noindex, 14 days, the request log (tests/request-list-test.php)
	'includes/functions/index-queue.php', // not-indexed queue order (tests/index-queue-test.php)
	'includes/functions/site-notes.php',
	'includes/functions/rec-labels.php', // the recommendation type labels, read by the change log in every request (cron and WP-CLI too)
	'includes/functions/change-log.php', // notes what changed on the site by itself (tests/change-log-test.php)
	'includes/functions/volume.php', // the one monthly volume rule for gaps and scores: Keyword Planner or Glimpse only (tests/volume-test.php)
	'includes/functions/score.php',
	'includes/functions/score-model.php', // the Keyword Rank model core: pure (tests/kr-model-core-test.php)
	'includes/functions/score-inputs.php', // the Keyword Rank input states and availability map (tests/kr-input-states-test.php)
	'includes/functions/score-store.php', // the Keyword Rank score store columns and the model run (tests/kr-score-store-test.php)
	'includes/db/retention.php',
	'includes/core/backup-retention.php', // how long the uninstall backups in uploads/wugweb-backups are kept (tests/backup-retention-test.php)
	'includes/core/uninstall-attachments.php', // the attachments InsightWeb makes itself are marked here; the uninstall removes only those.
	'includes/cron/cron.php',
	'includes/core/health.php',
	'includes/db/psi-repair.php', // PageSpeed monthly repair (tests/psi-repair-test.php)
	'includes/core/cron-stall.php', // stalled scheduled jobs (tests/cron-stall-test.php)
	'includes/functions/content-gaps.php',
	'includes/functions/dry-run.php',
	'includes/functions/redirects.php', // redirected Search Console pages take their final page's Analytics (tests/redirect-follow-test.php)
	'includes/functions/observations.php', // pure helpers for the screens (tests/observations-test.php)
	'includes/functions/keyword-disposition.php', // decided keywords: reasons and reopening (tests/keyword-disposition-test.php)
	'includes/functions/owner-age.php', // the grace period of owning pages (Conflicts)
	'admin/tables/admin-table.php',
	'includes/functions/rising.php',
	'includes/functions/rec-conflicts.php', // real conflicts (B8, REC-C3): the head-term matcher and the rule (tests/real-conflict-test.php)
	'includes/functions/rec-sources.php',
	'includes/functions/rec-carry.php', // the owner's state carried from an unknown to an intended item for the same section (bug 12 follow-up; pure; tests/bug-intended-carry-test.php)
	'includes/functions/rec-patterns.php',
	'includes/functions/rec-view.php', // what the recommendation screens show, worked out from the stored issues (pure; tests/rec-view-test.php)
	'admin/menu.php',
	'admin/header.php',
	'admin/tab-nav.php',
	'admin/assets.php',
	'admin/ajax/overview.php',
	'admin/ajax/settings.php',
	'admin/screen.php',
	'admin/pages/overview.php',
	'admin/pages/keywords.php',
	'admin/pages/sourcing-keywords.php', // Keywords → Sourcing keywords (tests/sourcing-keywords-wp-test.php)
	'admin/pages/rising.php',
	'admin/pages/links.php',
	'admin/pages/recommendations.php',
	'admin/pages/clarity.php',
	'admin/pages/ads.php',
	'admin/sections/settings/numbers.php',
	'admin/sections/settings/schedule-and-data.php',
	'admin/sections/overview/ai-citations.php',
	'admin/sections/overview/ai-referrals.php',
	'admin/sections/overview/brand.php',
	'admin/sections/overview/campaigns.php',
	'admin/sections/overview/clarity.php',
	'admin/sections/overview/content-gaps.php',
	'admin/sections/overview/discover-and-news.php',
	'admin/sections/overview/index-status.php',
	'admin/sections/overview/jobs.php',
	'admin/sections/overview/movers.php',
	'admin/sections/overview/not-found.php',
	'admin/sections/overview/priorities.php',
	'admin/sections/overview/quick-wins.php',
	'admin/sections/overview/recommendations.php',
	'admin/sections/overview/referrers.php',
	'admin/sections/overview/request-indexing.php',
	'admin/sections/overview/rising-week.php',
	'admin/sections/overview/setup.php',
	'admin/sections/overview/site-notes.php',
	'admin/sections/overview/site-search.php',
	'includes/cli/cli.php',
) as $insightweb_si_file ) {
	require_once INSIGHTWEB_DIR . $insightweb_si_file;
}
// Phase 2: GA4, PageSpeed, Clarity, searches on the site, the Pages tab, redirects counted as their target.
// Phase 4: the Check list tab with the bookmarklet live check, and the imports on the Settings tab.
// Phase 5: the monthly snapshot CSV and the rebuilt keyword map. Rank Math: SEO scores, and its Search Console rows as a backup.
// Links (31 Oct 2026): who links to us, the Bing Webmaster monthly run and the links seed.
// Crawler access (31 Oct 2026): weekly checks from the server and from outside (workers), in Site Health.
// Server (3 Nov 2026): crawler requests, 4xx/5xx answers and PHP errors per day, and the hPanel numbers typed by hand.
// Dashboard (3 Nov 2026): the SEO box on the WordPress Dashboard, from the stored rows.
// Referrer icons (3 Nov 2026): site icons beside the referring sources on the Overview.
// Search Console types (3 Nov 2026): Discover and Google News per page, and URL Inspection index status.
// Bing crawl (3 Nov 2026): Bing's crawl statistics weekly and keyword volumes monthly.
// Google Alerts (3 Nov 2026): up to two alert feeds from Settings → Connections, as Mention rows on the Links tab.
foreach ( array(
	'public/site-search.php',
	'includes/integrations/ga4.php',
	'includes/integrations/adsense-read.php',
	'includes/integrations/pagespeed.php',
	'includes/integrations/clarity.php',
	'includes/integrations/bing.php',
	'includes/integrations/ahrefs-read.php',
	'includes/integrations/semrush-read.php',
	'includes/core/sources.php',
	'admin/pages/pages.php',
	'admin/pages/checklist.php',
	'includes/imports/imports.php',
	'includes/imports/ai-imports.php',
	'includes/functions/ai-search.php',
	'includes/cron/snapshot.php',
	'includes/integrations/rank-math.php',
	'includes/integrations/rankweb.php',
	'includes/db/links.php',
	'includes/integrations/crawl-check.php',
	'admin/sections/server/crawler-access.php',
	'admin/pages/server.php',
	'public/visitors.php',
	'includes/core/selfcheck.php',
	'admin/widgets/dashboard.php',
	'includes/integrations/referrer-icons.php',
	'includes/integrations/search-console-types.php',
	'includes/integrations/bing-crawl.php',
	'admin/sections/server/bing-crawl.php',
	'includes/integrations/alerts.php',
	'includes/integrations/trends.php',
	'includes/integrations/brightdata.php',
	'includes/integrations/glimpse.php',
	'includes/integrations/serp-drivers.php',
	'includes/integrations/meta.php',
	'includes/integrations/pinterest.php',
	'includes/integrations/openai.php',
	'includes/integrations/google-ads.php',
	'includes/integrations/ads-ingest.php',
	'includes/integrations/ai-spend.php',
	'includes/integrations/meta-organic.php',
	'includes/integrations/expansion-readers.php',
	'includes/integrations/errors.php',
	'includes/functions/opportunity-intel.php',
	'includes/integrations/seranking.php',
	'includes/integrations/amplitude.php', // the Amplitude tag in the front end's head: a key row on Settings → Connections, inert until a consent tool allows analytics
	'includes/integrations/hotjar.php', // the Hotjar tag in the front end's head: a Site ID row on Settings → Connections, inert until a consent tool allows analytics
	'includes/cron/report-email.php',
	'includes/cron/rec-daily.php',
	'includes/imports/tool-imports.php',
	'includes/imports/openseo-positions.php',
	'public/telemetry-404.php',
) as $insightweb_si_file ) {
	require_once INSIGHTWEB_DIR . $insightweb_si_file;
}
unset( $insightweb_si_file );
// 404 and search logging is off until the owner turns it on (Settings, 404 and search log). Version 1.1.2 loaded it by mistake: remove what it stored (raw 404 paths and visitor search terms), once.
add_action(
	'admin_init',
	function () {
		if ( get_option( 'insightweb_held_logs_removed' ) ) {
			return;
		}
		delete_option( 'insightweb_404_log' );
		delete_option( 'insightweb_internal_searches' );
		update_option( 'insightweb_held_logs_removed', 1, false );
	}
);

// The tables are checked on every load, not only on an admin request (owner, 11 Dec 2026): cron, WP-CLI, REST and front-end
// writes used to fail on a fresh install until an admin page had built them. Each check is one option read; dbDelta runs only
// when a version differs. The keyword tables are checked inside the Search Insights check.
// On init (priority 1), not at load: the install needs WordPress's options and transients, which a plain-PHP harness
// boot does not have (CI load-order cases, 12 Dec 2026). Cron, WP-CLI and REST all run after init, so they still find the tables.
if ( function_exists( 'add_action' ) ) {
	add_action( 'init', 'insightweb_si_install', 1 );
}

// The screens: Overview, the tabs and Settings (plain WordPress admin markup).
require_once INSIGHTWEB_DIR . 'includes/rest/dashboard-counts.php';
require_once INSIGHTWEB_DIR . 'includes/rest/country.php'; // the Dashboard by country
require_once INSIGHTWEB_DIR . 'includes/rest/routes.php';
require_once INSIGHTWEB_DIR . 'includes/rest/earlier-routes.php'; // the REST addresses the earlier screen called, handed to the current functions
require_once INSIGHTWEB_DIR . 'admin/help-tab.php';
require_once INSIGHTWEB_DIR . 'includes/core/cache.php'; // the Request indexing list, kept between views
require_once INSIGHTWEB_DIR . 'includes/core/tabs.php'; // the order of the tabs
require_once INSIGHTWEB_DIR . 'admin/pages/skills.php'; // the Skills tab: what InsightWeb does, when, why and what leaves the site (filter insightweb_skills)
require_once INSIGHTWEB_DIR . 'includes/functions/recommendations.php'; // the Recommendations box (rules from score.php; Explain with AI only when an AI connection is set up)
require_once INSIGHTWEB_DIR . 'includes/functions/rec-check.php'; // the check's scorer and windows (B2; pure)
require_once INSIGHTWEB_DIR . 'includes/functions/rec-track.php'; // B12: confidence from the track record (read-time order only)
require_once INSIGHTWEB_DIR . 'includes/functions/recommendation-log.php'; // what was done with each recommendation, and the check, after the wait, of whether it helped
require_once INSIGHTWEB_DIR . 'admin/sections/overview/top.php'; // the Overview top section
