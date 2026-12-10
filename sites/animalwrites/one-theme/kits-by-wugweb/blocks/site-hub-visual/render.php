<?php
/**
 * Section page pictures: the theme's block; its output comes from the Animal Writes site layer (animal-writes/hub-visual).
 * @package kits-by-wugweb
 * @var array    $attributes
 * @var WP_Block $block
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
echo kits_render_plugin_block( 'animal-writes/hub-visual', $attributes, 'kits-site-hub-visual', $block->context ); // phpcs:ignore WordPress.Security.EscapeOutput
