<?php
/**
 * DirectoryWeb's tab bar (moved from directoryweb-ui.php, 30 Nov 2026).
 *
 * @package directoryweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The plugin's tab bar, one row: Dashboard, Listings, Setup, Claims, Import / Export, Skills and Settings, then More from Kits, always
 * last (more-from-kits.php). Setup holds Listing Types, Schema & Fields, Form Integrations and Place intros: they show as a
 * row of buttons under the tab bar while one of them is open (directoryweb-components.php).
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
