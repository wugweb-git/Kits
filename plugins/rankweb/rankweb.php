<?php
/**
 * RankWeb
 *
 * @package           rankweb
 * @author            Wugweb
 * @copyright         Copyright (C) 2020-2026, Wugweb | Digital Experience Agency - admin@wugweb.com
 * @license           GPL-3.0-or-later
 *
 * @wordpress-plugin
 * Plugin Name:       RankWeb
 * Plugin URI:        https://wugweb-git.github.io/Kits/plugins/rankweb/
 * Description:       Complete SEO suite for WordPress: structured schema, canonicals, robots directives, sitemaps, breadcrumbs, internal links, media optimization, and content analysis. Integrates with Rank Math when active.
 * Version:           2.7.0
 * Requires at least: 7.1
 * Requires PHP:      8.0
 * Author:            Wugweb
 * Author URI:        https://wugweb.com/
 * License:           GPLv3 or later
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.html
 * Update URI:        https://wugweb-git.github.io/Kits/plugins/rankweb/
 * Text Domain:       rankweb
 * Domain Path:       /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

defined( 'RANKWEB_VERSION' ) || define( 'RANKWEB_VERSION', '2.7.0' ); // keep equal to the Version header above

if ( ! defined( 'RANKWEB_DIR' ) ) {
	define( 'RANKWEB_DIR', plugin_dir_path( __FILE__ ) );
}
if ( ! defined( 'RANKWEB_FILE' ) ) {
	define( 'RANKWEB_FILE', __FILE__ );
}
// The maker's address: the help sidebar, the plugin details and the author line read it from here, so it is written once.
if ( ! defined( 'RANKWEB_AUTHOR_URL' ) ) {
	define( 'RANKWEB_AUTHOR_URL', 'https://wugweb.com' );
}

require_once RANKWEB_DIR . 'includes/core/icons.php'; // RankWeb's own icon set and brand marks (generated).
require_once RANKWEB_DIR . 'admin/components.php'; // the screen components: page top, buttons, pills, states, rows, charts, brand chips.
require_once RANKWEB_DIR . 'admin/sections/settings/logos.php'; // the logo picker for the services RankWeb names (Media Library).
require_once RANKWEB_DIR . 'includes/models/post-type-roles.php'; // which content type plays news, library, campaign, opportunity, listing, press (the site says; filter rankweb_post_type_roles).
require_once RANKWEB_DIR . 'includes/core/text.php'; // rankweb_plain_text(), used by every file.
require_once RANKWEB_DIR . 'includes/core/caps.php'; // RankWeb's own capability, manage_rankweb (granted from manage_categories).
if ( file_exists( RANKWEB_DIR . 'includes/plugin-info.php' ) ) { // the direct build only; the WordPress.org build has no such file.
	require_once RANKWEB_DIR . 'includes/plugin-info.php'; // icon, banner and View details on the Plugins screen, with or without Rank Math.
}
// Its own update check against the registry (the direct build only; the WordPress.org build leaves the file out).
if ( file_exists( RANKWEB_DIR . 'includes/registry-updates.php' ) ) {
	require_once RANKWEB_DIR . 'includes/registry-updates.php';
}
require_once RANKWEB_DIR . 'admin/sections/settings/rank-math.php'; // the Rank Math connection card: icon, status, Connect / Disconnect
require_once RANKWEB_DIR . 'public/front.php'; // the front-end stylesheet and icons RankWeb's own markup uses (no theme classes).
require_once RANKWEB_DIR . 'includes/modules/breadcrumbs/breadcrumbs-render.php'; // the visible trail above the page title, with or without Rank Math and the Breadcrumbs module.
require_once RANKWEB_DIR . 'includes/modules/media/media-autofill.php'; // new image uploads: empty name, alt, caption, description, image context and keyphrase filled, with or without Rank Math.
require_once RANKWEB_DIR . 'includes/modules/media/media-columns.php'; // Media Library columns: slug, SEO fields, where each file is used, optimisation; with or without Rank Math.
require_once RANKWEB_DIR . 'includes/modules/reprint/reprint.php'; // Reprint, Content Syndication & Canonical Attribution engine (Reprint benchmark).
require_once RANKWEB_DIR . 'includes/integrations/import-columns.php'; // SEO columns another system stores under its own keys are copied into the SEO plugin's fields (sites opt in by prefix).
require_once RANKWEB_DIR . 'includes/modules/content-analysis/editor-sidebar.php'; // Gutenberg Block Editor Sidebar & Live 0-100 Score Engine (Rank Math/Yoast benchmark).
require_once RANKWEB_DIR . 'includes/integrations/search-data.php'; // Search Console data from InsightWeb, else Rank Math's Analytics, else Site Kit; read only.
require_once RANKWEB_DIR . 'includes/modules/content-analysis/seo-score.php'; // The SEO Score: six cohorts, coverage, gates (Notion page "SEO Score", approved 2 Dec 2026).

/** Whether Rank Math is active (it loads after this plugin, so this is asked on plugins_loaded). */
function rankweb_seo_extras_rank_math() {
	return defined( 'RANK_MATH_VERSION' ) && class_exists( '\RankMath\Helper' );
}

