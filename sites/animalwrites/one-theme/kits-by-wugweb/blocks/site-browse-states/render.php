<?php
/**
 * Browse by state: the theme's block; its output comes from the Animal Writes site layer (animal-writes/browse-states).
 * @package kits-by-wugweb
 * @var array    $attributes
 * @var WP_Block $block
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
echo kits_render_plugin_block( 'animal-writes/browse-states', $attributes, 'kits-site-browse-states', $block->context ); // phpcs:ignore WordPress.Security.EscapeOutput
