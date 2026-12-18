<?php
/**
 * Overview → Recommendations section, placed right after Priorities (the rules are in includes/functions/recommendations.php).
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Overview box: the top few open ones from the store, fix first before the ranked list, with a link to all of them.
 * It reads only: nothing is written when the Overview opens. Before the first run it says so, and shows today's list
 * worked out on the fly as a preview. Decisions and the other states are on the Recommendations tab.
 */
function insightweb_section_overview_recommendations(): void {
	$ready   = function_exists( 'insightweb_rec_ready' ) && insightweb_rec_ready();
	$run     = $ready ? insightweb_rec_last_run() : array();
	$preview = ! $run;
	$latest  = $ready && $run && function_exists( 'insightweb_rec_latest_attempt' ) ? insightweb_rec_latest_attempt() : array();
	if ( $latest && 'failed' === (string) $latest['status'] && 0 === (int) $latest['accepted'] ) {
		$why = insightweb_rec_attempt_rules( (string) $latest['attempt_id'] )['why'];
		echo '<p class="description">' . esc_html( insightweb_rec_view_failed_line( $why, wp_date( get_option( 'date_format' ), insightweb_rec_unix( (string) $latest['ran_at'] ) ), wp_date( get_option( 'date_format' ), insightweb_rec_unix( (string) $run['ran_at'] ) ) ) ) . '</p>';
	}
	$tab     = isset( insightweb_si_extra_tabs()['recommendations'] );
	if ( $preview ) {
		$views = insightweb_rec_view_groups( insightweb_recommendations( 10 ) );
		$open  = count( $views );
		$list  = array_slice( $views, 0, 5 );
		if ( ! $list ) {
			return;
		}
		echo '<p class="description">' . esc_html__( 'No run is stored yet: the first one happens with the next daily job. This is a preview, worked out now and not saved.', 'insightweb' ) . '</p>';
	} else {
		$rows  = insightweb_rec_list( '', 'open' );
		$open  = count( $rows );
		$list  = insightweb_rec_view_top( insightweb_rec_view_groups( insightweb_rec_view_open_rows( $rows, insightweb_rec_track_map( insightweb_rec_track_counts() ) ) ), 5 );
		if ( ! $list ) {
			return;
		}
	}
	$ai = current_user_can( 'manage_options' ) && '' !== insightweb_ai_text_source();
	echo '<ul class="insightweb-recs">';
	foreach ( $list as $r ) {
		$meta = array_filter( array( 'fix_first' === $r['place'] ? __( 'Fix first', 'insightweb' ) : '', $r['impact_text'], 'ranked' === $r['place'] ? $r['confidence_text'] : '' ), 'strlen' );
		echo '<li id="insightweb-rec-' . esc_attr( $r['id'] ) . '"><strong>' . esc_html( $r['title'] ) . '</strong>' . ( $meta ? ' <span class="insightweb-rec__meta">' . esc_html( implode( ' · ', $meta ) ) . '</span>' : '' ) . '<br>' . esc_html( $r['detail'] );
		if ( $r['not_evaluated'] ) {
			echo ' ' . insightweb_pill( 'warning', __( 'Not checked in the latest run', 'insightweb' ), 'warning', 'sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		}
		if ( $r['stale'] ) {
			echo ' ' . insightweb_pill( 'neutral', __( 'Out of date: the last check is more than four weeks old. Run the checks again.', 'insightweb' ), 'minus', 'sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		}
		$ex = $ai ? get_transient( insightweb_rec_explain_key( $r['id'] ) ) : false;
		if ( is_array( $ex ) ) {
			echo '<div class="insightweb-rec-ai"><em>' . esc_html( isset( $ex['error'] ) ? $ex['error'] : __( 'AI explanation', 'insightweb' ) ) . '</em>' . ( isset( $ex['text'] ) ? '<br>' . nl2br( esc_html( $ex['text'] ) ) : '' ) . '</div>';
		}
		if ( $ai ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="insightweb_explain"><input type="hidden" name="rec" value="' . esc_attr( $r['id'] ) . '">';
			wp_nonce_field( 'insightweb_explain' );
			echo '<button type="submit" class="button button-small">' . esc_html__( 'Explain with AI', 'insightweb' ) . '</button></form>';
		}
		echo '</li>';
	}
	echo '</ul>';
	if ( $tab ) {
		/* translators: %d: number of open recommendations. */
		echo '<p class="insightweb-actions">' . insightweb_btn( $preview ? __( 'View the preview', 'insightweb' ) : sprintf( __( 'View all (%d open)', 'insightweb' ), $open ), 'arrow-right', array( 'href' => insightweb_si_url( 'recommendations' ) ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
	if ( $ai ) {
		echo '<p class="description">' . esc_html( insightweb_ai_sent_notice() ) . '</p>';
	}
}

/**
 * Add the box to the Overview list, after Priorities when it is there. Hooked to insightweb_overview_sections.
 *
 * @param mixed $boxes key => [ title, callback ].
 * @return array
 */
function insightweb_overview_add_recommendations( $boxes ) {
	$boxes = is_array( $boxes ) ? $boxes : array();
	$box   = array( 'recommendations' => array( __( 'Recommendations', 'insightweb' ), 'insightweb_section_overview_recommendations' ) );
	if ( ! isset( $boxes['priorities'] ) ) {
		return $box + $boxes;
	}
	$out = array();
	foreach ( $boxes as $k => $v ) {
		$out[ $k ] = $v;
		if ( 'priorities' === $k ) {
			$out += $box;
		}
	}
	return $out;
}

add_filter( 'insightweb_si_overview_boxes', 'insightweb_overview_add_recommendations' );