/** Each module slug (the names Settings switches off) and the file it loads. */
function rankweb_module_paths(): array {
	return array(
		'helpers' => 'includes/modules/general/shared-rules.php',
		'overview' => 'admin/menu.php',
		'faq' => 'includes/modules/faq/faq.php',
		'hub-fallbacks' => 'includes/core/site-title-fallbacks.php',
		'titles' => 'includes/modules/titles-meta/titles.php',
		'canonical' => 'includes/modules/titles-meta/canonical.php',
		'filtered-views' => 'includes/modules/titles-meta/filtered-views.php',
		'robots' => 'includes/modules/titles-meta/robots.php',
		'schema' => 'includes/modules/schema/schema.php',
		'rank-math-schema' => 'includes/integrations/rank-math/rank-math-schema.php',
		'opengraph' => 'includes/modules/titles-meta/opengraph.php',
		'standalone-head' => 'includes/modules/titles-meta/standalone-head.php',
		'sitemap' => 'includes/modules/sitemap/sitemap.php',
		'redirects' => 'includes/modules/redirects/redirects.php',
		'breadcrumbs' => 'includes/modules/breadcrumbs/breadcrumbs.php',
		'focus-keywords' => 'includes/modules/content-analysis/focus-keywords.php',
		'health' => 'includes/cron/health-watchdog.php',
		'llms' => 'includes/modules/llms/llms.php',
		'markdown' => 'includes/modules/llms/markdown.php',
		'analysis' => 'includes/modules/content-analysis/analysis.php',
		'content-advice' => 'includes/modules/content-analysis/content-advice.php',
		'internal-links' => 'includes/modules/internal-links/internal-links.php',
		'link-audit' => 'includes/modules/internal-links/link-audit.php',
		'link-anchors' => 'includes/modules/internal-links/link-anchors.php',
		'silos' => 'includes/modules/internal-links/silos.php',
		'video' => 'includes/modules/video/video.php',
		'schema-custom' => 'includes/modules/schema/schema-custom.php',
		'schema-gallery' => 'includes/modules/schema/schema-gallery.php',
		'site-tags' => 'includes/modules/titles-meta/site-tags.php',
		'site-checks' => 'includes/modules/site-checks/site-checks.php',
		'bulk-edit' => 'includes/modules/bulk/bulk-edit.php',
		'bulk-csv' => 'includes/modules/bulk/bulk-csv.php',
		'media-seo' => 'includes/modules/media/media-seo.php',
		'redirect-tools' => 'includes/modules/redirects/redirect-tools.php',
		'transport' => 'includes/modules/transport/transport.php',
		'speed' => 'includes/modules/speed/speed.php',
		'speed-pipeline' => 'includes/modules/speed/speed-pipeline.php',
		'webp-convert' => 'includes/modules/webp/webp-convert.php',
		'social' => 'includes/modules/titles-meta/social.php',
		'term-seo' => 'includes/modules/titles-meta/term-seo.php',
		'user-seo' => 'includes/modules/titles-meta/user-seo.php',
		'primary-term' => 'includes/modules/content-analysis/primary-term.php',
		'agent-tools' => 'includes/modules/agent/agent-tools.php',
		'rankweb-dashboard' => 'includes/rest/dashboard-counts.php',
		'rankweb-widget' => 'admin/widgets/counts.php',
		'rankweb-rest' => 'includes/rest/routes.php',
		'rankweb-ui' => 'admin/tabs.php',
		'rankweb-native-admin' => 'admin/screen.php',
		'rankweb-modules' => 'includes/core/modules.php',
		'help-tab' => 'admin/help-tab.php',
	);
}

