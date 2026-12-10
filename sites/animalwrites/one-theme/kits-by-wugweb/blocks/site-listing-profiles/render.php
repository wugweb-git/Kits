<?php
/**
 * Listing: online profiles: the theme's block; its output comes from the Animal Writes site layer (animal-writes/listing-profiles).
 * @package kits-by-wugweb
 * @var array    $attributes
 * @var WP_Block $block
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
echo kits_render_plugin_block( 'animal-writes/listing-profiles', $attributes, 'kits-site-listing-profiles', $block->context ); // phpcs:ignore WordPress.Security.EscapeOutput
