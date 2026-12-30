<?php
/**
 * The Keywords page: screen options, saving priority overrides, tracking and decisions, and the keyword list.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter(
	'set_screen_option_insightweb_keywords_per_page',
	function ( $keep, $option, $value ) {
		return max( 10, min( 500, (int) $value ) );
	},
	10,
	3
);

// Sync the 10 optional evidence columns (Section 14.5.7.3) with WordPress Screen Options by default.
add_filter(
	'default_hidden_columns',
	function ( array $hidden, $screen ) {
		if ( ! is_object( $screen ) || false === strpos( (string) ( $screen->id ?? '' ), 'insightweb' ) ) {
			return $hidden;
		}
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'overview'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- screen tab check only.
		if ( 'keywords' !== $tab || ! class_exists( 'InsightWeb_SI_Keywords_Table' ) ) {
			return $hidden;
		}
		if ( method_exists( 'InsightWeb_SI_Keywords_Table', 'default_hidden_columns' ) ) {
			return array_values( array_unique( array_merge( $hidden, InsightWeb_SI_Keywords_Table::default_hidden_columns() ) ) );
		}
		return $hidden;
	},
	10,
	2
);

/** Bulk and row priority overrides. The only write this screen makes, and only to Search Insights' own table. */
function insightweb_keywords_save_overrides(): void {
	$action = '';
	foreach ( array( 'insightweb_kw', 'action', 'action2' ) as $field ) {
		$v = isset( $_REQUEST[ $field ] ) ? sanitize_key( wp_unslash( $_REQUEST[ $field ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- checked below before any change.
		if ( 0 === strpos( $v, 'override_' ) ) {
			$action = $v;
			break;
		}
	}
	if ( ! $action ) {
		return;
	}
	check_admin_referer( 'bulk-keywords' );
	if ( ! current_user_can( insightweb_si_cap() ) ) {
		wp_die( esc_html__( 'Not allowed.', 'insightweb' ), 403 );
	}
	$ids = array_filter( array_map( 'intval', (array) wp_unslash( $_REQUEST['kw'] ?? array() ) ) );
	if ( ! $ids ) {
		wp_safe_redirect( add_query_arg( 'none', 1, insightweb_si_return_url( 'keywords' ) ) );
		exit;
	}
	$set = array(
		'override_p1'    => 'P1',
		'override_p2'    => 'P2',
		'override_p3'    => 'P3',
		'override_clear' => '',
	);
	if ( $ids && isset( $set[ $action ] ) ) {
		global $wpdb;
		$t  = insightweb_si_table( 'keywords' );
		$in = implode( ',', array_map( 'intval', $ids ) );
		$wpdb->query( $wpdb->prepare( "UPDATE %i SET priority_override = %s WHERE id IN ({$in})", $t, $set[ $action ] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- integers.
	}
	$back = remove_query_arg( array( 'insightweb_kw', 'kw', '_wpnonce', '_wp_http_referer', 'action', 'action2' ), wp_get_referer() ? wp_get_referer() : insightweb_si_url( 'keywords' ) );
	wp_safe_redirect( add_query_arg( 'updated', count( $ids ), $back ) );
	exit;
}

/**
 * Stop tracking, track again, and reopen a decided suggestion (observations, item 3 and 4). Each changes one stored
 * flag: the Tracked bit of roles, or the dismissed flag. Nothing is deleted, and the decision's history stays.
 */
function insightweb_keywords_save_tracking(): void {
	$action = '';
	foreach ( array( 'insightweb_kw', 'action', 'action2' ) as $field ) {
		$v = isset( $_REQUEST[ $field ] ) ? sanitize_key( wp_unslash( $_REQUEST[ $field ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- checked below before any change.
		if ( in_array( $v, array( 'untrack', 'track', 'reopen' ), true ) ) {
			$action = $v;
			break;
		}
	}
	if ( ! $action ) {
		return;
	}
	check_admin_referer( 'bulk-keywords' );
	if ( ! current_user_can( insightweb_si_cap() ) ) {
		wp_die( esc_html__( 'Not allowed.', 'insightweb' ), 403 );
	}
	$ids = array_filter( array_map( 'intval', (array) wp_unslash( $_REQUEST['kw'] ?? array() ) ) );
	if ( $ids ) {
		global $wpdb;
		$t   = insightweb_si_table( 'keywords' );
		$in  = implode( ',', array_map( 'intval', $ids ) );
		$now = insightweb_si_now();
		if ( 'reopen' === $action ) {
			foreach ( $ids as $kid ) {
				insightweb_kw_reopen( (int) $kid, 'owner' ); // Clears the reason and writes the history line.
			}
		} else {
			// Only the Tracked bit changes; the other role bits stay (insightweb_si_roles_with_tracked).
			if ( 'track' === $action ) {
				$wpdb->query( $wpdb->prepare( "UPDATE %i SET roles = roles | %d, updated = %s WHERE id IN ({$in})", $t, INSIGHTWEB_SI_ROLE_TRACKED, $now ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- integers.
			} else {
				$keep = insightweb_si_roles_with_tracked( 0xFFFFFFFF, false, INSIGHTWEB_SI_ROLE_TRACKED ); // every bit but Tracked
				$wpdb->query( $wpdb->prepare( "UPDATE %i SET roles = roles & %d, updated = %s WHERE id IN ({$in})", $t, $keep, $now ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- integers.
			}
		}
	}
	$back = remove_query_arg( array( 'insightweb_kw', 'kw', '_wpnonce', '_wp_http_referer', 'action', 'action2' ), wp_get_referer() ? wp_get_referer() : insightweb_si_url( 'keywords' ) );
	wp_safe_redirect( add_query_arg( 'updated', count( $ids ), $back ) );
	exit;
}

/**
 * Save "decided, no action" for one keyword, with its reason (observations, item 4). The suggestion stops showing as
 * open (the dismissed flag, which the Recommendations also respect); the reason is kept as an observation row (src
 * owner, metric decision, one per day), so the history stays.
 */
function insightweb_keywords_save_decision(): void {
	check_admin_referer( 'insightweb_kw_decide' );
	if ( ! current_user_can( insightweb_si_cap() ) ) {
		wp_die( esc_html__( 'Not allowed.', 'insightweb' ), 403 );
	}
	global $wpdb;
	$id     = isset( $_POST['kw'] ) ? absint( wp_unslash( $_POST['kw'] ) ) : 0;
	$clean  = insightweb_kw_disposition_clean( isset( $_POST['reason'] ) ? sanitize_key( wp_unslash( $_POST['reason'] ) ) : '', isset( $_POST['note'] ) ? sanitize_text_field( wp_unslash( $_POST['note'] ) ) : '' );
	$t      = insightweb_si_table( 'keywords' );
	$exists = $id && $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE id = %d', $t, $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	if ( ! $exists || null === $clean ) {
		wp_safe_redirect( add_query_arg( array( 'decide_kw' => $id, 'not_decided' => 1 ), insightweb_si_url( 'keywords' ) ) );
		exit;
	}
	insightweb_kw_decide( $id, $clean ); // The reason, the note and the figures it was decided on; one history line.
	wp_safe_redirect( add_query_arg( 'decided', 1, insightweb_si_url( 'keywords' ) ) );
	exit;
}

add_action( 'admin_post_insightweb_kw_decide', 'insightweb_keywords_save_decision' );

/** The form that records "decided, no action" for one keyword, shown above the list when a row asks for it. */
function insightweb_keywords_decision_form( int $id ): void {
	global $wpdb;
	$label = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT label FROM %i WHERE id = %d', insightweb_si_table( 'keywords' ), $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	if ( '' === $label ) {
		return;
	}
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="insightweb_kw_decide"><input type="hidden" name="kw" value="' . (int) $id . '">';
	wp_nonce_field( 'insightweb_kw_decide' );
	echo '<div class="insightweb-card">';
	/* translators: %s: keyword. */
	echo '<p><strong>' . esc_html( sprintf( __( 'Decided, no action: %s', 'insightweb' ), $label ) ) . '</strong></p>';
	$pick = '';
	foreach ( insightweb_kw_disposition_reasons() as $key => $text ) {
		$pick .= '<label><input type="radio" name="reason" value="' . esc_attr( $key ) . '" required> ' . esc_html( $text ) . '</label><br>';
	}
	echo insightweb_field( 'insightweb-kw-reason', __( 'Reason', 'insightweb' ), $pick, __( 'Decided keeps the keyword tracked and takes it off the open list. It reopens by itself if its figures change materially. Stop tracking is different: it takes the Tracked role off, and a decision does not.', 'insightweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	$page = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT page FROM %i WHERE id = %d', insightweb_si_table( 'keywords' ), $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	echo insightweb_field( 'insightweb-kw-note', __( 'Note', 'insightweb' ), '<input type="text" id="insightweb-kw-note" name="note" maxlength="200" list="insightweb-kw-pages"><datalist id="insightweb-kw-pages">' . ( '' !== $page ? '<option value="' . esc_attr( $page ) . '">' : '' ) . '</datalist>', __( 'For "Other": a note of 3 to 200 characters. For "Another page covers it": that page\'s path, for example /guide/agra/.', 'insightweb' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '</div>';
	echo '<p class="insightweb-actions">' . insightweb_submit( __( 'Save decision', 'insightweb' ), 'save', 'primary', 'submit' ) . insightweb_btn( __( 'Cancel', 'insightweb' ), 'x', array( 'href' => insightweb_si_url( 'keywords' ) ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '</form>';
}

/**
 * Read-only Keyword detail/evidence panel (Section 14.5.7.5).
 * Displays stored Keyword Rank model outputs, signal states, ownership, and figures — never recalculates.
 *
 * @param int $kw_id Keyword row ID.
 */
function insightweb_keywords_detail_panel( int $kw_id ): void {
	global $wpdb;
	$kw = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', insightweb_si_table( 'keywords' ), $kw_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	if ( ! is_array( $kw ) ) {
		return;
	}
	$sc = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE kw_id = %d', insightweb_si_table( 'scores' ), $kw_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$sc = is_array( $sc ) ? $sc : array();
	$rows = array(
		__( 'Keyword', 'insightweb' )          => (string) ( $kw['label'] ?? '' ),
		__( 'Priority', 'insightweb' )         => (string) ( $kw['priority_override'] ?: ( $kw['priority'] ?? '' ) ),
		__( 'Status', 'insightweb' )           => (string) ( $kw['status'] ?? '' ),
		__( 'Owning page', 'insightweb' )      => (string) ( $kw['page'] ?? '' ) ?: __( 'None', 'insightweb' ),
		__( 'Impressions', 'insightweb' )      => isset( $kw['impr28'] ) ? number_format_i18n( (int) $kw['impr28'] ) : __( 'Not yet', 'insightweb' ),
		__( 'Clicks', 'insightweb' )           => isset( $kw['clicks28'] ) ? number_format_i18n( (int) $kw['clicks28'] ) : __( 'Not yet', 'insightweb' ),
		__( 'Position', 'insightweb' )         => isset( $kw['pos28'] ) && null !== $kw['pos28'] ? number_format_i18n( (float) $kw['pos28'], 1 ) : __( 'Not yet', 'insightweb' ),
		__( 'KR Score', 'insightweb' )         => isset( $sc['score'] ) ? number_format_i18n( (float) $sc['score'], 1 ) : __( 'Not calculated', 'insightweb' ),
		__( 'Cohort', 'insightweb' )           => (string) ( $sc['kr_cohort'] ?? __( 'Not calculated', 'insightweb' ) ),
		__( 'KR Status', 'insightweb' )        => (string) ( $sc['kr_status'] ?? __( 'Not calculated', 'insightweb' ) ),
		__( 'Coverage', 'insightweb' )         => isset( $sc['kr_coverage'] ) ? number_format_i18n( (float) $sc['kr_coverage'], 1 ) . '%' : __( 'Not yet', 'insightweb' ),
		__( 'Signal states (D / O / M / E)', 'insightweb' ) => sprintf( '%s / %s / %s / %s', (string) ( $sc['kr_state_d'] ?? '—' ), (string) ( $sc['kr_state_o'] ?? '—' ), (string) ( $sc['kr_state_m'] ?? '—' ), (string) ( $sc['kr_state_e'] ?? '—' ) ),
		__( 'Input window', 'insightweb' )     => ! empty( $sc['kr_input_from'] ) ? sprintf( '%s → %s', (string) $sc['kr_input_from'], (string) ( $sc['kr_input_to'] ?? '' ) ) : __( 'Not yet', 'insightweb' ),
		__( 'Disposition', 'insightweb' )      => ! empty( $kw['disposition_reason'] ) ? (string) $kw['disposition_reason'] . ( ! empty( $kw['disposition_note'] ) ? ' — ' . (string) $kw['disposition_note'] : '' ) : __( 'None', 'insightweb' ),
	);
	echo '<div class="insightweb-card" role="region" aria-label="' . esc_attr__( 'Keyword evidence detail', 'insightweb' ) . '">';
	echo '<h2>' . esc_html( sprintf( /* translators: %s: keyword label. */ __( 'Evidence: %s', 'insightweb' ), (string) ( $kw['label'] ?? '' ) ) ) . '</h2>';
	echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Field', 'insightweb' ) . '</th><th scope="col">' . esc_html__( 'Stored value', 'insightweb' ) . '</th></tr></thead><tbody>';
	foreach ( $rows as $label => $val ) {
		echo '<tr><td><strong>' . esc_html( $label ) . '</strong></td><td>' . esc_html( $val ) . '</td></tr>';
	}
	echo '</tbody></table>';
	echo '<p class="insightweb-actions">' . insightweb_btn( __( 'Close detail', 'insightweb' ), 'x', array( 'href' => insightweb_si_url( 'keywords' ), 'size' => 'sm' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '</div>';
}

/** The Keywords tab: views, search and the list (bulk and row priority overrides). */
function insightweb_page_keywords(): void {
	echo insightweb_keywords_subtabs_html( insightweb_sk_requested() ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped where built.
	if ( insightweb_sk_requested() ) {
		insightweb_page_sourcing_keywords();
		return;
	}
	// phpcs:disable WordPress.Security.NonceVerification -- messages and the form only.
	if ( isset( $_GET['decided'] ) ) {
		wp_admin_notice( esc_html__( 'Decision saved: the suggestion no longer shows as open.', 'insightweb' ), array( 'type' => 'success', 'additional_classes' => array( 'inline' ) ) );
	}
	global $wpdb;
	$reopened = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE reopen_notice = 1', insightweb_si_table( 'keywords' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	if ( $reopened ) { // Shown once: the flag is cleared as it is shown.
		/* translators: %d: number of decided keywords reopened because their figures changed. */
		wp_admin_notice( esc_html( sprintf( _n( '%d decided keyword reopened: its figures changed materially.', '%d decided keywords reopened: their figures changed materially.', $reopened, 'insightweb' ), $reopened ) ), array( 'type' => 'info', 'additional_classes' => array( 'inline' ) ) );
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET reopen_notice = 0 WHERE reopen_notice = 1', insightweb_si_table( 'keywords' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
	if ( isset( $_GET['not_decided'] ) ) {
		wp_admin_notice( esc_html__( 'The decision was not saved: give a reason of 3 to 160 characters.', 'insightweb' ), array( 'type' => 'warning', 'additional_classes' => array( 'inline' ) ) );
	}
	if ( insightweb_si_trends_failed() ) { // One notice for the run, not "source failed" on every row (observations, item 7b).
		/* translators: %s: date and time of the refused request. */
		wp_admin_notice( esc_html( sprintf( __( 'Google Trends refused the last request (%s), so the Trends column has no figures from that run. This says nothing about demand.', 'insightweb' ), wp_date( 'j M Y, H:i', (int) ( insightweb_si_runs()['rising_trends_interest']['error']['time'] ?? 0 ) ) ) ), array( 'type' => 'info', 'additional_classes' => array( 'inline' ) ) );
	}
	if ( isset( $_GET['decide_kw'] ) && absint( wp_unslash( $_GET['decide_kw'] ) ) > 0 ) {
		insightweb_keywords_decision_form( absint( wp_unslash( $_GET['decide_kw'] ) ) );
	}
	if ( isset( $_GET['kw_detail'] ) && absint( wp_unslash( $_GET['kw_detail'] ) ) > 0 ) {
		insightweb_keywords_detail_panel( absint( wp_unslash( $_GET['kw_detail'] ) ) );
	}
	// Read-only B11 Branded vs Non-Branded summary (shown only when real stored totals exist).
	if ( function_exists( 'insightweb_si_gsc_get_branded' ) ) {
		$br = insightweb_si_gsc_get_branded();
		$bt = (array) ( $br['totals'] ?? array() );
		if ( ! empty( $bt['BRANDED'] ) || ! empty( $bt['NON_BRANDED'] ) ) {
			echo '<div class="iw-summary-card"><table class="widefat striped"><thead><tr>'
				. '<th scope="col">' . esc_html__( 'GSC Brand classification', 'insightweb' ) . '</th>'
				. '<th scope="col">' . esc_html__( 'Clicks', 'insightweb' ) . '</th>'
				. '<th scope="col">' . esc_html__( 'Impressions', 'insightweb' ) . '</th>'
				. '<th scope="col">' . esc_html__( 'Window', 'insightweb' ) . '</th>'
				. '</tr></thead><tbody>';
			foreach ( array( 'BRANDED' => __( 'Branded', 'insightweb' ), 'NON_BRANDED' => __( 'Non-branded', 'insightweb' ) ) as $bk => $bl ) {
				$brow = (array) ( $bt[ $bk ] ?? array() );
				echo '<tr><td><strong>' . esc_html( $bl ) . '</strong></td>'
					. '<td>' . esc_html( number_format_i18n( (int) ( $brow['clicks'] ?? 0 ) ) ) . '</td>'
					. '<td>' . esc_html( number_format_i18n( (int) ( $brow['impressions'] ?? 0 ) ) ) . '</td>'
					. '<td>' . esc_html( trim( $br['start'] . ' → ' . $br['end'] ) ) . '</td></tr>';
			}
			echo '</tbody></table></div>';
		}
	}
	// phpcs:enable
	$table = new InsightWeb_SI_Keywords_Table();
	$table->prepare_items();
	$table->views();
	echo '<form method="get"><input type="hidden" name="page" value="' . esc_attr( INSIGHTWEB_SI_SLUG ) . '"><input type="hidden" name="tab" value="keywords">';
	$view = isset( $_GET['view'] ) ? insightweb_si_view_alias( sanitize_key( wp_unslash( $_GET['view'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- navigation only. The spelling is canonical (owner observation 6).
	if ( $view ) {
		echo '<input type="hidden" name="view" value="' . esc_attr( $view ) . '">';
	}
	insightweb_table_toolbar( $table, __( 'Search keywords', 'insightweb' ), 'insightweb-kw', array( 'role', 'topic', 'page_type', 'path_section', 'focus_health', 'owner_flag' ) );
	echo '</form>';
}

/** The lazy-loaded list table class. */
add_action(
	'admin_init',
	function () {
		require_once __DIR__ . '/../tables/class-insightweb-keywords-table.php';
	}
);
