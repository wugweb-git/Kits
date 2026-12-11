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
 *   insightweb_gsc_coverage, insightweb_bing_cursor, insightweb_crawl_inside, insightweb_crawl_outside, insightweb_live_token, insightweb_vis_db,
 *   the daily server counts insightweb_srv_…, and the other run markers, insightweb_delete_data, insightweb_numbers).
 *   RankWeb's rankweb_seo_settings is RankWeb's and is never changed (an earlier version kept the numbers there).
 * Transients (and their timeouts):
 *   every transient named insightweb_… (insightweb_dash, insightweb_redirects, insightweb_rm_scores, per-user import
 *   results, Bing keyword volumes, …)
 * Scheduled events (taken off on every uninstall, see above):
 *   insightweb_daily, insightweb_rollup, insightweb_daily_telemetry_cron, insightweb_alerts, insightweb_trends, insightweb_ga4, insightweb_psi, insightweb_psi_more, insightweb_clarity, insightweb_clarity_retry,
 *   insightweb_bing, insightweb_bing_kw, insightweb_bing_crawl, insightweb_gsc_types, insightweb_inspect, insightweb_inspect_more, insightweb_crawl, insightweb_path_merge,
 *   insightweb_geo_refresh, insightweb_rising_spikes, insightweb_srv_ai, insightweb_srv_speed, insightweb_dash_build, insightweb_report_cron, insightweb_fetch_favicons, insightweb_fetch_bot_icons — every event of
 *   these hooks, whatever its arguments
 *
 * Before deleting, writes a backup to wp-content/uploads/wugweb-backups/insightweb-uninstall-<YYYYmmdd-His>.jsonl.gz
 * (includes/core/uninstall-backup.php): a header line, then every option below with its value as stored, then every row of
 * every table below (transients are caches and are not kept).
 * RankWeb's rankweb_seo_settings is kept whole in the backup. If the backup cannot be written, nothing is deleted.
 * The service keys (option insightweb_keys) are deleted but never written to the backup file: they are secrets, pasted
 * again (or set in wp-config.php) after a reinstall.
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

global $wpdb;

