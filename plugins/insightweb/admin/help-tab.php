<?php
/**
 * InsightWeb: an "About InsightWeb" Help tab and a sidebar on InsightWeb's own screens (WP_Screen::add_help_tab).
 * Screens that have their own help keep it; this tab sits beside it.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'current_screen', 'insightweb_si_help_tab' );

/**
 * Add the tab when the open admin page is one of InsightWeb's.
 *
 * @param WP_Screen $screen The screen.
 */
function insightweb_si_help_tab( $screen ) {
	$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen is open; nothing is saved.
	if ( '' === $page || ! is_object( $screen ) ) {
		return;
	}
	$ours = in_array( $page, array(  ), true );
	foreach ( array( 'insightweb' ) as $start ) {
		$ours = $ours || 0 === strpos( $page, $start );
	}
	if ( ! $ours ) {
		return;
	}
	$screens = array(
		__( 'Overview', 'insightweb' )        => __( 'the site at a glance, connection health and scheduled jobs', 'insightweb' ),
		__( 'Recommendations', 'insightweb' ) => __( 'prioritised issues and opportunities with an inline detail inspector', 'insightweb' ),
		__( 'Keywords', 'insightweb' )        => __( 'every search the site showed for, with its role, topic and evidence drawer', 'insightweb' ),
		__( 'Pages', 'insightweb' )           => __( 'page performance, PageSpeed history, indexing and AI search signals', 'insightweb' ),
		__( 'Backlinks', 'insightweb' )       => __( 'referring domains and links pointing to the site', 'insightweb' ),
		__( 'Trending', 'insightweb' )        => __( 'rising searches and market demand signals', 'insightweb' ),
		__( 'Ads', 'insightweb' )             => __( 'paid channels, AdSense, metered AI spend, AI observability and Meta organic clicks', 'insightweb' ),
		__( 'Clarity', 'insightweb' )         => __( 'Microsoft Clarity site totals, behaviour tags and event integrations', 'insightweb' ),
		__( 'Server', 'insightweb' )          => __( 'crawler access, Bing crawl health and server diagnostics', 'insightweb' ),
		__( 'Settings', 'insightweb' )        => __( 'connections, API keys, schedules, imports and data controls', 'insightweb' ),
	);
	$list = '';
	foreach ( $screens as $label => $what ) {
		$list .= '<li><strong>' . esc_html( $label ) . '</strong>: ' . esc_html( $what ) . '</li>';
	}
	$screen->add_help_tab(
		array(
			'id'       => 'insightweb-about',
			/* translators: %s: plugin name. */
			'title'    => sprintf( __( 'About %s', 'insightweb' ), 'InsightWeb' ),
			'content'  => '<p>' . esc_html__( 'Search Console, GA4, Clarity, PageSpeed, Bing, Ads and AI spend signals in one place, with Recommendations, Keywords, Pages, Backlinks and Trending. It reads these services; it changes nothing on them.', 'insightweb' ) . '</p><ul>' . $list . '</ul>',
			'priority' => 5,
		)
	);
	$data = function_exists( 'get_file_data' ) ? get_file_data( INSIGHTWEB_DIR . 'insightweb.php', array( 'Version' => 'Version' ) ) : array();
	$vendor_url = (string) apply_filters( 'insightweb_vendor_url', 'https://wugweb.com' );
	$screen->set_help_sidebar(
		'<p><strong>InsightWeb</strong>' . ( empty( $data['Version'] ) ? '' : ' ' . esc_html( $data['Version'] ) ) . '</p>'
		. '<p><a href="' . esc_url( admin_url( 'plugins.php' ) ) . '">' . esc_html__( 'Plugins', 'insightweb' ) . '</a></p>'
		. '<p><a href="' . esc_url( $vendor_url ) . '" target="_blank" rel="noopener noreferrer">Wugweb<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'insightweb' ) . '</span></a></p>'
	);
}
