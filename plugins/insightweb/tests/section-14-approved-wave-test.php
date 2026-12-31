<?php
/**
 * Unit tests for approved Section 14.4.1, 14.5.4, 14.5.5, 14.5.6, and 14.5.8 helpers.
 *
 * Run: php plugins/insightweb/tests/section-14-approved-wave-test.php
 */

define( 'ABSPATH', __DIR__ . '/' );

function sanitize_key( $k ) {
	return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $k ) );
}

require_once __DIR__ . '/../includes/integrations/ai-spend.php';
require_once __DIR__ . '/../includes/integrations/meta-organic.php';
require_once __DIR__ . '/../includes/functions/opportunity-intel.php';
require_once __DIR__ . '/../includes/integrations/connection-actions.php';
require_once __DIR__ . '/../includes/functions/rec-sources.php';

$pass = 0;
$fail = 0;

function iw_assert( bool $ok, string $label ): void {
	global $pass, $fail;
	if ( $ok ) {
		echo "ok   {$label}\n";
		++$pass;
	} else {
		echo "FAIL {$label}\n";
		++$fail;
	}
}

// --- 14.5.4 Cross-provider metered AI spend ---
$providers = insightweb_ai_spend_providers();
iw_assert( isset( $providers['openai'], $providers['openrouter'], $providers['anthropic'], $providers['gemini'] ), '14.5.4 provider inventory lists all 4 AI providers' );

$sum = insightweb_ai_spend_summary(
	array(
		array( 'provider' => 'openai', 'cost' => 1.50, 'currency' => 'USD', 'cost_type' => 'actual', 'source_endpoint' => '/v1/organization/costs' ),
		array( 'provider' => 'openrouter', 'cost' => 0.0, 'currency' => 'USD', 'cost_type' => 'actual', 'source_endpoint' => '/api/v1/credits' ),
		array( 'provider' => 'anthropic', 'cost' => 2.00, 'currency' => 'EUR', 'cost_type' => 'estimated' ),
		array( 'provider' => 'gemini', 'cost' => 99.00, 'currency' => 'USD', 'cost_type' => 'unavailable' ),
	)
);
iw_assert( 1.5 === (float) ( $sum['totals_by_currency']['USD'] ?? -1 ), '14.5.4 USD total excludes unavailable provider' );
iw_assert( 2.0 === (float) ( $sum['totals_by_currency']['EUR'] ?? -1 ), '14.5.4 EUR kept strictly separate from USD' );
iw_assert( true === $sum['has_estimated'], '14.5.4 flags estimated cost presence' );
iw_assert( in_array( 'gemini', $sum['unavailable_providers'], true ), '14.5.4 records unavailable provider separately from zero' );
iw_assert( 0.0 === (float) ( $sum['providers']['openrouter']['cost'] ?? -1 ), '14.5.4 preserves measured zero cost' );

$or_row = insightweb_ai_spend_parse_openrouter( array( 'data' => array( 'total_credits' => 0, 'total_usage' => 0.148807083 ) ), 1700000000 );
iw_assert( is_array( $or_row ) && 'actual' === $or_row['cost_type'] && 'USD' === $or_row['currency'] && abs( 0.148807 - (float) $or_row['cost'] ) < 0.00001, '14.5.4 parses real OpenRouter /api/v1/credits response' );
iw_assert( null === insightweb_ai_spend_parse_openrouter( array( 'error' => 'bad' ), 1700000000 ), '14.5.4 rejects malformed OpenRouter credits payload' );

// --- 14.5.5 Meta organic Page clicks per linked page ---
iw_assert( '/blog/post/' === insightweb_meta_organic_canonical_path( 'https://www.wugweb.com/blog/post/?utm_source=fb', 'wugweb.com' ), '14.5.5 canonicalizes same-site URL and strips query' );
iw_assert( null === insightweb_meta_organic_canonical_path( 'https://example.com/other/', 'wugweb.com' ), '14.5.5 rejects external host URLs' );

