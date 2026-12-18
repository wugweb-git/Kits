<?php
/**
 * Keyword Rank input states (G3), with no WordPress: raw inputs of one keyword become the four signals of the model
 * (insightweb_si_kr_model), exactly as the Notion page "Keyword Rank" defines them (Signals and their states, R5, R6, F10, F11,
 * clicks above impressions rejected). Also the run's availability map (F10) and the end-to-end check against the harness
 * oracle's hand fixtures (tests/fixtures/kr-oracle-hand-cells.json: raw inputs, through the states, into the model).
 *
 * Usage: php plugins/insightweb/tests/kr-input-states-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', '/' );
}

require_once dirname( __DIR__ ) . '/includes/functions/score.php';
require_once dirname( __DIR__ ) . '/includes/functions/score-model.php';
require_once dirname( __DIR__ ) . '/includes/functions/score-inputs.php';

$GLOBALS['kri_ok']   = 0;
$GLOBALS['kri_fail'] = 0;
function kri_check( bool $cond, string $what ): void {
	if ( $cond ) {
		++$GLOBALS['kri_ok'];
		return;
	}
	++$GLOBALS['kri_fail'];
	echo "FAIL: {$what}\n";
}

$curve = array( 1 => 0.3, 2 => 0.2, 3 => 0.1, 4 => 0.08, 5 => 0.05, 6 => 0.05, 7 => 0.04, 8 => 0.04, 9 => 0.03, 10 => 0.02, 11 => 0.02, 12 => 0.0, 14 => 0.01, 20 => 0.01 );
$ok    = array( 'gsc' => 'connected', 'live' => 'ok', 'trends' => 'ok' );
function kri( array $over, array $curve, array $ok ): array {
	$in = array_merge(
		array( 'pos' => 7.0, 'impr' => 400, 'clicks' => 8, 'growth' => null, 'trends' => null, 'volume' => null, 'curve' => $curve, 'avail' => $ok ),
		$over
	);
	return insightweb_si_kr_signals( $in );
}
function kri_st( array $r, string $k ): string {
	return $r['signals'][ $k ]['state'];
}
function kri_v( array $r, string $k ) {
	return $r['signals'][ $k ]['value'];
}

// DEMAND. Impressions plus volume, log scale; the sub-score is the existing formula.
$r = kri( array( 'impr' => 400, 'volume' => 600.0 ), $curve, $ok );
kri_check( 'scored' === kri_st( $r, 'D' ) && insightweb_si_score_demand( 400, 600 ) === kri_v( $r, 'D' ), 'D: impressions + volume scored with the existing formula' );
$r = kri( array( 'impr' => null, 'volume' => 500.0 ), $curve, $ok );
kri_check( 'scored' === kri_st( $r, 'D' ), 'D: volume alone (GSC rows missing) is scored' );
$r = kri( array( 'impr' => 0, 'volume' => null ), $curve, $ok );
kri_check( 'scored' === kri_st( $r, 'D' ) && 0 === kri_v( $r, 'D' ), 'D: GSC connected, impressions 0, no volume = a scored 0 (Fail), not Missing' );
$r = kri( array( 'impr' => 0, 'volume' => 0.0 ), $curve, $ok );
kri_check( 'scored' === kri_st( $r, 'D' ) && 0 === kri_v( $r, 'D' ), 'D: GSC connected, impressions 0, volume 0 = scored 0' );
$r = kri( array( 'impr' => null, 'volume' => null ), $curve, $ok );
kri_check( 'missing' === kri_st( $r, 'D' ), 'D: no impressions and no volume = Missing' );
$r = kri( array( 'impr' => null, 'volume' => 0.0 ), $curve, $ok ); // R6: GSC connected, impressions null, volume 0.
kri_check( 'missing' === kri_st( $r, 'D' ), 'D (R6): GSC connected but impressions null, volume 0 = Missing' );
$off = array_merge( $ok, array( 'gsc' => 'not_connected' ) );
$r   = kri( array( 'impr' => 900, 'volume' => 0.0 ), $curve, $off ); // R5: GSC off and volume 0.
kri_check( 'missing' === kri_st( $r, 'D' ), 'D (R5): GSC not connected, volume 0 = Missing (impressions in the file are not data)' );
$r = kri( array( 'impr' => 900, 'volume' => 300.0 ), $curve, $off );
kri_check( 'scored' === kri_st( $r, 'D' ) && insightweb_si_score_demand( 0, 300 ) === kri_v( $r, 'D' ), 'D: GSC off but a volume figure = scored on volume alone' );
$fail = array_merge( $ok, array( 'gsc' => 'failed' ) );
$r    = kri( array( 'impr' => 900, 'volume' => null ), $curve, $fail );
kri_check( 'missing' === kri_st( $r, 'D' ), 'D: GSC failed this run, no volume = Missing' );
$r = kri( array( 'impr' => 5000, 'volume' => 5000.0 ), $curve, $ok );
kri_check( 100 === kri_v( $r, 'D' ), 'D: capped at 100' );

// OPPORTUNITY.
$r = kri( array( 'pos' => 12.0 ), $curve, $ok );
kri_check( 'scored' === kri_st( $r, 'O' ) && 100 === kri_v( $r, 'O' ), 'O: position 12 scores 100' );
$r = kri( array( 'pos' => 30.0 ), $curve, $ok );
kri_check( 77 === kri_v( $r, 'O' ), 'O: position 30 scores 77 (the page example)' );
$r = kri( array( 'pos' => 2.0 ), $curve, $ok );
kri_check( 20 === kri_v( $r, 'O' ), 'O: position 2 scores 20' );
$r = kri( array( 'pos' => null ), $curve, $ok );
kri_check( 'na' === kri_st( $r, 'O' ) && 'KR-C5' === $r['cohort'], 'O: not ranking is Not applicable (KR-C5)' );
$lf = array_merge( $ok, array( 'live' => 'failed' ) );
$r  = kri( array( 'pos' => 7.0, 'pos_from' => 'live' ), $curve, $lf );
kri_check( 'missing' === kri_st( $r, 'O' ), 'O: the position came from the live check and the live check failed = Missing' );
$r = kri( array( 'pos' => 7.0, 'pos_from' => 'search_console' ), $curve, $lf );
kri_check( 'scored' === kri_st( $r, 'O' ) && 100 === kri_v( $r, 'O' ), 'O: a Search Console position is not touched by a live-check failure' );
$r = kri( array( 'pos' => 7.0, 'pos_from' => 'search_console' ), $curve, array_merge( $ok, array( 'gsc' => 'failed' ) ) );
kri_check( 'missing' === kri_st( $r, 'O' ), 'O: the position came from Search Console and Search Console failed this run = Missing' );
$r = kri( array( 'pos' => 7.0, 'pos_from' => 'live' ), $curve, $ok );
kri_check( 'scored' === kri_st( $r, 'O' ), 'O: a live position with the live check fine is scored' );
$r = kri( array( 'pos' => null, 'pos_from' => null ), $curve, $lf );
kri_check( 'missing' === kri_st( $r, 'O' ) && 'KR-C5' === $r['cohort'], 'O: no position and the live check failed = Missing (cohort KR-C5 by position)' );
$m = insightweb_si_kr_model( null, $r['signals'] );
kri_check( 'na' === $m['states']['O'] && 100 === $m['applies'], 'O Missing in KR-C5: the model keeps it out of both sums, coverage unchanged' );
$r = kri( array( 'pos' => null, 'pos_from' => null ), $curve, $ok );
kri_check( 'na' === kri_st( $r, 'O' ), 'O: no position and nothing failed = Not applicable' );

// MOMENTUM.
$r = kri( array( 'growth' => 2.5, 'trends' => 50 ), $curve, $ok );
kri_check( 'scored' === kri_st( $r, 'M' ) && 50 === kri_v( $r, 'M' ), 'M: growth 2.5 scores 50 (growth first)' );
$r = kri( array( 'growth' => 9.0 ), $curve, $ok );
kri_check( 100 === kri_v( $r, 'M' ), 'M: growth capped at 100' );
$r = kri( array( 'growth' => null, 'trends' => 40 ), $curve, $ok );
kri_check( 'scored' === kri_st( $r, 'M' ) && 40 === kri_v( $r, 'M' ), 'M: Trends index when there is no growth' );
$r = kri( array( 'growth' => 0.0, 'trends' => null ), $curve, $ok );
kri_check( 'scored' === kri_st( $r, 'M' ) && 0 === kri_v( $r, 'M' ), 'M: growth of 0 or less with growth data = scored 0 (Fail)' );
$r = kri( array( 'growth' => -1.0, 'trends' => 30 ), $curve, $ok );
kri_check( 30 === kri_v( $r, 'M' ), 'M: Trends above 0 still scores when growth is 0 or less' );
$r = kri( array( 'growth' => null, 'trends' => 0 ), $curve, $ok );
kri_check( 'missing' === kri_st( $r, 'M' ), 'M: Trends 0 and no growth = Missing' );
$r = kri( array( 'growth' => null, 'trends' => null ), $curve, $ok );
kri_check( 'missing' === kri_st( $r, 'M' ), 'M: nothing = Missing' );
$r = kri( array( 'growth' => null, 'trends' => 80 ), $curve, array_merge( $ok, array( 'trends' => 'failed' ) ) );
kri_check( 'missing' === kri_st( $r, 'M' ), 'M: Trends failed this run = Missing, whatever the stored row says' );

// ENGAGEMENT, from the site curve at round(position).
$r = kri( array( 'pos' => 5.0, 'impr' => 200, 'clicks' => 10 ), $curve, $ok ); // ctr 0.05 / expected 0.05.
kri_check( 'scored' === kri_st( $r, 'E' ) && 100 === kri_v( $r, 'E' ), 'E: a click rate equal to the curve scores 100' );
$r = kri( array( 'pos' => 5.0, 'impr' => 200, 'clicks' => 5 ), $curve, $ok );
kri_check( 50 === kri_v( $r, 'E' ), 'E: half the curve scores 50' );
$r = kri( array( 'pos' => 5.0, 'impr' => 200, 'clicks' => 40 ), $curve, $ok );
kri_check( 100 === kri_v( $r, 'E' ), 'E: capped at 100' );
$r = kri( array( 'pos' => 5.4, 'impr' => 100, 'clicks' => 5 ), $curve, $ok ); // rounds to 5.
kri_check( 100 === kri_v( $r, 'E' ), 'E: bucket is round(position), 5.4 reads the 5 value' );
$r = kri( array( 'pos' => 5.5, 'impr' => 100, 'clicks' => 3 ), $curve, $ok ); // rounds to 6 (0.05), 3% / 5% = 60.
kri_check( 60 === kri_v( $r, 'E' ), 'E: 5.5 reads the 6 value' );
$r = kri( array( 'pos' => 5.0, 'impr' => 200, 'clicks' => 0 ), $curve, $ok );
kri_check( 'scored' === kri_st( $r, 'E' ) && 0 === kri_v( $r, 'E' ), 'E: zero clicks with impressions = scored 0 (Fail)' );
$r = kri( array( 'pos' => 5.0, 'impr' => 0, 'clicks' => 0 ), $curve, $ok );
kri_check( 'na' === kri_st( $r, 'E' ), 'E: zero impressions = Not applicable' );
$r = kri( array( 'pos' => 5.0, 'impr' => null, 'clicks' => null ), $curve, $ok );
kri_check( 'missing' === kri_st( $r, 'E' ), 'E (R6): GSC connected, impressions null = Missing' );
$r = kri( array( 'pos' => 5.0, 'impr' => 200, 'clicks' => 10 ), $curve, $off );
kri_check( 'missing' === kri_st( $r, 'E' ), 'E: GSC not connected = Missing' );
$r = kri( array( 'pos' => 5.0, 'impr' => 200, 'clicks' => 10 ), $curve, $fail );
kri_check( 'missing' === kri_st( $r, 'E' ), 'E: GSC failed this run = Missing' );
$r = kri( array( 'pos' => 12.0, 'impr' => 200, 'clicks' => 10 ), $curve, $ok ); // curve value at 12 is 0.0.
kri_check( 'missing' === kri_st( $r, 'E' ), 'E (F11): a zero curve value is Missing, not a fail and not a divide by zero' );
$r = kri( array( 'pos' => 13.0, 'impr' => 200, 'clicks' => 10 ), $curve, $ok ); // no value at 13.
kri_check( 'missing' === kri_st( $r, 'E' ), 'E (F11): an absent curve value is Missing' );
$r = kri( array( 'pos' => 5.0, 'impr' => 200, 'clicks' => 10, 'curve' => array() ), $curve, $ok );
kri_check( 'missing' === kri_st( $r, 'E' ), 'E: an empty curve is Missing' );
$r = kri( array( 'pos' => 25.0, 'impr' => 200, 'clicks' => 10 ), $curve, $ok ); // beyond the curve (1 to 20).
kri_check( 'missing' === kri_st( $r, 'E' ) && 'KR-C4' === $r['cohort'], 'E: a position beyond the curve is Missing' );
$r = kri( array( 'pos' => null, 'impr' => 200, 'clicks' => 10 ), $curve, $ok );
kri_check( 'na' === kri_st( $r, 'E' ), 'E: not ranking is Not applicable (KR-C5)' );
$r = kri( array( 'pos' => 5.0, 'impr' => 200, 'clicks' => null ), $curve, $ok );
kri_check( 'missing' === kri_st( $r, 'E' ), 'E: clicks null = Missing' );

// IMPOSSIBLE CLICKS: rejected with a reason; the other measurements of the keyword stay.
$r = kri( array( 'pos' => 5.0, 'impr' => 100, 'clicks' => 101, 'volume' => 200.0 ), $curve, $ok );
kri_check( 'missing' === kri_st( $r, 'E' ), 'clicks above impressions: engagement is Missing' );
kri_check( 'scored' === kri_st( $r, 'D' ) && insightweb_si_score_demand( 100, 200 ) === kri_v( $r, 'D' ), 'clicks above impressions: demand still uses the impressions' );
kri_check( 'scored' === kri_st( $r, 'O' ), 'clicks above impressions: opportunity stays' );
kri_check( array( array( 'field' => 'clicks28', 'reason' => 'clicks_gt_impr', 'source' => 'search_console' ) ) === $r['rejected'], 'clicks above impressions: rejected with its reason' );
$r = kri( array( 'pos' => 5.0, 'impr' => 100, 'clicks' => 100 ), $curve, $ok );
kri_check( 'scored' === kri_st( $r, 'E' ) && array() === $r['rejected'], 'clicks equal to impressions are possible' );
$r = kri( array( 'pos' => 5.0, 'impr' => 100, 'clicks' => -1 ), $curve, $ok );
kri_check( 'missing' === kri_st( $r, 'E' ) && 'clicks_negative' === $r['rejected'][0]['reason'], 'negative clicks are rejected' );
$r = kri( array( 'pos' => 5.0, 'impr' => null, 'clicks' => 4 ), $curve, $ok );
kri_check( array() === $r['rejected'], 'no impressions to compare with: clicks are not called impossible' );

// The cohort comes from the unrounded position.
kri_check( 'KR-C2' === kri( array( 'pos' => 3.04 ), $curve, $ok )['cohort'] && 'KR-C1' === kri( array( 'pos' => 3.0 ), $curve, $ok )['cohort'], 'cohort from the unrounded position' );

// AVAILABILITY MAP (F10): built from the existing source states (rec-sources.php) and the run's facts.
$st = array(
	'gsc'    => array( 'state' => 'ok', 'fresh' => true ),
	'rising' => array( 'state' => 'ok', 'fresh' => true ),
);
$a = insightweb_si_kr_availability( $st, array( 'trends_problem' => '', 'trends_rows' => true, 'volume_rows' => true ) );
kri_check( 'connected' === $a['gsc'] && 'ok' === $a['trends'] && true === $a['volume'] && 'ok' === $a['live'], 'availability: everything fine' );
foreach ( array( 'not_installed', 'off', 'not_connected' ) as $s ) {
	$a = insightweb_si_kr_availability( array( 'gsc' => array( 'state' => $s, 'fresh' => true ) ), array() );
	kri_check( 'not_connected' === $a['gsc'], "availability: GSC {$s} is not connected" );
}
$a = insightweb_si_kr_availability( array( 'gsc' => array( 'state' => 'failed', 'fresh' => false ) ), array() );
kri_check( 'failed' === $a['gsc'], 'availability: a failed GSC run is failed' );
$a = insightweb_si_kr_availability( array( 'gsc' => array( 'state' => 'no_data', 'fresh' => true ) ), array() );
kri_check( 'connected' === $a['gsc'], 'availability: connected with no rows yet stays connected (the rows are then null, R6)' );
$a = insightweb_si_kr_availability( array(), array() );
kri_check( 'not_connected' === $a['gsc'], 'availability: no state at all is not connected' );
$a = insightweb_si_kr_availability( $st, array( 'trends_problem' => 'HTTP 429' ) );
kri_check( 'failed' === $a['trends'], 'availability: a Trends run problem is failed' );
$a = insightweb_si_kr_availability( $st, array( 'trends_rows' => false ) );
kri_check( 'none' === $a['trends'], 'availability: no Trends rows is none' );
$a = insightweb_si_kr_availability( $st, array( 'live_problem' => 'timeout' ) );
kri_check( 'failed' === $a['live'], 'availability: a live-position run problem is a failed live check' );

// END TO END against the oracle's hand fixtures: raw inputs, through the states, into the model.
$file  = __DIR__ . '/fixtures/kr-oracle-hand-cells.json';
$cells = is_file( $file ) ? ( json_decode( (string) file_get_contents( $file ), true )['cells'] ?? array() ) : array();
kri_check( count( $cells ) >= 50, 'the oracle fixture file holds its cells (' . count( $cells ) . ')' );
$num = static function ( $v ) {
	return is_int( $v ) || is_float( $v ) ? $v : null; // the harness writes "failed" for a source that failed: not a number.
};
$diff = 0;
foreach ( $cells as $c ) {
	$k    = $c['kw'];
	$pos  = $num( $k['pos28'] ?? null );
	$pos  = null !== $pos ? (float) $pos : ( null !== $num( $k['live_pos'] ?? null ) ? (float) $k['live_pos'] : null );
	$pos  = null !== $pos && $pos <= 0 ? null : $pos;
	$crv  = array();
	foreach ( (array) $c['curve'] as $b => $v ) {
		$crv[ (int) $b ] = (float) $v;
	}
	$in   = array(
		'pos'    => $pos,
		// The oracle says only that "the position source" failed; here that is the live check, which a Search Console position never depends on.
		'pos_from' => null === $pos ? null : ( 'failed' === ( $k['position_source'] ?? 'ok' ) ? 'live' : ( null !== $num( $k['pos28'] ?? null ) ? 'search_console' : 'live' ) ),
		'impr'   => $num( $k['impr28'] ?? null ),
		'clicks' => $num( $k['clicks28'] ?? null ),
		'growth' => null !== $num( $k['growth'] ?? null ) ? (float) $k['growth'] : null,
		'trends' => $num( $k['trends'] ?? null ),
		'volume' => null !== $c['volume_28d'] ? (float) $c['volume_28d'] : null,
		'curve'  => $crv,
		'avail'  => array(
			'gsc'        => $c['site_gsc'],
			'live'       => 'failed' === ( $k['position_source'] ?? 'ok' ) ? 'failed' : 'ok',
			'trends'     => 'failed' === ( $k['trends'] ?? null ) ? 'failed' : 'ok',
		),
	);
	$sig  = insightweb_si_kr_signals( $in );
	$m    = insightweb_si_kr_model( $pos, $sig['signals'], 55 );
	$e    = $c['expected'];
	$bad  = array();
	if ( 'KR-' . $e['cohort'] !== $m['cohort'] ) {
		$bad[] = 'cohort';
	}
	foreach ( array( 'D', 'O', 'M', 'E' ) as $key ) {
		$want = 'pass' === $e['states'][ $key ] || 'fail' === $e['states'][ $key ] ? 'scored' : $e['states'][ $key ];
		if ( $m['states'][ $key ] !== $want ) {
			$bad[] = "state {$key} {$m['states'][$key]} vs {$want}";
		} elseif ( 'scored' === $want && $m['sub'][ $key ] !== $e['sub'][ $key ] ) {
			$bad[] = "sub {$key} {$m['sub'][$key]} vs {$e['sub'][$key]}";
		}
	}
	$want_status = $e['status'];
	if ( $m['status'] !== $want_status ) {
		$bad[] = "status {$m['status']} vs {$want_status}";
	}
	if ( abs( $m['coverage'] - $e['coverage'] ) > 1e-9 ) {
		$bad[] = 'coverage';
	}
	if ( $m['score'] !== $e['score'] ) {
		$bad[] = 'score ' . var_export( $m['score'], true ) . ' vs ' . var_export( $e['score'], true );
	}
	if ( $m['at_floor'] !== (bool) $e['at_floor'] ) {
		$bad[] = 'at_floor';
	}
	$rej = array();
	foreach ( (array) ( $e['rejected'] ?? array() ) as $x ) {
		if ( 'clicks28' === $x['field'] ) {
			$rej[] = $x;
		}
	}
	$got = array_values( array_map( fn( $x ) => array( 'field' => $x['field'], 'reason' => $x['reason'], 'source' => $x['source'] ), $sig['rejected'] ) );
	if ( $got !== $rej ) {
		$bad[] = 'rejected clicks';
	}
	if ( $bad ) {
		++$diff;
		echo 'DIFF ' . $c['file'] . ' ' . $c['id'] . ': ' . implode( '; ', $bad ) . "\n";
	}
	kri_check( ! $bad, 'oracle cell ' . $c['file'] . ' ' . $c['id'] );
}
echo 'oracle cells compared: ' . count( $cells ) . ", differing: {$diff}\n";

echo $GLOBALS['kri_fail'] ? "kr-input-states: {$GLOBALS['kri_fail']} FAIL, {$GLOBALS['kri_ok']} ok\n" : "kr-input-states: ok={$GLOBALS['kri_ok']} FAIL=0\n";
exit( $GLOBALS['kri_fail'] ? 1 : 0 );
