<?php
/**
 * Tests (no WordPress) for how PageSpeed figures roll up into monthly rows (includes/core/sources.php,
 * includes/db/retention.php): every figure PageSpeed stores (lab score, LCP, TBT, CLS, Chrome's page figures field-* and
 * the site's figures site-*, for mobile and desktop, and the flag) keeps its last value; none is summed. The figure
 * names come from insightweb_si_psi_figures() itself, so a figure added there later and not listed fails here.
 *
 * Usage: php plugins/insightweb/tests/psi-rollup-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
$GLOBALS['F'] = array();
function __( $s ) { return $s; }
function add_action() {}
function add_filter( $t, $cb ) { $GLOBALS['F'][ $t ][] = $cb; }
function apply_filters( $t, $v, ...$a ) { foreach ( $GLOBALS['F'][ $t ] ?? array() as $cb ) { $v = $cb( $v, ...$a ); } return $v; }
require dirname( __DIR__ ) . '/includes/core/sources.php';
require dirname( __DIR__ ) . '/includes/integrations/pagespeed.php';
require dirname( __DIR__ ) . '/includes/db/retention.php';

$fail = 0;
function chk( $ok, $what ) { global $fail; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n"; if ( ! $ok ) { ++$fail; } }

$crux = array(
	'metrics' => array(
		'LARGEST_CONTENTFUL_PAINT_MS'    => array( 'percentile' => 2100 ),
		'INTERACTION_TO_NEXT_PAINT'      => array( 'percentile' => 180 ),
		'CUMULATIVE_LAYOUT_SHIFT_SCORE'  => array( 'percentile' => 5 ),
	),
);
$resp = array(
	'lighthouseResult'        => array(
		'categories' => array( 'performance' => array( 'score' => 0.9 ) ),
		'audits'     => array(
			'largest-contentful-paint'  => array( 'numericValue' => 2500 ),
			'total-blocking-time'       => array( 'numericValue' => 100 ),
			'cumulative-layout-shift'   => array( 'numericValue' => 0.02 ),
		),
	),
	'loadingExperience'       => $crux,
	'originLoadingExperience' => $crux,
);
$fig = insightweb_si_psi_figures( $resp );
chk( 10 === count( $fig ), 'PageSpeed gives 10 figures per call (4 lab, 3 page, 3 site): ' . implode( ', ', array_keys( $fig ) ) );
foreach ( array( 'mobile', 'desktop' ) as $strategy ) {
	foreach ( array_keys( $fig ) as $m ) {
		chk( 'last' === insightweb_si_metric_kind( 'psi', $m . '-' . $strategy ), "psi:{$m}-{$strategy} keeps its last value" );
	}
}
chk( 'last' === insightweb_si_metric_kind( 'psi', 'flag' ), 'psi:flag keeps its last value' );
chk( 'sum' === insightweb_si_metric_kind( 'gsc', 'q' ), 'counts still sum (gsc:q)' );

echo $fail ? "\n{$fail} failed\n" : "\nall ok\n";
exit( $fail ? 1 : 0 );
