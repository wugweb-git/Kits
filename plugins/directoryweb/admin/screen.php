<?php
/**
 * DirectoryWeb's screen: which page a request draws, and the notice in its place when a page cannot be drawn. The
 * frame itself (header, tab strip) is admin/header.php, admin/tab-nav.php and admin/components.php
 * (directoryweb_screen_open() / directoryweb_screen_close()); each page is a file in admin/pages/.
 *
 * One claim (&entry=) and the notice after a review (&done=) are server-rendered on the Claims address
 * (admin/pages/claims.php). Every screen is a plain server-rendered WordPress screen, fed by the same data as the
 * directoryweb/v1 routes (includes/rest/routes.php).
 *
 * @package directoryweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Draw the new screen in place of the current one, when it is ready. The page callbacks call this first.
 *
 * @param string $screen 'dashboard', 'claims', 'listings' or 'settings'.
 * @return bool True when the new screen was drawn.
 */
function directoryweb_ui_page( string $screen ): bool {
	return false; // every screen is a native WordPress screen (standalone-screens.php).
}

/**
 * The page: the plain screen for the five that have one, else a notice.
 *
 * @param string $title  Heading.
 * @param string $screen types, schema, forms, transfer or claims; empty for none.
 */
function directoryweb_missing_page( string $title, string $screen = '' ): void {
	if ( '' !== $screen && function_exists( 'directoryweb_native_screens' ) && isset( directoryweb_native_screens()[ $screen ] ) ) {
		directoryweb_native_screen( $screen ); // plain WordPress screen
		return;
	}
	if ( 'claims' === $screen && function_exists( 'directoryweb_section_claims_list' ) ) {
		directoryweb_section_claims_list();
		return;
	}
	directoryweb_screen_open();
	echo directoryweb_h( 2, $title ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo directoryweb_state( 'error', __( 'This screen is not available right now.', 'directoryweb' ), __( 'Reload the page. If it stays, deactivate and activate DirectoryWeb again.', 'directoryweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	directoryweb_screen_close();
}
