<?php
/**
 * Listing: registrations: the theme's block; its output comes from the Animal Writes site layer (animal-writes/listing-registrations).
 * @package kits-by-wugweb
 * @var array    $attributes
 * @var WP_Block $block
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
echo kits_render_plugin_block( 'animal-writes/listing-registrations', $attributes, 'kits-site-listing-registrations', $block->context ); // phpcs:ignore WordPress.Security.EscapeOutput
