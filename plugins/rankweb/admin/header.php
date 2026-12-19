<?php
/**
 * The header at the top of every RankWeb screen (the open tab's name as the page title, and the screen's own sub-navigation),
 * and the one quiet footer line at the bottom of every screen (the modules switched on, the last count and the version).
 * The navigation bar itself prints in the WordPress admin header (admin/tab-nav.php, rankweb_screen_bar()).
 *
 * @package rankweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The parts of the footer line, plain text: the modules switched on, the last count and the version.
 *
 * @return string[] Plain text (escape on output).
 */
function rankweb_screen_footer_parts(): array {
	$parts = array();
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
			$parts[] = sprintf( __( '%1$d of %2$d modules on', 'rankweb' ), $on, $sw );
		}
	}
	$count = get_transient( defined( 'RANKWEB_HEALTH' ) ? RANKWEB_HEALTH : 'rankweb_health' );
	if ( is_array( $count ) && ! empty( $count['at'] ) ) {
		/* translators: %s: date and time of the last count. */
		$parts[] = sprintf( __( 'Counted %s', 'rankweb' ), wp_date( 'j M, H:i', (int) $count['at'] ) );
	}
	if ( defined( 'RANKWEB_VERSION' ) ) {
		$parts[] = 'v' . RANKWEB_VERSION;
	}
	return $parts;
}

/**
 * The one quiet line at the very bottom of every RankWeb screen: the modules switched on, the last count and the version (not in
 * the header).
 */
function rankweb_screen_footer_html(): string {
	$parts = rankweb_screen_footer_parts();
	if ( ! $parts ) {
		return '';
	}
	$html = '<p class="rankweb-foot">';
	foreach ( $parts as $part ) {
		$html .= '<span>' . esc_html( $part ) . '</span>';
	}
	return $html . '</p>';
}

/**
 * The top of a screen, inside .wrap: the open tab's name as the page's h1, then the screen's own sub-navigation, then WordPress's
 * notice marker. The navigation bar is not here: it prints in the admin header, above WordPress's notices.
 *
 * @param string  $screen      Open screen slug ('dashboard', 'insights', 'modules', 'faq', 'settings', 'links' ... 'more'); kept
 *                             for callers, the bar marks the open tab.
 * @param string  $label       The open tab's name (the page title).
 * @param array[] $extra       Optional sub-navigation items for the screen itself (see rankweb_subnav()), printed under the title.
 * @param string  $extra_label The sub-navigation's accessible name ($label when empty).
 * @return string HTML.
 */
function rankweb_screen_header( string $screen, string $label, array $extra = array(), string $extra_label = '', string $help = '' ): string {
	$out = '<header class="rankweb-head"><h1 class="rankweb-head__title">' . esc_html( $label ) . '</h1>' . rankweb_help( $help ) . '</header>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	if ( $extra ) {
		$out .= rankweb_subnav( $extra, '' !== $extra_label ? $extra_label : $label );
	}
	return $out . '<hr class="wp-header-end">';
}
