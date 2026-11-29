<?php
/**
 * Profile banner: the profile's hero (photo, role, city, figures, links), from the profile's fields.
 * @package kits-by-wugweb
 * @var array    $attributes
 * @var WP_Block $block
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$id = (int) ( $block->context['postId'] ?? get_the_ID() );
if ( ! $id || ! function_exists( 'kits_profile_hero_html' ) ) {
	return;
}
$html = kits_profile_hero_html( $id, kits_profile_fields( $id ) );
if ( '' === $html ) {
	if ( is_admin() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		printf( '<div %s><p>%s</p></div>', get_block_wrapper_attributes( array( 'class' => 'kits-profile-banner' ) ), esc_html__( 'Profile banner: fill in the profile fields (role, city, evidence) to show it.', 'kits-by-wugweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
	}
	return;
}
printf( '<div %s>%s</div>', get_block_wrapper_attributes( array( 'class' => 'kits-profile-banner' ) ), $html ); // phpcs:ignore WordPress.Security.EscapeOutput
