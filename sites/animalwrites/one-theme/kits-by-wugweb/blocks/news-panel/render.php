<?php
/**
 * News panel: heading, four round icon buttons, then the inner News rows.
 * @package kits-by-wugweb
 * @var array    $attributes
 * @var string   $content
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$icons = array(
	'list'    => __( 'Compact view', 'kits-by-wugweb' ),
	'refresh' => __( 'Refresh', 'kits-by-wugweb' ),
	'target'  => __( 'Focus', 'kits-by-wugweb' ),
	'check'   => __( 'Mark all as read', 'kits-by-wugweb' ),
);
?>
<section <?php echo get_block_wrapper_attributes( array( 'class' => 'kits-news-panel' ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>>
	<header class="kits-news-panel__head">
		<h2 class="kits-news-panel__title"><?php echo wp_kses_post( $attributes['heading'] ?? 'News' ); ?></h2>
		<div class="kits-news-panel__actions">
			<?php foreach ( $icons as $k => $label ) : ?>
				<button type="button" class="kits-news-panel__btn kits-news-panel__btn--<?php echo esc_attr( $k ); ?>" aria-label="<?php echo esc_attr( $label ); ?>"></button>
			<?php endforeach; ?>
		</div>
	</header>
	<div class="kits-news-panel__list"><?php echo $content; // phpcs:ignore WordPress.Security.EscapeOutput ?></div>
</section>
