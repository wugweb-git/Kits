<?php
/**
 * Label + input. @package kits-by-wugweb
 * @var array $attributes
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$a = wp_parse_args( $attributes, array( 'label' => '', 'name' => 'field', 'type' => 'text', 'placeholder' => '', 'options' => '', 'required' => false, 'help' => '' ) );
$n = sanitize_key( $a['name'] );
$i = 'kits-f-' . $n . '-' . wp_unique_id();
$r = $a['required'] ? ' required' : '';
if ( 'textarea' === $a['type'] ) {
	$f = '<textarea id="' . esc_attr( $i ) . '" name="' . esc_attr( $n ) . '" rows="5" placeholder="' . esc_attr( $a['placeholder'] ) . '"' . $r . '></textarea>';
} elseif ( 'select' === $a['type'] ) {
	$f = '<select id="' . esc_attr( $i ) . '" name="' . esc_attr( $n ) . '"' . $r . '>';
	foreach ( array_filter( array_map( 'trim', explode( "\n", (string) $a['options'] ) ) ) as $o ) {
		$f .= '<option>' . esc_html( $o ) . '</option>';
	}
	$f .= '</select>';
} else {
	$ty = in_array( $a['type'], array( 'text', 'email', 'tel', 'url', 'number' ), true ) ? $a['type'] : 'text';
	$f  = '<input id="' . esc_attr( $i ) . '" type="' . esc_attr( $ty ) . '" name="' . esc_attr( $n ) . '" placeholder="' . esc_attr( $a['placeholder'] ) . '"' . $r . '>';
}
printf(
	'<div %s><label for="%s">%s%s</label>%s%s</div>',
	get_block_wrapper_attributes( array( 'class' => 'kits-field kit-form' ) ),
	esc_attr( $i ),
	esc_html( $a['label'] ),
	$a['required'] ? ' <span aria-hidden="true">*</span>' : '',
	$f, // phpcs:ignore WordPress.Security.EscapeOutput
	$a['help'] ? '<small>' . esc_html( $a['help'] ) . '</small>' : ''
);
