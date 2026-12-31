<?php
/**
 * Unit tests for all 11 Section 9.30 expansion readers in expansion-readers.php.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/../' );
}
$GLOBALS['__iw_exp_opts'] = array();
if ( ! function_exists( 'get_option' ) ) {
	function get_option( $k, $d = false ) {
		return array_key_exists( $k, $GLOBALS['__iw_exp_opts'] ) ? $GLOBALS['__iw_exp_opts'][ $k ] : $d;
	}
}
if ( ! function_exists( 'update_option' ) ) {
	function update_option( $k, $v, $autoload = null ) {
		$GLOBALS['__iw_exp_opts'][ $k ] = $v;
		return true;
	}
}

require_once __DIR__ . '/../includes/integrations/expansion-readers.php';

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

// IW-02 GA4 ecommerce (currency isolation).
$ec = insightweb_ga4_store_ecommerce(
	array(
		array( 'day' => '2026-12-29', 'page' => '/p/', 'purchases' => 2, 'revenue' => 100.5, 'currency' => 'USD' ),
		array( 'day' => '2026-12-29', 'page' => '/q/', 'purchases' => 1, 'revenue' => 50, 'currency' => 'INR' ),
	)
);
$ok( 100.5 === $ec['totals_by_currency']['USD'] && 50.0 === $ec['totals_by_currency']['INR'], 'IW-02 isolates currencies' );

// IW-03 PSI history (90d pruning & dedup).
$hist = insightweb_psi_append_audit_history(
	array( array( 'path' => '/', 'strategy' => 'mobile', 'day' => '2026-01-01', 'metrics' => array( 'score' => 70 ) ) ),
	'/',
	'mobile',
	'2026-12-30',
	array( 'score' => 92 ),
	90
);
$ok( 1 === count( $hist ) && 92 === $hist[0]['metrics']['score'], 'IW-03 prunes old audit snapshots' );

// IW-04 AdSense breakdown.
$ok( 1 === insightweb_adsense_store_breakdown( array( array( 'day' => '2026-12-29', 'page' => '/', 'clicks' => 3, 'ad_requests' => 100, 'matched_requests' => 80, 'revenue' => 1.25 ) ) ), 'IW-04 stores breakdown' );
$ok( 0.8 === $GLOBALS['__iw_exp_opts'][ INSIGHTWEB_OPT_ADSENSE_BREAKDOWN ][0]['fill_rate'], 'IW-04 computes fill_rate' );

// IW-13 Ahrefs backlinks.
$ok( 1 === insightweb_ahrefs_store_backlinks( array( array( 'url_from' => 'https://ref.example/', 'url_to' => '/', 'domain_rating' => 54.2 ), array( 'url_from' => '' ) ) ), 'IW-13 drops blank sources and stores valid backlink' );

// IW-14 Semrush expanded.
$ok( 1 === insightweb_semrush_store_expanded( array( array( 'keyword' => 'wp seo', 'position' => 4, 'volume' => 1200, 'country' => 'IN', 'device' => 'mobile' ) ), 'keywords' ), 'IW-14 stores expanded keywords with country/device' );

// IW-22 Pinterest breakdown.
$ok( 1 === insightweb_pinterest_store_breakdown( array( array( 'id' => 'c1', 'impressions' => 500, 'saves' => 12, 'spend' => 9.5 ) ), 'campaign' ), 'IW-22 stores campaign breakdown' );

// IW-23 OpenAI Ads conversion reconciliation.
$c1 = insightweb_openai_ads_shape_conversion( array( 'event_id' => 'ev-1', 'event_name' => 'lead', 'value' => 25 ) );
$c2 = insightweb_openai_ads_shape_conversion( array( 'event_id' => 'ev-2', 'event_name' => 'purchase', 'value' => 99 ) );
$rec = insightweb_openai_ads_reconcile_conversions( array( $c1, $c2 ), array( 'ev-1' ) );
$ok( 1 === $rec['matched'] && array( 'ev-2' ) === $rec['missing'], 'IW-23 reconciles conversion read-back IDs' );

// IW-32/33/34 Paid Ads entity rows.
$ok( 1 === insightweb_ads_store_entity_rows( array( array( 'entity_id' => 'camp_1', 'name' => 'Brand', 'spend' => 42.5, 'clicks' => 20 ) ), 'google-ads', 'campaign' ), 'IW-32 stores Google Ads campaign entities' );
$ok( 1 === insightweb_ads_store_entity_rows( array( array( 'entity_id' => 'ag_1', 'name' => 'Core', 'spend' => 12.0 ) ), 'microsoft-ads', 'ad_group' ), 'IW-33 stores Microsoft Ads ad_group entities' );
$ok( 1 === insightweb_ads_store_entity_rows( array( array( 'entity_id' => 'ad_1', 'name' => 'Hero', 'spend' => 5.0 ) ), 'supermetrics', 'ad' ), 'IW-34 stores Supermetrics ad entities' );

// IW-35 SE Ranking keywords.
$ok( 1 === insightweb_seranking_store_keywords( array( array( 'keyword' => 'design agency', 'position' => 7, 'volume' => 880 ) ) ), 'IW-35 stores SE Ranking keywords' );

// IW-13 / IW-35 API response contract tests.
$ah = insightweb_ahrefs_shape_backlinks(
	array(
		array(
			'url_from'             => 'https://ref.example/article',
			'url_to'               => 'https://wugweb.com/services/',
			'anchor'               => 'ux studio',
			'domain_rating_source' => 72.4,
			'is_nofollow'          => true,
		),
	)
);
$ok( 1 === count( $ah ) && 72.4 === $ah[0]['dr'] && true === $ah[0]['nofollow'], 'IW-13 maps Ahrefs v3 domain_rating_source and is_nofollow' );

$sr = insightweb_seranking_shape_keywords(
	array(
		array(
			'name'     => 'brand identity studio',
			'link'     => 'https://wugweb.com/work/',
			'position' => 4,
			'volume'   => 320,
		),
	)
);
$ok( 1 === count( $sr ) && 'brand identity studio' === $sr[0]['keyword'] && 'https://wugweb.com/work/' === $sr[0]['url'], 'IW-35 maps SE Ranking name and link fields' );

// IW-36 Hotjar privacy-safe aggregate rows.
$ok( 1 === insightweb_hotjar_store_aggregate( array( array( 'day' => '2026-12-29', 'page' => '/', 'metric' => 'cta_clicked', 'count' => 9 ) ) ), 'IW-36 stores aggregate Hotjar rows' );

// IW-37 Amplitude aggregate export.
$amp = insightweb_amplitude_store_export( array( 'sessions' => array( 10, 20 ), 'retention' => array( 0.4 ), 'funnels' => array( 'f1' ), 'cohorts' => array( 'c1' ) ) );
$ok( 2 === count( $amp['sessions'] ) && 1 === count( $amp['cohorts'] ), 'IW-37 stores Amplitude aggregate export' );

// Backlink new/lost diff.
$diff = insightweb_backlinks_diff(
	array(
		array( 'url_from' => 'https://a.example/', 'url_to' => '/' ),
		array( 'url_from' => 'https://old.example/', 'url_to' => '/services/' ),
	),
	array(
		array( 'url_from' => 'https://a.example/', 'url_to' => '/' ),
		array( 'url_from' => 'https://new.example/', 'url_to' => '/work/' ),
	)
);
$ok( 1 === count( $diff['new'] ) && 1 === count( $diff['lost'] ) && 1 === $diff['retained'], 'Backlink diff tracks new, lost and retained links' );

// AI model observability rollups (null cost distinct from measured 0.0).
insightweb_ai_obs_record( 'openai/gpt-6.2-sol', 16, 2400, true, 0.000072 );
$obs = insightweb_ai_obs_record( 'openai/gpt-6.2-sol', 24, 1600, false, null );
$ok( 2 === $obs['requests'] && 1 === $obs['failures'] && 40 === $obs['tokens'] && 2000 === $obs['avg_latency_ms'] && 1 === $obs['cost_known_requests'], 'AI observability distinguishes unknown null cost from known cost' );

echo "\nTotal: $pass passed, $fail failed\n";
exit( $fail > 0 ? 1 : 0 );
