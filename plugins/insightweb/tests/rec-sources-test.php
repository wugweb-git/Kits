<?php
/**
 * The recommendation sources (includes/functions/rec-sources.php), no WordPress needed: each pure shaper is fed plain
 * arrays, and the rules around them are checked.
 *
 * 1. The 28-day window: 28 days ending yesterday.
 * 2. Source states: the six states, in the order the Notion page gives, and freshness as Site Health reads it.
 * 3. Content gaps: Bing's weekly searches to 28 days (÷ 7 × 28), the latest week only, stale or missing is null, a known zero is 0.
 * 4. Not indexed, crawler access, Bing crawl findings, Clarity and PageSpeed flags: rows, filters, impressions when known.
 * 5. Rising terms: impr is always null; the linked keyword sits under linked_* keys only.
 * 6. Duplicate evidence: redirects as stored; canonical reported as not available.
 * 7. The rules around the file: loaded by the bootstrap, read-only, no dash or tenant name in it.
 *
 * Usage: php plugins/insightweb/tests/rec-sources-test.php (also run by tests/run.php).
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}
if ( ! defined( 'DAY_IN_SECONDS' ) ) {
	define( 'DAY_IN_SECONDS', 86400 );
}
require_once __DIR__ . '/../includes/functions/rec-sources.php';

$GLOBALS['iw_fail'] = $GLOBALS['iw_fail'] ?? 0;
$rsrc_n             = 0;

/** One check: prints ok or FAIL, counts failures in $GLOBALS['iw_fail']. */
function rsrc_check( bool $ok, string $what ): void {
	global $rsrc_n;
	++$rsrc_n;
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n";
	if ( ! $ok ) {
		++$GLOBALS['iw_fail'];
	}
}

$today = '2026-12-07';

/* ---------- 1. Window ---------- */
$w = insightweb_rec_window( $today );
rsrc_check( '2026-11-07' === $w['from'] && '2026-12-04' === $w['to'], 'window is 28 days ending three days back, for Search Console lag (7 Nov to 4 Dec 2026; B1-G6)' );
rsrc_check( 28 === ( ( new DateTimeImmutable( $w['to'] ) )->diff( new DateTimeImmutable( $w['from'] ) )->days + 1 ), 'window holds exactly 28 days' );

/* ---------- 2. Source states ---------- */
rsrc_check( array( 'state' => 'not_installed', 'fresh' => true ) === insightweb_rec_source_state( array( 'installed' => false ) ), 'not installed: state not_installed, fresh (not run)' );
rsrc_check( array( 'state' => 'off', 'fresh' => true ) === insightweb_rec_source_state( array( 'off' => true, 'connected' => false ) ), 'switched off wins over connection' );
rsrc_check( array( 'state' => 'not_connected', 'fresh' => true ) === insightweb_rec_source_state( array( 'connected' => false ) ), 'installed, not connected: not_connected' );
rsrc_check( array( 'state' => 'failed', 'fresh' => false ) === insightweb_rec_source_state( array( 'problem' => 'HTTP 500' ) ), 'last run failed: failed, not fresh' );
rsrc_check( array( 'state' => 'failed', 'fresh' => false ) === insightweb_rec_source_state( array( 'dry_days' => 8 ) ), 'no rows for 8 days: failed, as Site Health says' );
rsrc_check( array( 'state' => 'no_data', 'fresh' => true ) === insightweb_rec_source_state( array( 'has_rows' => false ) ), 'connected, never stored rows: no_data, fresh' );
rsrc_check( array( 'state' => 'no_data', 'fresh' => false ) === insightweb_rec_source_state( array( 'has_rows' => false, 'late' => true ) ), 'no_data and late: not fresh' );
rsrc_check( array( 'state' => 'ok', 'fresh' => false ) === insightweb_rec_source_state( array( 'late' => true ) ), 'rows but late: state ok, not fresh (inputs NA for the run)' );
rsrc_check( array( 'state' => 'ok', 'fresh' => true ) === insightweb_rec_source_state( array() ), 'connected, rows, on time: ok and fresh' );
rsrc_check( array( 'state' => 'not_installed', 'fresh' => true ) === insightweb_rec_source_state( array( 'installed' => false, 'problem' => 'x' ) ), 'not installed beats a stale problem' );

