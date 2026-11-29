<?php
/**
 * Place of the item (DirectoryWeb places). @package kits-by-wugweb
 * @var array    $attributes
 * @var WP_Block $block
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$id = (int) ( $block->context['postId'] ?? get_the_ID() );
$p  = ( $id && function_exists( 'directoryweb_item_place' ) ) ? directoryweb_item_place( $id ) : null;
if ( ! $p || empty( $p->name ) ) {
	return;
}
printf( '<span %s><span class="kit-ico kit-ico--directory" aria-hidden="true"></span>%s</span>', get_block_wrapper_attributes( array( 'class' => 'kits-place kit-meta-item' ) ), esc_html( $p->name ) ); // phpcs:ignore WordPress.Security.EscapeOutput
