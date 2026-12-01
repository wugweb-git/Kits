<?php
/**
 * Carry-over of the earlier stored names.
 *
 * Before the names were made neutral, SourceWeb kept its options under the prefix aw_ (aw_sources, aw_publishers ...),
 * its worker logs under aw_worker_runs_ and its enrichment proposals in the table aw_enrich. A site that already holds
 * data under those names would otherwise run an empty plugin. This copies it to the current sourceweb_ names. It never
 * deletes or changes an old table or option, and does nothing once it has finished, so it is safe to run again.
 *
 * A current option is replaced only when it is empty, or when it is an array whose keys are all in the old one and are
 * fewer (what the plugin wrote by default on its first run, before this carry-over). Nothing is sent anywhere.
 *
 * @package sourceweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Bumped when the lists below grow, so a site migrated by an earlier list is looked at again. */
const SOURCEWEB_MIGRATED_VERSION = 1;
const SOURCEWEB_MIGRATED_OPTION  = 'sourceweb_migrated';

/**
 * The options: old name => current name. Left out on purpose: the schema marker aw_enrich_db (the new table sets its own).
 *
 * @return array<string,string>
 */
function sourceweb_migrate_options(): array {
	$out = array();
	foreach ( array(
		'ai_free_caps', 'ai_keys', 'ai_models', 'ai_provider_icons', 'ai_usage', 'backup_latest_1', 'backup_latest_2', 'backup_latest_3',
		'backup_latest_4', 'cc0_log', 'enrich_field_rules', 'enrich_hosts', 'enrich_ledger', 'enrich_live_cap', 'enrich_sources',
		'ingest_heartbeat', 'ingest_watchdog_at', 'ingest_watchdog_last', 'issuers_added', 'ov_last', 'ov_quota', 'press', 'publishers',
		'relay_log', 'relevance', 'relevance_alert_pending', 'relevance_rejected', 'site_opportunities_last', 'social_on', 'social_show',
		'source_icons', 'source_site_meta', 'sources', 'sourcing_dismissed', 'sourcing_phase', 'sourcing_phase1_record',
		'sourcing_phase2_record', 'sourcing_phase3_record', 'sourcing_phase4_record', 'sourcing_pushed_keywords', 'sourcing_seed_hc',
		'sourcing_seed_s35', 'sourcing_v1_archive', 'summary_rules', 'worker_dispatch_log', 'workers_meta', 'workers_tick',
		'workers_watchdog_at',
	) as $o ) {
		$out[ 'aw_' . $o ] = 'sourceweb_' . $o;
	}
	/** Filter: the option map (old name => current name). */
	return (array) apply_filters( 'sourceweb_migrate_options', $out );
}

/** An option value that counts as "nothing there yet". */
function sourceweb_migrate_is_empty( $v ): bool {
	return null === $v || false === $v || '' === $v || array() === $v;
}

/**
 * Whether the current value is only a smaller default of the old one: an array whose keys are all in the old array.
 *
 * @param mixed $cur Current value.
 * @param mixed $old Old value.
 */
function sourceweb_migrate_is_default_of( $cur, $old ): bool {
	return is_array( $cur ) && is_array( $old ) && count( $cur ) < count( $old ) && ! array_diff_key( $cur, $old );
}

/**
 * Copy one option, by the rule above.
 *
 * @param string $old Old name.
 * @param string $new Current name.
 * @return bool Whether it was copied.
 */
function sourceweb_migrate_copy_option( string $old, string $new ): bool {
	$none = new stdClass();
	$val  = get_option( $old, $none );
	if ( $none === $val || sourceweb_migrate_is_empty( $val ) ) {
		return false;
	}
	$cur = get_option( $new, $none );
	if ( $none === $cur ) {
		return add_option( $new, $val, '', false );
	}
	if ( sourceweb_migrate_is_empty( $cur ) || sourceweb_migrate_is_default_of( $cur, $val ) ) {
		return update_option( $new, $val, false );
	}
	return false;
}

