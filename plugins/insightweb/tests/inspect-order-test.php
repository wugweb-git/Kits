<?php
/**
 * Tests (no WordPress) for the URL Inspection order (includes/functions/inspect-order.php), indexing project phase 1 task 2:
 *
 * 1. With an allowance of 10, the changed page comes first, then the recheck-due page, then never checked, then not
 *    indexed with impressions, then one indexed page per section, then the oldest.
 * 2. A page changed every day comes up at most once in three days (it waits while checked under three days ago).
 * 3. The result never exceeds the allowance and never repeats a path; a zero allowance gives nothing.
 *
 * Usage: php plugins/insightweb/tests/inspect-order-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
define( 'DAY_IN_SECONDS', 86400 );
require_once dirname( __DIR__ ) . '/includes/functions/inspect-order.php';

$fail = 0;
function chk( $ok, $what ) { global $fail; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n"; if ( ! $ok ) { ++$fail; } }

$now = 1_800_000_000;
$day = DAY_IN_SECONDS;

// 1. Priority order with an allowance of 10.
$pages = array(
	'/blog/changed'     => array( 'modified' => $now - $day, 'section' => 'blog' ),   // changed since its check (fetched 5 days ago)
	'/shop/recheck'     => array( 'modified' => $now - 40 * $day, 'section' => 'shop' ),
	'/news/never'       => array( 'modified' => $now - 2 * $day, 'section' => 'news' ), // never checked
	'/blog/unindexed'   => array( 'modified' => $now - 50 * $day, 'section' => 'blog' ),
	'/shop/indexed-a'   => array( 'modified' => $now - 60 * $day, 'section' => 'shop' ),
	'/news/indexed-b'   => array( 'modified' => $now - 60 * $day, 'section' => 'news' ),
);
$known = array(
	'/blog/changed'   => array( 'value' => 1, 'fetched' => $now - 5 * $day, 'impr' => 0 ),
	'/shop/recheck'   => array( 'value' => 1, 'fetched' => $now - 30 * $day, 'impr' => 0 ),
	'/blog/unindexed' => array( 'value' => 0, 'fetched' => $now - 20 * $day, 'impr' => 40 ),
	'/shop/indexed-a' => array( 'value' => 1, 'fetched' => $now - 25 * $day, 'impr' => 0 ),
	'/news/indexed-b' => array( 'value' => 1, 'fetched' => $now - 10 * $day, 'impr' => 0 ),
);
$order = insightweb_inspect_order( $pages, $known, array( '/shop/recheck' ), 10, $now );
chk( '/blog/changed' === ( $order[0] ?? '' ), '1: the changed page comes first' );
chk( '/shop/recheck' === ( $order[1] ?? '' ), '1: the recheck-due page comes second' );
chk( '/news/never' === ( $order[2] ?? '' ), '1: the never-checked page comes third' );
chk( '/blog/unindexed' === ( $order[3] ?? '' ), '1: the not-indexed page with impressions comes fourth' );
chk( in_array( '/shop/indexed-a', $order, true ) && in_array( '/news/indexed-b', $order, true ), '1: the sample takes an indexed page from each section' );

// 2. A page changed daily waits three days after its check.
$daily = array( '/daily' => array( 'modified' => $now - 1, 'section' => 'daily' ) );
$dk    = array( '/daily' => array( 'value' => 1, 'fetched' => $now - $day, 'impr' => 0 ) );
chk( ! in_array( '/daily', insightweb_inspect_order( $daily, $dk, array(), 5, $now ), true ), '2: a page changed a day after its check is not taken again yet' );
$dk['/daily']['fetched'] = $now - 4 * $day;
chk( in_array( '/daily', insightweb_inspect_order( $daily, $dk, array(), 5, $now ), true ), '2: after three days it is taken again' );

// 3. The allowance caps the result and nothing repeats.
$many = array();
$mk   = array();
for ( $i = 0; $i < 30; $i++ ) {
	$many[ '/s' . ( $i % 3 ) . '/p' . $i ] = array( 'modified' => $now - $i, 'section' => 's' . ( $i % 3 ) );
}
$capped = insightweb_inspect_order( $many, $mk, array(), 7, $now );
chk( 7 === count( $capped ) && count( array_unique( $capped ) ) === count( $capped ), '3: the allowance caps the result, with no path twice' );
chk( array() === insightweb_inspect_order( $many, $mk, array(), 0, $now ), '3: a zero allowance gives nothing' );

echo $fail ? "\n$fail failed\n" : "\nall passed\n";
exit( $fail ? 1 : 0 );
