<?php
/**
 * Kits Core's navigation bar (owner, 19 Dec 2026): the suite's dark bar under the WordPress admin bar, on Kits Core's own screens.
 *
 * Address, screen and capability (the Kits menu, in its order):
 *   admin.php?page=kits             Design system     manage_options  (admin-native.php)
 *   admin.php?page=kits-options     Theme Options     manage_options  (admin-native.php)
 *   admin.php?page=kits-preview     Preview access    manage_options  (admin-native.php, preview.php)
 *   admin.php?page=kits-brand       Brand Customizer  manage_options  (brand-customizer.php)
 *   admin.php?page=kits-onboarding  Setup Wizard      manage_options  (onboarding-wizard.php)
 *   admin.php?page=kits-scripts     Scripts & Pixels  manage_options and unfiltered_html (the theme, inc/core/header-footer-scripts.php)
 *
 * A screen whose page function is not loaded (Scripts & Pixels without the theme) has no tab. The bar prints in the admin header
 * (in_admin_header), so WordPress's notices print below it; the screens themselves stay on WordPress's own markup. Styles:
 * assets/admin.css (generated, tools/build/vanilla-css/extras/kits-core.admin.css); script: assets/js/kits-nav.js (the Menu).
 *
 * @package kits-core
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Kits Core's screens, in the Kits menu's order: page slug => label, icon, the function that draws it and the capabilities it needs.
 *
 * @return array<string, array{label: string, icon: string, callback: string, caps: string[]}>
 */
function kits_ui_screens(): array {
	return array(
		'kits'            => array( 'label' => __( 'Design system', 'kits-core' ), 'icon' => 'dashboard', 'callback' => 'kits_design_system_page', 'caps' => array( 'manage_options' ) ),
		'kits-options'    => array( 'label' => __( 'Theme Options', 'kits-core' ), 'icon' => 'settings', 'callback' => 'kits_options_page', 'caps' => array( 'manage_options' ) ),
		'kits-preview'    => array( 'label' => __( 'Preview access', 'kits-core' ), 'icon' => 'view', 'callback' => 'kits_preview_page', 'caps' => array( 'manage_options' ) ),
		'kits-brand'      => array( 'label' => __( 'Brand Customizer', 'kits-core' ), 'icon' => 'pen-line', 'callback' => 'kits_brand_customizer_render_page', 'caps' => array( 'manage_options' ) ),
		'kits-onboarding' => array( 'label' => __( 'Setup Wizard', 'kits-core' ), 'icon' => 'checklist', 'callback' => 'kits_onboarding_page', 'caps' => array( 'manage_options' ) ),
		'kits-scripts'    => array( 'label' => __( 'Scripts & Pixels', 'kits-core' ), 'icon' => 'file-text', 'callback' => 'kits_scripts_page', 'caps' => array( 'manage_options', 'unfiltered_html' ) ),
	);
}

/**
 * The bar's tabs: the screens the current user may open, in menu order.
 *
 * @param string $current The open screen's page slug ('' when none is open).
 * @return array [ { slug, label, url, icon, current } ].
 */
function kits_ui_tabs( string $current = '' ): array {
	$tabs = array();
	foreach ( kits_ui_screens() as $slug => $s ) {
		if ( ! function_exists( $s['callback'] ) ) {
			continue;
		}
		foreach ( $s['caps'] as $cap ) {
			if ( ! current_user_can( $cap ) ) {
				continue 2;
			}
		}
		$tabs[] = array(
			'slug'    => $slug,
			'label'   => $s['label'],
			'url'     => add_query_arg( array( 'page' => $slug ), admin_url( 'admin.php' ) ),
			'icon'    => $s['icon'],
			'current' => $slug === $current,
		);
	}
	return $tabs;
}

/**
 * The open screen, from the address: a page slug of kits_ui_screens(), or '' on any other screen.
 */
function kits_ui_current(): string {
	$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen only; nothing is saved here.
	return array_key_exists( $page, kits_ui_screens() ) ? $page : '';
}

/**
 * The bar's items, in the order of kits_ui_tabs(). Pure: $tabs is the list kits_ui_tabs() returns.
 *
 * @param array $tabs [ { slug, label, url, icon } ].
 * @return array Items: { key, label, url, icon }.
 */
function kits_ui_nav_tree( array $tabs ): array {
	$out = array();
	foreach ( $tabs as $t ) {
		$key = (string) ( $t['slug'] ?? '' );
		if ( '' !== $key ) {
			$out[] = array(
				'key'   => $key,
				'label' => (string) ( $t['label'] ?? '' ),
				'url'   => (string) ( $t['url'] ?? '' ),
				'icon'  => (string) ( $t['icon'] ?? '' ),
			);
		}
	}
	return $out;
}

/**
 * The navigation bar: the wordmark (to the Design system, the menu's first screen), a Menu button for when the tabs do not fit, and
 * each tab as one link with its icon and label. The open tab is marked aria-current.
 *
 * @param array  $tree The items from kits_ui_nav_tree().
 * @param string $tab  The open tab's page slug.
 */
function kits_ui_tab_nav_html( array $tree, string $tab ): string {
	$html  = '<nav class="kits-topnav" aria-label="' . esc_attr__( 'Kits Core', 'kits-core' ) . '">';
	$html .= '<a class="kits-topnav__wordmark" href="' . esc_url( add_query_arg( array( 'page' => KITS_MENU ), admin_url( 'admin.php' ) ) ) . '"><span class="kits-topnav__kits">kits</span><span class="kits-topnav__core">core</span></a>';
	$html .= '<button type="button" class="kits-topnav__toggle" aria-expanded="false" aria-controls="kits-topnav-menu">' . kits_core_icon( 'list' ) . '<span>' . esc_html__( 'Menu', 'kits-core' ) . '</span></button>';
	$html .= '<ul class="kits-topnav__list" id="kits-topnav-menu">';
	foreach ( $tree as $item ) {
		$key   = (string) $item['key'];
		$on    = $key === $tab;
		$html .= '<li><a class="kits-topnav__link' . ( $on ? ' is-current' : '' ) . '" href="' . esc_url( (string) $item['url'] ) . '"' . ( $on ? ' aria-current="page"' : '' ) . '>' . kits_core_icon( (string) $item['icon'] ) . ' ' . esc_html( (string) $item['label'] ) . '</a></li>';
	}
	$html .= '</ul></nav>';
	return $html;
}

/** The navigation bar, printed in the admin header: the first thing under the WordPress admin bar, above the notices. */
function kits_ui_bar(): void {
	$tab = kits_ui_current();
	if ( '' === $tab || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	echo kits_ui_tab_nav_html( kits_ui_nav_tree( kits_ui_tabs( $tab ) ), $tab ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
}
add_action( 'in_admin_header', 'kits_ui_bar' );

add_filter(
	'admin_body_class',
	function ( $classes ) {
		return '' !== kits_ui_current() ? $classes . ' kits-ui' : $classes;
	}
);

add_action(
	'admin_enqueue_scripts',
	function () {
		if ( '' === kits_ui_current() ) {
			return;
		}
		$main = KITS_CORE_DIR . 'kits-core.php';
		wp_enqueue_style( 'kits-core-admin-ui', plugins_url( 'assets/admin.css', $main ), array(), KITS_CORE_VERSION . '-ui1' );
		wp_enqueue_script( 'kits-core-nav', plugins_url( 'assets/js/kits-nav.js', $main ), array(), KITS_CORE_VERSION . '-ui1', array( 'in_footer' => true, 'strategy' => 'defer' ) );
	}
);