/* ---------- 3. Content gaps ---------- */
$gaps = array(
	array( 'id' => 1, 'label' => 'court ruling', 'impr28' => 120, 'pos28' => null, 'action' => 'new-guide', 'status' => 'gap' ),
	array( 'id' => 2, 'label' => 'news today', 'impr28' => 40, 'pos28' => 14.26, 'action' => 'news-explainer', 'status' => 'gap' ),
	array( 'id' => 3, 'label' => 'rare phrase', 'impr28' => 9, 'pos28' => null, 'action' => '', 'status' => 'gap' ),
	array( 'id' => 4, 'label' => 'zero searches', 'impr28' => 3, 'pos28' => null, 'action' => '', 'status' => 'gap' ),
	array( 'id' => 5, 'label' => 'no volume row', 'impr28' => 2, 'pos28' => null, 'action' => '', 'status' => 'gap' ),
	array( 'id' => 6, 'label' => 'stale volume', 'impr28' => 2, 'pos28' => null, 'action' => '', 'status' => 'gap' ),
);
$vol = array(
	1 => array( array( '2026-11-29', 100.0 ), array( '2026-12-06', 280.0 ), array( '2026-11-22', 999.0 ) ), // latest week wins
	2 => array( array( '2026-12-06', 70.0 ) ),
	3 => array( array( '2026-12-06', 0.0 ) ),                  // a measured zero is a known 0
	6 => array( array( '2026-10-01', 500.0 ) ),                // older than 35 days: no volume now
);
$g = insightweb_rec_shape_gaps( $gaps, $vol, $today );
rsrc_check( 6 === count( $g ), 'gaps: one row per gap record, none dropped' );
rsrc_check( 1120.0 === $g[0]['volume_28d'], 'gaps: latest Bing week 280 searches → 280 ÷ 7 × 28 = 1,120 (not the older week)' );
rsrc_check( 'court ruling' === $g[0]['target'] && 120 === $g[0]['impr'] && null === $g[0]['position'], 'gaps: target is the keyword, impr its 28-day impressions, no position when none' );
rsrc_check( 280.0 === $g[1]['volume_28d'] && 14.3 === $g[1]['position'], 'gaps: 70 searches a week → 70 ÷ 7 × 28 = 280; position rounded to one decimal' );
rsrc_check( 0.0 === $g[2]['volume_28d'], 'gaps: a measured zero volume is 0, not null' );
rsrc_check( null === $g[3]['volume_28d'] && null === $g[4]['volume_28d'], 'gaps: no week row → null volume (Investigate, never 0)' );
rsrc_check( null === $g[5]['volume_28d'], 'gaps: a week older than 35 days is no volume now' );
rsrc_check( '' === $g[3]['action'] && 'news-explainer' === $g[1]['action'], 'gaps: action copied from the gap record' );
rsrc_check( ! array_key_exists( 'trends', $g[0] ), 'gaps: no Trends index field is ever shaped' );

// Bug 24: Glimpse and Keyword Planner monthly volumes already stored are read too. Order: the latest month of Glimpse or
// Keyword Planner (a tie goes to Glimpse), then Bing's week. A month figure counts for 92 days; ÷ 30 × 28.
rsrc_check( $g === insightweb_rec_shape_gaps( $gaps, $vol, $today, array() ), 'bug 24: with no monthly figures the shaped rows are identical to before (Bing only)' );
$mon = array(
	1 => array( array( 'glimpse', '2026-11-01', 3000.0 ), array( 'kp', '2026-10-01', 900.0 ) ),  // Glimpse, the latest month: 3000 ÷ 30 × 28 = 2,800
	2 => array( array( 'kp', '2026-11-01', 600.0 ) ),                                              // only Keyword Planner: 560; Bing (280) is passed over
	3 => array( array( 'kp', '2026-11-01', 0.0 ) ),                                                // a measured zero is 0, not null
	4 => array( array( 'kp', '2026-11-01', 450.0 ), array( 'glimpse', '2026-11-01', 300.0 ) ),     // same month: Glimpse wins → 280
	5 => array( array( 'kp', '2026-08-01', 900.0 ) ),                                              // older than 92 days: no volume now
	6 => array( array( 'kp', '2026-09-01', 300.0 ), array( 'glimpse', '2026-10-01', 150.0 ) ),     // the later month wins, Glimpse here: 140
);
$gm = insightweb_rec_shape_gaps( $gaps, $vol, $today, $mon );
rsrc_check( 2800.0 === $gm[0]['volume_28d'] && 'glimpse' === $gm[0]['volume_source'], 'bug 24: Glimpse month 3,000 → 2,800 and the source is named glimpse (over Bing 280 a week)' );
rsrc_check( 560.0 === $gm[1]['volume_28d'] && 'kp' === $gm[1]['volume_source'], 'bug 24: Keyword Planner 600 → 560, source kp, ahead of the Bing week' );
rsrc_check( 0.0 === $gm[2]['volume_28d'] && 'kp' === $gm[2]['volume_source'], 'bug 24: a measured zero month is 0' );
rsrc_check( 280.0 === $gm[3]['volume_28d'] && 'glimpse' === $gm[3]['volume_source'], 'bug 24: the same month in both: Glimpse wins' );
rsrc_check( null === $gm[4]['volume_28d'] && ! array_key_exists( 'volume_source', $gm[4] ), 'bug 24: an old month figure is no volume, and no Bing row is the old answer: null' );
rsrc_check( 140.0 === $gm[5]['volume_28d'] && 'glimpse' === $gm[5]['volume_source'], 'bug 24: the later month wins whichever source it is' );
rsrc_check( ! array_key_exists( 'volume_source', $g[0] ) && ! array_key_exists( 'volume_source', $g[1] ), 'bug 24: a Bing-only row carries no new key' );
$bing_only = insightweb_rec_shape_gaps( $gaps, $vol, $today, array( 9 => array( array( 'kp', '2026-11-01', 1.0 ) ) ) );
rsrc_check( $bing_only === $g, 'bug 24: monthly figures for another keyword change nothing' );

