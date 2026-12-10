<?php
/**
 * Listing status: the theme's block, rendered by the directoryweb plugin when it is active.
 * @package kits-by-wugweb
 * @var array $attributes
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
echo kits_render_plugin_block( 'directoryweb/status', $attributes, 'kits-status' ); // phpcs:ignore WordPress.Security.EscapeOutput
