<?php
/**
 * admin-ajax insightweb_box: one Overview box at a time, loaded after the page (assets/admin/insightweb-screen.js retries it).
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether an Overview box has nothing to show. A box with list rows has content, whatever its first words are: the
 * Recommendations preview opens with "No run is stored yet", and a stored row can open with "No ... yet". Otherwise the
 * box is empty when it has no text, or says so in the empty-state wording.
 *
 * @param string $html The box's HTML.
 */
function insightweb_overview_box_is_empty( string $html ): bool {
	if ( false !== stripos( $html, '<li' ) ) {
		return false;
	}
	$text = trim( wp_strip_all_tags( $html ) );
	return '' === $text || (bool) preg_match( '/^(nothing yet|no [^.]* yet|not run yet|not recorded|no trending terms)/i', $text );
}

/** One Overview box as HTML, empty ones say so (every section stays on the page, as on the earlier Overview). */
function insightweb_overview_section_html( string $key ): string {
	$boxes = insightweb_overview_sections();
	if ( ! isset( $boxes[ $key ] ) || ! is_callable( $boxes[ $key ][1] ) ) {
		return '';
	}
	ob_start();
	call_user_func( $boxes[ $key ][1] );
	$html = (string) ob_get_clean();
	if ( insightweb_overview_box_is_empty( $html ) ) {
		$html = '<p class="description">' . esc_html__( 'Nothing here yet. It fills in when its figures arrive.', 'insightweb' ) . '</p>';
	}
	// Same table wrapper as the screen itself, so a wide table scrolls inside its box (screen.php does this for the page).
	return insightweb_wrap_tables( $html, 'insightweb-table-wrap--in-box' );
}

/** admin-ajax insightweb_box: returns one Overview box. Needs the screen's capability and the page's nonce; reads only. */
function insightweb_overview_section_ajax(): void {
	check_ajax_referer( 'insightweb_box', 'nonce' );
	if ( ! current_user_can( insightweb_si_cap() ) ) {
		wp_send_json_error( array( 'message' => __( 'Not allowed.', 'insightweb' ) ), 403 );
	}
	$key  = isset( $_POST['box'] ) ? sanitize_key( wp_unslash( $_POST['box'] ) ) : '';
	$html = insightweb_overview_section_html( $key );
	if ( '' === $html ) {
		wp_send_json_error( array( 'message' => __( 'Unknown section.', 'insightweb' ) ), 404 );
	}
	wp_send_json_success( array( 'html' => $html ) );
}

add_action( 'wp_ajax_insightweb_box', 'insightweb_overview_section_ajax' );
