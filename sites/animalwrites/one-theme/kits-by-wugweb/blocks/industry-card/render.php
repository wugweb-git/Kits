<?php
/**
 * Industry card. @package kits-by-wugweb
 * @var array $attributes
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$a   = $attributes;
$pid = (int) ( $block->context['postId'] ?? 0 );
if ( $pid ) {
	$a['title']    = ! empty( $a['title'] ) ? $a['title'] : get_the_title( $pid );
	$a['linkUrl']  = ! empty( $a['linkUrl'] ) ? $a['linkUrl'] : get_permalink( $pid );
	$a['imageUrl'] = ! empty( $a['imageUrl'] ) ? $a['imageUrl'] : (string) get_the_post_thumbnail_url( $pid, 'large' );
	$a['text']     = ! empty( $a['text'] ) ? $a['text'] : get_the_excerpt( $pid );
}
if ( empty( $a['title'] ) ) {
	return;
}
$brand = 'image' !== ( $a['tone'] ?? 'brand' ) || empty( $a['imageUrl'] );
$tag   = ! empty( $a['linkUrl'] ) ? 'a' : 'div';
?>
<article <?php echo get_block_wrapper_attributes( array( 'class' => 'kits-industry-card ' . ( $brand ? 'is-brand' : 'is-image' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>>
	<<?php echo $tag; // phpcs:ignore ?> class="kits-industry-card__link"<?php echo 'a' === $tag ? ' href="' . esc_url( $a['linkUrl'] ) . '"' : ''; // phpcs:ignore ?>>
		<?php if ( ! $brand ) : ?><img class="kits-industry-card__bg" src="<?php echo esc_url( $a['imageUrl'] ); ?>" alt="" loading="lazy" decoding="async" /><?php endif; ?>
		<span class="kits-industry-card__body">
			<span class="kits-industry-card__title"><?php echo esc_html( $a['title'] ); ?></span>
			<?php if ( $brand && ! empty( $a['text'] ) ) : ?><span class="kits-industry-card__text"><?php echo esc_html( $a['text'] ); ?></span><?php endif; ?>
			<?php if ( $brand && ! empty( $a['ctaLabel'] ) ) : ?><span class="kits-industry-card__cta"><span class="kits-industry-card__pill"><?php echo esc_html( $a['ctaLabel'] ); ?></span><span class="kits-industry-card__arrow" aria-hidden="true"></span></span><?php endif; ?>
		</span>
	</<?php echo $tag; // phpcs:ignore ?>>
</article>
