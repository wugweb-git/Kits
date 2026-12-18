<?php
/**
 * Uninstall SourceWeb. By default it deletes nothing: sources, keywords, rules, review queues, logs, AI model settings
 * and the source icons in the media library stay, so reinstalling finds everything as it was.
 *
 * Always, whatever that switch says: every scheduled event SourceWeb books (listed under "Scheduled events" below) is taken
 * off, because once the code is gone nothing would run it.
 *
 * Only when SourceWeb → Settings → Uninstall → "Delete this plugin's data when it is deleted" is ticked
 * (sourceweb_src_delete_data_on_uninstall is true) does it delete SourceWeb's own data, exactly this:
 *
 * Options:
 *   Settings: sourceweb_search_manual (the manually imported search figures), sourceweb_backfill_floor, sourceweb_allow_publish, sourceweb_enrich_sources, sourceweb_enrich_google_key, sourceweb_enrich_live_cap, sourceweb_enrich_field_rules,
 *   sourceweb_summary_rules, sourceweb_sourcing_dismissed, sourceweb_workers_groups, sourceweb_item_kinds (Sources → Types).
 *   Records, logs and markers: sourceweb_ai_free_caps, sourceweb_ai_usage, sourceweb_ai_provider_icons, sourceweb_ai_model_preference, sourceweb_enrich_db, sourceweb_enrich_hosts,
 *   sourceweb_enrich_ledger, sourceweb_ingest_heartbeat, sourceweb_ingest_watchdog_at, sourceweb_ingest_watchdog_last, sourceweb_relay_log,
 *   sourceweb_relevance_alert_notice, sourceweb_relevance_alert_pending, sourceweb_relevance_rejected, sourceweb_site_opportunities_last,
 *   sourceweb_source_icons, sourceweb_sourcing_migrating, sourceweb_sourcing_phase, sourceweb_sourcing_phase1_record … sourceweb_sourcing_phase4_record,
 *   sourceweb_sourcing_seed_hc, sourceweb_sourcing_seed_s35, sourceweb_sourcing_v1_archive, sourceweb_sourcing_log (the retired v1 log),
 *   sourceweb_worker_dispatch_log, sourceweb_workers_meta, sourceweb_workers_tick, sourceweb_workers_tick_lock, sourceweb_workers_watchdog_at,
 *   sourceweb_dashboard_log, the picture pipeline's sourceweb_cc0_log, sourceweb_ov_last and sourceweb_ov_quota (cc0-images.php),
 *   sourceweb_cron_last, sourceweb_worker_runs_*, the migration backups sourceweb_backup_1_* … sourceweb_backup_4_* and
 *   sourceweb_backup_latest_1 … sourceweb_backup_latest_4, sourceweb_src_delete_data_on_uninstall.
 * Transients (caches; they expire anyway): sourceweb_ingest_alert_mailed, sourceweb_relevance_alert_sent, sourceweb_review_count,
 *   sourceweb_sourcing_host_stats, sourceweb_summary_below, sourceweb_workers_alert_mailed, sourceweb_dashboard, sourceweb_cc0_lock, and those
 *   starting sourceweb_newsm_, sourceweb_glive_, sourceweb_sourcing_kw_stats_, sourceweb_relay_rl_, sourceweb_ov_ (Openverse pages and sourceweb_ov_pause).
 * Scheduled events (taken off on every uninstall, all of each hook, whatever its arguments): sourceweb_sourcing_site_meta,
 *   sourceweb_ai_check_all, sourceweb_ai_check_all_now, sourceweb_ai_check_new, sourceweb_ingest_watchdog, sourceweb_workers_watchdog,
 *   sourceweb_dashboard_build, sourceweb_sources_sync_dispatch, sourceweb_cc0_run.
 * Tables: {prefix}sourceweb_enrich (the enrichment proposals and their sources; the values applied to listings are post meta
 *   and stay), {prefix}sourceweb_keywords and {prefix}sourceweb_kw_map (SourceWeb's own keyword table and its category and
 *   section map), with the option sourceweb_kw_db that holds the table version.
 *
 * Never deleted, even when ticked:
 * - Posts (News items, review queue items, listings), terms, users, attachments (the source icons stay in the media
 *   library) and any post meta.
 * - The AI model rows and keys (sourceweb_ai_models, sourceweb_ai_keys): keys are removed only by hand.
 * - Data other plugins read: the sourcing lists sourceweb_sources and the publishers sourceweb_publishers (SourceWeb's since
 *   18 Nov 2026; DirectoryWeb reads them), sourceweb_relevance, and the hourly sourceweb_fetch_favicons event
 *   (taken off when SourceWeb is deactivated); sourceweb_social_on and sourceweb_social_show
 *   (SourceWeb's Settings also saves them); the sourceweb_research_citation event (its work is the site's).
 *
 * Before deleting, writes a backup to wp-content/uploads/wugweb-backups/sourceweb-sourcing-uninstall-<YYYYmmdd-His>.jsonl.gz
 * (includes/core/uninstall-backup.php): a header line, then every option below with its value as stored, then every row of
 * every table below (transients are caches and are not kept). If the backup cannot be written, nothing is deleted.
 *
 * Runs for the current site only.
 *
 * @package sourceweb
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Scheduled events go on every uninstall, whatever the switch below says: they are not data, and once the code is gone
// nothing would run them. wp_unschedule_hook() takes every event of a hook whatever its arguments. This is every hook the
// plugin books; tests/uninstall-cron-test.php checks the list against the code. Not sourceweb_fetch_favicons or
// sourceweb_research_citation (see above).
foreach ( array( 'sourceweb_sourcing_site_meta', 'sourceweb_ai_check_all', 'sourceweb_ai_check_all_now', 'sourceweb_ai_check_new', 'sourceweb_ingest_watchdog', 'sourceweb_workers_watchdog', 'sourceweb_dashboard_build', 'sourceweb_sources_sync_dispatch', 'sourceweb_cc0_run' ) as $sourceweb_src_hook ) {
	wp_unschedule_hook( $sourceweb_src_hook );
}
unset( $sourceweb_src_hook );

if ( true !== (bool) get_option( 'sourceweb_src_delete_data_on_uninstall', false ) ) {
	return; // The default: keep everything.
}

$sourceweb_src_options = array(
	'sourceweb_backfill_floor',
	'sourceweb_migrated',
	'sourceweb_skills_own',
	'sourceweb_search_manual',
	'sourceweb_allow_publish',
	'sourceweb_modes_migrated',
	'sourceweb_enrich_sources',
	'sourceweb_enrich_google_key',
	'sourceweb_enrich_live_cap',
	'sourceweb_enrich_field_rules',
	'sourceweb_summary_rules',
	'sourceweb_sourcing_dismissed',
	'sourceweb_workers_groups',
	'sourceweb_item_kinds',
	'sourceweb_ai_free_caps',
	'sourceweb_ai_usage',
	'sourceweb_ai_provider_icons',
	'sourceweb_ai_model_preference',
	'sourceweb_enrich_db',
	'sourceweb_kw_db',
	'sourceweb_enrich_hosts',
	'sourceweb_enrich_ledger',
	'sourceweb_ingest_heartbeat',
	'sourceweb_ingest_watchdog_at',
	'sourceweb_ingest_watchdog_last',
	'sourceweb_relay_log',
	'sourceweb_relevance_alert_notice',
	'sourceweb_relevance_alert_pending',
	'sourceweb_relevance_rejected',
	'sourceweb_site_opportunities_last',
	'sourceweb_source_icons',
	'sourceweb_sourcing_migrating',
	'sourceweb_sourcing_phase',
	'sourceweb_sourcing_phase1_record',
	'sourceweb_sourcing_phase2_record',
	'sourceweb_sourcing_phase3_record',
	'sourceweb_sourcing_phase4_record',
	'sourceweb_sourcing_seed_hc',
	'sourceweb_sourcing_seed_s35',
	'sourceweb_sourcing_v1_archive',
	'sourceweb_sourcing_log',
	'sourceweb_worker_dispatch_log',
	'sourceweb_workers_meta',
	'sourceweb_workers_tick',
	'sourceweb_cron_last',
	'sourceweb_workers_tick_lock',
	'sourceweb_workers_watchdog_at',
	'sourceweb_dashboard_log',
	'sourceweb_custom_places',
	'sourceweb_routes',
	'sourceweb_place_enhance',
	'sourceweb_outcomes',
	'sourceweb_cc0_log',
	'sourceweb_ov_last',
	'sourceweb_ov_quota',
	'sourceweb_backup_latest_1',
	'sourceweb_backup_latest_2',
	'sourceweb_backup_latest_3',
	'sourceweb_backup_latest_4',
);

global $wpdb;
require_once __DIR__ . '/includes/core/uninstall-backup.php';
$sourceweb_uninst_slug = 'sourceweb';
$sourceweb_uninst_file = __DIR__ . '/sourceweb.php';
if ( ! sourceweb_src_uninstall_backup( $sourceweb_uninst_slug, $sourceweb_uninst_file, array_merge( $sourceweb_src_options, array( 'sourceweb_src_delete_data_on_uninstall' ) ), array( 'sourceweb_worker_runs_', 'sourceweb_backup_1_', 'sourceweb_backup_2_', 'sourceweb_backup_3_', 'sourceweb_backup_4_' ), array( $wpdb->prefix . 'sourceweb_enrich', $wpdb->prefix . 'sourceweb_keywords', $wpdb->prefix . 'sourceweb_kw_map' ) ) ) {
	return; // No backup, no delete (the reason is in the error log).
}

foreach ( $sourceweb_src_options as $sourceweb_src_option ) {
	delete_option( $sourceweb_src_option );
}

$sourceweb_src_like = static function ( string $start ) use ( $wpdb ): void {
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $start ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- uninstall: options by prefix, once.
};

// Options with a name or a date at the end: each workflow's runs, the migration backups (sourceweb_backup_<phase>_<time>).
$sourceweb_src_like( 'sourceweb_worker_runs_' );
foreach ( array( 1, 2, 3, 4 ) as $sourceweb_src_phase ) {
	$sourceweb_src_like( 'sourceweb_backup_' . $sourceweb_src_phase . '_' );
}

foreach ( array( 'sourceweb_ingest_alert_mailed', 'sourceweb_relevance_alert_sent', 'sourceweb_review_count', 'sourceweb_sourcing_host_stats', 'sourceweb_summary_below', 'sourceweb_workers_alert_mailed', 'sourceweb_dashboard', 'sourceweb_cc0_lock' ) as $sourceweb_src_transient ) {
	delete_transient( $sourceweb_src_transient );
}
foreach ( array( 'sourceweb_newsm_', 'sourceweb_glive_', 'sourceweb_sourcing_kw_stats_', 'sourceweb_relay_rl_', 'sourceweb_ov_' ) as $sourceweb_src_prefix ) {
	$sourceweb_src_like( '_transient_' . $sourceweb_src_prefix );
	$sourceweb_src_like( '_transient_timeout_' . $sourceweb_src_prefix );
}


foreach ( array( 'sourceweb_enrich', 'sourceweb_keywords', 'sourceweb_kw_map' ) as $sourceweb_src_table ) {
	$wpdb->query( 'DROP TABLE IF EXISTS `' . esc_sql( $wpdb->prefix . $sourceweb_src_table ) . '`' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange -- uninstall: SourceWeb's own tables, names fixed.
}
unset( $sourceweb_src_table );

delete_option( 'sourceweb_src_delete_data_on_uninstall' ); // Last, so a run that stops half-way can be repeated.
