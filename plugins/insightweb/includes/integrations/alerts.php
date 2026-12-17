<?php
/**
 * Google Alerts → Links (3 Nov 2026): the owner creates up to two alerts (Google Alerts → Deliver to: RSS feed) and pastes
 * each feed address on InsightWeb → Settings → Connections. Daily at 08:10 site time each feed is read and every item is a Links row of type
 * "Mention": the page that mentions us (Google's redirect removed), its title as the anchor, source "Google Alerts",
 * linked page = our home page (a mention, not necessarily a link). The owner's type and hidden flag are never changed.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const INSIGHTWEB_SI_ALERTS_CRON = 'insightweb_alerts';
const INSIGHTWEB_SI_ALERTS_KEYS = array( 'INSIGHTWEB_GOOGLE_ALERTS_FEED_1', 'INSIGHTWEB_GOOGLE_ALERTS_FEED_2' );

/** The feed addresses that are set and look like Google Alerts feeds. */
function insightweb_si_alerts_feeds(): array {
	$out = array();
	if ( function_exists( 'insightweb_conn_blocked' ) && insightweb_conn_blocked( 'alerts' ) ) {
		return $out; // disconnected on Settings → Connections
	}
	foreach ( INSIGHTWEB_SI_ALERTS_KEYS as $name ) {
		$url = trim( insightweb_si_key( $name ) );
		if ( preg_match( '#^https://www\.google\.[a-z.]+/alerts/feeds/#', $url ) ) {
			$out[] = $url;
		}
	}
	return $out;
}

add_filter(
	'insightweb_si_sources',
	function ( $s ) {
		if ( insightweb_si_alerts_feeds() ) {
			$s['alerts'] = array(
				'label' => __( 'Google Alerts (mentions)', 'insightweb' ),
				'every' => DAY_IN_SECONDS,
			);
		}
		return $s;
	}
);
add_filter( 'insightweb_si_cron_hooks', fn( $h ) => array_merge( (array) $h, array( INSIGHTWEB_SI_ALERTS_CRON ) ) );
add_filter(
	'insightweb_si_link_types',
	fn( $t ) => (array) $t + array( 'mention' => __( 'Mention', 'insightweb' ) )
);

add_action(
	'init',
	function () {
		if ( ! get_option( 'insightweb_off' ) && ! wp_next_scheduled( INSIGHTWEB_SI_ALERTS_CRON ) ) {
			wp_schedule_event( ( new DateTimeImmutable( 'tomorrow 08:10', wp_timezone() ) )->getTimestamp(), 'daily', INSIGHTWEB_SI_ALERTS_CRON );
		}
	}
);

/**
 * The page behind a Google Alerts link (https://www.google.com/url?…&url=REAL&…), or the link itself.
 *
 * @param string $link Link from the feed.
 */
function insightweb_si_alerts_target( string $link ): string {
	$q = array();
	wp_parse_str( (string) wp_parse_url( $link, PHP_URL_QUERY ), $q );
	return ! empty( $q['url'] ) && false !== strpos( (string) wp_parse_url( $link, PHP_URL_HOST ), 'google.' ) ? (string) $q['url'] : $link;
}

/**
 * Read the feeds and add their items to Links.
 *
 * @param bool $dry Read, do not write.
 */
function insightweb_si_alerts_run( bool $dry = false ): array {
	return insightweb_si_run_guard( 'alerts', 'insightweb_si_alerts_run_unguarded', $dry );
}

/**
 * The run itself; insightweb_si_alerts_run() calls it so a PHP error closes the run.
 *
 * @param bool $dry See above.
 */
function insightweb_si_alerts_run_unguarded( bool $dry = false ): array {
	$feeds = insightweb_si_alerts_feeds();
	if ( ! $feeds || get_option( 'insightweb_off' ) || ! insightweb_si_ready() ) {
		return array( 'off' => true );
	}
	if ( ! $dry ) {
		insightweb_si_run_start( 'alerts' );
	}
	require_once ABSPATH . WPINC . '/feed.php';
	$rep  = array(
		'rows'     => 0,
		'added'    => 0,
		'failed'   => 0, // Links read that could not be saved (audit A20).
		'warnings' => array(),
	);
	$home = wp_parse_url( home_url(), PHP_URL_HOST );
	foreach ( $feeds as $i => $url ) {
		$feed = fetch_feed( $url );
		if ( is_wp_error( $feed ) ) {
			/* translators: 1: feed number, 2: the problem. */
			$rep['warnings'][] = sprintf( __( 'Feed %1$d could not be read: %2$s', 'insightweb' ), $i + 1, $feed->get_error_message() );
			continue;
		}
		foreach ( (array) $feed->get_items( 0, 50 ) as $item ) {
			$from = insightweb_si_alerts_target( (string) $item->get_permalink() );
			if ( '' === $from || wp_parse_url( $from, PHP_URL_HOST ) === $home ) {
				continue; // Our own pages are not mentions.
			}
			++$rep['rows'];
			if ( $dry ) {
				continue;
			}
			$seen = $item->get_date( 'Y-m-d' );
			$n    = insightweb_si_link_put(
				array(
					'from_url'   => $from,
					'linked_url' => home_url( '/' ),
					'anchor'     => html_entity_decode( wp_strip_all_tags( (string) $item->get_title() ), ENT_QUOTES, 'UTF-8' ),
					'first_seen' => $seen ? $seen : '',
					'last_seen'  => $seen ? $seen : '',
					'source'     => 'Google Alerts',
					'type'       => 'mention',
				)
			);
			$rep['added'] += 1 === $n ? 1 : 0;
			$rep['failed'] += -1 === $n ? 1 : 0;
		}
	}
	if ( $dry ) {
		return $rep;
	}
	// A run is logged by what was saved: links read and none saved is a failure, not a good run (audit A20).
	$unsaved = $rep['rows'] > 0 && $rep['failed'] === $rep['rows'];
	if ( $unsaved ) {
		/* translators: 1: links that could not be saved, 2: links read. */
		insightweb_si_run_fail( 'alerts', sprintf( __( '%1$d of %2$d links read could not be saved.', 'insightweb' ), $rep['failed'], $rep['rows'] ) );
	} elseif ( ! $rep['rows'] && count( $rep['warnings'] ) === count( $feeds ) ) {
		insightweb_si_run_fail( 'alerts', (string) $rep['warnings'][0] );
	} else {
		if ( $rep['failed'] ) {
			/* translators: 1: links that could not be saved, 2: links read. */
			$rep['warnings'][] = sprintf( __( '%1$d of %2$d links read could not be saved.', 'insightweb' ), $rep['failed'], $rep['rows'] );
		}
		insightweb_si_run_ok( 'alerts', $rep );
	}
	return $rep;
}
add_action( INSIGHTWEB_SI_ALERTS_CRON, fn() => insightweb_si_alerts_run() );