add_action(
	'plugins_loaded',
	function () {
		define( 'RANKWEB_STANDALONE', ! rankweb_seo_extras_rank_math() );
		require_once RANKWEB_DIR . 'includes/modules/titles-meta/standalone-seo.php'; // who prints the head, site defaults (language, profiles), standalone tags: needs nothing else
		require_once RANKWEB_DIR . 'includes/settings/settings.php'; // first: the modules, their settings and switches
		$off = rankweb_seo_files_off();
		$paths = rankweb_module_paths();
		foreach ( array( 'helpers', 'overview', 'faq', 'hub-fallbacks', 'titles', 'canonical', 'filtered-views', 'robots', 'schema', 'rank-math-schema', 'opengraph', 'standalone-head', 'sitemap', 'redirects', 'breadcrumbs', 'focus-keywords', 'health', 'llms', 'markdown', 'analysis', 'content-advice', 'internal-links', 'link-audit', 'link-anchors', 'silos', 'video', 'schema-custom', 'schema-gallery', 'site-tags', 'site-checks', 'bulk-edit', 'bulk-csv', 'media-seo', 'redirect-tools', 'transport', 'speed', 'speed-pipeline', 'webp-convert', 'social', 'term-seo', 'user-seo', 'primary-term', 'agent-tools', 'rankweb-dashboard', 'rankweb-widget', 'rankweb-rest', 'rankweb-ui', 'rankweb-native-admin', 'rankweb-modules', 'help-tab' ) as $file ) {
			if ( 'rank-math-schema' === $file && ( ! rankweb_seo_extras_rank_math() || ! rankweb_rm_enabled() ) ) {
				continue; // Rank Math schema bridge is only loaded when Rank Math is active and the card says Connected.
			}
			if ( ! in_array( $file, $off, true ) ) { // a module switched off in RankWeb → Settings is not loaded
				require_once RANKWEB_DIR . $paths[ $file ];
			}
		}
		// A switched-off module's scheduled job is taken off (its file, which runs and reschedules it, is not loaded).
		// Checked in admin and cron requests only, so a page view never writes.
		$jobs = array(
			'health'         => 'rankweb_seo_endpoints_watchdog',
			'sitemap'        => 'rankweb_seo_sitemap_daily',
			'internal-links' => array( 'rankweb_link_index_build', 'rankweb_link_audit' ),
			'video'          => 'rankweb_video_sync',
			'site-checks'    => array( 'rankweb_host_check', 'rankweb_indexnow_send' ),
		);
		$idle = array_intersect_key( $jobs, array_flip( $off ) );
		if ( $idle ) {
			add_action(
				'init',
				function () use ( $idle ) {
					if ( ! is_admin() && ! wp_doing_cron() ) {
						return;
					}
					foreach ( $idle as $hooks ) {
						foreach ( (array) $hooks as $hook ) {
							if ( wp_next_scheduled( $hook ) ) {
								wp_clear_scheduled_hook( $hook );
							}
						}
					}
				}
			);
		}
	},
	5
);

// Search Insights' scheduled jobs are InsightWeb's now: switching RankWeb off never stops them.
register_deactivation_hook(
	__FILE__,
	function () {
		// The SEO jobs: titles.php, health-watchdog.php, sitemap.php; the Dashboard counts: dashboard-counts.php.
		foreach ( array( 'rankweb_seo_fill_daily', 'rankweb_seo_endpoints_watchdog', 'rankweb_seo_sitemap_daily', 'rankweb_health_build', 'rankweb_link_index_build', 'rankweb_link_audit', 'rankweb_video_sync', 'rankweb_faq_index_build', 'rankweb_host_check', 'rankweb_indexnow_send' ) as $hook ) {
			wp_clear_scheduled_hook( $hook ); // repeating (no-argument) events only, as Core
		}
		wp_clear_scheduled_hook( 'rankweb_health_build', array( 'now' ) ); // A Count now that has not run yet.
		wp_clear_scheduled_hook( 'rankweb_link_index_build', array( 'now' ) ); // A rebuild after a Settings save.
		wp_clear_scheduled_hook( 'rankweb_link_audit', array( 'now' ) ); // An audit asked for and not yet run.
		wp_clear_scheduled_hook( 'rankweb_link_audit', array( 'more' ) ); // The next slice of a running audit.
	}
);

// More from Kits: one quiet page that lists the other Kits plugins. The WordPress.org build leaves this file out.
if ( file_exists( __DIR__ . '/includes/more-from-kits.php' ) ) {
	require_once __DIR__ . '/includes/more-from-kits.php';
}
