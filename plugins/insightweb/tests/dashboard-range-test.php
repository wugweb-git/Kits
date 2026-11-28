<?php
/**
 * The SEO Dashboard box's range (1, 7, 14, 28 days): allowed values only, 28 for anything else, and the totals per range
 * from stored daily rows (1 = the latest day with data; the change only against a fully stored earlier window).
 *
 * Usage: php plugins/insightweb/tests/dashboard-range-test.php
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) && 'cli' === PHP_SAPI ) {
	define( 'ABSPATH', __DIR__ . '/' );
}
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.Security.EscapeOutput, Universal.Files.SeparateFunctionsFromOO, Squiz.Commenting -- a command-line test with WordPress stubs.
function add_action() {}
require dirname( __DIR__ ) . '/includes/search-insights/dashboard.php';

$fails = 0;
$chk   = function ( $ok, $msg ) use ( &$fails ) {
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $msg . "\n";
	if ( ! $ok ) {
		++$fails;
	}
};

foreach ( array( 1, 7, 14, 28 ) as $r ) {
	$chk( insightweb_seo_dash_range( $r ) === $r && insightweb_seo_dash_range( (string) $r ) === $r, "range $r is allowed (int and string)" );
}
foreach ( array( null, '', 0, 2, 30, -7, '07x', '7.5', ' 7', '007', array( 7 ), 7.0, true, 'abc', '99' ) as $bad ) {
	$chk( 28 === insightweb_seo_dash_range( $bad ), 'bad input falls back to 28: ' . var_export( $bad, true ) );
}
$chk( 28 === INSIGHTWEB_SEO_DASH_DEFAULT, 'the default is 28' );

// 56 stored days ending 2026-11-26: day n back has clicks n+1 and impressions 10 * (n+1).
$daily = array();
$end   = new DateTimeImmutable( '2026-11-26', new DateTimeZone( 'UTC' ) );
for ( $n = 0; $n < 56; $n++ ) {
	$daily[ $end->modify( "-$n days" )->format( 'Y-m-d' ) ] = array( $n + 1, 10 * ( $n + 1 ) );
}
$sum = fn( $from, $to ) => array_sum( range( $from, $to ) );

$t = insightweb_seo_dash_totals( $daily, '2026-11-26', 1 );
$chk( 1 === $t['clicks'] && 10 === $t['impr'], '1 day = the latest day with data' );
$chk( 2 === $t['prev_clicks'] && 20 === $t['prev_impr'], '1 day: compared with the day before' );
$chk( 7 === count( $t['days'] ) && '2026-11-26' === array_key_last( $t['days'] ), '1 day: the chart still shows 7 days, newest last' );

foreach ( array( 7, 14, 28 ) as $r ) {
	$t = insightweb_seo_dash_totals( $daily, '2026-11-26', $r );
	$chk( $t['clicks'] === $sum( 1, $r ) && $t['impr'] === 10 * $sum( 1, $r ), "$r days: clicks and impressions summed" );
	$chk( $t['prev_clicks'] === $sum( $r + 1, 2 * $r ) && $t['prev_impr'] === 10 * $sum( $r + 1, 2 * $r ), "$r days: the window before" );
	$chk( count( $t['days'] ) === max( 7, $r ) && '2026-11-26' === array_key_last( $t['days'] ) && $t['days'][ $end->format( 'Y-m-d' ) ] === 1, "$r days: chart days" );
}

// Only 30 days stored: 28 days has no full window before, 7 and 14 do.
$short = array_slice( $daily, 0, 30, true );
$chk( null === insightweb_seo_dash_totals( $short, '2026-11-26', 28 )['prev_clicks'], '28 days with 30 stored: no change shown' );
$chk( null !== insightweb_seo_dash_totals( $short, '2026-11-26', 14 )['prev_clicks'], '14 days with 30 stored: change shown' );
$chk( 28 === count( insightweb_seo_dash_totals( $short, '2026-11-26', 28 )['days'] ), 'missing days chart as 0, never skipped' );

// A gap day counts as missing in the window before (no change), and 0 in the chart.
$gap = $daily;
unset( $gap['2026-11-06'], $gap['2026-11-15'] ); // 20 and 11 days back
$chk( null === insightweb_seo_dash_totals( $gap, '2026-11-26', 14 )['prev_clicks'], 'a gap in the earlier window: no change shown' );
$chk( insightweb_seo_dash_totals( $gap, '2026-11-26', 14 )['clicks'] === $sum( 1, 14 ) - 12, 'a gap in the window counts as nothing' );

// A bad range given to the totals behaves as 28.
$chk( insightweb_seo_dash_totals( $daily, '2026-11-26', 5 )['clicks'] === $sum( 1, 28 ), 'totals with a bad range use 28' );

exit( $fails ? 1 : 0 );
