<?php
/**
 * Sourcing keywords with SourceWeb absent: the tab has no rows (the rows are SourceWeb's report, never InsightWeb's own role bits); a
 * missing figure is a dash and a measured zero is 0.
 * Usage: php plugins/insightweb/tests/sourcing-keywords-nosourceweb-test.php
 *
 * @package insightweb
 */

require __DIR__ . '/fixtures/sk-harness.php';

sk_ok( ! function_exists( 'sourceweb_sourcing_kw_report' ), 'precondition: no SourceWeb function in this process' );
$state = insightweb_si_sk_report( 30 );
sk_ok( 'absent' === $state['state'], 'no function: the report state is absent' );
// InsightWeb's own keyword rows carry role bits too (set by its keyword sync), but they are never the rows of this view.
$own  = array(
	array( 'label' => 'Topic Word', 'roles' => 1, 'impr28' => 120 ),
	array( 'label' => 'Quiet Word', 'roles' => 1, 'impr28' => 0 ),
	array( 'label' => 'New Word', 'roles' => 257, 'impr28' => null ),
);
$rows = insightweb_si_sk_rows( $own, $state, null );
sk_ok( array() === $rows, 'SourceWeb absent: no rows at all, whatever role bits InsightWeb\'s keywords carry' );
sk_ok( array() === insightweb_si_sk_rows( $own, $state, array( 11 => array( 'impr' => 5, 'clicks' => 1 ) ) ), 'absent, with page figures: still no rows' );
sk_ok( false === insightweb_si_sk_has_records( $state ), 'no records, so the Search column is left out' );
// The cell text for a missing figure stays defined (used when a report row has no Search Console record to join).
$row = array( 'term' => 'Any Word', 'roles' => 1, 'fetched' => 2, 'published' => 1, 'kw_impr' => null, 'impr' => null, 'clicks' => null, 'state' => 'ok' );
sk_ok( '—' === insightweb_si_sk_cell( $row, 'kw_impr' ) && '—' === insightweb_si_sk_cell( $row, 'impr' ), 'no figure is a dash' );
$row['kw_impr'] = 0;
sk_ok( '0' === insightweb_si_sk_cell( $row, 'kw_impr' ), 'a measured zero is 0' );
sk_done( 'sourcing-keywords-nosourceweb' );
