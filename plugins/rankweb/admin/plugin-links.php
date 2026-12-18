<?php
/**
 * The Plugins screen: Overview and FAQ links in RankWeb's row.
 *
 * @package rankweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Plugins screen: Overview and FAQ under the plugin's name (Search Insights is under InsightWeb's).
$rankweb_main_file = defined( 'RANKWEB_FILE' ) ? RANKWEB_FILE : ( file_exists( RANKWEB_DIR . 'rankweb.php' ) ? RANKWEB_DIR . 'rankweb.php' : RANKWEB_DIR . 'rankweb.php' );
add_filter(
	'plugin_action_links_' . plugin_basename( $rankweb_main_file ),
	function ( $links ) {
		$own = array(
			'<a href="' . esc_url( add_query_arg( 'page', RANKWEB_SEO_MENU, admin_url( 'admin.php' ) ) ) . '">Overview</a>',
			'<a href="' . esc_url( add_query_arg( 'page', 'rankweb-faq', admin_url( 'admin.php' ) ) ) . '">FAQ</a>',
		);
		return array_merge( $own, (array) $links );
	}
);
