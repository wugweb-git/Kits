<?php
/**
 * Tests (no WordPress, no network) for three answers the live run logs showed (audit, 12 Dec 2026):
 * - a SerpApi answer that says the query has no results is an answer with no rows, not an error (trends.php);
 * - the GA4 run keeps how many rows each of its reports gave over the days read (ga4.php);
 * - a PageSpeed call is counted by the path that answered it, Site Kit, the key or keyless (pagespeed.php).
 *
 * Usage: php plugins/insightweb/tests/live-source-answers-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
function __( $s ) { return $s; }
function add_action() {}
function add_filter() {}
function apply_filters( $t, $v ) { return $v; }
function insightweb_key_scrub( string $s, string $k ): string { return '' === $k ? $s : str_replace( $k, '…', $s ); }
function insightweb_si_key( string $name ): string { return ''; }
require_once dirname( __DIR__ ) . '/includes/integrations/trends.php';
require_once dirname( __DIR__ ) . '/includes/integrations/ga4.php';
require_once dirname( __DIR__ ) . '/includes/integrations/pagespeed.php';

$fail = 0;
function chk( $ok, $what ) { global $fail; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n"; if ( ! $ok ) { ++$fail; } }

// SerpApi: "no results" for one query is a real answer; other errors stay errors and the key is removed from them.
$none = array( 'error' => "Google Trends hasn't returned any results for this query." );
chk( insightweb_si_serpapi_no_results( "Google Trends hasn't returned any results for this query." ), 'the "no results" wording is recognised' );
chk( ! insightweb_si_serpapi_no_results( 'Invalid API key. Find your API key at https://serpapi.com/manage-api-key' ), 'an invalid key is not a no-results answer' );
$o = insightweb_si_serpapi_outcome( 200, $none, 'SECRETKEY' );
chk( isset( $o['data'] ) && ! isset( $o['error'] ), 'a 200 "no results" answer is data, not an error' );
chk( true === ( $o['data']['no_results'] ?? false ) && array() === $o['data']['related_queries'], 'it is marked no_results with no related queries' );
$o = insightweb_si_serpapi_outcome( 200, array( 'related_queries' => array( 'rising' => array( array( 'query' => 'x' ) ) ) ), 'SECRETKEY' );
chk( isset( $o['data'] ) && ! isset( $o['data']['no_results'] ), 'a normal answer passes through unchanged' );
$o = insightweb_si_serpapi_outcome( 200, array( 'error' => 'Invalid API key SECRETKEY' ), 'SECRETKEY' );
chk( isset( $o['error'] ) && false === strpos( $o['error'], 'SECRETKEY' ) && false !== strpos( $o['error'], '200' ), 'another error is an error, with the key removed and the status shown' );
$o = insightweb_si_serpapi_outcome( 429, array( 'error' => 'Too many requests' ), 'K' );
chk( isset( $o['error'] ) && false !== strpos( $o['error'], '429' ), 'a non-200 answer is an error' );

// GA4: the rows each report gave over the days read, summed; no days gives zeros.
$c = insightweb_si_ga4_report_counts( array(
	'2026-12-09' => array( 'search' => 0, 'ai' => 2, 'organic' => 5, 'ref' => 1 ),
	'2026-12-10' => array( 'search' => 3, 'ai' => 0, 'organic' => 4, 'ref' => 0 ),
) );
chk( 2 === $c['days'] && 3 === $c['search'] && 2 === $c['ai'] && 9 === $c['organic'] && 1 === $c['ref'], 'the rows of each report are summed over the days, and the days are counted' );
$c = insightweb_si_ga4_report_counts( array() );
chk( 0 === $c['days'] && 0 === $c['organic'], 'no days read gives zeros, not a missing key' );

// PageSpeed: each call is counted by the path that answered it; an empty path is not counted.
$by = insightweb_si_psi_note_by( array(), 'site_kit' );
$by = insightweb_si_psi_note_by( $by, 'site_kit' );
$by = insightweb_si_psi_note_by( $by, 'key' );
chk( array( 'site_kit' => 2, 'key' => 1 ) === $by, 'calls are counted per path' );
chk( array( 'site_kit' => 2 ) === insightweb_si_psi_note_by( array( 'site_kit' => 2 ), '' ), 'a call with no path is not counted' );

echo $fail ? "\n$fail FAILED\n" : "\nAll passed\n";
exit( $fail ? 1 : 0 );
