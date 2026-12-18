<?php
/**
 * Fixture for the Recommendations suites on a Playground (tests/playground-runner): the set-up that rec-handler and
 * rec-preview declare in tools/playground/wp-suites.py. Runs in its own request after the plugin is active.
 *
 * It writes test data only, through the plugin's own writers (insightweb_si_obs_replace_day, insightweb_si_kw_ids), and the
 * insightweb_rec_source_states filter the plugin already applies: no product code is changed. Dates are relative to now,
 * with no network. It seeds 120 search-console pages (striking, low-CTR and quiet), duplicate addresses, 133 content-gap
 * keywords, clarity and PageSpeed flags, an uninspected set and two refused crawler checks, then runs the daily job by hand.
 * The suites need at least twelve open items; this seed gives well over that.
 *
 * Runner only: never run it on a site with data you keep.
 *
 * @package insightweb
 */
global $wpdb;
insightweb_si_install();
insightweb_rec_ensure();
$obs = insightweb_si_table( 'obs' );
$kwt = insightweb_si_table( 'keywords' );
$wpdb->query( "DELETE FROM {$obs}" );
$today = gmdate( 'Y-m-d' );
$day_of = function ( int $d ) { return gmdate( 'Y-m-d', time() - $d * DAY_IN_SECONDS ); };
$kw_of  = function ( string $label ) { $ids = insightweb_si_kw_ids( array( $label ), INSIGHTWEB_SI_ROLE_SEARCHED ); return (int) reset( $ids ); };

// 1) Search Console: 120 pages (as before) plus 6 old duplicate addresses (60 days).
$pages = array();
for ( $i = 1; $i <= 120; $i++ ) {
	$path = '/seed-page-' . $i . '/';
	$kind = $i <= 60 ? 'striking' : ( $i <= 105 ? 'lowctr' : 'quiet' );
	$pages[] = array( 'path' => $path, 'kind' => $kind, 'kw' => $kw_of( 'seed term ' . $i ), 'i' => $i );
}
$dups = array( '/seed-page-121/index.html' => '/seed-page-121/' ); // variants of one page: they fold to one key (rule: duplicate)
$variant_rows = array( '/seed-page-121/index.html', '/seed-page-121/?utm=a' );
foreach ( $variant_rows as $old ) { $pages[] = array( 'path' => $old, 'kind' => 'dup', 'kw' => 0, 'i' => 0 ); }
$pages[] = array( 'path' => '/seed-page-121/', 'kind' => 'quiet', 'kw' => 0, 'i' => 121 );
$pages[] = array( 'path' => '/seed-page-122/', 'kind' => 'quiet', 'kw' => 0, 'i' => 122 );
for ( $d = 1; $d <= 60; $d++ ) {
	$day = $day_of( $d );
	$rows = array();
	foreach ( $pages as $p ) {
		$i = $p['i'];
		if ( 'striking' === $p['kind'] ) { $pos = 9 + ( $i % 6 ); $impr = 200 + ( $i * 7 ) % 400; $clicks = max( 1, (int) round( $impr * 0.05 ) ); }
		elseif ( 'lowctr' === $p['kind'] ) { $pos = 2 + ( $i % 3 ); $impr = 300 + ( $i * 5 ) % 300; $clicks = max( 1, (int) round( $impr * 0.006 ) ); }
		elseif ( 'dup' === $p['kind'] ) { $pos = 6.0; $impr = 90; $clicks = 2; }
		else { $pos = 4.0; $impr = 150; $clicks = (int) round( $impr * 0.03 ); }
		$rows[] = array( 0, $p['path'], md5( $p['path'] ), 'p', $clicks, $impr, (float) $pos );
		if ( $p['kw'] ) { $rows[] = array( $p['kw'], $p['path'], md5( $p['path'] ), 'qp', $clicks, $impr, (float) $pos ); }
	}
	insightweb_si_obs_replace_day( 'gsc', $day, $rows, 'day', array( 'p', 'qp' ), 'gsc' );
}

// 2) Redirect map (duplicates): the transients the site-redirect reader keeps.
set_transient( 'insightweb_redirects', $dups, DAY_IN_SECONDS );
set_transient( 'insightweb_redirects_src', array_fill_keys( array_keys( $dups ), 'old-slug' ), DAY_IN_SECONDS );
// The redirect map is read from this transient first (sources.php), so the seed sets it.

