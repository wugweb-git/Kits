<?php
/**
 * Listing card: one directory listing as a card (logo, name, area, call link, profile link); core blocks and its own fields.
 * @package kits-by-wugweb
 * @var array    $attributes Block attributes.
 * @var string   $content    Inner content.
 * @var WP_Block $block      Block.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$layout = ( isset( $attributes['layout'] ) && 'stacked' === $attributes['layout'] ) ? 'stacked' : 'normal';
$post_id = (int) ( $block->context['postId'] ?? get_the_ID() );
if ( ! $post_id ) {
	return '';
}
$field = static function ( $post_id, array $keys ) {
	foreach ( $keys as $k ) {
		$v = trim( (string) get_post_meta( $post_id, $k, true ) );
		if ( '' !== $v ) {
			return $v;
		}
	}
	return '';
};
$area  = $field( $post_id, array( 'directoryweb_area', 'aw_area' ) );
$phone = $field( $post_id, array( 'directoryweb_phones_0_number', 'aw_phones_0_number' ) );
$logo  = do_blocks( '<!-- wp:post-featured-image {"isLink":true,"className":"kit-card-media"} /-->' );
?>
<article <?php echo get_block_wrapper_attributes( array( 'class' => 'kit-card kit-card--listing kits-listing-card kits-card--' . $layout ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>>
	<?php echo $logo; // phpcs:ignore WordPress.Security.EscapeOutput ?>
	<div class="kit-card-body">
		<h3 class="kit-card-title"><a href="<?php echo esc_url( get_permalink( $post_id ) ); ?>"><?php echo esc_html( get_the_title( $post_id ) ); ?></a></h3>
		<?php if ( '' !== $area ) : ?><p class="kit-card-meta"><?php echo esc_html( $area ); ?></p><?php endif; ?>
		<p class="kit-card-actions">
			<?php if ( '' !== $phone ) : ?><a class="wp-element-button" href="tel:<?php echo esc_attr( preg_replace( '/[^0-9+]/', '', $phone ) ); ?>"><?php echo esc_html( sprintf( 'Call %s', $phone ) ); ?></a><?php endif; ?>
			<a class="kit-card-link" href="<?php echo esc_url( get_permalink( $post_id ) ); ?>"><?php esc_html_e( 'View profile', 'kits-by-wugweb' ); ?></a>
		</p>
	</div>
</article>
