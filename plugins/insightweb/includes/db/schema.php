<?php
/**
 * Search Insights tables (plan §3). Built with dbDelta and a version option, like the enrichment table in SourceWeb.
 * Deactivating or deleting the plugin keeps the tables and options; only the owner's "Delete Search Insights data"
 * (Settings tab, nonce + typed confirmation) drops them.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const INSIGHTWEB_SI_DB_VERSION = '10'; // 2: links table (31 Oct 2026). 3: scores table (17 Nov 2026). 4: country detail, metrics cp and cq in the obs table (28 Nov 2026; no column changes, dbDelta runs again). 5: the recommendation records (issues, attempts, observations, history, links; docs/insightweb/recommendations-spec.md at the repository root). 6: the rule-set decision kept apart from the owner's (rec_issues.rule_decision) and the Opportunity Intelligence keys per observation (rec_observations.oi). 7: rec_history's explanation column had been named explain, a MySQL reserved word, so version 6 never created that table yet still recorded 6 (found on staging, 7 Dec 2026); the column is renamed and dbDelta runs again. 8: psi_backup, the copies the PageSpeed repair keeps before it changes or deletes a monthly row (11 Dec 2026; dbDelta creates it). 9: the scores table gains the Keyword Rank model's columns (kr_*, all NULL = not computed yet; 18 Dec 2026; dbDelta adds them, the old columns are untouched). 10: the scores table gains the drop-out record (Keyword Rank F1: kr_prev_cohort, kr_prev_pos, kr_prev_at; 18 Dec 2026; dbDelta adds them, the old columns are untouched).
const INSIGHTWEB_SI_DB_OPTION  = 'insightweb_db';

// insightweb_si_table() and insightweb_si_now() live with the keyword table in InsightWeb's includes/db/keyword-table.php.

/**
 * Create or update the tables when the version changes. Cheap when nothing changed (one option read).
 *
 * Two first requests must not run dbDelta at once (a "Table already exists" was seen on a fresh install, 12 Dec 2026). The
 * install takes a short lock: an autoload-off option, created with add_option, which only one request can create. A lock held
 * for under 60 seconds skips this install. An older lock is taken over. The lock is released after the install.
 */
function insightweb_si_install(): void {
	if ( get_option( INSIGHTWEB_SI_DB_OPTION ) === INSIGHTWEB_SI_DB_VERSION ) {
		return;
	}
	// A failed attempt waits before the next one (owner, 11 Dec 2026): on every request, a broken table would run dbDelta again.
	if ( get_transient( 'insightweb_si_install_throttle' ) ) {
		return;
	}
	if ( ! add_option( 'insightweb_installing', time(), '', 'no' ) ) {
		if ( time() - (int) get_option( 'insightweb_installing', 0 ) < 60 ) {
			return; // another request is installing now
		}
		delete_option( 'insightweb_installing' ); // stale: its request ended without releasing it
		if ( ! add_option( 'insightweb_installing', time(), '', 'no' ) ) {
			return; // another request took the stale lock first
		}
	}
	try {
		insightweb_si_install_tables();
	} finally {
		delete_option( 'insightweb_installing' );
	}
}

