<?php
/**
 * Sidebar card: heading, short text and one button.
 * @package kits-by-wugweb
 * @var array    $attributes Block attributes.
 * @var string   $content    Inner content.
 * @var WP_Block $block      Block.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$a = wp_parse_args( $attributes, array( 'heading' => '', 'text' => '', 'buttonLabel' => '', 'buttonUrl' => '' ) );
?>
<aside <?php echo get_block_wrapper_attributes( array( 'class' => 'kit-card kits-sidebar-card' ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>>
	<h3 class="kit-card-title"><?php echo esc_html( $a['heading'] ); ?></h3>
	<?php if ( '' !== $a['text'] ) : ?><p class="kit-card-sum"><?php echo esc_html( $a['text'] ); ?></p><?php endif; ?>
	<?php if ( '' !== $a['buttonLabel'] && '' !== $a['buttonUrl'] ) : ?><p><a class="wp-element-button" href="<?php echo esc_url( $a['buttonUrl'] ); ?>"><?php echo esc_html( $a['buttonLabel'] ); ?></a></p><?php endif; ?>
</aside>
