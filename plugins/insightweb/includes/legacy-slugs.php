<?php
/**
 * The screen's old address. Until 28 Nov 2026 InsightWeb's screen had the slug of the Animal Writes plugin it grew
 * from (admin.php?page=aw-search-insights). It is insightweb now; a bookmark or an e-mailed link of before opens the
 * same screen at the new address, with every other query argument kept. The destination checks the capability.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'insightweb_legacy_page_map' ) ) {
	/**
	 * The old page slug => the new one.
	 *
	 * @return array<string,string>
	 */
	function insightweb_legacy_page_map(): array {
		return array(
			'aw-search-insights' => 'insightweb',
		);
	}
}

if ( ! function_exists( 'insightweb_legacy_redirect_url' ) ) {
	/**
	 * Where an old address goes: the same query with the page slug swapped, or '' when the page is not an old slug.
	 * Pure: no WordPress, so a test can run it.
	 *
	 * @param array  $get  The request's query arguments, already unslashed.
	 * @param string $base The admin.php address.
	 * @return string The new address, or ''.
	 */
	function insightweb_legacy_redirect_url( array $get, string $base ): string {
		$page = isset( $get['page'] ) && is_scalar( $get['page'] ) ? strtolower( preg_replace( '/[^a-zA-Z0-9_-]/', '', (string) $get['page'] ) ) : '';
		$map  = insightweb_legacy_page_map();
		if ( '' === $page || ! isset( $map[ $page ] ) ) {
			return '';
		}
		$get['page'] = $map[ $page ];
		return $base . '?' . http_build_query( $get, '', '&', PHP_QUERY_RFC3986 );
	}
}

if ( ! function_exists( 'insightweb_legacy_redirect' ) ) {
	/**
	 * Send an old address to the new one (GET only, before any output; admin_init runs ahead of the page's own checks).
	 */
	function insightweb_legacy_redirect(): void {
		global $pagenow;
		// phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- a GET redirect, nothing saved; the page value is cleaned in insightweb_legacy_redirect_url() and the rest is only passed on.
		if ( 'admin.php' !== $pagenow || 'GET' !== strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) || ! isset( $_GET['page'] ) ) {
			return;
		}
		$url = insightweb_legacy_redirect_url( (array) wp_unslash( $_GET ), admin_url( 'admin.php' ) );
		// phpcs:enable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( '' !== $url ) {
			wp_safe_redirect( $url, 301 );
			exit;
		}
	}
	add_action( 'admin_init', 'insightweb_legacy_redirect', 1 );
	add_action( 'admin_page_access_denied', 'insightweb_legacy_redirect', 1 ); // WordPress checks page access before admin_init: an old slug is denied first, so catch it here too
}