/* ---------- 4. Not indexed ---------- */
$ni = insightweb_rec_shape_not_indexed(
	array(
		array( 'page' => '/a/', 'value' => 0, 'txt' => 'Crawled - currently not indexed', 'fetched' => '2026-12-05 07:41:00' ),
		array( 'page' => '/b/', 'value' => 1, 'txt' => 'Submitted and indexed', 'fetched' => '2026-12-05 07:42:00' ),
		array( 'page' => '/c/', 'value' => 0, 'txt' => '', 'fetched' => '2026-12-04 09:00:00' ),
	),
	array( '/a/' => array( 'impr' => 55 ) ),
	true
);
rsrc_check( 2 === count( $ni ), 'not indexed: only pages reported not indexed (indexed page left out)' );
rsrc_check( '/a/' === $ni[0]['target'] && 'Crawled - currently not indexed' === $ni[0]['reason'] && '2026-12-05' === $ni[0]['checked'] && 55 === $ni[0]['impr'], 'not indexed: target, reason, check day and impressions' );
rsrc_check( null === $ni[1]['reason'] && 0 === $ni[1]['impr'], 'not indexed: empty reason is null; known impressions with no row are 0' );
$ni2 = insightweb_rec_shape_not_indexed( array( array( 'page' => '/a/', 'value' => 0, 'txt' => 'x', 'fetched' => '2026-12-05' ) ), array(), false );
rsrc_check( null === $ni2[0]['impr'], 'not indexed: impressions null when Search Console has no rows' );

