<?php
/**
 * Social media follow links. @package kits-by-wugweb
 * @var array $attributes
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$names = array( 'instagram' => 'Instagram', 'facebook' => 'Facebook', 'x' => 'X', 'youtube' => 'YouTube', 'whatsapp' => 'WhatsApp', 'linkedin' => 'LinkedIn' );
$out   = '';
foreach ( $names as $k => $n ) {
	$u = isset( $attributes[ $k ] ) ? trim( (string) $attributes[ $k ] ) : '';
	if ( '' !== $u ) {
		$out .= '<li><a class="kit-btn kit-btn--secondary kit-btn--sm kits-social__' . esc_attr( $k ) . '" href="' . esc_url( $u ) . '" target="_blank" rel="noopener noreferrer me">' . esc_html( $n ) . '</a></li>';
	}
}
if ( '' === $out ) {
	return ( is_admin() || defined( 'REST_REQUEST' ) ) ? '<p style="opacity:.6">Social media: add profile URLs in the block settings.</p>' : '';
}
$label = isset( $attributes['label'] ) ? (string) $attributes['label'] : 'Follow us';
printf( '<div %s><span class="kits-social__label">%s</span><ul class="kits-social__list">%s</ul></div>', get_block_wrapper_attributes( array( 'class' => 'kits-social' ) ), esc_html( $label ), $out ); // phpcs:ignore WordPress.Security.EscapeOutput
