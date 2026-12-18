<?php
/**
 * Keyword Rank F11 in the recommendations (REC Engine, "Usual click rate by position", owner 18 Dec 2026): where the
 * site's curve has no value for the rounded position, the fixed table is the labelled fallback (confidence 0.7); where
 * the curve's value is exactly 0, the expected click rate is Missing: no fallback, the item goes to Investigate with no
 * impact figure. Covers the three callers: striking (position 5 term curve), low-ctr (page curve) and gap (position 5).
 *
 * 1. Absent curve value: the fixed table, labelled fallback, confidence 0.7 (as today), for all three callers.
 * 2. Curve value exactly 0: Missing, Investigate, impact null, baseline missing, no priority, never ranked.
 * 3. A positive curve value: unchanged (site curve, impact counted, ranked).
 * 4. Missing is never counted as 0: no impact figure, no fallback.
 *
 * Usage: php plugins/insightweb/tests/rec-usual-missing-test.php
 *
 * @package insightweb
 */

// The stand-ins and the engine are loaded by the engine test; its checks run first and its counter is shared.
require_once __DIR__ . '/rec-engine-test.php';

/* ---------- 1. Absent curve value: the labelled fallback ---------- */
$u_abs = insightweb_rec_usual( array( 3 => 0.20 ), 5.0 );
re_chk( 'fallback' === $u_abs['baseline'] && abs( $u_abs['rate'] - 0.06 ) < 0.0001, 'F11: no curve value at the rounded position: fixed table 6%, baseline fallback' );

$kw_abs = array( array( 'label' => 'absent curve term', 'impr' => 2000, 'clicks' => 10, 'pos' => 12.0 ) );
$b_abs  = insightweb_rec_build( $kw_abs, array(), array( 'from' => 8, 'term_curve' => array( 3 => 0.20 ) ) );
$s_abs  = $b_abs[ re_at( $b_abs, 'striking', 'absent curve term' ) ] ?? null;
re_chk( null !== $s_abs && 'fallback' === $s_abs['baseline'] && 0.7 === $s_abs['confidence'] && 'ranked' === $s_abs['place'] && abs( $s_abs['impact'] - 110.0 ) < 0.01,'F11 striking: absent curve value falls back, confidence 0.7, ranked' );

$pg_abs = array( '/absent-page' => array( 'clicks' => 10, 'impr' => 4000, 'pos' => 7.0 ) );
$b_pg   = insightweb_rec_build( array(), $pg_abs, array( 'page_curve' => array( 3 => 0.10 ) ) );
$l_abs  = $b_pg[ re_at( $b_pg, 'low-ctr', '/absent-page' ) ] ?? null;
re_chk( null !== $l_abs && 'fallback' === $l_abs['baseline'] && 0.7 === $l_abs['confidence'] && 'ranked' === $l_abs['place'], 'F11 low-ctr: absent page curve value falls back, confidence 0.7, ranked' );

$b_gap = insightweb_rec_build( array(), array(), array( 'term_curve' => array( 3 => 0.20 ), 'gaps' => array( array( 'target' => 'absent gap term', 'impr' => 300, 'volume28' => 900, 'pos' => null, 'has_page' => false ) ) ) );
$g_abs = $b_gap[ re_at( $b_gap, 'gap', 'absent gap term' ) ] ?? null;
re_chk( null !== $g_abs && 'fallback' === $g_abs['baseline'] && 0.7 === $g_abs['confidence'] && abs( $g_abs['impact'] - 54.0 ) < 0.01, 'F11 gap: absent curve value at position 5 falls back: 900 x 6% = 54, confidence 0.7' );

/* ---------- 2. Curve value exactly 0: Missing, Investigate ---------- */
$u_zero = insightweb_rec_usual( array( 5 => 0.0 ), 5.0 );
re_chk( null === $u_zero['rate'] && 'missing' === $u_zero['baseline'], 'F11: a curve value of exactly 0 gives rate null and baseline missing (no fallback)' );

