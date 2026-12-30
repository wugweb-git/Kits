<?php
/**
 * Overview → Request indexing section.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Overview box: the Request indexing list, as a table: page, why it is not indexed, impressions, and a Requested button.
 * At most 10 rows. A page marked Requested is left off for 14 days; a noindex page is never listed. Stored data only: the
 * list sends nothing to Google.
 */
function insightweb_section_overview_request_indexing(): void {
	$now       = time();
	$requested = insightweb_request_requested_map( (array) get_option( INSIGHTWEB_REQUEST_LOG_OPTION, array() ) );
	// Ask for as many extra rows as are left off, so up to 10 still show.
	$rows = insightweb_request_filter( insightweb_si_request_list( 10 + insightweb_request_recent_count( $requested, $now ) ), $requested, $now, 10 );
	$can  = current_user_can( insightweb_si_cap() );

	echo '<p class="description">' . esc_html__( 'Ask Google for these by hand: Search Console → URL Inspection → Request indexing. Then press Requested here.', 'insightweb' ) . '</p>';
	if ( ! $rows ) { // nothing to ask for: the same card, empty
		echo '<div class="insightweb-table-wrap" tabindex="0" role="region" aria-label="' . esc_attr__( 'Pages to request indexing for', 'insightweb' ) . '"><table class="insightweb-table"><thead><tr><th scope="col">' . esc_html__( 'Page', 'insightweb' ) . '</th><th scope="col">' . esc_html__( 'State', 'insightweb' ) . '</th><th scope="col">' . esc_html__( 'Impressions', 'insightweb' ) . '</th><th scope="col">' . esc_html__( 'Request', 'insightweb' ) . '</th></tr></thead><tbody><tr><td colspan="4">' . insightweb_state( 'empty', __( 'Nothing to request', 'insightweb' ), __( 'No inspected page is waiting to be indexed.', 'insightweb' ) ) . '</td></tr></tbody></table></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		return;
	}
	echo '<div class="insightweb-table-wrap" tabindex="0" role="region" aria-label="' . esc_attr__( 'Pages to request indexing for', 'insightweb' ) . '"><table class="insightweb-table"><thead><tr><th scope="col">' . esc_html__( 'Page', 'insightweb' ) . '</th><th scope="col">' . esc_html__( 'State', 'insightweb' ) . '</th><th scope="col">' . esc_html__( 'Impressions', 'insightweb' ) . '</th><th scope="col">' . esc_html__( 'Request', 'insightweb' ) . '</th></tr></thead><tbody>';
	foreach ( $rows as $r ) {
		$why  = '' !== (string) $r['reason'] ? (string) $r['reason'] : __( 'Not indexed', 'insightweb' );
		$form = '';
		if ( $can ) {
			$form = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="insightweb-actions"><input type="hidden" name="action" value="insightweb_request_done"><input type="hidden" name="path" value="' . esc_attr( (string) $r['path'] ) . '">' . wp_nonce_field( 'insightweb_request_done', '_wpnonce', true, false ) . '<button type="submit" class="button">' . esc_html__( 'Requested', 'insightweb' ) . '</button></form>';
		}
		echo '<tr><td><a href="' . esc_url( home_url( $r['path'] ) ) . '">' . esc_html( $r['path'] ) . '</a></td><td>' . esc_html( $why ) . '</td><td>' . esc_html( number_format_i18n( (int) $r['impr'] ) ) . '</td><td>' . $form . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the form is escaped where built.
	}
	echo '</tbody></table></div>';
	if ( isset( insightweb_si_extra_tabs()['pages'] ) ) {
		echo '<p class="insightweb-actions">' . insightweb_btn( __( 'View all', 'insightweb' ), 'arrow-right', array( 'href' => insightweb_si_url( 'pages' ) ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
}

/**
 * "Requested": writes one history line for a page that is listed now (not noindex, not indexed). Capability and nonce
 * are checked first. Nothing is sent to Google.
 */
function insightweb_request_done_post(): void {
	if ( ! current_user_can( insightweb_si_cap() ) || ! check_admin_referer( 'insightweb_request_done' ) ) {
		wp_die( esc_html__( 'Not allowed.', 'insightweb' ), 403 );
	}
	$path  = (string) wp_unslash( $_POST['path'] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- checked against the listed pages below.
	$state = insightweb_si_index_states()[ $path ] ?? null;
	if ( ! insightweb_request_path_ok( $path ) || null === $state || $state[0] || insightweb_request_is_noindex( (string) $state[1] ) ) {
		wp_die( esc_html__( 'That page is not on the list.', 'insightweb' ), 400 );
	}
	$now = time();
	$log = (array) get_option( INSIGHTWEB_REQUEST_LOG_OPTION, array() );
	update_option( INSIGHTWEB_REQUEST_LOG_OPTION, insightweb_request_log_add( $log, $path, $now, get_current_user_id() ), false );
	if ( function_exists( 'insightweb_index_recheck_add' ) ) {
		insightweb_index_recheck_add( $path, $now, (bool) $state[0] );
	}
	wp_safe_redirect( add_query_arg( 'requested', 1, insightweb_si_url( 'overview' ) ) );
	exit;
}

add_action( 'admin_post_insightweb_request_done', 'insightweb_request_done_post' );
