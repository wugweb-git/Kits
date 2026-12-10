<?php
/**
 * Organisation details: the theme's block; its output comes from the Animal Writes site layer (animal-writes/org-details).
 * @package kits-by-wugweb
 * @var array    $attributes
 * @var WP_Block $block
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
echo kits_render_plugin_block( 'animal-writes/org-details', $attributes, 'kits-site-org-details', $block->context ); // phpcs:ignore WordPress.Security.EscapeOutput
