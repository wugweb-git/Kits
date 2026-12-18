<?php
/**
 * DirectoryWeb's WordPress dashboard box, titled with the plugin's name: the same counts as DirectoryWeb → Dashboard, read from the
 * stored count (never counted while the dashboard loads). The figure cards and buttons are the plugin's own components
 * (admin/components.php, and the figure cards in admin/widgets/overview-figures.php), so the box looks the same everywhere.
 *
 * @package directoryweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__, 2 ) . '/includes/core/icons.php';
require_once dirname( __DIR__ ) . '/components.php';
require_once __DIR__ . '/overview-figures.php';

/** The box: one figure card for each count with value (published, waiting, claims, re-checks), or one line when there are none. */
function directoryweb_widget_overview(): void {
	$c = get_transient( DIRECTORYWEB_STATS );
	if ( ! is_array( $c ) ) {
		directoryweb_stats_request(); // one background count; this view writes nothing else
		echo directoryweb_state( 'loading', __( 'Counting', 'directoryweb' ), __( 'Come back in a minute.', 'directoryweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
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
		$rows[] = array( 'label' => __( 'Published', 'directoryweb' ), 'value' => number_format_i18n( $pub ), 'icon' => 'success', 'button' => array( __( 'See listings', 'directoryweb' ), directoryweb_ui_url( 'listings' ) ) );
	}
	if ( $wait > 0 ) {
		$rows[] = array( 'label' => __( 'Waiting for review', 'directoryweb' ), 'value' => number_format_i18n( $wait ), 'tone' => 'warn', 'icon' => 'clock', 'button' => array( __( 'Review', 'directoryweb' ), directoryweb_ui_url( 'listings' ) ) );
	}
	if ( $clm > 0 ) {
		$rows[] = array( 'label' => __( 'Claims waiting', 'directoryweb' ), 'value' => number_format_i18n( $clm ), 'tone' => 'warn', 'icon' => 'shield-check', 'button' => array( __( 'Review claims', 'directoryweb' ), directoryweb_ui_url( 'claims' ) ) );
	}
	if ( $rech > 0 ) {
		$rows[] = array( 'label' => __( 'Need a re-check', 'directoryweb' ), 'value' => number_format_i18n( $rech ), 'tone' => 'warn', 'icon' => 'refresh', 'button' => array( __( 'Check', 'directoryweb' ), directoryweb_ui_url( 'listings' ) ) );
	}
	if ( ! $rows ) {
		// Nothing to report: one line, one button.
		echo directoryweb_state( 'empty', __( 'No listings yet', 'directoryweb' ), __( 'Add the first listing to start the directory.', 'directoryweb' ), directoryweb_btn( __( 'Add a listing', 'directoryweb' ), 'add', array( 'href' => admin_url( 'post-new.php?post_type=' . directoryweb_post_type() ), 'variant' => 'primary', 'size' => 'sm' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		return;
	}
	echo directoryweb_dash_cards( $rows ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
	echo '<p class="directoryweb-actions">' . directoryweb_btn( __( 'Open DirectoryWeb', 'directoryweb' ), 'external-link', array( 'href' => directoryweb_ui_url( 'dashboard' ), 'size' => 'sm' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
}

add_action(
	'wp_dashboard_setup',
	function () {
		if ( ! current_user_can( defined( 'DIRECTORYWEB_CAP' ) ? DIRECTORYWEB_CAP : 'manage_options' ) ) {
			return;
		}
		wp_add_dashboard_widget( DIRECTORYWEB_DASH_BOX, __( 'DirectoryWeb', 'directoryweb' ), 'directoryweb_widget_overview' );
	},
	20
);
