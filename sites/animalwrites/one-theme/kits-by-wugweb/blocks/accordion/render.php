<?php
/**
 * Accordion (FAQ). @package kits-by-wugweb
 * @var array $attributes
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$lines = array_filter( array_map( 'trim', explode( "\n", (string) ( $attributes['items'] ?? '' ) ) ) );
if ( ! $lines ) {
	return '';
}
$group = 'kits-acc-' . wp_unique_id();
$out   = '';
$i     = 0;
foreach ( $lines as $l ) {
	$p    = array_map( 'trim', explode( '|', $l, 2 ) );
	$open = ( 0 === $i && ! empty( $attributes['openFirst'] ) ) ? ' open' : '';
	$name = ! empty( $attributes['singleOpen'] ) ? ' name="' . esc_attr( $group ) . '"' : '';
	$out .= '<details class="kits-accordion__item"' . $name . $open . '><summary>' . esc_html( $p[0] ) . '</summary><div class="kits-accordion__body">' . wp_kses_post( $p[1] ?? '' ) . '</div></details>';
	++$i;
}
printf( '<div %s>%s</div>', get_block_wrapper_attributes( array( 'class' => 'kits-accordion' ) ), $out ); // phpcs:ignore WordPress.Security.EscapeOutput
