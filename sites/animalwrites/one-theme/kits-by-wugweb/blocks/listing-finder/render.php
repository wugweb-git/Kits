<?php
/**
 * Listing finder: the theme's block, rendered by the directoryweb plugin when it is active.
 * @package kits-by-wugweb
 * @var array $attributes
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
echo kits_render_plugin_block( 'directoryweb/listing-finder', $attributes, 'kits-listing-finder' ); // phpcs:ignore WordPress.Security.EscapeOutput
