<?php
/**
 * Tests (no WordPress) for the URL Inspection order (includes/functions/inspect-order.php), indexing project phase 1 task 2:
 *
 * 1. With an allowance of 10, the changed page comes first, then the recheck-due page, then never checked, then not
 *    indexed with impressions, then one indexed page per section, then the oldest.
 * 2. A not-indexed page is taken in step 4 only when it has impressions.
 * 3. A page changed daily waits three days after its check.
 * 4. The changed group is capped at half the room, so never-checked pages keep a share on a bulk edit.
 * 5. The result never exceeds the allowance, never repeats a path, and a zero allowance gives nothing.
 * 6. Memory stays flat as the page count grows: the stream is read once, and only the top of each group is kept.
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

/** A page record: modified time, section, stored check (or null) and 28-day impressions. */
function rec( int $modified, string $section, ?array $known = null, int $impr = 0 ): array {
	return array( 'modified' => $modified, 'section' => $section, 'known' => $known, 'impr' => $impr );
}

$now = 1800000000;
$day = DAY_IN_SECONDS;

// 1 and 2. Priority order with an allowance of 10, and impressions for step 4.
$pages = array(
	'/blog/changed'   => rec( $now - $day, 'blog', array( 'value' => 1, 'fetched' => $now - 5 * $day ) ),
	'/shop/recheck'   => rec( $now - 40 * $day, 'shop', array( 'value' => 1, 'fetched' => $now - 30 * $day ) ),
	'/news/never'     => rec( $now - 2 * $day, 'news' ),
	'/blog/unindexed' => rec( $now - 50 * $day, 'blog', array( 'value' => 0, 'fetched' => $now - 20 * $day ), 40 ),
	'/shop/indexed-a' => rec( $now - 60 * $day, 'shop', array( 'value' => 1, 'fetched' => $now - 25 * $day ) ),
	'/news/indexed-b' => rec( $now - 60 * $day, 'news', array( 'value' => 1, 'fetched' => $now - 10 * $day ) ),
);
$order = insightweb_inspect_order( $pages, array( '/shop/recheck' ), 10, $now );
chk( '/blog/changed' === ( $order[0] ?? '' ), '1: the changed page comes first' );
chk( '/shop/recheck' === ( $order[1] ?? '' ), '1: the recheck-due page comes second' );
chk( '/news/never' === ( $order[2] ?? '' ), '1: the never-checked page comes third' );
chk( '/blog/unindexed' === ( $order[3] ?? '' ), '2: the not-indexed page with 40 impressions is taken in step 4' );
chk( in_array( '/shop/indexed-a', $order, true ) && in_array( '/news/indexed-b', $order, true ), '1: the sample takes an indexed page from each section' );

$none = $pages;
$none['/blog/unindexed']['impr'] = 0;
$o2   = insightweb_inspect_order( $none, array( '/shop/recheck' ), 10, $now );
chk( ! in_array( '/blog/unindexed', array_slice( $o2, 0, 4 ), true ), '2: a not-indexed page with no impressions does not take step 4' );

// 3. A page changed daily waits three days after its check.
$daily = array( '/daily' => rec( $now - 1, 'daily', array( 'value' => 1, 'fetched' => $now - $day ) ) );
chk( ! in_array( '/daily', insightweb_inspect_order( $daily, array(), 5, $now ), true ), '3: a page changed a day after its check is not taken again yet' );
$daily['/daily']['known']['fetched'] = $now - 4 * $day;
chk( in_array( '/daily', insightweb_inspect_order( $daily, array(), 5, $now ), true ), '3: after three days it is taken again' );

// 4. A bulk edit does not fill the day: changed pages take at most half the room.
$bulk = array();
for ( $i = 0; $i < 30; $i++ ) {
	$bulk[ '/edited/' . $i ] = rec( $now - 3600, 'edited', array( 'value' => 1, 'fetched' => $now - 10 * $day ) );
	$bulk[ '/new/' . $i ]    = rec( $now - $i, 'new' );
}
$b   = insightweb_inspect_order( $bulk, array(), 20, $now );
$cnt = array_count_values( array_map( fn( $p ) => 0 === strpos( $p, '/edited/' ) ? 'changed' : 'never', $b ) );
chk( 9 === ( $cnt['changed'] ?? 0 ), '4: the changed group takes half the room (9 of 18)' );
chk( ( $cnt['never'] ?? 0 ) >= 9, '4: never-checked pages keep their share of the day' );

// 5. The allowance caps the result, nothing repeats, and zero gives nothing.
$many = array();
for ( $i = 0; $i < 30; $i++ ) {
	$many[ '/s' . ( $i % 3 ) . '/p' . $i ] = rec( $now - $i, 's' . ( $i % 3 ) );
}
$capped = insightweb_inspect_order( $many, array(), 7, $now );
chk( 7 === count( $capped ) && count( array_unique( $capped ) ) === count( $capped ), '5: the allowance caps the result, with no path twice' );
chk( array() === insightweb_inspect_order( $many, array(), 0, $now ), '5: a zero allowance gives nothing' );

// 6. Memory: the page stream is read once and only the top of each group is kept. The peak while 40,000 pages go
// through must not grow with the page count (2,000 pages set the bar).
function stream( int $n, int $now, array &$peak ): Generator {
	for ( $i = 0; $i < $n; $i++ ) {
		if ( 0 === $i % 2000 ) {
			$peak['max'] = max( $peak['max'] ?? 0, memory_get_usage() );
		}
		yield '/g/' . $i => rec( $now - $i, 's' . ( $i % 5 ), 0 === $i % 3 ? array( 'value' => $i % 2, 'fetched' => $now - $i * 3600 ) : null, $i % 7 );
	}
}
$base = memory_get_usage();
$p1   = array();
$o1   = insightweb_inspect_order( stream( 2000, $now, $p1 ), array(), 50, $now );
$small = ( $p1['max'] ?? 0 ) - $base;
$base2 = memory_get_usage();
$p2    = array();
$o2b   = insightweb_inspect_order( stream( 40000, $now, $p2 ), array(), 50, $now );
$large = ( $p2['max'] ?? 0 ) - $base2;
chk( 50 === count( $o1 ) && 50 === count( $o2b ), '6: both runs return the allowance' );
chk( $large < $small + 512 * 1024, '6: the peak does not grow with 20x more pages (2,000: ' . $small . ' bytes, 40,000: ' . $large . ' bytes)' );

echo $fail ? "\n$fail failed\n" : "\nall passed\n";
exit( $fail ? 1 : 0 );
