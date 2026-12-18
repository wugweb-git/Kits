<?php
/**
 * The check after "mark done" (owner-approved, B2): the scorer compares equal windows of the target with the rest of the site,
 * says "too little data" when it cannot read a type, and the windows are dated from the day it was marked done.
 *
 * Plain PHP: loads only includes/functions/rec-check.php.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', '/' ); // The file refuses a direct request without it.
}
if ( ! function_exists( '__' ) ) {
	function __( $s ) { return $s; } // the unclear note is a translated sentence now.
}
require_once __DIR__ . '/../includes/functions/rec-check.php';

$GLOBALS['iw_fail'] = $GLOBALS['iw_fail'] ?? 0;
$rc_chk = function ( $cond, $name ) {
	echo ( $cond ? 'ok   ' : 'FAIL ' ) . $name . "\n";
	if ( ! $cond ) {
		$GLOBALS['iw_fail']++;
	}
};

// A window summary: days present, impressions, clicks, and position times impressions.
$win = function ( $days, $impr, $clicks, $pos = null ) {
	return array(
		'days'       => $days,
		'impr'       => $impr,
		'clicks'     => $clicks,
		'pos_x_impr' => null === $pos ? 0.0 : $pos * $impr,
	);
};
$flat   = array( 'before' => $win( 14, 100000, 1500 ), 'after' => $win( 14, 100000, 1500 ) );
$lift   = array( 'before' => $win( 14, 100000, 1500 ), 'after' => $win( 14, 100000, 6000 ) ); // control CTR x4
$empty  = array( 'before' => $win( 0, 0, 0 ), 'after' => $win( 0, 0, 0 ) );
$target = fn( $b, $a ) => array( 'before' => $b, 'after' => $a );

// (a) Low CTR: 6 clicks in 1,000 before, 24 in 1,000 after, control flat: helped.
$r = insightweb_rec_check_eval( 'low-ctr', $target( $win( 14, 1000, 6 ), $win( 14, 1000, 24 ) ), $flat, array() );
$rc_chk( 'helped' === $r['result'] && true === $r['control'], '(a) low-ctr 6/1000 to 24/1000, control flat: helped' );

// (b) The same lift, but the control CTR also rose x4: the site moved, so the same.
$r = insightweb_rec_check_eval( 'low-ctr', $target( $win( 14, 1000, 6 ), $win( 14, 1000, 24 ) ), $lift, array() );
$rc_chk( 'same' === $r['result'], '(b) the control CTR also x4: same' );

// (c) Only 60 impressions after: too little data (100 needed).
$r = insightweb_rec_check_eval( 'low-ctr', $target( $win( 14, 1000, 6 ), $win( 14, 60, 3 ) ), $flat, array() );
$rc_chk( 'unclear' === $r['result'] && '' !== $r['reason'], '(c) 60 impressions after: unclear, with a reason' );

// (d) Striking: average position 12.0 then 9.5 with 200 impressions each: helped (crosses into the top ten).
$r = insightweb_rec_check_eval( 'striking', $target( $win( 14, 200, 10, 12.0 ), $win( 14, 200, 30, 9.5 ) ), $empty, array() );
$rc_chk( 'helped' === $r['result'], '(d) striking 12.0 to 9.5 with 200 impressions each: helped' );

// (e) Striking with 30 impressions after: too little data (50 needed).
$r = insightweb_rec_check_eval( 'striking', $target( $win( 14, 200, 10, 12.0 ), $win( 14, 30, 2, 9.5 ) ), $empty, array() );
$rc_chk( 'unclear' === $r['result'], '(e) striking with 30 impressions after: unclear' );

// (f) Not indexed, now indexed: helped.
$r = insightweb_rec_check_eval( 'not-indexed', $target( $win( 14, 0, 0 ), $win( 14, 0, 0 ) ), $empty, array( 'evaluated' => true, 'indexed_now' => true ) );
$rc_chk( 'helped' === $r['result'], '(f) not-indexed, indexed now: helped' );

// (g) The source was not evaluated (no inspection since done): too little data.
$r = insightweb_rec_check_eval( 'not-indexed', $target( $win( 14, 0, 0 ), $win( 14, 0, 0 ) ), $empty, array( 'evaluated' => false ) );
$rc_chk( 'unclear' === $r['result'], '(g) not evaluated: unclear' );

// (h) Only 8 days of data in the after-window (10 needed): unclear.
$r = insightweb_rec_check_eval( 'low-ctr', $target( $win( 14, 1000, 6 ), $win( 8, 1000, 24 ) ), $flat, array() );
$rc_chk( 'unclear' === $r['result'], '(h) 8 days present in the after-window: unclear' );

// (i) No control (a one-page site): the result is still computed, and says there was no control.
$r = insightweb_rec_check_eval( 'low-ctr', $target( $win( 14, 1000, 6 ), $win( 14, 1000, 24 ) ), $empty, array() );
$rc_chk( 'helped' === $r['result'] && false === $r['control'], '(i) empty control: computed, control false' );

// Windows: done 7 Dec 2026 10:00 UTC; 14 days before, 3-day lag, 14 days after, due 20 days after the done day.
$done = strtotime( '2026-12-07 10:00 UTC' );
$w    = insightweb_rec_check_windows( $done, 14, 3, new DateTimeZone( 'UTC' ) );
$rc_chk( '2026-11-23' === $w['before']['from'] && '2026-12-06' === $w['before']['to'], 'windows: before is 23 Nov to 6 Dec' );
$rc_chk( '2026-12-10' === $w['after']['from'] && '2026-12-23' === $w['after']['to'], 'windows: after is 10 to 23 Dec (3 days after done)' );
$rc_chk( '2026-12-27' === gmdate( 'Y-m-d', $w['due'] ), 'windows: due is 27 Dec (done day plus 20)' );
$rc_chk( 20 === insightweb_rec_check_due_days( 14, 3 ), 'due = lag + window + lag = 20' );

echo $GLOBALS['iw_fail'] ? $GLOBALS['iw_fail'] . " failed\n" : "all ok\n";
exit( $GLOBALS['iw_fail'] ? 1 : 0 );
