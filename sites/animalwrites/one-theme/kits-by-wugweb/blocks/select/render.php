<?php
/**
 * Label + dropdown. @package kits-by-wugweb
 * @var array $attributes
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$a    = wp_parse_args( $attributes, array( 'label' => '', 'name' => 'selection', 'placeholder' => '', 'options' => '', 'required' => false ) );
$opts = array_filter( array_map( 'trim', explode( "\n", (string) $a['options'] ) ) );
$id   = 'kits-sel-' . wp_unique_id();
$o    = $a['placeholder'] ? '<option value="">' . esc_html( $a['placeholder'] ) . '</option>' : '';
foreach ( $opts as $v ) {
	$o .= '<option value="' . esc_attr( $v ) . '">' . esc_html( $v ) . '</option>';
}
printf(
	'<div %s><label for="%s">%s%s</label><select id="%s" name="%s"%s>%s</select></div>',
	get_block_wrapper_attributes( array( 'class' => 'kits-select kit-form' ) ),
	esc_attr( $id ),
	esc_html( $a['label'] ),
	$a['required'] ? ' <span aria-hidden="true">*</span>' : '',
	esc_attr( $id ),
	esc_attr( sanitize_key( $a['name'] ) ),
	$a['required'] ? ' required' : '',
	$o // phpcs:ignore WordPress.Security.EscapeOutput
);
