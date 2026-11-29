<?php
/**
 * Card chips (source, type, category): the theme's block; its output comes from the Animal Writes site layer (animal-writes/badges).
 * @package kits-by-wugweb
 * @var array    $attributes
 * @var WP_Block $block
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
echo kits_render_plugin_block( 'animal-writes/badges', $attributes, 'kits-site-badges', $block->context ); // phpcs:ignore WordPress.Security.EscapeOutput
