<?php
/**
 * The header of SourceWeb's screens: the plugin name, the meta line and the tab bar.
 *
 * @package sourceweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The meta line under the plugin name: the screen, what waits for review, how many sources are on, the version, in small
 * muted text.
 *
 * @param string $screen Name of the open screen.
 * @return string HTML.
 */
function sourceweb_head_meta( string $screen ): string {
	$parts = array( '<span>' . esc_html( $screen ) . '</span>' );
	if ( function_exists( 'sourceweb_review_count' ) && current_user_can( defined( 'SOURCEWEB_REVIEW_CAP' ) ? SOURCEWEB_REVIEW_CAP : 'manage_options' ) ) {
		$n = (int) sourceweb_review_count();
		/* translators: %s: number of items. */
		$parts[] = '<span>' . sourceweb_icon( $n > 0 ? 'warning' : 'success' ) . ' ' . esc_html( sprintf( _n( '%s item to review', '%s items to review', $n, 'sourceweb' ), number_format_i18n( $n ) ) ) . '</span>';
	}
	if ( function_exists( 'sourceweb_sources_config' ) ) {
		$all = array_filter( (array) ( sourceweb_sources_config()['sources'] ?? array() ), 'is_array' );
		$on  = count( array_filter( $all, static fn( $s ) => ! empty( $s['on'] ) ) );
		/* translators: 1: sources switched on, 2: all sources. */
		$parts[] = '<span>' . sourceweb_icon( 'rss' ) . ' ' . esc_html( sprintf( __( '%1$d of %2$d sources on', 'sourceweb' ), $on, count( $all ) ) ) . '</span>';
	}
	if ( defined( 'SOURCEWEB_VERSION' ) ) {
		$parts[] = '<span>v' . esc_html( SOURCEWEB_VERSION ) . '</span>';
	}
	return implode( '', $parts );
}

/**
 * The header of every SourceWeb screen: the name, the meta line and the tab bar.
 *
 * @param string $label  Name of the open screen.
 * @param string $screen Slug of the open screen.
 */
function sourceweb_ui_header( string $label, string $screen ): void {
	echo '<header class="sourceweb-head"><h1 class="sourceweb-head__title">' . esc_html__( 'SourceWeb', 'sourceweb' ) . '</h1><p class="sourceweb-head__meta">' . sourceweb_head_meta( $label ) . '</p></header>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
	$tabs = sourceweb_ui_tabs( $screen );
	if ( count( $tabs ) > 1 ) {
		echo '<nav class="nav-tab-wrapper sourceweb-tabs" aria-label="' . esc_attr__( 'SourceWeb screens', 'sourceweb' ) . '">';
		foreach ( $tabs as $t ) {
			echo '<a class="nav-tab' . ( ! empty( $t['current'] ) ? ' nav-tab-active' : '' ) . '" href="' . esc_url( (string) $t['url'] ) . '"' . ( ! empty( $t['current'] ) ? ' aria-current="page"' : '' ) . '>' . sourceweb_label( sourceweb_tab_icon( (string) $t['slug'] ), (string) $t['label'] ) . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- an icon and an escaped label.
		}
		echo '</nav>';
	}
}
