<?php
/**
 * Uninstall InsightWeb. Apart from visitor counting's data (below), by default it deletes nothing: settings, keys, keyword tables and every report it has collected
 * stay, so reinstalling finds everything as it was.
 *
 * Always, whatever the switch below says: visitor counting's table {prefix}insightweb_visits, the options insightweb_vis_db,
 * insightweb_geo_updated and insightweb_visitor_tracking, the country files in uploads/insightweb-geo/, and every scheduled event of
 * this plugin (list under "Scheduled events" below).
 *
 * Only when "Delete this plugin's data when it is deleted" is ticked (InsightWeb → Settings → Numbers → Keeping data,
 * option insightweb_delete_data = 1) it deletes InsightWeb's own data, and exactly this:
 *
 * Custom tables:
 *   {prefix}insightweb_kw_pages, {prefix}insightweb_obs, {prefix}insightweb_rising, {prefix}insightweb_links, {prefix}insightweb_visits,
 *   {prefix}insightweb_rec_issues, {prefix}insightweb_rec_attempts, {prefix}insightweb_rec_observations, {prefix}insightweb_rec_history, {prefix}insightweb_rec_links
 * Options:
 *   every option named insightweb_… (insightweb_db, insightweb_runs, insightweb_off, insightweb_gdelt_on, insightweb_tool_seeds, insightweb_checklist,
 *   insightweb_psi_queue, insightweb_inspect_queue, insightweb_ref_icons, insightweb_link_dr, insightweb_links_gsc_pages, insightweb_links_imports,
 *   insightweb_amplitude (the Amplitude tag's region and switches; its key is in insightweb_keys), the Hotjar Site ID is in insightweb_keys too, insightweb_gsc_coverage, insightweb_bing_cursor, insightweb_crawl_inside, insightweb_crawl_outside, insightweb_live_token, insightweb_vis_db,
 *   the daily server counts insightweb_srv_…, and the other run markers, insightweb_delete_data, insightweb_numbers).
 *   RankWeb's rankweb_seo_settings is RankWeb's and is never changed (an earlier version kept the numbers there).
 * Transients (and their timeouts):
 *   every transient named insightweb_… (insightweb_dash, insightweb_redirects, insightweb_rm_scores, per-user import
 *   results, Bing keyword volumes, …)
 * User settings (WordPress user meta), by key:
 *   each site's Screen Options and hidden columns, which WordPress stores with the site's table prefix (wp_insightweb_keywords_per_page
 *   on the first site, wp_3_insightweb_keywords_per_page on site 3); these go with that site's
 *   data, so a network site with the switch off keeps its users' settings.
 *   the hidden columns of each list screen, which WordPress core saves unprefixed as managetoplevel_page_insightwebcolumnshidden and manageinsightweb_page_insightwebcolumnshidden (exact keys, never a wildcard)
 *   (and the dashboard range insightweb_seo_dash_range, one value per user for the whole network). Both are user-wide: they go only
 *   when every site has the switch on (or for a single site). If any site keeps its data, they stay.
 * Scheduled events (taken off on every uninstall, see above):
 *   insightweb_adsense, insightweb_meta_daily, insightweb_openai_daily, insightweb_pinterest_daily, insightweb_daily, insightweb_rollup, insightweb_daily_telemetry_cron, insightweb_alerts, insightweb_trends, insightweb_ga4, insightweb_psi, insightweb_psi_more, insightweb_clarity, insightweb_clarity_retry,
 *   insightweb_bing, insightweb_bing_kw, insightweb_bing_crawl, insightweb_gsc_types, insightweb_inspect, insightweb_inspect_more, insightweb_crawl, insightweb_path_merge,
 *   insightweb_geo_refresh, insightweb_rising_spikes, insightweb_srv_ai, insightweb_srv_speed, insightweb_dash_build, insightweb_report_cron, insightweb_fetch_favicons, insightweb_fetch_bot_icons — every event of
 *   these hooks, whatever its arguments
 *
 * Before deleting, writes a backup to wp-content/uploads/wugweb-backups/insightweb-uninstall-<YYYYmmdd-His>.jsonl.gz
 * (includes/core/uninstall-backup.php): a header line, then every option below with its value as stored, then every row of
 * every table below (transients are caches and are not kept).
 * RankWeb's rankweb_seo_settings is kept whole in the backup. If the backup cannot be written, nothing is deleted.
 * The service keys (option insightweb_keys), the Google service account key (insightweb_google_sa) and the Google Alerts feed
 * addresses (insightweb_alerts_feeds, each with a feed token) are deleted but never written to the backup file: they are secrets,
 * pasted again (or set in wp-config.php) after a reinstall.
 *
 * On a network, WordPress runs this file once for the whole network. Each site is then cleaned in its own context (its own
 * tables, options, schedules and uploads), and the network's registry cache is deleted once (multisite, A27).
 * A site deleted from a network later is cleaned by includes/core/multisite.php (wpmu_drop_tables), with the same switch.
 *
 * Never deleted: the keyword tables {prefix}insightweb_keywords and {prefix}insightweb_kw_map (InsightWeb's since 18 Nov 2026 and
 * shared with SourceWeb: they hold the owner's Sourcing, Press and Tracked keywords) and their option insightweb_kw_db,
 * posts, users, Site Kit's and Rank Math's data, and any other plugin's options.
 *
 * @package insightweb
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/includes/core/site-cleanup.php'; // insightweb_uninstall_site(), shared with the site-deletion hook.

/**
 * Cleans every site of the network, 100 sites a page, each while it is the current site. WordPress does not run this file
 * again and deletes the plugin's files after it, so this one pass has to do it all. A site that fails is logged with
 * error_log() and the pass goes on; the current site is restored after every site, whatever happened. A page extends the
 * time limit where the host allows it. Each site's clean-up makes no remote calls.
 *
 * @return int[] The ids of the sites that were not cleaned.
 */
