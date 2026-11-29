<?php
/**
 * Organisation buttons: the theme's block; its output comes from the Animal Writes site layer (animal-writes/org-actions).
 * @package kits-by-wugweb
 * @var array    $attributes
 * @var WP_Block $block
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
echo kits_render_plugin_block( 'animal-writes/org-actions', $attributes, 'kits-site-org-actions', $block->context ); // phpcs:ignore WordPress.Security.EscapeOutput
