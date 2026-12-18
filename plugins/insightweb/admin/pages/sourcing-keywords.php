<?php
/**
 * Keywords → Sourcing keywords: the sub-tab strip, the window switch and the table (owner, 18 Dec 2026: the tab is InsightWeb's).
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter(
	'set_screen_option_insightweb_sourcing_keywords_per_page',
	function ( $keep, $option, $value ) {
		return max( 10, min( 500, (int) $value ) );
	},
	10,
	3
);

/** The lazy-loaded list table class: Screen Options asks it for the columns before the page prints. */
add_action(
	'admin_init',
	function () {
		require_once __DIR__ . '/../tables/class-insightweb-sourcing-table.php';
	}
);

/** Whether the request asks for the Sourcing keywords sub-tab: sub=sourcing, or the old address tab=sourcing. */
function insightweb_sk_requested(): bool {
	// phpcs:disable WordPress.Security.NonceVerification -- navigation only.
	$sub = isset( $_GET['sub'] ) ? sanitize_key( wp_unslash( $_GET['sub'] ) ) : '';
	$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
	// phpcs:enable
	return 'sourcing' === $sub || 'sourcing' === $tab;
}

/**
 * The sub-tabs of Keywords as pills (links), the same component as the Settings groups.
 *
 * @param bool $on_sourcing The Sourcing keywords view is open.
 */
function insightweb_keywords_subtabs_html( bool $on_sourcing ): string {
	$items = array(
		array( insightweb_si_url( 'keywords' ), __( 'Keywords', 'insightweb' ), ! $on_sourcing ),
		array( add_query_arg( 'sub', 'sourcing', insightweb_si_url( 'keywords' ) ), __( 'Sourcing keywords', 'insightweb' ), $on_sourcing ),
	);
	$out   = '<div class="insightweb-pills insightweb-subtabs" role="group" aria-label="' . esc_attr__( 'Keyword views', 'insightweb' ) . '">';
	foreach ( $items as $i ) {
		$out .= '<a class="insightweb-pill insightweb-pill--choice' . ( $i[2] ? ' is-on' : '' ) . '" href="' . esc_url( $i[0] ) . '"' . ( $i[2] ? ' aria-current="true"' : '' ) . '>' . esc_html( $i[1] ) . '</a>';
	}
	return $out . '</div>';
}

/**
 * The CSV of the selected rows, when the request asks for it: Export selected. Null when it does not; an error when it may not.
 *
 * @return array{csv:string,file:string}|WP_Error|null
 */
function insightweb_sk_export_build() {
	// phpcs:disable WordPress.Security.NonceVerification -- the nonce is checked below, before any row is read.
	$act = '';
	foreach ( array( 'action', 'action2' ) as $f ) {
		$v = isset( $_REQUEST[ $f ] ) ? sanitize_key( wp_unslash( $_REQUEST[ $f ] ) ) : '';
		if ( 'export_csv' === $v ) {
			$act = $v;
		}
	}
	if ( '' === $act ) {
		return null;
	}
	if ( ! current_user_can( insightweb_si_cap() ) ) {
		return new WP_Error( 'forbidden', __( 'Not allowed.', 'insightweb' ) );
	}
	$nonce = isset( $_REQUEST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) ) : '';
	if ( ! wp_verify_nonce( $nonce, 'bulk-sourcing-keywords' ) ) {
		return new WP_Error( 'bad_nonce', __( 'The link has expired. Reload the page and try again.', 'insightweb' ) );
	}
	$picked = isset( $_REQUEST['sk'] ) ? array_map( 'sanitize_text_field', array_map( 'strval', (array) wp_unslash( $_REQUEST['sk'] ) ) ) : array();
	// phpcs:enable
	if ( ! $picked ) {
		return new WP_Error( 'none', __( 'Select at least one keyword to export.', 'insightweb' ) );
	}
	require_once __DIR__ . '/../tables/class-insightweb-sourcing-table.php';
	$table = new InsightWeb_SI_Sourcing_Table();
	$table->prepare_items();
	return array(
		'csv'  => insightweb_si_sk_csv( $table->export_columns(), $table->selected_rows( $picked ), array( $table, 'plain_cell' ) ),
		'file' => insightweb_si_sk_csv_name( wp_date( 'Y-m-d' ) ),
	);
}