/* ---------- 5. Crawler access, Bing, Clarity, PageSpeed ---------- */
$checks = array(
	array( 'agent' => 'Googlebot', 'kind' => 'home', 'url' => 'https://example.test/', 'code' => 403, 'result' => 'refused', 'expected' => false, 'runner' => 'server' ),
	array( 'agent' => 'Googlebot', 'kind' => 'news', 'url' => 'https://example.test/news/x/?utm=1', 'code' => 200, 'result' => 'ok', 'expected' => false, 'runner' => 'server' ),
	array( 'agent' => 'GPTBot', 'kind' => 'home', 'url' => 'https://example.test/', 'code' => 200, 'result' => 'challenge', 'expected' => false, 'runner' => 'server' ),
	array( 'agent' => 'GPTBot', 'kind' => 'library', 'url' => 'https://example.test/library/y/', 'code' => 0, 'result' => 'refused', 'expected' => false, 'runner' => 'server' ),
	array( 'agent' => 'ClaudeBot', 'kind' => 'home', 'url' => 'https://example.test/', 'code' => 403, 'result' => 'refused', 'expected' => true, 'runner' => 'outside' ),
	array( 'agent' => 'Browser', 'kind' => 'home', 'url' => 'https://example.test/', 'code' => 200, 'result' => 'ok', 'expected' => false, 'runner' => 'server' ),
);
$ca = insightweb_rec_shape_crawler_access( $checks, array( '/news/x/' => array( 'impr' => 7 ) ), true );
rsrc_check( 3 === count( $ca ), 'crawler access: the non-200s and challenges are rows; the ok and the expected refusal are not' );
rsrc_check( 'http' === $ca[0]['problem'] && 403 === $ca[0]['code'] && '/' === $ca[0]['target'], 'crawler access: a 403 on the home page is an http problem at /' );
rsrc_check( true === $ca[0]['site_wide'] && true === $ca[1]['site_wide'], 'crawler access: home page failing site-wide marks that crawler\'s rows site-wide' );
rsrc_check( 'challenge' === $ca[1]['problem'] && true === $ca[1]['site_wide'], 'crawler access: a challenge page is problem challenge; GPTBot site-wide from its failing home page' );
rsrc_check( 'no_answer' === $ca[2]['problem'] && '/library/y/' === $ca[2]['target'] && 0 === $ca[2]['impr'], 'crawler access: no answer (code 0) is no_answer; known impressions with no row are 0' );
rsrc_check( array() === insightweb_rec_shape_crawler_access( array( $checks[1] ), array( '/news/x/' => array( 'impr' => 7 ) ), true ), 'crawler access: an ok page gives no row' );
rsrc_check( array() === insightweb_rec_shape_crawler_access( array( $checks[5] ), array(), true ), 'crawler access: a clean run gives no rows' );
$ca_path = insightweb_rec_shape_crawler_access( array( array( 'agent' => 'X', 'kind' => 'news', 'url' => 'https://example.test/news/x/?utm=1#top', 'code' => 500, 'result' => 'refused', 'expected' => false, 'runner' => 'server' ) ), array( '/news/x/' => array( 'impr' => 7 ) ), true );
rsrc_check( '/news/x/' === $ca_path[0]['target'] && 7 === $ca_path[0]['impr'], 'crawler access: target is the path, query and fragment cut; impressions matched by path' );

$bing = array(
	array( 'metric' => 'code-4xx', 'd' => '2026-12-01', 'value' => 3 ),
	array( 'metric' => 'code-4xx', 'd' => '2026-12-04', 'value' => 5 ), // the window's last final day (B1-G6)
	array( 'metric' => 'code-5xx', 'd' => '2026-12-02', 'value' => 0 ),
	array( 'metric' => 'robots-blocked', 'd' => '2026-10-01', 'value' => 9 ),
	array( 'metric' => 'robots-blocked', 'd' => '2026-12-04', 'value' => 2 ),
);
$bc = insightweb_rec_shape_bing_crawl( $bing, $w['from'], $w['to'] );
rsrc_check( 2 === count( $bc ), 'Bing crawl: one finding per kind with a day in the window; a zero day and an old day do not count' );
rsrc_check( null === $bc[0]['target'] && true === $bc[0]['site_wide'] && null === $bc[0]['impr'], 'Bing crawl: site-wide finding, no address, impressions null' );
rsrc_check( 'code-4xx' === $bc[0]['finding'] && 2 === $bc[0]['days_with'] && '2026-12-04' === $bc[0]['latest_day'] && 5.0 === $bc[0]['latest'], 'Bing crawl: 4xx on two days, latest day and its count' );
rsrc_check( 'robots-blocked' === $bc[1]['finding'] && 1 === $bc[1]['days_with'], 'Bing crawl: robots-blocked counted only inside the window' );

$cl = array(
	array( 'page' => '/a/', 'd' => '2026-12-01' ), array( 'page' => '/a/', 'd' => '2026-12-02' ), array( 'page' => '/a/', 'd' => '2026-12-02' ), array( 'page' => '/a/', 'd' => '2026-12-03' ),
	array( 'page' => '/b/', 'd' => '2026-12-01' ), array( 'page' => '/b/', 'd' => '2026-12-02' ),
	array( 'page' => '', 'd' => '2026-12-01' ),
);
$clf = insightweb_rec_shape_clarity_flags( $cl, array( '/a/' => array( 'impr' => 300 ) ), true );
rsrc_check( 1 === count( $clf ) && '/a/' === $clf[0]['target'], 'Clarity: only pages flagged on 3 or more days; the same day counted once; blank pages dropped' );
rsrc_check( 3 === $clf[0]['flagged_days'] && 300 === $clf[0]['impr'], 'Clarity: flagged days and impressions' );
rsrc_check( null === insightweb_rec_shape_clarity_flags( $cl, array(), false )[0]['impr'], 'Clarity: impressions null when unknown' );

