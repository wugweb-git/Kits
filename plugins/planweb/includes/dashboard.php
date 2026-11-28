<?php
/**
 * The WordPress Dashboard box (replaces Dates' box): the next 7 days, each with its Type and Status, as calendar tiles
 * (owner, 3 Nov 2026: "simple calendar block layout"). Server-rendered, no script; styles in assets/screens.css.
 *
 * @package planweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action(
	'wp_dashboard_setup',
	function () {
		if ( ! planweb_on() || ! current_user_can( 'edit_planweb_entries' ) ) {
			return;
		}
		wp_add_dashboard_widget( 'planweb_next', __( 'PlanWeb: next 7 days', 'planweb' ), 'planweb_dashboard_widget' );
	}
);

/**
 * The box. Only what has value: with nothing planned it is one short line and one button; zero figures get no card.
 */
function planweb_dashboard_widget() {
	// KPI cards from the stored counts (planweb-dashboard.php); a missing or yesterday's count is asked for in the
	// background, never made while the Dashboard loads.
	$counts = get_transient( PLANWEB_COUNTS );
	$ready  = is_array( $counts ) && ( $counts['day'] ?? '' ) === wp_date( 'Y-m-d' );
	$cards  = $ready ? planweb_dash_kpis( $counts, '' !== planweb_feed_key(), 'planweb_url' ) : array();
	if ( ! $ready ) {
		planweb_counts_request();
		echo '<p class="description">' . esc_html__( 'Counting entries in the background; the numbers appear on the next view.', 'planweb' ) . '</p>';
	}
	$today = wp_date( 'Y-m-d' );
	$end   = wp_date( 'Y-m-d', time() + 6 * DAY_IN_SECONDS );
	// One schedule: PlanWeb's entries and the site's own (scheduled posts, missed ones, newsletters), by date and time.
	$site = array_filter( planweb_site_items( $today, $end ), fn( $i ) => 'published' !== $i['status'] && 'sent' !== $i['status'] );
	$next = array_merge( planweb_entries( $today, $end ), $site );
	usort( $next, fn( $a, $b ) => strcmp( $a['date'] . ' ' . ( '' === $a['time'] ? '99:99' : $a['time'] ), $b['date'] . ' ' . ( '' === $b['time'] ? '99:99' : $b['time'] ) ) );
	if ( ! $cards && ! $next ) {
		// Nothing to report: one line, one button.
		$any = $ready && (int) ( $counts['total'] ?? 0 ) > 0;
		if ( $ready ) {
			echo '<p class="planweb-dash-empty">' . esc_html( $any ? __( 'Nothing is due in the next 7 days.', 'planweb' ) : __( 'Nothing is planned yet.', 'planweb' ) ) . '</p>';
		}
		echo '<p class="planweb-dash-actions"><a class="button" href="' . esc_url( $any ? planweb_url() : planweb_url() . '#planweb-form' ) . '">' . esc_html( $any ? __( 'Open the calendar', 'planweb' ) : __( 'Add an entry', 'planweb' ) ) . '</a></p>';
		return;
	}
	if ( $cards ) {
		echo planweb_dash_cards( $cards ); // phpcs:ignore WordPress.Security.EscapeOutput -- the cards escape their parts.
	}
	if ( $next ) {
		echo '<ul class="planweb-tiles">';
		foreach ( array_slice( $next, 0, 10 ) as $e ) {
			$t = strtotime( $e['date'] . ' 12:00:00' );
			echo '<li class="planweb-tile-row' . ( $e['date'] === $today ? ' planweb-tile-row--today' : '' ) . '"><span class="planweb-tile" aria-hidden="true"><span class="planweb-tile-mon">' . esc_html( wp_date( 'M', $t ) ) . '</span><span class="planweb-tile-day">' . esc_html( wp_date( 'j', $t ) ) . '</span></span>'
				. '<span class="planweb-tile-text"><span class="screen-reader-text">' . esc_html( planweb_date_label( $e['date'] ) ) . ': </span><strong>' . esc_html( ( '' !== $e['time'] ? $e['time'] . ' ' : '' ) . $e['title'] ) . '</strong>'
				. '<span class="planweb-tile-meta">' . ( isset( $e['source'] ) ? planweb_site_badges( $e ) : planweb_type_badge( $e['type'] ) . ' ' . planweb_status_badge( $e['status'] ) ) . ' · ' . esc_html( planweb_when( $e['date'] ) ) . '</span></span></li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the badges escape their parts.
		}
		echo '</ul>';
		if ( count( $next ) > 10 ) {
			/* translators: %d: number of further entries. */
			echo '<p>' . esc_html( sprintf( __( 'And %d more.', 'planweb' ), count( $next ) - 10 ) ) . '</p>';
		}
	}
	echo '<p class="planweb-dash-actions"><a class="button" href="' . esc_url( planweb_url() ) . '">' . esc_html__( 'Open the calendar', 'planweb' ) . '</a></p>';
}

/**
 * A site item's marks: its kind (Resource, Newsletter …) and its status, as the entry badges look.
 *
 * @param array $i planweb_site_items() row.
 */
function planweb_site_badges( array $i ): string {
	return '<span class="planweb-type planweb-type--site"><span class="planweb-mark" aria-hidden="true"></span>' . esc_html( $i['typeText'] ) . '</span> <span class="planweb-status planweb-status--' . esc_attr( $i['status'] ) . '">' . esc_html( $i['statusText'] ) . '</span>';
}
