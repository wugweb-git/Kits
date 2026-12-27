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
			'google-ads'    => array( 'google', __( 'Google Ads', 'insightweb' ), __( 'Site Kit Ads module or developer token (v22)', 'insightweb' ) ),
			'microsoft-ads' => array( 'microsoft', __( 'Microsoft Ads', 'insightweb' ), __( 'Developer token + customer ID', 'insightweb' ) ),
			'meta'          => array( 'meta', __( 'Meta Ads', 'insightweb' ), __( 'Marketing API access token', 'insightweb' ) ),
			'pinterest'     => array( 'pinterest', __( 'Pinterest Ads', 'insightweb' ), __( 'Pinterest API v5 access token', 'insightweb' ) ),
			'openai'        => array( 'openai', __( 'OpenAI Ads', 'insightweb' ), __( 'OpenAI Ads reporting key', 'insightweb' ) ),
			'supermetrics'  => array( 'supermetrics', __( 'Supermetrics', 'insightweb' ), __( 'API key + ds_id + ds_accounts', 'insightweb' ) ),
		);
		$caps     = function_exists( 'insightweb_ads_channel_capabilities' ) ? insightweb_ads_channel_capabilities() : array();
		$conns    = function_exists( 'insightweb_connections' ) ? insightweb_connections() : array();
		$checks   = defined( 'INSIGHTWEB_CHECKS_OPTION' ) ? (array) get_option( INSIGHTWEB_CHECKS_OPTION, array() ) : array();
		echo '<section class="insightweb-section insightweb-ads-overview"><h2>' . esc_html__( 'Paid channels & ad connectors', 'insightweb' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Normalized ad metrics (spend, impressions, clicks, CTR, CPC, conversions, ROAS) stay separate from organic SEO scores.', 'insightweb' ) . '</p>';
		echo '<table class="widefat striped"><thead><tr>'
			. '<th>' . esc_html__( 'Channel', 'insightweb' ) . '</th>'
			. '<th>' . esc_html__( 'Auth method', 'insightweb' ) . '</th>'
			. '<th>' . esc_html__( 'Ingest reader', 'insightweb' ) . '</th>'
			. '<th>' . esc_html__( 'Status', 'insightweb' ) . '</th>'
			. '<th>' . esc_html__( 'Last check', 'insightweb' ) . '</th>'
			. '</tr></thead><tbody>';
		foreach ( $channels as $id => $meta ) {
			$cap   = $caps[ $meta[0] ] ?? array( 'reader' => 'pending', 'note' => '' );
			$row   = $conns[ $id ] ?? null;
			$chk   = $checks[ $id ] ?? $checks[ 'custom-' . $id ] ?? null;
			$state = is_array( $chk ) && isset( $chk['ok'] )
				? ( ! empty( $chk['ok'] ) ? __( 'Verified', 'insightweb' ) : __( 'Needs attention', 'insightweb' ) )
				: ( is_array( $row ) ? __( 'Configured in Connections', 'insightweb' ) : __( 'Not configured', 'insightweb' ) );
			$when  = is_array( $chk ) && ! empty( $chk['at'] )
				? sprintf( /* translators: %s: time ago. */ __( '%s ago', 'insightweb' ), human_time_diff( (int) $chk['at'], time() ) )
				: __( 'Not checked yet', 'insightweb' );
			$reader_label = 'implemented' === ( $cap['reader'] ?? '' )
				? __( 'Implemented', 'insightweb' )
				: __( 'Pending OAuth/API', 'insightweb' );
			echo '<tr>'
				. '<td><strong>' . esc_html( $meta[1] ) . '</strong></td>'
				. '<td>' . esc_html( $meta[2] ) . '</td>'
				. '<td>' . esc_html( $reader_label ) . '</td>'
				. '<td>' . esc_html( $state ) . '</td>'
				. '<td>' . esc_html( $when ) . '</td>'
				. '</tr>';
		}
		echo '</tbody></table>';
		$days = isset( $_GET['range'] ) ? (int) $_GET['range'] : 28; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display range filter.
		if ( ! in_array( $days, array( 7, 28, 90, 180, 365 ), true ) ) {
			$days = 28;
		}
		$ads_nonce = wp_create_nonce( 'insightweb_ads_range' );
		echo '<div id="insightweb-ads-body" data-iw-ajax="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '" data-iw-ads-nonce="' . esc_attr( $ads_nonce ) . '">';
		insightweb_ads_render_range_body( $days );
		echo '</div>';
		echo '<script>(function(){var wrap=document.getElementById("insightweb-ads-body");if(!wrap||!window.fetch){return;}wrap.addEventListener("click",function(e){var a=e.target&&e.target.closest?e.target.closest("a[data-iw-ads-range]"):null;if(!a||e.metaKey||e.ctrlKey||e.shiftKey||e.altKey||e.button!==0){return;}e.preventDefault();var href=a.getAttribute("href")||"";var q=new URLSearchParams({action:"insightweb_ads_range",nonce:wrap.getAttribute("data-iw-ads-nonce")||"",range:a.getAttribute("data-iw-ads-range")||"28"});wrap.setAttribute("aria-busy","true");fetch(wrap.getAttribute("data-iw-ajax")+"?"+q.toString(),{credentials:"same-origin"}).then(function(r){return r.json();}).then(function(j){if(j&&j.success&&j.data&&typeof j.data.html==="string"){wrap.innerHTML=j.data.html;if(window.history&&window.history.replaceState){window.history.replaceState(null,"",href);}}else{window.location.href=href;}}).catch(function(){window.location.href=href;}).finally(function(){wrap.removeAttribute("aria-busy");});});})();</script>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static progressive-enhancement script.
		echo '<p class="insightweb-actions">' . insightweb_btn( __( 'Manage connections', 'insightweb' ), 'plug', array( 'href' => add_query_arg( 'section', 'connections', insightweb_si_url( 'settings' ) ), 'size' => 'sm' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		echo '</section>';
	}
);

/**
 * Render the Ads tab range pills, Campaign totals, and AdSense (Site Kit) table for a chosen day window.
 *
 * @param int $days Window size (7, 28, 90, 180, or 365).
 */
function insightweb_ads_render_range_body( int $days ): void {
	if ( ! in_array( $days, array( 7, 28, 90, 180, 365 ), true ) ) {
		$days = 28;
	}
	echo '<div class="insightweb-toolbar"><div class="insightweb-pills" role="group" aria-label="' . esc_attr__( 'Time range', 'insightweb' ) . '">';
	foreach ( array( 7, 28, 90, 180, 365 ) as $d ) {
		$on = $d === $days;
		echo '<a class="insightweb-pill insightweb-pill--choice' . ( $on ? ' is-on' : '' ) . '" data-iw-ads-range="' . esc_attr( (string) $d ) . '" href="' . esc_url( add_query_arg( 'range', $d, insightweb_si_url( 'ads' ) ) ) . '"' . ( $on ? ' aria-current="true"' : '' ) . '>' . esc_html( sprintf( /* translators: %d: days. */ _n( '%d day', '%d days', $d, 'insightweb' ), $d ) ) . '</a>';
	}
	echo '</div></div>';
	$totals = function_exists( 'insightweb_ads_summary' ) ? insightweb_ads_summary( $days ) : array();
	echo '<h2>' . esc_html__( 'Campaign totals', 'insightweb' ) . '</h2>';
	if ( ! $totals ) {
		echo '<p class="description">' . esc_html__( 'No normalized ad spend rows recorded yet. Daily ingestion runs automatically once a channel reports metrics.', 'insightweb' ) . '</p>';
	} else {
		echo '<table class="widefat striped"><thead><tr>'
			. '<th>' . esc_html__( 'Channel', 'insightweb' ) . '</th>'
			. '<th>' . esc_html__( 'Spend', 'insightweb' ) . '</th>'
			. '<th>' . esc_html__( 'Impressions', 'insightweb' ) . '</th>'
			. '<th>' . esc_html__( 'Clicks', 'insightweb' ) . '</th>'
			. '<th>' . esc_html__( 'CTR', 'insightweb' ) . '</th>'
			. '<th>' . esc_html__( 'CPC', 'insightweb' ) . '</th>'
			. '<th>' . esc_html__( 'Conversions', 'insightweb' ) . '</th>'
			. '<th>' . esc_html__( 'ROAS', 'insightweb' ) . '</th>'
			. '</tr></thead><tbody>';
		foreach ( $totals as $ch => $m ) {
			$spend = (float) ( $m['spend'] ?? 0 );
			$impr  = (float) ( $m['impressions'] ?? 0 );
			$clk   = (float) ( $m['clicks'] ?? 0 );
			$conv  = (float) ( $m['conversions'] ?? 0 );
			$val   = (float) ( $m['value'] ?? 0 );
			$ctr   = $impr > 0 ? number_format_i18n( ( $clk / $impr ) * 100, 2 ) . '%' : insightweb_missing( 'not_yet' );
			$cpc   = $clk > 0 ? number_format_i18n( $spend / $clk, 2 ) : insightweb_missing( 'not_yet' );
			$roas  = $spend > 0 ? number_format_i18n( $val / $spend, 2 ) . 'x' : insightweb_missing( 'not_yet' );
			echo '<tr>'
				. '<td><strong>' . esc_html( ucfirst( $ch ) ) . '</strong></td>'
				. '<td>' . esc_html( number_format_i18n( $spend, 2 ) ) . '</td>'
				. '<td>' . esc_html( number_format_i18n( $impr ) ) . '</td>'
				. '<td>' . esc_html( number_format_i18n( $clk ) ) . '</td>'
				. '<td>' . esc_html( $ctr ) . '</td>'
				. '<td>' . esc_html( $cpc ) . '</td>'
				. '<td>' . esc_html( number_format_i18n( $conv ) ) . '</td>'
				. '<td>' . esc_html( $roas ) . '</td>'
				. '</tr>';
		}
		echo '</tbody></table>';
	}
	echo '<h2>' . esc_html__( 'AdSense (Site Kit)', 'insightweb' ) . '</h2>';
	$adsense_rows = array();
	if ( function_exists( 'insightweb_si_ready' ) && insightweb_si_ready() && function_exists( 'insightweb_si_table' ) ) {
		global $wpdb;
		$since        = gmdate( 'Y-m-d', strtotime( '-' . max( 0, $days - 1 ) . ' days' ) );
		$adsense_rows = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT metric, SUM(value) AS total, COUNT(*) AS days, MAX(d) AS max_d FROM %i WHERE src = 'adsense' AND period = 'day' AND d >= %s GROUP BY metric",
				insightweb_si_table( 'obs' ),
				$since
			),
			OBJECT_K
		); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- read-only aggregate.
	}
	if ( ! $adsense_rows ) {
		echo '<p class="description">' . esc_html__( 'No AdSense rows stored yet. Connect AdSense in Site Kit to populate daily earnings, impressions, CTR, and RPM.', 'insightweb' ) . '</p>';
	} else {
		$earn = isset( $adsense_rows['earnings'] ) ? number_format_i18n( (float) $adsense_rows['earnings']->total, 2 ) : insightweb_missing( 'not_yet' );
		$aimp = isset( $adsense_rows['impressions'] ) ? number_format_i18n( (float) $adsense_rows['impressions']->total ) : insightweb_missing( 'not_yet' );
		$actr = isset( $adsense_rows['ctr'] ) && (int) $adsense_rows['ctr']->days > 0 ? number_format_i18n( ( (float) $adsense_rows['ctr']->total / (int) $adsense_rows['ctr']->days ) * 100, 2 ) . '%' : insightweb_missing( 'not_yet' );
		$arpm = isset( $adsense_rows['rpm'] ) && (int) $adsense_rows['rpm']->days > 0 ? number_format_i18n( (float) $adsense_rows['rpm']->total / (int) $adsense_rows['rpm']->days, 2 ) : insightweb_missing( 'not_yet' );
		echo '<table class="widefat striped"><thead><tr>'
			. '<th>' . esc_html__( 'Estimated earnings', 'insightweb' ) . '</th>'
			. '<th>' . esc_html__( 'Impressions', 'insightweb' ) . '</th>'
			. '<th>' . esc_html__( 'Page views CTR', 'insightweb' ) . '</th>'
			. '<th>' . esc_html__( 'Page views RPM', 'insightweb' ) . '</th>'
			. '</tr></thead><tbody><tr>'
			. '<td>' . esc_html( $earn ) . '</td>'
			. '<td>' . esc_html( $aimp ) . '</td>'
			. '<td>' . esc_html( $actr ) . '</td>'
			. '<td>' . esc_html( $arpm ) . '</td>'
			. '</tr></tbody></table>';
	}
}

add_action(
	'wp_ajax_insightweb_ads_range',
	function () {
		if ( ! current_user_can( insightweb_si_cap() ) ) {
			wp_send_json_error( array( 'message' => __( 'Not allowed.', 'insightweb' ) ), 403 );
		}
		check_ajax_referer( 'insightweb_ads_range', 'nonce' );
		$days = isset( $_GET['range'] ) ? (int) $_GET['range'] : 28;
		ob_start();
		insightweb_ads_render_range_body( $days );
		wp_send_json_success( array( 'html' => (string) ob_get_clean() ) );
	}
);
