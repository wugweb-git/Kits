<?php
/**
 * Campaign timeline. @package kits-by-wugweb
 * @var array $attributes
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$lines = array_filter( array_map( 'trim', explode( "\n", (string) ( $attributes['items'] ?? '' ) ) ) );
if ( ! $lines ) {
	return '';
}
$li = '';
foreach ( $lines as $l ) {
	$p   = array_map( 'trim', explode( '|', $l, 2 ) );
	$li .= '<li><span class="kits-timeline__date">' . esc_html( $p[0] ) . '</span><span class="kits-timeline__text">' . esc_html( $p[1] ?? '' ) . '</span></li>';
}
printf( '<ol %s>%s</ol>', get_block_wrapper_attributes( array( 'class' => 'kits-timeline' ) ), $li ); // phpcs:ignore WordPress.Security.EscapeOutput