$m1 = insightweb_meta_organic_normalize_row( array( 'page_id' => '123', 'post_id' => 'p1', 'metric' => 'post_clicks_link', 'linked_url' => 'https://wugweb.com/services/', 'value' => 14 ), 'wugweb.com' );
$m2 = insightweb_meta_organic_normalize_row( array( 'page_id' => '123', 'metric' => 'page_total_actions', 'value' => 50 ), 'wugweb.com' );
$joined = insightweb_meta_organic_join_pages( array( $m1, $m2 ), array( '/', '/services/' ) );
iw_assert( 14 === (int) ( $joined['by_page']['/services/']['clicks'] ?? 0 ), '14.5.5 joins traceable organic link clicks to canonical page' );
iw_assert( 1 === count( $joined['unattributed'] ), '14.5.5 keeps aggregate-only rows unattributed (no invented split)' );
iw_assert( 'organic' === (string) $m1['paid_or_organic'], '14.5.5 marks organic scope explicitly' );
$mo_src  = (string) file_get_contents( __DIR__ . '/../includes/integrations/meta-organic.php' );
$cli_src = (string) file_get_contents( __DIR__ . '/../includes/cli/cli.php' );
$ads_src = (string) file_get_contents( __DIR__ . '/../admin/pages/ads.php' );
iw_assert( false !== strpos( $mo_src, 'insightweb_meta_organic_daily' ), '14.5.5 registers daily cron hook' );
iw_assert( false !== strpos( $mo_src, 'unshimmed_url' ), '14.5.5 prefers attachment link URL over FB permalink_url' );
iw_assert( false !== strpos( $cli_src, "'meta-organic'" ), '14.5.5 exposes wp insightweb fetch meta-organic' );
iw_assert( false !== strpos( $ads_src, 'insightweb_meta_organic_get' ), '14.5.5 renders read-only Meta organic section on Ads tab' );

// --- 14.5.6 Multi-method switcher validation ---
iw_assert( true === insightweb_conn_method_valid( 'google-ads', 'oauth-api' ), '14.5.6 accepts valid method for google-ads' );
iw_assert( true === insightweb_conn_method_valid( 'google-ads', 'site-kit' ), '14.5.6 accepts site-kit method for google-ads' );
iw_assert( false === insightweb_conn_method_valid( 'google-ads', 'bogus' ), '14.5.6 rejects invalid method for google-ads' );
iw_assert( false === insightweb_conn_method_valid( 'unknown-provider', 'api-key' ), '14.5.6 rejects unknown provider' );

// --- 14.4.1 Opportunity Intelligence correlation ---
$opps = insightweb_opportunity_correlate(
	array(
		'topic'              => 'ux audit',
		'page'               => '/services/',
		'rising_trend'       => true,
		'impr_delta_pct'     => 40,
		'click_delta_pct'    => 5,
		'ga4_sessions'       => 50,
		'key_events'         => 0,
		'clarity_rage_pct'   => 6.5,
		'clarity_dead_pct'   => 12.0,
		'last_action_days'   => 28,
		'post_action_delta'  => -2,
		'competing_pages'    => 3,
	)
);
$types = array_column( $opps, 'type' );
iw_assert( in_array( 'visibility_engagement', $types, true ), '14.4.1 detects visibility_engagement mismatch' );
iw_assert( in_array( 'engagement_outcome', $types, true ), '14.4.1 detects engagement_outcome mismatch' );
iw_assert( in_array( 'action_result', $types, true ), '14.4.1 detects action_result mismatch' );
iw_assert( in_array( 'coverage_competition', $types, true ), '14.4.1 detects coverage_competition mismatch' );
iw_assert( in_array( 'ux_friction', $types, true ), '14.4.1 detects Clarity ux_friction mismatch' );
$all_may = true;
foreach ( $opps as $o ) {
	if ( false === strpos( strtolower( $o['hypothesis'] ), ' may ' ) ) {
		$all_may = false;
	}
}
iw_assert( $all_may, '14.4.1 every hypothesis uses qualified "may" wording' );

$demand = insightweb_opportunity_correlate( array( 'topic' => 'new topic', 'page' => '', 'rising_trend' => true ) );
iw_assert( 'demand_visibility' === (string) ( $demand[0]['type'] ?? '' ) && false !== strpos( strtolower( $demand[0]['hypothesis'] ), ' may ' ), '14.4.1 detects demand_visibility mismatch with qualified "may" wording' );

// --- 14.5.8 Rank Math score optional threshold ---
iw_assert( 'missing' === insightweb_rec_rankmath_score_flag( null, 70 ), '14.5.8 preserves missing score' );
iw_assert( 'unconfigured' === insightweb_rec_rankmath_score_flag( 45, null ), '14.5.8 returns unconfigured when no threshold given' );
iw_assert( 'below' === insightweb_rec_rankmath_score_flag( 0, 60 ), '14.5.8 flags numeric 0 below threshold (distinct from missing)' );
iw_assert( 'meets' === insightweb_rec_rankmath_score_flag( 82, 70 ), '14.5.8 marks score meeting threshold' );

echo "\nTotal: {$pass} passed, {$fail} failed\n";
exit( $fail > 0 ? 1 : 0 );
