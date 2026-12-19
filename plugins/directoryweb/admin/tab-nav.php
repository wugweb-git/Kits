<?php
/**
 * DirectoryWeb's tab bar (moved from directoryweb-ui.php, 30 Nov 2026).
 *
 * The navigation bar (directoryweb_ui_tab_nav_html()) prints in the admin header, under the WordPress admin bar and above the
 * notices (admin/header.php, through directoryweb_print_head()): the wordmark, then these tabs with their icons, Setup as a
 * drop-down of its screens (assets/admin/directoryweb-nav.js opens it, and the Menu on narrow screens).
 *
 * @package directoryweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The plugin's tab bar, one row: Dashboard, Listings, Setup, Claims, Import / Export, Skills and Settings, then More from Kits, always
 * last (more-from-kits.php). Setup holds Listing Types, Schema & Fields, Form Integrations and Place intros: they open from
 * Setup's drop-down in the navigation bar (directoryweb_ui_nav_tree()).
 *
 * @param string $screen The open screen's slug ('' when none of them is open; a Setup screen opens the Setup tab).
 * @return array [ { slug, label, url, current } ].
 */
function directoryweb_ui_tabs( string $screen ): array {
	$in_setup = in_array( $screen, array( 'types', 'schema', 'forms', 'place-intros' ), true );
	$tab      = static fn( $slug, $label, $url ) => array(
		'slug'    => $slug,
		'label'   => $label,
		'url'     => $url,
		'current' => $slug === $screen || ( 'setup' === $slug && $in_setup ),
	);
	$tabs     = array(
		$tab( 'dashboard', __( 'Dashboard', 'directoryweb' ), directoryweb_ui_url( 'dashboard' ) ),
		$tab( 'listings', __( 'Listings', 'directoryweb' ), current_user_can( DIRECTORYWEB_LISTINGS_CAP ) ? directoryweb_ui_url( 'listings' ) : add_query_arg( 'post_type', directoryweb_post_type(), admin_url( 'edit.php' ) ) ),
	);
	if ( current_user_can( 'manage_options' ) ) {
		$tabs[] = $tab( 'setup', __( 'Setup', 'directoryweb' ), directoryweb_ui_url( 'types' ) );
	}
	$tabs[] = $tab( 'claims', __( 'Claims', 'directoryweb' ), directoryweb_ui_url( 'claims' ) );
	if ( current_user_can( 'manage_options' ) ) {
		$tabs[] = $tab( 'transfer', __( 'Import / Export', 'directoryweb' ), directoryweb_ui_url( 'transfer' ) );
	}
	if ( current_user_can( defined( 'DIRECTORYWEB_CAP' ) ? DIRECTORYWEB_CAP : 'manage_options' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- DirectoryWeb's own capability
		$tabs[] = $tab( 'skills', __( 'Skills', 'directoryweb' ), directoryweb_ui_url( 'skills' ) );
	}
	if ( current_user_can( 'manage_options' ) ) {
		$tabs[] = $tab( 'settings', __( 'Settings', 'directoryweb' ), directoryweb_ui_url( 'settings' ) );
	}
	return function_exists( 'directoryweb_more_tab' ) ? directoryweb_more_tab( $tabs ) : $tabs;
}

/**
 * The open tab and Setup screen, from the open screen (directoryweb_current_screen()): a Setup screen opens the Setup tab.
 *
 * @param string $screen The open screen's slug ('' for none).
 * @return array{0:string,1:string} The tab (a slug of directoryweb_ui_tabs(); '' for none) and the Setup screen ('' when it is not Setup).
 */
function directoryweb_ui_current( string $screen ): array {
	return in_array( $screen, directoryweb_setup_screens(), true ) ? array( 'setup', $screen ) : array( $screen, '' );
}

/**
 * The Setup screens, in the order of the Setup tab: Listing Types (the tab's own address), Schema & Fields, Form Integrations,
 * Place intros. Place intros is left out when its screen is not loaded.
 *
 * @return array [ { sub, label, url } ].
 */
function directoryweb_ui_setup_subs(): array {
	$labels = directoryweb_screen_labels();
	$out    = array();
	foreach ( directoryweb_setup_screens() as $key ) {
		$url = 'place-intros' === $key ? ( function_exists( 'directoryweb_place_intros_url' ) ? directoryweb_place_intros_url() : '' ) : directoryweb_ui_url( $key );
		if ( '' !== $url ) {
			$out[] = array(
				'sub'   => $key,
				'label' => (string) ( $labels[ $key ] ?? $key ),
				'url'   => $url,
			);
		}
	}
	return $out;
}

/**
 * The bar's tree, in the order of directoryweb_ui_tabs(): each item is a tab, or a group (Setup: a parent that is itself a tab,
 * with its screens as children). Pure: $tabs is the list directoryweb_ui_tabs() returns.
 *
 * @param array $tabs [ { slug, label, url, current } ].
 * @return array Items: { key, label, url } or { group, key, label, url, children: [ { sub, label, url } ] }.
 */
function directoryweb_ui_nav_tree( array $tabs ): array {
	$out = array();
	foreach ( $tabs as $t ) {
		$key = (string) ( $t['slug'] ?? '' );
		if ( '' === $key ) {
			continue;
		}
		$item = array(
			'key'   => $key,
			'label' => (string) ( $t['label'] ?? '' ),
			'url'   => (string) ( $t['url'] ?? '' ),
		);
		if ( 'setup' === $key ) {
			$item['group']    = 'setup';
			$item['children'] = directoryweb_ui_setup_subs();
		}
		$out[] = $item;
	}
	return $out;
}

/**
 * The navigation bar: the wordmark (to the Dashboard, DirectoryWeb's first screen), a Menu button for when the tabs do not fit,
 * and the tree: each tab one link with its icon and label, and Setup a parent. A parent is a button that opens its children
 * (aria-expanded, aria-controls), and a link to its first child for a reader without a script; the children are in the markup
 * either way. The open tab is marked aria-current; a group holding it is marked current too. More from Kits is the lighter item, last.
 *
 * @param array  $tree The tree from directoryweb_ui_nav_tree().
 * @param string $tab  The open tab.
 * @param string $sub  The open Setup screen ('' when it is not Setup).
 */
function directoryweb_ui_tab_nav_html( array $tree, string $tab, string $sub = '' ): string {
	$html  = '<nav class="directoryweb-topnav" aria-label="' . esc_attr__( 'DirectoryWeb', 'directoryweb' ) . '">';
	$html .= '<a class="directoryweb-topnav__wordmark" href="' . esc_url( directoryweb_ui_url( 'dashboard' ) ) . '"><span class="directoryweb-topnav__directory">directory</span><span class="directoryweb-topnav__web">web</span></a>';
	$html .= '<button type="button" class="directoryweb-topnav__toggle" aria-expanded="false" aria-controls="directoryweb-topnav-menu">' . directoryweb_icon( 'list' ) . '<span>' . esc_html__( 'Menu', 'directoryweb' ) . '</span></button>';
	$html .= '<ul class="directoryweb-topnav__list" id="directoryweb-topnav-menu">';
	foreach ( $tree as $item ) {
		if ( isset( $item['children'] ) ) {
			$html .= directoryweb_ui_nav_group_html( $item, $tab, $sub );
			continue;
		}
		$key   = (string) $item['key'];
		$html .= '<li' . ( 'more' === $key ? ' class="directoryweb-topnav__promo"' : '' ) . '>' . directoryweb_ui_nav_link_html( $key, (string) $item['label'], (string) $item['url'], $key === $tab ) . '</li>';
	}
	$html .= '</ul></nav>';
	return $html;
}

/** One tab link: its icon and label, aria-current when it is the open tab. */
function directoryweb_ui_nav_link_html( string $key, string $label, string $url, bool $on ): string {
	return '<a class="directoryweb-topnav__link' . ( $on ? ' is-current' : '' ) . '" href="' . esc_url( $url ) . '"' . ( $on ? ' aria-current="page"' : '' ) . '>' . directoryweb_icon_text( directoryweb_tab_icon( $key ), $label ) . '</a>';
}

/** One group: the parent (a button, and a link to its first child for no script) and its children (in the markup). */
function directoryweb_ui_nav_group_html( array $item, string $tab, string $sub ): string {
	$slug  = (string) $item['group'];
	$id    = 'directoryweb-topnav-sub-' . $slug;
	$label = directoryweb_icon_text( directoryweb_tab_icon( (string) $item['key'] ), (string) $item['label'] );
	$kids  = '';
	$open  = false; // the open screen is this group's
	foreach ( $item['children'] as $c ) {
		$on    = $item['key'] === $tab && $c['sub'] === $sub;
		$kids .= '<li><a class="directoryweb-topnav__link' . ( $on ? ' is-current' : '' ) . '" href="' . esc_url( $c['url'] ) . '"' . ( $on ? ' aria-current="page"' : '' ) . '>' . directoryweb_icon_text( directoryweb_tab_icon( (string) $c['sub'] ), (string) $c['label'] ) . '</a></li>';
		$open  = $open || $on;
	}
	$cur = $open ? ' is-current' : '';
	return '<li class="directoryweb-topnav__group' . $cur . '" data-group="' . esc_attr( $slug ) . '">'
		. '<a class="directoryweb-topnav__link directoryweb-topnav__parent-link' . $cur . '" href="' . esc_url( $item['children'][0]['url'] ?? $item['url'] ) . '">' . $label . '</a>'
		. '<button type="button" class="directoryweb-topnav__link directoryweb-topnav__parent' . $cur . '" aria-expanded="false" aria-controls="' . esc_attr( $id ) . '">' . $label . directoryweb_icon( 'chevron-down' ) . '</button>'
		. '<ul class="directoryweb-topnav__sub" id="' . esc_attr( $id ) . '">' . $kids . '</ul>'
		. '</li>';
}

/**
 * The navigation bar for the open screen, printed first in the shared page top (directoryweb_print_head(), on the admin header
 * hook): the first thing under the WordPress admin bar, above the notices.
 *
 * @param string $screen The open screen's slug.
 */
function directoryweb_ui_bar_html( string $screen ): string {
	list( $tab, $sub ) = directoryweb_ui_current( $screen );
	if ( '' === $tab ) {
		return '';
	}
	return directoryweb_ui_tab_nav_html( directoryweb_ui_nav_tree( directoryweb_ui_tabs( $screen ) ), $tab, $sub );
}
