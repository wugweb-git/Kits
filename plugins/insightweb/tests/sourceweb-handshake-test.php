<?php
/**
 * InsightWeb as a search data provider (includes/integrations/search-data-provider.php), without WordPress or MySQL: the four filters it
 * answers, from fixture rows, and only while Search Console data is ready.
 *
 * 1. Not ready (tables missing, or no Search Console import yet): no provider is listed and every filter passes its value
 *    through unchanged.
 * 2. Ready and fresh: the provider is listed beside another one; page figures answer both windows (28 days and 90 days),
 *    with or without a trailing slash, never overwrite another provider's row, and leave out paths nobody asked for; keyword
 *    figures answer 28d only; demand terms keep what was given and flag brand.
 * 3. Ready but the last import is older than 28 days: still listed, but no page figures.
 *
 * Usage: php plugins/insightweb/tests/sourceweb-handshake-test.php
 *
 * @package insightweb
 */

define( 'ABSPATH', __DIR__ . '/' );
const DAY_IN_SECONDS = 86400;

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput, Universal.Files.SeparateFunctions -- a command-line test with WordPress stubs.
$GLOBALS['hs_filters'] = array();
$GLOBALS['hs_ready']   = true;
$GLOBALS['hs_runs']    = array();
$GLOBALS['hs_calls']   = array();

function add_filter( $tag, $cb, $prio = 10, $args = 1 ) {
	$GLOBALS['hs_filters'][ $tag ][ $prio ][] = array( $cb, $args );
}
function apply_filters( $tag, $value = null, ...$rest ) {
	$by = $GLOBALS['hs_filters'][ $tag ] ?? array();
	ksort( $by );
	foreach ( $by as $list ) {
		foreach ( $list as $f ) {
			$value = call_user_func_array( $f[0], array_slice( array_merge( array( $value ), $rest ), 0, $f[1] ) );
		}
	}
	return $value;
}
function __( $s ) {
	return $s;
}
function insightweb_si_ready() {
	return $GLOBALS['hs_ready'];
}
function insightweb_si_runs() {
	return $GLOBALS['hs_runs'];
}
function insightweb_si_table( $n ) {
	return 'wp_insightweb_' . $n;
}
function insightweb_si_page_metrics_for( array $paths, int $days = 28 ) {
	$GLOBALS['hs_calls'][] = array( $paths, $days );
	$rows = array(
		28 => array(
			'/news/a/' => array( 'clicks' => 4, 'impr' => 120, 'pos' => 3.1 ),
			'/news/b'  => array( 'clicks' => 0, 'impr' => 9, 'pos' => null ),
			'/other/'  => array( 'clicks' => 1, 'impr' => 1, 'pos' => 1.0 ),
		),
		90 => array(
			'/news/a/' => array( 'clicks' => 11, 'impr' => 400, 'pos' => 3.4 ),
		),
	);
	return array_intersect_key( $rows[ $days ] ?? array(), array_flip( $paths ) );
}
class HS_Wpdb {
	public $prefix = 'wp_';
	public function prepare( $q, $args = array() ) {
		return array( $q, $args );
	}
	public function get_results( $p ) {
		$GLOBALS['hs_sql'][] = $p;
		if ( false !== strpos( $p[0], 'impr28 >= 20' ) ) { // the demand-terms query (no language filter, A38)
			return array(
				(object) array( 'norm' => 'tea', 'label' => 'Tea', 'impr28' => 90, 'clicks28' => 3, 'pos28' => 6.5, 'roles' => 0 ),
				(object) array( 'norm' => 'acme', 'label' => '', 'impr28' => 40, 'clicks28' => 9, 'pos28' => null, 'roles' => 8 ),
			);
		}
		return array(
			(object) array( 'norm' => 'tea', 'impr28' => 90, 'clicks28' => 3, 'pos28' => 6.5 ),
			(object) array( 'norm' => 'coffee', 'impr28' => 15, 'clicks28' => 0, 'pos28' => null ),
		);
	}
}
$wpdb = new HS_Wpdb();

require_once dirname( __DIR__ ) . '/includes/integrations/search-data-provider.php';

$fails = 0;
$total = 0;
function chk( $ok, $what ) {
	global $fails, $total;
	++$total;
	if ( ! $ok ) {
		++$fails;
		echo "FAIL $what\n";
	}
}

$other = array( array( 'id' => 'other', 'label' => 'Other' ) );

