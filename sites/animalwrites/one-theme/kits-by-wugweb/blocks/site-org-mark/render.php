<?php
/**
 * Organisation logo: the theme's block; its output comes from the Animal Writes site layer (animal-writes/org-mark).
 * @package kits-by-wugweb
 * @var array    $attributes
 * @var WP_Block $block
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
echo kits_render_plugin_block( 'animal-writes/org-mark', $attributes, 'kits-site-org-mark', $block->context ); // phpcs:ignore WordPress.Security.EscapeOutput
