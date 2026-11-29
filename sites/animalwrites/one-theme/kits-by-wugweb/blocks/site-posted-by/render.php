<?php
/**
 * Posted by: the theme's block; its output comes from the Animal Writes site layer (animal-writes/posted-by).
 * @package kits-by-wugweb
 * @var array    $attributes
 * @var WP_Block $block
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
echo kits_render_plugin_block( 'animal-writes/posted-by', $attributes, 'kits-site-posted-by', $block->context ); // phpcs:ignore WordPress.Security.EscapeOutput
