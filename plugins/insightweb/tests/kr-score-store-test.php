<?php
/**
 * Keyword Rank score store (G5), with no WordPress: the scores table definition, the pure function that maps a model result
 * and the G3 signals to the new columns, and the writer (a stand-in $wpdb). Nothing passes the new columns yet, so what the
 * writer stores today does not change.
 *
 * Usage: php plugins/insightweb/tests/kr-score-store-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', '/' );
}
foreach ( array( 'add_action' => null, '__' => null, 'apply_filters' => null ) as $fn => $_ ) {
	if ( ! function_exists( $fn ) ) {
		eval( 'function ' . $fn . '( $a = null, $b = null ) { return $b ?? $a; }' );
	}
}
if ( ! defined( 'DAY_IN_SECONDS' ) ) {
	define( 'DAY_IN_SECONDS', 86400 );
}
if ( ! function_exists( 'insightweb_si_table' ) ) {
	function insightweb_si_table( $n ) {
		return 'wp_insightweb_' . $n;
	}
}
if ( ! function_exists( 'insightweb_si_now' ) ) {
	function insightweb_si_now() {
		return '2026-12-18 10:00:00';
	}
}
$GLOBALS['wpdb'] = new class {
	public $replaced = array();
	public function replace( $table, $row ) {
		$this->replaced[] = array( $table, $row );
		return 1;
	}
};
require_once dirname( __DIR__ ) . '/includes/db/schema.php';
require_once dirname( __DIR__ ) . '/includes/functions/score.php';
require_once dirname( __DIR__ ) . '/includes/functions/score-model.php';
require_once dirname( __DIR__ ) . '/includes/functions/score-inputs.php';
require_once dirname( __DIR__ ) . '/includes/functions/score-store.php';
require_once dirname( __DIR__ ) . '/includes/functions/compute.php';

$ks_ok   = 0;
$ks_fail = 0;
function ks_check( bool $cond, string $what ): void {
	global $ks_ok, $ks_fail;
	if ( $cond ) {
		++$ks_ok;
		return;
	}
	++$ks_fail;
	echo "FAIL: {$what}\n";
}

// 1. The table definition: new columns are NULL (not computed yet); today's columns are unchanged.
$schema = (string) file_get_contents( dirname( __DIR__ ) . '/includes/db/schema.php' );
preg_match( '/CREATE TABLE \{\$sc\} \((.*?)\) \{\$c\};/s', $schema, $m );
$def  = $m[1] ?? '';
$cols = array();
foreach ( preg_split( '/\n/', $def ) as $line ) {
	if ( preg_match( '/^\s*([a-z_0-9]+) ([a-z]+(?:\([^)]*\))?(?: unsigned)?)(.*?),?\s*$/', $line, $c ) && ! in_array( $c[1], array( 'PRIMARY', 'KEY' ), true ) ) {
		$cols[ $c[1] ] = array( $c[2], trim( $c[3] ) );
	}
}
$old = array(
	'kw_id'         => array( 'bigint(20) unsigned', 'NOT NULL' ),
	'score'         => array( 'tinyint(3) unsigned', 'NOT NULL DEFAULT 0' ),
	's_demand'      => array( 'tinyint(3) unsigned', 'NOT NULL DEFAULT 0' ),
	's_opportunity' => array( 'tinyint(3) unsigned', 'NOT NULL DEFAULT 0' ),
	's_engagement'  => array( 'tinyint(3) unsigned', 'NOT NULL DEFAULT 0' ),
	's_momentum'    => array( 'tinyint(3) unsigned', 'NOT NULL DEFAULT 0' ),
	'recommended'   => array( 'varchar(191)', "NOT NULL DEFAULT ''" ),
	'focus_health'  => array( 'varchar(24)', "NOT NULL DEFAULT ''" ),
	'owner_path'    => array( 'varchar(255)', "NOT NULL DEFAULT ''" ),
	'owner_type'    => array( 'varchar(32)', "NOT NULL DEFAULT ''" ),
	'owner_flag'    => array( 'varchar(32)', "NOT NULL DEFAULT ''" ),
	'updated'       => array( 'datetime', 'NOT NULL' ),
);
foreach ( $old as $name => $want ) {
	ks_check( isset( $cols[ $name ] ) && $cols[ $name ] === $want, "scores.{$name} is unchanged: " . ( isset( $cols[ $name ] ) ? implode( ' ', $cols[ $name ] ) : 'missing' ) );
}
$new = array( 'kr_cohort', 'kr_status', 'kr_coverage', 'kr_state_d', 'kr_state_o', 'kr_state_m', 'kr_state_e', 'kr_num', 'kr_den', 'kr_input_from', 'kr_input_to', 'kr_volume_src', 'kr_reject', 'kr_at', 'kr_prev_cohort', 'kr_prev_pos', 'kr_prev_at' );
foreach ( $new as $name ) {
	ks_check( isset( $cols[ $name ] ) && 'NULL' === $cols[ $name ][1], "scores.{$name} exists and is NULL by default (not computed yet): " . ( isset( $cols[ $name ] ) ? implode( ' ', $cols[ $name ] ) : 'missing' ) );
}
ks_check( array_keys( $cols ) === array_merge( array_keys( $old ), $new ), 'the new columns follow the old ones, in the listed order, nothing else was added' );
ks_check( 1 === preg_match( '/PRIMARY KEY  \(kw_id\),\s+KEY score \(score\),\s+KEY focus_health \(focus_health\),\s+KEY owner_flag \(owner_flag\)/', $def ), 'the keys are unchanged (two spaces after PRIMARY KEY, as dbDelta needs)' );
ks_check( 1 === preg_match( "/const INSIGHTWEB_SI_DB_VERSION = '10'/", $schema ), 'the Search Insights schema version is 10' );
ks_check( in_array( 'scores', insightweb_si_table_names(), true ), 'the scores table is in the table list uninstall drops' );

// 2. The mapper.
$curve = array( 1 => 0.3, 7 => 0.04 );
$sig   = insightweb_si_kr_signals( array( 'pos' => 7.0, 'pos_from' => 'search_console', 'impr' => 400, 'clicks' => 20, 'growth' => 1.5, 'trends' => 60, 'volume' => 600.0, 'curve' => $curve, 'avail' => array( 'gsc' => 'connected', 'live' => 'ok', 'trends' => 'ok' ) ) );
$mod   = insightweb_si_kr_model( 7.0, $sig['signals'] );
$ctx   = array( 'input_from' => '2026-11-20', 'input_to' => '2026-12-17', 'volume_source' => 'keyword_planner' );
$row   = insightweb_si_kr_store_columns( $mod, $sig, $ctx );
ks_check( array_keys( $row ) === $new, 'the mapper returns exactly the new columns, in order' );
ks_check( 'KR-C2' === $row['kr_cohort'] && 'scored' === $row['kr_status'], 'cohort and status' );
ks_check( 'scored' === $row['kr_state_d'] && 'scored' === $row['kr_state_o'] && 'scored' === $row['kr_state_m'] && 'scored' === $row['kr_state_e'], 'the four signal states' );
ks_check( $row['kr_num'] === $mod['num'] && $row['kr_den'] === $mod['den'] && is_int( $row['kr_num'] ) && is_int( $row['kr_den'] ), 'the exact score is stored as numerator and denominator (integers)' );
ks_check( 100.0 === $row['kr_coverage'], 'coverage' );
ks_check( '2026-11-20' === $row['kr_input_from'] && '2026-12-17' === $row['kr_input_to'] && 'keyword_planner' === $row['kr_volume_src'], 'input dates and the volume source' );
ks_check( null === $row['kr_reject'], 'no rejected observation = NULL' );
ks_check( null !== $row['kr_at'], 'the computed-at time is set when a model result is stored' );

$sig2 = insightweb_si_kr_signals( array( 'pos' => 7.0, 'pos_from' => 'search_console', 'impr' => 10, 'clicks' => 50, 'growth' => null, 'trends' => null, 'volume' => null, 'curve' => $curve, 'avail' => array( 'gsc' => 'connected', 'live' => 'ok', 'trends' => 'ok' ) ) );
$mod2 = insightweb_si_kr_model( 7.0, $sig2['signals'] );
$row2 = insightweb_si_kr_store_columns( $mod2, $sig2, array() );
ks_check( is_string( $row2['kr_reject'] ) && '' !== $row2['kr_reject'] && false !== strpos( $row2['kr_reject'], 'clicks' ), 'a rejected observation keeps its reason: ' . var_export( $row2['kr_reject'], true ) );
ks_check( null === $row2['kr_input_from'] && null === $row2['kr_volume_src'], 'no context given = NULL dates and source' );

$sig3 = insightweb_si_kr_signals( array( 'pos' => null, 'pos_from' => null, 'impr' => null, 'clicks' => null, 'growth' => null, 'trends' => null, 'volume' => null, 'curve' => $curve, 'avail' => array( 'gsc' => 'not_connected', 'live' => 'ok', 'trends' => 'ok' ) ) );
$mod3 = insightweb_si_kr_model( null, $sig3['signals'] );
$row3 = insightweb_si_kr_store_columns( $mod3, $sig3, array() );
ks_check( 'not_enough_data' === $row3['kr_status'] && null === $row3['kr_num'] && null === $row3['kr_den'], 'not enough data: status says so, numerator and denominator are NULL (no score invented)' );

// 3. The writer: today's row is written byte-identically; the new columns go in only when given.
$GLOBALS['wpdb']->replaced = array();
$today                     = array( 'score' => 40, 's_demand' => 10, 's_opportunity' => 20, 's_engagement' => 5, 's_momentum' => 5, 'recommended' => 'x', 'focus_health' => '' );
$before                    = $today;
insightweb_si_score_set( 5, $today );
ks_check( $today === $before, 'the caller\'s row is not modified' );
$w = $GLOBALS['wpdb']->replaced[0][1] ?? array();
ks_check( array_keys( $w ) === array( 'score', 's_demand', 's_opportunity', 's_engagement', 's_momentum', 'recommended', 'focus_health', 'kw_id', 'updated' ), 'without the new columns the stored row is exactly what it was before G5' );
$GLOBALS['wpdb']->replaced = array();
insightweb_si_score_set( 5, array_merge( $today, $row ) );
$w = $GLOBALS['wpdb']->replaced[0][1] ?? array();
ks_check( 'KR-C2' === ( $w['kr_cohort'] ?? '' ) && 40 === $w['score'], 'with the new columns given they are written beside the old ones, which keep their values' );
$GLOBALS['wpdb']->replaced = array();
insightweb_si_score_set( 5, array_merge( $today, array( 'kr_cohort' => 'KR-C2', 'kr_unknown' => 1 ) ) );
$w = $GLOBALS['wpdb']->replaced[0][1] ?? array();
ks_check( 'KR-C2' === ( $w['kr_cohort'] ?? '' ) && ! array_key_exists( 'kr_unknown', $w ) && ! array_key_exists( 'kr_state_d', $w ), 'a partly given set is written as given; a kr_ key that is not a column is dropped' );

echo "kr-score-store: ok={$ks_ok} FAIL={$ks_fail}\n";
exit( $ks_fail ? 1 : 0 );
