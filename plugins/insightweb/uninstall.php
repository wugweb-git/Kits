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
 *   insightweb_amplitude (the Amplitude tag's region and switches; its key is in insightweb_keys), insightweb_gsc_coverage, insightweb_bing_cursor, insightweb_crawl_inside, insightweb_crawl_outside, insightweb_live_token, insightweb_vis_db,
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
 * On a network, each site is cleaned in its own context (its own tables, options, schedules and uploads), and the network's
 * registry cache is deleted once (multisite, A27). One delete cleans as many sites as its time budget allows (20 seconds);
 * then it stops between two sites with the plugin's files kept, and the next delete carries on from the saved progress
 * (insightweb_uninstall_network()). WordPress deletes the files only when a delete runs to the end.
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

const INSIGHTWEB_UNINSTALL_PROGRESS = 'insightweb_uninstall_progress'; // Site option: {user_wide, done}. Removed with the last site.
const INSIGHTWEB_UNINSTALL_BUDGET   = 20.0; // Seconds (wall clock) one delete may spend on sites before it stops between two of them.

/**
 * The ids of every site of the network, 100 to a page.
 *
 * @return int[]
 */
function insightweb_uninstall_site_ids(): array {
	$all  = array();
	$page = 0;
	do {
		$ids = array_map( 'intval', (array) get_sites( array( 'number' => 100, 'offset' => 100 * $page, 'fields' => 'ids', 'orderby' => 'id', 'order' => 'ASC' ) ) );
		$all = array_merge( $all, $ids );
		++$page;
	} while ( count( $ids ) === 100 );
	return $all;
}

/**
 * Cleans one site of the network, in its own context. A site that throws is logged and reported as not cleaned.
 *
 * @param bool      $user_wide Whether this delete also removes the user-wide settings (never on a network pass: see insightweb_uninstall_network()).
 * @param bool|null $switch    The site's "delete data" switch as it was decided for this site; null reads it now.
 * @return array{ok: bool, on: bool} ok: the site is clean; on: its switch was on.
 */
function insightweb_uninstall_one_site( int $site_id, bool $user_wide, ?callable $backup, ?bool $switch = null ): array {
	try {
		switch_to_blog( $site_id );
		try {
			$on = $switch ?? (bool) get_option( 'insightweb_delete_data', 0 );
			return array( 'ok' => insightweb_uninstall_site( $backup, $user_wide, $on ), 'on' => $on );
		} finally {
			restore_current_blog();
		}
	} catch ( Throwable $insightweb_error ) {
		error_log( 'InsightWeb uninstall: site ' . $site_id . ' was not cleaned: ' . $insightweb_error->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		return array( 'ok' => false, 'on' => false );
	}
}

/**
 * Stops the delete with a message. WordPress does not delete the plugin's files while this file has not returned (core's
 * delete_plugins() removes a plugin only after uninstall.php has run), so the files and the progress option stay, the
 * plugin stays inactive and listed, and the next Delete carries on.
 */
function insightweb_uninstall_stop( string $message ): void {
	wp_die( esc_html( $message ), esc_html__( 'InsightWeb', 'insightweb' ), array( 'back_link' => true ) );
}

/**
 * Cleans every site of the network. One delete does as many sites as fit in its time budget, then stops between two sites
 * (insightweb_uninstall_stop()) with the progress saved: which sites are done, and which of them had their "delete data"
 * switch on. The next delete carries on from there. A site cleaned by an earlier delete is cleaned again only if it has
 * InsightWeb data back (for example after a reactivation), and then with the switch it had. A site that could not be
 * cleaned keeps the plugin: the delete stops, and the next one tries it again. At least one site runs in every delete.
 *
 * The user-wide settings (the dashboard range, the hidden columns) go only when every site of the network was cleaned with
 * its switch on, as before. That is decided at the end, from the sites' switches as they were when each was cleaned, so a
 * site switched off between two deletes keeps its data and the user-wide settings stay with it.
 *
 * When every site is clean, the progress option is removed and the function returns; WordPress then deletes the plugin's files.
 *
 * @param array $opts Test seams: 'budget' (seconds), 'clock' (a callable returning seconds), 'backup' (see uninstall-backup.php).
 */
function insightweb_uninstall_network( array $opts = array() ): void {
	$clock = $opts['clock'] ?? static function (): float {
		return microtime( true );
	};
	$budget = isset( $opts['budget'] ) ? (float) $opts['budget'] : (float) apply_filters( 'insightweb_uninstall_budget', INSIGHTWEB_UNINSTALL_BUDGET );
	if ( defined( 'WP_CLI' ) && WP_CLI ) {
		$budget = INF; // A command-line run has no host time limit to stay under.
	}
	$backup = $opts['backup'] ?? null;
	$start  = (float) $clock();
	if ( function_exists( 'set_time_limit' ) ) {
		@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- where the host allows it.
	}

	$all   = insightweb_uninstall_site_ids();
	$state = get_site_option( INSIGHTWEB_UNINSTALL_PROGRESS, null );
	if ( ! is_array( $state ) ) {
		$state = array( 'done' => array(), 'on' => array() );
		update_site_option( INSIGHTWEB_UNINSTALL_PROGRESS, $state );
	}
	$done = array_values( array_map( 'intval', (array) ( $state['done'] ?? array() ) ) );
	$on   = array_values( array_map( 'intval', (array) ( $state['on'] ?? array() ) ) );

	$fails = array(); // Site id => deletes in a row that failed to clean it (cleared when it is cleaned).
	foreach ( (array) ( $state['fails'] ?? array() ) as $fail_id => $fail_n ) {
		$fails[ (int) $fail_id ] = (int) $fail_n;
	}
	$failed  = array();
	$ran     = 0;   // Sites run in this delete.
	$spent   = 0.0; // Seconds those sites took.
	$stopped = false;
	foreach ( $all as $site_id ) {
		$was_done = in_array( $site_id, $done, true );
		if ( $was_done ) {
			if ( ! insightweb_uninstall_site_has_leftovers( $site_id, in_array( $site_id, $on, true ) ) ) {
				continue; // Cleaned by an earlier delete, and nothing of ours has come back.
			}
		}
		if ( ( $fails[ $site_id ] ?? 0 ) >= 2 ) {
			// Failed on two deletes in a row. Skipped, so that a site which can never be cleaned does not keep the plugin for good:
			// its InsightWeb data stays where it is, and the error log names it.
			error_log( sprintf( 'InsightWeb uninstall: site %d was skipped after two failed deletes; its InsightWeb data is kept. Remove it by hand if needed.', $site_id ) );
			continue;
		}
		if ( $ran > 0 && ( (float) $clock() - $start ) + ( $spent / $ran ) >= $budget ) {
			$stopped = true; // The next site would take this delete past its budget.
			break;
		}
		$t0     = (float) $clock();
		// A site cleaned before keeps the switch it had then; a site not yet cleaned reads its switch now.
		$result = insightweb_uninstall_one_site( $site_id, false, $backup, $was_done ? in_array( $site_id, $on, true ) : null );
		$spent += (float) $clock() - $t0;
		++$ran;
		if ( $result['ok'] ) {
			if ( ! $was_done ) {
				$done[] = $site_id;
			}
			$on = array_values( array_diff( $on, array( $site_id ) ) );
			if ( $result['on'] ) {
				$on[] = $site_id;
			}
			unset( $fails[ $site_id ] );
		} else {
			$failed[]          = $site_id;
			$fails[ $site_id ] = ( $fails[ $site_id ] ?? 0 ) + 1;
		}
		// Saved after every site: a stop at any point loses at most the site in progress, and that one is run again.
		update_site_option( INSIGHTWEB_UNINSTALL_PROGRESS, array( 'done' => $done, 'on' => $on, 'fails' => $fails ) );
	}

	$total   = count( $all );
	$cleaned = count( array_intersect( $all, $done ) );
	if ( $stopped ) {
		insightweb_uninstall_stop(
			sprintf(
				/* translators: 1: sites cleaned so far, 2: sites in the network. */
				__( 'InsightWeb: data removed from %1$d of %2$d sites. The plugin files are kept until every site is cleaned. Delete InsightWeb again to continue.', 'insightweb' ),
				$cleaned,
				$total
			)
		);
		return;
	}
	if ( $failed ) {
		$message = sprintf(
			/* translators: 1: number of sites not cleaned, 2: their ids. */
			__( 'InsightWeb: %1$d site(s) could not be cleaned (ids %2$s). The plugin files are kept. Check the error log, then delete InsightWeb again to retry.', 'insightweb' ),
			count( $failed ),
			implode( ', ', $failed )
		);
		$twice = array_values( array_filter( $failed, fn( $id ) => ( $fails[ $id ] ?? 0 ) >= 2 ) );
		if ( $twice ) {
			$message .= ' ' . sprintf(
				/* translators: %s: the ids of the sites that failed on two deletes in a row. */
				__( 'Site(s) %s have now failed twice: deleting InsightWeb again removes the plugin and leaves their InsightWeb data in place, to be removed by hand.', 'insightweb' ),
				implode( ', ', $twice )
			);
		}
		insightweb_uninstall_stop( $message );
		return;
	}
	if ( $all && array() === array_diff( $all, $on ) ) {
		insightweb_uninstall_user_wide_settings(); // Every site was cleaned with its switch on.
	}
	delete_site_option( INSIGHTWEB_UNINSTALL_PROGRESS ); // Every site is clean: the progress goes with the last one.
	wp_cache_flush(); // Once, after the last site: the object cache is shared by the network, and the deleted options may be in it.
}

/**
 * What WordPress runs for this file: the network pass, or the single site's clean-up.
 */
function insightweb_uninstall_main(): void {
	if ( function_exists( 'is_multisite' ) && is_multisite() ) {
		insightweb_uninstall_network();
		// The registry's cache is a network-wide transient (includes/registry-updates.php), so the per-site delete above does not reach it.
		delete_site_transient( 'insightweb_reg_registry' );
	} else {
		insightweb_uninstall_site( null, true ); // One site: its switch decides, and the function does nothing when the switch is off.
		wp_cache_flush(); // The deleted options may still be in the object cache.
	}
}

if ( ! defined( 'INSIGHTWEB_UNINSTALL_NO_RUN' ) ) { // The test includes this file without running it (tests/uninstall-resume-test.php).
	insightweb_uninstall_main();
}
