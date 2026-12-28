<?php
/**
 * Unit tests for B10 device-split click curve, B11 brandedClassification storage/read,
 * and O9 Phase 3b recheck scheduling/cap/sitemap helpers (no WordPress runtime required).
 */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}
if ( ! defined( 'DAY_IN_SECONDS' ) ) {
	define( 'DAY_IN_SECONDS', 86400 );
}
if ( ! defined( 'MINUTE_IN_SECONDS' ) ) {
	define( 'MINUTE_IN_SECONDS', 60 );
}
if ( ! function_exists( 'add_action' ) ) {
	function add_action() {}
}
if ( ! function_exists( 'add_filter' ) ) {
	function add_filter() {}
}
if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( $h, $v = null ) {
		return $v;
	}
}
if ( ! function_exists( '__' ) ) {
	function __( $s, $d = '' ) {
		return $s;
	}
}

$GLOBALS['b10_opts'] = array();
if ( ! function_exists( 'update_option' ) ) {
	function update_option( $k, $v, $autoload = null ) {
		$GLOBALS['b10_opts'][ $k ] = array( 'v' => $v, 'autoload' => $autoload );
		return true;
	}
}
if ( ! function_exists( 'get_option' ) ) {
	function get_option( $k, $default = false ) {
		return isset( $GLOBALS['b10_opts'][ $k ] ) ? $GLOBALS['b10_opts'][ $k ]['v'] : $default;
	}
}

require_once dirname( __DIR__ ) . '/includes/functions/compute.php';
require_once dirname( __DIR__ ) . '/includes/functions/index-coverage.php';
require_once dirname( __DIR__ ) . '/includes/integrations/search-console.php';

$pass = 0;
$fail = 0;
function b_ok( bool $cond, string $name ): void {
	global $pass, $fail;
	if ( $cond ) {
		++$pass;
		echo "ok   $name\n";
	} else {
		++$fail;
		echo "FAIL $name\n";
	}
}

// B10 device-split click curve.
$rows = array();
for ( $i = 0; $i < 5; $i++ ) {
	$rows[] = array( 3.0, 2, 10, 0, 'desktop' ); // 0.20
	$rows[] = array( 3.0, 1, 10, 0, 'mobile' );  // 0.10
}
$rows[] = array( 3.0, 9, 10, 1, 'desktop' ); // brand term: must be excluded
$rows[] = array( 3.0, 3, 10, 0, 'tablet' );  // only 1 row (<5): must stay empty
$rows[] = array( 3.0, 1, 10, 0, 'smartwatch' ); // unknown device: ignored

$dev = insightweb_si_ctr_curve_by_device( $rows, 5 );
b_ok( abs( ( $dev['desktop'][3] ?? -1 ) - 0.20 ) < 0.0001, 'B10 desktop median excludes brand row' );
b_ok( abs( ( $dev['mobile'][3] ?? -1 ) - 0.10 ) < 0.0001, 'B10 mobile median computed separately from desktop' );
b_ok( empty( $dev['tablet'] ), 'B10 tablet stays empty below min_n=5 (no pooling)' );

// B11 brandedClassification store & get (non-autoloaded).
$stored = insightweb_si_gsc_store_branded(
	array(
		'BRANDED'     => array( 'clicks' => 12, 'impressions' => 100 ),
		'NON_BRANDED' => array( 'clicks' => 30, 'impressions' => 500 ),
	),
	'2026-11-29',
	'2026-12-26'
);
b_ok( true === $stored, 'B11 store returns true' );
b_ok( false === $GLOBALS['b10_opts'][ INSIGHTWEB_SI_GSC_BRANDED_OPT ]['autoload'], 'B11 option stored non-autoloaded' );
$got = insightweb_si_gsc_get_branded();
b_ok( '2026-11-29' === $got['start'] && 12 === ( $got['totals']['BRANDED']['clicks'] ?? 0 ), 'B11 get returns stored date range and totals' );

// O9 Phase 3b recheck schedule, sample cap, sitemap membership.
$meta = insightweb_index_recheck_schedule_meta( 'grp-1', '2026-12-01' );
b_ok( '2026-12-08' === $meta['day_7'] && '2026-12-22' === $meta['day_21'], 'O9 3b computes exact day-7 and day-21 dates' );
$bad_meta = insightweb_index_recheck_schedule_meta( 'grp-1', 'not-a-date' );
b_ok( '' === $bad_meta['day_7'] && '' === $bad_meta['day_21'], 'O9 3b handles invalid action date cleanly' );

$many = array();
for ( $i = 0; $i < 250; $i++ ) {
	$many[] = "/p-$i/";
}
$many[] = '/p-0/'; // duplicate
$sample = insightweb_index_recheck_sample( $many, 300 );
b_ok( 200 === count( $sample ) && '/p-0/' === $sample[0] && '/p-199/' === $sample[199], 'O9 3b caps sample at 200 unique pages preserving caller order' );

b_ok( true === insightweb_index_url_in_sitemap( 'https://example.com/Services/', array( 'https://example.com/services' ) ), 'O9 3b sitemap check matches normalized path' );
b_ok( false === insightweb_index_url_in_sitemap( '/missing/', array( 'https://example.com/services/' ) ), 'O9 3b sitemap check returns false when absent' );

echo "\nTotal: $pass passed, $fail failed\n";
exit( $fail > 0 ? 1 : 0 );
