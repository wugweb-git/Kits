<?php
/**
 * Export selected (CSV) for the list tables: the pure part. A table's bulk action builds its CSV here; admin/components.php
 * streams it (insightweb_table_export_csv) and checks who may ask (insightweb_table_export_gate).
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The CSV text of rows: a title line, then one line per row. Text a spreadsheet would run as a formula (it starts with = + - @, a
 * tab or a carriage return) gets a leading single quote.
 *
 * @param array<string,string> $columns Column key => header label, the visible columns in order (hidden ones are left out by the caller).
 * @param array[]|object[]     $rows    The rows to write, in order.
 * @param callable             $cell    ( row, column key ) => the cell's plain text, as the table shows it.
 */
function insightweb_table_csv( array $columns, array $rows, callable $cell ): string {
	$fh   = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- an in-memory buffer.
	$safe = function ( string $v ): string {
		return '' !== $v && false !== strpos( "=+-@\t\r", $v[0] ) ? "'" . $v : $v;
	};
	fputcsv( $fh, array_map( $safe, array_values( $columns ) ), ',', '"', '' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	foreach ( $rows as $r ) {
		$line = array();
		foreach ( array_keys( $columns ) as $c ) {
			$line[] = $safe( (string) call_user_func( $cell, $r, $c ) );
		}
		fputcsv( $fh, $line, ',', '"', '' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}
	rewind( $fh );
	$out = (string) stream_get_contents( $fh );
	fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	return $out;
}

/**
 * The download's file name: insightweb-<table>-<date>.csv.
 *
 * @param string $table Table slug, such as sourcing-keywords.
 * @param string $date  Y-m-d.
 */
function insightweb_table_csv_name( string $table, string $date ): string {
	return 'insightweb-' . $table . '-' . $date . '.csv';
}