// Visitor counting (country and shortened IP, off by default since 1.1.4) is personal-data-adjacent, so it goes on every
// uninstall, whatever "Delete this plugin's data" says: its table, its country lookup files and their schedule.
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'insightweb_visits' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.DirectDatabaseQuery.SchemaChange -- fixed table name.
delete_option( 'insightweb_vis_db' );
delete_option( 'insightweb_geo_updated' );
delete_option( 'insightweb_visitor_tracking' );
wp_unschedule_hook( 'insightweb_geo_refresh' );
$insightweb_geo_dir = trailingslashit( wp_upload_dir( null, false )['basedir'] ) . 'insightweb-geo/';
foreach ( array( 'v4.bin', 'v6.bin', 'v4.bin.new', 'v6.bin.new' ) as $insightweb_geo_file ) {
	if ( file_exists( $insightweb_geo_dir . $insightweb_geo_file ) ) {
		wp_delete_file( $insightweb_geo_dir . $insightweb_geo_file );
	}
}
if ( is_dir( $insightweb_geo_dir ) ) {
	@rmdir( $insightweb_geo_dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- only when empty.
}
unset( $insightweb_geo_dir, $insightweb_geo_file );

// Scheduled events go on every uninstall, whatever "Delete this plugin's data" says: they are not data, and once the code is
// gone nothing would run them. wp_unschedule_hook() takes every event of a hook whatever its arguments. This list is the
// plugin's own hooks (each constant that is scheduled somewhere under includes/); tests/uninstall-cron-test.php checks it
// against the code.
$insightweb_hooks = array( 'insightweb_adsense', 'insightweb_bing_kw_more', 'insightweb_psi_repair', 'insightweb_fetch_favicons', 'insightweb_fetch_bot_icons', 'insightweb_reader_run', 'insightweb_daily', 'insightweb_rollup', 'insightweb_daily_telemetry_cron', 'insightweb_alerts', 'insightweb_trends', 'insightweb_ga4', 'insightweb_psi', 'insightweb_psi_more', 'insightweb_clarity', 'insightweb_clarity_retry', 'insightweb_bing', 'insightweb_bing_kw', 'insightweb_bing_crawl', 'insightweb_gsc_types', 'insightweb_inspect', 'insightweb_inspect_more', 'insightweb_crawl', 'insightweb_geo_refresh', 'insightweb_rising_spikes', 'insightweb_srv_ai', 'insightweb_srv_speed', 'insightweb_dash_build', 'insightweb_report_cron', 'insightweb_path_merge', 'insightweb_drivers_weekly', 'insightweb_meta_daily', 'insightweb_pinterest_daily', 'insightweb_openai_daily' );
foreach ( $insightweb_hooks as $insightweb_hook ) {
	wp_unschedule_hook( $insightweb_hook );
}
unset( $insightweb_hooks, $insightweb_hook );

// The 404 and search log holds visitor words: it goes on every uninstall, whatever the delete-data switch says.
foreach ( array( 'insightweb_404_log', 'insightweb_internal_searches', 'insightweb_404_log_on', 'insightweb_404_last_write' ) as $insightweb_log_opt ) {
	delete_option( $insightweb_log_opt );
}
delete_transient( 'insightweb_404_pending' );
unset( $insightweb_log_opt );

if ( ! get_option( 'insightweb_delete_data', 0 ) ) {
	return; // The default: keep everything else.
}

$insightweb_tables = array_map( fn( $t ) => $wpdb->prefix . 'insightweb_' . $t, array( 'kw_pages', 'obs', 'rising', 'links', 'scores', 'rec_issues', 'rec_attempts', 'rec_observations', 'rec_history', 'rec_links', 'psi_backup' ) );

// The service keys go out of the database before the backup reads the insightweb_… options, so no key value reaches
// the file. They are put back as they were if the backup fails (nothing is deleted then), also when the backup dies
// on a fatal error or a time limit (the shutdown function below, cleared once the backup is written).
$GLOBALS['insightweb_keys_restore'] = array();
foreach ( array( 'insightweb_keys', 'insightweb_google_sa' ) as $insightweb_secret ) { // the service keys and the Google service account key
	$insightweb_had = get_option( $insightweb_secret, null );
	if ( null !== $insightweb_had ) {
		$GLOBALS['insightweb_keys_restore'][ $insightweb_secret ] = $insightweb_had;
	}
	delete_option( $insightweb_secret );
}
unset( $insightweb_secret, $insightweb_had );
register_shutdown_function(
	function () {
		foreach ( (array) ( $GLOBALS['insightweb_keys_restore'] ?? array() ) as $name => $value ) {
			if ( false === get_option( $name ) ) {
				add_option( $name, $value, '', false );
			}
		}
	}
);
delete_option( 'insightweb_readers' );
delete_option( 'insightweb_trends_state' ); // Trends retry state (A11).
delete_option( 'insightweb_bing_kw_pass' ); // Bing keyword pass (A18).
delete_option( 'insightweb_bing_kw_next' ); // Bing keyword next start (A18).

require_once __DIR__ . '/includes/core/uninstall-backup.php';
if ( ! insightweb_uninstall_backup( 'insightweb', __DIR__ . '/insightweb.php', array( 'rankweb_seo_settings' ), array( 'insightweb_' ), $insightweb_tables ) ) {
	return; // No backup, no delete (the reason is in the error log); the shutdown function puts the keys back.
}
unset( $GLOBALS['insightweb_keys_restore'] ); // Backup written: the keys stay deleted.

foreach ( $insightweb_tables as $insightweb_table ) {
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $insightweb_table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.DirectDatabaseQuery.SchemaChange -- fixed table names.
}


// Options and transients by name: insightweb_… are InsightWeb's only.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- no API deletes options by prefix.
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( 'insightweb_' ) . '%',
		$wpdb->esc_like( '_transient_insightweb_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_insightweb_' ) . '%'
	)
);
wp_cache_flush(); // The deleted options may still be in the object cache.
