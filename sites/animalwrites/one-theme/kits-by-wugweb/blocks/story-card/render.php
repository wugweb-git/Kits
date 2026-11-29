<?php
/**
 * Story card: badge, kicker, headline, author line. Empty fields fall back to the current post.
 * @package kits-by-wugweb
 * @var array $attributes
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$a   = wp_parse_args( $attributes, array( 'badge' => '', 'kickerOne' => '', 'kickerTwo' => '', 'title' => '', 'authorName' => '', 'avatarUrl' => '', 'linkUrl' => '' ) );
$pid = (int) ( $block->context['postId'] ?? 0 );
if ( $pid ) {
	$cats = get_the_category( $pid );
	$a['title']      = '' !== $a['title'] ? $a['title'] : get_the_title( $pid );
	$a['linkUrl']    = '' !== $a['linkUrl'] ? $a['linkUrl'] : get_permalink( $pid );
	$a['kickerOne']  = '' !== $a['kickerOne'] ? $a['kickerOne'] : ( $cats ? $cats[0]->name : '' );
	$aid             = (int) get_post_field( 'post_author', $pid );
	$a['authorName'] = '' !== $a['authorName'] ? $a['authorName'] : get_the_author_meta( 'display_name', $aid );
	$a['avatarUrl']  = '' !== $a['avatarUrl'] ? $a['avatarUrl'] : get_avatar_url( $aid, array( 'size' => 64 ) );
}
if ( '' === trim( $a['title'] ) ) {
	return;
}
$tag = '' !== $a['linkUrl'] ? 'a' : 'span';
?>
<article <?php echo get_block_wrapper_attributes( array( 'class' => 'kits-story-card' ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>>
	<<?php echo $tag; // phpcs:ignore ?> class="kits-story-card__link"<?php echo 'a' === $tag ? ' href="' . esc_url( $a['linkUrl'] ) . '"' : ''; // phpcs:ignore ?>>
		<?php if ( '' !== $a['badge'] ) : ?><span class="kits-story-card__badge"><?php echo esc_html( $a['badge'] ); ?></span><?php endif; ?>
		<?php if ( '' !== $a['kickerOne'] . $a['kickerTwo'] ) : ?>
		<span class="kits-story-card__kicker"><span><?php echo esc_html( $a['kickerOne'] ); ?></span><?php if ( '' !== $a['kickerOne'] && '' !== $a['kickerTwo'] ) : ?><i aria-hidden="true"></i><?php endif; ?><span><?php echo esc_html( $a['kickerTwo'] ); ?></span></span>
		<?php endif; ?>
		<span class="kits-story-card__title"><?php echo esc_html( $a['title'] ); ?></span>
		<?php if ( '' !== $a['authorName'] ) : ?>
		<span class="kits-story-card__by">
			<?php if ( '' !== $a['avatarUrl'] ) : ?><img src="<?php echo esc_url( $a['avatarUrl'] ); ?>" alt="" width="40" height="40" loading="lazy" decoding="async" /><?php else : ?><span class="kits-story-card__avatar-ph" aria-hidden="true"></span><?php endif; ?>
			<span><?php esc_html_e( 'By', 'kits-by-wugweb' ); ?> <strong><?php echo esc_html( $a['authorName'] ); ?></strong></span>
		</span>
		<?php endif; ?>
	</<?php echo $tag; // phpcs:ignore ?>>
</article>
