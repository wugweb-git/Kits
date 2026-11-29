<?php
/**
 * item-meta: the theme's own block (kits/meta-row) with the item's context.
 * @package kits-by-wugweb
 * @var array    $attributes
 * @var WP_Block $block
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
echo kits_render_plugin_block( 'kits/meta-row', array(), 'kits-site-item-meta', $block->context ); // phpcs:ignore WordPress.Security.EscapeOutput
