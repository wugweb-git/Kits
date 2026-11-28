<?php
/**
 * The screens' old addresses. Until 28 Nov 2026 Kits Core's screens had the slugs of the plugin they grew
 * from (admin.php?page=aw-classification, upload.php?page=aw-media-webp, aw-media-duplicates, admin.php?page=aw-modules
 * and aw-dates). They are kits-classification, kits-media-webp, kits-media-duplicates, kits-modules and planweb-dates
 * now; a bookmark, an e-mailed link or a link in a note of before opens the same screen at the new address, with every
 * other query argument kept. The destination checks the capability, so nobody gets in who could not before.
 *
 * A site layer adds its own screens' old slugs through the kits_legacy_page_map filter (a layer's own Reuse pictures and
 * Letter report screens, for instance). The older redirects (kits-docs, aw-site-check and the rest) are
 * kits_admin_redirects in admin-menu.php; they are not repeated here.
 *
 * @package kits-core
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'kits_legacy_page_map' ) ) {
	/**
	 * The old page slug => the new one: Kits Core's own, then a site layer's.
	 *
	 * @return array<string,string>
	 */
	function kits_legacy_page_map(): array {
		$map = array(
			'aw-classification'   => 'kits-classification',
			'aw-media-webp'       => 'kits-media-webp',
			'aw-media-duplicates' => 'kits-media-duplicates',
			'aw-modules'          => 'kits-modules',
			'aw-dates'            => 'planweb-dates',
		);
		if ( function_exists( 'apply_filters' ) ) {
			/**
			 * Filters the old page slugs that redirect to a renamed screen.
			 *
			 * @param array $map Old slug => new slug.
			 */
			$map = (array) apply_filters( 'kits_legacy_page_map', $map );
		}
		return $map;
	}
}

if ( ! function_exists( 'kits_legacy_redirect_url' ) ) {
	/**
	 * Where an old address goes: the same query with the page slug swapped, or '' when the page is not an old slug.
	 * Pure: no WordPress, so a test can run it.
	 *
	 * @param array  $get  The request's query arguments, already unslashed.
	 * @param string $base The address of the admin file asked for (admin.php, upload.php or edit.php).
	 * @return string The new address, or ''.
	 */
	function kits_legacy_redirect_url( array $get, string $base ): string {
		$page = isset( $get['page'] ) && is_scalar( $get['page'] ) ? strtolower( preg_replace( '/[^a-zA-Z0-9_-]/', '', (string) $get['page'] ) ) : '';
		$map  = kits_legacy_page_map();
		if ( '' === $page || ! isset( $map[ $page ] ) ) {
			return '';
		}
		$get['page'] = $map[ $page ];
		return $base . '?' . http_build_query( $get, '', '&', PHP_QUERY_RFC3986 );
	}
}

if ( ! function_exists( 'kits_legacy_redirect' ) ) {
	/**
	 * Send an old address to the new one (GET only, before any output; admin_init runs ahead of the page's own checks).
	 */
	function kits_legacy_redirect(): void {
		global $pagenow;
		// phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- a GET redirect, nothing saved; the page value is cleaned in kits_legacy_redirect_url() and the rest is only passed on.
		if ( ! in_array( $pagenow, array( 'admin.php', 'upload.php', 'edit.php' ), true ) || 'GET' !== strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) || ! isset( $_GET['page'] ) ) {
			return;
		}
		$url = kits_legacy_redirect_url( (array) wp_unslash( $_GET ), admin_url( $pagenow ) );
		// phpcs:enable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( '' !== $url ) {
			wp_safe_redirect( $url, 301 );
			exit;
		}
	}
	add_action( 'admin_init', 'kits_legacy_redirect', 1 );
	add_action( 'admin_page_access_denied', 'kits_legacy_redirect', 1 ); // WordPress checks page access before admin_init: an old slug is denied first, so catch it here too
}
