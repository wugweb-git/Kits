<?php
/**
 * Item: more: the theme's block; its output comes from the Animal Writes site layer (animal-writes/item-more).
 * @package kits-by-wugweb
 * @var array    $attributes
 * @var WP_Block $block
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
echo kits_render_plugin_block( 'animal-writes/item-more', $attributes, 'kits-site-item-more', $block->context ); // phpcs:ignore WordPress.Security.EscapeOutput
