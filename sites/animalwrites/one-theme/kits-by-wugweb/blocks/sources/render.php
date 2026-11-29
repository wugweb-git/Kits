<?php
/**
 * Sources list. @package kits-by-wugweb
 * @var array $attributes
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$lines = array_filter( array_map( 'trim', explode( "\n", (string) ( $attributes['items'] ?? '' ) ) ) );
if ( ! $lines ) {
	return ( is_admin() || defined( 'REST_REQUEST' ) ) ? '<p style="opacity:.6">Sources: add one per line as Name | URL in the block settings.</p>' : '';
}
$li = '';
foreach ( $lines as $l ) {
	$p    = array_map( 'trim', explode( '|', $l, 2 ) );
	$li  .= '<li>' . ( ! empty( $p[1] ) ? '<a href="' . esc_url( $p[1] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $p[0] ) . '</a>' : esc_html( $p[0] ) ) . '</li>';
}
$h = (string) ( $attributes['heading'] ?? 'Sources' );
printf( '<aside %s>%s<ol class="kits-sources__list">%s</ol></aside>', get_block_wrapper_attributes( array( 'class' => 'kits-sources' ) ), $h ? '<h2 class="kits-sources__title">' . esc_html( $h ) . '</h2>' : '', $li ); // phpcs:ignore WordPress.Security.EscapeOutput