// 3) Content gaps: 130 gap keywords with monthly volume (100 kept, the rest cut), and 3 with no volume (Investigate).
$gap_rows = array();
for ( $g = 1; $g <= 133; $g++ ) {
	$kw = $kw_of( 'seed gap topic ' . $g );
	$impr = $g <= 130 ? 400 - $g : 0;
	$wpdb->query( $wpdb->prepare( "UPDATE {$kwt} SET status = 'gap', note = %s, impr28 = %d, pos28 = NULL WHERE id = %d", 'Gap: seeded topic ' . $g, $impr, $kw ) ); // phpcs:ignore
	if ( $g <= 130 ) {
		for ( $d = 1; $d <= 28; $d++ ) {
			$gap_rows[ $d ][] = array( $kw, '', '', 'volume', (float) ( 900 - $g ), '' );
		}
	}
}
for ( $d = 1; $d <= 28; $d++ ) { insightweb_si_obs_replace_day( 'kp', $day_of( $d ), $gap_rows[ $d ], 'day', array( 'volume' ), 'value' ); }

// 4) Clarity flags (visitors struggle): pages 106-110, flagged on 7 days.
for ( $d = 1; $d <= 7; $d++ ) {
	$rows = array();
	foreach ( range( 106, 110 ) as $i ) { $p = '/seed-page-' . $i . '/'; $rows[] = array( 0, $p, md5( $p ), 'flag', 1, '' ); }
	insightweb_si_obs_replace_day( 'clarity', $day_of( $d ), $rows, 'day', array( 'flag' ), 'value' );
}

// 5) PageSpeed flags and mobile scores: pages 111-113, flagged on 5 days.
for ( $d = 1; $d <= 5; $d++ ) {
	$rows = array();
	foreach ( range( 111, 113 ) as $i ) { $p = '/seed-page-' . $i . '/'; $rows[] = array( 0, $p, md5( $p ), 'flag', 1, '' ); $rows[] = array( 0, $p, md5( $p ), 'score-mobile', 38, '' ); }
	insightweb_si_obs_replace_day( 'psi', $day_of( $d ), $rows, 'day', array( 'flag', 'score-mobile' ), 'value' );
}

// 6) URL Inspection: pages 117-119 are not indexed today (state rows).
$rows = array();
foreach ( range( 117, 119 ) as $i ) { $p = '/seed-page-' . $i . '/'; $rows[] = array( 0, $p, md5( $p ), 'index', 0.0, 'Crawled, currently not indexed' ); }
insightweb_si_obs_replace_day( 'inspect', $today, $rows, 'state', array( 'index' ), 'value' );

// 7) Crawler access: the last inside check found GPTBot refused on two pages (not an expected refusal).
$checks = array();
foreach ( array( '/seed-page-114/', '/seed-page-115/' ) as $u ) {
	$checks[] = array( 'url' => $u, 'kind' => 'page', 'agent' => 'GPTBot', 'result' => 'refused', 'code' => 403, 'expected' => false );
}
update_option( 'insightweb_crawl_inside', array( 'at' => time(), 'checks' => $checks, 'expected' => array() ), false );

// 8) Source states. Bing is failed (its rule is not judged); Trending terms is not connected (Not available).
add_filter( 'insightweb_rec_source_states', function ( $states ) {
	$out = array();
	foreach ( (array) $states as $k => $v ) {
		$out[ $k ] = false !== strpos( (string) $k, 'bing' ) ? 'failed' : ( false !== strpos( (string) $k, 'rising' ) ? 'not_connected' : 'ok' );
	}
	return $out;
} );

$out = insightweb_rec_daily( true );
$items = insightweb_rec_list();
$by = array();
foreach ( (array) $items as $r ) { $key = ( $r['place'] ?? '' ) . ' | ' . ( $r['type'] ?? '' ); $by[ $key ] = ( $by[ $key ] ?? 0 ) + 1; }
echo wp_json_encode( array( 'run' => $out, 'items' => count( (array) $items ), 'by_place_type' => $by ), JSON_PRETTY_PRINT ), "\n";
