<?php
/**
 * Result count and sort: the theme's block; its output comes from the Animal Writes site layer (animal-writes/result-head).
 * @package kits-by-wugweb
 * @var array    $attributes
 * @var WP_Block $block
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
echo kits_render_plugin_block( 'animal-writes/result-head', $attributes, 'kits-site-result-head', $block->context ); // phpcs:ignore WordPress.Security.EscapeOutput
