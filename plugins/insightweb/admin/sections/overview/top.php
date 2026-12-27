<?php
/**
 * The Overview top section as plain WordPress admin HTML (no Kits shell): range picker, KPI cards, clicks chart, top
 * pages and top searches (10 rows, then View all). The same stored counts the shell Dashboard reads
 * (insightweb_dashboard_payload()); nothing is counted here.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A table of at most 10 rows with a View all button. Pure.
 *
 * @param string $title    Card title.
 * @param array  $head     Column labels.
 * @param array  $rows     Rows: arrays of already-escaped cell HTML.
 * @param string $all_url  Where View all goes ('' for none).
 * @param string $all_label Button label.
 * @param string $icon     Icon of the card title.
 */
function insightweb_overview_table_html( string $title, array $head, array $rows, string $all_url, string $all_label, string $icon = 'list' ): string {
	if ( ! $rows ) {
		return '';
	}
	$out = '<div class="postbox"><div class="postbox-header">' . insightweb_h( 2, $title, $icon ) . '</div><div class="inside"><table class="insightweb-table"><thead><tr>';
	foreach ( $head as $h ) {
		$out .= '<th scope="col">' . esc_html( $h ) . '</th>';
	}
	$out .= '</tr></thead><tbody>';
	foreach ( array_slice( $rows, 0, 10 ) as $r ) {
		$out .= '<tr><td>' . implode( '</td><td>', $r ) . '</td></tr>';
	}
	$out .= '</tbody></table>';
	if ( '' !== $all_url ) {
		$out .= '<p class="insightweb-actions">' . insightweb_btn( $all_label, 'arrow-right', array( 'href' => $all_url ) ) . '</p>';
	}
	return $out . '</div></div>';
}

/** The 7 / 28 / 90 day picker as choice pills (links: they work without script). */
function insightweb_overview_range_pills( int $range, bool $live ): string {
	$out = '<div class="insightweb-pills" role="group" aria-label="' . esc_attr__( 'Time range', 'insightweb' ) . '">';
	foreach ( array( 7, 28, 90 ) as $d ) {
		/* translators: %d: number of days. */
		$text = sprintf( _n( '%d day', '%d days', $d, 'insightweb' ), $d );
		$on   = $d === $range;
		$out .= $live
			? '<a class="insightweb-pill insightweb-pill--choice' . ( $on ? ' is-on' : '' ) . '" data-iw-range="' . esc_attr( (string) $d ) . '" href="' . esc_url( add_query_arg( 'range', $d, insightweb_si_url( 'overview' ) ) ) . '"' . ( $on ? ' aria-current="true"' : '' ) . '>' . esc_html( $text ) . '</a>'
			: '<span class="insightweb-pill insightweb-pill--choice' . ( $on ? ' is-on' : '' ) . '" aria-disabled="true">' . esc_html( $text ) . '</span>';
	}
	return $out . '</div>';
}

/** The icon of each KPI card (the keys of insightweb_dash_shape()'s tiles). */
function insightweb_overview_kpi_icon( string $key ): string {
	return array( 'clicks' => 'mouse', 'impr' => 'view', 'ctr' => 'activity', 'pos' => 'bar-chart', 'pages' => 'file-text', 'queries' => 'search' )[ $key ] ?? 'bar-chart';
}

/**
 * The line under the range picker, as on the earlier Overview: how fresh the figures are, or that the first count runs.
 *
 * @param array      $p     The dashboard payload.
 * @param array|null $r     The shown range, or null.
 * @param int        $range Days in the shown range.
 */
function insightweb_overview_fresh_html( array $p, ?array $r, int $range ): string {
	$text = '' !== (string) ( $p['atText'] ?? '' )
		? ( '' !== (string) ( $p['endText'] ?? '' )
			/* translators: 1: date of the newest figures, 2: date and time of the count. */
			? sprintf( __( 'Figures up to %1$s, counted %2$s.', 'insightweb' ), (string) $p['endText'], (string) $p['atText'] )
			/* translators: %s: date and time of the count. */
			: sprintf( __( 'Counted %s.', 'insightweb' ), (string) $p['atText'] ) ) // no newest date to name: do not print a placeholder inside a sentence
		: __( 'Counting for the first time…', 'insightweb' );
	if ( $r && empty( $r['empty'] ) && empty( $r['compared'] ) && empty( $p['counting'] ) ) {
		/* translators: %d: number of days. */
		$text .= ' ' . sprintf( __( 'The %d days before are not all stored, so no change is shown.', 'insightweb' ), $range );
	}
	return '<p class="description insightweb-fresh">' . esc_html( $text ) . '</p>';
}

/**
 * The Needs attention alert: a red-tinted box with View details, drawn above the range row (as in the mock-up). Empty when every source is fine.
 *
 * @param array $p The dashboard payload.
 */
