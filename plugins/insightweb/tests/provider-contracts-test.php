<?php
/**
 * Regression and negative tests for PR #132 provider contracts, pagination, and dry-run write protection:
 * - Google Ads 401 is NEVER treated as successful authentication.
 * - Meta Insights calls /{act_id}/insights with Authorization: Bearer (never token in URL), follows paging.next safely,
 *   guards against repeated cursors & foreign hosts, and handles partial page failures.
 * - Supermetrics UI registers DS_ID & ACCOUNTS keys; skips HTTP when either is missing; sends both when set.
 * - SE Ranking calls /v1/domain/overview/db with with_subdomains=1 and handles object/array shapes.
 * - REAL amplitude.php reader tested directly: dry-run (0 HTTP, 0 writes), missing keys, US/EU endpoints, error handling.
 * - Dry runs for ads, amplitude, and seranking execute 0 HTTP requests and 0 observation writes.
 *
 * Usage: php plugins/insightweb/tests/provider-contracts-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- CLI regression test with stubbed WordPress HTTP/storage layer.
define( 'ABSPATH', '/' );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );

class WP_Error {
	public string $code;
	public string $message;
	public function __construct( string $code = '', string $message = '' ) {
		$this->code    = $code;
		$this->message = $message;
	}
	public function get_error_message(): string { return $this->message; }
}

$GLOBALS['keys']     = array();
$GLOBALS['options']  = array();
$GLOBALS['http_log'] = array();
$GLOBALS['obs_log']  = array();
$GLOBALS['http_fn']  = null;

function is_wp_error( $v ): bool { return $v instanceof WP_Error; }
function __( $s ) { return $s; }
function esc_html( $s ) { return (string) $s; }
function esc_attr( $s ) { return (string) $s; }
function add_action( $h, $cb, $p = 10, $a = 1 ) {}
function add_filter( $h, $cb, $p = 10, $a = 1 ) {}
function apply_filters( $h, $v, ...$args ) {
	if ( 'insightweb_ads_fetch_channel' === $h && function_exists( 'insightweb_ads_default_fetcher' ) ) {
		return insightweb_ads_default_fetcher( $v, ...$args );
	}
	return $v;
}
function wp_next_scheduled( $h ) { return true; }
function wp_schedule_event( $t, $r, $h ) {}
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) $s ) ); }
function wp_json_encode( $d, $f = 0 ) { return json_encode( $d, $f ); }
function home_url( $p = '/' ) { return 'https://example.test' . $p; }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function add_query_arg( $args, $url ) { return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . http_build_query( $args ); }
function insightweb_key( string $k ): string { return (string) ( $GLOBALS['keys'][ $k ] ?? '' ); }
function insightweb_key_scrub( string $msg, string $secret ): string { return '' === $secret ? $msg : str_replace( $secret, '[redacted]', $msg ); }
function insightweb_si_obs_put( ...$args ): bool { $GLOBALS['obs_log'][] = $args; return true; }
function get_option( $k, $d = false ) { return $GLOBALS['options'][ $k ] ?? $d; }
function wp_safe_remote_get( string $url, array $args = array() ) { return wp_remote_get( $url, $args ); }
function wp_remote_get( string $url, array $args = array() ) {
	$GLOBALS['http_log'][] = array( 'url' => $url, 'args' => $args );
	return ( $GLOBALS['http_fn'] )( $url, $args );
}
function wp_remote_post( string $url, array $args = array() ) {
	$GLOBALS['http_log'][] = array( 'url' => $url, 'args' => $args, 'method' => 'POST' );
	return ( $GLOBALS['http_fn'] )( $url, $args );
}
function wp_remote_retrieve_response_code( $r ): int { return (int) ( $r['code'] ?? 0 ); }
function wp_remote_retrieve_body( $r ): string { return (string) ( $r['body'] ?? '' ); }

require_once dirname( __DIR__ ) . '/includes/integrations/amplitude.php';
require_once dirname( __DIR__ ) . '/includes/integrations/bing-crawl.php';
require_once dirname( __DIR__ ) . '/includes/integrations/google-ads.php';
require_once dirname( __DIR__ ) . '/includes/integrations/ads-ingest.php';
require_once dirname( __DIR__ ) . '/includes/integrations/seranking.php';

$fails = 0;
function ok( bool $cond, string $label ): void {
	global $fails;
	if ( $cond ) {
		echo "ok   $label\n";
	} else {
		echo "FAIL $label\n";
		++$fails;
	}
}

// 1. Google Ads: 401 MUST be WP_Error, 200 MUST be true, bad token rejected before HTTP.
$GLOBALS['http_log'] = array();
ok( is_wp_error( insightweb_google_ads_test( 'short' ) ) && 0 === count( $GLOBALS['http_log'] ), 'Google Ads rejects malformed token before HTTP' );
$GLOBALS['http_fn'] = fn() => array( 'code' => 401, 'body' => '{}' );
ok( is_wp_error( insightweb_google_ads_test( 'valid-format-token-12345' ) ), 'Google Ads 401 returns WP_Error (never true)' );
$GLOBALS['http_fn'] = fn() => array( 'code' => 200, 'body' => '{}' );
ok( true === insightweb_google_ads_test( 'valid-format-token-12345' ), 'Google Ads 200 returns true' );

// 2. Meta Insights: Bearer header only, multi-page accounts + insights, loop/host guards.
$GLOBALS['http_log'] = array();
$GLOBALS['keys']     = array( 'INSIGHTWEB_META_TOKEN' => 'META_SECRET_TOK' );
$GLOBALS['http_fn']  = function ( string $url ) {
	if ( false !== strpos( $url, '/me/adaccounts' ) && false === strpos( $url, 'after=p2' ) ) {
		return array(
			'code' => 200,
			'body' => json_encode( array(
				'data'   => array( array( 'id' => 'act_111' ) ),
				'paging' => array( 'next' => 'https://graph.facebook.com/v27.0/me/adaccounts?fields=id&after=p2&access_token=LEAK' ),
			) ),
		);
	}
	if ( false !== strpos( $url, '/me/adaccounts' ) && false !== strpos( $url, 'after=p2' ) ) {
		return array(
			'code' => 200,
			'body' => json_encode( array(
				'data'   => array( array( 'id' => 'act_222' ) ),
				'paging' => array( 'next' => 'https://evil.example/steal?after=p3' ),
			) ),
		);
	}
	if ( false !== strpos( $url, '/act_111/insights' ) ) {
		return array( 'code' => 200, 'body' => json_encode( array( 'data' => array( array( 'spend' => '10.0', 'impressions' => '500', 'clicks' => '10' ) ) ) ) );
	}
	if ( false !== strpos( $url, '/act_222/insights' ) && false === strpos( $url, 'after=i2' ) ) {
		return array(
			'code' => 200,
			'body' => json_encode( array(
				'data'   => array( array( 'spend' => '2.5', 'impressions' => '500', 'clicks' => '15' ) ),
				'paging' => array( 'next' => 'https://graph.facebook.com/v27.0/act_222/insights?after=i2' ),
			) ),
		);
	}
	if ( false !== strpos( $url, '/act_222/insights' ) && false !== strpos( $url, 'after=i2' ) ) {
		return array( 'code' => 500, 'body' => 'server error' ); // partial failure on page 2 preserves page 1
	}
	return array( 'code' => 404, 'body' => '{}' );
};
$meta = insightweb_ads_default_fetcher( null, 'meta', '2026-12-26' );
ok( is_array( $meta ) && 12.5 === $meta['spend'] && 1000.0 === $meta['impressions'] && 25.0 === $meta['clicks'], 'Meta Insights paginates accounts/insights and preserves page 1 on partial page-2 failure' );
$leaked = false;
$foreign = false;
foreach ( $GLOBALS['http_log'] as $req ) {
	if ( false !== strpos( $req['url'], 'access_token' ) || false !== strpos( $req['url'], 'META_SECRET_TOK' ) ) {
		$leaked = true;
	}
	if ( false !== strpos( $req['url'], 'evil.example' ) ) {
		$foreign = true;
	}
}
ok( ! $leaked && ! $foreign, 'Meta pagination strips access_token from paging.next and refuses foreign hosts' );

// Repeated cursor guard.
$GLOBALS['http_log'] = array();
$GLOBALS['http_fn']  = fn( $url ) => array(
	'code' => 200,
	'body' => json_encode( array( 'data' => array( array( 'id' => 'act_1' ) ), 'paging' => array( 'next' => $url ) ) ),
);
$loop_rows = insightweb_meta_fetch_pages( 'https://graph.facebook.com/v27.0/me/adaccounts', array(), 10 );
ok( 1 === count( $loop_rows ) && 1 === count( $GLOBALS['http_log'] ), 'Meta pagination stops immediately on repeated cursor' );

// 3. Supermetrics: skips HTTP without ds_id / ds_accounts; includes both when configured; UI keys registered.
$GLOBALS['http_log'] = array();
$GLOBALS['keys']     = array( 'INSIGHTWEB_SUPERMETRICS_KEY' => 'sm_tok' );
ok( null === insightweb_ads_default_fetcher( null, 'supermetrics', '2026-12-26' ) && 0 === count( $GLOBALS['http_log'] ), 'Supermetrics skips request when ds_id or ds_accounts missing' );
$GLOBALS['keys']['INSIGHTWEB_SUPERMETRICS_DS_ID']    = 'AW';
$GLOBALS['keys']['INSIGHTWEB_SUPERMETRICS_ACCOUNTS'] = '123456';
$GLOBALS['http_fn'] = fn() => array( 'code' => 200, 'body' => json_encode( array( 'data' => array( array( 'cost', 'impressions', 'clicks', 'conversions' ), array( 40.25, 500, 12, 3 ) ) ) ) );
$sm = insightweb_ads_default_fetcher( null, 'supermetrics', '2026-12-26' );
ok( is_array( $sm ) && 40.25 === $sm['spend'] && 3.0 === $sm['conversions'], 'Supermetrics parses normalized metrics when ds_id & ds_accounts set' );
ok( false !== strpos( $GLOBALS['http_log'][0]['url'], 'ds_id=AW' ) && false !== strpos( $GLOBALS['http_log'][0]['url'], 'ds_accounts=123456' ), 'Supermetrics sends required ds_id and ds_accounts params' );
$keys_php = (string) file_get_contents( dirname( __DIR__ ) . '/admin/sections/settings/keys.php' );
$conn_php = (string) file_get_contents( dirname( __DIR__ ) . '/admin/sections/settings/connections.php' );
ok( false !== strpos( $keys_php, 'INSIGHTWEB_SUPERMETRICS_DS_ID' ) && false !== strpos( $keys_php, 'INSIGHTWEB_SUPERMETRICS_ACCOUNTS' ) && false !== strpos( $conn_php, 'INSIGHTWEB_SUPERMETRICS_DS_ID' ), 'Supermetrics DS_ID and ACCOUNTS exposed in keys.php and connections.php' );

// 4. SE Ranking: uses /domain/overview/db with with_subdomains=1, handles array response.
$GLOBALS['http_log'] = array();
$GLOBALS['obs_log']  = array();
$GLOBALS['keys']     = array( 'INSIGHTWEB_SERANKING_KEY' => 'sr_key' );
$GLOBALS['http_fn']  = function ( string $url ) {
	if ( false !== strpos( $url, '/account/subscription' ) ) {
		return array( 'code' => 200, 'body' => json_encode( array( 'subscription_info' => array( 'units_left' => 5000 ) ) ) );
	}
	if ( false !== strpos( $url, '/domain/overview/db' ) ) {
		return array( 'code' => 200, 'body' => json_encode( array( array( 'organic' => array( 'keywords_count' => 120, 'traffic_sum' => 450, 'price_sum' => 88.5 ) ) ) ) );
	}
	return array( 'code' => 404, 'body' => '{}' );
};
$sr = insightweb_seranking_run( false );
ok( 4 === (int) $sr['rows'] && 4 === count( $GLOBALS['obs_log'] ), 'SE Ranking stores units_left + 3 organic metrics from /domain/overview/db' );
ok( false !== strpos( $GLOBALS['http_log'][1]['url'], 'with_subdomains=1' ), 'SE Ranking passes with_subdomains=1' );

// 5. Real Amplitude reader: dry-run, missing keys, EU endpoint, valid event counts, HTTP 401.
$GLOBALS['http_log'] = array();
$GLOBALS['obs_log']  = array();
$GLOBALS['keys']     = array( 'INSIGHTWEB_AMPLITUDE_API_KEY' => 'amp_api', 'INSIGHTWEB_AMPLITUDE_SECRET_KEY' => 'amp_sec' );
$amp_dry = insightweb_amplitude_run( true );
ok( true === ( $amp_dry['dry_run'] ?? false ) && 0 === count( $GLOBALS['http_log'] ) && 0 === count( $GLOBALS['obs_log'] ), 'REAL insightweb_amplitude_run(true) executes 0 HTTP requests and 0 DB writes' );

$GLOBALS['keys'] = array( 'INSIGHTWEB_AMPLITUDE_API_KEY' => 'amp_api' );
$amp_miss = insightweb_amplitude_run( false );
ok( 'missing_keys' === ( $amp_miss['skipped'] ?? '' ) && 0 === count( $GLOBALS['http_log'] ), 'Amplitude skips cleanly when Secret Key is missing' );

$GLOBALS['keys']    = array( 'INSIGHTWEB_AMPLITUDE_API_KEY' => 'amp_api', 'INSIGHTWEB_AMPLITUDE_SECRET_KEY' => 'amp_sec' );
$GLOBALS['options'] = array( 'insightweb_amplitude' => array( 'region' => 'eu' ) );
$GLOBALS['http_fn'] = fn() => array( 'code' => 200, 'body' => json_encode( array( 'data' => array( 'series' => array( array( 3, 4 ) ) ) ) ) );
$amp_ok = insightweb_amplitude_run( false );
ok( count( INSIGHTWEB_AMPLITUDE_EVENTS ) === (int) $amp_ok['rows'] && count( INSIGHTWEB_AMPLITUDE_EVENTS ) === count( $GLOBALS['obs_log'] ), 'Amplitude stores all configured events from mocked response' );
ok( false !== strpos( $GLOBALS['http_log'][0]['url'], 'analytics.eu.amplitude.com/api/2/events/segmentation' ), 'Amplitude routes EU region to analytics.eu.amplitude.com' );

$GLOBALS['obs_log'] = array();
$GLOBALS['http_fn'] = fn() => array( 'code' => 401, 'body' => '{}' );
$amp_err = insightweb_amplitude_run( false );
ok( ! empty( $amp_err['error'] ) && 0 === count( $GLOBALS['obs_log'] ), 'Amplitude 401 returns error with 0 corrupt writes' );

// 6. Ads & SE Ranking dry-run protection + 6-channel capability honesty.
$GLOBALS['http_log'] = array();
$GLOBALS['obs_log']  = array();
$ad_dry = insightweb_ads_daily_run( true );
$sr_dry = insightweb_seranking_run( true );
ok( 0 === count( $GLOBALS['http_log'] ) && 0 === count( $GLOBALS['obs_log'] ), 'Ads and SE Ranking dry runs execute 0 HTTP requests and 0 observation writes' );
ok( true === ( $ad_dry['meta']['dry_run'] ?? false ) && true === ( $sr_dry['dry_run'] ?? false ), 'Ads and SE Ranking dry runs return dry_run=true' );

$caps = insightweb_ads_channel_capabilities();
ok( 'implemented' === $caps['meta']['reader'] && 'implemented' === $caps['pinterest']['reader'] && 'implemented' === $caps['supermetrics']['reader'], 'Meta, Pinterest, Supermetrics marked implemented' );
ok( 'implemented' === $caps['google']['reader'] && 'implemented' === $caps['microsoft']['reader'] && 'implemented' === $caps['openai']['reader'], 'Google, Microsoft, OpenAI marked implemented' );

// Google Ads v22 searchStream daily reader (missing OAuth -> null, 200 -> costMicros converted).
$GLOBALS['keys'] = array( 'INSIGHTWEB_GOOGLE_ADS_KEY' => 'devtok1234567890', 'INSIGHTWEB_GOOGLE_ADS_CUSTOMER_ID' => '123-456-7890' );
$GLOBALS['http_log'] = array();
ok( null === insightweb_ads_default_fetcher( null, 'google', '2026-12-26' ), 'Google Ads daily reader skips cleanly without OAuth token' );
$GLOBALS['keys']['INSIGHTWEB_GOOGLE_ADS_OAUTH_TOKEN'] = 'oauth-test-token';
$GLOBALS['http_fn'] = fn() => array( 'code' => 200, 'body' => wp_json_encode( array( array( 'results' => array( array( 'metrics' => array( 'costMicros' => '2500000', 'impressions' => '100', 'clicks' => '12', 'conversions' => '2', 'conversionsValue' => '40' ) ) ) ) ) ) );
$ga_out = insightweb_ads_default_fetcher( null, 'google', '2026-12-26' );
ok( is_array( $ga_out ) && abs( $ga_out['spend'] - 2.5 ) < 0.001 && 12.0 === $ga_out['clicks'] && 40.0 === $ga_out['value'], 'Google Ads daily reader parses v22 searchStream costMicros and metrics' );

// Microsoft Ads v13 daily reader (missing creds -> null, 200 -> parsed).
$GLOBALS['keys'] = array();
ok( null === insightweb_ads_default_fetcher( null, 'microsoft', '2026-12-26' ), 'Microsoft Ads daily reader skips cleanly without credentials' );
$GLOBALS['keys'] = array( 'INSIGHTWEB_MS_ADS_KEY' => 'msdev', 'INSIGHTWEB_MS_ADS_CUSTOMER_ID' => '999', 'INSIGHTWEB_MS_ADS_OAUTH_TOKEN' => 'msoauth' );
$GLOBALS['http_fn'] = fn() => array( 'code' => 200, 'body' => wp_json_encode( array( 'data' => array( array( 'Spend' => 7.25, 'Impressions' => 50, 'Clicks' => 5, 'Conversions' => 1, 'Revenue' => 19.5 ) ) ) ) );
$ms_out = insightweb_ads_default_fetcher( null, 'microsoft', '2026-12-26' );
ok( is_array( $ms_out ) && abs( $ms_out['spend'] - 7.25 ) < 0.001 && 5.0 === $ms_out['clicks'] && abs( $ms_out['value'] - 19.5 ) < 0.001, 'Microsoft Ads daily reader parses v13 report response' );

// OpenAI Ads v1 daily reader (401 write-only -> null, 200 -> parsed).
$GLOBALS['keys'] = array( 'INSIGHTWEB_OPENAI_ADS_KEY' => 'oai-test' );
$GLOBALS['http_fn'] = fn() => array( 'code' => 401, 'body' => '{}' );
ok( null === insightweb_ads_default_fetcher( null, 'openai', '2026-12-26' ), 'OpenAI Ads daily reader returns null on 401 write-only key' );
$GLOBALS['http_fn'] = fn() => array( 'code' => 200, 'body' => wp_json_encode( array( 'data' => array( array( 'spend' => 12.5, 'impressions' => 200, 'clicks' => 8, 'conversions' => 1 ) ) ) ) );
$oai_out = insightweb_ads_default_fetcher( null, 'openai', '2026-12-26' );
ok( is_array( $oai_out ) && abs( $oai_out['spend'] - 12.5 ) < 0.001 && 8.0 === $oai_out['clicks'], 'OpenAI Ads daily reader parses v1 account insights' );

// 7. Bug 25: Bing per-page crawl issue normalizer.
$braw = array(
	array( 'Url' => 'https://example.test/broken', 'HttpCode' => 404, 'Issues' => 'NotFound', 'InLinks' => 3 ),
	array( 'Url' => 'not-a-url', 'HttpCode' => 500, 'Issues' => 'Bad' ),
	'malformed',
	array( 'Url' => 'https://example.test/slow', 'HttpCode' => 503, 'Issues' => 'Timeout', 'InLinks' => 1 ),
);
$brows = insightweb_si_bing_shape_crawl_issues( $braw, 50 );
ok( 2 === count( $brows ) && 'https://example.test/broken' === $brows[0]['url'] && 404 === $brows[0]['http_code'] && 3 === $brows[0]['in_links'], 'Bing GetCrawlIssues shapes valid per-page rows and skips invalid entries' );
ok( array() === insightweb_si_bing_shape_crawl_issues( 'invalid', 50 ), 'Bing GetCrawlIssues returns empty array on malformed input' );
ok( 1 === count( insightweb_si_bing_shape_crawl_issues( $braw, 1 ) ), 'Bing GetCrawlIssues respects row cap limit' );

// 8. Bug 25 uninstall cleanup + B11 GSC brandedClassification helper.
$schema_src = (string) file_get_contents( dirname( __DIR__ ) . '/includes/db/schema.php' );
ok( false !== strpos( $schema_src, 'insightweb_bing_crawl_issues' ), 'schema.php deletes insightweb_bing_crawl_issues on reset/uninstall' );
$gsc_src = (string) file_get_contents( dirname( __DIR__ ) . '/includes/integrations/search-console.php' );
ok( false !== strpos( $gsc_src, 'function insightweb_si_gsc_shape_branded' ) && false !== strpos( $gsc_src, "'brandedClassification'" ), 'search-console.php implements B11 brandedClassification helper' );
ok( false !== strpos( $gsc_src, "'rowLimit'   => 10" ) && false === strpos( substr( $gsc_src, (int) strpos( $gsc_src, 'function insightweb_si_gsc_sa_branded_query' ), 600 ), 'dimensionFilterGroups' ), 'B11 brandedClassification query does not combine with query filter' );

// 9. Stale cron cleanup when disconnected + real Google SA class in CLI gsc-branded.
$sr_src   = (string) file_get_contents( dirname( __DIR__ ) . '/includes/integrations/seranking.php' );
$amp_src  = (string) file_get_contents( dirname( __DIR__ ) . '/includes/integrations/amplitude.php' );
$rep_src  = (string) file_get_contents( dirname( __DIR__ ) . '/includes/cron/report-email.php' );
$cli_src2 = (string) file_get_contents( dirname( __DIR__ ) . '/includes/cli/cli.php' );
ok( false !== strpos( $sr_src, 'wp_clear_scheduled_hook( INSIGHTWEB_SERANKING_CRON )' ), 'SE Ranking clears stale cron when key removed' );
ok( false !== strpos( $amp_src, 'wp_clear_scheduled_hook( INSIGHTWEB_AMPLITUDE_CRON )' ), 'Amplitude clears stale cron when secret removed' );
ok( false !== strpos( $rep_src, 'wp_clear_scheduled_hook( INSIGHTWEB_REPORT_CRON )' ), 'Report email clears stale cron when switched off' );
ok( false !== strpos( $cli_src2, "insightweb_si_with_module(" ) && false !== strpos( $cli_src2, "'search-console'" ) && false !== strpos( $cli_src2, "insightweb_gsa_active( 'search-console' )" ), 'CLI gsc-branded uses insightweb_si_with_module (Service Account + Site Kit fallback)' );

// 10. A13: custom-integrations.php blocks http:// on save (value + test_url) AND before wp_safe_remote_get().
$ci_src = (string) file_get_contents( dirname( __DIR__ ) . '/includes/integrations/custom-integrations.php' );
ok( 2 === preg_match_all( "/\^https:\\/\\//", $ci_src ), 'A13 validates https:// on both value and test_url at save time' );
ok( false !== strpos( $ci_src, "0 !== stripos( \$url, 'https://' )" ) && strpos( $ci_src, "0 !== stripos( \$url, 'https://' )" ) < strpos( $ci_src, 'wp_safe_remote_get(' ), 'A13 blocks legacy http:// rows before wp_safe_remote_get()' );

echo $fails ? "$fails failed\n" : "all ok\n";
exit( $fails ? 1 : 0 );
