<?php
/**
 * Library card: one Library item as a card (picture, date, type, title, summary); core blocks only.
 * @package kits-by-wugweb
 * @var array    $attributes Block attributes.
 * @var string   $content    Inner content.
 * @var WP_Block $block      Block.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$layout = ( isset( $attributes['layout'] ) && 'stacked' === $attributes['layout'] ) ? 'stacked' : 'normal';
$post_id = (int) ( $block->context['postId'] ?? get_the_ID() );
if ( ! $post_id ) {
	return '';
}
$markup = '<!-- wp:group {"tagName":"article","className":"kit-card kit-card--stacked-lg","layout":{"type":"default"}} --><article class="wp-block-group kit-card kit-card--stacked-lg"><!-- wp:post-featured-image {"isLink":true,"className":"kit-card-media"} /--><!-- wp:group {"className":"kit-card-body","layout":{"type":"default"}} --><div class="wp-block-group kit-card-body"><!-- wp:post-date {"className":"kit-card-meta kit-meta-row"} /--><!-- wp:post-terms {"term":"kits_content_type","className":"kit-card-chips kit-tags"} /--><!-- wp:post-title {"level":3,"isLink":true,"className":"kit-card-title"} /--><!-- wp:post-excerpt {"excerptLength":40,"className":"kit-card-sum"} /--></div><!-- /wp:group --></article><!-- /wp:group -->';
echo '<div ' . get_block_wrapper_attributes( array( 'class' => 'kits-library-card kits-card--' . $layout ) ) . '>' . do_blocks( $markup ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput
