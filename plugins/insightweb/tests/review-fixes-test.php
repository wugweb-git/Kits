<?php
/**
 * Direct regression tests for review fixes:
 * - 14.5.2 Rank Math inspector display present in admin/pages/recommendations.php
 * - B10 insightweb_si_ctr_curve_by_device_from_dims() never fabricates curves from aggregate rows
 * - O9 Phase 3b apply_states() reads 0-indexed tuple [bool, reason, fetched] and summary() uses before_indexed baseline
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/../' );
}
if ( ! defined( 'DAY_IN_SECONDS' ) ) {
	define( 'DAY_IN_SECONDS', 86400 );
}

require_once __DIR__ . '/../includes/functions/compute.php';
require_once __DIR__ . '/../includes/functions/index-queue.php';
require_once __DIR__ . '/../includes/functions/index-coverage.php';

$pass = 0;
$fail = 0;
$ok   = function ( bool $cond, string $label ) use ( &$pass, &$fail ) {
	if ( $cond ) {
		++$pass;
		echo "ok   $label\n";
	} else {
		++$fail;
		echo "FAIL $label\n";
	}
};

// 1. 14.5.2 Rank Math inspector display present.
$insp_src = (string) file_get_contents( __DIR__ . '/../admin/pages/recommendations.php' );
$ok( false !== strpos( $insp_src, 'Rank Math SEO Score:' ) && false !== strpos( $insp_src, 'insightweb_rec_rankmath_score_flag' ), '14.5.2 inspector displays Rank Math SEO Score and flag' );

// 2. B10 device CTR curve refuses aggregate-only input.
$empty = insightweb_si_ctr_curve_by_device_from_dims( 5, array() );
$ok( array() === $empty['desktop'] && array() === $empty['mobile'] && array() === $empty['tablet'], 'B10 returns empty curves without per-position samples' );

$pos_rows = array();
for ( $i = 0; $i < 5; $i++ ) {
	$pos_rows[] = array( 3.0, 2, 100, false, 'mobile' );
}
$real = insightweb_si_ctr_curve_by_device_from_dims( 5, $pos_rows );
$ok( isset( $real['mobile'][3] ) && abs( 0.02 - $real['mobile'][3] ) < 0.0001 && array() === $real['desktop'], 'B10 computes median curve from real per-position rows without pooling' );

// 3. O9 Phase 3b tuple parsing + before_indexed baseline.
$t0 = 1700000000;
$q  = array();
$q  = insightweb_index_recheck_enqueue( $q, '/a/', $t0, false );
$q  = insightweb_index_recheck_enqueue( $q, '/b/', $t0, true );
$q  = insightweb_index_recheck_enqueue( $q, '/c/', $t0, false );

$ok( false === $q['/a/']['before_indexed'] && true === $q['/b/']['before_indexed'], 'O9 enqueue stores before_indexed baseline' );

$applied = insightweb_index_recheck_apply_states(
	$q,
	array(
		'/a/' => array( true, 'Submitted and indexed', '2026-12-30' ),
		'/b/' => array( false, 'Crawled - currently not indexed', '2026-12-30' ),
		// /c/ intentionally absent -> error.
	),
	$t0 + 7 * DAY_IN_SECONDS
);
$ok( 'indexed' === $applied['/a/']['verdict'] && 'Submitted and indexed' === $applied['/a/']['reason'], 'O9 apply_states reads tuple[0]=true as indexed and preserves reason' );
$ok( 'not_indexed' === $applied['/b/']['verdict'], 'O9 apply_states reads tuple[0]=false as not_indexed' );
$ok( 'error' === $applied['/c/']['verdict'], 'O9 apply_states marks missing path as error' );

$sum = insightweb_index_recheck_summary( $applied, $t0 + 7 * DAY_IN_SECONDS );
$ok( 1 === $sum['before_indexed'] && 1 === $sum['indexed'] && 1 === $sum['not_indexed'] && 1 === $sum['errors'], 'O9 summary reports real before_indexed, indexed, not_indexed, and errors' );
$ok( 3 === $sum['total'], 'O9 summary total matches all entries' );

echo "\nTotal: $pass passed, $fail failed\n";
exit( $fail > 0 ? 1 : 0 );
