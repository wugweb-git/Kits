<?php
/**
 * Tests (no WordPress, no network) for the plain run lines (includes/functions/run-words.php): what a source asked for
 * and what came back, from the info its last run logged. One helper serves the Connections card and the run log.
 * Presentation only: nothing here reads or stores data.
 *
 * Usage: php plugins/insightweb/tests/run-words-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
function __( $s ) { return $s; }
function _n( $single, $plural, $n, $domain = '' ) { return 1 === (int) $n ? $single : $plural; }
require dirname( __DIR__ ) . '/includes/functions/run-words.php';

$fail = 0;
function chk( $ok, $what ) { global $fail; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n"; if ( ! $ok ) { ++$fail; } }

// GA4: days asked, and the rows each report gave.
$ga4 = array( 'reports' => array( 'days' => 3, 'search' => 0, 'ai' => 0, 'organic' => 0, 'ref' => 0 ) );
chk( 'Asked GA4 for 3 days, 4 reports a day: rows search 0, AI sources 0, organic 0, referrals and social 0.' === insightweb_si_run_words( 'ga4', $ga4 ), 'ga4: says what was asked and the rows per report' );
chk( '' === insightweb_si_run_words( 'ga4', array() ), 'ga4: a run before the per-report counts has no line' );

// Search Console types: the days read per type, and the rows.
$gt = array( 'rows' => 4, 'discover' => array( '2026-12-08' => 3, '2026-12-09' => 0, '2026-12-10' => 0 ), 'gnews' => array( '2026-12-08' => 0, '2026-12-09' => 0, '2026-12-10' => 0 ) );
chk( 'Asked Search Console for Discover and Google News on 3 days: Discover 3 rows, Google News 0 rows.' === insightweb_si_run_words( 'gsc_types', $gt ), 'gsc_types: the days and the rows of each type' );

// Trends RSS: items read, kept and excluded (the feed sits in the rising run's worker info).
$rss = array( 'status' => 'no rows', 'worker' => array( 'trending' => 18, 'kept' => 0, 'excluded' => 0 ) );
chk( 'Read 18 trending items; kept 0; excluded 0.' === insightweb_si_run_words( 'rising_trends_rss', $rss ), 'rss: "Read N trending items; kept K"' );

// Rising sources without the feed's counts: by status.
chk( 'Kept 5 terms.' === insightweb_si_run_words( 'rising_trends_related', array( 'status' => 'ok', 'rows' => 5 ) ), 'rising: a run that kept terms says how many' );
chk( false !== strpos( insightweb_si_run_words( 'rising_trends_related', array( 'status' => 'no rows' ) ), 'no term passed the filters' ), 'rising: "no rows" says nothing passed the filters' );
chk( '' === insightweb_si_run_words( 'rising_trends_related', array( 'status' => 'source failed' ) ), 'rising: a failed source has no run line (the error shows instead)' );

// PageSpeed: the calls each path answered.
chk( 'Calls read by Site Kit 6, key 0.' === insightweb_si_run_words( 'psi', array( 'rows' => 6, 'by' => array( 'site_kit' => 6 ) ) ), 'psi: "read by Site Kit 6, key 0"' );
chk( 'Calls read by Site Kit 2, key 1, keyless 1.' === insightweb_si_run_words( 'psi', array( 'rows' => 4, 'by' => array( 'site_kit' => 2, 'key' => 1, 'keyless' => 1 ) ) ), 'psi: a keyless call is named when there was one' );
chk( 'No PageSpeed call worked this run.' === insightweb_si_run_words( 'psi', array( 'rows' => 0, 'by' => array() ) ), 'psi: no call worked says so' );
chk( '' === insightweb_si_run_words( 'psi', array( 'rows' => 6 ) ), 'psi: a run before the path count has no line' );

// Bing keywords: a month already covered is not asked again (not a zero).
chk( 'Not asked this run: this month\'s list of 40 keywords is covered; the next pass is next month.' === insightweb_si_run_words( 'bing_kw', array( 'rows' => 0, 'keywords' => 40, 'left' => 0, 'covered' => true ) ), 'bing_kw: a covered month says it was not asked' );
chk( 'Asked Bing for 40 keywords: 12 rows; 0 left for the next pass this month.' === insightweb_si_run_words( 'bing_kw', array( 'rows' => 12, 'keywords' => 40, 'left' => 0 ) ), 'bing_kw: asked and the rows' );

// URL Inspection: the pages inspected and the ones not reached yet.
chk( 'Inspected 30 pages; 12 not reached yet.' === insightweb_si_run_words( 'inspect', array( 'rows' => 30, 'left' => 12 ) ), 'inspect: inspected and not reached' );

// Crawl check: checks run and problems.
chk( 'Ran 25 checks; 3 problems.' === insightweb_si_run_words( 'crawl-in', array( 'checks' => 25, 'problems' => 3 ) ), 'crawl-check: checks and problems' );

// Alerts: links read, saved and not saved.
chk( 'Read 9 links; saved 7; 2 could not be saved.' === insightweb_si_run_words( 'alerts', array( 'rows' => 9, 'failed' => 2 ) ), 'alerts: read, saved and not saved' );

// Clarity: pages and devices read, and the figures stored.
chk( 'Clarity: read 12 pages and 4 devices for 2026-12-10; 36 figures stored.' === insightweb_si_run_words( 'clarity', array( 'rows' => 36, 'pages' => 12, 'devices' => 4, 'up_to' => '2026-12-10' ) ), 'clarity: what was read and stored' );

// Glimpse: keywords asked, empty answers and figures stored.
chk( 'Asked Glimpse for 8 keywords; 3 came back empty; 20 figures stored.' === insightweb_si_run_words( 'glimpse', array( 'keywords' => 8, 'empty' => 3, 'rows' => 20 ) ), 'glimpse: keywords asked, empty and figures' );

// Nothing to say for a source with no line.
chk( '' === insightweb_si_run_words( 'bing', array( 'rows' => 0 ) ), 'a source without a line gives none' );

echo $fail ? "\n$fail failed\n" : "\nall passed\n";
exit( $fail ? 1 : 0 );
