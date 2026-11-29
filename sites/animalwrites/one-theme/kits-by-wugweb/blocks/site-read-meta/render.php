<?php
/**
 * Card meta row (date, read time, place): the theme's block; its output comes from the Animal Writes site layer (animal-writes/read-meta).
 * @package kits-by-wugweb
 * @var array    $attributes
 * @var WP_Block $block
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
echo kits_render_plugin_block( 'animal-writes/read-meta', $attributes, 'kits-site-read-meta', $block->context ); // phpcs:ignore WordPress.Security.EscapeOutput
