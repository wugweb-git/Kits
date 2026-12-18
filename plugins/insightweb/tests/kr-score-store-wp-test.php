<?php
/**
 * Keyword Rank score store (G5), on a throwaway WordPress with InsightWeb active: a site at schema 8 (the scores table as
 * it was) upgrades to 9 and keeps every row and value; the new columns are NULL (not computed yet); the upgrade can run
 * again; the writer stores the model columns when given and NULL when not; uninstall's drop removes the table.
 * Run on a throwaway install only: it drops and recreates the scores table.
 *
 *   wp eval-file plugins/insightweb/tests/kr-score-store-wp-test.php
 *
 * @package insightweb
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput, WordPress.DB, PluginCheck.Security.DirectDB -- a command-line test runner.

if ( ! defined( 'ABSPATH' ) || ! function_exists( 'insightweb_si_install' ) || ! function_exists( 'insightweb_si_score_set' ) ) {
	fwrite( STDOUT, "FAIL setup: run with wp eval-file, on a throwaway install with InsightWeb active.\n" );
	exit( 1 );
}
$fail = 0;
$ok   = function ( $cond, $name ) use ( &$fail ) {
	echo ( $cond ? 'ok   ' : 'FAIL ' ) . $name . "\n";
	if ( ! $cond ) {
		++$fail;
	}
};
global $wpdb;
$t   = insightweb_si_table( 'scores' );
$new = insightweb_si_kr_store_keys();
$cols = function () use ( $wpdb, $t ) {
	$o = array();
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $t ), ARRAY_A ) as $c ) {
		$o[ $c['Field'] ] = $c;
	}
	return $o;
};

// A site at schema 8: the scores table exactly as version 8 made it, with seeded rows.
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $t ) );
$wpdb->query(
	"CREATE TABLE {$t} (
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
	PRIMARY KEY  (kw_id),
	KEY score (score),
	KEY focus_health (focus_health),
	KEY owner_flag (owner_flag)
	) " . $wpdb->get_charset_collate()
);
$seed = array(
	array( 1, 72, 30, 25, 10, 7, 'Improve the title', 'ok', '/a/', 'post', 'flag-a', '2026-12-10 08:00:00' ),
	array( 2, 0, 0, 0, 0, 0, '', '', '', '', '', '2026-12-11 09:30:00' ),
	array( 3, 100, 35, 30, 20, 15, 'Keep', 'strong', '/c/', 'page', '', '2026-12-12 10:15:00' ),
);
foreach ( $seed as $r ) {
	$wpdb->insert( $t, array_combine( array( 'kw_id', 'score', 's_demand', 's_opportunity', 's_engagement', 's_momentum', 'recommended', 'focus_health', 'owner_path', 'owner_type', 'owner_flag', 'updated' ), $r ) );
}
$snap = $wpdb->get_results( "SELECT * FROM {$t} ORDER BY kw_id", ARRAY_A );
$ok( 3 === count( $snap ) && ! isset( $cols()['kr_cohort'] ), 'a site at schema 8: three rows, no kr_ columns' );
update_option( INSIGHTWEB_SI_DB_OPTION, '8', true );
delete_transient( 'insightweb_si_install_throttle' );
delete_option( 'insightweb_installing' );

// Upgrade.
insightweb_si_install();
$ok( '10' === (string) get_option( INSIGHTWEB_SI_DB_OPTION ), 'the upgrade records version 10' );
$c = $cols();
$ok( array() === array_diff( $new, array_keys( $c ) ), 'every kr_ column was added' );
$after = $wpdb->get_results( "SELECT " . implode( ', ', array_keys( $snap[0] ) ) . " FROM {$t} ORDER BY kw_id", ARRAY_A );
$ok( $after === $snap, 'every existing row and value is kept, identical' );
$nulls = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t} WHERE " . implode( ' IS NULL AND ', $new ) . ' IS NULL' );
$ok( 3 === $nulls, 'the new columns are NULL on every existing row (not computed yet)' );
$ok( 'NO' === $c['score']['Null'] && '0' === (string) $c['score']['Default'] && 'NO' === $c['s_demand']['Null'] && '0' === (string) $c['s_momentum']['Default'], 'score and the s_ columns stay NOT NULL DEFAULT 0' );
$ok( 'YES' === $c['kr_num']['Null'] && null === $c['kr_num']['Default'] && 'YES' === $c['kr_cohort']['Null'], 'the kr_ columns are nullable with no default' );
$idx = array_unique( array_column( (array) $wpdb->get_results( $wpdb->prepare( 'SHOW INDEX FROM %i', $t ), ARRAY_A ), 'Key_name' ) );
sort( $idx );
$ok( array( 'PRIMARY', 'focus_health', 'owner_flag', 'score' ) === $idx, 'the indexes are unchanged: ' . implode( ', ', $idx ) );

// Again: idempotent.
update_option( INSIGHTWEB_SI_DB_OPTION, '8', true );
delete_option( 'insightweb_installing' );
$n1 = count( $cols() );
insightweb_si_install();
$ok( '10' === (string) get_option( INSIGHTWEB_SI_DB_OPTION ) && $n1 === count( $cols() ), 'a second upgrade run changes nothing and records 10 again' );
$ok( $wpdb->get_results( "SELECT " . implode( ', ', array_keys( $snap[0] ) ) . " FROM {$t} ORDER BY kw_id", ARRAY_A ) === $snap, 'the rows are still identical after the second run' );
$ok( '' === (string) $wpdb->last_error, 'no database error: ' . $wpdb->last_error );

// The writer.
insightweb_si_score_set( 10, array( 'score' => 40, 's_demand' => 10, 's_opportunity' => 20, 's_engagement' => 5, 's_momentum' => 5, 'recommended' => 'x', 'focus_health' => '' ) );
$r = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE kw_id = %d', $t, 10 ), ARRAY_A );
$ok( 40 === (int) $r['score'] && null === $r['kr_cohort'] && null === $r['kr_num'] && null === $r['kr_at'], 'a row written as today stores the old columns and leaves the kr_ columns NULL' );
$sig = insightweb_si_kr_signals( array( 'pos' => 7.0, 'pos_from' => 'search_console', 'impr' => 400, 'clicks' => 20, 'growth' => 1.5, 'trends' => 60, 'volume' => 600.0, 'curve' => array( 7 => 0.04 ), 'avail' => array( 'gsc' => 'connected', 'live' => 'ok', 'trends' => 'ok' ) ) );
$mod = insightweb_si_kr_model( 7.0, $sig['signals'] );
$kr  = insightweb_si_kr_store_columns( $mod, $sig, array( 'input_from' => '2026-11-20', 'input_to' => '2026-12-17', 'volume_source' => 'keyword_planner' ) );
insightweb_si_score_set( 11, array_merge( array( 'score' => 40, 's_demand' => 10, 's_opportunity' => 20, 's_engagement' => 5, 's_momentum' => 5, 'recommended' => 'x', 'focus_health' => '' ), $kr ) );
$r = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE kw_id = %d', $t, 11 ), ARRAY_A );
$ok( 40 === (int) $r['score'] && 'KR-C2' === $r['kr_cohort'] && 'scored' === $r['kr_status'] && (int) $mod['num'] === (int) $r['kr_num'] && (int) $mod['den'] === (int) $r['kr_den'], 'with the model columns given they are stored beside the old score, which keeps its value' );
$ok( 'scored' === $r['kr_state_d'] && '2026-11-20' === $r['kr_input_from'] && '2026-12-17' === $r['kr_input_to'] && 'keyword_planner' === $r['kr_volume_src'] && null === $r['kr_reject'], 'states, input dates, volume source and no rejection read back' );
$sig2 = insightweb_si_kr_signals( array( 'pos' => 7.0, 'pos_from' => 'search_console', 'impr' => 10, 'clicks' => 50, 'growth' => null, 'trends' => null, 'volume' => null, 'curve' => array( 7 => 0.04 ), 'avail' => array( 'gsc' => 'connected', 'live' => 'ok', 'trends' => 'ok' ) ) );
$kr2  = insightweb_si_kr_store_columns( insightweb_si_kr_model( 7.0, $sig2['signals'] ), $sig2, array() );
insightweb_si_score_set( 12, array_merge( array( 'score' => 1 ), $kr2 ) );
$r = $wpdb->get_row( $wpdb->prepare( 'SELECT kr_reject FROM %i WHERE kw_id = %d', $t, 12 ), ARRAY_A );
$ok( is_string( $r['kr_reject'] ) && false !== strpos( $r['kr_reject'], 'clicks' ), 'a rejected observation keeps its reason: ' . var_export( $r['kr_reject'], true ) );

// Uninstall's drop removes the table.
insightweb_si_drop_all();
$ok( ! (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t ) ), 'uninstall (insightweb_si_drop_all) removes the scores table' );

echo $fail ? "$fail failed\n" : "all ok\n";
exit( $fail ? 1 : 0 );
