<?php
/**
 * Carry-over of the earlier stored names.
 *
 * Before the names were made neutral, InsightWeb kept its tables and options under the prefix aw_si_ (and aw_kw_db,
 * and AW_ keys inside the settings arrays). A site that already holds data under those names would otherwise load an
 * empty plugin. This copies it to the current insightweb_ names. It never deletes or changes an old table or option,
 * never overwrites a value the new name already holds, and does nothing once it has finished, so it is safe to run
 * again. Nothing is sent anywhere.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Bumped when the list below grows, so a site migrated by an earlier list is looked at again. */
const INSIGHTWEB_MIGRATED_VERSION = 3; // 2: the per-day server options and the old scheduled events. 3: the numbers, keys and worker address of the earlier places (1 Dec 2026).
const INSIGHTWEB_MIGRATED_OPTION  = 'insightweb_migrated';

/**
 * The tables: old name (after the site prefix) => current name.
 *
 * @return array<string,string>
 */
function insightweb_migrate_tables(): array {
	$out = array();
	foreach ( array( 'keywords', 'kw_map', 'kw_pages', 'obs', 'rising', 'links', 'scores', 'visits' ) as $t ) {
		$out[ 'aw_si_' . $t ] = 'insightweb_' . $t;
	}
	/** Filter: the table map (old name after the prefix => current name). */
	return (array) apply_filters( 'insightweb_migrate_tables', $out );
}

/**
 * The options: old name => current name. Left out on purpose: the schema markers (aw_si_db, aw_kw_db, aw_si_installed,
 * aw_si_vis_db; the new tables set their own), the "data deleted" flag (aw_si_off), caches and transients.
 *
 * @return array<string,string>
 */
function insightweb_migrate_options(): array {
	$out = array();
	foreach ( array(
		'runs', 'seeded', 'backfill', 'psi_queue', 'clarity_calls', 'crawl_inside', 'crawl_outside', 'crawl_mailed',
		'clarity_retried', 'bing_cursor', 'checklist', 'live_token', 'live_seed_run', 'gdelt_on', 'rising_since',
		'ref_icons', 'inspect_queue', 'inspect_more', 'psi_more', 'link_dr', 'links_gsc_pages', 'links_imports',
		'gsc_coverage', 'geo_updated', 'srv_checks', 'srv_speed', 'srv_ai', 'tool_seeds', 'links_seeded',
	) as $o ) {
		$out[ 'aw_si_' . $o ] = 'insightweb_' . $o;
	}
	/** Filter: the option map (old name => current name). */
	return (array) apply_filters( 'insightweb_migrate_options', $out );
}

/** An option value that counts as "nothing there yet". */
function insightweb_migrate_is_empty( $v ): bool {
	return null === $v || false === $v || '' === $v || array() === $v;
}

/**
 * Copy the options, and the AW_ keys inside the numbers and the service keys.
 *
 * @return array{options:int,keys:int} How many were copied.
 */
function insightweb_migrate_copy_options(): array {
	$none   = new stdClass();
	$copied = 0;
	foreach ( insightweb_migrate_options() as $old => $new ) {
		$val = get_option( $old, $none );
		if ( $none === $val || insightweb_migrate_is_empty( $val ) ) {
			continue;
		}
		$cur = get_option( $new, $none );
		if ( $none === $cur ) {
			add_option( $new, $val, '', false );
			++$copied;
		} elseif ( insightweb_migrate_is_empty( $cur ) ) {
			update_option( $new, $val, false );
			++$copied;
		}
	}
	// Inside two arrays the keys were stored as AW_NAME and are now INSIGHTWEB_NAME. Add the new key beside the old one.
	$keys = 0;
	foreach ( array( 'insightweb_numbers', 'insightweb_keys' ) as $name ) {
		$arr = get_option( $name, array() );
		if ( ! is_array( $arr ) ) {
			continue;
		}
		$add = array();
		foreach ( $arr as $k => $v ) {
			if ( is_string( $k ) && 0 === strpos( $k, 'AW_' ) ) {
				$to = 'INSIGHTWEB_' . substr( $k, 3 );
				if ( ! array_key_exists( $to, $arr ) ) {
					$add[ $to ] = $v;
				}
			}
		}
		if ( $add ) {
			update_option( $name, array_merge( $arr, $add ), 'insightweb_numbers' === $name );
			$keys += count( $add );
		}
	}
	return array(
		'options' => $copied,
		'keys'    => $keys,
	);
}

