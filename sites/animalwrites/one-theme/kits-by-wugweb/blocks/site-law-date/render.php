<?php
/**
 * Law date (one line): the theme's block; its output comes from the Animal Writes site layer (animal-writes/law-date).
 * @package kits-by-wugweb
 * @var array    $attributes
 * @var WP_Block $block
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
echo kits_render_plugin_block( 'animal-writes/law-date', $attributes, 'kits-site-law-date', $block->context ); // phpcs:ignore WordPress.Security.EscapeOutput
