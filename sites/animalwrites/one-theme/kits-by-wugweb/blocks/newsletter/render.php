<?php
/**
 * Newsletter band: icon, heading, one line and the sign-up form.
 * @package kits-by-wugweb
 * @var array    $attributes Block attributes.
 * @var string   $content    Inner content.
 * @var WP_Block $block      Block.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$a = wp_parse_args( $attributes, array( 'heading' => '', 'line' => '' ) );
?>
<section <?php echo get_block_wrapper_attributes( array( 'class' => 'kit-nl-band-inner kits-newsletter', 'id' => 'newsletter' ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?> aria-labelledby="kits-nl-head">
	<div class="kit-nl-band-text">
		<span class="kit-nl-band-ico" aria-hidden="true"><span class="kit-ico kit-ico--mail"></span></span>
		<h2 class="kit-nl-band-head" id="kits-nl-head"><?php echo esc_html( $a['heading'] ); ?></h2>
		<p class="kit-nl-band-line"><?php echo esc_html( $a['line'] ); ?></p>
	</div>
	<div class="kit-nl-band-form kit-ico--mail"><?php echo kits_render_plugin_block( 'mailweb/newsletter', array(), 'kits-newsletter__form' ); // phpcs:ignore WordPress.Security.EscapeOutput ?></div>
</section>