/** Before output: send the CSV, or go back to the list when there is nothing to send. */
function insightweb_sk_export_maybe(): void {
	$r = insightweb_sk_export_build();
	if ( null === $r ) {
		return;
	}
	if ( is_wp_error( $r ) ) {
		if ( 'none' === $r->get_error_code() ) {
			wp_safe_redirect( add_query_arg( 'none', 1, insightweb_si_sk_url( insightweb_si_url( 'keywords' ), '28d' ) ) );
			exit;
		}
		wp_die( esc_html( $r->get_error_message() ), '', array( 'response' => 403 ) );
	}
	nocache_headers();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="' . $r['file'] . '"' );
	echo "\xEF\xBB\xBF" . $r['csv']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a CSV file, not HTML.
	exit;
}

/** The 28 days / 3 months switch: links, the choice in the address. */
function insightweb_sk_period_html( string $period ): string {
	$base = insightweb_si_url( 'keywords' );
	$q    = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- navigation only.
	$keep = function ( string $url ) use ( $q ): string { // The search and the sort stay when the window changes; the page starts again.
		$extra = array();
		foreach ( array( 'orderby', 'order' ) as $k ) {
			$v = isset( $_GET[ $k ] ) ? sanitize_key( wp_unslash( $_GET[ $k ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- navigation only.
			if ( '' !== $v ) {
				$extra[ $k ] = $v;
			}
		}
		if ( '' !== $q ) {
			$extra['s'] = rawurlencode( $q );
		}
		return $extra ? add_query_arg( $extra, $url ) : $url;
	};
	$out  = '<div class="insightweb-pills insightweb-subtabs" role="group" aria-label="' . esc_attr__( 'Period', 'insightweb' ) . '">';
	foreach ( insightweb_si_sk_periods() as $key => $label ) {
		$on   = $key === $period;
		$out .= '<a class="insightweb-pill insightweb-pill--choice' . ( $on ? ' is-on' : '' ) . '" href="' . esc_url( $keep( insightweb_si_sk_url( $base, $key ) ) ) . '"' . ( $on ? ' aria-current="true"' : '' ) . '>' . esc_html( $label ) . '</a>';
	}
	return $out . '</div>';
}

/** The Sourcing keywords view. */
function insightweb_page_sourcing_keywords(): void {
	require_once __DIR__ . '/../tables/class-insightweb-sourcing-table.php';
	$table = new InsightWeb_SI_Sourcing_Table();
	$table->prepare_items();
	$state = $table->state();
	echo '<p>' . esc_html__( 'Keywords with a sourcing role, with the items SourceWeb fetched and published for each and how they do in Search Console. The page figures cover the items published for the keyword.', 'insightweb' ) . '</p>';
	if ( 'invalid' === $state['state'] ) {
		wp_admin_notice( esc_html__( 'SourceWeb changed the report this tab reads, so Fetched and Published have no figures until InsightWeb is updated.', 'insightweb' ), array( 'type' => 'warning', 'additional_classes' => array( 'inline' ) ) );
	} elseif ( 'absent' === $state['state'] ) {
		wp_admin_notice( esc_html__( 'SourceWeb is not active here, so Fetched and Published are not available. The Search Console figures are InsightWeb\'s own.', 'insightweb' ), array( 'type' => 'info', 'additional_classes' => array( 'inline' ) ) );
	}
	if ( $table->page_data_stale() ) {
		wp_admin_notice( esc_html__( 'Search Console has not run in the last 28 days, so the page figures are empty.', 'insightweb' ), array( 'type' => 'warning', 'additional_classes' => array( 'inline' ) ) );
	}
	echo insightweb_sk_period_html( $table->period() ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped where built.
	echo '<form method="get"><input type="hidden" name="page" value="' . esc_attr( INSIGHTWEB_SI_SLUG ) . '"><input type="hidden" name="tab" value="keywords"><input type="hidden" name="sub" value="sourcing">';
	if ( '28d' !== $table->period() ) {
		echo '<input type="hidden" name="period" value="' . esc_attr( $table->period() ) . '">';
	}
	foreach ( array( 'orderby', 'order' ) as $k ) { // The sort survives a new search.
		$v = isset( $_GET[ $k ] ) ? sanitize_key( wp_unslash( $_GET[ $k ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- navigation only.
		if ( '' !== $v ) {
			echo '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '">';
		}
	}
	insightweb_table_toolbar( $table, __( 'Search keywords', 'insightweb' ), 'insightweb-sk' );
	echo '</form>';
}
