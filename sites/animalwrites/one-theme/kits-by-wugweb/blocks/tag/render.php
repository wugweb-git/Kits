<?php
/**
 * Tag chips. @package kits-by-wugweb
 * @var array $attributes
 * @var WP_Block $block
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$slug  = sanitize_title( (string) ( $attributes['slug'] ?? '' ) );
$limit = max( 1, (int) ( $attributes['limit'] ?? 3 ) );
if ( $slug ) {
	$t     = get_term_by( 'slug', $slug, 'post_tag' );
	$terms = $t ? array( $t ) : array();
} else {
	$id    = (int) ( $block->context['postId'] ?? get_the_ID() );
	$terms = $id ? get_the_terms( $id, 'post_tag' ) : array();
	$terms = is_array( $terms ) ? array_slice( $terms, 0, $limit ) : array();
}
if ( ! $terms ) {
	return ( is_admin() || defined( 'REST_REQUEST' ) ) ? '<p style="opacity:.6">Tag</p>' : '';
}
$li = '';
foreach ( $terms as $t ) {
	$l = get_term_link( $t );
	$li .= '<li><a class="kit-tag" href="' . esc_url( is_wp_error( $l ) ? '#' : $l ) . '" rel="tag">' . esc_html( $t->name ) . '</a></li>';
}
printf( '<ul %s>%s</ul>', get_block_wrapper_attributes( array( 'class' => 'kits-tag kit-tags' ) ), $li ); // phpcs:ignore WordPress.Security.EscapeOutput
