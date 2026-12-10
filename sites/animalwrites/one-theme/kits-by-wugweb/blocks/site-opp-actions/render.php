<?php
/**
 * opp-actions: a self-contained theme block (no site-layer functions).
 * @package kits-by-wugweb
 * @var array    $attributes
 * @var WP_Block $block
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$id = (int) ( $block->context['postId'] ?? get_the_ID() );
$apply = (string) get_post_meta( $id, 'aw_apply_url', true );
if ( ! $apply ) {
	return;
}
printf( '<div %s><a class="wp-element-button" href="%s" rel="noopener" aria-label="%s">%s</a></div>', get_block_wrapper_attributes( array( 'class' => 'kits-opp-actions' ) ), esc_url( $apply ), esc_attr( 'Apply or sign up: ' . get_the_title( $id ) ), esc_html__( 'Apply', 'kits-by-wugweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
