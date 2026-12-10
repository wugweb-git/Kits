<?php
/**
 * Section page count: the theme's block; its output comes from the Animal Writes site layer (animal-writes/hub-count).
 * @package kits-by-wugweb
 * @var array    $attributes
 * @var WP_Block $block
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
echo kits_render_plugin_block( 'animal-writes/hub-count', $attributes, 'kits-site-hub-count', $block->context ); // phpcs:ignore WordPress.Security.EscapeOutput