/** The install itself: dbDelta for each table, then the version when every table is there. Called under the lock. */
function insightweb_si_install_tables(): void {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$shown_errors = $wpdb->show_errors( false ); // dbDelta's own errors are not printed to the page; the last one is logged below
	$c  = $wpdb->get_charset_collate();
	$p  = insightweb_si_table( 'kw_pages' );
	$o  = insightweb_si_table( 'obs' );
	$r  = insightweb_si_table( 'rising' );
	$l  = insightweb_si_table( 'links' );
	$sc = insightweb_si_table( 'scores' );
	$ri = insightweb_si_table( 'rec_issues' );
	$ra = insightweb_si_table( 'rec_attempts' );
	$ro = insightweb_si_table( 'rec_observations' );
	$rh = insightweb_si_table( 'rec_history' );
	$rl = insightweb_si_table( 'rec_links' );
	$pb = insightweb_si_table( 'psi_backup' );
	// The keyword table itself: insightweb_kw_install() in keyword-table.php (owner's decision 3, 25 Oct 2026; InsightWeb's from 18 Nov).
	insightweb_kw_install();
	// Which page owns which keyword. path_key = md5 of the object or path, so one page holds one row per keyword and role.
	dbDelta(
		"CREATE TABLE {$p} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		kw_id bigint(20) unsigned NOT NULL,
		obj_type varchar(16) NOT NULL DEFAULT '',
		obj_id bigint(20) unsigned NOT NULL DEFAULT 0,
		path varchar(255) NOT NULL DEFAULT '',
		path_key char(32) NOT NULL,
		role varchar(16) NOT NULL DEFAULT '',
		src varchar(16) NOT NULL DEFAULT '',
		conflict tinyint(1) NOT NULL DEFAULT 0,
		updated datetime NOT NULL,
		PRIMARY KEY  (id),
		UNIQUE KEY kw_page_role (kw_id,path_key,role),
		KEY obj (obj_type,obj_id),
		KEY src (src)
		) {$c};"
	);
	// Every measurement, long format. period: day (rolled up after 90 days), month (kept), or a rolling window such as
	// 28d / 12m that is never summed (plan §3, retention). GSC rows fill clicks / impr / pos; other sources use value / txt.
	dbDelta(
		"CREATE TABLE {$o} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		kw_id bigint(20) unsigned NOT NULL DEFAULT 0,
		page varchar(255) NOT NULL DEFAULT '',
		page_key char(32) NOT NULL DEFAULT '',
		src varchar(24) NOT NULL,
		metric varchar(24) NOT NULL,
		period varchar(8) NOT NULL DEFAULT 'day',
		d date NOT NULL,
		clicks int(11) DEFAULT NULL,
		impr int(11) DEFAULT NULL,
		pos float DEFAULT NULL,
		value double DEFAULT NULL,
		txt varchar(255) NOT NULL DEFAULT '',
		fetched datetime NOT NULL,
		PRIMARY KEY  (id),
		UNIQUE KEY obs (src,metric,period,d,kw_id,page_key),
		KEY kw_d (kw_id,d),
		KEY period_d (period,d)
		) {$c};"
	);
	// Rising terms (phase 3 fills it; created now so the schema is stable).
	dbDelta(
		"CREATE TABLE {$r} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		norm varchar(191) NOT NULL,
		term varchar(255) NOT NULL DEFAULT '',
		sources varchar(255) NOT NULL DEFAULT '',
		growth float DEFAULT NULL,
		first_seen date DEFAULT NULL,
		last_seen date DEFAULT NULL,
		kw_id bigint(20) unsigned NOT NULL DEFAULT 0,
		page varchar(255) NOT NULL DEFAULT '',
		action varchar(32) NOT NULL DEFAULT '',
		status varchar(16) NOT NULL DEFAULT 'new',
		note varchar(255) NOT NULL DEFAULT '',
		PRIMARY KEY  (id),
		UNIQUE KEY norm (norm),
		KEY status (status)
		) {$c};"
	);
	// Who links to us (Links tab). link_key = md5 of linking page (or domain), linked page, anchor and source, so a
	// source seen again only moves last_seen. Spam is hidden, never deleted.
	dbDelta(
		"CREATE TABLE {$l} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		link_key char(32) NOT NULL,
		domain varchar(191) NOT NULL DEFAULT '',
		from_url varchar(500) NOT NULL DEFAULT '',
		linked_url varchar(255) NOT NULL DEFAULT '',
		anchor varchar(255) NOT NULL DEFAULT '',
		links int(11) NOT NULL DEFAULT 1,
		first_seen date DEFAULT NULL,
		last_seen date DEFAULT NULL,
		source varchar(100) NOT NULL DEFAULT '',
		type varchar(16) NOT NULL DEFAULT '',
		hidden tinyint(1) NOT NULL DEFAULT 0,
		note varchar(255) NOT NULL DEFAULT '',
		PRIMARY KEY  (id),
		UNIQUE KEY link_key (link_key),
		KEY domain (domain),
		KEY type_hidden (type,hidden),
		KEY last_seen (last_seen)
		) {$c};"
	);
	// InsightWeb's own keyword score store (plan §7b): the daily recompute writes a score (0-100) and its parts, the
	// recommended-use keys, the focus-keyphrase health and the canonical owner, keyed by keyword id. The Keywords tab
	// joins it for sorting and filtering. Kept in InsightWeb's own table so the shared keyword table is unchanged.
	dbDelta(
		"CREATE TABLE {$sc} (
		kw_id bigint(20) unsigned NOT NULL,
		score tinyint(3) unsigned NOT NULL DEFAULT 0,
		s_demand tinyint(3) unsigned NOT NULL DEFAULT 0,
		s_opportunity tinyint(3) unsigned NOT NULL DEFAULT 0,
		s_engagement tinyint(3) unsigned NOT NULL DEFAULT 0,
		s_momentum tinyint(3) unsigned NOT NULL DEFAULT 0,
		recommended varchar(191) NOT NULL DEFAULT '',
		focus_health varchar(24) NOT NULL DEFAULT '',
		owner_path varchar(255) NOT NULL DEFAULT '',
		owner_type varchar(32) NOT NULL DEFAULT '',
		owner_flag varchar(32) NOT NULL DEFAULT '',
		updated datetime NOT NULL,
		kr_cohort varchar(8) NULL,
		kr_status varchar(16) NULL,
		kr_coverage decimal(5,2) NULL,
		kr_state_d varchar(8) NULL,
		kr_state_o varchar(8) NULL,
		kr_state_m varchar(8) NULL,
		kr_state_e varchar(8) NULL,
		kr_num int(10) unsigned NULL,
		kr_den int(10) unsigned NULL,
		kr_input_from date NULL,
		kr_input_to date NULL,
		kr_volume_src varchar(24) NULL,
		kr_reject varchar(191) NULL,
		kr_at datetime NULL,
		kr_prev_cohort varchar(8) NULL,
		kr_prev_pos decimal(5,1) NULL,
		kr_prev_at datetime NULL,
		PRIMARY KEY  (kw_id),
		KEY score (score),
		KEY focus_health (focus_health),
		KEY owner_flag (owner_flag)
		) {$c};"
	);
	// Recommendations (docs/insightweb/recommendations-spec.md at the repository root). Issues: identity and current state, one row per issue id. Attempts:
	// one row per evaluation of a run. Observations: one row per issue per attempt, never overwritten. History: append
	// only (state changes, decisions, rounds, checks, membership, flags). Links: depends and bundle.
	dbDelta(
		"CREATE TABLE {$ri} (
		id char(12) NOT NULL,
		type varchar(16) NOT NULL DEFAULT '',
		cohort varchar(16) NOT NULL DEFAULT '',
		target varchar(191) NOT NULL DEFAULT '',
		title varchar(255) NOT NULL DEFAULT '',
		detail text NULL,
		place varchar(16) NOT NULL DEFAULT '',
		state varchar(24) NOT NULL DEFAULT 'open',
		decision varchar(16) NOT NULL DEFAULT 'none',
		rule_decision varchar(16) NOT NULL DEFAULT '',
		hold_reason varchar(255) NOT NULL DEFAULT '',
		review_date varchar(10) NOT NULL DEFAULT '',
		reason varchar(32) NOT NULL DEFAULT '',
		group_key varchar(191) NOT NULL DEFAULT '',
		members text NULL,
		rule_id varchar(32) NOT NULL DEFAULT '',
		rule_version smallint(5) unsigned NOT NULL DEFAULT 0,
		impact double NULL,
		impact_kind varchar(16) NOT NULL DEFAULT '',
		confidence float NULL,
		ease float NULL,
		priority double NULL,
		figures longtext NULL,
		decided longtext NULL,
		payload longtext NULL,
		not_evaluated tinyint(1) unsigned NOT NULL DEFAULT 0,
		last_run varchar(64) NOT NULL DEFAULT '',
		last_ran datetime NULL,
		state_at datetime NULL,
		checked_at datetime NULL,
		created datetime NULL,
		updated datetime NULL,
		PRIMARY KEY  (id),
		KEY place_state (place,state),
		KEY state (state),
		KEY type_target (type,target(100)),
		KEY group_key (group_key(100))
		) {$c};"
	);
	dbDelta(
		"CREATE TABLE {$ra} (
		attempt_id varchar(64) NOT NULL,
		run_id varchar(64) NOT NULL,
		rule_version smallint(5) unsigned NOT NULL DEFAULT 0,
		status varchar(12) NOT NULL DEFAULT 'failed',
		accepted tinyint(1) unsigned NOT NULL DEFAULT 0,
		ran_at datetime NULL,
		items int(10) unsigned NOT NULL DEFAULT 0,
		PRIMARY KEY  (attempt_id),
		KEY run_accepted (run_id,accepted),
		KEY ran_at (ran_at)
		) {$c};"
	);
	dbDelta(
		"CREATE TABLE {$ro} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		attempt_id varchar(64) NOT NULL,
		issue_id char(12) NOT NULL,
		run_id varchar(64) NOT NULL DEFAULT '',
		place varchar(16) NOT NULL DEFAULT '',
		impact double NULL,
		impact_kind varchar(16) NOT NULL DEFAULT '',
		confidence float NULL,
		priority double NULL,
		rule_version smallint(5) unsigned NOT NULL DEFAULT 0,
		ran_at datetime NULL,
		item longtext NULL,
		oi longtext NULL,
		PRIMARY KEY  (id),
		UNIQUE KEY attempt_issue (attempt_id,issue_id),
		KEY issue_run (issue_id,run_id)
		) {$c};"
	);
	dbDelta(
		"CREATE TABLE {$rh} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		issue_id char(12) NOT NULL,
		kind varchar(16) NOT NULL,
		at datetime NOT NULL,
		from_value varchar(32) NOT NULL DEFAULT '',
		to_value varchar(32) NOT NULL DEFAULT '',
		round_no smallint(5) unsigned NOT NULL DEFAULT 0,
		round_ref bigint(20) unsigned NOT NULL DEFAULT 0,
		run_id varchar(64) NOT NULL DEFAULT '',
		result varchar(16) NOT NULL DEFAULT '',
		what_changed varchar(255) NOT NULL DEFAULT '',
		reason varchar(32) NOT NULL DEFAULT '',
		before_json longtext NULL,
		after_json longtext NULL,
		explanation longtext NULL,
		note text NULL,
		PRIMARY KEY  (id),
		KEY issue_at (issue_id,at),
		KEY issue_kind (issue_id,kind)
		) {$c};"
	);
	dbDelta(
		"CREATE TABLE {$rl} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		kind varchar(12) NOT NULL,
		issue_id char(12) NOT NULL,
		other_id varchar(32) NOT NULL,
		created datetime NULL,
		PRIMARY KEY  (id),
		UNIQUE KEY pair (kind,issue_id,other_id),
		KEY other (kind,other_id)
		) {$c};"
	);
	// dbDelta does not report a statement MySQL refused, so the version is recorded only when every table is there. Until
	// then the old version stays and the next attempt comes when the throttle expires (five minutes on an admin request, an hour otherwise); one line goes to the PHP log per window.
	// The copies the PageSpeed repair keeps before it changes or deletes a monthly row (includes/db/psi-repair.php). Pruned after 90 days.
	dbDelta(
		"CREATE TABLE {$pb} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		run_id varchar(40) NOT NULL DEFAULT '',
		backed_at datetime NOT NULL,
		change_kind varchar(12) NOT NULL DEFAULT '',
		obs_id bigint(20) unsigned NOT NULL,
		kw_id bigint(20) unsigned NOT NULL DEFAULT 0,
		page varchar(255) NOT NULL DEFAULT '',
		page_key char(32) NOT NULL DEFAULT '',
		src varchar(24) NOT NULL,
		metric varchar(24) NOT NULL,
		period varchar(8) NOT NULL DEFAULT 'day',
		d date NOT NULL,
		clicks int(11) DEFAULT NULL,
		impr int(11) DEFAULT NULL,
		pos float DEFAULT NULL,
		value double DEFAULT NULL,
		txt varchar(255) NOT NULL DEFAULT '',
		fetched datetime NOT NULL,
		PRIMARY KEY  (id),
		KEY run_id (run_id),
		KEY backed_at (backed_at)
		) {$c};"
	);
	$wpdb->show_errors( $shown_errors );
	$missing = insightweb_si_missing_tables( insightweb_si_table_names(), true );
	if ( $missing ) {
		// Logged once per window: this is the first failure since the throttle last expired.
		set_transient( 'insightweb_si_install_throttle', 1, is_admin() ? 5 * MINUTE_IN_SECONDS : HOUR_IN_SECONDS );
		error_log( 'InsightWeb: tables not created: ' . implode( ', ', $missing ) . '. Schema left at version ' . (string) get_option( INSIGHTWEB_SI_DB_OPTION, 'none' ) . ', tried again when the throttle expires. MySQL said: ' . (string) $wpdb->last_error ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- one line an hour while the tables are missing.
		return;
	}
	delete_transient( 'insightweb_si_install_throttle' );
	update_option( INSIGHTWEB_SI_DB_OPTION, INSIGHTWEB_SI_DB_VERSION, true ); // Autoloaded: checked on every admin request.
	add_option( 'insightweb_installed', time(), '', false );
	/**
	 * Fires after Search Insights' tables are installed or checked. A site's own code can add starter rows here (for
	 * example a links list it already knows); the plugin ships none.
	 */
	do_action( 'insightweb_si_links_seed' );
}
add_action( 'admin_init', 'insightweb_si_install', 1 ); // Also called by the cron and WP-CLI; there are no REST routes yet.
// Activation builds the tables straight away. Every other load checks them in the bootstrap (includes/core/bootstrap.php),
// so cron, WP-CLI, REST and front-end writes never meet a missing table (owner, 11 Dec 2026).
if ( function_exists( 'register_activation_hook' ) ) { // the plain tests load this file without WordPress
	register_activation_hook( dirname( __DIR__, 2 ) . '/insightweb.php', 'insightweb_si_install' );
}

