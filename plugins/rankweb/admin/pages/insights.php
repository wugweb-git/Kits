<?php
/**
 * The Insights tab (admin.php?page=rankweb-insights): the trend of what is missing and the gaps by content type.
 *
 * @package rankweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Insights: the trend of what is missing and where the gaps are by content type. */
function rankweb_page_insights(): void {
	$p     = rankweb_stored_counts();
	$trend = function_exists( 'rankweb_widget_trend' ) ? rankweb_widget_trend( (array) get_option( RANKWEB_HEALTH_LOG, array() ) ) : array();
	echo rankweb_h( 2, __( 'Trend', 'rankweb' ), 'trending-up' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
	if ( $trend ) {
		$points = array();
		foreach ( $trend as $day => $n ) {
			$points[] = array( 'label' => (string) $day, 'value' => (int) $n );
		}
		echo '<div class="rankweb-card">' . rankweb_chart( $points, __( 'Titles, descriptions and keywords missing, per day', 'rankweb' ) ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
	} else {
		echo rankweb_state( 'empty', __( 'No trend yet', 'rankweb' ), __( 'The trend appears after two days of counts.', 'rankweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
	}
	echo rankweb_h( 2, __( 'Gaps by content type', 'rankweb' ), 'bar-chart' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
	$any = false;
	foreach ( (array) ( $p['tiles'] ?? array() ) as $t ) {
		if ( empty( $t['dist'] ) ) {
			continue;
		}
		$any = true;
		$max = 1;
		foreach ( $t['dist'] as $d ) {
			$max = max( $max, (int) $d['value'] );
		}
		echo rankweb_h( 3, (string) $t['label'], rankweb_heading_icon( (string) $t['label'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
		echo '<table class="rankweb-table rankweb-table--two"><thead><tr><th scope="col">' . esc_html__( 'Content type', 'rankweb' ) . '</th><th scope="col">' . esc_html( (string) $t['label'] ) . '</th></tr></thead><tbody>';
		foreach ( $t['dist'] as $d ) {
			echo '<tr><th scope="row">' . esc_html( (string) $d['label'] ) . '</th><td><span class="rankweb-barcell"><span>' . esc_html( number_format_i18n( (int) $d['value'] ) ) . '</span>' . rankweb_progress( 100 * (int) $d['value'] / $max, sprintf( /* translators: 1: content type, 2: count. */ __( '%1$s: %2$s', 'rankweb' ), (string) $d['label'], number_format_i18n( (int) $d['value'] ) ) ) . '</span></td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
		}
		echo '</tbody></table>';
	}
	if ( ! $any ) {
		echo rankweb_state( 'empty', __( 'No gaps counted yet', 'rankweb' ), __( 'The counts run every hour. Come back after the first one.', 'rankweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
	}
	if ( defined( 'INSIGHTWEB_DIR' ) ) {
		echo '<p>' . esc_html__( 'Search insights (impressions, clicks and keyword scores) are in InsightWeb.', 'rankweb' ) . '</p><div class="rankweb-btn-group">' . rankweb_btn( __( 'Open InsightWeb', 'rankweb' ), 'external-link', array( 'href' => admin_url( 'admin.php?page=insightweb' ) ) ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
}
