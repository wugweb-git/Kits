<?php
/**
 * Topic card. @package kits-by-wugweb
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
	$a['updated']  = ! empty( $a['updated'] ) ? $a['updated'] : sprintf( /* translators: %s: time */ __( 'Last updated: %s ago', 'kits-by-wugweb' ), human_time_diff( get_post_modified_time( 'U', true, $pid ) ) );
}
if ( empty( $a['title'] ) ) {
	return;
}
$tag = ! empty( $a['linkUrl'] ) ? 'a' : 'span';
?>
<article <?php echo get_block_wrapper_attributes( array( 'class' => 'kits-topic-card' ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>>
	<<?php echo $tag; // phpcs:ignore ?> class="kits-topic-card__link"<?php echo 'a' === $tag ? ' href="' . esc_url( $a['linkUrl'] ) . '"' : ''; // phpcs:ignore ?>>
		<?php if ( ! empty( $a['imageUrl'] ) ) : ?>
			<span class="kits-topic-card__media"><img src="<?php echo esc_url( $a['imageUrl'] ); ?>" alt="" loading="lazy" decoding="async" /></span>
		<?php else : ?>
			<span class="kits-topic-card__media is-placeholder" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i><b></b></span>
		<?php endif; ?>
		<span class="kits-topic-card__kicker"><span><?php echo esc_html( $a['kickerOne'] ?? '' ); ?></span><?php if ( ! empty( $a['kickerOne'] ) && ! empty( $a['kickerTwo'] ) ) : ?><i aria-hidden="true"></i><?php endif; ?><span><?php echo esc_html( $a['kickerTwo'] ?? '' ); ?></span></span>
		<span class="kits-topic-card__title"><?php echo esc_html( $a['title'] ); ?></span>
		<?php if ( ! empty( $a['updated'] ) ) : ?><span class="kits-topic-card__updated"><?php echo esc_html( $a['updated'] ); ?></span><?php endif; ?>
	</<?php echo $tag; // phpcs:ignore ?>>
</article>
