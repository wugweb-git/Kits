<?php
/**
 * People: the theme's block, rendered by the directoryweb plugin when it is active.
 * @package kits-by-wugweb
 * @var array $attributes
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
echo kits_render_plugin_block( 'directoryweb/people', $attributes, 'kits-people' ); // phpcs:ignore WordPress.Security.EscapeOutput
