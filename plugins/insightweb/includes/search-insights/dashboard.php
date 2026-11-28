<?php
/**
 * Dashboard: SEO (owner, 3 Nov 2026: one Dashboard box per custom plugin; reworked 28 Nov 2026). Cards (Search Console
 * clicks and impressions over 1, 7, 14 or 28 days as each user picks, the number of 404s still open, the number of sources
 * with a problem), clicks per day, and the sources with their last run and status (problems first). Read-only: Search Insights' stored rows and run log; no remote
 * calls.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The ranges the Clicks card can show, in days (owner, 28 Nov 2026), and the default. */
const INSIGHTWEB_SEO_DASH_RANGES  = array( 1, 7, 14, 28 );
const INSIGHTWEB_SEO_DASH_DEFAULT = 28;

/**
 * A range from stored or posted input: only 1, 7, 14 or 28 (an int or a plain whole-number string); anything else is 28.
 *
 * @param mixed $value Raw value (user meta, request).
 * @return int 1, 7, 14 or 28.
 */
function insightweb_seo_dash_range( $value ): int {
	if ( is_string( $value ) && 1 === preg_match( '/^[0-9]{1,2}$/', $value ) ) {
		$value = (int) $value;
	}
	return ( is_int( $value ) && in_array( $value, INSIGHTWEB_SEO_DASH_RANGES, true ) ) ? $value : INSIGHTWEB_SEO_DASH_DEFAULT;
}

/**
 * Totals for one range from stored daily rows. Pure. The window is the $range days ending on $end (the newest stored
 * day, so 1 = the latest day with data); the comparison window is the same number of days just before it, and is
 * only given when every one of its days is stored.
 *
 * @param array<string,array{0:int,1:int}> $daily Y-m-d => [clicks, impressions].
 * @param string                           $end   Newest stored day, Y-m-d.
 * @param int                              $range 1, 7, 14 or 28 (anything else counts as 28).
 * @return array clicks, impr, prev_clicks, prev_impr (null unless the earlier window is fully stored), days (Y-m-d => clicks, oldest first, at least 7 days for the chart), end.
 */
function insightweb_seo_dash_totals( array $daily, string $end, int $range ): array {
	$range = insightweb_seo_dash_range( $range );
	$e     = new DateTimeImmutable( $end, new DateTimeZone( 'UTC' ) );
	$out   = array(
		'clicks'      => 0,
		'impr'        => 0,
		'prev_clicks' => 0,
		'prev_impr'   => 0,
		'days'        => array(),
		'end'         => $end,
	);
	$seen  = 0;
	for ( $i = 0; $i < $range; $i++ ) {
		$d = $e->modify( '-' . $i . ' days' )->format( 'Y-m-d' );
		if ( isset( $daily[ $d ] ) ) {
			$out['clicks'] += (int) $daily[ $d ][0];
			$out['impr']   += (int) $daily[ $d ][1];
		}
	}
	for ( $i = $range; $i < 2 * $range; $i++ ) {
		$d = $e->modify( '-' . $i . ' days' )->format( 'Y-m-d' );
		if ( isset( $daily[ $d ] ) ) {
			$out['prev_clicks'] += (int) $daily[ $d ][0];
			$out['prev_impr']   += (int) $daily[ $d ][1];
			++$seen;
		}
	}
	if ( $seen < $range ) {
		$out['prev_clicks'] = null; // the earlier window is not fully stored: no change shown
		$out['prev_impr']   = null;
	}
	for ( $i = max( $range, 7 ) - 1; $i >= 0; $i-- ) {
		$d                  = $e->modify( '-' . $i . ' days' )->format( 'Y-m-d' );
		$out['days'][ $d ] = isset( $daily[ $d ] ) ? (int) $daily[ $d ][0] : 0;
	}
	return $out;
}

/**
 * Search Console site totals (obs rows src gsc, metric total) for a range, from the daily rows already stored. Anchored
 * on the newest stored day, since Search Console runs a few days behind.
 *
 * @param int $range 1, 7, 14 or 28.
 * @return array|null See insightweb_seo_dash_totals(); null without rows.
 */