$kw_z = array( array( 'label' => 'zero curve term', 'impr' => 2000, 'clicks' => 10, 'pos' => 12.0 ) );
$b_z  = insightweb_rec_build( $kw_z, array(), array( 'from' => 8, 'term_curve' => array( 5 => 0.0 ) ) );
$s_z  = $b_z[ re_at( $b_z, 'striking', 'zero curve term' ) ] ?? null;
re_chk( null !== $s_z && 'investigate' === $s_z['place'] && null === $s_z['impact'] && 'missing' === $s_z['baseline'], 'F11 striking: curve 0 at position 5 is Missing: Investigate, impact null, baseline missing' );
re_chk( null !== $s_z && null === $s_z['priority'] && 0 === count( array_filter( $b_z, fn( $it ) => 'ranked' === $it['place'] && 'striking' === $it['type'] ) ), 'F11 striking: Missing has no priority and is not in the ranked list' );

$pg_z = array( '/zero-page' => array( 'clicks' => 120, 'impr' => 4000, 'pos' => 3.0 ) );
$b_pz = insightweb_rec_build( array(), $pg_z, array( 'page_curve' => array( 3 => 0.0 ) ) );
$l_z  = $b_pz[ re_at( $b_pz, 'low-ctr', '/zero-page' ) ] ?? null;
re_chk( null !== $l_z && 'investigate' === $l_z['place'] && null === $l_z['impact'] && 'missing' === $l_z['baseline'] && null === $l_z['priority'], 'F11 low-ctr: page curve 0 at position 3 is Missing: Investigate, impact null, no priority' );

$b_gz = insightweb_rec_build( array(), array(), array( 'term_curve' => array( 5 => 0.0 ), 'gaps' => array( array( 'target' => 'zero gap term', 'impr' => 300, 'volume28' => 900, 'pos' => null, 'has_page' => false ) ) ) );
$g_z  = $b_gz[ re_at( $b_gz, 'gap', 'zero gap term' ) ] ?? null;
re_chk( null !== $g_z && 'investigate' === $g_z['place'] && null === $g_z['impact'] && 'missing' === $g_z['baseline'], 'F11 gap: curve 0 at position 5 is Missing: Investigate, impact null, not 900 x 0' );

/* ---------- 3. A positive curve value: unchanged ---------- */
$u_pos = insightweb_rec_usual( array( 5 => 0.06 ), 5.0 );
re_chk( 'site_curve' === $u_pos['baseline'] && abs( $u_pos['rate'] - 0.06 ) < 0.0001, 'F11: a positive curve value is the site curve, unchanged' );
$b_gp  = insightweb_rec_build( array(), array(), array( 'term_curve' => array( 5 => 0.06 ), 'gaps' => array( array( 'target' => 'site gap term', 'impr' => 300, 'volume28' => 900, 'pos' => null, 'has_page' => false ) ) ) );
$g_p   = $b_gp[ re_at( $b_gp, 'gap', 'site gap term' ) ] ?? null;
re_chk( null !== $g_p && 'ranked' === $g_p['place'] && 'site_curve' === $g_p['baseline'] && abs( $g_p['impact'] - 54.0 ) < 0.01, 'F11 gap: a positive curve value counts 900 x 6% = 54, ranked' );

/* ---------- 4. Missing is never 0 ---------- */
re_chk( null === $u_zero['rate'] && 0.0 !== $u_zero['rate'], 'F11: Missing is not a rate of 0' );
re_chk( null !== $s_z && null === $s_z['impact'], 'F11: a Missing striking item has no impact figure, not 0' );
re_chk( null !== $g_z && null === $g_z['impact'], 'F11: a Missing gap item has no impact figure, not 0' );

// Run directly: print the summary and exit. Required from tests/run.php: add the failures to its count.
echo $GLOBALS['re_fail'] ? $GLOBALS['re_fail'] . " failed\n" : "all ok\n";
if ( basename( __FILE__ ) === basename( (string) ( $_SERVER['SCRIPT_FILENAME'] ?? '' ) ) ) {
	exit( $GLOBALS['re_fail'] ? 1 : 0 );
}
