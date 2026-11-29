<?php
/**
 * Footer block: renders the footer pattern. @package kits-by-wugweb
 * @var array $attributes
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$slug = (string) ( $attributes['pattern'] ?? 'kits-by-wugweb/footer-blocks' );
$p    = WP_Block_Patterns_Registry::get_instance()->get_registered( $slug );
if ( ! $p ) {
	return '';
}
printf( '<div %s>%s</div>', get_block_wrapper_attributes( array( 'class' => 'kits-footer' ) ), do_blocks( $p['content'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput
