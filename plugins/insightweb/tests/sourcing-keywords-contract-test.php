<?php
/**
 * The contract with sourceweb_sourcing_kw_report(): the documented shape is pinned here. If SourceWeb changes the shape, this
 * test FAILS LOUDLY (and at run time the tab says so, with no figures from it). Usage:
 * php plugins/insightweb/tests/sourcing-keywords-contract-test.php
 *
 * @package insightweb
 */

require __DIR__ . '/fixtures/sk-harness.php';

sk_ok( insightweb_si_sk_report_valid( sk_report( array( sk_report_row() ) ) ), 'the documented shape is valid' );
sk_ok( insightweb_si_sk_report_valid( sk_report( array(), false ) ), 'an empty report is valid' );
foreach ( array_keys( sk_report_row() ) as $key ) {
	$row = sk_report_row();
	unset( $row[ $key ] );
	sk_ok( ! insightweb_si_sk_report_valid( sk_report( array( $row ) ) ), 'a row without "' . $key . '" is NOT valid (contract changed)' );
}
sk_ok( ! insightweb_si_sk_report_valid( array( 'rows' => array() ) ), 'a report without "records" is not valid' );
sk_ok( ! insightweb_si_sk_report_valid( 'x' ) && ! insightweb_si_sk_report_valid( null ), 'a non-array is not valid' );
sk_ok( ! insightweb_si_sk_report_valid( sk_report( array( sk_report_row( array( 'pub_ids' => 'x' ) ) ) ) ), 'pub_ids must be a list' );
sk_ok( ! insightweb_si_sk_report_valid( sk_report( array( sk_report_row( array( 'news_f' => 'many' ) ) ) ) ), 'counts must be numbers' );

// A changed shape never fatals: the state says so and the figures from it are null.
function sourceweb_sourcing_kw_report( $days = 30 ) {
	return array( 'records' => true, 'rows' => array( array( 'label' => 'Topic Word', 'fetched' => 4 ) ) );
}
$state = insightweb_si_sk_report( 30 );
sk_ok( 'invalid' === $state['state'], 'a function whose shape changed gives the state invalid, not a fatal' );
$rows = insightweb_si_sk_rows( array( array( 'label' => 'Topic Word', 'roles' => 1, 'impr28' => 5 ) ), $state, null );
sk_ok( array() === $rows, 'invalid: no rows (InsightWeb\'s own keywords are not listed in their place)' );
$row = array( 'term' => 'Topic Word', 'roles' => 1, 'fetched' => null, 'published' => null, 'kw_impr' => 5, 'impr' => null, 'clicks' => null, 'state' => 'invalid' );
sk_ok( 'Not available: SourceWeb changed its report' === insightweb_si_sk_cell( $row, 'fetched', true ), 'invalid: Fetched says SourceWeb changed its report' );
sk_done( 'sourcing-keywords-contract' );
