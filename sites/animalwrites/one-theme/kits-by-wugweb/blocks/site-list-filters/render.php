<?php
/**
 * List filters: the theme's block; its output comes from the Animal Writes site layer (animal-writes/list-filters).
 * @package kits-by-wugweb
 * @var array    $attributes
 * @var WP_Block $block
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
echo kits_render_plugin_block( 'animal-writes/list-filters', $attributes, 'kits-site-list-filters', $block->context ); // phpcs:ignore WordPress.Security.EscapeOutput
