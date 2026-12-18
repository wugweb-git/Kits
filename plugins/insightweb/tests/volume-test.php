<?php
/**
 * The one volume helper (Keyword Rank G2, the owner's F5 ruling), pure: insightweb_si_volume_28d() in
 * includes/functions/volume.php, and the content-gap feed rows built from it (insightweb_rec_shape_gaps()).
 *
 * The ruling: only Keyword Planner and Glimpse give a volume; the newest dated figure wins; on the same date Keyword
 * Planner wins; an undated figure is left out; a monthly figure becomes 28 days as monthly × 28 ÷ the days in that
 * figure's own month. Bing is not a volume. There is no cut-off by age, and no figure gives null, never 0.
 *
 * Usage: php plugins/insightweb/tests/volume-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}
if ( ! defined( 'DAY_IN_SECONDS' ) ) {
	define( 'DAY_IN_SECONDS', 86400 );
}
require_once __DIR__ . '/../includes/functions/volume.php';
require_once __DIR__ . '/../includes/functions/rec-sources.php';

$GLOBALS['iw_fail'] = $GLOBALS['iw_fail'] ?? 0;

/** One check: prints ok or FAIL, counts failures. */
function vol_check( bool $ok, string $what ): void {
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n";
	if ( ! $ok ) {
		++$GLOBALS['iw_fail'];
	}
}

/** An observation row as the readers pass it: src, d (Y-m-d or empty), value. */
function vol_obs( string $src, ?string $d, ?float $value ): array {
	return array( 'src' => $src, 'd' => $d, 'value' => $value );
}

/* ---------- The helper ---------- */

// Keyword Planner wins a same-date tie, whatever the order of the rows.
$tie = insightweb_si_volume_28d( array( vol_obs( 'glimpse', '2026-11-01', 300.0 ), vol_obs( 'kp', '2026-11-01', 450.0 ) ) );
vol_check( is_array( $tie ) && 'kp' === $tie['source'] && 450.0 === $tie['monthly'] && 420.0 === round( $tie['volume_28d'], 1 ), 'same date: Keyword Planner wins the tie (450 ÷ 30 × 28 = 420)' );
$tie_rev = insightweb_si_volume_28d( array( vol_obs( 'kp', '2026-11-01', 450.0 ), vol_obs( 'glimpse', '2026-11-01', 300.0 ) ) );
vol_check( is_array( $tie_rev ) && 'kp' === $tie_rev['source'] && 450.0 === $tie_rev['monthly'], 'same date, rows the other way round: Keyword Planner still wins' );

// A newer Glimpse month beats an older Keyword Planner month.
$newer = insightweb_si_volume_28d( array( vol_obs( 'kp', '2026-10-01', 900.0 ), vol_obs( 'glimpse', '2026-11-01', 3000.0 ) ) );
vol_check( is_array( $newer ) && 'glimpse' === $newer['source'] && '2026-11-01' === $newer['date'] && 2800.0 === round( $newer['volume_28d'], 1 ), 'newer Glimpse beats older Keyword Planner (3,000 ÷ 30 × 28 = 2,800)' );

// Undated figures are left out: alone they give null; beside a dated figure they never win.
vol_check( null === insightweb_si_volume_28d( array( vol_obs( 'kp', '', 9000.0 ) ) ), 'undated (empty date) Keyword Planner figure alone: null' );
vol_check( null === insightweb_si_volume_28d( array( vol_obs( 'glimpse', null, 9000.0 ) ) ), 'undated (null date) Glimpse figure alone: null' );
$undated_beside = insightweb_si_volume_28d( array( vol_obs( 'kp', '2026-10-01', 600.0 ), vol_obs( 'glimpse', '', 9999.0 ) ) );
vol_check( is_array( $undated_beside ) && 'kp' === $undated_beside['source'] && '2026-10-01' === $undated_beside['date'] && 600.0 === $undated_beside['monthly'], 'undated Glimpse figure does not win over a dated Keyword Planner figure' );
vol_check( null === insightweb_si_volume_28d( array( vol_obs( 'kp', 'not-a-date', 900.0 ) ) ), 'a date that is not a date is treated as undated: null' );

// Days in the figure's own month: 28 ÷ 31, 28 ÷ 30, 28 ÷ 28 and 28 ÷ 29 (leap February).
vol_check( 280.0 === round( insightweb_si_volume_28d( array( vol_obs( 'kp', '2026-03-01', 310.0 ) ) )['volume_28d'], 1 ), 'March (31 days): 310 × 28 ÷ 31 = 280' );
vol_check( 280.0 === round( insightweb_si_volume_28d( array( vol_obs( 'kp', '2026-04-01', 300.0 ) ) )['volume_28d'], 1 ), 'April (30 days): 300 × 28 ÷ 30 = 280' );
vol_check( 280.0 === round( insightweb_si_volume_28d( array( vol_obs( 'glimpse', '2026-02-01', 280.0 ) ) )['volume_28d'], 1 ), 'February 2026 (28 days): 280 × 28 ÷ 28 = 280' );
vol_check( 280.0 === round( insightweb_si_volume_28d( array( vol_obs( 'kp', '2028-02-01', 290.0 ) ) )['volume_28d'], 1 ), 'February 2028 (29 days, leap year): 290 × 28 ÷ 29 = 280' );
vol_check( 280.0 === round( insightweb_si_volume_28d( array( vol_obs( 'kp', '2026-11-15', 300.0 ) ) )['volume_28d'], 1 ), 'a figure dated mid-month uses that month: 300 × 28 ÷ 30 = 280' );

