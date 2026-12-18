<?php
/**
 * PlanWeb's screen: the one admin page (admin.php?page=planweb, admin/menu.php) shows the tab the request asks for
 * (admin/tab-nav.php): Dashboard, Entries, Skills or Settings, or the Calendar for a month, an edit form or a notice.
 * Each tab is drawn by admin/pages/{tab}.php, inside the frame (planweb_page_open(), planweb_page_close()).
 *
 * @package planweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** PlanWeb: the Dashboard, Entries, Skills or Settings, or the Calendar for a month, an edit form or a notice. */
function planweb_screen() {
	if ( ! current_user_can( 'edit_planweb_entries' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'planweb' ), 403 );
	}
	$screen = planweb_ui_wanted();
	if ( '' !== $screen ) {
		if ( ! current_user_can( planweb_ui_cap( $screen ) ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'planweb' ), 403 );
		}
		$labels = array(
			'dashboard' => __( 'Dashboard', 'planweb' ),
			'entries'   => __( 'Entries', 'planweb' ),
			'skills'    => __( 'Skills', 'planweb' ),
			'settings'  => __( 'Settings', 'planweb' ),
		);
		planweb_page_open( $screen, $labels[ $screen ] ?? '' );
		if ( 'skills' === $screen ) {
			planweb_page_skills();
		} elseif ( 'settings' === $screen ) {
			planweb_page_settings();
		} elseif ( 'entries' === $screen ) {
			planweb_page_entries();
		} else {
			planweb_page_dashboard();
		}
		planweb_page_close();
		return;
	}
	planweb_page_calendar();
}
