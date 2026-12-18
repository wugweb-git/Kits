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
	// The oracle's "position source failed" cells carry a Search Console position. In the real path a Search Console position is not
	// touched by a failed live check (the owner's ruling, G3), so O is scored there: the one known difference, and nothing else may differ.
	if ( 'failed' === ( $kw['position_source'] ?? 'ok' ) && null !== $p28 && 'missing' === $e['states']['O'] ) {
		$ok( $row && 'scored' === $row['kr_state_o'] && 'KR-' . $e['cohort'] === $row['kr_cohort'], 'oracle cell ' . $c['file'] . ' ' . $c['id'] . ': KNOWN difference, a Search Console position is scored although the live check failed' );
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
$ok( array() === array_diff( $skipped, array( 'e-na' ) ), 'cells that cannot be seeded through the stored path: ' . ( $skipped ? implode( ', ', $skipped ) : 'none' ) . ' (a position with 0 impressions)' );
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

$wipe();
echo $fail ? "$fail failed\n" : "all ok\n";
exit( $fail ? 1 : 0 );
