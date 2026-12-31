<?php
/**
 * Overview → Rising this week section.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Overview box: the ten fastest-rising terms seen in the last 7 days (not dismissed), with what to do. */
function insightweb_section_overview_rising_week(): void {
	$rows = insightweb_si_rising_top( 10 );
	if ( ! $rows ) {
		echo '<p>' . esc_html__( 'No trending terms in the last 7 days.', 'insightweb' ) . '</p>';
		return;
	}
	$all = insightweb_si_rising_sources();
	echo '<table class="widefat fixed striped"><thead><tr><th scope="col">' . esc_html__( 'Term', 'insightweb' ) . '</th><th scope="col">' . esc_html__( 'Growth', 'insightweb' ) . '</th><th scope="col">' . esc_html__( 'Sources', 'insightweb' ) . '</th><th scope="col">' . esc_html__( 'Our page', 'insightweb' ) . '</th><th scope="col">' . esc_html__( 'Suggested action', 'insightweb' ) . '</th></tr></thead><tbody>';
	foreach ( $rows as $r ) {
		$src = array();
		foreach ( array_filter( explode( ',', (string) $r['sources'] ) ) as $s ) {
			$src[] = (string) ( $all[ $s ]['label'] ?? $s );
		}
		if ( null === $r['growth'] ) {
			$growth = insightweb_missing( 'not_yet' );
		} elseif ( (float) $r['growth'] <= 0 ) {
			$growth = insightweb_missing( 'no_rise' ); // the one dash kept, said for screen readers (owner's ruling)
		} else {
			/* translators: %s: times the usual level, such as 2.6. */
			$growth = esc_html( sprintf( __( '×%s', 'insightweb' ), number_format_i18n( (float) $r['growth'], 1 ) ) );
		}
		// The page and the action belong to the linked keyword when there is one; the note says which (observations, item 1).
		$v    = insightweb_si_rising_keyword_view( $r, (string) ( $r['kw_label'] ?? '' ) );
		$page = (string) $v['page'];
		$page_cell   = ( '' !== $page && '/' === $page[0] ? '<a href="' . esc_url( home_url( $page ) ) . '">' . esc_html( $page ) . '</a>' : insightweb_missing( 'none' ) ) . '<br><span class="description">' . esc_html( $v['page_note'] ) . '</span>';
		$action_cell = esc_html( insightweb_si_actions()[ (string) $r['action'] ] ?? insightweb_missing( 'not_applicable' ) ) . '<br><span class="description">' . esc_html( $v['action_note'] ) . '</span>';
		echo '<tr><td>' . esc_html( (string) $r['term'] ) . '</td><td>' . $growth . '</td><td>' . esc_html( implode( ', ', $src ) ) . '</td><td>' . $page_cell . '</td><td>' . $action_cell . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- each cell escaped where built.
	}
	echo '</tbody></table>';
	echo '<p><a href="' . esc_url( insightweb_si_url( 'rising' ) ) . '">' . esc_html__( 'All trending terms', 'insightweb' ) . '</a></p>';
}
