<?php
/**
 * Claim your listing: the theme's block; its output comes from the Animal Writes site layer (animal-writes/claim-cta).
 * @package kits-by-wugweb
 * @var array    $attributes
 * @var WP_Block $block
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
echo kits_render_plugin_block( 'animal-writes/claim-cta', $attributes, 'kits-site-claim-cta', $block->context ); // phpcs:ignore WordPress.Security.EscapeOutput
