<?php
/**
 * Plain-PHP unit tests for Section 9.30 batch 2:
 * - IW-05 Rank Math score components & analysis checks (insightweb_rm_evaluate_checks)
 * - IW-06 Clarity capability matrix, custom events normalizer & dashboard deep links
 * - IW-07 Bing per-page crawl-error history & AI Performance normalization/storage
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/../' );
}
if ( ! defined( 'WEEK_IN_SECONDS' ) ) {
	define( 'WEEK_IN_SECONDS', 604800 );
}
if ( ! defined( 'DAY_IN_SECONDS' ) ) {
	define( 'DAY_IN_SECONDS', 86400 );
}
if ( ! defined( 'HOUR_IN_SECONDS' ) ) {
	define( 'HOUR_IN_SECONDS', 3600 );
}
if ( ! function_exists( 'add_filter' ) ) {
	function add_filter( $h, $cb ) {}
}
if ( ! function_exists( 'add_action' ) ) {
	function add_action( $h, $cb ) {}
}
if ( ! function_exists( '__' ) ) {
	function __( $s, $d = '' ) {
		return $s;
	}
}
if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( $h, $v ) {
		return $v;
	}
}

$GLOBALS['__iw_opts'] = array();
$GLOBALS['__iw_obs']  = array();
if ( ! function_exists( 'get_option' ) ) {
	function get_option( $k, $d = false ) {
		return array_key_exists( $k, $GLOBALS['__iw_opts'] ) ? $GLOBALS['__iw_opts'][ $k ] : $d;
	}
}
if ( ! function_exists( 'update_option' ) ) {
	function update_option( $k, $v, $autoload = null ) {
		$GLOBALS['__iw_opts'][ $k ] = $v;
		return true;
	}
}
if ( ! function_exists( 'insightweb_si_obs_put' ) ) {
	function insightweb_si_obs_put( $kw_id, $page, $src, $metric, $period, $d, $fields ) {
		$GLOBALS['__iw_obs'][] = compact( 'page', 'src', 'metric', 'period', 'd', 'fields' );
		return true;
	}
}

require_once __DIR__ . '/../includes/integrations/rank-math.php';
require_once __DIR__ . '/../includes/integrations/clarity.php';
require_once __DIR__ . '/../includes/integrations/bing-crawl.php';

$pass = 0;
$fail = 0;
$ok   = function ( bool $cond, string $label ) use ( &$pass, &$fail ) {
	if ( $cond ) {
		++$pass;
		echo "PASS: $label\n";
	} else {
		++$fail;
		echo "FAIL: $label\n";
	}
};

// IW-05: Rank Math score components & checks.
$rm = insightweb_rm_evaluate_checks(
	array(
		'score'         => 88,
		'focus_keyword' => 'wordpress seo, technical seo',
		'title'         => 'Complete WordPress SEO Guide for Small Teams',
		'description'   => 'Learn practical WordPress SEO steps, technical audits, and clean schema setup for faster organic growth.',
		'slug'          => 'wordpress-seo-guide',
		'content'       => str_repeat( 'WordPress SEO helps sites rank cleanly. ', 110 ),
		'canonical'     => 'https://example.com/wordpress-seo-guide/',
		'robots'        => array( 'index', 'follow' ),
		'pillar'        => true,
	)
);
$ok( 88 === $rm['score'], 'IW-05 score clamped and preserved' );
$ok( 2 === count( $rm['focus_keywords'] ), 'IW-05 parses multiple focus keywords' );
$ok( true === $rm['is_pillar'] && false === $rm['is_noindex'], 'IW-05 pillar & indexable flags' );
$ok( 'pass' === $rm['checks']['focus_keyword_in_title']['status'], 'IW-05 focus keyword in title passes' );
$ok( 'pass' === $rm['checks']['focus_keyword_in_url']['status'], 'IW-05 focus keyword in URL passes' );
$ok( 'pass' === $rm['checks']['content_length']['status'], 'IW-05 content length >= 600 passes' );
$ok( $rm['passed'] === $rm['total'], 'IW-05 all 10 checks pass for complete post' );

$rm_empty = insightweb_rm_evaluate_checks(
	array(
		'score'  => null,
		'robots' => 'noindex,nofollow',
	)
);
$ok( null === $rm_empty['score'], 'IW-05 missing score stays null (not 0)' );
$ok( 'fail' === $rm_empty['checks']['focus_keyword_set']['status'], 'IW-05 missing focus keyword fails' );
$ok( 'warn' === $rm_empty['checks']['indexable']['status'], 'IW-05 noindex flags warn' );

// IW-06: Clarity capabilities, custom events, dashboard links.
$caps = insightweb_si_clarity_capabilities();
$ok( true === $caps['aggregate_metrics']['api_supported'], 'IW-06 aggregate_metrics supported' );
$ok( false === $caps['session_recordings']['api_supported'], 'IW-06 session_recordings honestly marked unsupported' );
$ok( false === $caps['session_ids']['api_supported'], 'IW-06 session_ids honestly marked unsupported' );

$evs = insightweb_si_clarity_custom_events_normalize(
	array(
		array(
			'metricName'  => 'CustomEvents',
			'information' => array(
				array( 'customEventName' => 'cta_clicked', 'sessionsCount' => 14, 'Url' => 'https://example.com/' ),
			),
		),
		array( 'event' => 'whatsapp_clicked', 'count' => 5, 'url' => '/contact/' ),
		array( 'metricName' => 'Traffic', 'information' => array( array( 'totalSessionCount' => 100 ) ) ),
	)
);
$ok( 2 === count( $evs ) && 'cta_clicked' === $evs[0]['event'] && 14 === $evs[0]['count'], 'IW-06 normalizes custom events and skips non-event blocks' );

$links = insightweb_si_clarity_dashboard_links( 'proj_123' );
$ok( false !== strpos( $links['recordings'], 'proj_123/impressions' ) && false !== strpos( $links['heatmaps'], 'heatmaps' ) && false !== strpos( $links['funnels'], 'funnels' ), 'IW-06 builds Clarity dashboard deep links' );

// IW-07: Bing crawl-error history & AI Performance storage.
$hist = array(
	'2026-08-01' => array( array( 'url' => 'https://example.com/old', 'http_code' => 404, 'issue' => '404', 'in_links' => 1 ) ),
	'2026-12-20' => array( array( 'url' => 'https://example.com/a', 'http_code' => 500, 'issue' => '500', 'in_links' => 2 ) ),
);
$hist = insightweb_si_bing_append_crawl_history(
	$hist,
	'2026-12-30',
	array( array( 'url' => 'https://example.com/b', 'http_code' => 404, 'issue' => '404', 'in_links' => 3 ) ),
	90
);
$ok( ! isset( $hist['2026-08-01'] ) && isset( $hist['2026-12-20'], $hist['2026-12-30'] ), 'IW-07 appends crawl history and prunes > 90 days' );

$ai = insightweb_si_bing_ai_perf_store(
	array(
		array( 'day' => '2026-12-30', 'url' => 'https://example.com/guide/', 'query' => 'seo guide', 'citations' => 4, 'impressions' => 30 ),
		array( 'url' => '', 'query' => '' ),
	),
	'import'
);
$ok( 1 === $ai['stored'] && 1 === $ai['total'], 'IW-07 stores valid AI Performance rows and drops empty rows' );
$ok( 1 === count( $GLOBALS['__iw_obs'] ) && 'ai_cite' === $GLOBALS['__iw_obs'][0]['metric'], 'IW-07 mirrors citation counts into obs ai_cite' );

echo "\nTOTAL: $pass passed, $fail failed\n";
exit( $fail > 0 ? 1 : 0 );