$ps = insightweb_rec_shape_pagespeed_flags(
	array(
		array( 'page' => '/a/', 'd' => '2026-12-06', 'value' => 1 ),
		array( 'page' => '/a/', 'd' => '2026-11-29', 'value' => 1 ),
		array( 'page' => '/b/', 'd' => '2026-12-06', 'value' => 0 ),
		array( 'page' => '/c/', 'd' => '2026-12-06', 'value' => 1 ),
	),
	array(
		array( 'page' => '/a/', 'value' => 41.0 ),
		array( 'page' => '/a/', 'value' => 38.0 ),
		array( 'page' => '/b/', 'value' => 90.0 ),
	),
	array( '/a/' => array( 'impr' => 120 ) ),
	true
);
rsrc_check( 2 === count( $ps ) && '/a/' === $ps[0]['target'] && 2 === $ps[0]['flagged_runs'], 'PageSpeed: pages with a flagged mobile run, counted by run day; a passing page is left out' );
rsrc_check( 38.0 === $ps[0]['mobile_score'] && 120 === $ps[0]['impr'], 'PageSpeed: lowest mobile score in the window and impressions' );
rsrc_check( null === $ps[1]['mobile_score'] && 0 === $ps[1]['impr'], 'PageSpeed: no score row gives null; known impressions with no row are 0' );

/* ---------- 6. Rising ---------- */
$kw = array( 9 => array( 'label' => 'court order', 'impr28' => 210, 'pos28' => 12.44 ) );
$rr = insightweb_rec_shape_rising(
	array(
		array( 'term' => 'Court order', 'norm' => 'court order', 'sources' => 'trends_rss,gdelt', 'growth' => 3.5, 'first_seen' => '2026-12-01', 'last_seen' => '2026-12-06', 'kw_id' => 9, 'page' => '/library/court-order/', 'action' => 'guide-update', 'status' => 'noted' ),
		array( 'term' => 'nowhere term', 'norm' => 'nowhere term', 'sources' => 'trends_rss', 'growth' => null, 'first_seen' => '2026-12-06', 'last_seen' => '2026-12-06', 'kw_id' => 0, 'page' => '', 'action' => 'new-guide', 'status' => 'new' ),
		array( 'term' => 'dropped', 'norm' => 'dropped', 'sources' => '', 'growth' => 2.0, 'first_seen' => '2026-12-01', 'last_seen' => '2026-12-01', 'kw_id' => 0, 'page' => '', 'action' => '', 'status' => 'dismissed' ),
	),
	$kw
);
rsrc_check( array_reduce( $rr, fn( $c, $r ) => $c && null === $r['impr'], true ), 'rising: impr is null on every row (a term has no figures of its own)' );
rsrc_check( 'court order' === $rr[0]['linked_keyword'] && 210 === $rr[0]['linked_impr'] && 12.4 === $rr[0]['linked_pos'], 'rising: linked keyword figures sit under linked_* keys' );
rsrc_check( 3.5 === $rr[0]['growth'] && '/library/court-order/' === $rr[0]['matching_page'] && 'noted' === $rr[0]['state'], 'rising: growth, matching page and noted state' );
rsrc_check( null === $rr[1]['linked_impr'] && null === $rr[1]['linked_keyword'] && null === $rr[1]['matching_page'] && null === $rr[1]['growth'], 'rising: no link, no page, no growth → nulls' );
rsrc_check( 'new' === $rr[1]['state'] && 'dismissed' === $rr[2]['state'] && array( 'trends_rss', 'gdelt' ) === $rr[0]['sources'], 'rising: state new or dismissed; sources as a list' );

// A rising term inherits the decision of the keyword it is linked to (owner item 5, follow-up, 11 Dec 2026): decided keyword
// => dismissed; reopened => new again. A term with no link is unaffected.
$kwd  = array( 9 => array( 'label' => 'court order', 'impr28' => 210, 'pos28' => 12.44, 'dismissed' => 1 ) );
$kwr  = array( 9 => array( 'label' => 'court order', 'impr28' => 210, 'pos28' => 12.44, 'dismissed' => 0 ) );
$term = array( array( 'term' => 'Court order', 'norm' => 'court order', 'sources' => 'trends_rss', 'growth' => 3.5, 'first_seen' => '2026-12-01', 'last_seen' => '2026-12-06', 'kw_id' => 9, 'page' => '/library/court-order/', 'action' => 'guide-update', 'status' => 'new' ) );
rsrc_check( 'dismissed' === insightweb_rec_shape_rising( $term, $kwd )[0]['state'], 'rising: a term linked to a decided keyword inherits the decision (state dismissed)' );
rsrc_check( 'new' === insightweb_rec_shape_rising( $term, $kwr )[0]['state'], 'rising: once the keyword is reopened, its term is new again' );
rsrc_check( 'new' === insightweb_rec_shape_rising( array( array_merge( $term[0], array( 'kw_id' => 0 ) ) ), $kwd )[0]['state'], 'rising: a term with no linked keyword is not affected by a decided keyword' );

