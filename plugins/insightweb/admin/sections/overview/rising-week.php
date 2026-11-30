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
		echo '<p>' . esc_html__( 'No rising terms in the last 7 days.', 'insightweb' ) . '</p>';
		return;
	}
	$all = insightweb_si_rising_sources();
	echo '<table class="widefat fixed striped"><thead><tr><th scope="col">' . esc_html__( 'Term', 'insightweb' ) . '</th><th scope="col">' . esc_html__( 'Growth', 'insightweb' ) . '</th><th scope="col">' . esc_html__( 'Sources', 'insightweb' ) . '</th><th scope="col">' . esc_html__( 'Our page', 'insightweb' ) . '</th><th scope="col">' . esc_html__( 'Suggested action', 'insightweb' ) . '</th></tr></thead><tbody>';
	foreach ( $rows as $r ) {
		$src = array();
		foreach ( array_filter( explode( ',', (string) $r['sources'] ) ) as $s ) {
			$src[] = (string) ( $all[ $s ]['label'] ?? $s );
		}
		/* translators: %s: times the usual level, such as 2.6. */
		$growth = null === $r['growth'] ? '–' : sprintf( __( '×%s', 'insightweb' ), number_format_i18n( (float) $r['growth'], 1 ) );
		$page   = (string) $r['page'];
		echo '<tr><td>' . esc_html( (string) $r['term'] ) . '</td><td>' . esc_html( $growth ) . '</td><td>' . esc_html( implode( ', ', $src ) ) . '</td><td>' . ( '' !== $page && '/' === $page[0] ? '<a href="' . esc_url( home_url( $page ) ) . '">' . esc_html( $page ) . '</a>' : '–' ) . '</td><td>' . esc_html( insightweb_si_actions()[ (string) $r['action'] ] ?? '–' ) . '</td></tr>';
	}
	echo '</tbody></table>';
	echo '<p><a href="' . esc_url( insightweb_si_url( 'rising' ) ) . '">' . esc_html__( 'All rising terms', 'insightweb' ) . '</a></p>';
}
