<?php
/**
 * Overview → setup section.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Overview box: what is not set up yet (the Google Alerts feeds), and where to set it. */
function insightweb_section_overview_setup(): void {
	/* translators: %s: the site's name. */
	echo '<p>' . esc_html( sprintf( __( 'Google Alerts feeds are not set, so mentions of %s on the web are not read. Create an alert at google.com/alerts, choose Deliver to: RSS feed, and paste the feed address under Settings → Connections. This box goes once a feed is set.', 'insightweb' ), get_bloginfo( 'name' ) ) ) . '</p>';
	if ( current_user_can( 'manage_options' ) ) {
		echo '<p class="insightweb-actions">' . insightweb_btn( __( 'Settings → Connections', 'insightweb' ), 'key', array( 'href' => add_query_arg( 'section', 'connections', insightweb_si_url( 'settings' ) ) . '#iw-keys' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
}
