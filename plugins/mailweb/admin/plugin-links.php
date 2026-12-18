<?php
/**
 * The links under MailWeb's name on the Plugins screen: Inbox, Dashboard and Settings.
 *
 * @package mailweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Plugins screen: Inbox, Dashboard and Settings under the plugin's name.
add_filter(
	'plugin_action_links_' . plugin_basename( MAILWEB_DIR . 'mailweb.php' ),
	function ( $links ) {
		$own = array(
			'<a href="' . esc_url( admin_url( 'admin.php?page=mailweb' ) ) . '">' . esc_html__( 'Inbox', 'mailweb' ) . '</a>',
			'<a href="' . esc_url( admin_url( 'admin.php?page=mailweb-overview' ) ) . '">' . esc_html__( 'Dashboard', 'mailweb' ) . '</a>',
		);
		if ( current_user_can( 'manage_options' ) ) {
			$own[] = '<a href="' . esc_url( mailweb_settings_url() ) . '">' . esc_html__( 'Settings', 'mailweb' ) . '</a>';
		}
		return array_merge( $own, (array) $links );
	}
);
