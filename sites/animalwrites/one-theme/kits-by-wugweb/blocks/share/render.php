<?php
/**
 * Share links. @package kits-by-wugweb
 * @var array $attributes
 * @var WP_Block $block
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$a  = wp_parse_args( $attributes, array( 'label' => 'Share', 'showWhatsapp' => true, 'showX' => true, 'showFacebook' => true, 'showEmail' => true ) );
$id = (int) ( $block->context['postId'] ?? get_the_ID() );
$u  = $id ? get_permalink( $id ) : home_url( '/' );
$t  = $id ? get_the_title( $id ) : get_bloginfo( 'name' );
$eu = rawurlencode( $u );
$et = rawurlencode( $t );
$links = array();
if ( $a['showWhatsapp'] ) { $links['WhatsApp'] = 'https://wa.me/?text=' . $et . '%20' . $eu; }
if ( $a['showX'] ) { $links['X'] = 'https://twitter.com/intent/tweet?text=' . $et . '&url=' . $eu; }
if ( $a['showFacebook'] ) { $links['Facebook'] = 'https://www.facebook.com/sharer/sharer.php?u=' . $eu; }
if ( $a['showEmail'] ) { $links['Email'] = 'mailto:?subject=' . $et . '&body=' . $eu; }
$out = '';
foreach ( $links as $n => $href ) {
	$out .= '<li><a class="kit-btn kit-btn--secondary kit-btn--sm" href="' . esc_url( $href ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $n ) . '</a></li>';
}
printf( '<div %s><span class="kits-share__label">%s</span><ul class="kits-share__list">%s</ul></div>', get_block_wrapper_attributes( array( 'class' => 'kits-share' ) ), esc_html( $a['label'] ), $out ); // phpcs:ignore WordPress.Security.EscapeOutput
