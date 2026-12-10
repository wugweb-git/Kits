<?php
/**
 * Breadcrumbs: Home, section, category, the item.
 * @package kits-by-wugweb
 * @var array    $attributes Block attributes.
 * @var string   $content    Inner content.
 * @var WP_Block $block      Block.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$a  = wp_parse_args( $attributes, array( 'homeLabel' => 'Home', 'separator' => '›', 'showCurrent' => true ) );
$id = (int) ( $block->context['postId'] ?? get_queried_object_id() );
$trail = array( array( $a['homeLabel'], home_url( '/' ) ) );
if ( $id ) {
	$type = get_post_type( $id );
	if ( 'page' === $type ) {
		foreach ( array_reverse( get_post_ancestors( $id ) ) as $anc ) {
			$trail[] = array( get_the_title( $anc ), get_permalink( $anc ) );
		}
	} else {
		$obj = get_post_type_object( (string) $type );
		if ( $obj && 'post' !== $type ) {
			$url = get_post_type_archive_link( $type );
			if ( ! $url && 'directoryweb_listing' === $type ) {
				$url = home_url( '/directory/' );
			}
			if ( $url ) {
				$trail[] = array( $obj->labels->name, $url );
			}
		}
		$cat = get_the_terms( $id, 'category' );
		if ( is_array( $cat ) && $cat ) {
			$trail[] = array( $cat[0]->name, get_term_link( $cat[0] ) );
		}
	}
	if ( $a['showCurrent'] ) {
		$trail[] = array( get_the_title( $id ), '' );
	}
}
?>
<nav <?php echo get_block_wrapper_attributes( array( 'class' => 'kits-breadcrumbs', 'aria-label' => __( 'Breadcrumbs', 'kits-by-wugweb' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>>
	<ol>
	<?php foreach ( $trail as $i => $crumb ) : ?>
		<li<?php echo ( '' === $crumb[1] ) ? ' aria-current="page"' : ''; // phpcs:ignore WordPress.Security.EscapeOutput ?>>
			<?php echo ( '' !== $crumb[1] && ! is_wp_error( $crumb[1] ) ) ? '<a href="' . esc_url( $crumb[1] ) . '">' . esc_html( $crumb[0] ) . '</a>' : esc_html( $crumb[0] ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
			<?php if ( $i < count( $trail ) - 1 ) : ?><span class="kits-breadcrumbs-sep" aria-hidden="true"><?php echo esc_html( $a['separator'] ); ?></span><?php endif; ?>
		</li>
	<?php endforeach; ?>
	</ol>
</nav>
