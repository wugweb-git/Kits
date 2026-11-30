<?php
/**
 * PlanWeb → Dashboard (admin.php?page=planweb): what is coming up in the next 60 days, and the add form (the list is
 * planweb_section_entries_list(), admin/pages/entries.php). Inside the frame (admin/screen.php).
 *
 * @package planweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** PlanWeb → Dashboard: the next 60 days and the add form. */
function planweb_page_dashboard() {
	planweb_section_entries_list( 'dashboard' );
}
