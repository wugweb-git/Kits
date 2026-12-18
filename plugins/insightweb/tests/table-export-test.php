<?php
/**
 * The shared table CSV (insightweb_table_csv): header row of the shown column titles, one line per row, quoting, and a leading
 * quote on any text a spreadsheet would run as a formula. Usage: php plugins/insightweb/tests/table-export-test.php
 *
 * @package insightweb
 */

require __DIR__ . '/fixtures/sk-harness.php';
require dirname( __DIR__ ) . '/includes/functions/table-export.php';

$cols = array( 'term' => 'Keyword', 'fetched' => 'Fetched', 'impr' => 'Impressions' );
$rows = array(
	array( 'term' => 'Wildlife rescue', 'fetched' => 20, 'impr' => null ),
	array( 'term' => 'Dogs, "stray"', 'fetched' => 4, 'impr' => 12 ),
	array( 'term' => '=HYPERLINK("x")', 'fetched' => 0, 'impr' => 1 ),
);
$cell = function ( $row, $col ) {
	return 'term' === $col ? (string) $row['term'] : insightweb_si_sk_cell( $row, $col );
};
$csv  = insightweb_table_csv( $cols, $rows, $cell );
$out  = array_map( function ( $l ) { return str_getcsv( $l, ',', '"', '' ); }, array_filter( explode( "\n", $csv ) ) );
sk_ok( array( 'Keyword', 'Fetched', 'Impressions' ) === $out[0], 'the first line is the column titles' );
sk_ok( 4 === count( $out ), 'one line per row after the titles' );
sk_ok( array( 'Wildlife rescue', '20', '—' ) === $out[1], 'a missing figure is a dash, as on screen' );
sk_ok( 'Dogs, "stray"' === $out[2][0], 'commas and quotes survive' );
sk_ok( "'=HYPERLINK(\"x\")" === $out[3][0], 'text that starts with = gets a leading quote' );
foreach ( array( '+cmd|x', '-2+3', '@a', "\tx", "\rx" ) as $bad ) {
	$one = str_getcsv( trim( explode( "\n", insightweb_table_csv( array( 'term' => 'K' ), array( array( 'term' => $bad ) ), $cell ) )[1], "\r" ), ',', '"', '' );
	sk_ok( "'" === substr( $one[0], 0, 1 ), 'formula start ' . json_encode( $bad ) . ' is neutralised' );
}
// One guard for every CSV the plugin writes (the snapshot export uses the same function): a number stays a number.
foreach ( array( '-3', '+7', '4.5', '12', 'P1', 'stray dogs', '' ) as $fine ) {
	$one = str_getcsv( trim( explode( "\n", insightweb_table_csv( array( 'term' => 'K' ), array( array( 'term' => $fine ) ), $cell ) )[1] ?? '', "\r" ), ',', '"', '' );
	sk_ok( $fine === ( $one[0] ?? '' ) || '' === $fine, 'not a formula, left as it is: ' . json_encode( $fine ) );
}
foreach ( array( '=1+1', '+cmd|x', '-2+3', '@SUM(A1)', '-3', '+7', 'x' ) as $any ) {
	$one = str_getcsv( trim( explode( "\n", insightweb_table_csv( array( 'term' => 'K' ), array( array( 'term' => $any ) ), $cell ) )[1], "\r" ), ',', '"', '' );
	sk_ok( insightweb_si_csv_cell( $any ) === $one[0], 'the table CSV and insightweb_si_csv_cell agree on ' . json_encode( $any ) );
}
sk_ok( "K\n" === insightweb_table_csv( array( 'term' => 'K' ), array(), $cell ), 'no rows: just the titles' );
sk_ok( 'insightweb-sourcing-keywords-2026-12-18.csv' === insightweb_table_csv_name( 'sourcing-keywords', '2026-12-18' ), 'the file name carries the date' );
// The table state read back from the form's referer: only the keys a table reads, and plain text values.
if ( ! function_exists( 'sanitize_text_field' ) ) {
	function sanitize_text_field( $s ) {
		return trim( strip_tags( (string) $s ) );
	}
}
$st = insightweb_table_export_state_args( array( 'orderby' => 'a-b', 'order' => 'desc', 'paged' => '3', 's' => 'x<b>y</b>', 'view' => 'all', 'period' => '3m', 'sub' => 'sourcing', 'server_s' => 'q', 'action' => 'delete', '_wpnonce' => 'n', 'insightweb_export' => 'x', 'evil' => 'y', 'a[]' => '1', 'tab' => array( 'x' ) ) );
sk_ok( array( 'orderby' => 'a-b', 'order' => 'desc', 'paged' => '3', 's' => 'xy', 'view' => 'all', 'period' => '3m', 'sub' => 'sourcing', 'server_s' => 'q' ) === $st, 'referer args: only table-state keys kept, values sanitised: ' . json_encode( $st ) );
sk_ok( array() === insightweb_table_export_state_args( array( 'action' => 'export_csv', 'page' => 'x', 'insightweb_box' => 'b' ) ), 'referer args: action, nonce, page and box are never copied' );
sk_done( 'table-export' );
