<?php
/**
 * Site notes (1.6.0): a dated line about the whole site, such as "consent banner on" or "new menu", so a change in the
 * figures can be read against what changed on the site. Added and removed from the Overview; shown under the trend
 * chart and as a marker on it.
 *
 * Rows in obs: src note, metric site, period note (never rolled up), d = the day, kw_id 0, page '', page_key = md5 of
 * the text, txt = the text (up to 255 characters).
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Notes between two days, newest first.
 *
 * @param string $from First day (Y-m-d), '' for no limit.
 * @param string $to   Last day (Y-m-d), '' for no limit.
 * @return array<int, array{d: string, txt: string, key: string}>
 */
function insightweb_si_site_notes( string $from = '', string $to = '' ): array {
	global $wpdb;
	if ( ! insightweb_si_ready() ) {
		return array();
	}
	$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT d, txt, page_key FROM %i WHERE src = 'note' AND metric = 'site' AND period = 'note' AND d >= %s AND d <= %s ORDER BY d DESC, id DESC LIMIT 200", insightweb_si_table( 'obs' ), '' !== $from ? $from : '1970-01-01', '' !== $to ? $to : '9999-12-31' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	return array_map(
		fn( $r ) => array(
			'd'   => (string) $r->d,
			'txt' => (string) $r->txt,
			'key' => (string) $r->page_key,
		),
		$rows
	);
}

/**
 * Notes per day for a chart: Y-m-d => the day's notes joined.
 *
 * @param array $notes insightweb_si_site_notes().
 * @return array<string, string>
 */
function insightweb_si_site_notes_by_day( array $notes ): array {
	$out = array();
	foreach ( $notes as $n ) {
		$out[ $n['d'] ] = isset( $out[ $n['d'] ] ) ? $out[ $n['d'] ] . ' · ' . $n['txt'] : $n['txt'];
	}
	return $out;
}

/**
 * Check a note before it is stored.
 *
 * @param string $day  Y-m-d.
 * @param string $text The note.
 * @return array{0: string, 1: string}|WP_Error [day, text].
 */
function insightweb_si_site_note_clean( string $day, string $text ) {
	$text = trim( preg_replace( '/\s+/', ' ', $text ) );
	if ( '' === $text ) {
		return new WP_Error( 'insightweb_note', __( 'Write what changed.', 'insightweb' ) );
	}
	$dt = DateTimeImmutable::createFromFormat( '!Y-m-d', $day );
	if ( ! $dt || $dt->format( 'Y-m-d' ) !== $day ) {
		return new WP_Error( 'insightweb_note', __( 'The day is not a date.', 'insightweb' ) );
	}
	return array( $day, mb_substr( $text, 0, 255 ) );
}

add_action(
	'admin_post_insightweb_site_note',
	function () {
		if ( ! current_user_can( insightweb_si_cap() ) || ! check_admin_referer( 'insightweb_site_note' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'insightweb' ), 403 );
		}
		global $wpdb;
		$del = isset( $_POST['remove'] ) ? sanitize_text_field( wp_unslash( $_POST['remove'] ) ) : '';
		if ( '' !== $del ) {
			list( $day, $key ) = array_pad( explode( '|', $del, 2 ), 2, '' );
			$wpdb->delete( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				insightweb_si_table( 'obs' ),
				array(
					'src'      => 'note',
					'metric'   => 'site',
					'period'   => 'note',
					'd'        => $day,
					'page_key' => preg_replace( '/[^a-f0-9]/', '', $key ),
				)
			);
			wp_safe_redirect( add_query_arg( 'note', 'removed', insightweb_si_url( 'overview' ) ) . '#iw-notes' );
			exit;
		}
		$ok = insightweb_si_site_note_clean(
			isset( $_POST['note_day'] ) ? sanitize_text_field( wp_unslash( $_POST['note_day'] ) ) : '',
			isset( $_POST['note_text'] ) ? sanitize_text_field( wp_unslash( $_POST['note_text'] ) ) : ''
		);
		if ( ! is_wp_error( $ok ) ) {
			insightweb_si_obs_put(
				0,
				'',
				'note',
				'site',
				'note',
				$ok[0],
				array(
					'txt'      => $ok[1],
					'page_key' => md5( $ok[1] ),
				)
			);
		}
		wp_safe_redirect( add_query_arg( 'note', is_wp_error( $ok ) ? 'bad' : 'added', insightweb_si_url( 'overview' ) ) . '#iw-notes' );
		exit;
	}
);

