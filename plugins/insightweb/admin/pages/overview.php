<?php
/**
 * The Overview page: its sections in order, the shared row and table helpers the sections use, and the page itself (each section loads on its own through admin-ajax).
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The Overview boxes in order: key => [ title, callback ]. The Dashboard reads each through GET
 * insightweb/v1/dashboard/box (insightweb-boxes.php); it draws the sources itself.
 *
 * @return array[]
 */
function insightweb_overview_sections(): array {
	// A setup step first, only while it is not done (the Google Alerts feeds are not set).
	$setup = function_exists( 'insightweb_si_alerts_feeds' ) && ! insightweb_si_alerts_feeds() ? array( 'setup' => array( __( 'Setup step', 'insightweb' ), 'insightweb_section_overview_setup' ) ) : array();
	$camp  = insightweb_si_campaign_events();
	$qr    = function_exists( 'insightweb_si_quick_range' ) ? insightweb_si_quick_range() : array( 4, 20 );
	// Owner, 29 Nov 2026: the old Overview was better. Priorities, Quick wins, Movers, Brand, Content gaps and the setup step are
	// back; Crawler access and Bing crawl stay on the Server tab, with a counter on the Overview.
	$boxes = array( 'jobs' => array( __( 'Daily jobs', 'insightweb' ), 'insightweb_section_overview_jobs' ) ) + $setup + array(
		'notes'       => array( __( 'Site notes', 'insightweb' ), 'insightweb_section_overview_site_notes' ),
		'priorities'  => array( __( 'Priorities', 'insightweb' ), 'insightweb_section_overview_priorities' ),
		/* translators: 1: first position, 2: last position, 3: minimum impressions. */
		'quick'       => array( sprintf( __( 'Quick wins (position %1$d–%2$d, at least %3$d impressions)', 'insightweb' ), $qr[0], $qr[1], INSIGHTWEB_SI_QUICK_MIN ), 'insightweb_section_overview_quick_wins' ),
		'rising-week' => array( __( 'Trending this week', 'insightweb' ), 'insightweb_section_overview_rising_week' ),
		'movers'      => array( __( 'Movers', 'insightweb' ), 'insightweb_section_overview_movers' ),
		'brand'       => array( __( 'Brand', 'insightweb' ), 'insightweb_section_overview_brand' ),
		'ai'          => array( __( 'AI referrals', 'insightweb' ), 'insightweb_section_overview_ai_referrals' ),
		'ai-cited'    => array( __( 'AI citations and prompts (imported)', 'insightweb' ), 'insightweb_section_overview_ai_citations' ),
		'referrers'   => array( __( 'Top referrers (GA4)', 'insightweb' ), 'insightweb_section_overview_referrers' ),
		'campaigns'   => array( (string) ( $camp['title'] ?? '' ), 'insightweb_section_overview_campaigns' ),
		'nf'          => array( __( 'Not found (404s)', 'insightweb' ), 'insightweb_section_overview_not_found' ),
		'index'       => array( __( 'Index status (Search Console totals, and the pages we inspected)', 'insightweb' ), 'insightweb_section_overview_index_status' ),
		'request'     => array( __( 'Request indexing (10 a day)', 'insightweb' ), 'insightweb_section_overview_request_indexing' ),
		'gsc-types'   => array( __( 'Discover and Google News', 'insightweb' ), 'insightweb_section_overview_discover_and_news' ),
		'clarity'     => array( __( 'Clarity', 'insightweb' ), 'insightweb_section_overview_clarity' ),
		'site-search' => array( __( 'Searches on our site', 'insightweb' ), 'insightweb_section_overview_site_search' ),
		'gaps'        => array( __( 'Content gaps (keyword map gaps and P2)', 'insightweb' ), 'insightweb_section_overview_content_gaps' ),
	);
	if ( ! $camp || ! insightweb_si_campaigns_live() ) {
		unset( $boxes['campaigns'] ); // No campaign events declared, or no published campaign page: no campaign table (owner, 1 Dec 2026).
	}
	if ( function_exists( 'insightweb_overview_add_recommendations' ) ) {
		$boxes = insightweb_overview_add_recommendations( $boxes ); // Recommendations, right after Priorities.
	}
	return $boxes;
}