/**
 * Whether a table exists.
 *
 * @param string $table Full table name.
 */
function insightweb_migrate_table_exists( string $table ): bool {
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
function insightweb_migrate_copy_rows( string $from, string $to ) {
	global $wpdb;
	if ( ! insightweb_migrate_table_exists( $from ) ) {
		return 0;
	}
	if ( ! insightweb_migrate_table_exists( $to ) ) {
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
 * Copy the per-day server counts (aw_si_srv_YYYYMMDD => insightweb_srv_YYYYMMDD): crawler requests, status codes and
 * PHP errors by day. A day the new name already holds keeps its own values and gains only what it lacks.
 *
 * @return int Days copied or completed.
 */
function insightweb_migrate_copy_srv_days(): int {
	global $wpdb;
	$names = (array) $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'aw_si_srv_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a one-off list of the old day options.
	$n     = 0;
	foreach ( $names as $old ) {
		$ymd = substr( (string) $old, strlen( 'aw_si_srv_' ) );
		if ( ! preg_match( '/^\d{8}$/', $ymd ) ) {
			continue; // checks, speed, ai: copied by name in the option list
		}
		$val = get_option( (string) $old );
		if ( ! is_array( $val ) || ! $val ) {
			continue;
		}
		$new = 'insightweb_srv_' . $ymd;
		$cur = get_option( $new, null );
		if ( null === $cur ) {
			add_option( $new, $val, '', false );
			++$n;
		} elseif ( is_array( $cur ) && array_diff_key( $val, $cur ) ) {
			update_option( $new, $cur + $val, false );
			++$n;
		}
	}
	return $n;
}

/**
 * Remove the scheduled events of the earlier names (aw_si_daily, aw_si_ga4 ...): nothing runs them any more. The shared
 * favicon event is SourceWeb's and stays.
 *
 * @return int Hooks cleared.
 */
function insightweb_migrate_clear_old_events(): int {
	$hooks = array();
	foreach ( (array) _get_cron_array() as $events ) {
		foreach ( array_keys( (array) $events ) as $hook ) {
			if ( 0 === strpos( (string) $hook, 'aw_si_' ) ) {
				$hooks[ (string) $hook ] = true;
			}
		}
	}
	foreach ( array_keys( $hooks ) as $hook ) {
		wp_unschedule_hook( $hook );
	}
	return count( $hooks );
}

/** The key names InsightWeb had under the earlier names: earlier name => current name. */
function insightweb_migrate_key_names(): array {
	$out = array();
	foreach ( array( 'CLARITY_TOKEN', 'BING_WEBMASTER_KEY', 'PSI_KEY', 'GOOGLE_ALERTS_FEED_1', 'GOOGLE_ALERTS_FEED_2' ) as $k ) {
		$out[ 'AW_' . $k ] = 'INSIGHTWEB_' . $k;
	}
	return $out;
}

/**
 * Copy what the earlier versions kept in shared places, filling only what the current place lacks:
 * - the numbers in aw_seo_settings['search-insights'] (AW_SI_* => INSIGHTWEB_SI_*), into the place the numbers live now;
 * - InsightWeb's keys in the old shared vault aw_keys, into insightweb_keys;
 * - the workers' earlier address (aw/v1) and capability (aw_worker), when none is set and the earlier plugin ran here.
 *
 * @return array{numbers:int,keys:int,worker:bool}
 */
function insightweb_migrate_copy_old_places(): array {
	$out = array(
		'numbers' => 0,
		'keys'    => 0,
		'worker'  => false,
	);
	$seo = get_option( 'aw_seo_settings', array() );
	$old = is_array( $seo ) && isset( $seo['search-insights'] ) && is_array( $seo['search-insights'] ) ? $seo['search-insights'] : array();
	if ( $old && function_exists( 'insightweb_si_settings_saved' ) ) {
		$have = insightweb_si_settings_saved();
		$add  = array();
		foreach ( $old as $k => $v ) {
			if ( is_string( $k ) && 0 === strpos( $k, 'AW_SI_' ) ) {
				$to = 'INSIGHTWEB_SI_' . substr( $k, 6 );
				if ( ! array_key_exists( $to, $have ) && is_numeric( $v ) ) {
					$add[ $to ] = (int) $v;
				}
			}
		}
		if ( $add ) {
			update_option( 'insightweb_numbers', $have + $add, true ); // InsightWeb's own option; another plugin's option is never written.
			$out['numbers'] = count( $add );
		}
	}
	$vault = get_option( 'aw_keys', array() );
	if ( is_array( $vault ) && $vault ) {
		$keys = get_option( 'insightweb_keys', array() );
		$keys = is_array( $keys ) ? $keys : array();
		$add  = array();
		foreach ( insightweb_migrate_key_names() as $from => $to ) {
			if ( isset( $vault[ $from ] ) && is_string( $vault[ $from ] ) && '' !== $vault[ $from ] && '' === (string) ( $keys[ $to ] ?? '' ) ) {
				$add[ $to ] = $vault[ $from ];
			}
		}
		if ( $add ) {
			update_option( 'insightweb_keys', array_merge( $keys, $add ), false );
			$out['keys'] = count( $add );
		}
	}
	$ran_here = false !== get_option( 'aw_si_runs', false ) || insightweb_migrate_table_exists( $GLOBALS['wpdb']->prefix . 'aw_si_keywords' );
	if ( $ran_here && false === get_option( 'insightweb_worker_compat', false ) ) {
		add_option(
			'insightweb_worker_compat',
			array(
				'namespace' => 'aw/v1',
				'cap'       => 'aw_worker',
			),
			'',
			false
		);
		$out['worker'] = true;
	}
	return $out;
}

/**
 * A key set in wp-config.php under its earlier name (AW_CLARITY_TOKEN ...) still counts: the constant is read in place,
 * never copied into the database.
 *
 * @param string[] $names Constant names to try, in order.
 * @param string   $name  The current name.
 * @return string[]
 */
function insightweb_migrate_key_constant_names( array $names, string $name ): array {
	$old = array_search( $name, insightweb_migrate_key_names(), true );
	if ( false !== $old ) {
		$names[] = (string) $old;
	}
	return $names;
}
add_filter( 'insightweb_key_constant_names', 'insightweb_migrate_key_constant_names', 10, 2 );

/**
 * Run the carry-over. Returns what it did (also useful to a test); sets the finished marker only when nothing is waiting.
 *
 * @param bool $force Run even when the marker says it finished.
 * @return array{tables:array<string,int>,options:int,keys:int,days?:int,events?:int,old?:array,pending:string[],skipped:string}
 */
function insightweb_migrate_run( bool $force = false ): array {
	global $wpdb;
	$report = array(
		'tables'  => array(),
		'options' => 0,
		'keys'    => 0,
		'pending' => array(),
		'skipped' => '',
	);
	if ( ! $force && (int) get_option( INSIGHTWEB_MIGRATED_OPTION, 0 ) >= INSIGHTWEB_MIGRATED_VERSION ) {
		$report['skipped'] = 'done';
		return $report;
	}
	if ( get_option( 'insightweb_off' ) ) {
		$report['skipped'] = 'data deleted by the owner'; // The owner deleted the data: nothing is brought back.
		return $report;
	}
	// The current tables are created first, by the same installers the plugin uses.
	if ( function_exists( 'insightweb_si_install' ) ) {
		insightweb_si_install();
	}
	if ( function_exists( 'insightweb_si_vis_install' ) ) {
		insightweb_si_vis_install(); // makes its table only while visitor counting is on.
	}
	foreach ( insightweb_migrate_tables() as $old => $new ) {
		if ( 'aw_si_visits' === $old && function_exists( 'insightweb_si_vis_enabled' ) && ! insightweb_si_vis_enabled() ) {
			continue; // Visitor counting is off: its old rows stay where they are and no table is made for them.
		}
		$n = insightweb_migrate_copy_rows( $wpdb->prefix . $old, $wpdb->prefix . $new );
		if ( false === $n ) {
			$report['pending'][] = $wpdb->prefix . $new;
		} elseif ( $n > 0 ) {
			$report['tables'][ $new ] = $n;
		}
	}
	$o                 = insightweb_migrate_copy_options();
	$report['options'] = $o['options'];
	$report['keys']    = $o['keys'];
	$report['days']    = insightweb_migrate_copy_srv_days();
	$report['events']  = insightweb_migrate_clear_old_events();
	$report['old']     = insightweb_migrate_copy_old_places();
	if ( ! $report['pending'] ) {
		update_option( INSIGHTWEB_MIGRATED_OPTION, INSIGHTWEB_MIGRATED_VERSION, false );
	}
	return $report;
}

// On the first admin request after an upgrade or activation, before the installer (priority 1) runs.
add_action(
	'admin_init',
	function () {
		if ( (int) get_option( INSIGHTWEB_MIGRATED_OPTION, 0 ) < INSIGHTWEB_MIGRATED_VERSION ) {
			insightweb_migrate_run();
		}
	},
	0
);

/**
 * Copy the earlier recommendation log (option insightweb_rec_log, Recommendations of 1 Dec 2026) into the recommendation
 * records: one issue per entry, with its history (the marked-done round, the check, rejection, the state changes). An
 * entry the records already hold is skipped, so a second run copies nothing. The option is left as it is. Sets the
 * marker (INSIGHTWEB_REC_STORE_OPTION) only when all five tables exist; the records are then read in its place.
 *
 * Recovery (schema 7, 7 Dec 2026): schema 6 never created the history table on MySQL (a column was named explain), yet
 * the copy ran and its issues have no history. An issue that is held, has no history row, and whose entry has a history
 * gets that history copied once. INSIGHTWEB_REC_FILL_OPTION is set after that pass, and the pass adds nothing to an issue
 * that already has history, so running this again never duplicates a row. Nothing is deleted.
 *
 * @return array{copied:int,filled:int,skipped:string} What it did.
 */
function insightweb_migrate_rec_log(): array {
	$report = array(
		'copied'  => 0,
		'filled'  => 0,
		'skipped' => '',
	);
	$copied_before = (bool) get_option( INSIGHTWEB_REC_STORE_OPTION );
	if ( $copied_before && get_option( INSIGHTWEB_REC_FILL_OPTION ) ) {
		$report['skipped'] = 'done';
		return $report;
	}
	if ( get_option( 'insightweb_off' ) ) {
		$report['skipped'] = 'data deleted by the owner'; // The owner deleted the data: nothing is brought back.
		return $report;
	}
	if ( function_exists( 'insightweb_si_install' ) ) {
		insightweb_si_install(); // the recommendation tables are part of it (dbDelta, once per version).
	}
	if ( ! function_exists( 'insightweb_si_ready' ) || ! insightweb_si_ready() || ! insightweb_rec_tables_ready() ) {
		$report['skipped'] = 'tables not there yet';
		return $report;
	}
	$log = get_option( INSIGHTWEB_REC_LOG, array() );
	foreach ( is_array( $log ) ? $log : array() as $id => $entry ) {
		if ( ! is_array( $entry ) || ! is_string( $id ) || 1 !== preg_match( '/^[a-f0-9]{12}$/', $id ) ) {
			continue;
		}
		$m = insightweb_rec_from_legacy( $id, $entry );
		if ( ! insightweb_rec_issue_exists( $id ) ) {
			insightweb_rec_write_migrated( $m );
			++$report['copied'];
			continue;
		}
		if ( insightweb_rec_needs_history_fill( (array) $m['history'], insightweb_rec_history_count( $id ) ) ) {
			insightweb_rec_write_migrated_history( $id, (array) $m['history'] );
			++$report['filled'];
		}
	}
	if ( ! $copied_before ) {
		update_option(
			INSIGHTWEB_REC_STORE_OPTION,
			array(
				'at'     => time(),
				'copied' => $report['copied'],
				'source' => INSIGHTWEB_REC_LOG,
			),
			false
		);
	}
	update_option(
		INSIGHTWEB_REC_FILL_OPTION,
		array(
			'at'     => time(),
			'filled' => $report['filled'],
		),
		false
	);
	return $report;
}

// Before the records are used on the first admin request after the upgrade (the installer runs at priority 1), and on the daily job.
add_action(
	'admin_init',
	function () {
		if ( ! get_option( INSIGHTWEB_REC_STORE_OPTION ) || ! get_option( INSIGHTWEB_REC_FILL_OPTION ) ) {
			insightweb_migrate_rec_log();
		}
	},
	2
);
add_action( 'insightweb_daily', 'insightweb_migrate_rec_log', 5 );
