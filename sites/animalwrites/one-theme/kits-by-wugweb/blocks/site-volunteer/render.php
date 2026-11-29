<?php
/**
 * Volunteer form: the theme's block; its output comes from the Animal Writes site layer (animal-writes/volunteer).
 * @package kits-by-wugweb
 * @var array    $attributes
 * @var WP_Block $block
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
echo kits_render_plugin_block( 'animal-writes/volunteer', $attributes, 'kits-site-volunteer', $block->context ); // phpcs:ignore WordPress.Security.EscapeOutput