/** The short names of the tables insightweb_si_install() creates (the keyword tables are keyword-table.php's). */
function insightweb_si_table_names(): array {
	return array( 'kw_pages', 'obs', 'rising', 'links', 'scores', 'rec_issues', 'rec_attempts', 'rec_observations', 'rec_history', 'rec_links', 'psi_backup' );
}

/**
 * Which of these tables the database does not have. One SHOW TABLES per request, kept for the request; $fresh reads again
 * (the installer, after dbDelta).
 *
 * @param string[] $names Short names (insightweb_si_table()).
 * @param bool     $fresh Read the list again.
 * @return string[] The short names missing.
 */
function insightweb_si_missing_tables( array $names, bool $fresh = false ): array {
	static $have = null;
	global $wpdb;
	if ( $fresh || null === $have ) {
		$have = (array) $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( insightweb_si_table( '' ) ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
	$want = array();
	foreach ( $names as $n ) {
		$want[ $n ] = insightweb_si_table( $n );
	}
	return insightweb_si_missing_from( $want, $have );
}

/**
 * Pure part of insightweb_si_missing_tables(): the short names whose full name is not in the list (case ignored, as
 * MySQL on macOS and Windows stores names in lower case).
 *
 * @param array<string,string> $want Short name => full name.
 * @param string[]             $have Full names that exist.
 * @return string[]
 */
function insightweb_si_missing_from( array $want, array $have ): array {
	$have = array_map( 'strtolower', array_map( 'strval', $have ) );
	return array_keys( array_filter( $want, fn( $full ) => ! in_array( strtolower( (string) $full ), $have, true ) ) );
}

/** Whether the tables exist (the install may not have run yet, e.g. on a fresh install before any admin visit). From version 7 the version is recorded only once every table exists. */
function insightweb_si_ready(): bool {
	return get_option( INSIGHTWEB_SI_DB_OPTION ) === INSIGHTWEB_SI_DB_VERSION;
}

/**
 * Drop Search Insights' tables and options, and switch Search Insights off so the daily run does not rebuild them. The
 * keyword table is not dropped (it is the earlier Core plugin's): records the owner gave a Sourcing, Press or Tracked role
 * stay (sourcing phase 2, plan §10), the rest are deleted.
 * Only from the owner's typed confirmation (admin.php) or `wp insightweb delete-data --yes`. "Run the daily update" (or
 * `wp insightweb run`) switches it on again.
 */
function insightweb_si_drop_all(): void {
	global $wpdb;
	foreach ( array_reverse( insightweb_si_table_names() ) as $t ) {
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', insightweb_si_table( $t ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.DirectDatabaseQuery.SchemaChange -- fixed table names.
	}
	if ( function_exists( 'insightweb_si_vis_off' ) ) {
		insightweb_si_vis_off(); // visitor counting: its table, lookup files and schedule go, and it stays off.
	}
	// The keyword table is the earlier Core plugin's and holds the owner's Sourcing, Press and Tracked roles (sourcing phase 2):
	// records with one of those (or a dismissed suggestion, or a migrated spelling) stay, with Search Insights' own roles and figures cleared; the others are deleted.
	$k = insightweb_si_table( 'keywords' );
	$m = insightweb_si_table( 'kw_map' );
	if ( insightweb_kw_ready() ) { // A dismissed suggestion or a migrated spelling is the owner's too.
		$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE roles & %d = 0 AND dismissed = 0 AND (src_note IS NULL OR src_note = '')", $k, INSIGHTWEB_KW_OWNER_ROLES ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	} else {
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE roles & %d = 0', $k, INSIGHTWEB_KW_OWNER_ROLES ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
	$set = insightweb_si_reset_sql( INSIGHTWEB_KW_OWNER_ROLES ); // Every Search Insights column back to a new record's (Codex, PR #75).
	$wpdb->query( $wpdb->prepare( "UPDATE %i SET {$set}", $k ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- $set is the fixed column list of insightweb_si_reset_sql() (constants and integers, no %); the table is %i.
	if ( insightweb_kw_ready() ) {
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE kw_id NOT IN (SELECT id FROM %i)', $m, $k ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
	foreach ( array( INSIGHTWEB_SI_DB_OPTION, INSIGHTWEB_REC_STORE_OPTION, INSIGHTWEB_REC_FILL_OPTION, 'insightweb_runs','insightweb_seeded', 'insightweb_backfill', 'insightweb_installed', 'insightweb_psi_queue', 'insightweb_clarity_calls', 'insightweb_crawl_inside', 'insightweb_crawl_outside', 'insightweb_crawl_mailed', 'insightweb_clarity_retried', 'insightweb_clarity_window', 'insightweb_clarity_slot', 'insightweb_bing_cursor', 'insightweb_bing_crawl_issues', 'insightweb_bing_crawl_history', 'insightweb_bing_ai_perf', 'insightweb_psi_opps', 'insightweb_ga4_ecom', 'insightweb_psi_history', 'insightweb_adsense_breakdown', 'insightweb_ahrefs_backlinks', 'insightweb_ahrefs_backlinks_diff', 'insightweb_semrush_expanded', 'insightweb_pinterest_breakdown', 'insightweb_openai_conv_log', 'insightweb_ads_entities', 'insightweb_seranking_keywords', 'insightweb_hotjar_aggregate', 'insightweb_amplitude_export', 'insightweb_ai_obs', 'insightweb_gsc_branded', 'insightweb_gsc_dims', 'insightweb_ai_spend', 'insightweb_meta_organic', 'insightweb_conn_method_prefs', 'insightweb_connection_status', 'insightweb_index_recheck_queue', 'insightweb_checklist', 'insightweb_live_token', 'insightweb_live_seed_run', 'insightweb_gdelt_on', 'insightweb_rising_since', 'insightweb_rising_market', 'insightweb_ref_icons', 'insightweb_ref_icons_on', 'insightweb_inspect_queue', 'insightweb_link_dr', 'insightweb_links_gsc_pages', 'insightweb_links_imports', 'insightweb_report_on', 'insightweb_report_freq', 'insightweb_report_brand', 'insightweb_report_sent' ) as $opt ) {
		delete_option( $opt );
	}
	foreach ( array( 'insightweb_redirects', 'insightweb_redirects_rx', 'insightweb_rm_scores', 'insightweb_rw_scores' ) as $tr ) {
		delete_transient( $tr );
	}
	// Per-key caches (Bing keyword volumes, live-check and import results): every transient named insightweb_….
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( '_transient_insightweb_' ) . '%', $wpdb->esc_like( '_transient_timeout_insightweb_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- no API deletes transients by prefix.
	if ( function_exists( 'insightweb_cache_flush' ) ) {
		insightweb_cache_flush(); // the box parts kept in options (cache.php).
	}
	update_option( 'insightweb_off', time(), false );
	do_action( 'insightweb_si_dropped' ); // a site layer that seeded its own rows clears its markers here.
	foreach ( insightweb_si_cron_hooks() as $hook ) {
		wp_clear_scheduled_hook( $hook );
	}
}
