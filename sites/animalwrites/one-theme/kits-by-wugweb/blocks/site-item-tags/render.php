<?php
/**
 * item-tags: the theme's own block (kits/tag) with the item's context.
 * @package kits-by-wugweb
 * @var array    $attributes
 * @var WP_Block $block
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
echo kits_render_plugin_block( 'kits/tag', array(), 'kits-site-item-tags', $block->context ); // phpcs:ignore WordPress.Security.EscapeOutput
