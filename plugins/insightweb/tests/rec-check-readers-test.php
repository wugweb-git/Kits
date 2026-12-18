<?php
/**
 * The after-done readers for the rule types (bug 21): each type's check reads the rows already stored after the item was
 * marked done, and says helped, same or unclear. Made-up rows, no WordPress:
 *
 * 1. gap: the term's impressions on any page of the site count; too few site days is unclear.
 * 2. not-indexed: only a re-inspection after done counts; a group item (no single page) is unclear.
 * 3. crawler-access: only a crawl run after done that covers the page counts.
 * 4. bing-crawl: site-level findings on enough days; a finding above zero is "same".
 * 5. clarity-flag: Clarity data for the page after done; no flag row is a fix only with that data.
 * 6. pagespeed-flag: a PageSpeed measurement of the page after done; a flag is "same".
 * 7. No run after done is unclear for every run-dependent type. The scorer never says "worse" for these six types.
 *
 * Usage: php plugins/insightweb/tests/rec-check-readers-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}
require_once __DIR__ . '/../includes/functions/rec-check.php';

$fail = 0;
$n    = 0;
function rcr_check( $ok, $what ) {
	global $fail, $n;
	++$n;
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n";
	if ( ! $ok ) {
		++$fail;
	}
}

// Check windows for a done day of 2026-06-10: the after-window (done + 3 days, 14 days long) runs 13 June to 26 June.
$done_at = strtotime( '2026-06-10 00:00:00 UTC' );
$from    = '2026-06-11';
$to      = '2026-06-26';
$zero    = array( 'days' => 0, 'impr' => 0, 'clicks' => 0, 'pos_x_impr' => 0.0 );
$empty   = array( 'before' => $zero, 'after' => $zero );

// Judge a type from its read opts, the way the daily job does (windows are not used by these types).
$judge = function ( string $type, array $opts ) use ( $empty ) {
	return insightweb_rec_check_eval( $type, $empty, $empty, $opts );
};
$days  = function ( int $count, string $metric, float $value ) {
	$rows = array();
	for ( $i = 0; $i < $count; $i++ ) {
		$rows[] = array( 'metric' => $metric, 'd' => date( 'Y-m-d', strtotime( '2026-06-11' ) + $i * 86400 ), 'value' => $value );
	}
	return $rows;
};

// 1. gap: the term's impressions on any page count; too few site days is unclear.
$g = insightweb_rec_check_read_gap( 12, 0 );
rcr_check( 'same' === $judge( 'gap', $g )['result'], 'gap: site has data, term absent on any page: same' );
$g = insightweb_rec_check_read_gap( 12, 7 );
rcr_check( 'helped' === $judge( 'gap', $g )['result'], 'gap: term shows on some page after done: helped' );
$g = insightweb_rec_check_read_gap( 3, 0 );
rcr_check( 'unclear' === $judge( 'gap', $g )['result'], 'gap: only 3 site days: unclear, not gone' );

// 2. not-indexed: a re-inspection after done only; group items are unclear.
$ni = insightweb_rec_check_read_not_indexed( '/news/a/', array( 'value' => 1.0, 'fetched' => $done_at + 5 * 86400 ), $done_at );
rcr_check( 'helped' === $judge( 'not-indexed', $ni )['result'], 'not-indexed: re-inspected after done, indexed: helped' );
$ni = insightweb_rec_check_read_not_indexed( '/news/a/', array( 'value' => 0.0, 'fetched' => $done_at + 5 * 86400 ), $done_at );
rcr_check( 'same' === $judge( 'not-indexed', $ni )['result'], 'not-indexed: re-inspected after done, still not indexed: same' );
$ni = insightweb_rec_check_read_not_indexed( '/news/a/', array( 'value' => 1.0, 'fetched' => $done_at - 86400 ), $done_at );
rcr_check( 'unclear' === $judge( 'not-indexed', $ni )['result'], 'not-indexed: inspected only before done: unclear (no run after done)' );
$ni = insightweb_rec_check_read_not_indexed( '/news/a/', null, $done_at );
rcr_check( 'unclear' === $judge( 'not-indexed', $ni )['result'], 'not-indexed: never inspected: unclear' );
$ni = insightweb_rec_check_read_not_indexed( 'unknown:news', array( 'value' => 1.0, 'fetched' => $done_at + 86400 ), $done_at );
rcr_check( 'unclear' === $judge( 'not-indexed', $ni )['result'], 'not-indexed: a group item (no page) is unclear' );

// 3. crawler-access: a run after done that covers the page; a run before done does not count.
$ok_check = array( 'path' => '/news/a/', 'result' => 'ok', 'expected' => false );
$bad      = array( 'path' => '/news/a/', 'result' => 'blocked', 'expected' => false );
$expect   = array( 'path' => '/news/a/', 'result' => 'blocked', 'expected' => true );
$cr = insightweb_rec_check_read_crawl( array( array( 'at' => $done_at + 4 * 86400, 'checks' => array( $ok_check ) ) ), '/news/a/', $done_at );
rcr_check( 'helped' === $judge( 'crawler-access', $cr )['result'], 'crawler-access: run after done covers the page, all ok: helped' );
$cr = insightweb_rec_check_read_crawl( array( array( 'at' => $done_at + 4 * 86400, 'checks' => array( $bad ) ) ), '/news/a/', $done_at );
rcr_check( 'same' === $judge( 'crawler-access', $cr )['result'], 'crawler-access: run after done, page blocked and not expected: same' );
$cr = insightweb_rec_check_read_crawl( array( array( 'at' => $done_at + 4 * 86400, 'checks' => array( $expect ) ) ), '/news/a/', $done_at );
rcr_check( 'helped' === $judge( 'crawler-access', $cr )['result'], 'crawler-access: a blocked check that is expected does not fire: helped' );
$cr = insightweb_rec_check_read_crawl( array( array( 'at' => $done_at - 86400, 'checks' => array( $ok_check ) ) ), '/news/a/', $done_at );
rcr_check( 'unclear' === $judge( 'crawler-access', $cr )['result'], 'crawler-access: run only before done: unclear (no run after done)' );
$cr = insightweb_rec_check_read_crawl( array( array( 'at' => $done_at + 4 * 86400, 'checks' => array( array( 'path' => '/other/', 'result' => 'ok', 'expected' => false ) ) ) ), '/news/a/', $done_at );
rcr_check( 'unclear' === $judge( 'crawler-access', $cr )['result'], 'crawler-access: a run after done that does not cover the page: unclear' );

// 4. bing-crawl: findings on at least 10 days in the window; a finding above zero is same.
$bing_zero = $days( 10, 'code-4xx', 0.0 );
rcr_check( 'helped' === $judge( 'bing-crawl', insightweb_rec_check_read_bing( $bing_zero, $from, $to ) )['result'], 'bing-crawl: 10 days, no finding: helped' );
$bing_some = array_merge( $days( 9, 'code-4xx', 0.0 ), array( array( 'metric' => 'code-4xx', 'd' => '2026-06-25', 'value' => 2.0 ) ) );
rcr_check( 'same' === $judge( 'bing-crawl', insightweb_rec_check_read_bing( $bing_some, $from, $to ) )['result'], 'bing-crawl: 10 days with a 4xx finding: same' );
rcr_check( 'unclear' === $judge( 'bing-crawl', insightweb_rec_check_read_bing( $days( 9, 'code-4xx', 0.0 ), $from, $to ) )['result'], 'bing-crawl: only 9 days: unclear' );
rcr_check( 'unclear' === $judge( 'bing-crawl', insightweb_rec_check_read_bing( $days( 12, 'code-5xx', 0.0 ), '2026-07-01', '2026-07-14' ) )['result'], 'bing-crawl: rows outside the window are not read: unclear' );

// 5. clarity-flag: Clarity data for the page after done. A flag row is same; no flag with data is helped; no data is unclear.
$clar_seen = array( array( 'metric' => 'sessions', 'd' => '2026-06-12', 'value' => 40.0 ) );
rcr_check( 'helped' === $judge( 'clarity-flag', insightweb_rec_check_read_clarity( $clar_seen, $from, $to ) )['result'], 'clarity-flag: Clarity data after done, no flag: helped' );
$clar_flag = array_merge( $clar_seen, array( array( 'metric' => 'flag', 'd' => '2026-06-13', 'value' => 1.0 ) ) );
rcr_check( 'same' === $judge( 'clarity-flag', insightweb_rec_check_read_clarity( $clar_flag, $from, $to ) )['result'], 'clarity-flag: a flag row after done: same' );
rcr_check( 'unclear' === $judge( 'clarity-flag', insightweb_rec_check_read_clarity( array(), $from, $to ) )['result'], 'clarity-flag: no Clarity data for the page: unclear, not fixed' );
$clar_before = array( array( 'metric' => 'sessions', 'd' => '2026-06-01', 'value' => 40.0 ) );
rcr_check( 'unclear' === $judge( 'clarity-flag', insightweb_rec_check_read_clarity( $clar_before, $from, $to ) )['result'], 'clarity-flag: data only before done: unclear' );

// 6. pagespeed-flag: a PageSpeed measurement after done. A flag is same; none after done is unclear.
$psi_ok = array( array( 'metric' => 'flag', 'd' => '2026-06-12', 'value' => 0.0 ), array( 'metric' => 'score-mobile', 'd' => '2026-06-12', 'value' => 92.0 ) );
rcr_check( 'helped' === $judge( 'pagespeed-flag', insightweb_rec_check_read_psi( $psi_ok, $from, $to ) )['result'], 'pagespeed-flag: measured after done, no flag: helped' );
$psi_flag = array( array( 'metric' => 'flag', 'd' => '2026-06-12', 'value' => 1.0 ) );
rcr_check( 'same' === $judge( 'pagespeed-flag', insightweb_rec_check_read_psi( $psi_flag, $from, $to ) )['result'], 'pagespeed-flag: flagged after done: same' );
$psi_before = array( array( 'metric' => 'flag', 'd' => '2026-06-01', 'value' => 0.0 ) );
rcr_check( 'unclear' === $judge( 'pagespeed-flag', insightweb_rec_check_read_psi( $psi_before, $from, $to ) )['result'], 'pagespeed-flag: measured only before done: unclear (no run after done)' );
rcr_check( 'unclear' === $judge( 'pagespeed-flag', insightweb_rec_check_read_psi( array(), $from, $to ) )['result'], 'pagespeed-flag: never measured: unclear' );

// 7. The scorer never says worse for these six types, whatever the rows say.
$worse = false;
foreach ( array( 'gap', 'not-indexed', 'crawler-access', 'bing-crawl', 'clarity-flag', 'pagespeed-flag' ) as $t ) {
	foreach ( array( array( 'evaluated' => false ), array( 'evaluated' => true, 'fires_now' => true, 'indexed_now' => false, 'term_impr_after' => 0 ), array( 'evaluated' => true, 'fires_now' => false, 'indexed_now' => true, 'term_impr_after' => 5 ) ) as $o ) {
		if ( 'worse' === $judge( $t, $o )['result'] ) {
			$worse = true;
		}
	}
}
rcr_check( ! $worse, 'the scorer never says worse for the six run-dependent types' );

echo "\n" . ( $fail ? "$fail FAILED of $n\n" : "all ok ($n)\n" );
exit( $fail ? 1 : 0 );
