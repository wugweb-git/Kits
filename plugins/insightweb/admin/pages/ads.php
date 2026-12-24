<?php
/**
 * Ads & paid channels tab: unified overview of Google Ads, Microsoft Ads, Meta, Pinterest, OpenAI Ads, and Supermetrics.
 * Keeps paid metrics isolated from organic SEO scores and keyword tables.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter(
	'insightweb_si_tabs',
	function ( $tabs ) {
		$tabs = (array) $tabs;
		$out  = array();
		foreach ( $tabs as $key => $label ) {
			$out[ $key ] = $label;
			if ( 'clarity' === $key ) {
				$out['ads'] = __( 'Ads', 'insightweb' );
			}
		}
		if ( ! isset( $out['ads'] ) ) {
			$out['ads'] = __( 'Ads', 'insightweb' );
		}
		return $out;
	},
	25
);

add_action(
	'insightweb_si_tab_ads',
	function () {
		if ( ! current_user_can( insightweb_si_cap() ) ) {
			return;
		}
		$channels = array(
			'google-ads'    => array( __( 'Google Ads', 'insightweb' ), __( 'Site Kit Ads module or developer token (v22)', 'insightweb' ) ),
			'microsoft-ads' => array( __( 'Microsoft Ads', 'insightweb' ), __( 'Developer token + customer ID', 'insightweb' ) ),
			'meta'          => array( __( 'Meta Ads', 'insightweb' ), __( 'Marketing API access token', 'insightweb' ) ),
			'pinterest'     => array( __( 'Pinterest Ads', 'insightweb' ), __( 'Pinterest API v5 access token', 'insightweb' ) ),
			'openai'        => array( __( 'OpenAI Ads', 'insightweb' ), __( 'OpenAI Ads reporting key', 'insightweb' ) ),
			'supermetrics'  => array( __( 'Supermetrics', 'insightweb' ), __( 'Multi-channel aggregator (API plan)', 'insightweb' ) ),
		);
		$conns    = function_exists( 'insightweb_connections' ) ? insightweb_connections() : array();
		$checks   = defined( 'INSIGHTWEB_CHECKS_OPTION' ) ? (array) get_option( INSIGHTWEB_CHECKS_OPTION, array() ) : array();
		echo '<section class="insightweb-section insightweb-ads-overview"><h2>' . esc_html__( 'Paid channels & ad connectors', 'insightweb' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Normalized ad metrics (spend, impressions, clicks, CTR, CPC, conversions, ROAS) stay separate from organic SEO scores.', 'insightweb' ) . '</p>';
		echo '<table class="widefat striped"><thead><tr>'
			. '<th>' . esc_html__( 'Channel', 'insightweb' ) . '</th>'
			. '<th>' . esc_html__( 'Auth method', 'insightweb' ) . '</th>'
			. '<th>' . esc_html__( 'Status', 'insightweb' ) . '</th>'
			. '<th>' . esc_html__( 'Last check', 'insightweb' ) . '</th>'
			. '</tr></thead><tbody>';
		foreach ( $channels as $id => $meta ) {
			$row   = $conns[ $id ] ?? null;
			$chk   = $checks[ $id ] ?? $checks[ 'custom-' . $id ] ?? null;
			$state = is_array( $chk ) && isset( $chk['ok'] )
				? ( ! empty( $chk['ok'] ) ? __( 'Verified', 'insightweb' ) : __( 'Needs attention', 'insightweb' ) )
				: ( is_array( $row ) ? __( 'Configured in Connections', 'insightweb' ) : __( 'Not configured', 'insightweb' ) );
			$when  = is_array( $chk ) && ! empty( $chk['at'] )
				? sprintf( /* translators: %s: time ago. */ __( '%s ago', 'insightweb' ), human_time_diff( (int) $chk['at'], time() ) )
				: __( 'Not checked yet', 'insightweb' );
			echo '<tr>'
				. '<td><strong>' . esc_html( $meta[0] ) . '</strong></td>'
				. '<td>' . esc_html( $meta[1] ) . '</td>'
				. '<td>' . esc_html( $state ) . '</td>'
				. '<td>' . esc_html( $when ) . '</td>'
				. '</tr>';
		}
		echo '</tbody></table>';
		echo '<p class="insightweb-actions">' . insightweb_btn( __( 'Manage connections', 'insightweb' ), 'plug', array( 'href' => add_query_arg( 'section', 'connections', insightweb_si_url( 'settings' ) ), 'size' => 'sm' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		echo '</section>';
	}
);
