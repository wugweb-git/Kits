<?php
/**
 * PlanWeb's screen addresses, tab bar and the shared admin layout, on the Calendar's own address.
 *
 * Address, screen and capability:
 *   admin.php?page=planweb               Dashboard  edit_planweb_entries
 *   admin.php?page=planweb&tab=entries   Entries    edit_planweb_entries
 *   admin.php?page=planweb&tab=skills    Skills     edit_planweb_entries
 *   admin.php?page=planweb&tab=settings  Settings   manage_options
 *
 * A month (m), an edit form (edit) or a notice after a save (done, error) shows the Calendar (admin.php). The four
 * tabs are drawn by WordPress (admin/pages/{tab}.php, through admin/screen.php). The planweb/v1 routes (includes/rest/rest.php) stay for API clients.
 *
 * The navigation bar (planweb_ui_tab_nav_html()) prints in the admin header, under the WordPress admin bar and above the
 * notices: the wordmark, then these tabs with their icons (assets/js/planweb-nav.js opens the Menu on narrow screens).
 *
 * @package planweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Which new screen this request asks for: 'dashboard', 'entries', 'skills', 'settings' or ''.
 */
function planweb_ui_wanted(): string {
	$page = sanitize_key( wp_unslash( $_GET['page'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen to show; nothing is saved here.
	$tab  = sanitize_key( wp_unslash( $_GET['tab'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- same.
	if ( PLANWEB_MENU !== $page ) {
		return '';
	}
	// The month calendar, its edit form and the notice after a save are on the Calendar.
	foreach ( array( 'm', 'edit', 'done', 'error' ) as $k ) {
		if ( isset( $_GET[ $k ] ) && '' === $tab ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen to show.
			return '';
		}
	}
	return in_array( $tab, array( 'entries', 'skills', 'settings' ), true ) ? $tab : 'dashboard';
}

/**
 * The capability a new screen needs.
 *
 * @param string $screen 'dashboard', 'entries', 'skills' or 'settings'.
 */
function planweb_ui_cap( string $screen ): string {
	return 'settings' === $screen ? 'manage_options' : 'edit_planweb_entries';
}

/**
 * The address of a new screen.
 *
 * @param string $screen 'dashboard', 'entries', 'skills' or 'settings'.
 * @param array  $args   More query arguments (the list's filters).
 */
function planweb_ui_url( string $screen, array $args = array() ): string {
	$base = 'dashboard' !== $screen ? array( 'tab' => $screen ) : array();
	return planweb_url( array_merge( $base, $args ) );
}

/**
 * The plugin's tab bar, with More from Kits last (more-from-kits.php).
 *
 * @param string $screen The open screen's slug ('calendar', 'dashboard', 'entries', 'skills', 'settings'; '' when none is open).
 * @return array [ { slug, label, url, current } ].
 */
function planweb_ui_tabs( string $screen ): array {
	$tabs = array();
	foreach ( array(
		'dashboard' => __( 'Dashboard', 'planweb' ),
		'entries'   => __( 'Entries', 'planweb' ),
		'skills'    => __( 'Skills', 'planweb' ),
		'settings'  => __( 'Settings', 'planweb' ),
	) as $slug => $label ) {
		if ( current_user_can( planweb_ui_cap( $slug ) ) ) {
			$tabs[] = array(
				'slug'    => $slug,
				'label'   => $label,
				'url'     => planweb_ui_url( $slug ),
				'current' => $slug === $screen,
			);
		}
	}
	$tabs[] = array(
		'slug'    => 'calendar',
		'label'   => __( 'Calendar', 'planweb' ),
		'url'     => planweb_url( array( 'm' => wp_date( 'Y-m' ) ) ),
		'current' => 'calendar' === $screen,
	);
	return function_exists( 'planweb_more_tab' ) ? planweb_more_tab( $tabs ) : $tabs;
}

/**
 * The open tab, from the address: the same slugs planweb_ui_tabs() uses. A month, an edit form or a notice is the Calendar.
 *
 * @return string 'dashboard', 'entries', 'skills', 'settings', 'calendar', 'more', or '' for none.
 */
function planweb_ui_current(): string {
	$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen only.
	if ( 'planweb-more' === $page ) {
		return 'more';
	}
	if ( PLANWEB_MENU !== $page ) {
		return '';
	}
	$wanted = planweb_ui_wanted();
	return '' !== $wanted ? $wanted : 'calendar';
}

/**
 * The bar's items, in the order of planweb_ui_tabs(). Pure: $tabs is the list planweb_ui_tabs() returns.
 *
 * @param array $tabs [ { slug, label, url, current } ].
 * @return array Items: { key, label, url }.
 */
function planweb_ui_nav_tree( array $tabs ): array {
	$out = array();
	foreach ( $tabs as $t ) {
		$key = (string) ( $t['slug'] ?? '' );
		if ( '' !== $key ) {
			$out[] = array(
				'key'   => $key,
				'label' => (string) ( $t['label'] ?? '' ),
				'url'   => (string) ( $t['url'] ?? '' ),
			);
		}
	}
	return $out;
}

/**
 * The navigation bar: the wordmark (to the Dashboard, PlanWeb's first screen), a Menu button for when the tabs do not fit, and
 * each tab as one link with its icon and label. The open tab is marked aria-current; More from Kits is the lighter item, last.
 *
 * @param array  $tree The items from planweb_ui_nav_tree().
 * @param string $tab  The open tab.
 */
function planweb_ui_tab_nav_html( array $tree, string $tab ): string {
	$html  = '<nav class="planweb-topnav" aria-label="' . esc_attr__( 'PlanWeb', 'planweb' ) . '">';
	$html .= '<a class="planweb-topnav__wordmark" href="' . esc_url( planweb_ui_url( 'dashboard' ) ) . '"><span class="planweb-topnav__plan">plan</span><span class="planweb-topnav__web">web</span></a>';
	$html .= '<button type="button" class="planweb-topnav__toggle" aria-expanded="false" aria-controls="planweb-topnav-menu">' . planweb_icon( 'list' ) . '<span>' . esc_html__( 'Menu', 'planweb' ) . '</span></button>';
	$html .= '<ul class="planweb-topnav__list" id="planweb-topnav-menu">';
	foreach ( $tree as $item ) {
		$key   = (string) $item['key'];
		$on    = $key === $tab;
		$html .= '<li' . ( 'more' === $key ? ' class="planweb-topnav__promo"' : '' ) . '><a class="planweb-topnav__link' . ( $on ? ' is-current' : '' ) . '" href="' . esc_url( (string) $item['url'] ) . '"' . ( $on ? ' aria-current="page"' : '' ) . '>' . planweb_label( planweb_tab_icon( $key ), (string) $item['label'] ) . '</a></li>';
	}
	$html .= '</ul></nav>';
	return $html;
}

/** The navigation bar, printed in the admin header (the first thing under the WordPress admin bar, above the notices). */
function planweb_ui_bar(): void {
	if ( ! planweb_is_own_screen() ) {
		return;
	}
	$tab = planweb_ui_current();
	if ( '' === $tab || ! ( current_user_can( 'edit_planweb_entries' ) || ( 'more' === $tab && function_exists( 'planweb_more_allowed' ) && planweb_more_allowed() ) ) ) {
		return;
	}
	echo planweb_ui_tab_nav_html( planweb_ui_nav_tree( planweb_ui_tabs( $tab ) ), $tab ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
}
add_action( 'in_admin_header', 'planweb_ui_bar' );

/** PlanWeb's own screens: the shared admin layout loads on them alone. */
function planweb_is_own_screen(): bool {
	$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen
	return '' !== $page && 0 === strpos( $page, 'planweb' );
}
add_filter(
	'admin_body_class',
	function ( $classes ) {
		return planweb_is_own_screen() ? $classes . ' pw-ui' : $classes;
	}
);
add_action(
	'admin_enqueue_scripts',
	function () {
		if ( planweb_is_own_screen() ) {
			wp_enqueue_style( 'planweb-admin-ui', plugins_url( 'assets/admin.css', PLANWEB_FILE ), array(), PLANWEB_VERSION . '-ui6' ); // -ui6: the navigation bar's rules (no version change).
			wp_enqueue_script( 'planweb-ui', plugins_url( 'assets/js/planweb-ui.js', PLANWEB_FILE ), array(), PLANWEB_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
			wp_enqueue_script( 'planweb-nav', plugins_url( 'assets/js/planweb-nav.js', PLANWEB_FILE ), array(), PLANWEB_VERSION . '-ui6', array( 'in_footer' => true, 'strategy' => 'defer' ) );
		}
	}
);

/**
 * The tab title names the screen (WCAG 2.4.2): the Dashboard, the entries and the settings were all "Calendar".
 *
 * @param string $admin_title The title.
 * @param string $title       The menu's page title.
 */
add_filter(
	'admin_title',
	function ( $admin_title, $title ) {
		$screen = planweb_ui_wanted();
		if ( '' === $screen || '' === (string) $title || 0 !== strpos( (string) $admin_title, (string) $title ) ) {
			return $admin_title;
		}
		$names = array(
			'dashboard' => __( 'PlanWeb', 'planweb' ),
			'entries'   => __( 'PlanWeb entries', 'planweb' ),
			'skills'    => __( 'PlanWeb skills', 'planweb' ),
			'settings'  => __( 'PlanWeb settings', 'planweb' ),
		);
		return $names[ $screen ] . substr( (string) $admin_title, strlen( (string) $title ) );
	},
	10,
	2
);
