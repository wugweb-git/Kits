<?php
/**
 * Listing: in the press: the theme's block; its output comes from the Animal Writes site layer (animal-writes/listing-press).
 * @package kits-by-wugweb
 * @var array    $attributes
 * @var WP_Block $block
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
echo kits_render_plugin_block( 'animal-writes/listing-press', $attributes, 'kits-site-listing-press', $block->context ); // phpcs:ignore WordPress.Security.EscapeOutput
