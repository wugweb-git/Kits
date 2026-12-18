<?php
/**
 * Sourcing keywords sub-tab: the columns, their one-word titles, the two-level head and the sort map
 * (includes/functions/sourcing-keywords.php). Usage: php plugins/insightweb/tests/sourcing-keywords-columns-test.php
 *
 * @package insightweb
 */

require __DIR__ . '/fixtures/sk-harness.php';

$with = insightweb_si_sk_columns( true );
$bare = insightweb_si_sk_columns( false );
sk_ok( array( 'term', 'roles', 'search', 'fetched', 'published', 'kw_impr', 'impr', 'clicks' ) === array_keys( $with ), 'columns with real records: keyword, roles, search, fetched, published, impressions, pages impressions, pages clicks' );
sk_ok( array( 'term', 'roles', 'fetched', 'published', 'kw_impr', 'impr', 'clicks' ) === array_keys( $bare ), 'without records Search is left out' );
sk_ok( array( 'Keyword', 'Roles', 'Search', 'Fetched', 'Published', 'Impressions', 'Impressions', 'Clicks' ) === array_values( $with ), 'one-word titles; Impressions for the keyword and for the pages (no invented "Reach")' );
foreach ( $with as $key => $title ) {
	sk_ok( 1 === count( preg_split( '/\s+/', $title ) ) && false === strpbrk( $title, '.():0123456789' ), 'title of ' . $key . ' is one word with no period, bracket or number: ' . $title );
}
$groups = insightweb_si_sk_groups( true );
sk_ok( 'Keyword' === $groups[0][0] && 'Pages' === $groups[1][0] && 2 === count( $groups ), 'two-level head: Keyword and Pages' );
sk_ok( array( 'impr', 'clicks' ) === $groups[1][1] && in_array( 'kw_impr', $groups[0][1], true ), 'Pages holds the two page columns; the keyword impressions sit under Keyword' );
$all = array_merge( $groups[0][1], $groups[1][1] );
sk_ok( array_keys( $with ) === $all, 'the groups cover every column once, in order' );
$sortable = insightweb_si_sk_sortable( true );
sk_ok( ! in_array( 'roles', $sortable, true ) && ! in_array( 'search', $sortable, true ) && in_array( 'fetched', $sortable, true ), 'roles and search labels do not sort; the counts do' );
sk_ok( 'fetched' === insightweb_si_sk_default_sort(), 'default sort is Fetched, high first' );

$rows = array(
	array( 'term' => 'b', 'fetched' => 5, 'published' => 1 ),
	array( 'term' => 'a', 'fetched' => 5, 'published' => 3 ),
	array( 'term' => 'c', 'fetched' => null, 'published' => null ),
	array( 'term' => 'd', 'fetched' => 9, 'published' => 0 ),
);
$by = array_column( insightweb_si_sk_sort( $rows, 'fetched', false ), 'term' );
sk_ok( array( 'd', 'a', 'b', 'c' ) === $by, 'Fetched high first, ties by keyword A to Z, not available last: ' . implode( ',', $by ) );
$by = array_column( insightweb_si_sk_sort( $rows, 'term', true ), 'term' );
sk_ok( array( 'a', 'b', 'c', 'd' ) === $by, 'Keyword A to Z' );
sk_done( 'sourcing-keywords-columns' );
