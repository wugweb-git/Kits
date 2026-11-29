<?php
/**
 * Search box. @package kits-by-wugweb
 * @var array $attributes
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$a  = wp_parse_args( $attributes, array( 'label' => 'Search', 'placeholder' => '', 'button' => 'Search', 'postType' => '' ) );
$id = 'kits-s-' . wp_unique_id();
$pt = sanitize_key( $a['postType'] );
printf(
	'<form %s role="search" method="get" action="%s"><label for="%s">%s</label><div class="kits-search__row"><input id="%s" type="search" name="s" value="%s" placeholder="%s">%s<button type="submit" class="kit-btn kit-btn--brand">%s</button></div></form>',
	get_block_wrapper_attributes( array( 'class' => 'kits-search kit-form' ) ),
	esc_url( home_url( '/' ) ),
	esc_attr( $id ),
	esc_html( $a['label'] ),
	esc_attr( $id ),
	esc_attr( get_search_query() ),
	esc_attr( $a['placeholder'] ),
	$pt ? '<input type="hidden" name="post_type" value="' . esc_attr( $pt ) . '">' : '', // phpcs:ignore WordPress.Security.EscapeOutput
	esc_html( $a['button'] )
); // phpcs:ignore WordPress.Security.EscapeOutput
