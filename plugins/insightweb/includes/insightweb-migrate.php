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
const INSIGHTWEB_MIGRATED_VERSION = 1;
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
 * Run the carry-over. Returns what it did (also useful to a test); sets the finished marker only when nothing is waiting.
 *
 * @param bool $force Run even when the marker says it finished.
 * @return array{tables:array<string,int>,options:int,keys:int,pending:string[],skipped:string}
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
