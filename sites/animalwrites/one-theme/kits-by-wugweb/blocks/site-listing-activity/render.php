<?php
/**
 * Listing: activity: the theme's block; its output comes from the Animal Writes site layer (animal-writes/listing-activity).
 * @package kits-by-wugweb
 * @var array    $attributes
 * @var WP_Block $block
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
echo kits_render_plugin_block( 'animal-writes/listing-activity', $attributes, 'kits-site-listing-activity', $block->context ); // phpcs:ignore WordPress.Security.EscapeOutput
