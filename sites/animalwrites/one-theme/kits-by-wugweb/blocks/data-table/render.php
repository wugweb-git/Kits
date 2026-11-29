<?php
/**
 * Data table from text. @package kits-by-wugweb
 * @var array $attributes
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$lines = array_values( array_filter( array_map( 'trim', explode( "\n", (string) ( $attributes['rows'] ?? '' ) ) ) ) );
if ( ! $lines ) {
	return '';
}
$cells = static function ( $l ) {
	return array_map( 'trim', explode( '|', $l ) );
};
$head = '<tr>';
foreach ( $cells( array_shift( $lines ) ) as $c ) {
	$head .= '<th scope="col">' . esc_html( $c ) . '</th>';
}
$head .= '</tr>';
$body  = '';
foreach ( $lines as $l ) {
	$body .= '<tr>';
	foreach ( $cells( $l ) as $c ) {
		$body .= '<td>' . esc_html( $c ) . '</td>';
	}
	$body .= '</tr>';
}
$cap = ! empty( $attributes['caption'] ) ? '<caption>' . esc_html( $attributes['caption'] ) . '</caption>' : '';
printf( '<div %s><table>%s<thead>%s</thead><tbody>%s</tbody></table></div>', get_block_wrapper_attributes( array( 'class' => 'kits-data-table' ) ), $cap, $head, $body ); // phpcs:ignore WordPress.Security.EscapeOutput
