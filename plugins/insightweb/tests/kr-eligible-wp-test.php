<?php
/**
 * Keyword Rank G6 (owner F3), on a throwaway WordPress with InsightWeb active: the one eligibility rule on stored data.
 * The daily compute stores the model's result for a seed; the Recommendations read it back (insightweb_rec_keyword_rows) and the
 * striking rule leaves out, ranks or sends to Investigate by that one rule. Every keyword is named, before (the rule as it was:
 * the flat score, no floor on striking or focus-page) and after.
 *
 * RUN ON A THROWAWAY INSTALL ONLY: it deletes every keyword, observation, score and rising row.
 *   wp eval-file plugins/insightweb/tests/kr-eligible-wp-test.php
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
$yd = ( new DateTimeImmutable( 'today', wp_timezone() ) )->modify( '-1 day' )->format( 'Y-m-d' );
foreach ( array( $K, $O, $S, $R ) as $t ) {
	$wpdb->query( "DELETE FROM {$t}" );
}
delete_transient( 'insightweb_si_ctr_curve' );
$curve = array( 1 => 0.3, 6 => 0.05, 9 => 0.03, 12 => 0.02, 15 => 0.012, 19 => 0.006 );
set_transient( 'insightweb_si_ctr_curve', $curve, DAY_IN_SECONDS );
$GLOBALS['kr_t_avail'] = array( 'gsc' => 'connected', 'live' => 'ok', 'trends' => 'ok', 'volume' => true );
add_filter( 'insightweb_si_kr_availability', fn( $m ) => $GLOBALS['kr_t_avail'] ?? $m );

// name, impr, clicks, pos, trends, growth, volume, has page
$seed = array(
	array( 'eligible strong', 2000, 120, 9.0, 80, 2.0, 1500.0, true ),
	array( 'eligible mid', 900, 20, 15.0, 55, 0.5, 1200.0, true ),
	array( 'eligible no page', 700, 12, 14.0, 60, 1.0, 900.0, false ),
	array( 'below floor weak', 5, 0, 19.5, 2, -0.9, 10.0, true ), // few impressions, falling, little demand: scores under the floor
	array( 'below floor tiny', 5, 0, 19.5, 1, 0.0, 0.0, true ),
	array( 'weak but 60 impr', 60, 0, 19.5, 2, -0.9, 10.0, true ), // the daily read's 50-impression floor lets this one in; the model still scores it above the floor
);
$ids = array();
foreach ( $seed as $s ) {
	$wpdb->insert( $K, array( 'norm' => $s[0], 'label' => $s[0], 'status' => 'gap', 'roles' => INSIGHTWEB_SI_ROLE_SEARCHED, 'dismissed' => 0 ) );
	$id = (int) $wpdb->insert_id;
	$ids[ $s[0] ] = $id;
	insightweb_si_obs_put( $id, '', 'gsc', 'q', 'day', $yd, array( 'clicks' => $s[2], 'impr' => $s[1], 'pos' => $s[3] ) );
	if ( null !== $s[4] ) {
		insightweb_si_obs_put( $id, '', 'trends', 'index', 'day', $yd, array( 'value' => (float) $s[4] ) );
	}
	if ( null !== $s[5] ) {
		insightweb_si_rising_put( $s[0], 'trends_related', (float) $s[5], $yd, 'test' );
		$wpdb->query( $wpdb->prepare( "UPDATE {$R} SET kw_id = %d WHERE norm = %s", $id, insightweb_si_norm( $s[0] ) ) );
	}
	if ( null !== $s[6] ) {
		insightweb_si_obs_put( $id, '', 'kp', 'volume', 'month', '2026-11-01', array( 'value' => $s[6] ) );
	}
}
insightweb_si_compute();
$stored = array();
foreach ( (array) $wpdb->get_results( "SELECT k.label, s.* FROM {$S} s JOIN {$K} k ON k.id = s.kw_id", ARRAY_A ) as $r ) {
	$stored[ $r['label'] ] = $r;
}
$ok( count( $stored ) === count( $seed ), 'every seeded keyword has a stored row' );

// The decision per keyword, from the stored columns.
$dec = array();
foreach ( $seed as $s ) {
	$m            = insightweb_si_kr_from_columns( $stored[ $s[0] ] );
	$dec[ $s[0] ] = insightweb_si_kr_decision( $m );
	$flat         = insightweb_si_score( array( 'impr' => $s[1], 'clicks' => $s[2], 'pos' => $s[3], 'growth' => null !== $s[5] && $s[5] > 0 ? $s[5] : null, 'trends' => $s[4] ) )['score'];
	$winnable     = $s[3] > 3 && $s[3] <= 20;
	$before_use   = array(); // main: the flat score; no floor on focus-page
	if ( $s[7] && $winnable ) {
		$before_use[] = 'focus-page';
	}
	if ( ! $s[7] && $flat >= 55 && $s[3] > 20 ) {
		$before_use[] = 'write-page';
	}
	if ( ! $before_use && $flat < 55 && 0 === $s[1] ) {
		$before_use[] = 'exclude';
	}
	$after_use = insightweb_si_recommended_use( array( 'score' => (int) $stored[ $s[0] ]['score'], 'eligible' => 'eligible' === $dec[ $s[0] ], 'ned' => 'scored' !== $stored[ $s[0] ]['kr_status'], 'pos' => $s[3], 'has_page' => $s[7], 'impr' => $s[1] ) );
	echo 'info ' . str_pad( $s[0], 20 ) . ' stored ' . str_pad( (string) $stored[ $s[0] ]['score'], 3 ) . ' ' . str_pad( (string) $stored[ $s[0] ]['kr_status'], 8 ) . ' cov ' . str_pad( (string) $stored[ $s[0] ]['kr_coverage'], 6 ) . ' ' . str_pad( $dec[ $s[0] ], 11 ) . ' flat ' . str_pad( (string) $flat, 3 ) . ' | use before "' . implode( ',', $before_use ) . '" after "' . implode( ',', $after_use ) . "\"\n";
	$ok( ! $s[7] || ! $winnable || ( 'eligible' === $dec[ $s[0] ] ) === in_array( 'focus-page', $after_use, true ), $s[0] . ': focus-page after = eligible' );
}
$ok( 'eligible' === $dec['eligible strong'] && 'below_floor' === $dec['below floor weak'] && 'below_floor' === $dec['below floor tiny'], 'the seed holds eligible and below-floor keywords' );
$ok( in_array( 'focus-page', insightweb_si_recommended_use( array( 'score' => 52, 'pos' => 19.5, 'has_page' => true, 'impr' => 5 ) ), true ) === false, 'focus-page below the floor is no longer listed (score 52 with a page at position 19.5)' );

// The striking list. BEFORE: the rows without the model result (the rule as it was: no floor, the flat score shown).
// AFTER: the rows as the read gives them. min_impr 0 so that the low-impression terms are read at all; the daily list is shown below.
$from = 8;
$to   = 20;
$rows_after  = insightweb_rec_keyword_rows( $from, $to, 0 );
$ok( count( $rows_after ) === count( $seed ) && isset( $rows_after[0]['kr'] ), 'the read gives each term its stored model result' );
$rows_before = array_map( function ( $r ) { unset( $r['kr'] ); return $r; }, $rows_after );
$opt = function ( int $min ) use ( $curve, $from, $to ) {
	return array( 'term_curve' => $curve, 'from' => $from, 'to' => $to, 'min_impr' => $min, 'source_states' => array( 'search_console' => array( 'state' => 'ok', 'fresh' => true ) ) );
};
$strike = function ( array $rows, int $min = 0 ) use ( $opt ) {
	$out = array();
	foreach ( insightweb_rec_build( $rows, array(), $opt( $min ) ) as $i ) {
		if ( 'striking' === $i['type'] ) {
			$out[ $i['target'] ] = $i;
		}
	}
	return $out;
};
$show = function ( $i ) {
	return $i ? str_pad( $i['place'] . ' score ' . $i['score'] . ' prio ' . var_export( $i['priority'], true ), 38 ) : str_pad( 'not listed', 38 );
};
$b = $strike( $rows_before );
$a = $strike( $rows_after );
foreach ( $seed as $s ) {
	echo 'info striking ' . str_pad( $s[0], 20 ) . ' before ' . $show( $b[ $s[0] ] ?? null ) . ' after ' . $show( $a[ $s[0] ] ?? null ) . "\n";
	$d  = $dec[ $s[0] ];
	$ai = $a[ $s[0] ] ?? null;
	$ok( ( 'below_floor' === $d ) === ( null === $ai ), $s[0] . ': left out exactly when below the floor' );
	if ( $ai && 'eligible' === $d ) {
		$ok( (int) $ai['score'] === (int) $stored[ $s[0] ]['score'] && 'ranked' === $ai['place'], $s[0] . ': ranked, showing the stored model score' );
	}
}
$ok( count( $b ) === count( $seed ), 'before: every seeded term was listed (the old rule has no floor)' );
$da = $strike( $rows_after, 50 );
$db = $strike( $rows_before, 50 );
echo 'info daily list (50-impression floor) before: ' . implode( ' > ', array_keys( $db ) ) . "\n";
echo 'info daily list (50-impression floor) after:  ' . implode( ' > ', array_keys( $da ) ) . "\n";
$ok( array_keys( $da ) === array_keys( $db ), 'at the daily 50-impression floor the list is the same terms in the same order (every term read there scores at or above the floor)' );
foreach ( $da as $t => $i ) {
	$ok( 'ranked' === $i['place'], "daily list: {$t} is ranked" );
}

// A keyword synced after the last run has no stored model result: Investigate, not a score of 0 and not left out.
$wpdb->insert( $K, array( 'norm' => 'new unscored term', 'label' => 'new unscored term', 'status' => 'gap', 'roles' => INSIGHTWEB_SI_ROLE_SEARCHED, 'dismissed' => 0, 'impr28' => 400, 'clicks28' => 8, 'pos28' => 12.0 ) );
$rows2 = insightweb_rec_keyword_rows( $from, $to, 0 );
$new   = array_values( array_filter( $rows2, fn( $r ) => 'new unscored term' === $r['label'] ) );
$sk    = $strike( $rows2, 50 );
echo 'info striking new unscored term       after  ' . $show( $sk['new unscored term'] ?? null ) . "\n";
$ok( $new && 'no_score' === insightweb_si_kr_decision( $new[0]['kr'] ) && isset( $sk['new unscored term'] ) && 'investigate' === $sk['new unscored term']['place'] && null === $sk['new unscored term']['impact'] && 0 === $sk['new unscored term']['score'], 'a term with no stored result is listed under Investigate with no impact and no score' );

// Search Console failed on a later run: what the keywords still have (volume, Trends) keeps some of them scored, the rest lose their
// score. Every term lands where the one rule says, whichever way it went.
$GLOBALS['kr_t_avail'] = array( 'gsc' => 'failed', 'live' => 'failed', 'trends' => 'failed', 'volume' => false );
insightweb_si_compute();
$rows3 = insightweb_rec_keyword_rows( $from, $to, 0 );
$sk3   = $strike( $rows3, 0 );
$lines = array();
foreach ( $rows3 as $r ) {
	$d      = insightweb_si_kr_decision( $r['kr'] );
	$place  = isset( $sk3[ $r['label'] ] ) ? $sk3[ $r['label'] ]['place'] : 'left out';
	$want   = array( 'eligible' => 'ranked', 'below_floor' => 'left out', 'no_score' => 'investigate' )[ $d ];
	$lines[] = $r['label'] . ': ' . ( $r['kr']['status'] ?: 'no row' ) . '/' . $d . ' -> ' . $place;
	$ok( $place === $want, 'after a failed Search Console run, ' . $r['label'] . ' (' . $d . ') is ' . $want );
}
echo 'info after a failed Search Console run: ' . implode( ' | ', $lines ) . "\n";
$GLOBALS['kr_t_avail'] = null;

foreach ( array( $K, $O, $S, $R ) as $t ) {
	$wpdb->query( "DELETE FROM {$t}" );
}
echo $fail ? "$fail failed\n" : "all ok\n";
exit( $fail ? 1 : 0 );
