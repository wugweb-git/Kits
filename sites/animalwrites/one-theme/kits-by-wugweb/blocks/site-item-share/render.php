<?php
/**
 * item-share: the theme's own block (kits/share) with the item's context.
 * @package kits-by-wugweb
 * @var array    $attributes
 * @var WP_Block $block
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
echo kits_render_plugin_block( 'kits/share', array(), 'kits-site-item-share', $block->context ); // phpcs:ignore WordPress.Security.EscapeOutput
