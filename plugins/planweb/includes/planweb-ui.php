<?php
/**
 * PlanWeb's screen addresses, tab bar and the shared admin layout, on the Calendar's own address.
 *
 * Address, screen and capability:
 *   admin.php?page=planweb               Dashboard  edit_planweb_entries
 *   admin.php?page=planweb&tab=entries   Entries    edit_planweb_entries
 *   admin.php?page=planweb&tab=settings  Settings   manage_options
 *
 * A month (m), an edit form (edit) or a notice after a save (done, error) shows the Calendar (admin.php). The three
 * screens are drawn by WordPress (screens.php). The planweb/v1 routes (planweb-rest.php) stay for API clients.
 *
 * @package planweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Which new screen this request asks for: 'dashboard', 'entries', 'settings' or ''.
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
	return in_array( $tab, array( 'entries', 'settings' ), true ) ? $tab : 'dashboard';
}

/**
 * The capability a new screen needs.
 *
 * @param string $screen 'dashboard', 'entries' or 'settings'.
 */
function planweb_ui_cap( string $screen ): string {
	return 'settings' === $screen ? 'manage_options' : 'edit_planweb_entries';
}

/**
 * The address of a new screen.
 *
 * @param string $screen 'dashboard', 'entries' or 'settings'.
 * @param array  $args   More query arguments (the list's filters).
 */
function planweb_ui_url( string $screen, array $args = array() ): string {
	$base = 'dashboard' !== $screen ? array( 'tab' => $screen ) : array();
	return planweb_url( array_merge( $base, $args ) );
}

/**
 * The plugin's tab bar, with More from Kits last (more-from-kits.php).
 *
 * @param string $screen The open screen's slug ('calendar', 'dashboard', 'entries', 'settings'; '' when none is open).
 * @return array [ { slug, label, url, current } ].
 */
function planweb_ui_tabs( string $screen ): array {
	$tabs = array();
	foreach ( array(
		'dashboard' => __( 'Dashboard', 'planweb' ),
		'entries'   => __( 'Entries', 'planweb' ),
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
 * Print the tab bar above a screen.
 *
 * @param string $screen The open screen's slug.
 */
function planweb_ui_tab_bar( string $screen ) {
	echo '<nav class="nav-tab-wrapper" aria-label="' . esc_attr__( 'PlanWeb', 'planweb' ) . '">';
	foreach ( planweb_ui_tabs( $screen ) as $t ) {
		echo '<a class="nav-tab' . ( ! empty( $t['current'] ) ? ' nav-tab-active' : '' ) . '"' . ( ! empty( $t['current'] ) ? ' aria-current="page"' : '' ) . ' href="' . esc_url( (string) $t['url'] ) . '">' . esc_html( (string) $t['label'] ) . '</a>';
	}
	echo '</nav>';
}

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
			wp_enqueue_style( 'planweb-admin-ui', plugins_url( 'assets/admin.css', PLANWEB_FILE ), array(), PLANWEB_VERSION . '-ui2' );
			wp_enqueue_script( 'planweb-ui', plugins_url( 'assets/js/planweb-ui.js', PLANWEB_FILE ), array(), PLANWEB_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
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
			'settings'  => __( 'PlanWeb settings', 'planweb' ),
		);
		return $names[ $screen ] . substr( (string) $admin_title, strlen( (string) $title ) );
	},
	10,
	2
);
