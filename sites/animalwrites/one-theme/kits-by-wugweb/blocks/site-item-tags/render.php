<?php
/**
 * Item: tags: the theme's block; its output comes from the Animal Writes site layer (animal-writes/item-tags).
 * @package kits-by-wugweb
 * @var array    $attributes
 * @var WP_Block $block
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
echo kits_render_plugin_block( 'animal-writes/item-tags', $attributes, 'kits-site-item-tags', $block->context ); // phpcs:ignore WordPress.Security.EscapeOutput
