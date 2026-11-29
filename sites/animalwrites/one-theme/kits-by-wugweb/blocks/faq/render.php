<?php
/**
 * FAQ: the accordion plus FAQPage structured data. @package kits-by-wugweb
 * @var array $attributes
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$items = (string) ( $attributes['items'] ?? '' );
$html  = do_blocks( '<!-- wp:kits/accordion ' . wp_json_encode( array( 'items' => $items, 'openFirst' => ! empty( $attributes['openFirst'] ), 'singleOpen' => ! empty( $attributes['singleOpen'] ) ) ) . ' /-->' );
$ld    = '';
if ( ! empty( $attributes['schema'] ) ) {
	$q = array();
	foreach ( array_filter( array_map( 'trim', explode( "\n", $items ) ) ) as $l ) {
		$p = array_map( 'trim', explode( '|', $l, 2 ) );
		if ( ! empty( $p[1] ) ) {
			$q[] = array( '@type' => 'Question', 'name' => $p[0], 'acceptedAnswer' => array( '@type' => 'Answer', 'text' => wp_strip_all_tags( $p[1] ) ) );
		}
	}
	if ( $q ) {
		$ld = '<script type="application/ld+json">' . wp_json_encode( array( '@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => $q ), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG ) . '</script>';
	}
}
printf( '<div %s>%s%s</div>', get_block_wrapper_attributes( array( 'class' => 'kits-faq-block' ) ), $html, $ld ); // phpcs:ignore WordPress.Security.EscapeOutput
