<?php
/**
 * law-date: a self-contained theme block (no site-layer functions).
 * @package kits-by-wugweb
 * @var array    $attributes
 * @var WP_Block $block
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$id = (int) ( $block->context['postId'] ?? get_the_ID() );
if ( ! $id || has_term( 'template', 'post_tag', $id ) ) {
	return;
}
$d = (string) get_post_meta( $id, 'aw_source_date', true );
if ( $d ) {
	$t = strtotime( $d . ' 12:00:00' );
	$out = $t ? wp_date( 'jS F, Y', $t ) : '';
} elseif ( preg_match( '/\b(1[89]|20)\d{2}\b/', get_the_title( $id ), $m ) ) {
	$out = $m[0];
} else {
	$out = '';
}
if ( '' !== $out ) {
	printf( '<span %s>%s</span>', get_block_wrapper_attributes( array( 'class' => 'kits-law-date' ) ), esc_html( $out ) ); // phpcs:ignore WordPress.Security.EscapeOutput
}
