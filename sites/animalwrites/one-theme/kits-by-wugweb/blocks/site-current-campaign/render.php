<?php
/**
 * Current campaign: the theme's block; its output comes from the Animal Writes site layer (animal-writes/current-campaign).
 * @package kits-by-wugweb
 * @var array    $attributes
 * @var WP_Block $block
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
echo kits_render_plugin_block( 'animal-writes/current-campaign', $attributes, 'kits-site-current-campaign', $block->context ); // phpcs:ignore WordPress.Security.EscapeOutput
