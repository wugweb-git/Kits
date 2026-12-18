<?php
/**
 * Content-gap volume from every stored source (bug 24), on a WordPress install: seeded Glimpse, Keyword Planner and Bing
 * rows, read by insightweb_rec_feed_gaps(), and the items insightweb_rec_build() makes from them.
 *
 * RUN ON A THROWAWAY INSTALL ONLY. It writes keyword rows and obs rows whose labels start with "gv-". Do not run it on a
 * site with data you keep, and not on staging or production:
 *   wp --path=/path/to/throwaway eval-file plugins/insightweb/tests/gap-volume-wp-test.php
 *
 * It proves, under the owner's F5 ruling (the one helper, includes/functions/volume.php): a Glimpse month and a Keyword
 * Planner month each give the gap its volume, × 28 ÷ the days in that month; with both in the same month Keyword Planner
 * wins; the newest dated month wins; a month 120 days old is still used (no age cut-off); a Bing week alone is no volume
 * (the gap goes to Investigate); the evidence names the source; and the read sends nothing and writes nothing.
 *
 * @package insightweb
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput, WordPress.DB, PluginCheck.Security.DirectDB -- a command-line test runner.

if ( ! defined( 'ABSPATH' ) || ! function_exists( 'add_filter' ) ) {
	fwrite( STDERR, "Run with wp eval-file, on a throwaway install.\n" );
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
$k = insightweb_si_table( 'keywords' );
$o = insightweb_si_table( 'obs' );
$wpdb->query( "DELETE FROM {$k} WHERE label LIKE 'gv-%'" );
$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE kw_id NOT IN (SELECT id FROM %i)', $o, $k ) );

$http = 0;
add_filter(
	'pre_http_request',
	function ( $r ) use ( &$http ) {
		++$http;
		return $r;
	}
);

$today = insightweb_rec_today();
$month = ( new DateTimeImmutable( $today ) )->modify( 'first day of last month' )->format( 'Y-m-01' );
$old   = ( new DateTimeImmutable( $today ) )->modify( '-120 days' )->format( 'Y-m-01' );
$week  = ( new DateTimeImmutable( $today ) )->modify( '-7 days' )->format( 'Y-m-d' );

$kw = function ( string $label ) use ( $wpdb, $k ) {
	$wpdb->insert( $k, array( 'norm' => $label, 'label' => $label, 'status' => 'gap', 'impr28' => 300, 'pos28' => null, 'dismissed' => 0 ) );
	return (int) $wpdb->insert_id;
};
$put = function ( int $id, string $src, string $metric, string $period, string $d, float $v ) {
	insightweb_si_obs_put( $id, '', $src, $metric, $period, $d, array( 'value' => $v, 'txt' => '' ) );
};
$ids = array(
	'gl'    => $kw( 'gv-glimpse only' ),
	'kp'    => $kw( 'gv-planner only' ),
	'bing'  => $kw( 'gv-bing only' ),
	'all'   => $kw( 'gv-all three' ),
	'tie'   => $kw( 'gv-same month' ),
	'old'   => $kw( 'gv-old planner fresh bing' ),
	'none'  => $kw( 'gv-no volume' ),
);
$put( $ids['gl'], 'glimpse', 'volume', 'month', $month, 3000 );
$put( $ids['kp'], 'kp', 'volume', 'month', $month, 600 );
$put( $ids['bing'], 'bing', 'kw-volume', 'week', $week, 70 );
$put( $ids['all'], 'bing', 'kw-volume', 'week', $week, 70 );
$put( $ids['all'], 'kp', 'volume', 'month', $month, 600 );
$put( $ids['all'], 'glimpse', 'volume', 'month', $month, 3000 );
$put( $ids['tie'], 'kp', 'volume', 'month', $month, 450 );
$put( $ids['tie'], 'glimpse', 'volume', 'month', $month, 300 );
$put( $ids['old'], 'kp', 'volume', 'month', $old, 9000 );
$put( $ids['old'], 'bing', 'kw-volume', 'week', $week, 70 );

$rows_before = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $o ) );
$feed        = array();
foreach ( insightweb_rec_feed_gaps() as $r ) {
	if ( 0 === strpos( $r['target'], 'gv-' ) ) {
		$feed[ $r['target'] ] = $r;
	}
}
$rows_after = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $o ) );

$ok( 7 === count( $feed ), 'all seven gap keywords are read' );
$days_month = (int) ( new DateTimeImmutable( $month ) )->format( 't' );
$days_old   = (int) ( new DateTimeImmutable( $old ) )->format( 't' );
$ok( round( 3000 * 28 / $days_month, 1 ) === $feed['gv-glimpse only']['volume_28d'] && 'glimpse' === $feed['gv-glimpse only']['volume_source'], 'a Glimpse month alone: 3,000 × 28 ÷ days in the month, source glimpse' );
$ok( round( 600 * 28 / $days_month, 1 ) === $feed['gv-planner only']['volume_28d'] && 'kp' === $feed['gv-planner only']['volume_source'], 'a Keyword Planner month alone: 600 × 28 ÷ days in the month, source kp' );
$ok( null === $feed['gv-bing only']['volume_28d'] && ! array_key_exists( 'volume_source', $feed['gv-bing only'] ), 'a Bing week alone is no volume now (F5): null, no source key' );
$ok( round( 600 * 28 / $days_month, 1 ) === $feed['gv-all three']['volume_28d'] && 'kp' === $feed['gv-all three']['volume_source'], 'all three: the same month in Keyword Planner and Glimpse: Keyword Planner wins; Bing is ignored' );
$ok( round( 450 * 28 / $days_month, 1 ) === $feed['gv-same month']['volume_28d'] && 'kp' === $feed['gv-same month']['volume_source'], 'the same month in both monthly sources: Keyword Planner wins' );
$ok( round( 9000 * 28 / $days_old, 1 ) === $feed['gv-old planner fresh bing']['volume_28d'] && 'kp' === $feed['gv-old planner fresh bing']['volume_source'], 'a Planner month 120 days old is still used (no 92-day cut-off); the Bing week does not replace it' );
$ok( null === $feed['gv-no volume']['volume_28d'], 'no figure anywhere: null, never 0' );
$ok( $rows_before === $rows_after, 'reading writes nothing' );
$ok( 0 === $http, 'reading sends nothing' );

$gaps  = array_values( $feed );
$items = insightweb_rec_build( array(), array(), array( 'term_curve' => array( 5 => 0.06 ), 'gaps' => $gaps ) );
$by    = array();
foreach ( $items as $it ) {
	if ( 'gap' === $it['type'] ) {
		$by[ $it['target'] ] = $it;
	}
}
$ok( false !== strpos( $by['gv-glimpse only']['facts'], 'Volume source: Glimpse' ) && 'ranked' === $by['gv-glimpse only']['place'], 'the Glimpse item is ranked and its evidence names Glimpse' );
$ok( false !== strpos( $by['gv-planner only']['facts'], 'Volume source: Keyword Planner' ), 'the Keyword Planner item names Keyword Planner' );
$ok( 'investigate' === $by['gv-bing only']['place'] && null === $by['gv-bing only']['impact'] && false === strpos( $by['gv-bing only']['facts'], 'Volume source' ), 'a Bing-only gap is Investigate with no source text (Bing is not a volume now)' );
$ok( 'investigate' === $by['gv-no volume']['place'] && null === $by['gv-no volume']['impact'], 'no volume: still Investigate' );

$wpdb->query( "DELETE FROM {$k} WHERE label LIKE 'gv-%'" );
$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE kw_id NOT IN (SELECT id FROM %i)', $o, $k ) );
echo $fail ? "\n{$fail} FAILED\n" : "\nAll passed\n";
