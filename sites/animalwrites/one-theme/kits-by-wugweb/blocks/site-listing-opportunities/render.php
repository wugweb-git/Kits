<?php
/**
 * Listing: opportunities: the theme's block; its output comes from the Animal Writes site layer (animal-writes/listing-opportunities).
 * @package kits-by-wugweb
 * @var array    $attributes
 * @var WP_Block $block
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
echo kits_render_plugin_block( 'animal-writes/listing-opportunities', $attributes, 'kits-site-listing-opportunities', $block->context ); // phpcs:ignore WordPress.Security.EscapeOutput
