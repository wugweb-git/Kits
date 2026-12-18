<?php
/**
 * Links under SourceWeb on the Plugins screen.
 *
 * @package sourceweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Plugins screen: Overview and Settings under the plugin's name (when SourceWeb is listed there as its own plugin).
$sourceweb_main_file = SOURCEWEB_FILE;
add_filter(
	'plugin_action_links_' . plugin_basename( $sourceweb_main_file ),
	function ( $links ) {
		$own = array();
		foreach ( sourceweb_src_action_link_paths() as $label => $path ) {
			$own[] = '<a href="' . esc_url( admin_url( $path ) ) . '">' . esc_html( $label ) . '</a>';
		}
		return array_merge( $own, (array) $links );
	}
);
