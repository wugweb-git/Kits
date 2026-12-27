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
 * The one guard for every CSV this plugin writes (the snapshot export and the tables' Export selected): a CSV cell that a spreadsheet
 * will not run as a formula. Search terms come from outside (Search Console, imports), so a
 * cell that starts with =, +, -, @, a tab or a carriage return gets a leading apostrophe (OWASP's CSV injection advice).
 * Numbers are left alone, so a figure such as -3 stays a number.
 *
 * @param string $s Cell text.
 */
function insightweb_si_csv_cell( string $s ): string {
	if ( '' === $s || is_numeric( $s ) ) {
		return $s;
	}
	return false !== strpos( "=+-@\t\r", $s[0] ) ? "'" . $s : $s;
}

/**
 * The CSV text of rows: a title line, then one line per row. Text a spreadsheet would run as a formula (see insightweb_si_csv_cell()) gets a leading
 * single quote; numbers stay numbers.
 *
 * @param array<string,string> $columns Column key => header label, the visible columns in order (hidden ones are left out by the caller).
 * @param array[]|object[]     $rows    The rows to write, in order.
 * @param callable             $cell    ( row, column key ) => the cell's plain text, as the table shows it.
 */
function insightweb_table_csv( array $columns, array $rows, callable $cell ): string {
	$fh   = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- an in-memory buffer.
	fputcsv( $fh, array_map( 'insightweb_si_csv_cell', array_values( $columns ) ), ',', '"', '' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	foreach ( $rows as $r ) {
		$line = array();
		foreach ( array_keys( $columns ) as $c ) {
			$line[] = insightweb_si_csv_cell( (string) call_user_func( $cell, $r, $c ) );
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

/**
 * The JSON text of rows: an array of associative objects keyed by visible column label.
 *
 * @param array<string,string> $columns Column key => header label (hidden columns left out by caller).
 * @param array[]|object[]     $rows    The rows to write, in order.
 * @param callable             $cell    ( row, column key ) => the cell's plain text, as the table shows it.
 */
function insightweb_table_json( array $columns, array $rows, callable $cell ): string {
	$out = array();
	foreach ( $rows as $r ) {
		$item = array();
		foreach ( $columns as $key => $label ) {
			$item[ $label ] = (string) call_user_func( $cell, $r, $key );
		}
		$out[] = $item;
	}
	return (string) ( function_exists( 'wp_json_encode' )
		? wp_json_encode( $out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES )
		: json_encode( $out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
}

/**
 * The download's file name for JSON exports: insightweb-<table>-<date>.json.
 *
 * @param string $table Table slug, such as sourcing-keywords.
 * @param string $date  Y-m-d.
 */
function insightweb_table_json_name( string $table, string $date ): string {
	return 'insightweb-' . $table . '-' . $date . '.json';
}

/**
 * The table state in an address (page, sort, search, view, window), for an export that is read back from the address its form was
 * on: only the keys a list table reads, each value plain text. Never an action, a nonce, the screen or the box.
 *
 * @param array $args Query args parsed from the referer.
 * @return array<string,string>
 */
function insightweb_table_export_state_args( array $args ): array {
	$keep = array( 'orderby', 'order', 'paged', 's', 'view', 'group', 'period', 'sub', 'range' );
	$out  = array();
	foreach ( $args as $key => $value ) {
		$key = (string) $key;
		if ( is_scalar( $value ) && ( in_array( $key, $keep, true ) || 1 === preg_match( '/^[a-z0-9_-]+_s$/', $key ) ) ) {
			$out[ $key ] = sanitize_text_field( (string) $value );
		}
	}
	return $out;
}
