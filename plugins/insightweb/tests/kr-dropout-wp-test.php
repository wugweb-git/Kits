<?php
/**
 * Keyword Rank G8 (owner F1), on a throwaway WordPress with InsightWeb active: a keyword that moves from KR-C4 to KR-C5
 * keeps its previous band, position and date through the daily compute, and the upgrade adds the three columns without
 * rewriting an existing row.
 *
 * RUN ON A THROWAWAY INSTALL ONLY: it deletes every keyword, observation and score row.
 *   wp eval-file plugins/insightweb/tests/kr-dropout-wp-test.php
 *
 * @package insightweb
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput, WordPress.DB, PluginCheck.Security.DirectDB -- a command-line test runner.

if ( ! defined( 'ABSPATH' ) || ! function_exists( 'insightweb_si_compute' ) ) {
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
insightweb_si_install();
insightweb_kw_install();
$K  = insightweb_si_table( 'keywords' );
$O  = insightweb_si_table( 'obs' );
$S  = insightweb_si_table( 'scores' );
$yd = ( new DateTimeImmutable( 'today', wp_timezone() ) )->modify( '-1 day' )->format( 'Y-m-d' );
foreach ( array( $K, $O, $S ) as $t ) {
	$wpdb->query( "DELETE FROM {$t}" );
}
delete_transient( 'insightweb_si_ctr_curve' );
set_transient( 'insightweb_si_ctr_curve', array( 1 => 0.3, 6 => 0.05, 9 => 0.03, 12 => 0.02, 15 => 0.012, 19 => 0.006 ), DAY_IN_SECONDS );
$GLOBALS['kr_t_avail'] = array( 'gsc' => 'connected', 'live' => 'ok', 'trends' => 'ok', 'volume' => true );
add_filter( 'insightweb_si_kr_availability', fn( $m ) => $GLOBALS['kr_t_avail'] ?? $m );

$wpdb->insert( $K, array( 'norm' => 'drop term', 'label' => 'drop term', 'status' => 'gap', 'roles' => INSIGHTWEB_SI_ROLE_SEARCHED, 'dismissed' => 0 ) );
$id = (int) $wpdb->insert_id;
insightweb_si_obs_put( $id, '', 'gsc', 'q', 'day', $yd, array( 'clicks' => 12, 'impr' => 700, 'pos' => 24.0 ) );

// Run 1: the keyword has a position in KR-C4, so its band, position and date are recorded.
insightweb_si_compute();
$r1 = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$S} WHERE kw_id = %d", $id ), ARRAY_A );
$ok( 'KR-C4' === ( $r1['kr_cohort'] ?? null ) && 'KR-C4' === ( $r1['kr_prev_cohort'] ?? null ) && 24.0 === (float) ( $r1['kr_prev_pos'] ?? 0 ) && ! empty( $r1['kr_prev_at'] ), 'run 1 (position 24): KR-C4 with its band, position and date' );

// Run 2: the search data is gone, so the keyword has no position (KR-C5). The drop-out record is kept.
$wpdb->query( $wpdb->prepare( "DELETE FROM {$O} WHERE kw_id = %d", $id ) );
insightweb_si_compute();
$r2 = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$S} WHERE kw_id = %d", $id ), ARRAY_A );
$ok( 'KR-C5' === ( $r2['kr_cohort'] ?? null ) && 'KR-C4' === ( $r2['kr_prev_cohort'] ?? null ) && 24.0 === (float) ( $r2['kr_prev_pos'] ?? 0 ) && ( $r1['kr_prev_at'] ?? null ) === ( $r2['kr_prev_at'] ?? null ), 'run 2 (no position): KR-C5 keeps the KR-C4 band, position and date' );
$ok( true === insightweb_si_kr_dropped_out( (array) $r2 ), 'run 2: the keyword is flagged as dropped out' );

// Upgrade: a scores table without the three columns, holding rows, gets them with no row rewritten.
foreach ( array( 'kr_prev_cohort', 'kr_prev_pos', 'kr_prev_at' ) as $c ) {
	$wpdb->query( "ALTER TABLE {$S} DROP COLUMN {$c}" );
}
update_option( INSIGHTWEB_SI_DB_OPTION, '9', true );
$strip = function ( array $rows ) {
	return array_map( function ( $r ) {
		unset( $r['kr_prev_cohort'], $r['kr_prev_pos'], $r['kr_prev_at'] );
		return $r;
	}, $rows );
};
$before = $strip( (array) $wpdb->get_results( "SELECT * FROM {$S} ORDER BY kw_id", ARRAY_A ) );
insightweb_si_install();
$cols  = (array) $wpdb->get_col( "SHOW COLUMNS FROM {$S}" );
$after = (array) $wpdb->get_results( "SELECT * FROM {$S} ORDER BY kw_id", ARRAY_A );
$ok( in_array( 'kr_prev_cohort', $cols, true ) && in_array( 'kr_prev_pos', $cols, true ) && in_array( 'kr_prev_at', $cols, true ), 'upgrade: the three columns are added' );
$ok( '10' === INSIGHTWEB_SI_DB_VERSION && '10' === get_option( INSIGHTWEB_SI_DB_OPTION ), 'upgrade: the version is 10 and recorded' );
$ok( $before === $strip( $after ), 'upgrade: every existing row is unchanged' );
$ok( 0 === count( array_filter( $after, fn( $r ) => null !== $r['kr_prev_cohort'] || null !== $r['kr_prev_pos'] || null !== $r['kr_prev_at'] ) ), 'upgrade: the new columns are empty on every existing row' );

echo $fail ? "kr-dropout-wp: {$fail} FAIL\n" : "kr-dropout-wp: all ok\n";