/**
 * Copy the options and the per-worker run logs (aw_worker_runs_{file} => sourceweb_worker_runs_{file}).
 *
 * @return int How many were copied.
 */
function sourceweb_migrate_copy_options(): int {
	global $wpdb;
	$copied = 0;
	foreach ( sourceweb_migrate_options() as $old => $new ) {
		$copied += (int) sourceweb_migrate_copy_option( $old, $new );
	}
	$runs = (array) $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'aw_worker_runs_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a one-off list of the old log options.
	foreach ( $runs as $old ) {
		$copied += (int) sourceweb_migrate_copy_option( (string) $old, 'sourceweb_worker_runs_' . substr( (string) $old, 15 ) );
	}
	return $copied;
}

/**
 * Whether a table exists.
 *
 * @param string $table Full table name.
 */
function sourceweb_migrate_table_exists( string $table ): bool {
	global $wpdb;
	return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a one-off schema check.
}

/**
 * Copy one table's rows into another, on the columns both have. Only when the target has no rows.
 *
 * @param string $from Full name of the old table.
 * @param string $to   Full name of the current table.
 * @return int|false Rows copied (0 when nothing to do), false when the target is not there.
 */
function sourceweb_migrate_copy_rows( string $from, string $to ) {
	global $wpdb;
	if ( ! sourceweb_migrate_table_exists( $from ) ) {
		return 0;
	}
	if ( ! sourceweb_migrate_table_exists( $to ) ) {
		return false;
	}
	if ( (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $to ) ) > 0 ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return 0; // The new table already holds data: never mixed with the old.
	}
	$old_cols = (array) $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $from ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$new_cols = (array) $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $to ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$cols     = array_values( array_filter( array_intersect( $new_cols, $old_cols ), fn( $c ) => 1 === preg_match( '/^[A-Za-z0-9_]+$/', (string) $c ) ) );
	if ( ! $cols ) {
		return 0;
	}
	$list = '`' . implode( '`,`', $cols ) . '`';
	$wpdb->query( $wpdb->prepare( "INSERT INTO %i ({$list}) SELECT {$list} FROM %i", $to, $from ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- the column list is names that matched ^[A-Za-z0-9_]+$; both tables are %i.
	return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $to ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
}

/**
 * Run the carry-over. Returns what it did; sets the finished marker only when nothing is waiting.
 *
 * @param bool $force Run even when the marker says it finished.
 * @return array{tables:array<string,int>,options:int,pending:string[],skipped:string}
 */
function sourceweb_migrate_run( bool $force = false ): array {
	global $wpdb;
	$report = array(
		'tables'  => array(),
		'options' => 0,
		'pending' => array(),
		'skipped' => '',
	);
	if ( ! $force && (int) get_option( SOURCEWEB_MIGRATED_OPTION, 0 ) >= SOURCEWEB_MIGRATED_VERSION ) {
		$report['skipped'] = 'done';
		return $report;
	}
	if ( function_exists( 'sourceweb_enrich_install' ) ) {
		sourceweb_enrich_install(); // the current table first, by the plugin's own installer.
	}
	$n = sourceweb_migrate_copy_rows( $wpdb->prefix . 'aw_enrich', $wpdb->prefix . 'sourceweb_enrich' );
	if ( false === $n ) {
		$report['pending'][] = $wpdb->prefix . 'sourceweb_enrich';
	} elseif ( $n > 0 ) {
		$report['tables']['sourceweb_enrich'] = $n;
	}
	$report['options'] = sourceweb_migrate_copy_options();
	if ( ! $report['pending'] ) {
		update_option( SOURCEWEB_MIGRATED_OPTION, SOURCEWEB_MIGRATED_VERSION, false );
	}
	return $report;
}

// On the first admin request after an upgrade or activation, before the plugin's own admin_init work.
add_action(
	'admin_init',
	function () {
		if ( (int) get_option( SOURCEWEB_MIGRATED_OPTION, 0 ) < SOURCEWEB_MIGRATED_VERSION ) {
			sourceweb_migrate_run();
		}
	},
	0
);
