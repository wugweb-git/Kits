<?php
/**
 * Tests (no WordPress) for the REST reader's pure parts: finding the list in a response, guessing and applying the field
 * mapping, validating the form.
 *
 * Usage: php plugins/insightweb/tests/rest-reader-test.php
 *
 * @package insightweb
 */

if ( ! function_exists( 'wp_strip_all_tags' ) ) {
	function wp_strip_all_tags( $s, $b = false ) { return trim( strip_tags( preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', (string) $s ) ) ); } // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- stands in for WordPress's own.
}

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
function __( $s ) { return $s; }
function esc_url_raw( $u, $p = null ) { return preg_match( '#^https://[^ ]+$#', $u ) ? $u : ''; }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function add_action() {}
function add_filter() {}
require dirname( __DIR__ ) . '/includes/integrations/rest-reader.php';
require dirname( __DIR__ ) . '/includes/integrations/custom-integrations.php';

$fail = 0;
function chk( $ok, $what ) { global $fail; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n"; if ( ! $ok ) { ++$fail; } }

$resp = json_decode( '{"status":"ok","data":{"items":[{"keyword":"Red Panda","rank":4,"url":"https://x.test/p","meta":{"checked":"2026-11-01"},"volume":90},{"keyword":"snow leopard","rank":12,"url":"https://x.test/s"},{"rank":3}]}}', true );
chk( insightweb_reader_list( $resp ) === $resp['data']['items'], 'the list is found without a path, two levels down' );
chk( insightweb_reader_list( $resp, 'data.items' ) === $resp['data']['items'], 'the list is found with a path' );
chk( null === insightweb_reader_list( $resp, 'data.nothing' ) && null === insightweb_reader_list( array( 'a' => 1 ) ), 'a missing list is null' );
chk( insightweb_reader_list( $resp['data']['items'] ) === $resp['data']['items'], 'a bare list is the list' );

$guess = insightweb_reader_guess( $resp['data']['items'][0] );
chk( 'keyword' === $guess['keyword'] && 'rank' === $guess['position'] && 'url' === $guess['page'] && 'meta.checked' === $guess['date'], 'the mapping is guessed from field names, nested ones too' );
chk( '' === $guess['clicks'], 'a field that is not there stays empty' );

$rows = insightweb_reader_rows( $resp, array( 'path' => 'data.items', 'map' => $guess ) );
chk( 2 === count( $rows ), 'a record without a keyword is left out' );
chk( 'Red Panda' === $rows[0]['keyword'] && 4 === $rows[0]['position'] && '2026-11-01' === $rows[0]['date'] && ! isset( $rows[1]['date'] ), 'values come through; absent ones are absent' );

list( $ok, $err ) = insightweb_reader_validate( array( 'url' => 'https://api.example.test/v1/x', 'method' => 'post', 'body' => '{"d":"{domain}"}', 'path' => 'data.items', 'map' => array( 'keyword' => 'keyword', 'position' => 'ra<nk' ), 'on' => '1' ) );
chk( ! $err && 'POST' === $ok['method'] && $ok['on'] && 'rank' === $ok['map']['position'], 'a valid setup is cleaned and kept' );
list( , $err ) = insightweb_reader_validate( array( 'url' => 'http://insecure.test/', 'body' => '' ) );
chk( 1 === count( $err ), 'an http address is refused' );
list( , $err ) = insightweb_reader_validate( array( 'url' => 'https://a.test/', 'body' => '{bad' ) );
chk( in_array( 'The body is not valid JSON.', $err, true ), 'a body that is not JSON is refused' );

// Placeholders: a name nothing fills, a copied example's stand-ins, and the names the plugin fills itself.
chk( in_array( 'API_VERSION', insightweb_reader_unfilled( 'https://graph.facebook.com/API_VERSION/act_AD_ACCOUNT_ID/insights' ), true ), 'API_VERSION is a placeholder' );
chk( in_array( 'AD_ACCOUNT_ID', insightweb_reader_unfilled( 'https://graph.facebook.com/v27.0/act_AD_ACCOUNT_ID/insights' ), true ) || in_array( 'ACCOUNT_ID', insightweb_reader_unfilled( 'https://graph.facebook.com/v27.0/act_AD_ACCOUNT_ID/insights' ), true ), 'act_AD_ACCOUNT_ID is a placeholder' );
chk( array( '{account}' ) === insightweb_reader_unfilled( 'https://x.test/{account}?d={domain}&s={start}&e={end}' ), '{account} is refused; {domain}, {start} and {end} are filled in' );
chk( array() === insightweb_reader_unfilled( 'https://x.test/{account}', array( 'account' => '123' ) ), 'a value given for {account} clears it' );
chk( array() === insightweb_reader_unfilled( 'https://x.test/?columns=SPEND_IN_DOLLAR,IMPRESSION_1&granularity=DAY' ), 'real column names are not taken for placeholders' );
chk( array( '<PIXEL-ID>' ) === insightweb_reader_unfilled( 'https://bzr.openai.com/v1/events?pid=<PIXEL-ID>' ), 'angle-bracket stand-ins are refused' );
list( , $err ) = insightweb_reader_validate( array( 'url' => 'https://graph.facebook.com/API_VERSION/act_{account}/insights', 'method' => 'GET' ) );
chk( 1 === count( $err ) && false !== strpos( $err[0], '{account}' ) && false !== strpos( $err[0], 'API_VERSION' ), 'Save names every placeholder it refuses, and sends nothing' );
list( $ok, $err ) = insightweb_reader_validate( array( 'url' => 'https://graph.facebook.com/v27.0/act_{account}/insights', 'method' => 'GET', 'vars' => array( 'account' => '123456' ) ) );
chk( ! $err && array( 'account' => '123456' ) === $ok['vars'], 'a value given in the form is kept with the setup' );

// A body is sent only with POST.
list( , $err ) = insightweb_reader_validate( array( 'url' => 'https://bzr.openai.com/v1/events?pid=1', 'method' => 'GET', 'body' => '{"data":[]}' ) );
chk( 1 === count( $err ) && false !== strpos( $err[0], 'only with POST' ), 'a body with GET is refused, with the reason' );

// Warnings: an events address, and JSON inside a string in the body.
chk( 1 === count( insightweb_reader_warnings( array( 'url' => 'https://bzr.openai.com/v1/events?pid=1', 'body' => '' ) ) ), 'an address that sends events is warned about' );
chk( array() === insightweb_reader_warnings( array( 'url' => 'https://api.example.test/v1/rows', 'body' => '{"limit":5}' ) ), 'a plain body and address raise no warning' );
$w = insightweb_reader_warnings( array( 'url' => 'https://api.ads.openai.com/v1/conversions/insights', 'body' => '{"time_ranges":["{\"type\":\"date_range\"}"]}' ) );
chk( 1 === count( $w ) && false !== strpos( $w[0], 'time_ranges' ), 'JSON inside a string in the body is warned about, by name' );

// Expansion: the last 28 days, and the owner's values.
$now = 1800000000;
$exp = insightweb_reader_expand( '{start}|{end}|{domain}|{account}', array( 'account' => '42' ), 'site.test', $now );
$parts = explode( '|', $exp );
$days  = ( strtotime( $parts[1] ) - strtotime( $parts[0] ) ) / 86400;
chk( 27 === (int) $days && 'site.test' === $parts[2] && '42' === $parts[3], 'start and end are 28 days inclusive; domain and values are filled' );

// The service's own message, trimmed and without markup.
chk( 'The service answered 400. Bad request.' === insightweb_service_message( 400, '{"error":{"message":"<b>Bad</b>   request."}}' ), 'the service message is trimmed and stripped of markup' );
chk( 'The service answered 401.' === insightweb_service_message( 401, '<html>denied</html>' ), 'a body that is not JSON gives the status only' );
chk( 'The service answered 401. Invalid token.' === insightweb_service_message( 401, '{"code":2,"message":"Invalid token."}' ), 'a top-level message is used too' );

// Status of automatic reading.
chk( 'not_set' === insightweb_reader_status( array(), '' )['state'], 'no address: reading is not set up' );
chk( 'off' === insightweb_reader_status( array( 'url' => 'https://a.test/' ), '' )['state'], 'an address with reading off is off' );
chk( 'never' === insightweb_reader_status( array( 'url' => 'https://a.test/', 'on' => true ), '' )['state'], 'reading on, no run yet: never' );
$f = insightweb_reader_status( array( 'url' => 'https://a.test/', 'on' => true, 'last' => array( 'at' => 1, 'error' => 'The service answered 401.' ) ), '7 Dec 2026, 07:53' );
chk( 'failed' === $f['state'] && false !== strpos( $f['message'], 'failed: The service answered 401.' ), 'a failed read says so, with the service status' );
chk( 'ok' === insightweb_reader_status( array( 'url' => 'https://a.test/', 'on' => true, 'last' => array( 'at' => 1, 'rows' => 3, 'skipped' => 0 ) ), 'x' )['state'], 'a good read is ok' );

// The row's status line: never "Connected" over a failed read.
$rs_failed = array( 'state' => 'failed', 'message' => 'Last read x failed: The service answered 401.' );
$rs_ok     = array( 'state' => 'ok', 'message' => 'Last read x: 3 stored, 0 skipped.' );
$rs_never  = array( 'state' => 'never', 'message' => 'Set to read every day. No read has run yet.' );
$bad_check = array( 'ok' => false, 'message' => 'The service answered 401.', 'at' => 1 );
$good      = array( 'ok' => true, 'message' => 'OK', 'at' => 1 );
$s1 = insightweb_custom_status( $rs_failed, null, '' );
chk( 'Read failed' === $s1['label'] && 'error' === $s1['tone'], 'a failed read is "Read failed", never Connected' );
$s2 = insightweb_custom_status( $rs_never, $bad_check, 'x' );
chk( 'Check failed' === $s2['label'] && 'error' === $s2['tone'] && false !== strpos( $s2['note'], 'failed' ), 'a failed key check shows as failed' );
chk( 'Reading' === insightweb_custom_status( $rs_ok, $good, 'x' )['label'], 'a good read is Reading' );
chk( 'Key saved' === insightweb_custom_status( $rs_never, null, '' )['label'], 'a key with nothing else is "Key saved", not Connected' );
chk( 'Key checked' === insightweb_custom_status( $rs_never, $good, 'x' )['label'], 'a passed check with reading off is "Key checked"' );

// Presets: documented shapes only.
$p = insightweb_reader_presets();
chk( 'query' === $p['meta-insights']['placement'] && 'access_token' === $p['meta-insights']['param'] && 'GET' === $p['meta-insights']['method'], 'Meta takes the key as access_token, with GET' );
chk( false !== strpos( $p['meta-insights']['url'], 'graph.facebook.com/{api_version}/act_{account}/insights' ), 'Meta address uses the version and account as named values' );
chk( 'bearer' === $p['pinterest-ads']['placement'] && '' === $p['pinterest-ads']['body'], 'Pinterest sends Bearer and no body' );
$oa = json_decode( $p['openai-conversion-insights']['body'], true );
$tr = is_array( $oa ) && isset( $oa['time_ranges'][0] ) ? json_decode( $oa['time_ranges'][0], true ) : null;
chk( 'POST' === $p['openai-conversion-insights']['method'] && 'campaign' === ( $oa['aggregation_level'] ?? '' ), 'OpenAI conversion insights: POST with the campaign level' );
chk( is_array( $tr ) && 'date_range' === $tr['type'] && isset( $tr['since'], $tr['until'] ) && ! isset( $tr['start'] ), 'OpenAI time range uses since and until for date_range' );
chk( array() === insightweb_reader_unfilled( $p['openai-conversion-insights']['url'] ) && array() === insightweb_reader_unfilled( $p['openai-conversion-insights']['body'] ), 'the OpenAI preset holds no placeholders to fill' );
$pv = insightweb_reader_validate( array( 'url' => $p['openai-conversion-insights']['url'], 'method' => 'POST', 'body' => $p['openai-conversion-insights']['body'] ) );
chk( array() === $pv[1], 'the OpenAI preset passes Save' );

// Key placement from the custom integration's definition.
$pa = insightweb_custom_auth_parts( array( 'type' => 'key', 'header' => '', 'query_param' => 'access_token' ), 'tok en', 'https://graph.facebook.com/v27.0/x' );
chk( 'https://graph.facebook.com/v27.0/x?access_token=tok%20en' === $pa[0] && array() === $pa[1], 'a query parameter is added to the address, encoded' );
$pb = insightweb_custom_auth_parts( array( 'type' => 'key', 'header' => 'X-Api-Key', 'query_param' => '' ), 'k1', 'https://a.test/' );
chk( array( 'X-Api-Key' => 'k1' ) === $pb[1] && 'https://a.test/' === $pb[0], 'a header name sends the key in that header' );
$pc = insightweb_custom_auth_parts( array( 'type' => 'key', 'header' => '', 'query_param' => '' ), 'k2', 'https://a.test/' );
chk( array( 'Authorization' => 'Bearer k2' ) === $pc[1], 'with neither, the key is a Bearer token' );
chk( array( 'https://a.test/' => 'x' ) !== array_flip( array( 'https://a.test/' ) ) && array() === insightweb_custom_auth_parts( array( 'type' => 'url' ), 'v', 'https://a.test/' )[1], 'an address (url) type sends no key header' );

// The owner's existing conversion body: start and end under date_range, fixed dates. Warned, never rewritten.
$owner = insightweb_reader_warnings( array(
	'url'  => 'https://api.ads.openai.com/v1/conversions/insights',
	'body' => '{"aggregation_level":"campaign","time_ranges":["{\"type\":\"date_range\",\"start\":\"2026-11-04\",\"end\":\"2026-12-04\"}"]}',
) );
$joined = implode( ' | ', $owner );
chk( false !== strpos( $joined, 'since and until' ), 'a date_range with start and end is warned: since and until' );
chk( false !== strpos( $joined, 'fixed dates' ) && false !== strpos( $joined, '{start} and {end}' ), 'fixed dates are warned, and {start} and {end} are offered' );
chk( false !== strpos( $joined, 'JSON inside a string' ), 'the JSON-in-string warning still applies' );
$pw = insightweb_reader_warnings( array( 'url' => $p['openai-conversion-insights']['url'], 'body' => $p['openai-conversion-insights']['body'] ) );
chk( false === strpos( implode( ' | ', $pw ), 'since and until' ) && false === strpos( implode( ' | ', $pw ), 'fixed dates' ), 'the documented OpenAI preset raises no range or date warning' );
chk( false !== strpos( $p['pinterest-ads']['help'], 'Unverified' ) && false !== strpos( $p['pinterest-ads']['help'], 'Fetch sample' ), 'Pinterest help says unverified and to Fetch sample first' );

// Placeholder fields (owner, "meta"): every stand-in takes a value; the value goes in at send time; act_ is not doubled.
chk( array() === insightweb_reader_unfilled( 'https://graph.facebook.com/API_VERSION/act_AD_ACCOUNT_ID/insights', array( 'api_version' => 'v27.0', 'ad_account_id' => '123' ) ), 'values for API_VERSION and AD_ACCOUNT_ID clear both' );
chk( 'https://graph.facebook.com/v27.0/act_123/insights' === insightweb_reader_expand( 'https://graph.facebook.com/API_VERSION/act_AD_ACCOUNT_ID/insights', array( 'api_version' => 'v27.0', 'ad_account_id' => '123' ), 'site.test', $now ), 'the values are put in at send time: 123 gives act_123' );
chk( 'https://graph.facebook.com/v27.0/act_123/insights' === insightweb_reader_expand( 'https://graph.facebook.com/API_VERSION/act_AD_ACCOUNT_ID/insights', array( 'api_version' => 'v27.0', 'ad_account_id' => 'act_123' ), 'site.test', $now ), 'a value of act_123 does not double the act_ prefix' );
chk( 'https://x.test/?pid=abc' === insightweb_reader_expand( 'https://x.test/?pid=<PIXEL-ID>', array( 'pixelid' => 'abc' ), 'site.test', $now ), 'angle-bracket stand-ins take a value too' );
chk( function_exists( 'insightweb_reader_label' ) && 'API version' === insightweb_reader_label( 'API_VERSION' ) && 'Ad account ID' === insightweb_reader_label( 'AD_ACCOUNT_ID' ) && 'Account' === insightweb_reader_label( '{account}' ) && 'Pixel ID' === insightweb_reader_label( '<PIXEL-ID>' ), 'labels are plain words, with API and ID kept' );
list( , $err ) = insightweb_reader_validate( array( 'url' => 'https://graph.facebook.com/API_VERSION/act_AD_ACCOUNT_ID/insights', 'method' => 'GET' ) );
chk( 1 === count( $err ) && false !== strpos( $err[0], 'API version' ) && false !== strpos( $err[0], 'Ad account ID' ), 'Save names the empty fields in plain words' );
$sec = 'sk-secret-123';
list( $ok, $err ) = insightweb_reader_validate( array( 'url' => 'https://graph.facebook.com/v27.0/act_{account}/insights', 'method' => 'GET', 'vars' => array( 'account' => $sec ) ), $sec );
chk( ! isset( $ok['vars']['account'] ) && false !== strpos( implode( ' ', $err ), 'cannot hold the key' ) && false === strpos( implode( ' ', $err ), $sec ), 'a value field refuses the saved key, and the key is not echoed' );
list( $ok, $err ) = insightweb_reader_validate( array( 'url' => 'https://graph.facebook.com/v27.0/act_{account}/insights', 'method' => 'GET', 'vars' => array( 'account' => '123456' ) ), $sec );
chk( ! $err && '123456' === $ok['vars']['account'], 'a value that is not the key is kept' );
$rs_once = insightweb_custom_status( array( 'state' => 'failed', 'message' => 'Last read x failed: The service answered 401.' ), null, '' );
chk( 'Read failed' === $rs_once['label'] && false === strpos( $rs_once['note'], 'The service answered 401' ), 'a failed read keeps the short pill; its reason is shown once, in the red box' );
$meta = array( 'data' => array( array( 'campaign_name' => 'A', 'spend' => '1.20' ), array( 'campaign_name' => 'B', 'spend' => '2.00' ) ) );
chk( $meta['data'] === insightweb_reader_list( $meta ) && $meta['data'] === insightweb_reader_list( $meta, 'data' ), 'a Meta answer keeps its rows under data, found blank or with the path data' );

echo $fail ? "FAILED\n" : "All passed\n";
exit( $fail ? 1 : 0 );
