<?php
/**
 * claim-cta: a self-contained theme block (no site-layer functions).
 * @package kits-by-wugweb
 * @var array    $attributes
 * @var WP_Block $block
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$id = (int) ( $block->context['postId'] ?? get_the_ID() );
printf( '<section %s><h2 class="kits-claim__title">%s</h2><p>%s</p><a class="wp-element-button" href="%s">%s</a></section>', get_block_wrapper_attributes( array( 'class' => 'kits-claim' ) ), esc_html__( 'Claim your listing', 'kits-by-wugweb' ), esc_html__( 'Run an organisation listed in our Directory? Claim it to correct its details and add your logo and photos.', 'kits-by-wugweb' ), esc_url( home_url( '/claim/' ) ), esc_html__( 'Claim your listing', 'kits-by-wugweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
