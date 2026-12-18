<?php
/**
 * Sourcing keywords with SourceWeb absent: the tab still shows; Fetched and Published read "Not available: needs SourceWeb" (a
 * string, never 0); InsightWeb's own figures are filled; a missing figure is a dash and a measured zero is 0.
 * Usage: php plugins/insightweb/tests/sourcing-keywords-nosourceweb-test.php
 *
 * @package insightweb
 */

require __DIR__ . '/fixtures/sk-harness.php';

sk_ok( ! function_exists( 'sourceweb_sourcing_kw_report' ), 'precondition: no SourceWeb function in this process' );
$state = insightweb_si_sk_report( 30 );
sk_ok( 'absent' === $state['state'], 'no function: the report state is absent' );
$own  = array(
	array( 'label' => 'Topic Word', 'roles' => 1, 'impr28' => 120 ),
	array( 'label' => 'Quiet Word', 'roles' => 1, 'impr28' => 0 ),
	array( 'label' => 'New Word', 'roles' => 257, 'impr28' => null ),
);
$rows = insightweb_si_sk_rows( $own, $state, null );
sk_ok( 3 === count( $rows ), 'every InsightWeb Sourcing keyword shows with SourceWeb absent' );
foreach ( $rows as $r ) {
	sk_ok( null === $r['fetched'] && null === $r['published'], 'fetched and published are null, not 0, for ' . $r['term'] );
	sk_ok( 'Not available: needs SourceWeb' === insightweb_si_sk_cell( $r, 'fetched', false ) && 'Not available: needs SourceWeb' === insightweb_si_sk_cell( $r, 'published', false ), 'cell text for ' . $r['term'] );
}
$by = array();
foreach ( $rows as $r ) {
	$by[ $r['term'] ] = $r;
}
sk_ok( '120' === insightweb_si_sk_cell( $by['Topic Word'], 'kw_impr', false ), 'the keyword impressions are InsightWeb\'s own and filled' );
sk_ok( '0' === insightweb_si_sk_cell( $by['Quiet Word'], 'kw_impr', false ), 'a measured zero is 0' );
sk_ok( '—' === insightweb_si_sk_cell( $by['New Word'], 'kw_impr', false ), 'no figure is a dash' );
sk_ok( null === $by['Topic Word']['impr'] && '—' === insightweb_si_sk_cell( $by['Topic Word'], 'impr', false ), 'no page figures without published items: dash, not 0' );
sk_ok( false === insightweb_si_sk_has_records( $state ), 'no records, so the Search column is left out' );
sk_done( 'sourcing-keywords-nosourceweb' );
