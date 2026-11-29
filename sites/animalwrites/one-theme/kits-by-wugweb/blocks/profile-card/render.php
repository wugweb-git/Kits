<?php
/**
 * Profile card: picture, name, role, text and one link.
 * @package kits-by-wugweb
 * @var array    $attributes Block attributes.
 * @var string   $content    Inner content.
 * @var WP_Block $block      Block.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$layout = ( isset( $attributes['layout'] ) && 'stacked' === $attributes['layout'] ) ? 'stacked' : 'normal';
$a    = wp_parse_args( $attributes, array( 'name' => '', 'role' => '', 'text' => '', 'imageUrl' => '', 'linkUrl' => '', 'linkLabel' => '' ) );
$link = '' !== $a['linkUrl'] ? '<a class="kit-card-link" href="' . esc_url( $a['linkUrl'] ) . '">' . esc_html( $a['linkLabel'] ) . '</a>' : '';
$img  = '' !== $a['imageUrl'] ? '<div class="kit-card-media kits-profile-photo"><img src="' . esc_url( $a['imageUrl'] ) . '" alt="" loading="lazy" /></div>' : '';
?>
<article <?php echo get_block_wrapper_attributes( array( 'class' => 'kit-card kits-profile-card kits-card--' . $layout ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>>
	<?php echo $img; // phpcs:ignore WordPress.Security.EscapeOutput ?>
	<div class="kit-card-body">
		<h3 class="kit-card-title"><?php echo esc_html( $a['name'] ); ?></h3>
		<?php if ( '' !== $a['role'] ) : ?><p class="kit-card-meta"><?php echo esc_html( $a['role'] ); ?></p><?php endif; ?>
		<?php if ( '' !== $a['text'] ) : ?><p class="kit-card-sum"><?php echo esc_html( $a['text'] ); ?></p><?php endif; ?>
		<?php echo $link; // phpcs:ignore WordPress.Security.EscapeOutput ?>
	</div>
</article>