// 1. Not ready
$GLOBALS['hs_ready'] = false;
chk( $other === apply_filters( 'sourceweb_search_providers', $other ), 'tables missing: not listed' );
chk( array( '/a/' => array( 'impressions' => 1, 'clicks' => 0 ) ) === apply_filters( 'sourceweb_search_page_metrics', array( '/a/' => array( 'impressions' => 1, 'clicks' => 0 ) ), array( '/news/a/' ), '28d' ), 'tables missing: page figures unchanged' );
chk( array() === apply_filters( 'sourceweb_search_keyword_metrics', array(), array( 'tea' ), '28d' ), 'tables missing: keyword figures unchanged' );
chk( null === apply_filters( 'sourceweb_search_demand_terms', null ), 'tables missing: demand terms unchanged' );
$GLOBALS['hs_ready'] = true;
$GLOBALS['hs_runs']  = array();
chk( $other === apply_filters( 'sourceweb_search_providers', $other ), 'no Search Console import yet: not listed' );
chk( array() === apply_filters( 'sourceweb_search_page_metrics', array(), array( '/news/a/' ), '28d' ) && array() === $GLOBALS['hs_calls'], 'no import yet: no query for pages' );
$GLOBALS['hs_runs'] = array( 'gsc' => array( 'ok' => 0 ) );
chk( $other === apply_filters( 'sourceweb_search_providers', $other ), 'import never ok: not listed' );

// 2. Ready and fresh
$GLOBALS['hs_runs'] = array( 'gsc' => array( 'ok' => time() - 3600 ) );
$prov = apply_filters( 'sourceweb_search_providers', $other );
chk( 2 === count( $prov ) && 'insightweb' === $prov[1]['id'] && 'other' === $prov[0]['id'], 'ready: listed after the other provider' );
$pm = apply_filters( 'sourceweb_search_page_metrics', array( '/news/c/' => array( 'impressions' => 77, 'clicks' => 7 ) ), array( '/news/a/', '/news/b/', '/news/c/', '/nope/' ), '28d' );
chk( array( 'impressions' => 120, 'clicks' => 4 ) === $pm['/news/a/'], 'page figures: 28 days' );
chk( array( 'impressions' => 9, 'clicks' => 0 ) === $pm['/news/b/'], 'page figures: /news/b/ finds the row stored as /news/b' );
chk( 77 === $pm['/news/c/']['impressions'], 'page figures: another provider\'s row is not overwritten' );
chk( ! isset( $pm['/nope/'] ) && ! isset( $pm['/other/'] ), 'page figures: no row, no entry; paths not asked are not given' );
chk( 28 === $GLOBALS['hs_calls'][0][1], 'page figures: 28d asks 28 days' );
$pm3 = apply_filters( 'sourceweb_search_page_metrics', array(), array( '/news/a/' ), '3m' );
chk( array( 'impressions' => 400, 'clicks' => 11 ) === $pm3['/news/a/'] && 90 === end( $GLOBALS['hs_calls'] )[1], 'page figures: 3m asks 90 days' );
$km = apply_filters( 'sourceweb_search_keyword_metrics', array( 'coffee' => array( 'impressions' => 1, 'clicks' => 1, 'position' => 1.0 ) ), array( 'tea', 'coffee', 'x' ), '28d' );
chk( array( 'impressions' => 90, 'clicks' => 3, 'position' => 6.5 ) === $km['tea'], 'keyword figures: 28d from the keyword table' );
chk( 1 === $km['coffee']['impressions'] && ! isset( $km['x'] ), 'keyword figures: an earlier answer stays; unknown keywords have no row' );
chk( array() === apply_filters( 'sourceweb_search_keyword_metrics', array(), array( 'tea' ), '3m' ), 'keyword figures: 3m has no rows' );
chk( false !== strpos( $GLOBALS['hs_sql'][0][0], 'impr28 > 0' ), 'keyword figures: only keywords with impressions' );
$dt = apply_filters( 'sourceweb_search_demand_terms', array( array( 'q' => 'given', 'impr' => 30 ) ) );
chk( 3 === count( $dt ) && 'given' === $dt[0]['q'], 'demand terms: what was given is kept' );
chk( 'Tea' === $dt[1]['q'] && 90 === $dt[1]['impr'] && false === $dt[1]['brand'] && false === $dt[1]['rising'], 'demand terms: keyword row' );
chk( 'acme' === $dt[2]['q'] && true === $dt[2]['brand'] && 0.0 === $dt[2]['pos'], 'demand terms: brand flag, label falls back to the normal form' );
chk( is_array( apply_filters( 'sourceweb_search_demand_terms', null ) ), 'demand terms: from null' );

// 3. Stale import
$GLOBALS['hs_runs']  = array( 'gsc' => array( 'ok' => time() - 40 * DAY_IN_SECONDS ) );
$GLOBALS['hs_calls'] = array();
chk( 2 === count( apply_filters( 'sourceweb_search_providers', $other ) ), 'stale import: still listed' );
chk( array() === apply_filters( 'sourceweb_search_page_metrics', array(), array( '/news/a/' ), '28d' ) && array() === $GLOBALS['hs_calls'], 'stale import: no page figures, no query' );

echo $total . ' checks, ' . $fails . " failed\n";
exit( $fails ? 1 : 0 );
