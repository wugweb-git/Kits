<?php
/**
 * PlanWeb → Entries (admin.php?page=planweb&tab=entries): the entries of the last 30 days and the next year, and the
 * add form; the same list draws the Dashboard's "Coming up" (admin/pages/dashboard.php). Drawn with WordPress's own
 * admin markup inside the frame (admin/screen.php).
 *
 * @package planweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Dashboard and Entries: what is coming up (Dashboard: the next 60 days; Entries: the last 30 days and the next year)
 * and the add form. Core markup only.
 *
 * @param string $screen 'dashboard' or 'entries'.
 */
function planweb_section_entries_list( string $screen ) {
	echo '<p class="planweb-help">' . esc_html__( 'Nothing on this calendar is posted to any social network: it is the team\'s plan.', 'planweb' ) . '</p>';
	$today = wp_date( 'Y-m-d' );
	if ( 'entries' === $screen ) {
		$from  = wp_date( 'Y-m-d', time() - 30 * DAY_IN_SECONDS );
		$to    = wp_date( 'Y-m-d', time() + 365 * DAY_IN_SECONDS );
		$title = __( 'Entries (the last 30 days and the next year)', 'planweb' );
	} else {
		$from  = $today;
		$to    = wp_date( 'Y-m-d', time() + 60 * DAY_IN_SECONDS );
		$title = __( 'Coming up (next 60 days)', 'planweb' );
	}
	$entries = planweb_entries( $from, $to );
	echo planweb_h( 2, $title, 'entries' === $screen ? 'list' : 'calendar' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	if ( ! $entries ) {
		echo planweb_state( 'empty', __( 'Nothing here yet', 'planweb' ), __( 'Add an entry below.', 'planweb' ), planweb_btn( __( 'Add an entry', 'planweb' ), 'add', array( 'href' => '#planweb-form', 'variant' => 'primary' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	} else {
		$rows = array();
		foreach ( $entries as $e ) {
			$href   = planweb_url(
				array(
					'm'    => substr( $e['date'], 0, 7 ),
					'edit' => $e['id'],
				)
			) . '#planweb-form';
			$rows[] = array(
				'date'   => esc_html( planweb_date_label( $e['date'] ) . ( '' !== $e['time'] ? ' ' . $e['time'] : '' ) ) . '<span class="planweb-when">' . esc_html( planweb_when( $e['date'] ) ) . '</span>',
				'entry'  => '<a href="' . esc_url( $href ) . '">' . esc_html( $e['title'] ) . '</a>',
				'type'   => planweb_type_badge( $e['type'] ),
				'status' => planweb_status_badge( $e['status'] ),
				'edit'   => planweb_ibtn( 'pen-line', sprintf( /* translators: %s: entry title. */ __( 'Edit %s', 'planweb' ), $e['title'] ), array( 'href' => $href, 'variant' => 'outline', 'size' => 'sm' ) ),
			);
		}
		planweb_simple_table(
			'planweb-entries',
			array(
				'date'   => __( 'Date', 'planweb' ),
				'entry'  => __( 'Entry', 'planweb' ),
				'type'   => __( 'Type', 'planweb' ),
				'status' => __( 'Status', 'planweb' ),
				'edit'   => __( 'Edit', 'planweb' ),
			),
			$rows,
			array(
				'primary' => 'entry',
				'foot'    => false,
				'caption' => $title,
			)
		);
	}
	echo '<p class="planweb-actions">' . planweb_btn( __( 'Open the month calendar', 'planweb' ), 'calendar', array( 'href' => planweb_url( array( 'm' => wp_date( 'Y-m' ) ) ) ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	planweb_section_calendar_form( null, wp_date( 'Y-m' ) ); // Nonce, capability check and escaping are in the form and its admin-post handler.
}

/** PlanWeb → Entries: the last 30 days and the next year, and the add form. */
function planweb_page_entries() {
	planweb_section_entries_list( 'entries' );
}
