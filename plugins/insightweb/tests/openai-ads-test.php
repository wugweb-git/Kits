<?php
/**
 * Tests (no WordPress, no network) for the OpenAI ads adapter (includes/integrations/openai.php): the endpoints on the ads
 * host, the time range as unix_range items on full hours in the account's timezone, the timezone read from OpenAI's own
 * 400 answer, the account and campaign totals, the pixel id, the recent-events count, the monthly cap, the offer line, the
 * card's status and the messages. The write to OpenAI's event host must not be in the module.
 *
 * The 400 answers are the live ones from test.wugweb.com (the owner's Advertiser key, 11 Dec 2026).
 *
 * Usage: php plugins/insightweb/tests/openai-ads-test.php
 *
 * @package insightweb
 */

if ( ! function_exists( 'wp_strip_all_tags' ) ) {
	function wp_strip_all_tags( $s, $b = false ) { return trim( strip_tags( preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', (string) $s ) ) ); } // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- stands in for WordPress's own.
}

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
function __( $s ) { return $s; }
function add_action() {}
function add_filter() {}
function apply_filters( $t, $v ) { return $v; }
require dirname( __DIR__ ) . '/includes/integrations/openai.php';

$fail = 0;
function chk( $ok, $what ) { global $fail; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n"; if ( ! $ok ) { ++$fail; } }

$now = 1765432100; // 2025-12-11 05:48 UTC, a fixed time for the window and due checks
$live_tz_msg = "time_ranges.start must be a full-hour unix timestamp in the ad account timezone 'Asia/Kolkata' (minute and second must be 0). Try time_ranges.start=1794526200";
$live_dup    = 'Duplicate parameter. Use the array syntax for time_ranges[].';

// Endpoints are on the ads host and never carry the key; the write host is not in the module.
chk( 'https://api.ads.openai.com/v1/ad_account/insights?aggregation_level=ad_account' === insightweb_openai_endpoint( 'ad_account/insights', array( 'aggregation_level' => 'ad_account' ) ), 'endpoints are built on api.ads.openai.com v1, in order' );
chk( false === strpos( insightweb_openai_endpoint( 'ad_account/insights' ), 'Bearer' ), 'an address holds no key' );
chk( false === strpos( (string) file_get_contents( dirname( __DIR__ ) . '/includes/integrations/openai.php' ), 'bzr.openai.com' ), 'the write host is not in the module' );

// One time-range item: a unix_range with start and end in Unix seconds, type first.
chk( '{"type":"unix_range","start":1,"end":2}' === insightweb_openai_range_item( 1, 2 ), 'a range item is {"type":"unix_range","start":…,"end":…}' );

// Full hours in a timezone: the live example is on the hour in Kolkata and on the half hour in UTC.
chk( insightweb_openai_full_hour( 1794526200, 'Asia/Kolkata' ), 'the live suggested start is a full hour in Asia/Kolkata' );
chk( ! insightweb_openai_full_hour( 1794526200, 'UTC' ), 'the same start is not a full hour in UTC' );
chk( insightweb_openai_full_hour( 1765411200, 'UTC' ), 'UTC midnight is a full hour in UTC' );

// The window: 28 days ending at local midnight today, in the account's timezone.
$w = insightweb_openai_window( $now, 28, 'UTC' );
chk( 1762992000 === $w['start'] && 1765411200 === $w['end'], 'the UTC window is 2025-11-13 00:00 to 2025-12-11 00:00 UTC' );
$w = insightweb_openai_window( $now, 28, 'Asia/Kolkata' );
chk( 1762972200 === $w['start'] && 1765391400 === $w['end'], 'the Kolkata window is 2025-11-13 00:00 to 2025-12-11 00:00 IST' );
chk( insightweb_openai_full_hour( $w['start'], 'Asia/Kolkata' ) && insightweb_openai_full_hour( $w['end'], 'Asia/Kolkata' ), 'both window ends are full hours in the account timezone' );

// The timezone is read from OpenAI's own 400 answer; anything else is not a timezone.
chk( 'Asia/Kolkata' === insightweb_openai_tz_from_error( $live_tz_msg ), 'the timezone is read from the live 400 answer' );
chk( '' === insightweb_openai_tz_from_error( $live_dup ) && '' === insightweb_openai_tz_from_error( "timezone 'Not/AZone'" ), 'a message without a known timezone gives none' );

// The insights query: one time_ranges[] item (array syntax, never repeated), with the level and granularity.
$q  = insightweb_openai_insights_query( 'ad_account', 1794508200, 1796927400 );
$qs = http_build_query( $q );
chk( 1 === substr_count( $qs, 'time_ranges' ) && false !== strpos( $qs, 'time_ranges%5B%5D=' ), 'time_ranges is sent once, as the array syntax time_ranges[]' );
chk( false !== strpos( $qs, 'aggregation_level=ad_account' ) && false !== strpos( $qs, 'time_granularity=daily' ) && false !== strpos( $qs, 'limit=100' ), 'the account query names the level, daily granularity and a 100-row limit' );
chk( 'https://api.ads.openai.com/v1/ad_account/insights?aggregation_level=ad_account&time_granularity=daily&limit=100&time_ranges%5B%5D=%7B%22type%22%3A%22unix_range%22%2C%22start%22%3A1794508200%2C%22end%22%3A1796927400%7D' === insightweb_openai_endpoint( 'ad_account/insights', $q ), 'the corrected account URL for the owner\'s window is exactly as the card sends it' );
$cq = insightweb_openai_insights_query( 'campaign', 1794508200, 1796927400 );
chk( false !== strpos( http_build_query( $cq ), 'aggregation_level=campaign' ) && false !== strpos( http_build_query( $cq ), 'time_granularity=none' ), 'the campaign query uses level campaign and no granularity split' );

// Totals from the account rows; ratios come from the summed totals, and a zero denominator gives 0.
$json = array(
	'object' => 'list',
	'count'  => 2,
	'data'   => array(
		array( 'spend' => 18.42, 'impressions' => 1200, 'clicks' => 36, 'conversions' => 4 ),
		array( 'spend' => 6.58, 'impressions' => 800, 'clicks' => 14, 'conversions' => 0 ),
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

// Zero rows is a result, not an error: "no ad activity in the period".
chk( 'No ad activity in the period.' === insightweb_openai_activity_line( insightweb_openai_totals( array( 'data' => array() ) ) ), 'zero rows say no ad activity in the period' );
chk( false !== strpos( insightweb_openai_activity_line( $t ), 'spend $25.00' ), 'with rows the line gives the spend' );

// Campaign rows: one per campaign with an id; rows without an id are left out.
$camp = insightweb_openai_campaign_rows( array( 'data' => array(
	array( 'campaign_id' => 'cmpn_101', 'spend' => 18.42, 'clicks' => 36, 'conversions' => 4 ),
	array( 'spend' => 1.0 ),
) ) );
chk( 1 === count( $camp ) && 'cmpn_101' === $camp[0]['campaign_id'] && 18.42 === $camp[0]['spend'], 'campaign rows keep the id, spend, clicks and conversions; no-id rows are left out' );

// Errors: OpenAI's own message is shown on the card, in full, with the key taken out.
$secret = 'sk-adv-SECRET-123';
chk( 'OpenAI answered 400: ' . $live_tz_msg === insightweb_openai_reason( array( 'error' => array( 'message' => $live_tz_msg ) ), $secret, 400 ), 'a 400 shows OpenAI\'s own message in full' );
chk( false !== strpos( insightweb_openai_reason( array( 'error' => array( 'message' => $live_dup ) ), $secret, 400 ), $live_dup ), 'the duplicate-parameter 400 shows its message' );
$r = insightweb_openai_reason( array( 'error' => array( 'message' => 'Missing or invalid SDK key' ) ), $secret, 401 );
chk( false !== strpos( $r, 'refused the key' ) && false === strpos( $r, $secret ), 'a refused key says so, and the key is not shown' );
$r = insightweb_openai_reason( array( 'error' => array( 'message' => 'You do not have access.' ) ), $secret, 403 );
chk( false !== strpos( $r, 'Advertiser' ) && false !== strpos( $r, 'You do not have access.' ), 'a refused read names the Advertiser key and OpenAI\'s message' );
chk( false !== strpos( insightweb_openai_reason( array(), $secret, 429 ), 'rate limit' ), 'a 429 says the rate limit was reached' );
chk( 0 === strpos( insightweb_openai_reason( array( 'message' => 'Oops' ), $secret, 500 ), 'OpenAI answered 500' ), 'any other reply names the status' );

// Pixel id: one typed field, letters, digits, dash, underscore; up to 64.
chk( 'pix_123-ABC' === insightweb_openai_pixel_id( ' pix_123-ABC ' ), 'a pixel id is trimmed and kept' );
chk( '' === insightweb_openai_pixel_id( 'pix 1;drop' ) && '' === insightweb_openai_pixel_id( str_repeat( 'a', 65 ) ) && '' === insightweb_openai_pixel_id( '' ), 'a pixel id with spaces, symbols or over 64 characters is refused' );

// Recent events and calls.
chk( 3 === insightweb_openai_events_count( array( 'data' => array( array(), array(), array() ) ) ) && 0 === insightweb_openai_events_count( array() ), 'the count of events is the number in data' );
chk( 3 === insightweb_openai_calls_per_day( true ) && 2 === insightweb_openai_calls_per_day( false ), 'three calls a day with a pixel, two without' );
chk( 93 === INSIGHTWEB_OPENAI_CAP && 28 === INSIGHTWEB_OPENAI_DAYS, 'the monthly cap is 93 calls; the read window is 28 days' );
chk( insightweb_openai_within( array( 'month' => '2026-12', 'calls' => 90 ), '2026-12', 3, INSIGHTWEB_OPENAI_CAP ), 'a day that fits the cap is allowed' );
chk( ! insightweb_openai_within( array( 'month' => '2026-12', 'calls' => 91 ), '2026-12', 3, INSIGHTWEB_OPENAI_CAP ), 'a day past the cap is refused' );
chk( insightweb_openai_within( array( 'month' => '2026-11', 'calls' => 93 ), '2026-12', 3, INSIGHTWEB_OPENAI_CAP ), 'the count starts again in a new month' );

// Once a day: not within 20 hours of the last read, whether it passed or failed.
chk( insightweb_openai_due( array(), $now ), 'a read is due when none has run' );
chk( ! insightweb_openai_due( array( 'last' => array( 'at' => $now - 2 * 3600, 'ok' => true ) ), $now ), 'no second read within 20 hours' );
chk( insightweb_openai_due( array( 'last' => array( 'at' => $now - 25 * 3600, 'ok' => true ) ), $now ), 'a read is due a day later' );

// The offer and the conversion line.
chk( '' !== insightweb_openai_offer_line( 'generic', 'openai' ), 'a generic entry named openai is offered the OpenAI ads kind' );
chk( '' === insightweb_openai_offer_line( 'openai-ads', 'openai' ) && '' === insightweb_openai_offer_line( 'generic', 'openai-conversion' ), 'other entries are not offered it' );
chk( false !== strpos( insightweb_openai_conversion_line(), 'only for sending events' ), 'the card says the openai-conversion key is only for sending events' );

// The card's status.
$rs = insightweb_openai_row_status( array(), null, '' );
chk( 'warn' === $rs['tone'], 'with no key checked the row says nothing is read yet' );
$rs = insightweb_openai_row_status( array( 'passed' => true, 'last' => array( 'at' => 1, 'ok' => false, 'rows' => 0, 'error' => 'Account read: ' . $live_tz_msg ) ), null, 'x' );
chk( 'error' === $rs['tone'] && false !== strpos( $rs['note'], 'Asia/Kolkata' ), 'a failed read shows OpenAI\'s reason' );
$rs = insightweb_openai_row_status( array( 'passed' => true ), array( 'ok' => false, 'message' => 'Key refused' ), 'x' );
chk( 'error' === $rs['tone'] && false !== strpos( $rs['note'], 'Key refused' ), 'a failed Check shows its reason' );

echo $fail ? "\n$fail failed\n" : "\nAll passed\n";
exit( $fail ? 1 : 0 );
