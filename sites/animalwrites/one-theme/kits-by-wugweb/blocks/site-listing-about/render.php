<?php
/**
 * Listing: logo and description: the theme's block; its output comes from the Animal Writes site layer (animal-writes/listing-about).
 * @package kits-by-wugweb
 * @var array    $attributes
 * @var WP_Block $block
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
echo kits_render_plugin_block( 'animal-writes/listing-about', $attributes, 'kits-site-listing-about', $block->context ); // phpcs:ignore WordPress.Security.EscapeOutput
