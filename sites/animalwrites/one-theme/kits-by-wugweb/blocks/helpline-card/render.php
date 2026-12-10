<?php
/**
 * Helpline card: a name, the number as a call link, hours and a note.
 * @package kits-by-wugweb
 * @var array    $attributes Block attributes.
 * @var string   $content    Inner content.
 * @var WP_Block $block      Block.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$layout = ( isset( $attributes['layout'] ) && 'stacked' === $attributes['layout'] ) ? 'stacked' : 'normal';
$a   = wp_parse_args( $attributes, array( 'name' => '', 'number' => '', 'hours' => '', 'note' => '', 'urgent' => false ) );
$tel = preg_replace( '/[^0-9+]/', '', (string) $a['number'] );
?>
<div <?php echo get_block_wrapper_attributes( array( 'class' => 'kit-card kits-helpline-card kits-card--' . $layout . ( $a['urgent'] ? ' is-urgent' : '' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>>
	<p class="kits-helpline-name"><?php echo esc_html( $a['name'] ); ?></p>
	<p class="kits-helpline-number"><a href="tel:<?php echo esc_attr( $tel ); ?>" aria-label="<?php echo esc_attr( sprintf( 'Call %s, %s', $a['number'], $a['name'] ) ); ?>"><?php echo esc_html( $a['number'] ); ?></a></p>
	<?php if ( '' !== $a['hours'] ) : ?><p class="kits-helpline-hours"><?php echo esc_html( $a['hours'] ); ?></p><?php endif; ?>
	<?php if ( '' !== $a['note'] ) : ?><p class="kits-helpline-note"><?php echo esc_html( $a['note'] ); ?></p><?php endif; ?>
</div>
