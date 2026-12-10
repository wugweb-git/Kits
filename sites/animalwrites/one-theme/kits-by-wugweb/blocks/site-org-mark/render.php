<?php
/**
 * org-mark: a self-contained theme block (no site-layer functions).
 * @package kits-by-wugweb
 * @var array    $attributes
 * @var WP_Block $block
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$id = (int) ( $block->context['postId'] ?? get_the_ID() );
if ( ! $id ) {
	return;
}
$logo = get_the_post_thumbnail_url( $id, 'thumbnail' );
if ( $logo ) {
	$in = '<img src="' . esc_url( $logo ) . '" alt="" loading="lazy">';
} else {
	$w  = array_values( array_filter( preg_split( '/\s+/', preg_replace( '/[^\p{L}\s]/u', '', get_the_title( $id ) ) ) ) );
	$in = '<span aria-hidden="true">' . esc_html( mb_strtoupper( mb_substr( $w[0] ?? '', 0, 1 ) . mb_substr( $w[1] ?? '', 0, 1 ) ) ) . '</span>';
}
printf( '<div %s>%s</div>', get_block_wrapper_attributes( array( 'class' => 'kits-org-mark' ) ), $in ); // phpcs:ignore WordPress.Security.EscapeOutput
