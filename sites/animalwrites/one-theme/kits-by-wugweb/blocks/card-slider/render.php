<?php
/**
 * Card slider. @package kits-by-wugweb
 * @var array  $attributes
 * @var string $content
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$dark = ! isset( $attributes['dark'] ) || $attributes['dark'];
?>
<section <?php echo get_block_wrapper_attributes( array( 'class' => 'kits-card-slider' . ( $dark ? ' is-dark' : '' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>>
	<header class="kits-card-slider__head">
		<div class="kits-card-slider__intro">
			<h2 class="kits-card-slider__title"><?php echo wp_kses_post( $attributes['heading'] ?? '' ); ?></h2>
			<?php if ( ! empty( $attributes['intro'] ) ) : ?><p class="kits-card-slider__lead"><?php echo wp_kses_post( $attributes['intro'] ); ?></p><?php endif; ?>
		</div>
		<div class="kits-card-slider__nav">
			<button type="button" class="kits-card-slider__btn kits-card-slider__btn--prev" aria-label="<?php esc_attr_e( 'Previous', 'kits-by-wugweb' ); ?>"></button>
			<button type="button" class="kits-card-slider__btn kits-card-slider__btn--next" aria-label="<?php esc_attr_e( 'Next', 'kits-by-wugweb' ); ?>"></button>
		</div>
	</header>
	<div class="kits-card-slider__track" tabindex="0" role="group" aria-label="<?php echo esc_attr( wp_strip_all_tags( $attributes['heading'] ?? '' ) ); ?>"><?php echo $content; // phpcs:ignore WordPress.Security.EscapeOutput ?></div>
</section>
