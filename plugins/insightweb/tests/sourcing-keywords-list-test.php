<?php
/**
 * The standard list functions of the Sourcing keywords table: search by keyword (case-insensitive, any part of the word, empty
 * shows all), paging (per page, page number clamped, the last page short), the checkbox value. Usage:
 * php plugins/insightweb/tests/sourcing-keywords-list-test.php
 *
 * @package insightweb
 */

require __DIR__ . '/fixtures/sk-harness.php';

$rows = array();
foreach ( array( 'Wildlife rescue', 'Animal welfare', 'Stray dogs', 'Cat adoption', 'Rescue centres' ) as $t ) {
	$rows[] = array( 'term' => $t, 'roles' => 1 );
}
sk_ok( 5 === count( insightweb_si_sk_filter( $rows, '' ) ) && 5 === count( insightweb_si_sk_filter( $rows, '   ' ) ), 'an empty search shows every row' );
$hit = insightweb_si_sk_filter( $rows, 'RESCUE' );
sk_ok( 2 === count( $hit ) && 'Wildlife rescue' === $hit[0]['term'] && 'Rescue centres' === $hit[1]['term'], 'search is case-insensitive and matches any part of the keyword' );
sk_ok( array() === insightweb_si_sk_filter( $rows, 'zebra' ), 'no match gives no rows' );
sk_ok( 1 === count( insightweb_si_sk_filter( $rows, ' cat ' ) ), 'the search is trimmed' );
sk_ok( 1 === count( insightweb_si_sk_filter( array( array( 'term' => 'Café menu', 'roles' => 1 ) ), 'CAFÉ' ) ), 'accented letters match case-insensitively' );

$p1 = insightweb_si_sk_slice( $rows, 1, 2 );
$p3 = insightweb_si_sk_slice( $rows, 3, 2 );
sk_ok( 2 === count( $p1 ) && 'Wildlife rescue' === $p1[0]['term'], 'page 1 holds the first two' );
sk_ok( 1 === count( $p3 ) && 'Rescue centres' === $p3[0]['term'], 'the last page is short' );
sk_ok( 1 === count( insightweb_si_sk_slice( $rows, 99, 2 ) ), 'a page past the end shows the last page' );
sk_ok( 5 === count( insightweb_si_sk_slice( $rows, 0, 50 ) ), 'page 0 is page 1; a large per page shows everything' );
sk_ok( 3 === insightweb_si_sk_pages( 5, 2 ) && 1 === insightweb_si_sk_pages( 0, 50 ) && 1 === insightweb_si_sk_pages( 5, 0 ), 'page count: ceil, never below 1, per page 0 is safe' );
sk_ok( 'Wildlife rescue' === insightweb_si_sk_row_id( $rows[0] ) && insightweb_si_sk_row_id( $rows[0] ) !== insightweb_si_sk_row_id( $rows[1] ), 'the checkbox value is the keyword, one per row' );

sk_done( 'sourcing-keywords-list' );