function insightweb_seo_dash_gsc( int $range = INSIGHTWEB_SEO_DASH_DEFAULT ): ?array {
	global $wpdb;
	if ( ! insightweb_si_ready() ) {
		return null;
	}
	$o   = insightweb_si_table( 'obs' );
	$end = (string) $wpdb->get_var( $wpdb->prepare( "SELECT MAX(d) FROM %i WHERE src = 'gsc' AND metric = 'total' AND period = 'day'", $o ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	if ( '' === $end ) {
		return null;
	}
	$back = ( new DateTimeImmutable( $end, new DateTimeZone( 'UTC' ) ) )->modify( '-55 days' )->format( 'Y-m-d' );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$rows  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT d, SUM(clicks) c, SUM(impr) i FROM %i WHERE src = 'gsc' AND metric = 'total' AND period = 'day' AND d BETWEEN %s AND %s GROUP BY d ORDER BY d", $o, $back, $end ) );
	$daily = array();
	foreach ( $rows as $r ) {
		$daily[ (string) $r->d ] = array( (int) $r->c, (int) $r->i );
	}
	return insightweb_seo_dash_totals( $daily, $end, $range );
}

/**
 * The paths in the stored 28-day 404 rows (GA4 404_view, as in the Overview's Not found box) that no redirect or old
 * slug leads away from now: the Overview's "Still 404" (insightweb_si_final_path()). Most views first.
 *
 * @return array[] path, views.
 */
function insightweb_seo_dash_nf_open(): array {
	global $wpdb;
	if ( ! insightweb_si_ready() ) {
		return array();
	}
	$o    = insightweb_si_table( 'obs' );
	$open = array();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT txt, value FROM %i WHERE src = 'ga4' AND metric = 'nf' AND period = '28d' ORDER BY value DESC, txt", $o ) ) as $r ) {
		$path = (string) $r->txt;
		if ( ! insightweb_si_nf_is_test( $path ) && untrailingslashit( insightweb_si_final_path( $path ) ) === untrailingslashit( $path ) ) {
			$open[] = array(
				'path'  => $path,
				'views' => (int) $r->value,
			);
		}
	}
	return $open;
}

/**
 * One row per source (insightweb_si_sources()), problems first. The same states as the Overview's Sources box and notices:
 * Failed (insightweb_si_run_problem()), Late (ran before, now insightweb_si_stale()), Refused (a rising source the service refuses,
 * insightweb_si_rising_blocked(): a known limit, not a problem), Not run, OK.
 *
 * @return array[] name, last (Unix or 0), status (failed, late, ok, refused, notrun), problem (bool).
 */
function insightweb_seo_dash_sources(): array {
	$runs = insightweb_si_runs();
	$rows = array();
	foreach ( insightweb_si_sources() as $src => $s ) {
		$ok  = (int) ( $runs[ $src ]['ok'] ?? 0 );
		$err = insightweb_si_run_problem( $src );
		if ( $err && insightweb_si_rising_blocked( $src ) ) {
			$status = 'refused';
		} elseif ( $err ) {
			$status = 'failed';
		} elseif ( ! $ok ) {
			$status = 'notrun';
		} elseif ( insightweb_si_stale( $src ) ) {
			$status = 'late';
		} else {
			$status = 'ok';
		}
		$rows[] = array(
			'name'    => (string) $s['label'],
			'last'    => $ok,
			'status'  => $status,
			'problem' => in_array( $status, array( 'failed', 'late' ), true ),
			'why'     => $err,
		);
	}
	$order = array_flip( array( 'failed', 'late', 'refused', 'notrun', 'ok' ) );
	usort( $rows, fn( $a, $b ) => $order[ $a['status'] ] <=> $order[ $b['status'] ] ); // stable: insightweb_si_sources() order within a status
	return $rows;
}

/**
 * The range a user picked: user meta, 28 when none or not an allowed value.
 *
 * @param int $user_id User; 0 = current.
 * @return int 1, 7, 14 or 28.
 */
function insightweb_seo_dash_user_range( int $user_id = 0 ): int {
	return insightweb_seo_dash_range( get_user_meta( $user_id ? $user_id : get_current_user_id(), 'insightweb_seo_dash_range', true ) );
}

/**
 * The widget's inside for one range (the part the picker swaps). Echoes.
 *
 * @param int $range 1, 7, 14 or 28.
 */
function insightweb_seo_dash_render( int $range ): void {
	$gsc     = insightweb_seo_dash_gsc( $range );
	$nf      = count( insightweb_seo_dash_nf_open() );
	$sources = insightweb_seo_dash_sources();
	$need    = count( array_filter( $sources, fn( $r ) => $r['problem'] ) );

	if ( 1 === $range ) {
		$clicks_label = __( 'Clicks, latest day', 'insightweb' );
		$impr_label   = __( 'Impressions, latest day', 'insightweb' );
		$before       = __( 'on the day before', 'insightweb' );
	} else {
		/* translators: %d: number of days. */
		$clicks_label = sprintf( __( 'Clicks, %d days', 'insightweb' ), $range );
		/* translators: %d: number of days. */
		$impr_label = sprintf( __( 'Impressions, %d days', 'insightweb' ), $range );
		/* translators: %d: number of days. */
		$before = sprintf( __( 'on the %d days before', 'insightweb' ), $range );
	}

	// The range picker: links (they work without script and save the choice), swapped in place by the small script.
	$nonce = wp_create_nonce( 'insightweb_seo_dash' );
	echo '<div class="iw-seo-range" role="group" aria-label="' . esc_attr__( 'Range for clicks and impressions', 'insightweb' ) . '">';
	foreach ( INSIGHTWEB_SEO_DASH_RANGES as $r ) {
		$url = add_query_arg(
			array(
				'insightweb_seo_range' => $r,
				'_wpnonce'             => $nonce,
			),
			admin_url( 'index.php' )
		);
		/* translators: %d: number of days. */
		$text = 1 === $r ? __( '1 day', 'insightweb' ) : sprintf( __( '%d days', 'insightweb' ), $r );
		echo '<a href="' . esc_url( $url ) . '" data-range="' . (int) $r . '"' . ( $r === $range ? ' aria-current="true" class="is-on"' : '' ) . '>' . esc_html( $text ) . '</a>';
	}
	echo '</div>';

	$cards = array(
		array(
			'label' => $clicks_label,
			'value' => $gsc ? number_format_i18n( $gsc['clicks'] ) : '–',
		),
		array(
			'label' => $impr_label,
			'value' => $gsc ? number_format_i18n( $gsc['impr'] ) : '–',
		),
		array(
			'label' => __( '404s still open', 'insightweb' ),
			'value' => number_format_i18n( $nf ),
		),
		array(
			'label' => __( 'Sources with a problem', 'insightweb' ),
			'value' => number_format_i18n( $need ),
		),
	);
	if ( $gsc && null !== $gsc['prev_clicks'] ) {
		$cards[0] += array(
			'delta'      => $gsc['clicks'] - $gsc['prev_clicks'],
			'delta_text' => $before,
		);
		$cards[1] += array(
			'delta'      => $gsc['impr'] - $gsc['prev_impr'],
			'delta_text' => $before,
		);
	}
	if ( function_exists( 'kits_dash_cards' ) ) {
		echo kits_dash_cards( $cards ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
	} else { // without Kits Core: the same figures as plain lines.
		echo '<ul>';
		foreach ( $cards as $c ) {
			echo '<li>' . esc_html( $c['label'] . ': ' . $c['value'] ) . '</li>';
		}
		echo '</ul>';
	}

	if ( $gsc ) {
		/* translators: %s: date. */
		echo '<p class="description">' . esc_html( sprintf( __( 'Search Console, to %s.', 'insightweb' ), wp_date( 'j M Y', strtotime( $gsc['end'] ) ) ) ) . '</p>';
		if ( function_exists( 'kits_dash_bars' ) ) {
			$days = array();
			foreach ( $gsc['days'] as $d => $c ) {
				$days[ wp_date( 'j M', strtotime( $d ) ) ] = $c;
			}
			/* translators: %d: number of days charted. */
			echo kits_dash_bars( $days, sprintf( __( 'Clicks per day, last %d days', 'insightweb' ), count( $days ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
		}
	}

	$status = array(
		'failed'  => array( 'dismiss', '#b32d2e', __( 'Failed', 'insightweb' ) ),
		'late'    => array( 'clock', '#b32d2e', __( 'Late', 'insightweb' ) ),
		'refused' => array( 'info-outline', '#50575e', __( 'Refused', 'insightweb' ) ),
		'notrun'  => array( 'minus', '#50575e', __( 'Not run', 'insightweb' ) ),
		'ok'      => array( 'yes-alt', '#007017', __( 'OK', 'insightweb' ) ),
	);
	/* translators: %s: number of sources. */
	echo '<details class="iw-seo-sources"' . ( $need ? ' open' : '' ) . '><summary>' . esc_html( sprintf( __( 'Data sources (%s)', 'insightweb' ), number_format_i18n( count( $sources ) ) ) ) . '</summary>';
	echo '<table class="widefat"><thead><tr><th scope="col">' . esc_html__( 'Source', 'insightweb' ) . '</th><th scope="col">' . esc_html__( 'Last run', 'insightweb' ) . '</th><th scope="col">' . esc_html__( 'Status', 'insightweb' ) . '</th></tr></thead><tbody>';
	foreach ( $sources as $r ) {
		$s = $status[ $r['status'] ];
		echo '<tr><td>' . esc_html( $r['name'] ) . '</td><td>' . esc_html( $r['last'] ? wp_date( 'j M, g:i a', $r['last'] ) : __( 'never', 'insightweb' ) ) . '</td><td><span class="dashicons dashicons-' . esc_attr( $s[0] ) . '" style="color:' . esc_attr( $s[1] ) . '" aria-hidden="true"></span> ' . esc_html( $s[2] ) . '</td></tr>';
	}
	echo '</tbody></table></details>';

	echo '<p><a href="' . esc_url( insightweb_si_url() ) . '">' . esc_html__( 'Search Insights', 'insightweb' ) . '</a></p>';
}

// The plain-link fallback of the picker: save the choice, back to the Dashboard.
add_action(
	'load-index.php',
	function () {
		if ( ! isset( $_GET['insightweb_seo_range'], $_GET['_wpnonce'] ) || ! current_user_can( insightweb_si_cap() ) ) {
			return;
		}
		if ( wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'insightweb_seo_dash' ) ) {
			update_user_meta( get_current_user_id(), 'insightweb_seo_dash_range', insightweb_seo_dash_range( sanitize_text_field( wp_unslash( $_GET['insightweb_seo_range'] ) ) ) );
		}
		wp_safe_redirect( admin_url( 'index.php' ) );
		exit;
	}
);

// The switch without a reload: saves the choice and returns the widget's inside. Nonce and capability checked.
add_action(
	'wp_ajax_insightweb_seo_dash_range',
	function () {
		check_ajax_referer( 'insightweb_seo_dash', 'nonce' );
		if ( ! current_user_can( insightweb_si_cap() ) ) {
			wp_send_json_error( null, 403 );
		}
		$range = insightweb_seo_dash_range( isset( $_POST['range'] ) ? sanitize_text_field( wp_unslash( $_POST['range'] ) ) : '' );
		update_user_meta( get_current_user_id(), 'insightweb_seo_dash_range', $range );
		ob_start();
		insightweb_seo_dash_render( $range );
		wp_send_json_success( array( 'html' => ob_get_clean() ) );
	}
);

add_action(
	'admin_enqueue_scripts',
	function ( $hook ) {
		if ( 'index.php' !== $hook || ! current_user_can( insightweb_si_cap() ) ) {
			return;
		}
		wp_register_style( 'insightweb-seo-dash', false, array(), INSIGHTWEB_VERSION );
		wp_enqueue_style( 'insightweb-seo-dash' );
		wp_add_inline_style(
			'insightweb-seo-dash',
			'#aw_seo_dashboard .iw-seo-range{display:inline-flex;margin:0 0 12px;border:1px solid #e6e6e6;border-radius:8px;overflow:hidden}' .
			'#aw_seo_dashboard .iw-seo-range a{padding:4px 12px;font-size:12px;text-decoration:none;color:#6b6b6b;border-right:1px solid #e6e6e6}' .
			'#aw_seo_dashboard .iw-seo-range a:last-child{border-right:0}' .
			'#aw_seo_dashboard .iw-seo-range a.is-on{background:#0a0a0a;color:#fff}' .
			'#aw_seo_dashboard .iw-seo-sources table th,#aw_seo_dashboard .iw-seo-sources table td{padding:4px;font-size:12px}' .
			'#aw_seo_dashboard.is-busy .inside{opacity:.5}'
		);
		wp_register_script( 'insightweb-seo-dash', false, array(), INSIGHTWEB_VERSION, true );
		wp_enqueue_script( 'insightweb-seo-dash' );
		wp_add_inline_script(
			'insightweb-seo-dash',
			'(function(){var w=document.getElementById("aw_seo_dashboard");if(!w||!window.fetch||!window.FormData){return;}' .
			'var box=w.querySelector(".inside"),cfg=' . wp_json_encode(
				array(
					'url'   => admin_url( 'admin-ajax.php' ),
					'nonce' => wp_create_nonce( 'insightweb_seo_dash' ),
				)
			) . ';' .
			'w.addEventListener("click",function(e){var a=e.target.closest(".iw-seo-range a");if(!a||e.metaKey||e.ctrlKey||e.shiftKey){return;}e.preventDefault();' .
			'var f=new FormData();f.append("action","insightweb_seo_dash_range");f.append("nonce",cfg.nonce);f.append("range",a.getAttribute("data-range"));w.classList.add("is-busy");' .
			'fetch(cfg.url,{method:"POST",credentials:"same-origin",body:f}).then(function(r){return r.json();}).then(function(j){if(j&&j.success){box.innerHTML=j.data.html;w.classList.remove("is-busy");}else{window.location.href=a.href;}}).catch(function(){window.location.href=a.href;});});})();'
		);
	}
);

add_action(
	'wp_dashboard_setup',
	function () {
		if ( ! current_user_can( insightweb_si_cap() ) ) {
			return; // Search Insights' own capability
		}
		wp_add_dashboard_widget(
			'aw_seo_dashboard',
			__( 'SEO', 'insightweb' ),
			function () {
				insightweb_seo_dash_render( insightweb_seo_dash_user_range() );
			}
		);
	},
	20
);
