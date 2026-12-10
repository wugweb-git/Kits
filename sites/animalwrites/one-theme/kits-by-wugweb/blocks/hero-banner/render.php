<?php
/**
 * Hero banner: label, heading, one line, one button, background picture.
 * @package kits-by-wugweb
 * @var array    $attributes Block attributes.
 * @var string   $content    Inner content.
 * @var WP_Block $block      Block.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$a   = wp_parse_args( $attributes, array( 'eyebrow' => '', 'heading' => '', 'text' => '', 'buttonLabel' => '', 'buttonUrl' => '', 'imageUrl' => '', 'headingLevel' => 'h1' ) );
$tag = in_array( $a['headingLevel'], array( 'h1', 'h2' ), true ) ? $a['headingLevel'] : 'h1';
$st  = '' !== $a['imageUrl'] ? ' style="background-image:url(' . esc_url( $a['imageUrl'] ) . ')"' : '';
?>
<section <?php echo get_block_wrapper_attributes( array( 'class' => 'kits-hero-banner' . ( '' !== $a['imageUrl'] ? ' has-image' : '' ) ) ) . $st; // phpcs:ignore WordPress.Security.EscapeOutput ?>>
	<div class="kits-hero-banner-inner">
		<?php if ( '' !== $a['eyebrow'] ) : ?><p class="kits-hero-banner-eyebrow"><?php echo esc_html( $a['eyebrow'] ); ?></p><?php endif; ?>
		<<?php echo esc_html( $tag ); ?> class="kits-hero-banner-title"><?php echo esc_html( $a['heading'] ); ?></<?php echo esc_html( $tag ); ?>>
		<?php if ( '' !== $a['text'] ) : ?><p class="kits-hero-banner-text"><?php echo esc_html( $a['text'] ); ?></p><?php endif; ?>
		<?php if ( '' !== $a['buttonLabel'] && '' !== $a['buttonUrl'] ) : ?><p><a class="wp-element-button kits-hero-banner-btn" href="<?php echo esc_url( $a['buttonUrl'] ); ?>"><?php echo esc_html( $a['buttonLabel'] ); ?></a></p><?php endif; ?>
	</div>
</section>
