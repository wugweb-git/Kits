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
		$days = isset( $_GET['range'] ) ? (int) $_GET['range'] : 28; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display range filter.
		if ( ! in_array( $days, array( 7, 28, 90, 180, 365 ), true ) ) {
			$days = 28;
		}
		echo '<section class="insightweb-section insightweb-ads-overview"><h2>' . esc_html__( 'Paid channels & ad connectors', 'insightweb' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Normalized ad metrics (spend, impressions, clicks, CTR, CPC, conversions, ROAS) stay separate from organic SEO scores.', 'insightweb' ) . '</p>';
		$ads_nonce = wp_create_nonce( 'insightweb_ads_range' );
		echo '<div id="insightweb-ads-body" data-iw-ajax="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '" data-iw-ads-nonce="' . esc_attr( $ads_nonce ) . '">';
		insightweb_ads_render_range_body( $days );
		echo '</div>';
		echo '<script>(function(){var wrap=document.getElementById("insightweb-ads-body");if(!wrap||!window.fetch){return;}wrap.addEventListener("click",function(e){var a=e.target&&e.target.closest?e.target.closest("a[data-iw-ads-range]"):null;if(!a||e.metaKey||e.ctrlKey||e.shiftKey||e.altKey||e.button!==0){return;}e.preventDefault();var href=a.getAttribute("href")||"";var q=new URLSearchParams({action:"insightweb_ads_range",nonce:wrap.getAttribute("data-iw-ads-nonce")||"",range:a.getAttribute("data-iw-ads-range")||"28"});wrap.setAttribute("aria-busy","true");fetch(wrap.getAttribute("data-iw-ajax")+"?"+q.toString(),{credentials:"same-origin"}).then(function(r){return r.json();}).then(function(j){if(j&&j.success&&j.data&&typeof j.data.html==="string"){wrap.innerHTML=j.data.html;if(window.history&&window.history.replaceState){window.history.replaceState(null,"",href);}}else{window.location.href=href;}}).catch(function(){window.location.href=href;}).finally(function(){wrap.removeAttribute("aria-busy");});});})();</script>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static progressive-enhancement script.
		echo '<h3>' . esc_html__( 'Connected channels', 'insightweb' ) . '</h3>';
		echo '<div class="iw-summary-card"><table class="widefat striped"><thead><tr>'
			. '<th scope="col">' . esc_html__( 'Channel', 'insightweb' ) . '</th>'
			. '<th scope="col">' . esc_html__( 'Auth method', 'insightweb' ) . '</th>'
			. '<th scope="col">' . esc_html__( 'Ingest reader', 'insightweb' ) . '</th>'
			. '<th scope="col">' . esc_html__( 'Status', 'insightweb' ) . '</th>'
			. '<th scope="col">' . esc_html__( 'Last check', 'insightweb' ) . '</th>'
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
			$ico_slug = (string) ( $id === 'openai-ads' ? 'openai' : $id );
			$ico_html = function_exists( 'insightweb_brand_icon' ) ? insightweb_brand_icon( $ico_slug, 'source', '', $meta[1] ) . ' ' : '';
			echo '<tr>'
				. '<td><span class="iw-inline-form">' . $ico_html . '<strong>' . esc_html( $meta[1] ) . '</strong></span></td>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- insightweb_brand_icon() uses wp_kses().
				. '<td>' . esc_html( $meta[2] ) . '</td>'
				. '<td>' . esc_html( $reader_label ) . '</td>'
				. '<td>' . esc_html( $state ) . '</td>'
				. '<td>' . esc_html( $when ) . '</td>'
				. '</tr>';
		}
		echo '</tbody></table></div>';
		if ( function_exists( 'insightweb_ai_spend_providers' ) && function_exists( 'insightweb_ai_spend_get' ) ) {
			$ai_providers = insightweb_ai_spend_providers();
			$ai_snap      = insightweb_ai_spend_get();
			$ai_sum       = insightweb_ai_spend_summary( (array) $ai_snap['rows'] );
			echo '<h3>' . esc_html__( 'Metered AI spend (separate from Ads)', 'insightweb' ) . '</h3>';
			echo '<p class="description">' . esc_html__( 'Provider-reported billing/usage only. Currencies are never combined, and unavailable providers are never shown as zero spend.', 'insightweb' ) . '</p>';
			echo '<div class="iw-summary-card"><table class="widefat striped"><thead><tr>'
				. '<th scope="col">' . esc_html__( 'Provider', 'insightweb' ) . '</th>'
				. '<th scope="col">' . esc_html__( 'Billing API', 'insightweb' ) . '</th>'
				. '<th scope="col">' . esc_html__( 'Cost', 'insightweb' ) . '</th>'
				. '<th scope="col">' . esc_html__( 'Provenance', 'insightweb' ) . '</th>'
				. '</tr></thead><tbody>';
			foreach ( $ai_providers as $apid => $apmeta ) {
				$prow = $ai_sum['providers'][ $apid ] ?? null;
				$cost = ( is_array( $prow ) && null !== $prow['cost'] && 'unavailable' !== $prow['cost_type'] )
					? esc_html( trim( $prow['currency'] . ' ' . number_format_i18n( (float) $prow['cost'], 4 ) ) )
					: esc_html__( 'Unavailable', 'insightweb' );
				$prov = is_array( $prow ) ? (string) $prow['cost_type'] : ( ! empty( $apmeta['billing'] ) ? __( 'Not connected', 'insightweb' ) : __( 'No standard API', 'insightweb' ) );
				$ap_ico = function_exists( 'insightweb_brand_icon' ) ? insightweb_brand_icon( (string) $apid, 'ai', '', (string) $apmeta['label'] ) . ' ' : '';
				echo '<tr><td><span class="iw-inline-form">' . $ap_ico . '<strong>' . esc_html( (string) $apmeta['label'] ) . '</strong></span></td>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- insightweb_brand_icon() uses wp_kses().
					. '<td>' . esc_html( (string) $apmeta['auth'] ) . '</td>'
					. '<td>' . $cost . '</td>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $cost is built with esc_html().
					. '<td>' . esc_html( $prov ) . '</td></tr>';
			}
			echo '</tbody></table></div>';
		}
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
	echo '<div class="insightweb-toolbar">' . insightweb_time_filter( $days, insightweb_si_url( 'ads' ), array( 7, 28, 90, 180, 365 ), array( 'data_attr' => 'data-iw-ads-range' ) ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
	$totals = function_exists( 'insightweb_ads_summary' ) ? insightweb_ads_summary( $days ) : array();
	echo '<h2>' . esc_html__( 'Campaign totals', 'insightweb' ) . '</h2>';
	if ( ! $totals ) {
		echo '<p class="description">' . esc_html__( 'No normalized ad spend rows recorded yet. Daily ingestion runs automatically once a channel reports metrics.', 'insightweb' ) . '</p>';
	} else {
		echo '<div class="iw-summary-card"><table class="widefat striped"><thead><tr>'
			. '<th scope="col">' . esc_html__( 'Channel', 'insightweb' ) . '</th>'
			. '<th scope="col">' . esc_html__( 'Spend', 'insightweb' ) . '</th>'
			. '<th scope="col">' . esc_html__( 'Impressions', 'insightweb' ) . '</th>'
			. '<th scope="col">' . esc_html__( 'Clicks', 'insightweb' ) . '</th>'
			. '<th scope="col">' . esc_html__( 'CTR', 'insightweb' ) . '</th>'
			. '<th scope="col">' . esc_html__( 'CPC', 'insightweb' ) . '</th>'
			. '<th scope="col">' . esc_html__( 'Conversions', 'insightweb' ) . '</th>'
			. '<th scope="col">' . esc_html__( 'ROAS', 'insightweb' ) . '</th>'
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
		echo '</tbody></table></div>';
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
		echo insightweb_state( 'disconnected', __( 'No AdSense data yet', 'insightweb' ), __( 'Connect AdSense in Site Kit to populate daily earnings, impressions, CTR, and RPM. Nothing is estimated while disconnected.', 'insightweb' ), insightweb_btn( __( 'Open Connections', 'insightweb' ), 'plug', array( 'href' => insightweb_si_url( 'settings' ) . '#iw-conn', 'variant' => 'ghost', 'size' => 'sm' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	} else {
		$earn = isset( $adsense_rows['earnings'] ) ? number_format_i18n( (float) $adsense_rows['earnings']->total, 2 ) : insightweb_missing( 'not_yet' );
		$aimp = isset( $adsense_rows['impressions'] ) ? number_format_i18n( (float) $adsense_rows['impressions']->total ) : insightweb_missing( 'not_yet' );
		$actr = isset( $adsense_rows['ctr'] ) && (int) $adsense_rows['ctr']->days > 0 ? number_format_i18n( ( (float) $adsense_rows['ctr']->total / (int) $adsense_rows['ctr']->days ) * 100, 2 ) . '%' : insightweb_missing( 'not_yet' );
		$arpm = isset( $adsense_rows['rpm'] ) && (int) $adsense_rows['rpm']->days > 0 ? number_format_i18n( (float) $adsense_rows['rpm']->total / (int) $adsense_rows['rpm']->days, 2 ) : insightweb_missing( 'not_yet' );
		echo '<div class="iw-summary-card"><table class="widefat striped"><thead><tr>'
			. '<th scope="col">' . esc_html__( 'Estimated earnings', 'insightweb' ) . '</th>'
			. '<th scope="col">' . esc_html__( 'Impressions', 'insightweb' ) . '</th>'
			. '<th scope="col">' . esc_html__( 'Page views CTR', 'insightweb' ) . '</th>'
			. '<th scope="col">' . esc_html__( 'Page views RPM', 'insightweb' ) . '</th>'
			. '</tr></thead><tbody><tr>'
			. '<td>' . esc_html( $earn ) . '</td>'
			. '<td>' . esc_html( $aimp ) . '</td>'
			. '<td>' . esc_html( $actr ) . '</td>'
			. '<td>' . esc_html( $arpm ) . '</td>'
			. '</tr></tbody></table></div>';
	}

	echo '<h3>' . esc_html__( 'AI model observability', 'insightweb' ) . '</h3>';
	$ai_obs = defined( 'INSIGHTWEB_OPT_AI_OBS' ) ? get_option( INSIGHTWEB_OPT_AI_OBS, array() ) : array();
	if ( ! is_array( $ai_obs ) || ! $ai_obs ) {
		echo insightweb_state( 'empty', __( 'Waiting for AI model calls', 'insightweb' ), __( 'Per-model requests, failures, tokens, latency, and cost appear after the first completion call. Unknown costs remain blank rather than showing $0.', 'insightweb' ), insightweb_btn( __( 'Open Connections', 'insightweb' ), 'plug', array( 'href' => insightweb_si_url( 'settings' ) . '#iw-conn', 'variant' => 'ghost', 'size' => 'sm' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	} else {
		echo '<div class="iw-summary-card"><table class="widefat striped"><thead><tr>'
			. '<th scope="col">' . esc_html__( 'Model', 'insightweb' ) . '</th>'
			. '<th scope="col">' . esc_html__( 'Requests', 'insightweb' ) . '</th>'
			. '<th scope="col">' . esc_html__( 'Failures', 'insightweb' ) . '</th>'
			. '<th scope="col">' . esc_html__( 'Tokens', 'insightweb' ) . '</th>'
			. '<th scope="col">' . esc_html__( 'Avg latency (ms)', 'insightweb' ) . '</th>'
			. '<th scope="col">' . esc_html__( 'Cost known calls', 'insightweb' ) . '</th>'
			. '<th scope="col">' . esc_html__( 'USD cost', 'insightweb' ) . '</th>'
			. '</tr></thead><tbody>';
		foreach ( $ai_obs as $model => $m ) {
			if ( ! is_array( $m ) ) {
				continue;
			}
			$known    = (int) ( $m['cost_known_requests'] ?? 0 );
			$cost_txt = $known > 0 ? '$' . number_format_i18n( (float) ( $m['cost_usd'] ?? 0.0 ), 6 ) : insightweb_missing( 'not_yet' );
			echo '<tr>'
				. '<td><code>' . esc_html( (string) $model ) . '</code></td>'
				. '<td>' . esc_html( number_format_i18n( (int) ( $m['requests'] ?? 0 ) ) ) . '</td>'
				. '<td>' . esc_html( number_format_i18n( (int) ( $m['failures'] ?? 0 ) ) ) . '</td>'
				. '<td>' . esc_html( number_format_i18n( (int) ( $m['tokens'] ?? 0 ) ) ) . '</td>'
				. '<td>' . esc_html( number_format_i18n( (int) ( $m['avg_latency_ms'] ?? 0 ) ) ) . '</td>'
				. '<td>' . esc_html( number_format_i18n( $known ) ) . '</td>'
				. '<td>' . esc_html( $cost_txt ) . '</td>'
				. '</tr>';
		}
		echo '</tbody></table></div>';
	}

	echo '<h3>' . esc_html__( 'Meta organic Page clicks', 'insightweb' ) . '</h3>';
	$mo_snap = function_exists( 'insightweb_meta_organic_get' ) ? insightweb_meta_organic_get() : array( 'rows' => array(), 'updated_at' => 0 );
	$mo_rows = (array) ( $mo_snap['rows'] ?? array() );
	if ( ! $mo_rows ) {
		$mo_tok  = function_exists( 'insightweb_key' ) ? (string) insightweb_key( 'INSIGHTWEB_META_PAGE_TOKEN' ) : ( defined( 'INSIGHTWEB_META_PAGE_TOKEN' ) ? (string) INSIGHTWEB_META_PAGE_TOKEN : '' );
		$mo_pid  = function_exists( 'insightweb_key' ) ? (string) insightweb_key( 'INSIGHTWEB_META_PAGE_ID' ) : ( defined( 'INSIGHTWEB_META_PAGE_ID' ) ? (string) INSIGHTWEB_META_PAGE_ID : '' );
		$mo_has  = '' !== trim( $mo_tok ) && '' !== trim( $mo_pid );
		$mo_act  = insightweb_btn( __( 'Open Connections', 'insightweb' ), 'plug', array( 'href' => insightweb_si_url( 'settings' ) . '#iw-conn', 'variant' => 'ghost', 'size' => 'sm' ) );
		if ( $mo_has ) {
			echo insightweb_state( 'empty', __( 'Waiting for Meta organic data', 'insightweb' ), __( 'Page token and Page ID are configured. Organic post link clicks appear after the next daily scheduled run (separate from paid Meta Ads).', 'insightweb' ), $mo_act ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		} else {
			echo insightweb_state( 'disconnected', __( 'Meta organic not connected', 'insightweb' ), __( 'Add a Meta Page access token and Page ID to fetch organic post link clicks. Strictly separate from paid Meta Ads; aggregate rows are never split into pages.', 'insightweb' ), $mo_act ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		}
	} else {
		echo '<div class="iw-summary-card"><table class="widefat striped"><thead><tr>'
			. '<th scope="col">' . esc_html__( 'Post ID', 'insightweb' ) . '</th>'
			. '<th scope="col">' . esc_html__( 'Page path', 'insightweb' ) . '</th>'
			. '<th scope="col">' . esc_html__( 'Scope', 'insightweb' ) . '</th>'
			. '<th scope="col">' . esc_html__( 'Link clicks', 'insightweb' ) . '</th>'
			. '<th scope="col">' . esc_html__( 'Period', 'insightweb' ) . '</th>'
			. '<th scope="col">' . esc_html__( 'Availability', 'insightweb' ) . '</th>'
			. '</tr></thead><tbody>';
		foreach ( $mo_rows as $mr ) {
			if ( ! is_array( $mr ) ) {
				continue;
			}
			$mval = isset( $mr['value'] ) && is_numeric( $mr['value'] ) ? number_format_i18n( (int) $mr['value'] ) : insightweb_missing( 'not_yet' );
			echo '<tr>'
				. '<td><code>' . esc_html( (string) ( $mr['post_id'] ?? '' ) ) . '</code></td>'
				. '<td>' . esc_html( (string) ( $mr['page_path'] ?? '' ) ?: insightweb_missing( 'not_yet' ) ) . '</td>'
				. '<td>' . esc_html( (string) ( $mr['organic_scope'] ?? '' ) ) . '</td>'
				. '<td>' . esc_html( $mval ) . '</td>'
				. '<td>' . esc_html( (string) ( $mr['period'] ?? '' ) ) . '</td>'
				. '<td>' . esc_html( (string) ( $mr['availability'] ?? '' ) ) . '</td>'
				. '</tr>';
		}
		echo '</tbody></table></div>';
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