// No figure gives null, never 0; a measured zero is a figure (0).
vol_check( null === insightweb_si_volume_28d( array() ), 'no observations: null, not 0' );
vol_check( null === insightweb_si_volume_28d( array( vol_obs( 'kp', '2026-11-01', null ) ) ), 'a Keyword Planner row with no value: null' );
$zero = insightweb_si_volume_28d( array( vol_obs( 'kp', '2026-11-01', 0.0 ) ) );
vol_check( is_array( $zero ) && 0.0 === $zero['volume_28d'] && 'kp' === $zero['source'], 'a measured zero is a figure: 0 from Keyword Planner, not null' );

// Bing rows are ignored, whatever their date or size.
vol_check( null === insightweb_si_volume_28d( array( vol_obs( 'bing', '2026-12-01', 999.0 ) ) ), 'Bing alone: null (Bing is not a volume)' );
$with_bing = insightweb_si_volume_28d( array( vol_obs( 'bing', '2026-12-06', 999.0 ), vol_obs( 'kp', '2026-10-01', 300.0 ) ) );
vol_check( is_array( $with_bing ) && 'kp' === $with_bing['source'] && '2026-10-01' === $with_bing['date'], 'Bing newer than Keyword Planner is passed over' );

// No cut-off by age: a figure 100 days old is used.
$old = insightweb_si_volume_28d( array( vol_obs( 'kp', '2026-08-01', 900.0 ) ) );
vol_check( is_array( $old ) && 'kp' === $old['source'] && '2026-08-01' === $old['date'] && 812.9 === round( $old['volume_28d'], 1 ), 'a figure from August (100 days before 7 Dec) is still used: 900 × 28 ÷ 31 = 812.9' );

/* ---------- The gap feed rows built from the helper ---------- */

$gaps = array();
foreach ( range( 1, 10 ) as $id ) {
	$gaps[] = array( 'id' => $id, 'label' => 'gap ' . $id, 'impr28' => 100, 'pos28' => null, 'action' => '', 'status' => 'gap' );
}
$monthly = array(
	1  => array( array( 'src' => 'kp', 'd' => '2026-11-01', 'value' => 600.0 ), array( 'src' => 'glimpse', 'd' => '2026-11-01', 'value' => 300.0 ) ),  // same date: Keyword Planner, 560
	2  => array( array( 'src' => 'kp', 'd' => '2026-10-01', 'value' => 900.0 ), array( 'src' => 'glimpse', 'd' => '2026-11-01', 'value' => 3000.0 ) ), // newer Glimpse: 2,800
	3  => array( array( 'src' => 'kp', 'd' => '', 'value' => 9000.0 ) ),                                                    // undated only: null
	4  => array( array( 'src' => 'kp', 'd' => '2026-11-01', 'value' => 0.0 ) ),                                             // a measured zero: 0
	6  => array( array( 'src' => 'kp', 'd' => '2026-08-01', 'value' => 900.0 ) ),                                           // 100 days old: 812.9
	7  => array( array( 'src' => 'kp', 'd' => '2026-03-01', 'value' => 310.0 ) ),                                           // March: 280
	8  => array( array( 'src' => 'glimpse', 'd' => '2026-02-01', 'value' => 280.0 ) ),                                      // February 2026: 280
	9  => array( array( 'src' => 'kp', 'd' => '2028-02-01', 'value' => 290.0 ) ),                                           // leap February: 280
	10 => array( array( 'src' => 'bing', 'd' => '2026-12-06', 'value' => 999.0 ) ),                                         // Bing only: null
);
$rows = insightweb_rec_shape_gaps( $gaps, $monthly );
vol_check( 10 === count( $rows ), 'gap feed: one row per gap, none dropped' );
vol_check( 560.0 === $rows[0]['volume_28d'] && 'kp' === $rows[0]['volume_source'], 'gap feed, same date: volume 560, source kp' );
vol_check( 2800.0 === $rows[1]['volume_28d'] && 'glimpse' === $rows[1]['volume_source'], 'gap feed, newer Glimpse: volume 2,800, source glimpse' );
vol_check( null === $rows[2]['volume_28d'] && ! array_key_exists( 'volume_source', $rows[2] ), 'gap feed, undated only: volume null, no source key (Investigate)' );
vol_check( 0.0 === $rows[3]['volume_28d'] && 'kp' === $rows[3]['volume_source'], 'gap feed, measured zero: volume 0 from kp' );
vol_check( null === $rows[4]['volume_28d'] && ! array_key_exists( 'volume_source', $rows[4] ), 'gap feed, no figure for gap 5: volume null' );
vol_check( 812.9 === $rows[5]['volume_28d'] && 'kp' === $rows[5]['volume_source'], 'gap feed, 100-day-old figure: volume 812.9, source kp' );
vol_check( 280.0 === $rows[6]['volume_28d'] && 'kp' === $rows[6]['volume_source'], 'gap feed, March: volume 280' );
vol_check( 280.0 === $rows[7]['volume_28d'] && 'glimpse' === $rows[7]['volume_source'], 'gap feed, February 2026: volume 280' );
vol_check( 280.0 === $rows[8]['volume_28d'] && 'kp' === $rows[8]['volume_source'], 'gap feed, leap February 2028: volume 280' );
vol_check( null === $rows[9]['volume_28d'] && ! array_key_exists( 'volume_source', $rows[9] ), 'gap feed, Bing only: volume null (Bing is not a volume)' );

echo $GLOBALS['iw_fail'] ? $GLOBALS['iw_fail'] . " failed\n" : "all ok\n";
if ( basename( __FILE__ ) === basename( (string) ( $_SERVER['SCRIPT_FILENAME'] ?? '' ) ) ) {
	exit( $GLOBALS['iw_fail'] ? 1 : 0 );
}
