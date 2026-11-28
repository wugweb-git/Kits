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
 * The chart as an inline SVG of bars (no script, no remote file). Pure.
 *
 * @param array $points Each {label, value}.
 * @return string SVG markup (escaped).
 */
function insightweb_overview_chart_svg( array $points ): string {
	$n = count( $points );
	if ( $n < 2 ) {
		return '';
	}
	$max = max( 1, (int) max( array_column( $points, 'value' ) ) );
	$w   = 600;
	$h   = 120;
	$bw  = $w / $n;
	$out = '<svg class="iw-chart" viewBox="0 0 ' . $w . ' ' . $h . '" preserveAspectRatio="none" role="img" aria-label="' . esc_attr__( 'Clicks per day', 'insightweb' ) . '">';
	foreach ( array_values( $points ) as $i => $p ) {
		$bh   = max( 1, round( ( (int) $p['value'] / $max ) * ( $h - 4 ) ) );
		$out .= '<rect x="' . round( $i * $bw + 1, 2 ) . '" y="' . ( $h - $bh ) . '" width="' . max( 1, round( $bw - 2, 2 ) ) . '" height="' . $bh . '" fill="#111"><title>' . esc_attr( $p['label'] . ': ' . number_format_i18n( (int) $p['value'] ) ) . '</title></rect>';
	}
	return $out . '</svg>';
}

/**
 * A table of at most 10 rows with a View all button. Pure.
 *
 * @param string $title    Card title.
 * @param array  $head     Column labels.
 * @param array  $rows     Rows: arrays of already-escaped cell HTML.
 * @param string $all_url  Where View all goes ('' for none).
 * @param string $all_label Button label.
 */
function insightweb_overview_table_html( string $title, array $head, array $rows, string $all_url, string $all_label ): string {
	if ( ! $rows ) {
		return '';
	}
	$out = '<div class="postbox"><div class="postbox-header"><h2 class="hndle">' . esc_html( $title ) . '</h2></div><div class="inside"><div class="iw-table-wrap"><table class="iw-table"><thead><tr>';
	foreach ( $head as $h ) {
		$out .= '<th scope="col">' . esc_html( $h ) . '</th>';
	}
	$out .= '</tr></thead><tbody>';
	foreach ( array_slice( $rows, 0, 10 ) as $r ) {
		$out .= '<tr><td>' . implode( '</td><td>', $r ) . '</td></tr>';
	}
	$out .= '</tbody></table></div>';
	if ( '' !== $all_url ) {
		$out .= '<p><a class="button" role="button" href="' . esc_url( $all_url ) . '">' . esc_html( $all_label ) . '</a></p>';
	}
	return $out . '</div></div>';
}

/** Draw the top section from the dashboard payload. */
function insightweb_overview_native_top( array $p ): void {
	$ranges = (array) $p['ranges'];
	$range  = isset( $_GET['range'] ) ? (int) $_GET['range'] : 28; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which range to show.
	if ( ! isset( $ranges[ $range ] ) ) {
		$range = 28;
	}
	$r = $ranges[ $range ] ?? null;
	if ( ! $r || ! empty( $r['empty'] ) ) {
		return;
	}
	echo '<p class="iw-chips" role="group" aria-label="' . esc_attr__( 'Time range', 'insightweb' ) . '">';
	foreach ( array( 7, 28, 90 ) as $d ) {
		/* translators: %d: number of days. */
		echo '<a class="button' . ( $d === $range ? ' button-primary' : '' ) . '" role="button" href="' . esc_url( add_query_arg( 'range', $d, insightweb_si_url( 'overview' ) ) ) . '"' . ( $d === $range ? ' aria-current="true"' : '' ) . '>' . esc_html( sprintf( __( '%d days', 'insightweb' ), $d ) ) . '</a> ';
	}
	echo '</p><div class="iw-kpis">';
	foreach ( $r['tiles'] as $t ) {
		echo '<div class="iw-kpi"><span class="iw-kpi__label">' . esc_html( $t['label'] ) . '</span><strong class="iw-kpi__value">' . esc_html( $t['value'] ) . '</strong>';
		if ( '' !== (string) $t['delta'] ) {
			echo '<span class="iw-kpi__delta">' . esc_html( $t['delta'] ) . '</span>';
		}
		echo '</div>';
	}
	echo '</div>';
	$svg = insightweb_overview_chart_svg( (array) $r['chart'] );
	if ( '' !== $svg ) {
		echo '<div class="postbox"><div class="postbox-header"><h2 class="hndle">' . esc_html__( 'Clicks per day', 'insightweb' ) . '</h2></div><div class="inside">' . $svg . '</div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
	$pages = array();
	foreach ( (array) $r['topPages'] as $x ) {
		$pages[] = array( '' !== $x['url'] ? '<a href="' . esc_url( $x['url'] ) . '">' . esc_html( $x['title'] ) . '</a>' : esc_html( $x['title'] ), esc_html( $x['clicks'] ), esc_html( $x['impr'] ), esc_html( $x['pos'] ) );
	}
	$queries = array();
	foreach ( (array) $r['topQueries'] as $x ) {
		$queries[] = array( esc_html( $x['title'] ), esc_html( $x['clicks'] ), esc_html( $x['impr'] ), esc_html( $x['pos'] ) );
	}
	$head = array( __( 'Clicks', 'insightweb' ), __( 'Impressions', 'insightweb' ), __( 'Position', 'insightweb' ) );
	echo insightweb_overview_table_html( __( 'Top pages', 'insightweb' ), array_merge( array( __( 'Page', 'insightweb' ) ), $head ), $pages, isset( insightweb_si_extra_tabs()['pages'] ) ? insightweb_si_url( 'pages' ) : '', __( 'View all pages', 'insightweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- cells escaped above.
	echo insightweb_overview_table_html( __( 'Top searches', 'insightweb' ), array_merge( array( __( 'Search', 'insightweb' ) ), $head ), $queries, insightweb_si_url( 'keywords' ), __( 'View all keywords', 'insightweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- cells escaped above.
}