function insightweb_uninstall_network(): array {
	$failed = array();
	$all    = array();
	$page   = 0;
	do { // Every site's id first: the decision below needs all of them before any site's options are deleted.
		$ids = array_map( 'intval', (array) get_sites( array( 'number' => 100, 'offset' => 100 * $page, 'fields' => 'ids', 'orderby' => 'id', 'order' => 'ASC' ) ) );
		$all = array_merge( $all, $ids );
		++$page;
	} while ( count( $ids ) === 100 );
	// The user-wide dashboard range goes only when every site has the switch on (see includes/core/site-cleanup.php).
	$user_wide = insightweb_delete_data_everywhere( $all );
	$page      = 0;
	do {
		$ids = array_map( 'intval', (array) get_sites( array( 'number' => 100, 'offset' => 100 * $page, 'fields' => 'ids', 'orderby' => 'id', 'order' => 'ASC' ) ) );
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- where the host allows it; each page gets its own time.
		}
		foreach ( $ids as $insightweb_site ) {
			try {
				switch_to_blog( $insightweb_site );
				try {
					insightweb_uninstall_site( null, $user_wide );
				} finally {
					restore_current_blog();
				}
			} catch ( Throwable $insightweb_error ) {
				$failed[] = $insightweb_site;
				error_log( 'InsightWeb uninstall: site ' . $insightweb_site . ' was not cleaned: ' . $insightweb_error->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			}
		}
		++$page;
	} while ( count( $ids ) === 100 );
	wp_cache_flush(); // Once, after the last site: the object cache is shared by the network, and the deleted options may be in it.
	if ( $failed ) {
		error_log( 'InsightWeb uninstall: ' . count( $failed ) . ' site(s) not cleaned, ids ' . implode( ', ', $failed ) . '. See the readme (Multisite) for removing their tables by hand.' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
	}
	return $failed;
}

if ( function_exists( 'is_multisite' ) && is_multisite() ) {
	insightweb_uninstall_network();
	// The registry's cache is a network-wide transient (includes/registry-updates.php), so the per-site delete above does not reach it.
	delete_site_transient( 'insightweb_reg_registry' );
} else {
	insightweb_uninstall_site( null, true ); // One site: its switch decides, and the function does nothing when the switch is off.
	wp_cache_flush(); // The deleted options may still be in the object cache.
}
