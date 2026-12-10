<?php
/**
 * Sources: the item's sources and approval, printed by the theme (no Animal Writes site block behind it).
 * @package kits-by-wugweb
 * @var array    $attributes
 * @var WP_Block $block
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$id = (int) ( $block->context['postId'] ?? get_the_ID() );
if ( ! $id || ! function_exists( 'aw_block_item_sources' ) ) {
	return;
}
$html = aw_block_item_sources( array(), $id );
if ( '' !== (string) $html ) {
	printf( '<div %s>%s</div>', get_block_wrapper_attributes( array( 'class' => 'kits-sources' ) ), $html ); // phpcs:ignore WordPress.Security.EscapeOutput
}
