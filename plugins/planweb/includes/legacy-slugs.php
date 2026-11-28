<?php
/**
 * The screens' old addresses. Until 28 Nov 2026 PlanWeb's Dates screen (Kits → Dates) had the slug of the plugin it grew from
 * (admin.php?page=aw-dates&m=2026-11). It is planweb-dates now; a bookmark, an e-mailed link or a menu link of before opens the same screen at
 * the new address, with every other query argument kept (m). The destination checks the capability, so nobody
 * gets in who could not before.
 *
 * @package planweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'planweb_legacy_page_map' ) ) {
	/**
	 * The old page slug => the new one.
	 *
	 * @return array<string,string>
	 */
	function planweb_legacy_page_map(): array {
		return array(
			'aw-dates' => 'planweb-dates',
		);
	}
}

if ( ! function_exists( 'planweb_legacy_redirect_url' ) ) {
	/**
	 * Where an old address goes: the same query with the page slug swapped, or '' when the page is not an old slug.
	 * Pure: no WordPress, so a test can run it.
	 *
	 * @param array  $get  The request's query arguments, already unslashed.
	 * @param string $base The address of the admin file asked for (admin.php).
	 * @return string The new address, or ''.
	 */
	function planweb_legacy_redirect_url( array $get, string $base ): string {
		$page = isset( $get['page'] ) && is_scalar( $get['page'] ) ? strtolower( preg_replace( '/[^a-zA-Z0-9_-]/', '', (string) $get['page'] ) ) : '';
		$map  = planweb_legacy_page_map();
		if ( '' === $page || ! isset( $map[ $page ] ) ) {
			return '';
		}
		$get['page'] = $map[ $page ];
		return $base . '?' . http_build_query( $get, '', '&', PHP_QUERY_RFC3986 );
	}
}

if ( ! function_exists( 'planweb_legacy_redirect' ) ) {
	/**
	 * Send an old address to the new one (GET only, before any output; admin_init runs ahead of the page's own checks).
	 */
	function planweb_legacy_redirect(): void {
		global $pagenow;
		// phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- a GET redirect, nothing saved; the page value is cleaned in planweb_legacy_redirect_url() and the rest is only passed on.
		if ( ! in_array( $pagenow, array( 'admin.php' ), true ) || 'GET' !== strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) || ! isset( $_GET['page'] ) ) {
			return;
		}
		$url = planweb_legacy_redirect_url( (array) wp_unslash( $_GET ), admin_url( $pagenow ) );
		// phpcs:enable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( '' !== $url ) {
			wp_safe_redirect( $url, 301 );
			exit;
		}
	}
	add_action( 'admin_init', 'planweb_legacy_redirect', 1 );
	add_action( 'admin_page_access_denied', 'planweb_legacy_redirect', 1 ); // WordPress checks page access before admin_init: an old slug is denied first, so catch it here too
}
