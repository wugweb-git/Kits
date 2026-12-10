<?php
/**
 * Help now: heading, a line and the three main helplines as helpline cards.
 * @package kits-by-wugweb
 * @var array    $attributes Block attributes.
 * @var string   $content    Inner content.
 * @var WP_Block $block      Block.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$a    = wp_parse_args( $attributes, array( 'heading' => '', 'line' => '' ) );
$mk   = static function ( $name, $number, $note, $urgent ) {
	return '<!-- wp:kits/helpline-card ' . wp_json_encode( array( 'name' => $name, 'number' => $number, 'note' => $note, 'urgent' => $urgent ) ) . ' /-->';
};
$cards = $mk( 'Emergency', '112', 'Danger right now. Police, fire and ambulance, free.', true )
	. $mk( 'Mobile vet', '1962', 'A vet at your door, in most states.', false )
	. $mk( 'Animal Welfare Board of India', '0129-2555700', 'Cruelty complaints, office hours.', false );
?>
<section <?php echo get_block_wrapper_attributes( array( 'class' => 'kits-help' ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>>
	<h2 class="kits-help-title"><?php echo esc_html( $a['heading'] ); ?></h2>
	<?php if ( '' !== $a['line'] ) : ?><p class="kits-help-line"><?php echo esc_html( $a['line'] ); ?></p><?php endif; ?>
	<div class="kits-help-cards"><?php echo do_blocks( $cards ); // phpcs:ignore WordPress.Security.EscapeOutput ?></div>
</section>
