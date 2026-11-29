<?php
/**
 * Listing: contact: the theme's block; its output comes from the Animal Writes site layer (animal-writes/listing-contact).
 * @package kits-by-wugweb
 * @var array    $attributes
 * @var WP_Block $block
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
echo kits_render_plugin_block( 'animal-writes/listing-contact', $attributes, 'kits-site-listing-contact', $block->context ); // phpcs:ignore WordPress.Security.EscapeOutput
