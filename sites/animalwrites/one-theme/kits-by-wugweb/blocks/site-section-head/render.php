<?php
/**
 * Head band: the theme's block; its output comes from the Animal Writes site layer (animal-writes/section-head).
 * @package kits-by-wugweb
 * @var array    $attributes
 * @var WP_Block $block
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
echo kits_render_plugin_block( 'animal-writes/section-head', $attributes, 'kits-site-section-head', $block->context ); // phpcs:ignore WordPress.Security.EscapeOutput
