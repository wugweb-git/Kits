<?php
/**
 * Title block: breadcrumbs, title and meta row in one block.
 * @package kits-by-wugweb
 * @var array    $attributes Block attributes.
 * @var string   $content    Inner content.
 * @var WP_Block $block      Block.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$a  = wp_parse_args( $attributes, array( 'showBreadcrumbs' => true, 'showMeta' => true, 'level' => 1 ) );
$lv = max( 1, min( 6, (int) $a['level'] ) );
$crumbs = WP_Block_Type_Registry::get_instance()->is_registered( 'rankweb/breadcrumbs' ) ? 'rankweb/breadcrumbs' : 'kits/breadcrumbs'; // the plugin's breadcrumbs when active
$markup = ( $a['showBreadcrumbs'] ? '<!-- wp:' . $crumbs . ' /-->' : '' )
	. '<!-- wp:post-title {"level":' . $lv . ',"className":"kits-title-block-title"} /-->'
	. ( $a['showMeta'] ? '<!-- wp:kits/meta-row /-->' : '' );
echo '<header ' . get_block_wrapper_attributes( array( 'class' => 'kits-title-block' ) ) . '>' . do_blocks( $markup ) . '</header>'; // phpcs:ignore WordPress.Security.EscapeOutput
