<?php
/**
 * Overview → Recommendations section, placed right after Priorities (the rules are in includes/functions/recommendations.php).
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Overview box: the top five open ones (done and rejected ones live on the Recommendations tab). Nothing when none is open. */
function insightweb_section_overview_recommendations(): void {
	$all  = function_exists( 'insightweb_rec_open' ) ? insightweb_rec_open( 200 ) : insightweb_recommendations( 10 );
	$list = array_slice( $all, 0, 5 );
	if ( ! $list ) {
		return;
	}
	$ai = current_user_can( 'manage_options' ) && '' !== insightweb_ai_text_source();
	echo '<ul class="insightweb-recs">';
	foreach ( $list as $r ) {
		echo '<li id="insightweb-rec-' . esc_attr( $r['id'] ) . '"><strong>' . esc_html( $r['title'] ) . '</strong><br>' . esc_html( $r['detail'] );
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
	if ( isset( insightweb_si_extra_tabs()['recommendations'] ) ) {
		/* translators: %d: number of open recommendations. */
		echo '<p class="insightweb-actions">' . insightweb_btn( sprintf( __( 'View all (%d open)', 'insightweb' ), count( $all ) ), 'arrow-right', array( 'href' => insightweb_si_url( 'recommendations' ) ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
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
