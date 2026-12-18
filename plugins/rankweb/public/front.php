<?php
/**
 * RankWeb's own front-end assets: one small neutral stylesheet (assets/css/rankweb-front.css), a tiny FAQ toggle
 * script, and the inline SVG icons its markup uses. Nothing depends on the active theme or on another plugin.
 *
 * @package rankweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'rankweb_front_style' ) ) {
	/**
	 * Loads the front-end stylesheet on the page that prints RankWeb's markup (breadcrumbs, FAQ, HTML sitemap).
	 * Safe to call many times; does nothing in wp-admin or outside WordPress (tests, CLI).
	 */
	function rankweb_front_style(): void {
		if ( ! function_exists( 'wp_enqueue_style' ) || ( function_exists( 'is_admin' ) && is_admin() ) ) {
			return;
		}
		$file = defined( 'RANKWEB_DIR' ) ? RANKWEB_DIR . 'assets/css/rankweb-front.css' : '';
		$ver  = ( defined( 'RANKWEB_VERSION' ) ? RANKWEB_VERSION : '1' ) . ( '' !== $file && is_readable( $file ) ? '-' . (string) filemtime( $file ) : '' );
		if ( ! wp_style_is( 'rankweb-front', 'registered' ) ) {
			wp_register_style( 'rankweb-front', defined( 'RANKWEB_FILE' ) ? plugins_url( 'assets/css/rankweb-front.css', RANKWEB_FILE ) : '', array(), $ver );
		}
		wp_enqueue_style( 'rankweb-front' );
		wp_enqueue_script( 'rankweb-ui', plugins_url( 'assets/js/rankweb-ui.js', defined( 'RANKWEB_FILE' ) ? RANKWEB_FILE : '' ), array(), $ver, array( 'in_footer' => true, 'strategy' => 'defer' ) );
	}
}

if ( ! function_exists( 'rankweb_front_faq_script' ) ) {
	/** Loads the FAQ open/close script (the answers are open without it). */
	function rankweb_front_faq_script(): void {
		if ( ! function_exists( 'wp_enqueue_script' ) || ( function_exists( 'is_admin' ) && is_admin() ) ) {
			return;
		}
		$file = defined( 'RANKWEB_DIR' ) ? RANKWEB_DIR . 'assets/public/rankweb-faq.js' : '';
		$ver  = ( defined( 'RANKWEB_VERSION' ) ? RANKWEB_VERSION : '1' ) . ( '' !== $file && is_readable( $file ) ? '-' . (string) filemtime( $file ) : '' );
		if ( ! wp_script_is( 'rankweb-faq', 'registered' ) ) {
			wp_register_script( 'rankweb-faq', defined( 'RANKWEB_FILE' ) ? plugins_url( 'assets/public/rankweb-faq.js', RANKWEB_FILE ) : '', array(), $ver, array( 'in_footer' => true, 'strategy' => 'defer' ) );
		}
		wp_enqueue_script( 'rankweb-faq' );
	}
}

if ( ! function_exists( 'rankweb_icon' ) ) {
	/**
	 * An inline SVG icon (decorative: aria-hidden), in the text colour and size.
	 *
	 * @param string $name  Icon name: home, chevron-right, search.
	 * @param string $class Extra CSS classes.
	 * @return string
	 */
	function rankweb_icon( $name, $class = '' ) {
		static $set = array(
			'home'          => '<path d="m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><path d="M9 22V12h6v10"/>',
			'chevron-right' => '<path d="m9 18 6-6-6-6"/>',
			'search'        => '<circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/>',
		);
		$name  = (string) $name;
		$inner = $set[ $name ] ?? $set['home'];
		$cls   = 'rankweb-ico rankweb-ico--' . preg_replace( '/[^a-z0-9_-]/i', '', $name ) . ( '' !== $class ? ' ' . esc_attr( $class ) : '' );
		return '<svg class="' . $cls . '" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="1em" height="1em" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $inner . '</svg>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $inner is static markup from the table above.
	}
}
