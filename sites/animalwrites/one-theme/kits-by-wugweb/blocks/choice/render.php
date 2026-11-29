<?php
/**
 * Radio buttons or checkboxes with labels. @package kits-by-wugweb
 * @var array $attributes
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$a    = wp_parse_args( $attributes, array( 'legend' => '', 'name' => 'choice', 'type' => 'radio', 'options' => '', 'required' => false, 'inline' => false ) );
$opts = array_filter( array_map( 'trim', explode( "\n", (string) $a['options'] ) ) );
if ( ! $opts ) {
	return '';
}
$type = 'checkbox' === $a['type'] ? 'checkbox' : 'radio';
$n    = sanitize_key( $a['name'] ) . ( 'checkbox' === $type ? '[]' : '' );
$g    = 'kits-c-' . wp_unique_id();
$out  = '';
foreach ( $opts as $k => $o ) {
	$id   = $g . '-' . $k;
	$out .= '<div class="kits-choice__opt"><input id="' . esc_attr( $id ) . '" type="' . $type . '" name="' . esc_attr( $n ) . '" value="' . esc_attr( $o ) . '"' . ( ( $a['required'] && 'radio' === $type ) ? ' required' : '' ) . '><label for="' . esc_attr( $id ) . '">' . esc_html( $o ) . '</label></div>';
}
printf(
	'<fieldset %s><legend>%s%s</legend>%s</fieldset>',
	get_block_wrapper_attributes( array( 'class' => 'kits-choice kit-form' . ( $a['inline'] ? ' kits-choice--inline' : '' ) ) ),
	esc_html( $a['legend'] ),
	$a['required'] ? ' <span aria-hidden="true">*</span>' : '',
	$out // phpcs:ignore WordPress.Security.EscapeOutput
);