/* ---------- 7. Duplicate evidence ---------- */
$dup = insightweb_rec_shape_duplicates( array( '/old-slug/' => '/new-slug/' ), array( '/old-slug/' => array( 'impr' => 14 ) ), true );
rsrc_check( false === $dup['canonical_available'] && 'not_available' === $dup['canonical'], 'duplicates: canonical reported as not available (not stored)' );
rsrc_check( true === $dup['redirect_available'] && '/new-slug/' === $dup['rows'][0]['redirects_to'] && 14 === $dup['rows'][0]['impr'] && 'not_available' === $dup['rows'][0]['canonical'], 'duplicates: redirect per old address with impressions; canonical per row not available' );
$dup0 = insightweb_rec_shape_duplicates( array(), array(), false );
rsrc_check( false === $dup0['redirect_available'] && array() === $dup0['rows'], 'duplicates: no redirects stored → empty rows, redirect not available' );

/* ---------- 7b. Why a page is not indexed (B3) ---------- */
$cls = array(
	'Not found (404)'                                  => 'error',
	'Server error (5xx)'                               => 'error',
	'Soft 404'                                         => 'error',
	'Blocked by robots.txt'                            => 'error',
	'Blocked due to access forbidden (403)'            => 'error',
	'Redirect error'                                   => 'error',
	"Discovered \u{2013} currently not indexed"         => 'google_choice',
	'Discovered - currently not indexed'               => 'google_choice',
	"Crawled \u{2013} currently not indexed"            => 'google_choice',
	'URL is unknown to Google'                         => 'unknown',
	"Excluded by \u{2018}noindex\u{2019} tag"            => 'intended',
	"Excluded by 'noindex' tag"                        => 'intended',
	'Page with redirect'                               => 'intended',
	'Alternate page with proper canonical tag'         => 'intended',
	'Duplicate without user-selected canonical'        => 'other', // Google picked the canonical: a problem, not intended (B3 review)
	'Duplicate, Google chose different canonical than user' => 'other',
	'Something Google says one day'                    => 'other',
	''                                                 => 'other',
);
foreach ( $cls as $reason => $want ) {
	rsrc_check( $want === insightweb_rec_index_class( (string) $reason ), 'index class: "' . $reason . '" is ' . $want );
}
rsrc_check( 'intended' === insightweb_rec_index_class( "EXCLUDED BY \u{2018}NOINDEX\u{2019} TAG" ), 'index class: matched without regard to case' );
rsrc_check( 'directory' === insightweb_rec_section( '/directory/org/x/' ), 'section: the first path segment' );
rsrc_check( 'home' === insightweb_rec_section( '/' ) && 'home' === insightweb_rec_section( '' ), 'section: the home page is home' );
rsrc_check( 'news' === insightweb_rec_section( 'https://example.org/News/x/?a=1' ), 'section: from a full address, lower case, no query' );

/* ---------- 8. Rules around the file ---------- */
$src = (string) file_get_contents( __DIR__ . '/../includes/functions/rec-sources.php' );
$boot = (string) file_get_contents( __DIR__ . '/../includes/core/bootstrap.php' );
rsrc_check( false !== strpos( $boot, "'includes/functions/rec-sources.php'" ), 'bootstrap loads rec-sources.php with the other function files' );
rsrc_check( 0 === preg_match( '/update_option|add_option|delete_option|->insert\(|->update\(|->delete\(|->query\(|wp_remote_|wp_safe_remote|file_put_contents/', $src ), 'rec-sources.php only reads: no write, no network call' );
rsrc_check( 0 === preg_match( "/\xE2\x80\x94|\xE2\x80\x93/u", $src ), 'rec-sources.php has no em or en dash' );
rsrc_check( 0 === preg_match( '/animal writes|kits core|wugweb\.com/i', $src ), 'rec-sources.php names no tenant and no Kits Core' );

echo $rsrc_n ? "rec-sources: $rsrc_n checks\n" : '';
if ( PHP_SAPI === 'cli' && realpath( $_SERVER['SCRIPT_FILENAME'] ?? '' ) === realpath( __FILE__ ) ) {
	exit( $GLOBALS['iw_fail'] ? 1 : 0 );
}
