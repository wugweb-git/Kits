<?php
/**
 * Keyword Rank switch (G4), with no WordPress: the score row and insightweb_si_score() call the model when they are given
 * the model's inputs ('kr'); without them they are exactly what they were. "Not enough data" is stored as score 0 with
 * kr_status not_enough_data, and the readers that act on a score (recommended use, focus health) do not treat it as a real 0.
 *
 * Usage: php plugins/insightweb/tests/kr-switch-test.php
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
function insightweb_si_now() {
	return '2026-12-18 10:00:00';
}
require_once dirname( __DIR__ ) . '/includes/functions/score.php';
require_once dirname( __DIR__ ) . '/includes/functions/score-model.php';
require_once dirname( __DIR__ ) . '/includes/functions/score-inputs.php';
require_once dirname( __DIR__ ) . '/includes/functions/score-store.php';

$ok = 0;
$bad = 0;
function sw( bool $c, string $w ): void {
	global $ok, $bad;
	if ( $c ) {
		++$ok;
		return;
	}
	++$bad;
	echo "FAIL: {$w}\n";
}
$curve = array( 1 => 0.3, 7 => 0.04, 12 => 0.0, 15 => 0.01 );
$avail = array( 'gsc' => 'connected', 'live' => 'ok', 'trends' => 'ok' );
$kr    = function ( array $over = array() ) use ( $curve, $avail ): array {
	return array_merge( array( 'pos' => 7.0, 'pos_from' => 'search_console', 'impr' => 400, 'clicks' => 20, 'growth' => 1.5, 'trends' => 60, 'volume' => 600.0, 'curve' => $curve, 'avail' => $avail, 'ctx' => array( 'input_from' => '2026-11-20', 'input_to' => '2026-12-17', 'volume_source' => 'kp' ) ), $over );
};
$kw = function ( array $kr, array $over = array() ): array {
	return array_merge( array( 'impr' => (int) ( $kr['impr'] ?? 0 ), 'pos' => isset( $kr['pos'] ) ? round( (float) $kr['pos'], 1 ) : null, 'has_page' => true, 'roles' => 0, 'topic' => '', 'kr' => $kr ), $over );
};

// 1. A scored keyword: the stored score is the model's shown score; the s_ columns the scored values; the kr_ columns are filled.
$in  = $kr();
$row = insightweb_si_score_row( $kw( $in ) );
$sig = insightweb_si_kr_signals( $in );
$mod = insightweb_si_kr_model( 7.0, $sig['signals'], 55 );
sw( $row['score'] === $mod['score'] && $row['score'] > 0, 'the stored score is the model score' );
sw( $row['s_demand'] === $sig['signals']['D']['value'] && $row['s_opportunity'] === $sig['signals']['O']['value'] && $row['s_engagement'] === $sig['signals']['E']['value'] && $row['s_momentum'] === $sig['signals']['M']['value'], 'the s_ columns are the scored values' );
sw( 'scored' === $row['kr_status'] && 'KR-C2' === $row['kr_cohort'] && $mod['num'] === $row['kr_num'] && $mod['den'] === $row['kr_den'], 'the kr_ columns are filled (status, cohort, exact fraction)' );
sw( '2026-11-20' === $row['kr_input_from'] && '2026-12-17' === $row['kr_input_to'] && 'kp' === $row['kr_volume_src'], 'input dates and volume source' );
sw( array_keys( $row ) === array_merge( array( 'score', 's_demand', 's_opportunity', 's_engagement', 's_momentum', 'recommended', 'focus_health' ), insightweb_si_kr_store_keys() ), 'the row is today\'s columns, then the kr_ columns' );

// 2. Not enough data: score 0 in the schema's column, status says so, and no reader acts on it as a real 0.
$ned = $kr( array( 'pos' => null, 'pos_from' => null, 'impr' => null, 'clicks' => null, 'growth' => null, 'trends' => null, 'volume' => null, 'avail' => array( 'gsc' => 'not_connected', 'live' => 'ok', 'trends' => 'ok' ) ) );
$r   = insightweb_si_score_row( $kw( $ned, array( 'impr' => 0, 'has_page' => false ) ) );
sw( 0 === $r['score'] && 'not_enough_data' === $r['kr_status'] && null === $r['kr_num'] && null === $r['kr_den'], 'not enough data: score column 0, kr_status not_enough_data, no fraction' );
sw( false === strpos( $r['recommended'], 'exclude' ), 'not enough data with no impressions is NOT recommended as "exclude" (that rule reads a real 0)' );
$r = insightweb_si_score_row( $kw( $ned, array( 'impr' => 0, 'has_page' => true, 'roles' => 2 ) ) );
sw( '' === $r['focus_health'], 'not enough data on a focus keyphrase is not flagged "poor-rank"' );
$r = insightweb_si_score_row( $kw( $kr( array( 'impr' => 0, 'clicks' => 0, 'pos' => null, 'pos_from' => null, 'volume' => 0.0, 'growth' => null, 'trends' => null ) ), array( 'impr' => 0, 'has_page' => false ) ) );
sw( 'scored' === $r['kr_status'] && false !== strpos( $r['recommended'], 'exclude' ), 'a SCORED zero with no impressions is still "exclude" (unchanged for real data)' );

// 3. The floor is compared unrounded: 54.6 shows 55 and is not at the floor; 55.0 is.
$u = insightweb_si_recommended_use( array( 'score' => 55, 'eligible' => false, 'pos' => null, 'has_page' => false, 'impr' => 5 ) );
sw( ! in_array( 'write-page', $u, true ), 'shown 55 but under the floor unrounded: not "write a new page"' );
$u = insightweb_si_recommended_use( array( 'score' => 55, 'eligible' => true, 'pos' => null, 'has_page' => false, 'impr' => 5 ) );
sw( in_array( 'write-page', $u, true ), 'at the floor: "write a new page"' );
$u = insightweb_si_recommended_use( array( 'score' => 70, 'pos' => null, 'has_page' => false, 'impr' => 5 ) );
sw( in_array( 'write-page', $u, true ), 'without eligible the old comparison is used (callers that do not pass it are unchanged)' );
sw( false === insightweb_si_is_focus_candidate( 55, 7.0, true, false ) && true === insightweb_si_is_focus_candidate( 54, 7.0, true, true ) && true === insightweb_si_is_focus_candidate( 60, 7.0, true ), 'focus candidate: at_floor overrides the rounded comparison; absent = as before' );

// 4. insightweb_si_score() with 'kr' calls the model; without it, the flat score is what it was.
$s = insightweb_si_score( array( 'impr' => 400, 'volume' => 600, 'clicks' => 20, 'pos' => 7.0, 'growth' => 1.5, 'trends' => 60, 'kr' => $in ) );
sw( $s['score'] === $mod['score'] && isset( $s['kr_status'] ) && 'scored' === $s['kr_status'], 'insightweb_si_score() with kr gives the model score and status' );
$flat = insightweb_si_score( array( 'impr' => 400, 'volume' => 600, 'clicks' => 20, 'pos' => 7.0, 'growth' => 1.5, 'trends' => 60 ) );
sw( array( 'score', 'demand', 'opportunity', 'engagement', 'momentum' ) === array_keys( $flat ), 'without kr it is the flat function, same shape' );
$s = insightweb_si_score( array( 'kr' => $ned ) );
sw( 0 === $s['score'] && 'not_enough_data' === $s['kr_status'], 'insightweb_si_score() with kr on not-enough-data: 0 and the status' );

// 5. A keyword row without kr is exactly what it was.
$r0 = insightweb_si_score_row( array( 'impr' => 400, 'volume' => 600, 'clicks' => 20, 'pos' => 7.0, 'growth' => 1.5, 'trends' => 60, 'has_page' => true ) );
sw( array( 'score', 's_demand', 's_opportunity', 's_engagement', 's_momentum', 'recommended', 'focus_health' ) === array_keys( $r0 ), 'a row without kr has only the old columns' );

echo "kr-switch: ok={$ok} FAIL={$bad}\n";
exit( $bad ? 1 : 0 );
