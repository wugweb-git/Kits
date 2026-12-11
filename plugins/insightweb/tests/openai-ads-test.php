<?php
/**
 * Tests (no WordPress, no network) for the OpenAI ads adapter (includes/integrations/openai.php): the endpoints on the ads
 * host, the 28-day window, the account and campaign totals, the pixel id, the recent-events count, the monthly cap, the
 * offer line for an entry saved as "openai", and the card's status. The write to bzr.openai.com must not be in the module.
 *
 * Usage: php plugins/insightweb/tests/openai-ads-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
function __( $s ) { return $s; }
function add_action() {}
function add_filter() {}
function apply_filters( $t, $v ) { return $v; }
require dirname( __DIR__ ) . '/includes/integrations/openai.php';

$fail = 0;
function chk( $ok, $what ) { global $fail; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n"; if ( ! $ok ) { ++$fail; } }

$now = 1765432100; // a fixed time for the window and due checks

// Endpoints are on the ads host, never carry the key, and the write host is not in the module at all.
chk( 'https://api.ads.openai.com/v1/ad_account/insights?aggregation_level=ad_account' === insightweb_openai_endpoint( 'ad_account/insights', array( 'aggregation_level' => 'ad_account' ) ), 'endpoints are built on api.ads.openai.com v1, in order' );
chk( false === strpos( insightweb_openai_endpoint( 'ad_account/insights' ), 'Bearer' ), 'an address holds no key' );
chk( false === strpos( (string) file_get_contents( dirname( __DIR__ ) . '/includes/integrations/openai.php' ), 'bzr.openai.com' ), 'the write host (bzr.openai.com) is not in the module' );

// The 28-day window: since and until as dates; until is today, inclusive.
$d = insightweb_openai_dates( $now, 28 );
chk( '2025-11-13' === $d['since'] && '2025-12-11' === $d['until'], 'the window is the last 28 days, since to until' );
$tr = json_decode( insightweb_openai_time_ranges( $now, 28 ), true );
chk( 'date_range' === ( $tr['type'] ?? '' ) && '2025-11-13' === ( $tr['since'] ?? '' ) && 'UTC' === ( $tr['timezone'] ?? '' ), 'the time range is a date_range JSON object in UTC' );

// Errors in plain words; the key never appears in them.
$secret = 'sk-admin-SECRET-123';
$r      = insightweb_openai_reason( array( 'message' => 'Incorrect API key provided: ' . $secret ), $secret, 401 );
chk( false !== strpos( $r, 'refused the key' ) && false === strpos( $r, $secret ), 'a refused key says so, and OpenAI\'s message is not shown with the key' );
$r = insightweb_openai_reason( array( 'message' => 'Missing or invalid SDK key' ), $secret, 403 );
chk( false !== strpos( $r, 'Advertiser' ) && false !== strpos( $r, 'Missing or invalid SDK key' ), 'a refused read names the Advertiser key and OpenAI\'s message' );
chk( false !== strpos( insightweb_openai_reason( array(), $secret, 429 ), 'rate limit' ), 'a 429 says the rate limit was reached' );
chk( 0 === strpos( insightweb_openai_reason( array( 'message' => 'Oops' ), $secret, 500 ), 'OpenAI answered 500' ), 'any other reply names the status' );

// Account totals from the ad-account insights rows; ratios come from the summed totals, and a zero divides to 0.
$json = array(
	'object' => 'list',
	'count'  => 2,
	'data'   => array(
		array( 'spend' => 18.42, 'impressions' => 1200, 'clicks' => 36, 'conversions' => 4, 'ctr' => 0.03, 'readable_time' => '2026-11-14' ),
		array( 'spend' => 6.58, 'impressions' => 800, 'clicks' => 14, 'conversions' => 0, 'ctr' => 0.0175, 'readable_time' => '2026-11-15' ),
	),
	'has_more' => false,
	'last_id'  => 'x',
);
$t = insightweb_openai_totals( $json );
chk( 25.0 === $t['spend'] && 2000 === $t['impressions'] && 50 === $t['clicks'] && 4 === $t['conversions'], 'totals sum spend, impressions, clicks and conversions over the rows' );
chk( 2 === $t['days'] && 0.025 === $t['ctr'] && 0.5 === $t['cpc'] && 12.5 === $t['cpm'] && 6.25 === $t['cpa'], 'ctr, cpc, cpm and cpa come from the totals' );
$z = insightweb_openai_totals( array( 'data' => array( array( 'spend' => 0, 'impressions' => 0, 'clicks' => 0, 'conversions' => 0 ) ) ) );
chk( 0.0 === $z['ctr'] && 0.0 === $z['cpc'] && 0.0 === $z['cpm'] && 0.0 === $z['cpa'], 'a zero denominator gives 0, not an error' );
chk( 0 === insightweb_openai_totals( array() )['days'], 'an empty answer gives no days' );

// Campaign rows: one per campaign with an id; rows without an id are left out.
$camp = insightweb_openai_campaign_rows( array( 'data' => array(
	array( 'campaign_id' => 'cmpn_101', 'spend' => 18.42, 'clicks' => 36, 'conversions' => 4 ),
	array( 'spend' => 1.0 ),
) ) );
chk( 1 === count( $camp ) && 'cmpn_101' === $camp[0]['campaign_id'] && 18.42 === $camp[0]['spend'], 'campaign rows keep the id, spend, clicks and conversions; no-id rows are left out' );

// Pixel id: one typed field, letters, digits, dash, underscore; up to 64.
chk( 'pix_123-ABC' === insightweb_openai_pixel_id( ' pix_123-ABC ' ), 'a pixel id is trimmed and kept' );
chk( '' === insightweb_openai_pixel_id( 'pix 1;drop' ) && '' === insightweb_openai_pixel_id( str_repeat( 'a', 65 ) ) && '' === insightweb_openai_pixel_id( '' ), 'a pixel id with spaces, symbols or over 64 characters is refused' );

// Recent events: the count of the events returned in the last window.
chk( 3 === insightweb_openai_events_count( array( 'data' => array( array(), array(), array() ) ) ), 'the count of events is the number in data' );
chk( 0 === insightweb_openai_events_count( array() ), 'no events gives 0' );

// Calls a day: 3 with a pixel (account, campaign, events), 2 without; the cap is 31 days of 3.
chk( 3 === insightweb_openai_calls_per_day( true ) && 2 === insightweb_openai_calls_per_day( false ), 'three calls a day with a pixel, two without' );
chk( 93 === INSIGHTWEB_OPENAI_CAP && 28 === INSIGHTWEB_OPENAI_DAYS, 'the monthly cap is 93 calls (31 days of three); the read window is 28 days' );
chk( insightweb_openai_within( array( 'month' => '2026-12', 'calls' => 90 ), '2026-12', 3, INSIGHTWEB_OPENAI_CAP ), 'a day that fits the cap is allowed' );
chk( ! insightweb_openai_within( array( 'month' => '2026-12', 'calls' => 91 ), '2026-12', 3, INSIGHTWEB_OPENAI_CAP ), 'a day past the cap is refused' );
chk( insightweb_openai_within( array( 'month' => '2026-11', 'calls' => 93 ), '2026-12', 3, INSIGHTWEB_OPENAI_CAP ), 'the count starts again in a new month' );

// Once a day: not within 20 hours of the last read, whether it passed or failed.
chk( insightweb_openai_due( array(), $now ), 'a read is due when none has run' );
chk( ! insightweb_openai_due( array( 'last' => array( 'at' => $now - 2 * 3600, 'ok' => true ) ), $now ), 'no second read within 20 hours' );
chk( ! insightweb_openai_due( array( 'last' => array( 'at' => $now - 2 * 3600, 'ok' => false ) ), $now ), 'a failed read is not retried within 20 hours' );
chk( insightweb_openai_due( array( 'last' => array( 'at' => $now - 25 * 3600, 'ok' => true ) ), $now ), 'a read is due a day later' );

// The offer: an entry saved as a generic key whose label says openai is told how to become OpenAI ads; the owner changes it.
chk( '' !== insightweb_openai_offer_line( 'generic', 'openai' ), 'a generic entry named openai is offered the OpenAI ads kind' );
chk( '' === insightweb_openai_offer_line( 'openai-ads', 'openai' ), 'an entry already of the OpenAI ads kind is not offered it again' );
chk( '' === insightweb_openai_offer_line( 'generic', 'openai-conversion' ) && '' === insightweb_openai_offer_line( 'generic', 'meta' ), 'other entries are not offered it' );

// The card: its own words; the conversion key line is always said.
$rs = insightweb_openai_row_status( array(), null, '' );
chk( 'warn' === $rs['tone'], 'with no key checked the row says nothing is read yet' );
$rs = insightweb_openai_row_status( array( 'passed' => true, 'checked' => $now ), null, 'x' );
chk( 'ok' === $rs['tone'] && 'Key checked' === $rs['label'], 'a passed key with no read yet is shown as checked' );
$rs = insightweb_openai_row_status( array( 'passed' => true, 'last' => array( 'at' => 1, 'ok' => false, 'rows' => 0, 'error' => 'OpenAI answered 403.' ) ), null, 'x' );
chk( 'error' === $rs['tone'] && false !== strpos( $rs['note'], '403' ), 'a failed read shows its reason' );
$rs = insightweb_openai_row_status( array( 'passed' => true ), array( 'ok' => false, 'message' => 'Key refused' ), 'x' );
chk( 'error' === $rs['tone'] && false !== strpos( $rs['note'], 'Key refused' ), 'a failed Check shows its reason' );
chk( false !== strpos( insightweb_openai_conversion_line(), 'only for sending events' ), 'the card says the openai-conversion key is only for sending events, which the plugin does not do' );

echo $fail ? "\n$fail failed\n" : "\nAll passed\n";
exit( $fail ? 1 : 0 );
