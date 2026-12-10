<?php
/**
 * posted-by: a self-contained theme block (no site-layer functions).
 * @package kits-by-wugweb
 * @var array    $attributes
 * @var WP_Block $block
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$id = (int) ( $block->context['postId'] ?? get_the_ID() );
$name = (string) get_post_meta( $id, 'aw_org_name', true );
$org  = (int) get_post_meta( $id, 'aw_organisation', true );
$link = ( $org && 'publish' === get_post_status( $org ) ) ? get_permalink( $org ) : '';
if ( $link && ! $name ) {
	$name = get_the_title( $org );
}
if ( ! $name ) {
	return;
}
printf( '<p %s>%s %s</p>', get_block_wrapper_attributes( array( 'class' => 'kits-posted-by' ) ), esc_html__( 'Posted by', 'kits-by-wugweb' ), $link ? '<a href="' . esc_url( $link ) . '">' . esc_html( $name ) . '</a>' : esc_html( $name ) ); // phpcs:ignore WordPress.Security.EscapeOutput
