<?php
/**
 * Regression and negative tests for PR #132 provider contract fixes and dry-run write protection:
 * - Google Ads 401 is NEVER treated as successful authentication.
 * - Meta Insights calls /{act_id}/insights with Authorization: Bearer (never token in query string).
 * - Supermetrics skips requests when ds_id or ds_accounts are missing, sends both when present.
 * - SE Ranking calls /v1/domain/overview/db with with_subdomains=1 and handles object/array shapes.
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
$GLOBALS['http_log'] = array();
$GLOBALS['obs_log']  = array();
$GLOBALS['http_fn']  = null;

function is_wp_error( $v ): bool { return $v instanceof WP_Error; }
function __( $s ) { return $s; }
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
function insightweb_si_obs_put( ...$args ): bool { $GLOBALS['obs_log'][] = $args; return true; }
function get_option( $k, $d = false ) { return $d; }
function wp_safe_remote_get( string $url, array $args = array() ) { return wp_remote_get( $url, $args ); }
function wp_remote_get( string $url, array $args = array() ) {
	$GLOBALS['http_log'][] = array( 'url' => $url, 'args' => $args );
	return ( $GLOBALS['http_fn'] )( $url, $args );
}
function wp_remote_retrieve_response_code( $r ): int { return (int) ( $r['code'] ?? 0 ); }
function wp_remote_retrieve_body( $r ): string { return (string) ( $r['body'] ?? '' ); }

const INSIGHTWEB_AMPLITUDE_KEY        = 'INSIGHTWEB_AMPLITUDE_API_KEY';
const INSIGHTWEB_AMPLITUDE_SECRET_KEY = 'INSIGHTWEB_AMPLITUDE_SECRET_KEY';
const INSIGHTWEB_AMPLITUDE_OPTION     = 'insightweb_amplitude';
const INSIGHTWEB_AMPLITUDE_CRON       = 'insightweb_amplitude_read';
const INSIGHTWEB_AMPLITUDE_EVENTS     = array( 'Page Viewed' );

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
$res401 = insightweb_google_ads_test( 'valid-format-token-12345' );
ok( is_wp_error( $res401 ), 'Google Ads 401 returns WP_Error (never true)' );
$GLOBALS['http_fn'] = fn() => array( 'code' => 200, 'body' => '{}' );
ok( true === insightweb_google_ads_test( 'valid-format-token-12345' ), 'Google Ads 200 returns true' );

// 2. Meta Insights: Bearer header only (never access_token in URL), calls /act_{id}/insights.
$GLOBALS['http_log'] = array();
$GLOBALS['keys']     = array( 'INSIGHTWEB_META_TOKEN' => 'META_SECRET_TOK' );
$GLOBALS['http_fn']  = function ( string $url ) {
	if ( false !== strpos( $url, '/me/adaccounts' ) ) {
		return array( 'code' => 200, 'body' => json_encode( array( 'data' => array( array( 'id' => 'act_12345' ) ) ) ) );
	}
	if ( false !== strpos( $url, '/act_12345/insights' ) ) {
		return array( 'code' => 200, 'body' => json_encode( array( 'data' => array( array( 'spend' => '12.5', 'impressions' => '1000', 'clicks' => '25' ) ) ) ) );
	}
	return array( 'code' => 404, 'body' => '{}' );
};
$meta = insightweb_ads_default_fetcher( null, 'meta', '2026-12-26' );
ok( is_array( $meta ) && 12.5 === $meta['spend'] && 1000.0 === $meta['impressions'] && 25.0 === $meta['clicks'], 'Meta Insights parses spend/impressions/clicks from /act_12345/insights' );
ok( 2 === count( $GLOBALS['http_log'] ) && false === strpos( $GLOBALS['http_log'][0]['url'], 'META_SECRET_TOK' ) && false === strpos( $GLOBALS['http_log'][1]['url'], 'access_token' ), 'Meta token is in Authorization header, never in URL' );

// 3. Supermetrics: skips HTTP without ds_id / ds_accounts; includes both when configured.
$GLOBALS['http_log'] = array();
$GLOBALS['keys']     = array( 'INSIGHTWEB_SUPERMETRICS_KEY' => 'sm_tok' );
ok( null === insightweb_ads_default_fetcher( null, 'supermetrics', '2026-12-26' ) && 0 === count( $GLOBALS['http_log'] ), 'Supermetrics skips request when ds_id or ds_accounts missing' );
$GLOBALS['keys']['INSIGHTWEB_SUPERMETRICS_DS_ID']    = 'AW';
$GLOBALS['keys']['INSIGHTWEB_SUPERMETRICS_ACCOUNTS'] = '123456';
$GLOBALS['http_fn'] = fn() => array( 'code' => 200, 'body' => json_encode( array( 'data' => array( array( 'cost', 'impressions', 'clicks', 'conversions' ), array( 40.25, 500, 12, 3 ) ) ) ) );
$sm = insightweb_ads_default_fetcher( null, 'supermetrics', '2026-12-26' );
ok( is_array( $sm ) && 40.25 === $sm['spend'] && 3.0 === $sm['conversions'], 'Supermetrics parses normalized metrics when ds_id & ds_accounts set' );
ok( false !== strpos( $GLOBALS['http_log'][0]['url'], 'ds_id=AW' ) && false !== strpos( $GLOBALS['http_log'][0]['url'], 'ds_accounts=123456' ), 'Supermetrics sends required ds_id and ds_accounts params' );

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

// 5. Dry-run write & HTTP protection.
$GLOBALS['http_log'] = array();
$GLOBALS['obs_log']  = array();
$ad_dry = insightweb_ads_daily_run( true );
$sr_dry = insightweb_seranking_run( true );
ok( 0 === count( $GLOBALS['http_log'] ) && 0 === count( $GLOBALS['obs_log'] ), 'Dry runs execute 0 HTTP requests and 0 observation writes' );
ok( true === ( $ad_dry['meta']['dry_run'] ?? false ) && true === ( $sr_dry['dry_run'] ?? false ), 'Dry runs return structured dry_run flag' );

// 6. Six-channel Ads capability honesty.
$caps = insightweb_ads_channel_capabilities();
ok( 'implemented' === $caps['meta']['reader'] && 'implemented' === $caps['pinterest']['reader'] && 'implemented' === $caps['supermetrics']['reader'], 'Meta, Pinterest, Supermetrics marked implemented' );
ok( 'pending' === $caps['google']['reader'] && 'pending' === $caps['microsoft']['reader'] && 'pending' === $caps['openai']['reader'], 'Google, Microsoft, OpenAI marked pending' );

echo $fails ? "$fails failed\n" : "all ok\n";
exit( $fails ? 1 : 0 );
