<?php
/**
 * SourceWeb's own basics: the capability, the publisher and relevance option names, host and publisher helpers and
 * the sourced post types. Each stays behind function_exists / defined. Loaded first by sourceweb.php, because other
 * plugins call sourceweb_host() and sourceweb_publishers().
 *
 * @package sourceweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

defined( 'SOURCEWEB_PUB_OPTION' ) || define( 'SOURCEWEB_PUB_OPTION', 'sourceweb_publishers' );
defined( 'SOURCEWEB_REL_OPTION' ) || define( 'SOURCEWEB_REL_OPTION', 'sourceweb_relevance' );
defined( 'SOURCEWEB_SRC_CAP' ) || define( 'SOURCEWEB_SRC_CAP', 'manage_options' );

if ( ! function_exists( 'sourceweb_sourced_types' ) ) {
	/** Post types fed by sources (news-like). Sites set them with the sourceweb_sourced_post_types filter. */
	function sourceweb_sourced_types() {
		return (array) apply_filters( 'sourceweb_sourced_post_types', array( 'post' ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- a hook of WordPress core or another plugin
	}
}

if ( ! function_exists( 'sourceweb_host' ) ) {
	/**
	 * Normalised host of a URL (lowercase, no www.).
	 *
	 * @param string $url URL.
	 */
	function sourceweb_host( $url ) {
		$h = strtolower( (string) wp_parse_url( (string) $url, PHP_URL_HOST ) );
		if ( '' === $h && preg_match( '#^([a-z0-9-]+\.)+[a-z]{2,}(/|$)#i', (string) $url ) ) {
			$h = strtolower( (string) wp_parse_url( 'https://' . (string) $url, PHP_URL_HOST ) );
		}
		return preg_replace( '/^www\./', '', $h );
	}
}

if ( ! function_exists( 'sourceweb_publishers' ) ) {
	/** Publisher records: host => [status, name, count, first, last]. */
	function sourceweb_publishers() {
		$p = get_option( SOURCEWEB_PUB_OPTION );
		return is_array( $p ) ? $p : array();
	}
}
