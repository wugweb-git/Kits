<?php
/**
 * DirectoryWeb's WordPress dashboard box: the same counts as DirectoryWeb → Dashboard, read from the stored count
 * (never counted while the dashboard loads). Stat cards come from the plugin's own renderer (directoryweb-dash.php), so the
 * box looks the same with or without Kits Core.
 *
 * @package directoryweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/directoryweb-dash.php';

add_action(
	'wp_dashboard_setup',
	function () {
		if ( ! current_user_can( defined( 'DIRECTORYWEB_CAP' ) ? DIRECTORYWEB_CAP : 'manage_options' ) ) {
			return;
		}
		wp_add_dashboard_widget(
			'directoryweb_dashboard',
			'DirectoryWeb',
			function () {
				$c = get_transient( DIRECTORYWEB_STATS );
				if ( ! is_array( $c ) ) {
					directoryweb_stats_request(); // one background count; this view writes nothing else
					echo '<p class="directoryweb-dash-empty">' . esc_html__( 'Counting. Come back in a minute.', 'directoryweb' ) . '</p>';
					return;
				}
				$s    = (array) ( $c['listings']['status'] ?? array() );
				$cl   = is_array( $c['claims'] ?? null ) ? $c['claims'] : array();
				$b    = (array) ( $c['badges'] ?? array() );
				$pub  = (int) ( $s['publish'] ?? 0 );
				$wait = (int) ( $s['pending'] ?? 0 );
				$clm  = (int) ( $cl['pending'] ?? 0 );
				$rech = (int) ( $b['recheck'] ?? 0 );
				// Only figures with value: a zero gets no card. Each card is the number, its label and one button.
				$rows = array();
				if ( $pub > 0 ) {
					$rows[] = array( 'label' => __( 'Published', 'directoryweb' ), 'value' => number_format_i18n( $pub ), 'button' => array( __( 'See listings', 'directoryweb' ), directoryweb_ui_url( 'listings' ) ) );
				}
				if ( $wait > 0 ) {
					$rows[] = array( 'label' => __( 'Waiting for review', 'directoryweb' ), 'value' => number_format_i18n( $wait ), 'tone' => 'warn', 'button' => array( __( 'Review', 'directoryweb' ), directoryweb_ui_url( 'listings' ) ) );
				}
				if ( $clm > 0 ) {
					$rows[] = array( 'label' => __( 'Claims waiting', 'directoryweb' ), 'value' => number_format_i18n( $clm ), 'tone' => 'warn', 'button' => array( __( 'Review claims', 'directoryweb' ), directoryweb_ui_url( 'claims' ) ) );
				}
				if ( $rech > 0 ) {
					$rows[] = array( 'label' => __( 'Need a re-check', 'directoryweb' ), 'value' => number_format_i18n( $rech ), 'tone' => 'warn', 'button' => array( __( 'Check', 'directoryweb' ), directoryweb_ui_url( 'listings' ) ) );
				}
				if ( ! $rows ) {
					// Nothing to report: one line, one button.
					echo '<p class="directoryweb-dash-empty">' . esc_html__( 'No listings yet.', 'directoryweb' ) . '</p>';
					echo '<p class="directoryweb-dash-actions"><a class="button" href="' . esc_url( admin_url( 'post-new.php?post_type=' . directoryweb_post_type() ) ) . '">' . esc_html__( 'Add a listing', 'directoryweb' ) . '</a></p>';
					return;
				}
				echo directoryweb_dash_cards( $rows ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
				echo '<p class="directoryweb-dash-actions"><a class="button" href="' . esc_url( directoryweb_ui_url( 'dashboard' ) ) . '">' . esc_html__( 'Open DirectoryWeb', 'directoryweb' ) . '</a></p>';
			}
		);
	},
	20
);