/** The Overview boxes as plain WordPress boxes, each from its own function (the same ones the Dashboard reads through REST). */
function insightweb_page_overview(): void {
	if ( get_option( 'insightweb_off' ) ) {
		return; // the notice above says it is off.
	}
	$shape = insightweb_overview_shape( insightweb_overview_facts() );
	// With no figures yet the top section draws the same layout, empty, and says why; the boxes below stay, as on the earlier Overview.
	if ( function_exists( 'insightweb_section_overview_top' ) ) {
		$top_nonce = wp_create_nonce( 'insightweb_overview_top' );
		echo '<div id="insightweb-overview-top" data-iw-ajax="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '" data-iw-top-nonce="' . esc_attr( $top_nonce ) . '">';
		insightweb_section_overview_top( insightweb_dashboard_payload() );
		echo '</div>';
		echo '<script>(function(){var wrap=document.getElementById("insightweb-overview-top");if(!wrap||!window.fetch){return;}wrap.addEventListener("click",function(e){var a=e.target&&e.target.closest?e.target.closest("a[data-iw-range],a[data-iw-metric]"):null;if(!a||e.metaKey||e.ctrlKey||e.shiftKey||e.altKey||e.button!==0){return;}e.preventDefault();var href=a.getAttribute("href")||"";var u;try{u=new URL(href,window.location.href);}catch(_){window.location.href=href;return;}var q=new URLSearchParams({action:"insightweb_overview_top",nonce:wrap.getAttribute("data-iw-top-nonce")||"",range:a.getAttribute("data-iw-range")||u.searchParams.get("range")||"28",metric:a.getAttribute("data-iw-metric")||u.searchParams.get("metric")||"clicks"});wrap.setAttribute("aria-busy","true");fetch(wrap.getAttribute("data-iw-ajax")+"?"+q.toString(),{credentials:"same-origin"}).then(function(r){return r.json();}).then(function(j){if(j&&j.success&&j.data&&typeof j.data.html==="string"){wrap.innerHTML=j.data.html;if(window.history&&window.history.replaceState){window.history.replaceState(null,"",href);}}else{window.location.href=href;}}).catch(function(){window.location.href=href;}).finally(function(){wrap.removeAttribute("aria-busy");});});})();</script>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static progressive-enhancement script.
	}
	foreach ( $shape['counters'] as $c ) {
		echo '<div class="postbox"><div class="inside iw-counter"><strong class="iw-counter__value">' . esc_html( $c['value'] ) . '</strong><span class="iw-counter__body"><span class="iw-counter__label">' . insightweb_icon( 'warning' ) . ' ' . esc_html( $c['label'] ) . '</span><span class="iw-counter__purpose">' . esc_html( $c['purpose'] ) . '</span></span>' . insightweb_btn( (string) $c['button']['label'], 'arrow-right', array( 'href' => $c['button']['href'] ) ) . '</div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
	// Each box is a shell that the page fills in one request at a time (insightweb_box), so a slow source never holds the page back
	// and one failure shows a Retry button on that box alone. Without JavaScript the shell says so and links to the Keywords tab.
	$nonce = wp_create_nonce( 'insightweb_box' );
	echo '<div class="insightweb-boxes" data-iw-ajax="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '" data-iw-nonce="' . esc_attr( $nonce ) . '">';
	foreach ( insightweb_overview_sections() as $key => $box ) {
		if ( ! is_callable( $box[1] ) ) {
			continue;
		}
		echo '<div class="postbox insightweb-box" data-iw-box="' . esc_attr( (string) $key ) . '"><div class="postbox-header"><h2 class="hndle">' . esc_html( $box[0] ) . '</h2></div><div class="inside"><p class="description insightweb-box__state">' . esc_html__( 'Loading…', 'insightweb' ) . '</p><noscript><p class="description">' . esc_html__( 'This section needs JavaScript to load.', 'insightweb' ) . '</p></noscript></div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
	echo '</div>';
}

/**
 * Keyword rows for an Overview box.
 *
 * @param string $where Fixed condition from this file.
 * @param string $order Fixed order from this file.
 * @param int    $limit Rows.
 */
function insightweb_overview_rows( string $where, string $order, int $limit = 10 ): array {
	global $wpdb;
	$t = insightweb_si_table( 'keywords' );
	if ( ! insightweb_si_ready() ) {
		return array();
	}
	return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE {$where} ORDER BY {$order} LIMIT %d", $t, $limit ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- fixed conditions and order from this file.
}

/**
 * A small table of keyword rows: keyword, then the given columns.
 *
 * @param array $rows Keyword records.
 * @param array $cols column => label.
 */
function insightweb_overview_mini_table( array $rows, array $cols ): void {
	if ( ! $rows ) {
		echo '<p>' . esc_html__( 'Nothing yet.', 'insightweb' ) . '</p>';
		return;
	}
	echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Keyword', 'insightweb' ) . '</th>';
	foreach ( $cols as $label ) {
		echo '<th scope="col">' . esc_html( $label ) . '</th>';
	}
	echo '</tr></thead><tbody>';
	foreach ( $rows as $r ) {
		echo '<tr><td>' . esc_html( $r->label ) . '</td>';
		foreach ( array_keys( $cols ) as $c ) {
			$v = $r->$c ?? '';
			if ( 'page' === $c && '' !== $v && 0 === strpos( $v, '/' ) && false === strpos( $v, '{' ) ) {
				echo '<td><a href="' . esc_url( home_url( $v ) ) . '" target="_blank" rel="noopener">' . esc_html( $v ) . '</a></td>';
			} elseif ( 'action' === $c ) {
				echo '<td>' . esc_html( insightweb_si_actions()[ $v ] ?? '' ) . '</td>';
			} elseif ( is_numeric( $v ) ) {
				echo '<td>' . esc_html( number_format_i18n( (float) $v, floor( (float) $v ) === (float) $v ? 0 : 1 ) ) . '</td>';
			} else {
				echo '<td>' . esc_html( null === $v || '' === $v ? insightweb_missing( 'not_yet' ) : (string) $v ) . '</td>';
			}
		}
		echo '</tr>';
	}
	echo '</tbody></table>';
}

/**
 * AJAX handler for swapping the Overview 7 / 28 / 90 day range & chart metric without a full page reload.
 * Keeps full-page links as a no-JS fallback.
 */
add_action(
	'wp_ajax_insightweb_overview_top',
	function () {
		if ( ! current_user_can( insightweb_si_cap() ) ) {
			wp_send_json_error( array( 'message' => __( 'Not allowed.', 'insightweb' ) ), 403 );
		}
		check_ajax_referer( 'insightweb_overview_top', 'nonce' );
		$range = isset( $_GET['range'] ) ? (int) $_GET['range'] : 28;
		if ( ! in_array( $range, array( 7, 28, 90 ), true ) ) {
			$range = 28;
		}
		$metric = isset( $_GET['metric'] ) ? sanitize_key( wp_unslash( $_GET['metric'] ) ) : 'clicks';
		if ( ! in_array( $metric, array( 'clicks', 'impr', 'pos' ), true ) ) {
			$metric = 'clicks';
		}
		$_GET['range']  = (string) $range;
		$_GET['metric'] = $metric;
		ob_start();
		if ( function_exists( 'insightweb_section_overview_top' ) ) {
			insightweb_section_overview_top( insightweb_dashboard_payload() );
		}
		wp_send_json_success( array( 'html' => (string) ob_get_clean() ) );
	}
);
