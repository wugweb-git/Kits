<?php
/**
 * The screens' old addresses. Until 28 Nov 2026 DirectoryWeb's Claims screen had the slug of the Animal Writes plugin it grew from
 * (edit.php?post_type=aw_listing&page=aw-claims). It is directoryweb-claims now; a bookmark, an e-mailed link or a menu link of before opens the same screen at
 * the new address, with every other query argument kept (post_type, entry, done). The destination checks the capability, so nobody
 * gets in who could not before.
 *
 * @package directoryweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'directoryweb_legacy_page_map' ) ) {
	/**
	 * The old page slug => the new one.
	 *
	 * @return array<string,string>
	 */
	function directoryweb_legacy_page_map(): array {
		return array(
			'aw-claims' => 'directoryweb-claims',
		);
	}
}

if ( ! function_exists( 'directoryweb_legacy_redirect_url' ) ) {
	/**
	 * Where an old address goes: the same query with the page slug swapped, or '' when the page is not an old slug.
	 * Pure: no WordPress, so a test can run it.
	 *
	 * @param array  $get  The request's query arguments, already unslashed.
	 * @param string $base The address of the admin file asked for (admin.php or edit.php).
	 * @return string The new address, or ''.
	 */
	function directoryweb_legacy_redirect_url( array $get, string $base ): string {
		$page = isset( $get['page'] ) && is_scalar( $get['page'] ) ? strtolower( preg_replace( '/[^a-zA-Z0-9_-]/', '', (string) $get['page'] ) ) : '';
		$map  = directoryweb_legacy_page_map();
		if ( '' === $page || ! isset( $map[ $page ] ) ) {
			return '';
		}
		$get['page'] = $map[ $page ];
		return $base . '?' . http_build_query( $get, '', '&', PHP_QUERY_RFC3986 );
	}
}

if ( ! function_exists( 'directoryweb_legacy_redirect' ) ) {
	/**
	 * Send an old address to the new one (GET only, before any output; admin_init runs ahead of the page's own checks).
	 */
	function directoryweb_legacy_redirect(): void {
		global $pagenow;
		// phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- a GET redirect, nothing saved; the page value is cleaned in directoryweb_legacy_redirect_url() and the rest is only passed on.
		if ( ! in_array( $pagenow, array( 'admin.php', 'edit.php' ), true ) || 'GET' !== strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) || ! isset( $_GET['page'] ) ) {
			return;
		}
		$url = directoryweb_legacy_redirect_url( (array) wp_unslash( $_GET ), admin_url( $pagenow ) );
		// phpcs:enable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( '' !== $url ) {
			wp_safe_redirect( $url, 301 );
			exit;
		}
	}
	add_action( 'admin_init', 'directoryweb_legacy_redirect', 1 );
	add_action( 'admin_page_access_denied', 'directoryweb_legacy_redirect', 1 ); // WordPress checks page access before admin_init: an old slug is denied first, so catch it here too
}
