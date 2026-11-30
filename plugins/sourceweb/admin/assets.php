<?php
/**
 * The admin stylesheet and script, loaded on SourceWeb's own screens only.
 *
 * @package sourceweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** SourceWeb's own screens: the shared admin layout loads on them alone. */
function sourceweb_is_own_screen(): bool {
	$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen
	return '' !== $page && 0 === strpos( $page, 'sourceweb' );
}
add_filter(
	'admin_body_class',
	function ( $classes ) {
		return sourceweb_is_own_screen() ? $classes . ' pw-ui' : $classes;
	}
);
add_action(
	'admin_enqueue_scripts',
	function () {
		if ( sourceweb_is_own_screen() ) {
			wp_enqueue_style( 'sourceweb-admin-ui', plugins_url( 'assets/admin.css', SOURCEWEB_FILE ), array(), SOURCEWEB_VERSION . '-ui3' );
			wp_enqueue_script( 'sourceweb-ui', plugins_url( 'assets/js/sourceweb-ui.js', SOURCEWEB_FILE ), array(), SOURCEWEB_VERSION . '-ui3', array( 'in_footer' => true, 'strategy' => 'defer' ) );
		}
	}
);
