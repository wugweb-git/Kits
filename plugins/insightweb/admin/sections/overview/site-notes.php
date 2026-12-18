<?php
/**
 * Overview → Site notes section (the notes are saved in includes/functions/site-notes.php).
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Overview box: the notes and the form to add one. */
function insightweb_section_overview_site_notes(): void {
	$notes = insightweb_si_site_notes();
	echo '<div id="iw-notes">';
	if ( $notes ) {
		echo '<ul class="insightweb-rows">';
		foreach ( array_slice( $notes, 0, 20 ) as $n ) {
			echo '<li class="insightweb-row"><div class="insightweb-row__main"><strong>' . esc_html( wp_date( get_option( 'date_format' ), strtotime( $n['d'] . ' 12:00:00' ) ) ) . '</strong> ' . esc_html( $n['txt'] ) . ( ! empty( $n['auto'] ) ? ' <span class="description">' . esc_html__( '(added by InsightWeb)', 'insightweb' ) . '</span>' : '' ) . '</div>';
			if ( current_user_can( insightweb_si_cap() ) ) {
				echo '<div class="insightweb-row__actions"><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
				wp_nonce_field( 'insightweb_site_note' );
				echo '<input type="hidden" name="action" value="insightweb_site_note"><button type="submit" class="button-link" name="remove" value="' . esc_attr( $n['d'] . '|' . $n['key'] . ( ! empty( $n['auto'] ) ? '|auto' : '' ) ) . '">' . esc_html__( 'Remove', 'insightweb' ) . '</button></form></div>';
			}
			echo '</li>';
		}
		echo '</ul>';
	} else {
		echo '<p>' . esc_html__( 'Note the day something changed on the site (a consent banner, a new menu, a redesign) to read the figures against it. Notes show on the chart above.', 'insightweb' ) . '</p>';
	}
	if ( current_user_can( insightweb_si_cap() ) ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="insightweb-actions">';
		wp_nonce_field( 'insightweb_site_note' );
		echo '<input type="hidden" name="action" value="insightweb_site_note">';
		echo '<label>' . esc_html__( 'Day', 'insightweb' ) . ' <input type="date" name="note_day" class="insightweb-date" required value="' . esc_attr( wp_date( 'Y-m-d' ) ) . '"></label> ';
		echo '<label>' . esc_html__( 'What changed', 'insightweb' ) . ' <input type="text" name="note_text" class="regular-text" maxlength="255" required></label> ';
		echo insightweb_submit( __( 'Add note', 'insightweb' ), 'plus', '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		echo '</form>';
	}
	echo '</div>';
}
