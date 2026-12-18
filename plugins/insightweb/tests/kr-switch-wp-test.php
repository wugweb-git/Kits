<?php
/**
 * Keyword Rank switch (G4), on a throwaway WordPress with InsightWeb active: the daily compute (insightweb_si_compute) stores the
 * model's score.
 *
 * 1. The oracle's 52 hand cells go through the REAL path: the figures are seeded as stored data (Search Console day rows, live
 *    position, Trends, a Keyword Planner volume, a rising row), the run's availability and the site curve are set as the cell says,
 *    insightweb_si_compute() runs, and the stored row is read back and compared with the oracle (cohort, states, exact fraction,
 *    shown score, floor).
 * 2. The seed: every keyword before (the flat score) and after (the model), as "info" lines.
 * 3. The Keywords table with a "not enough data" row: it renders, sorts last in both directions, and the score cell says so.
 * 4. A keyword with no Search Console row is stored with no impressions figure (null), not 0 (R6); rising stores a growth of 0 or less.
 *
 * RUN ON A THROWAWAY INSTALL ONLY: it deletes every keyword, observation, score and rising row.
 *   wp eval-file plugins/insightweb/tests/kr-switch-wp-test.php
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
$R  = insightweb_si_table( 'rising' );
$tz = wp_timezone();
$yd = ( new DateTimeImmutable( 'today', $tz ) )->modify( '-1 day' )->format( 'Y-m-d' );

$GLOBALS['kr_t_avail'] = null;
add_filter( 'insightweb_si_kr_availability', fn( $m ) => $GLOBALS['kr_t_avail'] ?? $m );
$wipe = function () use ( $wpdb, $K, $O, $S, $R ) {
	foreach ( array( $K, $O, $S, $R ) as $t ) {
		$wpdb->query( "DELETE FROM {$t}" );
	}
	delete_transient( 'insightweb_si_ctr_curve' );
};
$put_kw = function ( string $label, int $roles = 0 ) use ( $wpdb, $K ) {
	$wpdb->insert( $K, array( 'norm' => $label, 'label' => $label, 'status' => 'gap', 'roles' => INSIGHTWEB_SI_ROLE_SEARCHED | $roles, 'dismissed' => 0 ) );
	return (int) $wpdb->insert_id;
};
$num = fn( $v ) => is_int( $v ) || is_float( $v ) ? $v : null;

// 1. The oracle's cells through the real path.
$file  = __DIR__ . '/fixtures/kr-oracle-hand-cells.json';
$cells = is_file( $file ) ? ( json_decode( (string) file_get_contents( $file ), true )['cells'] ?? array() ) : array();
$ok( count( $cells ) >= 50, 'the oracle fixture holds its cells (' . count( $cells ) . ')' );
$skipped = array();
$differs = array();
foreach ( $cells as $c ) {
	$wipe();
	$kw   = $c['kw'];
	$id   = $put_kw( 'kr-' . $c['id'] );
	$impr = $num( $kw['impr28'] ?? null );
	$p28  = $num( $kw['pos28'] ?? null );
	if ( null !== $impr && 0 === (int) $impr && null !== $p28 ) {
		$skipped[] = $c['id']; // a position with 0 impressions cannot be stored: the stored position is impression-weighted.
		continue;
	}
	if ( null !== $impr ) { // a Search Console row exists
		insightweb_si_obs_put( $id, '', 'gsc', 'q', 'day', $yd, array( 'clicks' => (int) ( $num( $kw['clicks28'] ?? null ) ?? 0 ), 'impr' => (int) $impr, 'pos' => $p28 ) );
	}
	if ( null !== $num( $kw['live_pos'] ?? null ) ) {
		insightweb_si_obs_put( $id, '', 'live', 'position', 'day', $yd, array( 'value' => (float) $kw['live_pos'] ) );
	}
	if ( null !== $num( $kw['trends'] ?? null ) ) {
		insightweb_si_obs_put( $id, '', 'trends', 'index', 'day', $yd, array( 'value' => (float) $kw['trends'] ) );
	}
	if ( null !== $c['volume_28d'] ) { // a 28-day month, so the stored monthly figure is the 28-day figure
		insightweb_si_obs_put( $id, '', 'kp', 'volume', 'month', '2026-02-01', array( 'value' => (float) $c['volume_28d'] ) );
	}
	if ( null !== $num( $kw['growth'] ?? null ) ) {
		insightweb_si_rising_put( 'kr-' . $c['id'], 'trends_related', (float) $kw['growth'], $yd, 'test' );
		$wpdb->query( $wpdb->prepare( "UPDATE {$R} SET kw_id = %d", $id ) );
	}
	$crv = array();
	foreach ( (array) $c['curve'] as $b => $v ) {
		$crv[ (int) $b ] = (float) $v;
	}
	set_transient( 'insightweb_si_ctr_curve', $crv, DAY_IN_SECONDS );
	$GLOBALS['kr_t_avail'] = array( 'gsc' => $c['site_gsc'], 'live' => 'failed' === ( $kw['position_source'] ?? 'ok' ) ? 'failed' : 'ok', 'trends' => 'failed' === ( $kw['trends'] ?? null ) ? 'failed' : 'ok', 'volume' => true );
	insightweb_si_compute();
	$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE kw_id = %d', $S, $id ), ARRAY_A );
	$e   = $c['expected'];
	$bad = array();
	// DIFFERS: owner decision, 18 Dec 2026. These five oracle cells carry a Search Console position (pos28) and a failed LIVE check
	// (live_pos null, Search Console connected, impressions and clicks readable), and expect Opportunity Missing. The decided rule: the
	// Search Console position counts, so Opportunity is scored from it and a failed live check cannot void it. Source: Search Console Help,
	// "What are impressions, position, and clicks?" (support.google.com/webmasters/answer/7042828): the position is Google's own average
	// over every real impression in the period; one live check can differ with location and history, so it is the weaker reading.
	// The oracle file is not edited; the cell and the pipeline differ, and the difference is printed and counted (exactly five).
	if ( 'failed' === ( $kw['position_source'] ?? 'ok' ) && null !== $p28 && 'missing' === $e['states']['O'] ) {
		$differs[] = $c['id'];
		$ok( $row && 'scored' === $row['kr_state_o'] && 'KR-' . $e['cohort'] === $row['kr_cohort'], 'oracle cell ' . $c['file'] . ' ' . $c['id'] . ' DIFFERS (owner decision 18 Dec 2026: the Search Console position counts over a failed live check): Opportunity is scored from the Search Console position; oracle expected ' . ( 'scored' === $e['status'] ? 'score ' . $e['score'] : 'not enough data' ) . ' at coverage ' . $e['coverage'] . ', pipeline gives ' . ( $row ? ( 'scored' === $row['kr_status'] ? 'score ' . $row['score'] : 'not enough data' ) . ' at coverage ' . $row['kr_coverage'] : 'no row' ) );
		continue;
	}
	if ( ! $row ) {
		$ok( false, 'oracle cell ' . $c['file'] . ' ' . $c['id'] . ': no stored row' );
		continue;
	}
	'KR-' . $e['cohort'] === $row['kr_cohort'] || $bad[] = 'cohort ' . $row['kr_cohort'];
	foreach ( array( 'D' => 'kr_state_d', 'O' => 'kr_state_o', 'M' => 'kr_state_m', 'E' => 'kr_state_e' ) as $key => $col ) {
		$want = in_array( $e['states'][ $key ], array( 'pass', 'fail' ), true ) ? 'scored' : $e['states'][ $key ];
		$want === $row[ $col ] || $bad[] = "state {$key} {$row[$col]} vs {$want}";
	}
	$e['status'] === $row['kr_status'] || $bad[] = 'status ' . $row['kr_status'];
	if ( 'scored' === $e['status'] ) {
		(int) $e['score'] === (int) $row['score'] || $bad[] = 'score ' . $row['score'] . ' vs ' . $e['score'];
		abs( (int) $row['kr_num'] / (int) $row['kr_den'] - $e['score_raw'] ) < 1e-9 || $bad[] = 'fraction ' . $row['kr_num'] . '/' . $row['kr_den'];
		( (int) $row['kr_num'] >= 55 * (int) $row['kr_den'] ) === (bool) $e['at_floor'] || $bad[] = 'at_floor';
	} else {
		( 0 === (int) $row['score'] && null === $row['kr_num'] ) || $bad[] = 'not enough data stored as ' . $row['score'] . ' / ' . var_export( $row['kr_num'], true );
	}
	abs( (float) $row['kr_coverage'] - round( (float) $e['coverage'], 2 ) ) < 0.011 || $bad[] = 'coverage ' . $row['kr_coverage'] . ' vs ' . $e['coverage'];
	$ok( ! $bad, 'oracle cell ' . $c['file'] . ' ' . $c['id'] . ( $bad ? ': ' . implode( '; ', $bad ) : '' ) );
}
$ok( 5 === count( $differs ) && ( function () use ( $differs ) { sort( $differs ); return array( 'cov-c1-40', 'cov-c2-50-DM', 'cov-c3-45', 'cov-c4-50-DE', 'o-pos-failed' ) === $differs; } )(), 'exactly five oracle cells differ from the pipeline by the owner decision (Search Console position counts over a failed live check): ' . implode( ', ', $differs ) );
$ok( array() === array_diff( $skipped, array( 'e-na' ) ), 'cells that cannot be seeded through the stored path: ' . ( $skipped ? implode( ', ', $skipped ) : 'none' ) . ' (a position with 0 impressions)' );
$GLOBALS['kr_t_avail'] = null;


// Named tests through the real compute path (review findings 1, 3, 4, 5, 6).
$put_gsc = fn( int $id, int $impr, int $clicks, ?float $pos ) => insightweb_si_obs_put( $id, '', 'gsc', 'q', 'day', $yd, array( 'clicks' => $clicks, 'impr' => $impr, 'pos' => $pos ) );
$stored_row = function ( int $id ) use ( $wpdb, $S ) {
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE kw_id = %d', $S, $id ), ARRAY_A );
};
$GLOBALS['kr_t_avail'] = array( 'gsc' => 'connected', 'live' => 'ok', 'trends' => 'ok', 'volume' => true );
set_transient( 'insightweb_si_ctr_curve', array( 6 => 0.05 ), DAY_IN_SECONDS );

// test_finding1_absent_search_console_row_is_missing_not_a_measured_zero: a keyword with no row is Missing, one with a real 0 is Fail.
$wipe();
set_transient( 'insightweb_si_ctr_curve', array( 6 => 0.05 ), DAY_IN_SECONDS );
$id_absent = $put_kw( 'f1 absent row' );
$id_zero   = $put_kw( 'f1 zero row' );
$id_vol    = $put_kw( 'f1 absent row with volume' );
$put_gsc( $id_zero, 0, 0, 6.0 );
insightweb_si_obs_put( $id_vol, '', 'kp', 'volume', 'month', '2026-02-01', array( 'value' => 280.0 ) );
insightweb_si_compute();
$ra = $stored_row( $id_absent );
$rz = $stored_row( $id_zero );
$rv = $stored_row( $id_vol );
$ok( 'missing' === $ra['kr_state_d'], 'finding 1: a keyword with NO Search Console row is Demand Missing, not a measured 0 (d=' . $ra['kr_state_d'] . '); Engagement is ' . $ra['kr_state_e'] . ' (no position puts it in KR-C5, where Engagement has no weight)' );
$ok( 'scored' === $rz['kr_state_d'] && 0 === (int) $rz['s_demand'] && 'na' === $rz['kr_state_e'], 'finding 1: a keyword with a real row of 0 impressions is Demand scored 0 (Fail) and Engagement Not applicable (d=' . $rz['kr_state_d'] . ', s_demand=' . $rz['s_demand'] . ')' );
$ok( 'scored' === $rv['kr_state_d'] && (int) $rv['s_demand'] === insightweb_si_kr_demand_sub( 280.0 ), 'finding 1: no Search Console row but a volume: Demand is scored from the volume alone (s_demand=' . $rv['s_demand'] . ')' );

// test_finding3_the_model_gets_volume_28d_not_the_truncated_monthly: a 31-day month and a 30-day month with a fractional 28-day figure.
$wipe();
set_transient( 'insightweb_si_ctr_curve', array( 6 => 0.05 ), DAY_IN_SECONDS );
$id31 = $put_kw( 'f3 january' );
$id30 = $put_kw( 'f3 november' );
insightweb_si_obs_put( $id31, '', 'kp', 'volume', 'month', '2026-01-01', array( 'value' => 3100.0 ) ); // 31 days: 2800
insightweb_si_obs_put( $id30, '', 'kp', 'volume', 'month', '2026-11-01', array( 'value' => 1000.0 ) ); // 30 days: 933.33
insightweb_si_compute();
$r31 = $stored_row( $id31 );
$r30 = $stored_row( $id30 );
$ok( (int) $r31['s_demand'] === insightweb_si_kr_demand_sub( 2800.0 ) && (int) $r31['s_demand'] !== insightweb_si_kr_demand_sub( 3100.0 ), 'finding 3: January 3100 a month is 2800 per 28 days, scored as 2800 (' . $r31['s_demand'] . '), not as the monthly 3100 (' . insightweb_si_kr_demand_sub( 3100.0 ) . ')' );
$ok( (int) $r30['s_demand'] === insightweb_si_kr_demand_sub( 1000 * 28 / 30 ) && (int) $r30['s_demand'] !== insightweb_si_kr_demand_sub( 1000.0 ), 'finding 3: November 1000 a month is 933.33 per 28 days, not truncated or taken as monthly (' . $r30['s_demand'] . ' vs ' . insightweb_si_kr_demand_sub( 1000.0 ) . ')' );

// test_finding4_undated_volume_is_excluded_and_leaves_volume_undated
$wipe();
$id_u = $put_kw( 'f4 undated only' );
$id_m = $put_kw( 'f4 undated and dated' );
insightweb_si_obs_put( $id_u, '', 'kp', 'volume', 'month', '', array( 'value' => 900.0 ) );
insightweb_si_obs_put( $id_m, '', 'kp', 'volume', 'month', '', array( 'value' => 900.0 ) );
insightweb_si_obs_put( $id_m, '', 'glimpse', 'volume', 'month', '2026-02-01', array( 'value' => 280.0 ) );
insightweb_si_compute();
$ru = $stored_row( $id_u );
$rm = $stored_row( $id_m );
$ok( 'missing' === $ru['kr_state_d'] && false !== strpos( (string) $ru['kr_reject'], 'volume28:volume_undated:kp' ), 'finding 4: an undated figure alone is left out (Demand Missing) and kr_reject says ' . var_export( $ru['kr_reject'], true ) );
$ok( 'scored' === $rm['kr_state_d'] && (int) $rm['s_demand'] === insightweb_si_kr_demand_sub( 280.0 ) && false !== strpos( (string) $rm['kr_reject'], 'volume_undated:kp' ) && 'glimpse' === $rm['kr_volume_src'], 'finding 4: with a dated figure beside it the dated one scores, the undated one is still recorded (' . var_export( $rm['kr_reject'], true ) . ')' );

// test_finding6_negative_impressions_and_volume_are_rejected_not_clamped
$wipe();
set_transient( 'insightweb_si_ctr_curve', array( 6 => 0.05 ), DAY_IN_SECONDS );
$id_ni = $put_kw( 'f6 negative impressions' );
$id_nv = $put_kw( 'f6 negative volume' );
$put_gsc( $id_ni, -5, 0, 6.0 );
insightweb_si_obs_put( $id_nv, '', 'kp', 'volume', 'month', '2026-02-01', array( 'value' => -40.0 ) );
insightweb_si_compute();
$rni = $stored_row( $id_ni );
$rnv = $stored_row( $id_nv );
$ok( 'missing' === $rni['kr_state_d'] && false !== strpos( (string) $rni['kr_reject'], 'impr28:impr_negative' ), 'finding 6: negative impressions are rejected (Demand Missing, not a measured 0): ' . var_export( $rni['kr_reject'], true ) );
$ok( 'missing' === $rnv['kr_state_d'] && false !== strpos( (string) $rnv['kr_reject'], 'volume28:volume_negative' ), 'finding 6: negative volume is rejected (Demand Missing, not a measured 0): ' . var_export( $rnv['kr_reject'], true ) );

// test_finding5_no_position_with_a_failed_live_check_is_missing_recorded_in_kr_c5
$wipe();
$id_np = $put_kw( 'f5 no position' );
$GLOBALS['kr_t_avail'] = array( 'gsc' => 'failed', 'live' => 'failed', 'trends' => 'ok', 'volume' => true );
insightweb_si_compute();
$rnp = $stored_row( $id_np );
$ok( 'KR-C5' === $rnp['kr_cohort'] && 'missing' === $rnp['kr_state_o'], 'finding 5: no position, live check failed: recorded in KR-C5 with Opportunity Missing (' . $rnp['kr_cohort'] . ', ' . $rnp['kr_state_o'] . ')' );
$GLOBALS['kr_t_avail'] = array( 'gsc' => 'failed', 'live' => 'ok', 'trends' => 'ok', 'volume' => true );
insightweb_si_compute();
$rnp = $stored_row( $id_np );
$ok( 'KR-C5' === $rnp['kr_cohort'] && 'na' === $rnp['kr_state_o'], 'finding 5: no position, Search Console failed but the live check worked: Opportunity Not applicable, as the oracle cell gsc-failed-c5-trends says (' . $rnp['kr_state_o'] . ')' );
$GLOBALS['kr_t_avail'] = null;

// test_search_console_position_counts_over_a_failed_live_check (owner decision 18 Dec 2026), through the real compute path
$wipe();
set_transient( 'insightweb_si_ctr_curve', array( 7 => 0.04 ), DAY_IN_SECONDS );
$id_sp = $put_kw( 'rule search console position' );
$id_np2 = $put_kw( 'rule no position' );
$put_gsc( $id_sp, 100, 4, 7.4 );
$GLOBALS['kr_t_avail'] = array( 'gsc' => 'connected', 'live' => 'failed', 'trends' => 'ok', 'volume' => true );
insightweb_si_compute();
$rsp = $stored_row( $id_sp );
$rnp2 = $stored_row( $id_np2 );
$ok( 'scored' === $rsp['kr_state_o'] && 'KR-C2' === $rsp['kr_cohort'], 'rule: a Search Console position with the live check failed: Opportunity is scored from it (' . $rsp['kr_state_o'] . ', ' . $rsp['kr_cohort'] . ')' );
$ok( 'missing' === $rnp2['kr_state_o'], 'rule: no Search Console position and the live check failed: Opportunity is Missing (' . $rnp2['kr_state_o'] . ')' );
// test_disconnected_search_console_position_is_not_used (review of the switch, 18 Dec 2026). Spec F6 (owner, 18 Dec 2026): "Search
// Console 28-day position is primary. A live SERP provider only when it is unavailable"; F10: availability is set per source, site
// and window. Search Console not connected is unavailable (the spec's own table makes Demand and Engagement Missing for it), so
// observations it stored while it was connected are not the 28-day position: the live position is. Through the real compute path.
$wipe();
set_transient( 'insightweb_si_ctr_curve', array( 7 => 0.04, 15 => 0.01 ), DAY_IN_SECONDS );
$id_dc  = $put_kw( 'disconnected with live' );
$id_dn  = $put_kw( 'disconnected no live' );
$id_cc  = $put_kw( 'connected control' );
foreach ( array( $id_dc, $id_dn, $id_cc ) as $i ) {
	$put_gsc( $i, 100, 4, 7.4 ); // stored while Search Console was connected, inside the last 28 days
}
insightweb_si_obs_put( $id_dc, '', 'live', 'position', 'day', $yd, array( 'value' => 15.0 ) );
insightweb_si_obs_put( $id_cc, '', 'live', 'position', 'day', $yd, array( 'value' => 15.0 ) );
$GLOBALS['kr_t_avail'] = array( 'gsc' => 'not_connected', 'live' => 'ok', 'trends' => 'ok', 'volume' => true );
insightweb_si_compute();
$r_dc = $stored_row( $id_dc );
$r_dn = $stored_row( $id_dn );
$ok( 'KR-C3' === $r_dc['kr_cohort'] && 'scored' === $r_dc['kr_state_o'], 'disconnected Search Console with stored rows and a working live check at 15.0: the live position bands it (KR-C3, not the stale 7.4 KR-C2): ' . $r_dc['kr_cohort'] . ', O ' . $r_dc['kr_state_o'] );
$ok( 'missing' === $r_dc['kr_state_d'] && 'missing' === $r_dc['kr_state_e'], 'disconnected: Demand and Engagement are Missing (no impressions or clicks figure), as the spec table says' );
$ok( 'KR-C5' === $r_dn['kr_cohort'] && 'na' === $r_dn['kr_state_o'], 'disconnected Search Console, stored rows, no live position: no position (KR-C5, O Not applicable), not the stale 7.4: ' . $r_dn['kr_cohort'] . ', O ' . $r_dn['kr_state_o'] );
$GLOBALS['kr_t_avail'] = array( 'gsc' => 'connected', 'live' => 'ok', 'trends' => 'ok', 'volume' => true );
insightweb_si_compute();
$r_cc = $stored_row( $id_cc );
$ok( 'KR-C2' === $r_cc['kr_cohort'], 'control: Search Console connected, same rows and the same live 15.0: Search Console first (KR-C2): ' . $r_cc['kr_cohort'] );
// Rising: a growth of 0 or less is stored for the score, and the table shows the dash (said as "no rise") for them and Not yet for no figure.
$wipe();
foreach ( array( 'rise zero' => 0.0, 'rise negative' => -0.4, 'rise up' => 2.6 ) as $term => $g ) {
	insightweb_si_rising_put( $term, 'trends_related', $g, $yd, 'test' );
}
$stored_g = array();
foreach ( (array) $wpdb->get_results( "SELECT term, growth FROM {$R}", ARRAY_A ) as $r ) {
	$stored_g[ $r['term'] ] = (float) $r['growth'];
}
$ok( 0.0 === $stored_g['rise zero'] && -0.4 === $stored_g['rise negative'], 'rising: a growth of 0 and of -0.4 are stored as they are' );
$GLOBALS['hook_suffix'] = 'toplevel_page_insightweb';
require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
require_once ABSPATH . 'wp-admin/includes/screen.php';
require_once ABSPATH . 'wp-admin/includes/template.php';
if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}
require_once INSIGHTWEB_DIR . 'admin/tables/class-insightweb-rising-table.php';
$rt = new InsightWeb_SI_Rising_Table();
$cg = new ReflectionMethod( $rt, 'column_growth' );
$no_rise = insightweb_missing( 'no_rise' );
$ok( $no_rise === $cg->invoke( $rt, (object) array( 'growth' => '0' ) ) && $no_rise === $cg->invoke( $rt, (object) array( 'growth' => '-0.4' ) ) && 0 === strpos( $no_rise, '–' ) && false !== strpos( $cg->invoke( $rt, (object) array( 'growth' => '2.6' ) ), '2.6' ), 'rising table: a growth of 0 or -0.4 shows the one dash kept (said as "no rise"); 2.6 shows ×2.6' );
$ok( insightweb_missing( 'not_yet' ) === $cg->invoke( $rt, (object) array( 'growth' => null ) ), 'rising table: no growth figure at all reads Not yet' );
require_once INSIGHTWEB_DIR . 'admin/sections/overview/rising-week.php';
ob_start();
insightweb_section_overview_rising_week();
$html = ob_get_clean();
$ok( false !== strpos( $html, 'rise up' ) && false !== strpos( $html, '×2.6' ) && false === strpos( $html, '×0.0' ) && false === strpos( $html, '×-0.4' ), 'overview rising list: shows ×2.6 and no ×0.0 or ×-0.4 (the terms are listed with a dash)' );

// The Keywords table says so for a row the Keyword Rank model has not re-scored yet.
require_once INSIGHTWEB_DIR . 'admin/tables/class-insightweb-keywords-table.php';
$kt = new InsightWeb_SI_Keywords_Table();
$cs = new ReflectionMethod( $kt, 'column_score' );
$ok( false !== strpos( $cs->invoke( $kt, (object) array( 'id' => 1, 'iw_score' => 60, 'iw_kr_status' => null ) ), 'earlier method' ) && false === strpos( $cs->invoke( $kt, (object) array( 'id' => 1, 'iw_score' => 60, 'iw_kr_status' => 'scored' ) ), 'earlier method' ), 'Keywords table: a score the model has not re-scored yet says so in its title; a re-scored one does not' );
// G6 review finding 2: the band reads the one eligibility rule, not the rounded score.
$row = fn( $score, $num, $den, $st = 'scored' ) => (object) array( 'id' => 1, 'iw_score' => $score, 'iw_kr_status' => $st, 'iw_kr_num' => $num, 'iw_kr_den' => $den, 'iw_kr_coverage' => 100 );
$h546 = $cs->invoke( $kt, $row( 55, 5460, 100 ) );
$h550 = $cs->invoke( $kt, $row( 55, 5500, 100 ) );
$ok( false === strpos( $h546, 'score--hi' ) && false === strpos( $h546, 'Worth acting on' ), 'Keywords band: 54.6 shown as 55 is NOT "Worth acting on" (below the floor unrounded)' );
$ok( false !== strpos( $h550, 'score--hi' ) && false !== strpos( $h550, 'Worth acting on' ), 'Keywords band: exactly 55.0 is "Worth acting on"' );
$ok( false !== strpos( $cs->invoke( $kt, (object) array( 'id' => 1, 'iw_score' => 0, 'iw_kr_status' => 'not_enough_data' ) ), 'Not enough data' ), 'Keywords band: no valid score still shows the Not enough data cell' );
$ok( false !== strpos( $cs->invoke( $kt, (object) array( 'id' => 1, 'iw_score' => 60, 'iw_kr_status' => null ) ), 'score--hi' ), 'Keywords band: a row not yet re-scored by the model keeps its earlier band (marked as the earlier method)' );
$wipe();
$GLOBALS['kr_t_avail'] = null;

// 2. The seed, before and after, every keyword.
$wipe();
$seed = array(
	array( 'seed strong query', 2000, 300, 6.0, 90, 2.0, 'kp', 1500.0 ),
	array( 'seed low position', 800, 4, 17.0, 40, null, 'kp', 300.0 ),
	array( 'seed demand only', 0, 0, null, null, null, 'glimpse', 900.0 ),
	array( 'seed no data', null, null, null, null, null, null, null ),
	array( 'seed falling', 600, 30, 8.0, 20, 0.0, 'kp', 200.0 ),
	array( 'seed top three', 1200, 400, 1.5, 70, 1.2, 'kp', 700.0 ),
);
$curve = array( 1 => 0.3, 6 => 0.05, 8 => 0.03, 17 => 0.01 );
set_transient( 'insightweb_si_ctr_curve', $curve, DAY_IN_SECONDS );
$GLOBALS['kr_t_avail'] = array( 'gsc' => 'connected', 'live' => 'ok', 'trends' => 'ok', 'volume' => true );
$ids = array();
foreach ( $seed as $s ) {
	$id = $put_kw( $s[0] );
	$ids[ $s[0] ] = $id;
	if ( null !== $s[1] ) {
		insightweb_si_obs_put( $id, '', 'gsc', 'q', 'day', $yd, array( 'clicks' => $s[2], 'impr' => $s[1], 'pos' => $s[3] ) );
	}
	if ( null !== $s[4] ) {
		insightweb_si_obs_put( $id, '', 'trends', 'index', 'day', $yd, array( 'value' => (float) $s[4] ) );
	}
	if ( null !== $s[5] ) {
		insightweb_si_rising_put( $s[0], 'trends_related', (float) $s[5], $yd, 'test' );
		$wpdb->query( $wpdb->prepare( "UPDATE {$R} SET kw_id = %d WHERE norm = %s", $id, insightweb_si_norm( $s[0] ) ) );
	}
	if ( null !== $s[6] ) {
		insightweb_si_obs_put( $id, '', $s[6], 'volume', 'month', '2026-11-01', array( 'value' => $s[7] ) );
	}
}
insightweb_si_compute();
$rows = $wpdb->get_results( "SELECT s.*, k.label, k.impr28, k.pos28 FROM {$S} s JOIN {$K} k ON k.id = s.kw_id ORDER BY k.label", ARRAY_A );
$ok( count( $rows ) === count( $seed ), 'every seeded keyword has a stored row' );
$seedby = array_column( array_map( fn( $x ) => array_merge( array( 'label' => $x[0] ), array( 'row' => $x ) ), $seed ), 'row', 'label' );
foreach ( $rows as $r ) {
	$x      = $seedby[ $r['label'] ];
	$before = array( 'impr' => (int) ( $x[1] ?? 0 ), 'volume' => (int) ( $x[7] ?? 0 ), 'clicks' => (int) ( $x[2] ?? 0 ), 'pos' => $x[3], 'growth' => null !== $x[5] && $x[5] > 0 ? $x[5] : null, 'trends' => $x[4] ); // today's inputs: no growth of 0, volume as the monthly figure
	$flat   = insightweb_si_score_row( $before + array( 'has_page' => false, 'roles' => 0, 'topic' => '' ) );
	echo 'info ' . str_pad( $r['label'], 20 ) . ' BEFORE score ' . str_pad( (string) $flat['score'], 3 ) . ' rec "' . $flat['recommended'] . '"  AFTER score ' . str_pad( (string) $r['score'], 3 ) . ' ' . str_pad( (string) $r['kr_status'], 16 ) . ' ' . $r['kr_cohort'] . ' D ' . $r['kr_state_d'] . ' O ' . $r['kr_state_o'] . ' M ' . $r['kr_state_m'] . ' E ' . $r['kr_state_e'] . ' coverage ' . $r['kr_coverage'] . ' ' . $r['kr_num'] . '/' . $r['kr_den'] . ' rec "' . $r['recommended'] . '" focus "' . $r['focus_health'] . "\"\n";
}
$by = array_column( $rows, null, 'label' );
$ok( 'not_enough_data' === $by['seed no data']['kr_status'] && 0 === (int) $by['seed no data']['score'] && false === strpos( $by['seed no data']['recommended'], 'exclude' ), 'a keyword with nothing is "not enough data", stored 0, and not recommended as exclude' );
$ok( 'scored' === $by['seed strong query']['kr_status'] && (int) $by['seed strong query']['score'] > 0, 'a keyword with data is scored' );

// The Recommendations striking list on the same seed: it does not crash and its items and display scores are the flat ones they were
// (REC items call insightweb_si_score() without the model's inputs; their score is for display and never sorts anything).
$kwl = array();
foreach ( $rows as $r ) {
	$xs    = $seedby[ $r['label'] ];
	$kwl[] = array( 'label' => $r['label'], 'pos' => $xs[3], 'impr' => (int) ( $xs[1] ?? 0 ), 'clicks' => (int) ( $xs[2] ?? 0 ), 'growth' => null !== $xs[5] && $xs[5] > 0 ? $xs[5] : null, 'trends' => $xs[4], 'roles' => 0, 'dismissed' => 0 );
}
$items = insightweb_rec_build( $kwl, array(), array( 'term_curve' => $curve, 'from' => 3, 'to' => 20, 'min_impr' => 0 ) );
$str   = array_values( array_filter( (array) $items, fn( $i ) => 'striking' === ( $i['type'] ?? '' ) ) );
$ok( array() !== $str, 'the striking list is built from the seed (' . count( $str ) . ' items)' );
foreach ( $str as $i ) {
	$xs   = $seedby[ $i['target'] ?? '' ] ?? null;
	$flat = $xs ? insightweb_si_score( array( 'impr' => (int) $xs[1], 'clicks' => (int) $xs[2], 'pos' => $xs[3], 'growth' => null !== $xs[5] && $xs[5] > 0 ? $xs[5] : null, 'trends' => $xs[4] ) )['score'] : null;
	echo 'info striking ' . str_pad( (string) ( $i['target'] ?? '' ), 20 ) . ' display score ' . var_export( $i['score'] ?? null, true ) . ' (flat: ' . var_export( $flat, true ) . ")\n";
	$ok( null !== $flat && (int) $i['score'] === (int) $flat, 'striking item ' . ( $i['target'] ?? '' ) . ': display score is the flat score it was' );
}

// 4. R6 and the rising store.
$id = $put_kw( 'seed r6 no gsc row' );
insightweb_si_compute();
$r6 = $wpdb->get_row( $wpdb->prepare( 'SELECT kr_state_d, kr_status FROM %i WHERE kw_id = %d', $S, $id ), ARRAY_A );
$ok( 'missing' === $r6['kr_state_d'], 'R6: a keyword with no Search Console row and no volume is Demand Missing (impressions null, not a real 0): ' . $r6['kr_state_d'] );
foreach ( array( 'zero' => 0.0, 'negative' => -0.4, 'positive' => 1.5 ) as $name => $g ) {
	insightweb_si_rising_put( 'rising ' . $name, 'trends_related', $g, $yd, 'test' );
	$got = $wpdb->get_var( $wpdb->prepare( "SELECT growth FROM {$R} WHERE norm = %s", insightweb_si_norm( 'rising ' . $name ) ) );
	$ok( null !== $got && abs( (float) $got - $g ) < 1e-6, "rising stores a growth of {$name} ({$g}) as it is" );
}

// 3. The Keywords table.
$GLOBALS['hook_suffix'] = 'toplevel_page_insightweb';
require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
require_once ABSPATH . 'wp-admin/includes/screen.php';
require_once ABSPATH . 'wp-admin/includes/template.php';
if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}
require_once INSIGHTWEB_DIR . 'admin/tables/class-insightweb-keywords-table.php';
$cell = new ReflectionMethod( 'InsightWeb_SI_Keywords_Table', 'column_score' );
if ( PHP_VERSION_ID < 80100 ) {
	$cell->setAccessible( true );
}
$t    = new InsightWeb_SI_Keywords_Table();
$html = $cell->invoke( $t, (object) array( 'id' => 1, 'iw_score' => 0, 'iw_kr_status' => 'not_enough_data' ) );
$ok( false !== strpos( $html, 'Not enough data' ) && false === strpos( $html, 'Worth acting' ) && false === strpos( $html, 'Low' ), 'the score cell of a "not enough data" row says so (no ring, no "Low")' );
$html = $cell->invoke( $t, (object) array( 'id' => 2, 'iw_score' => 61, 'iw_kr_status' => 'scored' ) );
$ok( false !== strpos( $html, '61' ), 'a scored row shows its score' );
foreach ( array( 'desc', 'asc' ) as $dir ) {
	$_GET['orderby'] = 'score';
	$_GET['order']   = $dir;
	$_REQUEST        = $_GET;
	$tt              = new InsightWeb_SI_Keywords_Table();
	$wpdb->last_error = '';
	$tt->prepare_items();
	$labels = array_map( fn( $i ) => (string) ( $i->label ?? '' ), (array) $tt->items );
	$ned    = array_search( 'seed no data', $labels, true );
	$ok( '' === (string) $wpdb->last_error && false !== $ned && $ned > array_search( 'seed strong query', $labels, true ), "the Keywords table sorts by score ({$dir}) with the \"not enough data\" row after the scored ones, no error" );
	ob_start();
	$tt->display_rows();
	$out = ob_get_clean();
	$ok( false !== strpos( $out, 'Not enough data' ), "the Keywords table renders the \"not enough data\" row ({$dir})" );
}
unset( $_GET['orderby'], $_GET['order'] );

// 5. Keyword Rank G9: the default order is cohort, then score (KR-C1 first, unscored last); an explicit Score sort is plain score
// across every cohort; the cohort cell reads as the spec's name, the code only in a data attribute.
$def_rows = function () use ( $wpdb ) {
	$_GET = array();
	$_REQUEST = $_GET;
	$tt = new InsightWeb_SI_Keywords_Table();
	$wpdb->last_error = '';
	$tt->prepare_items();
	return array( (array) $tt->items, (string) $wpdb->last_error );
};
list( $items, $err ) = $def_rows();
$coh = array_map( fn( $i ) => (string) ( $i->iw_kr_cohort ?? '' ), $items );
$cohorts = array_values( array_filter( $coh, fn( $c ) => '' !== $c ) );
$ok( '' === $err && count( $cohorts ) > 1 && $cohorts === array_values( array_merge( array_filter( $cohorts, fn( $c ) => 'KR-C1' === $c ), array_filter( $cohorts, fn( $c ) => 'KR-C2' === $c ), array_filter( $cohorts, fn( $c ) => 'KR-C3' === $c ), array_filter( $cohorts, fn( $c ) => 'KR-C4' === $c ), array_filter( $cohorts, fn( $c ) => 'KR-C5' === $c ) ) ), 'G9 default order: the cohorts run KR-C1 to KR-C5 down the table (no error)' );
$last_scored = array_keys( $coh, '', true );
$ok( empty( $last_scored ) || min( $last_scored ) > max( array_keys( array_filter( $coh, fn( $c ) => '' !== $c ) ) ), 'G9 default order: a row with no cohort (not yet, or not enough data) sits after every cohorted row' );

$_GET = array( 'orderby' => 'score', 'order' => 'desc' );
$_REQUEST = $_GET;
$tt = new InsightWeb_SI_Keywords_Table();
$wpdb->last_error = '';
$tt->prepare_items();
$scores = array();
foreach ( (array) $tt->items as $i ) {
	if ( '' !== (string) ( $i->iw_kr_status ?? '' ) && 'scored' === $i->iw_kr_status ) {
		$scores[] = (int) $i->iw_score;
	}
}
$want = $scores;
rsort( $want );
$ok( '' === (string) $wpdb->last_error && count( $scores ) > 1 && $scores === $want, 'G9 explicit Score sort: scored rows run by score across all cohorts, highest first' );
$_GET = array();
$_REQUEST = array();

$cc = new ReflectionMethod( 'InsightWeb_SI_Keywords_Table', 'column_cohort' );
$cv = new ReflectionMethod( 'InsightWeb_SI_Keywords_Table', 'column_coverage' );
if ( PHP_VERSION_ID < 80100 ) {
	$cc->setAccessible( true );
	$cv->setAccessible( true );
}
$cell_text = $cc->invoke( $tt, (object) array( 'id' => 1, 'iw_kr_cohort' => 'KR-C3', 'iw_kr_status' => 'scored' ) );
$visible   = preg_replace( '/\sdata-cohort="[^"]*"/', '', $cell_text );
$ok( false !== strpos( $cell_text, 'data-cohort="KR-C3"' ) && 'Striking distance' === wp_strip_all_tags( $visible ) && false === strpos( wp_strip_all_tags( $visible ), 'KR-C' ), 'G9 cohort cell: reads "Striking distance"; the code KR-C3 is only in the data attribute' );
$ok( 'Not yet' === wp_strip_all_tags( $cc->invoke( $tt, (object) array( 'id' => 2, 'iw_kr_cohort' => null, 'iw_kr_status' => null ) ) ), 'G9 cohort cell: a row the model has not run for says "Not yet"' );
$ok( 'Not yet' === wp_strip_all_tags( $cv->invoke( $tt, (object) array( 'id' => 3, 'iw_kr_coverage' => null, 'iw_kr_status' => 'not_enough_data' ) ) ), 'G9 coverage cell: a figure not known yet reads "Not yet" (DECISIONS 3b), not 0 and not a second phrase' );
$cov_html = $cv->invoke( $tt, (object) array( 'id' => 4, 'iw_kr_coverage' => 100.0, 'iw_kr_status' => 'scored', 'iw_kr_cohort' => 'KR-C5' ) );
$ok( false !== strpos( $cov_html, 'title="Share of the weight') && false !== strpos( wp_strip_all_tags( $cov_html ), '100%' ), 'G9 coverage cell: the number is unchanged (100%) and carries a hint on the applicable signals' );

$wipe();
echo $fail ? "$fail failed\n" : "all ok\n";
exit( $fail ? 1 : 0 );
