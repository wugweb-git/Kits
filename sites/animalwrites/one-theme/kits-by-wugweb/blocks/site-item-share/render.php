<?php
/**
 * Item: share: the theme's block; its output comes from the Animal Writes site layer (animal-writes/item-share).
 * @package kits-by-wugweb
 * @var array    $attributes
 * @var WP_Block $block
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
echo kits_render_plugin_block( 'animal-writes/item-share', $attributes, 'kits-site-item-share', $block->context ); // phpcs:ignore WordPress.Security.EscapeOutput
