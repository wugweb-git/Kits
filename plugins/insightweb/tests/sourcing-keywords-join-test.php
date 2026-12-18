<?php
/**
 * Joining SourceWeb's records to InsightWeb's keyword rows on InsightWeb's normal form ("Book" is "Books"; "TOPIC WORD" is "Topic Word"),
 * one row per keyword, sums over the published items' pages. Usage: php plugins/insightweb/tests/sourcing-keywords-join-test.php
 *
 * @package insightweb
 */

require __DIR__ . '/fixtures/sk-harness.php';

$report = sk_report(
	array(
		sk_report_row( array( 'label' => 'TOPIC WORD', 'news_f' => 3, 'legal_f' => 2, 'news_p' => 1, 'legal_p' => 1, 'pub_ids' => array( 11, 12 ) ) ),
		sk_report_row( array( 'label' => 'Book', 'news_f' => 1, 'legal_f' => 0, 'news_p' => 0, 'legal_p' => 0, 'pub_ids' => array(), 'estimated' => true ) ),
		sk_report_row( array( 'label' => 'Only In SourceWeb', 'roles' => 257, 'is_search' => true, 'search_on' => false, 'pub_ids' => array() ) ),
	)
);
$state = array( 'state' => 'ok', 'records' => true, 'rows' => $report['rows'] );
$own   = array(
	array( 'label' => 'Topic Word', 'roles' => 1, 'impr28' => 40 ),
	array( 'label' => 'Books', 'roles' => 1, 'impr28' => 7 ),
	array( 'label' => 'Canned Word', 'roles' => 16, 'impr28' => 900 ), // Role bits on InsightWeb's row, SourceWeb has no record: never listed.
	array( 'label' => 'Another Canned', 'roles' => 2, 'impr28' => 0 ),
);
$pages = array( 11 => array( 'impr' => 100, 'clicks' => 4 ), 12 => array( 'impr' => 50, 'clicks' => 1 ) );
$rows  = insightweb_si_sk_rows( $own, $state, $pages );
$by    = array();
foreach ( $rows as $r ) {
	$by[ $r['term'] ] = $r;
}
sk_ok( 3 === count( $rows ), 'exactly the three keywords of the report: two joined, one only in SourceWeb: ' . implode( ' | ', array_keys( $by ) ) );
sk_ok( isset( $by['Topic Word'] ) && 5 === $by['Topic Word']['fetched'] && 2 === $by['Topic Word']['published'], 'TOPIC WORD joins Topic Word; fetched 3+2, published 1+1' );
sk_ok( 3 === $by['Topic Word']['fetched_split']['news'] && 2 === $by['Topic Word']['fetched_split']['library'], 'the News and Library counts are kept in the split' );
sk_ok( 40 === $by['Topic Word']['kw_impr'] && 150 === $by['Topic Word']['impr'] && 5 === $by['Topic Word']['clicks'], 'keyword impressions from InsightWeb; page figures summed over the published items' );
sk_ok( isset( $by['Books'] ) && 1 === $by['Books']['fetched'] && 7 === $by['Books']['kw_impr'], 'Book joins Books by the normal form' );
sk_ok( 0 === $by['Books']['impr'] && 0 === $by['Books']['clicks'], 'no published items with fresh Search Console data: a measured 0' );
sk_ok( isset( $by['Only In SourceWeb'] ) && null === $by['Only In SourceWeb']['kw_impr'], 'a keyword only SourceWeb has still shows; its keyword impressions are missing, a dash' );
sk_ok( ! isset( $by['Canned Word'] ) && ! isset( $by['Another Canned'] ), 'an InsightWeb keyword with role bits but no SourceWeb record is NOT listed' );
sk_ok( insightweb_si_sk_has_records( $state ), 'records: Search column shows' );
sk_ok( true === $by['Only In SourceWeb']['is_search'] && false === $by['Only In SourceWeb']['search_on'], 'Search is SourceWeb\'s On/Off' );
// SourceWeb's report also carries worker roles that are not sourcing: a Press-only keyword is not a Sourcing keyword.
$state2 = array(
	'state'   => 'ok',
	'records' => true,
	'rows'    => sk_report(
		array(
			sk_report_row( array( 'label' => 'Press Only Word', 'roles' => INSIGHTWEB_KW_ROLE_PRESS, 'pub_ids' => array() ) ),
			sk_report_row( array( 'label' => 'Category Only Word', 'roles' => INSIGHTWEB_KW_ROLE_CATEGORY, 'pub_ids' => array() ) ),
			sk_report_row( array( 'label' => 'Search Only Word', 'roles' => INSIGHTWEB_KW_ROLE_SEARCH, 'pub_ids' => array() ) ),
			sk_report_row( array( 'label' => 'Press And Include', 'roles' => INSIGHTWEB_KW_ROLE_PRESS | INSIGHTWEB_KW_ROLE_INCLUDE, 'pub_ids' => array() ) ),
		)
	)['rows'],
);
$names = array_column( insightweb_si_sk_rows( array(), $state2, null ), 'term' );
sk_ok( ! in_array( 'Press Only Word', $names, true ), 'a SourceWeb record with only the Press role is not listed: ' . implode( ' | ', $names ) );
sk_ok( in_array( 'Search Only Word', $names, true ) && in_array( 'Press And Include', $names, true ), 'a SourceWeb record with a sourcing role (Search, Include) still shows' );
sk_done( 'sourcing-keywords-join' );
