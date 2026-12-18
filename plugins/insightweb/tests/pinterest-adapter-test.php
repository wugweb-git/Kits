<?php
/**
 * Tests (no WordPress, no network) for the Pinterest adapter's pure parts (includes/integrations/pinterest.php): the
 * endpoints on the production and sandbox hosts, the trial-access answer, the plain-words reason for an error (no token
 * in it), the scope state, the 28-day window, the account analytics rows, the monthly call cap, the card's status and
 * the Pinterest address check.
 *
 * Usage: php plugins/insightweb/tests/pinterest-adapter-test.php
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
require dirname( __DIR__ ) . '/includes/integrations/pinterest.php';

$fail = 0;
function chk( $ok, $what ) { global $fail; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n"; if ( ! $ok ) { ++$fail; } }

// Hosts: production first, the sandbox only for the trial check. The token never goes in an address.
chk( 'https://api.pinterest.com/v5/user_account' === insightweb_pinterest_endpoint( INSIGHTWEB_PINTEREST_HOST, '/user_account' ), 'production endpoint is api.pinterest.com/v5' );
chk( 'https://api-sandbox.pinterest.com/v5/user_account' === insightweb_pinterest_endpoint( INSIGHTWEB_PINTEREST_SANDBOX, '/user_account' ), 'sandbox endpoint is api-sandbox.pinterest.com/v5' );
$ep = insightweb_pinterest_endpoint( INSIGHTWEB_PINTEREST_HOST, '/user_account/analytics', array( 'start_date' => '2026-11-13', 'end_date' => '2026-12-10' ) );
chk( false !== strpos( $ep, 'start_date=2026-11-13&end_date=2026-12-10' ) && false === strpos( $ep, 'access_token' ), 'query values are added in order and no token is in the address' );

// Trial access: a 401 with Pinterest code 3 (the app is on trial). Code 2 (expired) is not trial.
chk( insightweb_pinterest_is_trial( 401, array( 'code' => 3, 'message' => 'trial' ) ), 'a 401 with code 3 is trial access' );
chk( insightweb_pinterest_is_trial( 401, array( 'code' => '3' ) ), 'code 3 sent as text is trial access too' );
chk( ! insightweb_pinterest_is_trial( 401, array( 'code' => 2 ) ), 'a 401 with code 2 (expired token) is not trial access' );
chk( ! insightweb_pinterest_is_trial( 200, array( 'code' => 3 ) ), 'a 200 is never trial access' );

// Reasons: plain words, the token removed, tags removed.
$secret = 'pina_SECRETTOKEN987';
$r      = insightweb_pinterest_reason( array( 'code' => 3, 'message' => 'app is on trial access' ), $secret, 401 );
chk( false !== strpos( $r, 'trial access' ) && false !== strpos( $r, 'standard access' ), 'code 3 says the app is on trial access and that standard access must be requested' );
$r = insightweb_pinterest_reason( array( 'code' => 2, 'message' => 'token expired' ), $secret, 401 );
chk( false !== strpos( $r, 'expired' ), 'code 2 says the access token has expired' );
$r = insightweb_pinterest_reason( array( 'code' => 0, 'message' => 'Missing scopes: pins:read' ), $secret, 403 );
chk( false !== strpos( $r, 'pins:read' ) && false !== stripos( $r, 'scope' ), 'a missing scope is named in plain words' );
$r = insightweb_pinterest_reason( array( 'code' => 7, 'message' => 'odd ' . $secret . ' <b>text</b>' ), $secret, 400 );
chk( false === strpos( $r, $secret ) && false === strpos( $r, '<b>' ) && false !== strpos( $r, 'odd' ), 'any other message is passed on with the token removed and tags stripped' );
$r = insightweb_pinterest_reason( array( 'code' => 0, 'message' => '' ), $secret, 429 );
chk( false !== stripos( $r, 'limit' ), 'a rate limit says so' );
$r = insightweb_pinterest_reason( array(), $secret, 500 );
chk( '' !== $r && false === strpos( $r, $secret ), 'an answer with no message still gives words, no token' );

// Scope state from one call: 200 is granted, 401 or 403 is missing, anything else is not checked.
chk( 'granted' === insightweb_pinterest_scope_state( 200 ), 'a 200 answer means the scope is granted' );
chk( 'missing' === insightweb_pinterest_scope_state( 403 ) && 'missing' === insightweb_pinterest_scope_state( 401 ), 'a 401 or 403 means the scope is missing' );
chk( 'not checked' === insightweb_pinterest_scope_state( 0 ), 'no answer means the scope is not checked' );

// The 28-day window ends yesterday (today is not complete) and has 28 days.
$w = insightweb_pinterest_window( gmmktime( 12, 0, 0, 12, 11, 2026 ) );
chk( '2026-11-13' === $w['start'] && '2026-12-10' === $w['end'], 'the window is the 28 days up to yesterday' );

// Account analytics rows: one per day from daily_metrics, dates checked, missing metrics are 0, sorted, at most 28.
$json = array( 'all' => array(
	'summary_metrics' => array( 'IMPRESSION' => 999 ),
	'daily_metrics'   => array(
		array( 'date' => '2026-12-11', 'data_status' => 'PROCESSING', 'metrics' => array( 'IMPRESSION' => 5 ) ),
		array( 'date' => '2026-12-09', 'data_status' => 'READY', 'metrics' => array( 'IMPRESSION' => 1200, 'OUTBOUND_CLICK' => 34, 'PIN_CLICK' => 20, 'SAVE' => 5 ) ),
		array( 'date' => 'not a date', 'metrics' => array( 'IMPRESSION' => 7 ) ),
	),
) );
$rows = insightweb_pinterest_analytics_rows( $json );
chk( 2 === count( $rows ) && '2026-12-09' === $rows[0]['date'] && '2026-12-11' === $rows[1]['date'], 'a row per valid day, sorted by date; a bad date is left out' );
chk( 1200 === $rows[0]['impressions'] && 34 === $rows[0]['outbound_clicks'] && 20 === $rows[0]['pin_clicks'] && 5 === $rows[0]['saves'], 'a day keeps its four counts' );
chk( 0 === $rows[1]['outbound_clicks'] && 5 === $rows[1]['impressions'], 'a metric the answer leaves out counts as 0' );
$many = array( 'all' => array( 'daily_metrics' => array() ) );
for ( $d = 1; $d <= 40; $d++ ) { $many['all']['daily_metrics'][] = array( 'date' => sprintf( '2026-11-%02d', min( 30, $d ) ), 'metrics' => array( 'SAVE' => $d ) ); }
chk( 28 === count( insightweb_pinterest_analytics_rows( $many ) ), 'no more than 28 days are kept' );
chk( array() === insightweb_pinterest_analytics_rows( array( 'code' => 3 ) ), 'an answer with no daily metrics gives no rows' );

// The monthly cap: reads counted per calendar month; a read that would pass the cap is refused and not counted.
list( $ok, $st ) = insightweb_pinterest_budget( array(), '2026-12', 1, 30 );
chk( $ok && 1 === $st['calls'] && '2026-12' === $st['month'], 'a read within the cap is allowed and counted' );
list( $ok, $st ) = insightweb_pinterest_budget( array( 'month' => '2026-12', 'calls' => 30 ), '2026-12', 1, 30 );
chk( ! $ok && 30 === $st['calls'], 'a read past the cap is refused and not counted' );
list( $ok, $st ) = insightweb_pinterest_budget( array( 'month' => '2026-12', 'calls' => 30 ), '2027-01', 1, 30 );
chk( $ok && 1 === $st['calls'] && '2027-01' === $st['month'], 'a new month starts the count again' );

// The card's status: off until the key passes; trial and standard access are shown; a failed read gives its reason.
$rs = insightweb_pinterest_row_status( array(), null, '' );
chk( 'warn' === $rs['tone'] && false !== strpos( $rs['note'], 'Check' ), 'before the check the row says to press Check and that nothing is read' );
$rs = insightweb_pinterest_row_status( array( 'passed' => true, 'access' => 'trial', 'host' => 'sandbox', 'checked' => 1 ), null, '' );
chk( false !== strpos( $rs['label'], 'trial' ) && false !== strpos( $rs['note'], 'standard access' ), 'a trial app passes on the sandbox and says standard access is needed for data' );
$rs = insightweb_pinterest_row_status( array( 'passed' => true, 'access' => 'standard', 'host' => 'production', 'checked' => 1, 'last' => array( 'at' => 1, 'ok' => true, 'rows' => 3, 'error' => '' ) ), null, '' );
chk( 'ok' === $rs['tone'] && false !== strpos( $rs['note'], '3' ), 'a good read shows its rows' );
$rs = insightweb_pinterest_row_status( array( 'passed' => true, 'access' => 'standard', 'host' => 'production', 'last' => array( 'at' => 1, 'ok' => false, 'rows' => 0, 'error' => 'Pinterest says the app is on trial access.' ) ), null, '' );
chk( 'error' === $rs['tone'] && false !== strpos( $rs['note'], 'trial' ), 'a failed read shows its reason' );
$rs = insightweb_pinterest_row_status( array( 'passed' => false ), array( 'ok' => false, 'message' => 'Token expired.' ), '11 Dec 2026, 08:40' );
chk( 'error' === $rs['tone'] && false !== strpos( $rs['note'], 'Token expired' ), 'a failed Check shows its reason' );

// The address check: only a Pinterest address is offered the kind, and a subdomain counts, a look-alike does not.
chk( insightweb_pinterest_is_pinterest( 'pinterest.com' ) && insightweb_pinterest_is_pinterest( 'api.pinterest.com' ), 'pinterest.com and its subdomains are Pinterest' );
chk( ! insightweb_pinterest_is_pinterest( 'notpinterest.com' ) && ! insightweb_pinterest_is_pinterest( 'pinterest.com.example.net' ), 'a look-alike host is not Pinterest' );

echo $fail ? "\n$fail FAILED\n" : "\nAll passed\n";
exit( $fail ? 1 : 0 );
