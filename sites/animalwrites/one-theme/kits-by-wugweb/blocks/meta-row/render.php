<?php
/**
 * Meta row: date, type, place and category of the item.
 * @package kits-by-wugweb
 * @var array    $attributes Block attributes.
 * @var string   $content    Inner content.
 * @var WP_Block $block      Block.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$a  = wp_parse_args( $attributes, array( 'showDate' => true, 'showTags' => true, 'tagLimit' => 3 ) );
$id = (int) ( $block->context['postId'] ?? get_the_ID() );
if ( ! $id ) {
	return '';
}
$parts = array();
if ( $a['showDate'] ) {
	$parts[] = '<time class="kits-meta-date kit-meta-item" datetime="' . esc_attr( get_the_date( 'c', $id ) ) . '">' . esc_html( get_the_date( '', $id ) ) . '</time>';
}
if ( $a['showTags'] ) {
	$tags = get_the_terms( $id, 'post_tag' );
	if ( is_array( $tags ) && $tags ) {
		$out = array();
		foreach ( array_slice( $tags, 0, max( 1, (int) $a['tagLimit'] ) ) as $t ) {
			$out[] = '<a class="kits-meta-tag kit-tag" href="' . esc_url( (string) get_term_link( $t ) ) . '">' . esc_html( $t->name ) . '</a>';
		}
		$parts[] = '<span class="kits-meta-tags">' . implode( ' ', $out ) . '</span>';
	}
}
if ( ! $parts ) {
	return '';
}
?>
<p <?php echo get_block_wrapper_attributes( array( 'class' => 'kit-meta-row kits-meta-row' ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>><?php echo implode( '<span class="kits-meta-sep" aria-hidden="true"> · </span>', $parts ); // phpcs:ignore WordPress.Security.EscapeOutput ?></p>