function insightweb_overview_attention_html( array $p ): string {
	$tiles = (array) ( ( (array) ( $p['health'] ?? array() ) )['tiles'] ?? array() );
	$need  = array_filter( $tiles, fn( $t ) => ! empty( $t['tone'] ) );
	if ( ! $need ) {
		return '';
	}
		$items = '';
		foreach ( $need as $t ) {
			$state  = (string) ( $t['state'] ?? '' ); // the same word the card says: Failed or Late
			$items .= '<li>' . esc_html( trim( (string) $t['label'] . ': ' . ( '' !== $state ? $state . '. ' : '' ) . (string) $t['value'] . '. ' . (string) $t['sub'] ) ) . '</li>';
		}
		$details = add_query_arg( array( 'section' => 'schedule' ), insightweb_si_url( 'settings' ) ); // Settings → Schedule, where each source is.
		return '<div class="insightweb-alert insightweb-alert--attention"><div class="insightweb-alert__body"><p class="insightweb-alert__title">' . insightweb_icon( 'warning' ) . ' <strong>' . esc_html__( 'Needs attention', 'insightweb' ) . '</strong></p><ul class="insightweb-alert__list">' . $items . '</ul></div>' . insightweb_btn( __( 'View details', 'insightweb' ), 'arrow-right', array( 'href' => $details, 'class' => 'insightweb-alert__action' ) ) . '</div>';
}

/**
 * The two health tiles (last Search Console import, daily jobs) and, when one of them needs it, the Needs attention notice:
 * as on the earlier Overview. From the payload's health part (stored run log; nothing is counted here).
 *
 * @param array $p The dashboard payload.
 */
/**
 * The status cards after the KPI cards: Last Search Console import and Daily jobs.
 *
 * @param array $p The dashboard payload.
 */
function insightweb_overview_health_html( array $p ): string {
	$tiles = (array) ( ( (array) ( $p['health'] ?? array() ) )['tiles'] ?? array() );
	if ( ! $tiles ) {
		return '';
	}
	$tones = array(
		'error' => 'error',
		'warn'  => 'warning',
	);
	$icons = array(
		'import' => 'refresh',
		'jobs'   => 'checklist',
	);
	$out = '<div class="insightweb-cards">';
	foreach ( $tiles as $t ) {
		$sub   = (string) ( $t['sub'] ?? '' );
		$href  = (string) ( $t['href'] ?? '' );
		$tone  = $tones[ (string) ( $t['tone'] ?? '' ) ] ?? '';
		$state = (string) ( $t['state'] ?? '' ); // Failed or Late, decided with the tone (insightweb_health_shape())
		$extra = '';
		if ( '' !== $sub ) {
			$extra .= '' !== $href ? '<a href="' . esc_url( $href ) . '">' . esc_html( $sub ) . '</a>' : '<span class="description">' . esc_html( $sub ) . '</span>';
		}
		$value = '' !== (string) ( $t['value'] ?? '' ) ? (string) $t['value'] : insightweb_missing( 'not_yet' );
		$out  .= insightweb_kpi( (string) $t['label'], $icons[ (string) ( $t['key'] ?? '' ) ] ?? 'info', $value, $extra, $tone, $state );
	}
	return $out . '</div>';
}

