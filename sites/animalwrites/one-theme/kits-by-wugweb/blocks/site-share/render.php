<?php
/**
 * Share section: the theme's block; its output comes from the Animal Writes site layer (animal-writes/share).
 * @package kits-by-wugweb
 * @var array    $attributes
 * @var WP_Block $block
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
echo kits_render_plugin_block( 'animal-writes/share', $attributes, 'kits-site-share', $block->context ); // phpcs:ignore WordPress.Security.EscapeOutput
