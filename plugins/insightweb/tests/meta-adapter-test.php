<?php
/**
 * Tests (no WordPress, no network) for the Meta adapter's pure parts (includes/integrations/meta.php): the endpoint on
 * the one Graph version, the granted and missing permissions, the plain-words reason for an error (no token in it), the
 * rows of the ads and Page reads, the monthly call cap, the account pick and the account lists (no Page token kept).
 *
 * Usage: php plugins/insightweb/tests/meta-adapter-test.php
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
require dirname( __DIR__ ) . '/includes/integrations/meta.php';

$fail = 0;
function chk( $ok, $what ) { global $fail; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n"; if ( ! $ok ) { ++$fail; } }

// One Graph version, one place. The endpoint is built from it and never carries a token.
chk( 'v27.0' === INSIGHTWEB_META_GRAPH, 'the Graph version is v27.0, as one constant' );
chk( 'https://graph.facebook.com/v27.0/me/permissions' === insightweb_meta_endpoint( 'me/permissions' ), 'an endpoint is built on graph.facebook.com with that version' );
$ep = insightweb_meta_endpoint( 'act_123/insights', array( 'level' => 'campaign', 'date_preset' => 'last_28d' ) );
chk( false !== strpos( $ep, 'level=campaign&date_preset=last_28d' ), 'query values are added in order' );
chk( false === strpos( $ep, 'access_token' ), 'the token is never put in an address (it goes in the Authorization header)' );

// Permissions: only granted ones count; each read names what it needs.
$perms = array( 'data' => array(
	array( 'permission' => 'ads_read', 'status' => 'granted' ),
	array( 'permission' => 'pages_show_list', 'status' => 'declined' ),
	array( 'permission' => 'pages_read_engagement', 'status' => 'granted' ),
) );
chk( array( 'ads_read', 'pages_read_engagement' ) === insightweb_meta_granted( $perms ), 'only granted permissions count' );
chk( array( 'ads_read' ) === insightweb_meta_missing( 'ads', array( 'pages_show_list' ) ), 'the ads read names ads_read when it is missing' );
chk( array( 'pages_show_list', 'pages_read_engagement' ) === insightweb_meta_missing( 'page', array( 'ads_read' ) ), 'the Page read names both Page permissions when they are missing' );
chk( array() === insightweb_meta_missing( 'ads', array( 'ads_read' ) ), 'nothing is missing when the permission is granted' );

// Reasons: plain words, the permission named, the token never shown.
$secret = 'EAAGtokenSECRET123';
$r      = insightweb_meta_reason( array( 'message' => '(#200) Requires ads_read permission', 'code' => 200 ), $secret, 400 );
chk( false !== strpos( $r, 'ads_read' ) && false === strpos( $r, $secret ), 'a missing ads_read is named in plain words' );
$r = insightweb_meta_reason( array( 'message' => 'Error validating access token: Session has expired', 'code' => 190 ), $secret, 400 );
chk( false !== strpos( $r, 'no longer valid' ), 'an expired token says so' );
$r = insightweb_meta_reason( array( 'message' => 'Application request limit reached', 'code' => 4 ), $secret, 429 );
chk( false !== stripos( $r, 'limit' ), 'a rate limit says so' );
$r = insightweb_meta_reason( array( 'message' => 'odd ' . $secret . ' <b>text</b>', 'code' => 999 ), $secret, 400 );
chk( false === strpos( $r, $secret ) && false !== strpos( $r, 'odd' ) && false === strpos( $r, '<b>' ), 'any other message is passed on, token replaced, tags removed' );

// Rows of the ads read (campaign level, last 28 days).
$ads = insightweb_meta_ads_rows( array( 'data' => array(
	array( 'campaign_name' => 'Spring', 'impressions' => '1200', 'inline_link_clicks' => '34', 'spend' => '12.50' ),
	array( 'campaign_name' => '', 'impressions' => '5' ),
) ) );
chk( 1 === count( $ads ) && 'Spring' === $ads[0]['name'] && 1200 === $ads[0]['impressions'] && 34 === $ads[0]['clicks'] && 12.5 === $ads[0]['spend'], 'an ads row keeps the campaign, impressions, link clicks and spend; a nameless one is left out' );
chk( array() === insightweb_meta_ads_rows( array( 'data' => array() ) ), 'no campaigns gives no rows' );

// Rows of the Page read: one total per day. The end time is the close of the day in Pacific time, so the day is the
// one before it in UTC.
$page = insightweb_meta_page_rows( array( 'data' => array( array(
	'name'   => 'page_total_actions',
	'values' => array(
		array( 'value' => 5, 'end_time' => '2026-12-10T08:00:00+0000' ),
		array( 'value' => 7, 'end_time' => '2026-12-11T08:00:00+0000' ),
	),
) ) ) );
chk( 2 === count( $page ) && '2026-12-09' === $page[0]['date'] && 5 === $page[0]['clicks'] && '2026-12-10' === $page[1]['date'], 'a Page row is one day with its count' );
chk( array() === insightweb_meta_page_rows( array( 'data' => array( array( 'name' => 'page_views_total', 'values' => array() ) ) ) ), 'a metric that is not the one read is left out' );

// The monthly cap: calls counted per calendar month; a call that would pass the cap is refused and not counted.
list( $ok, $st ) = insightweb_meta_budget( array(), '2026-12', 3, 90 );
chk( $ok && 3 === $st['calls'] && '2026-12' === $st['month'], 'a read within the cap is allowed and counted' );
list( $ok, $st ) = insightweb_meta_budget( array( 'month' => '2026-12', 'calls' => 89 ), '2026-12', 3, 90 );
chk( ! $ok && 89 === $st['calls'], 'a read that would pass the cap is refused and not counted' );
list( $ok, $st ) = insightweb_meta_budget( array( 'month' => '2026-12', 'calls' => 89 ), '2027-01', 3, 90 );
chk( $ok && 3 === $st['calls'] && '2027-01' === $st['month'], 'a new month starts the count again' );

// The account is picked from the listed accounts, never typed.
$list = array( array( 'id' => 'act_1', 'name' => 'Main' ), array( 'id' => 'act_2', 'name' => 'Shop' ) );
chk( 'Shop' === insightweb_meta_pick( $list, 'act_2' )['name'], 'a picked id is found in the listed accounts' );
chk( null === insightweb_meta_pick( $list, 'act_9' ) && null === insightweb_meta_pick( $list, '' ), 'an id that was not listed, or none, is refused' );

// Account and Page lists keep the id and the name only: a Page's own token from /me/accounts is never kept.
chk( array( array( 'id' => 'act_1', 'name' => 'Main' ) ) === insightweb_meta_accounts( array( 'data' => array( array( 'id' => 'act_1', 'name' => 'Main', 'account_status' => 1 ) ) ) ), 'the account list keeps the id and name only' );
$pages = insightweb_meta_accounts( array( 'data' => array( array( 'id' => '111', 'name' => 'Our Page', 'access_token' => 'PAGETOKEN' ) ) ) );
chk( array( array( 'id' => '111', 'name' => 'Our Page' ) ) === $pages && false === strpos( (string) json_encode( $pages ), 'PAGETOKEN' ), 'a Page token from /me/accounts is not kept' );

// A Facebook host is recognised on its own and on its subdomains only.
chk( insightweb_meta_is_facebook( 'facebook.com' ) && insightweb_meta_is_facebook( 'graph.facebook.com' ) && ! insightweb_meta_is_facebook( 'notfacebook.com' ) && ! insightweb_meta_is_facebook( 'example.com' ), 'a Facebook host is facebook.com or a subdomain of it, nothing else' );

// The row's status for Meta is its own: the key check, then the last read (no REST reader wording).
$rs = insightweb_meta_row_status( array(), null, '' );
chk( 'warn' === $rs['tone'] && false === strpos( $rs['note'], 'address' ), 'with no key passed the row says the key is saved and nothing is read, with no address wording' );
$rs = insightweb_meta_row_status( array( 'passed' => true, 'checked' => 1 ), array( 'ok' => true ), '11 Dec 2026, 08:40' );
chk( 'ok' === $rs['tone'] && 'Key checked' === $rs['label'], 'a passed key with no read yet is shown as checked' );
$rs = insightweb_meta_row_status( array( 'passed' => true, 'last' => array( 'at' => 1, 'ok' => true, 'rows' => 5, 'error' => '' ) ), array( 'ok' => true ), '11 Dec 2026, 08:40' );
chk( 'ok' === $rs['tone'] && 'Reading' === $rs['label'], 'a passed key with a good read is shown as reading' );
$rs = insightweb_meta_row_status( array( 'passed' => true, 'last' => array( 'at' => 1, 'ok' => false, 'rows' => 0, 'error' => 'Ads: missing ads_read.' ) ), array( 'ok' => true ), '11 Dec 2026, 08:40' );
chk( 'error' === $rs['tone'] && false !== strpos( $rs['note'], 'ads_read' ), 'a failed read shows its reason' );
$rs = insightweb_meta_row_status( array( 'passed' => false ), array( 'ok' => false, 'message' => 'Invalid OAuth access token.' ), '11 Dec 2026, 08:40' );
chk( 'error' === $rs['tone'] && false !== strpos( $rs['note'], 'Invalid' ), 'a failed Check shows its reason' );

// Dataset quality (the pixel's event match quality): one id typed, read with read_ads_dataset_quality.
chk( '123456789' === insightweb_meta_dataset_id( ' 123456789 ' ), 'a dataset id keeps its digits, trimmed' );
chk( '' === insightweb_meta_dataset_id( 'abc' ) && '' === insightweb_meta_dataset_id( '12;drop' ), 'a dataset id that is not all digits is dropped' );
chk( array( 'read_ads_dataset_quality' ) === insightweb_meta_missing( 'dataset', array() ), 'the dataset read needs read_ads_dataset_quality' );
chk( array() === insightweb_meta_missing( 'dataset', array( 'read_ads_dataset_quality' ) ), 'nothing is missing for the dataset read when it is granted' );
$ds = array( 'web' => array(
	array( 'composite_score' => 6.2, 'event_name' => 'pLTVPurchase', 'match_key_feedback' => array( array( 'identifier' => 'user_agent', 'percentage' => 100 ) ) ),
	array( 'composite_score' => 7.2, 'event_name' => 'CompleteRegistration' ),
	array( 'composite_score' => 5.0 ),
) );
chk( array( array( 'event' => 'pLTVPurchase', 'score' => 6.2 ), array( 'event' => 'CompleteRegistration', 'score' => 7.2 ) ) === insightweb_meta_dataset_rows( $ds ), 'dataset quality rows: the event name and composite score; an entry with no event name is dropped' );
chk( array() === insightweb_meta_dataset_rows( array() ), 'an empty dataset answer gives no rows' );

// The allowed-reads statement: each read, whether this token allows it, and the permission it needs when not.
$lines = insightweb_meta_read_lines( array( 'read_ads_dataset_quality' ) );
$by    = array();
foreach ( $lines as $l ) {
	$by[ $l['read'] ] = $l;
}
chk( true === $by['dataset']['allowed'] && false === $by['ads']['allowed'] && false === $by['page']['allowed'], 'with only read_ads_dataset_quality, only the dataset read is allowed' );
chk( false !== strpos( $by['ads']['text'], 'ads_read' ), 'the ads read says it needs ads_read' );
chk( false !== strpos( $by['page']['text'], 'pages_show_list' ) && false !== strpos( $by['page']['text'], 'pages_read_engagement' ), 'the Page read names both Page permissions' );
$all = insightweb_meta_read_lines( array( 'ads_read', 'pages_show_list', 'pages_read_engagement', 'read_ads_dataset_quality' ) );
chk( array_reduce( $all, fn( $c, $l ) => $c && $l['allowed'], true ), 'with every permission, every read is allowed' );

echo $fail ? "\n$fail FAILED\n" : "\nAll passed\n";
exit( $fail ? 1 : 0 );
