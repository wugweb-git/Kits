<?php
/**
 * Listing: services: the theme's block; its output comes from the Animal Writes site layer (animal-writes/listing-services).
 * @package kits-by-wugweb
 * @var array    $attributes
 * @var WP_Block $block
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
echo kits_render_plugin_block( 'animal-writes/listing-services', $attributes, 'kits-site-listing-services', $block->context ); // phpcs:ignore WordPress.Security.EscapeOutput
