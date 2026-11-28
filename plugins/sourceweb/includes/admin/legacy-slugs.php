<?php
/**
 * The screens' old addresses. Until 28 Nov 2026 SourceWeb's screens had the slugs of the Animal Writes plugin it grew
 * from: admin.php?page=aw-sourcing-menu (the Dashboard) and admin.php?page=aw-sourcing (the Sourcing page and its
 * tabs). They are sourceweb and sourceweb-sourcing now; a bookmark, an e-mailed alert or a Plugins-screen link of
 * before opens the same screen at the new address, with every other query argument kept (tab, edit, view, …). The
 * destination checks the capability, so nobody gets in who could not before.
 *
 * To review and Enrichment review followed on 28 Nov 2026: aw-review and aw-enrich-review are sourceweb-review and
 * sourceweb-enrich-review.
 *
 * @package sourceweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'sourceweb_legacy_page_map' ) ) {
	/**
	 * The old page slug => the new one.
	 *
	 * @return array<string,string>
	 */
	function sourceweb_legacy_page_map(): array {
		return array(
			'aw-sourcing-menu' => 'sourceweb',
			'aw-sourcing'      => 'sourceweb-sourcing',
			'aw-review'        => 'sourceweb-review',
			'aw-enrich-review' => 'sourceweb-enrich-review',
		);
	}
}

if ( ! function_exists( 'sourceweb_legacy_redirect_url' ) ) {
	/**
	 * Where an old address goes: the same query with the page slug swapped, or '' when the page is not an old slug.
	 * Pure: no WordPress, so a test can run it.
	 *
	 * @param array  $get  The request's query arguments, already unslashed.
	 * @param string $base The admin.php address.
	 * @return string The new address, or ''.
	 */
	function sourceweb_legacy_redirect_url( array $get, string $base ): string {
		$page = isset( $get['page'] ) && is_scalar( $get['page'] ) ? strtolower( preg_replace( '/[^a-zA-Z0-9_-]/', '', (string) $get['page'] ) ) : '';
		$map  = sourceweb_legacy_page_map();
		if ( '' === $page || ! isset( $map[ $page ] ) ) {
			return '';
		}
		$get['page'] = $map[ $page ];
		return $base . '?' . http_build_query( $get, '', '&', PHP_QUERY_RFC3986 );
	}
}

if ( ! function_exists( 'sourceweb_legacy_redirect' ) ) {
	/**
	 * Send an old address to the new one (GET only, before any output; admin_init runs ahead of the page's own checks).
	 */
	function sourceweb_legacy_redirect(): void {
		global $pagenow;
		// phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- a GET redirect, nothing saved; the page value is cleaned in sourceweb_legacy_redirect_url() and the rest is only passed on.
		if ( 'admin.php' !== $pagenow || 'GET' !== strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) || ! isset( $_GET['page'] ) ) {
			return;
		}
		$url = sourceweb_legacy_redirect_url( (array) wp_unslash( $_GET ), admin_url( 'admin.php' ) );
		// phpcs:enable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( '' !== $url ) {
			wp_safe_redirect( $url, 301 );
			exit;
		}
	}
	add_action( 'admin_init', 'sourceweb_legacy_redirect', 1 );
	add_action( 'admin_page_access_denied', 'sourceweb_legacy_redirect', 1 ); // WordPress checks page access before admin_init: an old slug is denied first, so catch it here too
}
