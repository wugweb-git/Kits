<?php
/**
 * News row: Source and Date, headline, summary and a picture; the whole row is the link.
 * Inside a Query Loop (block context postId) every empty field is read from that post.
 *
 * @package kits-by-wugweb
 * @var array    $attributes
 * @var WP_Block $block
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$a   = $attributes;
$pid = (int) ( $block->context['postId'] ?? 0 );
if ( $pid ) {
	if ( '' === (string) $a['title'] ) {
		$a['title'] = get_the_title( $pid );
	}
	if ( '' === (string) $a['excerpt'] ) {
		$a['excerpt'] = wp_strip_all_tags( get_the_excerpt( $pid ) );
	}
	if ( '' === (string) $a['date'] ) {
		$a['date'] = get_the_date( '', $pid );
	}
	if ( '' === (string) $a['linkUrl'] ) {
		$a['linkUrl'] = get_permalink( $pid );
	}
	if ( '' === (string) $a['imageUrl'] ) {
		$a['imageUrl'] = (string) get_the_post_thumbnail_url( $pid, 'medium' );
	}
	if ( '' === (string) $a['source'] ) {
		$name = '';
		if ( function_exists( 'aw_publisher_of' ) ) {
			$p    = aw_publisher_of( $pid );
			$name = is_array( $p ) ? (string) ( $p['name'] ?? '' ) : ( is_string( $p ) ? $p : '' );
		}
		if ( '' === $name ) {
			$t    = get_the_terms( $pid, 'publisher' );
			$name = ( $t && ! is_wp_error( $t ) ) ? (string) $t[0]->name : '';
		}
		$a['source'] = '' !== $name ? $name : get_bloginfo( 'name' );
	}
}
if ( '' === (string) $a['title'] ) {
	$a['title'] = __( 'Headline of the story', 'kits-by-wugweb' );
}
$tag   = '' !== (string) $a['linkUrl'] ? 'a' : 'span';
$href  = 'a' === $tag ? ' href="' . esc_url( $a['linkUrl'] ) . '"' : '';
$class = 'kits-news-row' . ( ! empty( $a['unread'] ) ? ' is-unread' : '' );
?>
<article <?php echo get_block_wrapper_attributes( array( 'class' => $class ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>>
	<<?php echo $tag . $href; // phpcs:ignore WordPress.Security.EscapeOutput ?> class="kits-news-row__link">
		<span class="kits-news-row__text">
			<span class="kits-news-row__meta">
				<?php if ( '' !== (string) $a['sourceLogo'] ) : ?><img class="kits-news-row__logo" src="<?php echo esc_url( $a['sourceLogo'] ); ?>" alt="" width="20" height="20" loading="lazy" /><?php endif; ?>
				<?php if ( '' !== (string) $a['source'] ) : ?><span class="kits-news-row__source"><?php echo esc_html( $a['source'] ); ?></span><?php endif; ?>
				<?php if ( '' !== (string) $a['source'] && '' !== (string) $a['date'] ) : ?><span class="kits-news-row__dot" aria-hidden="true"></span><?php endif; ?>
				<?php if ( '' !== (string) $a['date'] ) : ?><span class="kits-news-row__date"><?php echo esc_html( $a['date'] ); ?></span><?php endif; ?>
			</span>
			<span class="kits-news-row__title"><?php echo esc_html( $a['title'] ); ?></span>
			<?php if ( '' !== (string) $a['excerpt'] ) : ?><span class="kits-news-row__excerpt"><?php echo esc_html( $a['excerpt'] ); ?></span><?php endif; ?>
		</span>
		<?php if ( '' !== (string) $a['imageUrl'] ) : ?><span class="kits-news-row__media"><img src="<?php echo esc_url( $a['imageUrl'] ); ?>" alt="" loading="lazy" decoding="async" /></span><?php else : ?><span class="kits-news-row__media is-placeholder" aria-hidden="true"></span><?php endif; ?>
	</<?php echo $tag; // phpcs:ignore WordPress.Security.EscapeOutput ?>>
</article>
