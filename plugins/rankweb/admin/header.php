<?php
/**
 * The top of every RankWeb screen: the plugin name, the meta line, the tab bar and, on a tool, the tools row.
 *
 * @package rankweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The meta line under the plugin name: the screen, the state of the connections and the last update, in small muted text.
 *
 * @param string $screen Name of the open screen.
 * @return string HTML.
 */
function rankweb_head_meta( string $screen ): string {
	$parts = array( '<span>' . esc_html( $screen ) . '</span>' );
	if ( function_exists( 'rankweb_seo_modules' ) && function_exists( 'rankweb_seo_module_on' ) ) {
		$on = 0;
		$sw = 0;
		foreach ( rankweb_seo_modules() as $key => $m ) {
			if ( ! empty( $m['switch'] ) ) {
				++$sw;
				$on += rankweb_seo_module_on( (string) $key ) ? 1 : 0;
			}
		}
		if ( $sw ) {
			/* translators: 1: modules switched on, 2: modules that can be switched. */
			$parts[] = '<span>' . rankweb_icon( 'plug' ) . ' ' . esc_html( sprintf( __( '%1$d of %2$d modules on', 'rankweb' ), $on, $sw ) ) . '</span>';
		}
	}
	$count = get_transient( defined( 'RANKWEB_HEALTH' ) ? RANKWEB_HEALTH : 'rankweb_health' );
	if ( is_array( $count ) && ! empty( $count['at'] ) ) {
		/* translators: %s: date and time of the last count. */
		$parts[] = '<span>' . rankweb_icon( 'clock' ) . ' ' . esc_html( sprintf( __( 'Counted %s', 'rankweb' ), wp_date( 'j M, H:i', (int) $count['at'] ) ) ) . '</span>';
	}
	if ( defined( 'RANKWEB_VERSION' ) ) {
		$parts[] = '<span>v' . esc_html( RANKWEB_VERSION ) . '</span>';
	}
	return implode( '', $parts );
}

/**
 * The top of a screen: the plugin name as the page's h1, the meta line, the one-row tab bar with icons and, inside the Tools tab, the
 * row of tools. The same on every screen.
 *
 * @param string  $screen Open screen slug ('dashboard', 'insights', 'modules', 'faq', 'settings', 'links' ... 'more').
 * @param string  $label  The screen's name (meta line).
 * @param array[] $extra  Optional sub-navigation items for the screen itself (see rankweb_subnav()), printed under the tools row.
 * @return string HTML.
 */
function rankweb_screen_header( string $screen, string $label, array $extra = array(), string $extra_label = '' ): string {
	$out  = '<header class="rankweb-head"><h1 class="rankweb-head__title">' . esc_html__( 'RankWeb', 'rankweb' ) . '</h1><p class="rankweb-head__meta">' . rankweb_head_meta( $label ) . '</p></header>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
	$out .= '<nav class="nav-tab-wrapper rankweb-tabs" aria-label="' . esc_attr__( 'RankWeb tabs', 'rankweb' ) . '">';
	foreach ( function_exists( 'rankweb_ui_tabs' ) ? rankweb_ui_tabs( $screen ) : array() as $t ) {
		$cur  = ! empty( $t['current'] );
		$out .= '<a href="' . esc_url( (string) $t['url'] ) . '" class="nav-tab' . ( $cur ? ' nav-tab-active' : '' ) . '"' . ( $cur ? ' aria-current="page"' : '' ) . '>' . rankweb_label( rankweb_tab_icon( (string) $t['slug'] ), (string) $t['label'] ) . '</a>';
	}
	$out .= '</nav>';
	if ( function_exists( 'rankweb_ui_tool_screens' ) && isset( rankweb_ui_tool_screens()[ $screen ] ) ) {
		$tools = array();
		foreach ( rankweb_ui_tool_screens() as $slug => $tool ) {
			$tools[] = array(
				'url'     => $tool['url'],
				'label'   => $tool['label'],
				'icon'    => rankweb_tab_icon( $slug ),
				'current' => $slug === $screen,
			);
		}
		$out .= rankweb_subnav( $tools, __( 'RankWeb tools', 'rankweb' ) );
	}
	if ( $extra ) {
		$out .= rankweb_subnav( $extra, '' !== $extra_label ? $extra_label : $label );
	}
	return $out . '<hr class="wp-header-end">';
}
