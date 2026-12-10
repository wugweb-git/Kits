<?php
/**
 * org-actions: a self-contained theme block (no site-layer functions).
 * @package kits-by-wugweb
 * @var array    $attributes
 * @var WP_Block $block
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$id = (int) ( $block->context['postId'] ?? get_the_ID() );
if ( ! $id ) {
	return;
}
printf( '<div %s><a href="%s" aria-label="%s">&rarr;</a></div>', get_block_wrapper_attributes( array( 'class' => 'kits-org-actions' ) ), esc_url( get_permalink( $id ) ), esc_attr( 'View ' . get_the_title( $id ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput
