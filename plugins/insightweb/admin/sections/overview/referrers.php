<?php
/**
 * Overview → referrers section.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Overview box: every referring site and social source, 28 days and 3 months (owner, 31 Oct 2026). */
function insightweb_section_overview_referrers(): void {
	global $wpdb;
	if ( ! insightweb_si_ready() ) {
		echo '<p>' . esc_html__( 'Nothing yet.', 'insightweb' ) . '</p>';
		return;
	}
	$o     = insightweb_si_table( 'obs' );
	$today = new DateTimeImmutable( 'today', wp_timezone() );
	$d28   = $today->modify( '-28 days' )->format( 'Y-m-d' );
	$keep  = insightweb_si_keep_days();
	$d90   = $today->modify( "-{$keep} days" )->format( 'Y-m-d' ); // Daily rows are kept this long.
	$skip  = insightweb_si_ga4_skip_sql();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- fixed dates only ($skip: insightweb_si_ga4_skip_sql(), esc_sql'd constant dates).
	$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT txt, SUM(IF(metric = 'ref' AND d >= %s, value, 0)) s28, SUM(IF(metric = 'ref_eng' AND d >= %s, value, 0)) e28, SUM(IF(metric = 'ref_key' AND d >= %s, value, 0)) k28, SUM(IF(metric = 'ref', value, 0)) s90, MIN(d) since FROM %i WHERE src = 'ga4' AND metric IN ('ref', 'ref_eng', 'ref_key') AND period = 'day' AND d >= %s{$skip} GROUP BY txt", $d28, $d28, $d28, $o, $d90 ) );
	// One row per site ("ig" and l.instagram.com are both Instagram), then the top 20.
	$rows = insightweb_si_ref_merge( $rows, array( 's28', 'e28', 'k28', 's90' ) );
	usort( $rows, fn( $a, $b ) => array( (float) $b->s28, (float) $b->s90 ) <=> array( (float) $a->s28, (float) $a->s90 ) );
	$rows = array_slice( $rows, 0, 10 ); // ten rows (owner, 28 Nov 2026)
	// Declared campaign events per site, from the 28-day campaign rows (every campaign), merged the same way.
	$cfg  = insightweb_si_campaign_events();
	$cr   = (array) ( $cfg['roles'] ?? array() );
	$objs = array();
	if ( $cfg ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$obj = (array) $wpdb->get_results( $wpdb->prepare( "SELECT txt, SUM(IF(metric = 'camp_sent', value, 0)) sent, SUM(IF(metric = 'camp_conf', value, 0)) conf FROM %i WHERE src = 'ga4' AND period = '28d' AND metric IN ('camp_sent', 'camp_conf') GROUP BY txt", $o ) );
		foreach ( insightweb_si_ref_merge( $obj, array( 'sent', 'conf' ) ) as $m ) {
			$objs[ strtolower( (string) $m->label ) ] = $m;
		}
	}
	if ( ! $rows ) {
		echo '<p>' . esc_html__( 'No referrals recorded yet (GA4 runs daily at 07:20, site time).', 'insightweb' ) . '</p>';
	} else {
		$since = min( wp_list_pluck( $rows, 'since' ) );
		$win   = defined( 'INSIGHTWEB_REC_WINDOW_DAYS' ) ? (int) INSIGHTWEB_REC_WINDOW_DAYS : 28;
		echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Source', 'insightweb' ) . '</th><th scope="col">' . esc_html( sprintf( /* translators: %d: days. */ __( 'Sessions (%d days)', 'insightweb' ), $win ) ) . '</th><th scope="col">' . esc_html__( 'Engaged', 'insightweb' ) . '</th><th scope="col">' . esc_html__( 'All key events', 'insightweb' ) . '</th>' . insightweb_overview_campaign_th( $cr, array( 'sent', 'confirmed' ) ) . '<th scope="col">' . esc_html( sprintf( /* translators: %d: days. */ __( 'Sessions (%d days)', 'insightweb' ), $keep ) ) . '</th></tr></thead><tbody>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- each part is escaped where it is built.
		foreach ( $rows as $r ) {
			$m = $objs[ strtolower( insightweb_si_referrer_label( (string) $r->txt ) ) ] ?? null;
			echo '<tr><td>' . insightweb_si_ref_html( (string) $r->txt ) . '</td><td>' . esc_html( number_format_i18n( (int) $r->s28 ) ) . '</td><td>' . esc_html( number_format_i18n( (int) $r->e28 ) ) . '</td><td>' . esc_html( number_format_i18n( (int) $r->k28 ) ) . '</td>' . ( isset( $cr['sent'] ) ? '<td>' . esc_html( $m ? number_format_i18n( (int) $m->sent ) : insightweb_missing( 'not_yet' ) ) . '</td>' : '' ) . ( isset( $cr['confirmed'] ) ? '<td>' . esc_html( $m ? number_format_i18n( (int) $m->conf ) : insightweb_missing( 'not_yet' ) ) . '</td>' : '' ) . '<td>' . esc_html( number_format_i18n( (int) $r->s90 ) ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- insightweb_si_ref_html() escapes.
		}
		echo '</tbody></table>';
		echo '<p class="insightweb-actions">' . insightweb_btn( __( 'View all', 'insightweb' ), 'arrow-right', array( 'href' => insightweb_si_url( 'pages' ) ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		/* translators: %s: first date with referral figures. */
		echo '<p class="description">' . esc_html( sprintf( __( 'Figures from %s.', 'insightweb' ), wp_date( get_option( 'date_format' ), strtotime( $since ) ) ) ) . '</p>';
	}
	echo '<p class="description">' . esc_html__( 'Referral and social sessions by source (GA4 channels Referral, Organic Social and Paid Social, plus common social sources).', 'insightweb' ) . '</p>';
	$skipped = insightweb_si_ga4_skip_days();
	if ( $skipped ) {
		/* translators: %s: list of dates left out of the figures. */
		echo '<p class="description">' . esc_html( sprintf( __( 'Left out of these figures: %s.', 'insightweb' ), implode( ', ', array_map( fn( $d ) => wp_date( get_option( 'date_format' ), strtotime( $d ) ), $skipped ) ) ) ) . '</p>';
	}
	foreach ( insightweb_si_ga4_notes() as $note ) {
		echo '<p class="description">' . esc_html( $note ) . '</p>';
	}
	if ( ! empty( $cfg['notes']['referrers'] ) ) {
		echo '<p class="description">' . esc_html( $cfg['notes']['referrers'] ) . '</p>';
	}
}
