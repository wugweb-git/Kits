<?php
/**
 * InsightWeb's own clean-up of one site: the visitor table, schedules and files that always go, and, when the site's
 * "Delete this plugin's data" switch is on, its tables and options (the keyword option and keyword tables are kept).
 *
 * Used by uninstall.php, for each site of a network (or the single site) when the plugin is deleted. A site deleted from
 * a network while InsightWeb is active is handled by includes/core/multisite.php (wpmu_drop_tables), not here.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Removes InsightWeb's data from the current site (on a network, each site is switched to in turn).
 */
function insightweb_uninstall_site( ?callable $backup = null, bool $user_wide = false, ?bool $switch = null ): bool { // $backup: test seam; null uses the real writer. $user_wide: also remove the user-wide settings (see below). $switch: the site's switch as decided by the caller; null reads it. False when the site was not cleaned.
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
	$insightweb_hooks = array( 'insightweb_adsense', 'insightweb_ads_daily', 'insightweb_ai_spend_daily', 'insightweb_gsc_branded_daily', 'insightweb_index_recheck_daily', 'insightweb_meta_organic_daily', 'insightweb_amplitude_read', 'insightweb_seranking', 'insightweb_meta_daily', 'insightweb_openai_daily', 'insightweb_pinterest_daily', 'insightweb_bing_kw_more', 'insightweb_psi_repair', 'insightweb_fetch_favicons', 'insightweb_fetch_bot_icons', 'insightweb_reader_run', 'insightweb_daily', 'insightweb_rollup', 'insightweb_daily_telemetry_cron', 'insightweb_alerts', 'insightweb_trends', 'insightweb_ga4', 'insightweb_psi', 'insightweb_psi_more', 'insightweb_clarity', 'insightweb_clarity_retry', 'insightweb_bing', 'insightweb_bing_kw', 'insightweb_bing_crawl', 'insightweb_gsc_types', 'insightweb_inspect', 'insightweb_inspect_more', 'insightweb_crawl', 'insightweb_geo_refresh', 'insightweb_rising_spikes', 'insightweb_srv_ai', 'insightweb_srv_speed', 'insightweb_dash_build', 'insightweb_report_cron', 'insightweb_path_merge', 'insightweb_drivers_weekly' );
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

	if ( ! ( $switch ?? (bool) get_option( 'insightweb_delete_data', 0 ) ) ) {
		return true; // The default: keep everything else.
	}

	$insightweb_tables = array_map( fn( $t ) => $wpdb->prefix . 'insightweb_' . $t, array( 'kw_pages', 'obs', 'rising', 'links', 'scores', 'rec_issues', 'rec_attempts', 'rec_observations', 'rec_history', 'rec_links', 'psi_backup' ) );

	// The service keys go out of the database before the backup reads the insightweb_… options, so no key value reaches
	// the file. They are put back as they were if the backup fails (nothing is deleted then), also when the backup dies
	// on a fatal error or a time limit (the shutdown function below, cleared once the backup is written). The keys are
	// kept in this call's own variable and the shutdown function switches back to this site first, so on a network each
	// site restores its own keys.
	$insightweb_keep = array();
	$insightweb_blog = (int) get_current_blog_id();
	foreach ( array( 'insightweb_keys', 'insightweb_google_sa', 'insightweb_alerts_feeds' ) as $insightweb_secret ) { // the service keys, the Google service account key, and the Google Alerts feed addresses (each carries a feed token)
		$insightweb_had = get_option( $insightweb_secret, null );
		if ( null !== $insightweb_had ) {
			$insightweb_keep[ $insightweb_secret ] = $insightweb_had;
		}
		delete_option( $insightweb_secret );
	}
	unset( $insightweb_secret, $insightweb_had );
	register_shutdown_function(
		function () use ( &$insightweb_keep, $insightweb_blog ) {
			if ( function_exists( 'is_multisite' ) && is_multisite() && get_current_blog_id() !== $insightweb_blog ) {
				switch_to_blog( $insightweb_blog );
			}
			foreach ( (array) $insightweb_keep as $name => $value ) {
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

	// The attachments InsightWeb fetched itself (logos, referring sites' icons): listed now, while the options still name
	// them; their ids and file names go in the backup, and they are deleted once the tables are gone.
	require_once __DIR__ . '/uninstall-attachments.php';
	$insightweb_attachments = insightweb_attachment_list();

	if ( null === $backup ) {
		require_once __DIR__ . '/uninstall-backup.php';
		$backup = 'insightweb_uninstall_backup';
	}
	if ( ! $backup( 'insightweb', dirname( __DIR__, 2 ) . '/insightweb.php', array( 'rankweb_seo_settings' ), array( 'insightweb_' ), $insightweb_tables, $insightweb_attachments ) ) {
		return false; // No backup, no delete (the reason is in the error log); the shutdown function puts the keys back.
	}
	$insightweb_keep = array(); // Backup written: the keys stay deleted.

	foreach ( $insightweb_tables as $insightweb_table ) {
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $insightweb_table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.DirectDatabaseQuery.SchemaChange -- fixed table names.
	}

	// The attachments InsightWeb made, with their files (the backup above holds their ids and file names).
	insightweb_attachments_delete( $insightweb_attachments );

	// Options and transients by name: insightweb_… are InsightWeb's only, except the keyword option, which is kept with the
	// keyword tables it versions (they are never dropped; the header of uninstall.php says so).
	$insightweb_keep_opts = array( 'insightweb_kw_db' );
	$insightweb_opt_names = (array) $wpdb->get_col(
		$wpdb->prepare(
			"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
			$wpdb->esc_like( 'insightweb_' ) . '%',
			$wpdb->esc_like( '_transient_insightweb_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_insightweb_' ) . '%'
		)
	); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- no API lists options by prefix.
	foreach ( $insightweb_opt_names as $insightweb_opt_name ) {
		if ( ! in_array( $insightweb_opt_name, $insightweb_keep_opts, true ) ) {
			delete_option( $insightweb_opt_name );
		}
	}

	// Per-user screen settings, as exact keys (no wildcard: another plugin's key can contain "insightweb"). The screen ids are the
	// ones admin/menu.php registers (the top-level page, and its one submenu entry, which has the same slug); the per-page options
	// are the eight that the tables read with get_items_per_page(). WordPress stores them with update_user_option(), so with this
	// site's table prefix (wp_insightweb_keywords_per_page on the first site, wp_3_insightweb_keywords_per_page on site 3). A network
	// site with the switch off never gets here, so its users keep their settings.
	$insightweb_screens = array( 'toplevel_page_insightweb', 'insightweb_page_insightweb' ); // the slug is INSIGHTWEB_SI_SLUG in admin/menu.php (not loaded here; tests/uninstall-usermeta-test.php checks it).
	$insightweb_per     = array( 'checklist', 'clarity', 'keywords', 'links', 'pages', 'rising', 'server', 'sourcing_keywords' );
	$insightweb_prefix  = $wpdb->get_blog_prefix();
	$insightweb_keys    = array();
	foreach ( $insightweb_per as $insightweb_opt ) {
		$insightweb_keys[] = $insightweb_prefix . 'insightweb_' . $insightweb_opt . '_per_page';
	}
	foreach ( $insightweb_screens as $insightweb_screen ) {
		$insightweb_keys[] = $insightweb_prefix . 'manage' . $insightweb_screen . 'columnshidden';
	}
	$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- no API deletes user meta by a list of keys.
		$wpdb->prepare(
			'DELETE FROM ' . $wpdb->usermeta . ' WHERE meta_key IN (' . implode( ',', array_fill( 0, count( $insightweb_keys ), '%s' ) ) . ')',
			$insightweb_keys
		)
	);
	// WordPress core saves the hidden columns of a screen UNPREFIXED, as manage<screen id>columnshidden (wp-admin/includes/ajax-actions.php),
	// so the key is the same on every site: it is user-wide like the range above and goes with it, and no other site's data is touched.
	if ( $user_wide ) {
		insightweb_uninstall_user_wide_settings();
	}
	return true; // Cleaned.
}

/**
 * Removes the user-wide settings: the dashboard range, and the hidden columns of each list screen. WordPress core saves those
 * unprefixed, so they are one value for the whole network. The network pass calls this once, at the end, when every site was
 * cleaned with its switch on; a single site calls it with its own clean-up.
 */
function insightweb_uninstall_user_wide_settings(): void {
	global $wpdb;
	$insightweb_screens = array( 'toplevel_page_insightweb', 'insightweb_page_insightweb' ); // as in insightweb_uninstall_site() above.
	delete_metadata( 'user', 0, 'insightweb_seo_dash_range', '', true );
	$insightweb_core = array_map( fn( $s ) => 'manage' . $s . 'columnshidden', $insightweb_screens );
	$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- no API deletes user meta by a list of keys.
		$wpdb->prepare(
			'DELETE FROM ' . $wpdb->usermeta . ' WHERE meta_key IN (' . implode( ',', array_fill( 0, count( $insightweb_core ), '%s' ) ) . ')',
			$insightweb_core
		)
	);
}

/**
 * True when this site has InsightWeb data back after an earlier delete cleaned it (for example after a reactivation), so
 * that the network pass has to clean it again. A site whose switch was on: any option of ours (the keyword option is kept,
 * so it does not count) or the visitor table. A site whose switch was off keeps its options by design, so only the visitor
 * table counts for it (that one goes on every uninstall).
 *
 * @param int  $site_id The site.
 * @param bool $was_on  Whether the site's switch was on when the delete cleaned it.
 * @return bool
 */
function insightweb_uninstall_site_has_leftovers( int $site_id, bool $was_on ): bool {
	global $wpdb;
	switch_to_blog( $site_id );
	try {
		$insightweb_left = array();
		if ( $was_on ) {
			$insightweb_left = (array) $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'insightweb_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- no API lists options by prefix.
			$insightweb_left = array_diff( $insightweb_left, array( 'insightweb_kw_db' ) );
		}
		$insightweb_visit = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'insightweb_visits' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a table-name lookup.
		return ! empty( $insightweb_left ) || ! empty( $insightweb_visit );
	} finally {
		restore_current_blog();
	}
}

/**
 * True when every site in the list has "Delete this plugin's data" on. Each site's option is read in that site's own context,
 * and the current site is restored after each one. uninstall.php asks this before the network pass, because the pass deletes
 * each site's options as it goes.
 *
 * @param int[] $site_ids The sites of the network.
 * @return bool
 */
function insightweb_delete_data_everywhere( array $site_ids ): bool {
	if ( ! $site_ids ) {
		return false;
	}
	foreach ( $site_ids as $insightweb_id ) {
		switch_to_blog( (int) $insightweb_id );
		try {
			$insightweb_on = 1 === (int) get_option( 'insightweb_delete_data', 0 );
		} finally {
			restore_current_blog();
		}
		if ( ! $insightweb_on ) {
			return false;
		}
	}
	return true;
}