/** Draw the top section from the dashboard payload. */
function insightweb_section_overview_top( array $p ): void {
	$ranges = (array) $p['ranges'];
	$range  = isset( $_GET['range'] ) ? (int) $_GET['range'] : 28; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which range to show.
	if ( ! isset( $ranges[ $range ] ) ) {
		$range = 28;
	}
	$r = $ranges[ $range ] ?? null;
	if ( ! $r || ! empty( $r['empty'] ) ) {
		insightweb_section_overview_empty( $p ); // not counted yet, or no Search Console rows stored: the same layout, empty, with the next step
		return;
	}
	echo insightweb_overview_attention_html( $p ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '<div class="insightweb-toolbar">' . insightweb_overview_range_pills( $range, true ) . insightweb_overview_count_now_html() . '</div>' . insightweb_overview_fresh_html( $p, (array) $r, $range ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '<div class="insightweb-cards insightweb-cards--6">';
	foreach ( $r['tiles'] as $t ) {
		$delta = '';
		if ( '' !== (string) $t['delta'] ) {
			$delta = insightweb_delta_html( (string) $t['delta'], null, 'pos' !== ( $t['key'] ?? '' ) ); // a lower position is better
		}
		echo insightweb_kpi( (string) $t['label'], insightweb_overview_kpi_icon( (string) ( $t['key'] ?? '' ) ), (string) $t['value'], $delta ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
	echo '</div>';
	echo insightweb_overview_health_html( $p ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	// Chart chips: Clicks, Impressions, Position (the old Overview had all three); a chip shows only when its days are stored.
	$series = (array) ( $r['series'] ?? array( 'clicks' => $r['chart'] ) );
	$metric = isset( $_GET['metric'] ) ? sanitize_key( wp_unslash( $_GET['metric'] ) ) : 'clicks'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which series to draw.
	if ( empty( $series[ $metric ] ) ) {
		$metric = 'clicks';
	}
	$names  = array( 'clicks' => __( 'Clicks per day', 'insightweb' ), 'impr' => __( 'Impressions per day', 'insightweb' ), 'pos' => __( 'Average position per day', 'insightweb' ) );
	$chips  = '';
	if ( count( $series ) > 1 ) {
		$chips = '<div class="insightweb-pills" role="group" aria-label="' . esc_attr__( 'Chart figure', 'insightweb' ) . '">';
		foreach ( array( 'clicks' => __( 'Clicks', 'insightweb' ), 'impr' => __( 'Impressions', 'insightweb' ), 'pos' => __( 'Position', 'insightweb' ) ) as $key => $label ) {
			if ( empty( $series[ $key ] ) ) {
				continue;
			}
			$chips .= '<a class="insightweb-pill insightweb-pill--choice' . ( $key === $metric ? ' is-on' : '' ) . '" data-iw-range="' . esc_attr( (string) $range ) . '" data-iw-metric="' . esc_attr( $key ) . '" href="' . esc_url( add_query_arg( array( 'range' => $range, 'metric' => $key ), insightweb_si_url( 'overview' ) ) ) . '"' . ( $key === $metric ? ' aria-current="true"' : '' ) . '>' . esc_html( $label ) . '</a>';
		}
		$chips .= '</div>';
	}
	$points = array();
	foreach ( (array) $series[ $metric ] as $c ) {
		$points[] = array(
			'label' => (string) $c['label'],
			'value' => (float) $c['value'],
			'd'     => (string) ( $c['d'] ?? '' ),
		);
	}
	$days  = array_filter( array_column( $points, 'd' ) );
	$notes = $days && function_exists( 'insightweb_si_site_notes' ) ? insightweb_si_site_notes( (string) min( $days ), (string) max( $days ) ) : array();
	echo '<div class="postbox"><div class="postbox-header">' . insightweb_h( 2, $names[ $metric ], 'bar-chart' ) . '</div><div class="inside">' . $chips; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo count( $points ) > 1
		? insightweb_chart( $points, $names[ $metric ], 'pos' === $metric ? 'line' : 'bar', 1, insightweb_si_site_notes_by_day( $notes ) ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		: insightweb_state( 'empty', __( 'Not enough days yet', 'insightweb' ), __( 'The chart draws once two days of Search Console figures are stored.', 'insightweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	if ( $notes ) {
		$items = array();
		foreach ( array_reverse( $notes ) as $nt ) {
			$items[] = '<li><strong>' . esc_html( wp_date( 'j M', strtotime( $nt['d'] . ' 12:00:00' ) ) ) . '</strong> ' . esc_html( $nt['txt'] ) . '</li>';
		}
		echo '<ul class="insightweb-legend">' . implode( '', $items ) . '</ul>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
	}
	echo '</div></div>';
	$pages = array();
	foreach ( (array) $r['topPages'] as $x ) {
		$pages[] = array( '' !== $x['url'] ? '<a href="' . esc_url( $x['url'] ) . '">' . esc_html( $x['title'] ) . '</a>' : esc_html( $x['title'] ), esc_html( $x['clicks'] ), esc_html( $x['impr'] ), esc_html( $x['pos'] ) );
	}
	$queries = array();
	foreach ( (array) $r['topQueries'] as $x ) {
		$queries[] = array( esc_html( $x['title'] ), esc_html( $x['clicks'] ), esc_html( $x['impr'] ), esc_html( $x['pos'] ) );
	}
	$head = array( __( 'Clicks', 'insightweb' ), __( 'Impressions', 'insightweb' ), __( 'Position', 'insightweb' ) );
	echo insightweb_overview_table_html( __( 'Top pages', 'insightweb' ), array_merge( array( __( 'Page', 'insightweb' ) ), $head ), $pages, isset( insightweb_si_extra_tabs()['pages'] ) ? insightweb_si_url( 'pages' ) : '', __( 'View all pages', 'insightweb' ), 'file-text' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- cells escaped above.
	echo insightweb_overview_table_html( __( 'Top searches', 'insightweb' ), array_merge( array( __( 'Search', 'insightweb' ) ), $head ), $queries, insightweb_si_url( 'keywords' ), __( 'View all keywords', 'insightweb' ), 'search' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- cells escaped above.
}

/**
 * The same layout with nothing in it yet: the containers stay in place so the page does not jump when figures arrive.
 * Says why it is empty, as the earlier Overview did: the first count is running (the stored figures are being counted),
 * Search Console is connected but no rows are stored yet, or Search Console is not connected.
 *
 * @param array $p The dashboard payload ([] when there is none).
 */
function insightweb_section_overview_empty( array $p = array() ): void {
	echo insightweb_overview_attention_html( $p ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '<div class="insightweb-toolbar">' . insightweb_overview_range_pills( 28, false ) . insightweb_overview_count_now_html() . '</div>' . insightweb_overview_fresh_html( $p, null, 28 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '<div class="insightweb-cards insightweb-cards--6">';
	foreach ( array( 'clicks' => __( 'Clicks', 'insightweb' ), 'impr' => __( 'Impressions', 'insightweb' ), 'ctr' => __( 'Click rate', 'insightweb' ), 'pos' => __( 'Average position', 'insightweb' ), 'pages' => __( 'Pages in search', 'insightweb' ), 'queries' => __( 'Searches', 'insightweb' ) ) as $key => $label ) {
		echo insightweb_kpi( $label, insightweb_overview_kpi_icon( $key ), insightweb_missing( 'not_yet' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
	echo '</div>';
	echo insightweb_overview_health_html( $p ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	$conn = function_exists( 'insightweb_overview_facts' ) ? (string) ( insightweb_overview_facts()['gsc_conn'] ?? '' ) : '';
	if ( ! empty( $p['counting'] ) || '' === (string) ( $p['atText'] ?? '' ) ) {
		$state = insightweb_state( 'loading', __( 'Counting the stored figures', 'insightweb' ), __( 'The first count runs in the background and takes a minute. Reload this page to see the figures.', 'insightweb' ) );
	} elseif ( 'connected' === $conn ) {
		$state = insightweb_state( 'empty', __( 'No Search Console rows stored yet', 'insightweb' ), __( 'Search Console is connected. The chart fills in after the next daily import.', 'insightweb' ) );
	} else {
		$connect = insightweb_btn( __( 'Open Connections', 'insightweb' ), 'plug', array( 'href' => insightweb_si_url( 'settings' ) . '#iw-conn', 'variant' => 'primary' ) );
		$state   = insightweb_state( 'empty', __( 'No figures yet', 'insightweb' ), __( 'The chart fills in after the first Search Console import. Connect Search Console to start it.', 'insightweb' ), $connect );
	}
	echo '<div class="postbox"><div class="postbox-header">' . insightweb_h( 2, __( 'Clicks per day', 'insightweb' ), 'bar-chart' ) . '</div><div class="inside">' . $state . '</div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	$head = array( __( 'Clicks', 'insightweb' ), __( 'Impressions', 'insightweb' ), __( 'Position', 'insightweb' ) );
	foreach ( array( array( __( 'Top pages', 'insightweb' ), __( 'Page', 'insightweb' ), 'file-text' ), array( __( 'Top searches', 'insightweb' ), __( 'Search', 'insightweb' ), 'search' ) ) as $def ) {
		echo '<div class="postbox"><div class="postbox-header">' . insightweb_h( 2, $def[0], $def[2] ) . '</div><div class="inside"><table class="insightweb-table"><thead><tr><th scope="col">' . esc_html( $def[1] ) . '</th>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		foreach ( $head as $h ) {
			echo '<th scope="col">' . esc_html( $h ) . '</th>';
		}
		echo '</tr></thead><tbody><tr><td colspan="4">' . insightweb_state( 'empty', __( 'Nothing here yet', 'insightweb' ), __( 'Rows appear after the first Search Console import.', 'insightweb' ) ) . '</td></tr></tbody></table></div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
}

/** "Count now": a small form that asks for a fresh count of the stored figures (one background event, never a count in the request). */
function insightweb_overview_count_now_html(): string {
	if ( ! current_user_can( insightweb_si_cap() ) ) {
		return '';
	}
	$msg = isset( $_GET['counting'] ) ? '<p class="description" role="status">' . esc_html__( 'A count is running in the background. The numbers change when it is done.', 'insightweb' ) . '</p>' : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- message only.
	return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="insightweb-actions"><input type="hidden" name="action" value="insightweb_count_now">' . wp_nonce_field( 'insightweb_count_now', '_wpnonce', true, false ) . insightweb_btn( __( 'Count now', 'insightweb' ), 'refresh', array( 'type' => 'submit' ) ) . '</form>' . $msg;
}

add_action(
	'admin_post_insightweb_count_now',
	function () {
		if ( ! current_user_can( insightweb_si_cap() ) || ! check_admin_referer( 'insightweb_count_now' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'insightweb' ), 403 );
		}
		if ( function_exists( 'insightweb_dash_request' ) ) {
			insightweb_dash_request();
		}
		wp_safe_redirect( add_query_arg( 'counting', 1, insightweb_si_url( 'overview' ) ) );
		exit;
	}
);
