<?php
/**
 * Form: the theme's block, rendered by the fluentfom plugin when it is active.
 * @package kits-by-wugweb
 * @var array $attributes
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
echo kits_render_plugin_block( 'fluentfom/guten-block', $attributes, 'kits-form' ); // phpcs:ignore WordPress.Security.EscapeOutput
