<?php
/**
 * Directory enrichment on the listing page:
 * - "Details from" (the trust box) also lists the enrichment worker's sources, each with its site's icon.
 * - The live Google block: rating, open or closed now, hours, phone and the newest review's date, straight from
 *   Google Places with Google's attribution. Fetched after the page loads, cached 24 hours per place, never written to
 *   the listing; hidden when no key is saved or this month's cap is reached (Sourcing → Directory enrichment).
 *   Not in the schema (no aggregateRating from Google).
 * - Signals: activity on Instagram (followers, posts, latest post) and the News items that name the organisation.
 *
 * @package sourceweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** An icon for a fact, from the sourceweb_front_icon filter (nothing by default: the fact shows without it). */
function sourceweb_front_icon( string $name ): string {
	return (string) apply_filters( 'sourceweb_front_icon', '', $name );
}

/** A date in WordPress's own format. */
function sourceweb_front_date( $value ): string {
	$time = is_numeric( $value ) ? (int) $value : strtotime( (string) $value );
	return $time ? wp_date( get_option( 'date_format' ), $time ) : '';
}

/** Google Places (New) Place Details with reviews: Enterprise + Atmosphere, USD per request. */
const SOURCEWEB_GLIVE_COST = 0.025;

/* ---------- Sources line ---------- */

add_filter(
	'directoryweb_listing_sources',
	function ( $out, $id ) {
		if ( ! function_exists( 'sourceweb_enrich_listing_source_keys' ) ) {
			return $out;
		}
		$have = wp_list_pluck( $out, 0 );
		$regs = sourceweb_enrich_sources();
		foreach ( sourceweb_enrich_listing_source_keys( $id ) as $key => $src ) {
			$on = ! empty( $src['fetched_at'] ) ? wp_date( 'Y-m-d', strtotime( $src['fetched_at'] ) ) : '';
			if ( 'google_places' === $key ) {
				if ( ! in_array( 'gmaps', $have, true ) ) {
					$out[] = array( 'gmaps', 'MAPS', 'Google Maps', $on, (string) get_post_meta( $id, 'directoryweb_maps_url', true ) );
				}
				continue;
			}
			if ( in_array( $key, $have, true ) ) { // a source the site already shows under its own id (for example one its site layer adds)
				continue;
			}
			if ( 'claim' === $key ) {
				if ( ! in_array( 'organisation', $have, true ) ) {
					$out[] = array( 'organisation', 'ORG', 'The organisation', $on, '' );
				}
				continue;
			}
			$name  = 'website' === $key ? 'The organisation\'s website' : ( $regs[ $key ][0] ?? $key );
			$link  = 'website' === $key ? (string) get_post_meta( $id, 'directoryweb_website', true ) : (string) ( $src['url'] ?? '' );
			$name  = 'osm' === $key ? 'OpenStreetMap contributors (ODbL)' : $name;
			$out[] = array( 'enrich-' . $key, strtoupper( substr( $key, 0, 4 ) ), $name, $on, $link );
		}
		return $out;
	},
	10,
	2
);

/* ---------- Extras under the details ---------- */

/** Live Google block slot, activity signals and news mentions. */
function sourceweb_enrich_profile_extras( $id ) {
	$m   = fn( $k ) => trim( (string) get_post_meta( $id, $k, true ) );
	$out = '';
	if ( $m( 'directoryweb_place_id' ) && sourceweb_glive_ready() ) {
		$api  = esc_url( rest_url( 'sourceweb/v1/listing-live?id=' . (int) $id ) );
		$out .= '<div class="sourceweb-glive-slot" data-src="' . $api . '"></div>';
		static $queued = false;
		if ( ! $queued ) {
			$queued = true;
			wp_register_script( 'sourceweb-glive', false, array(), SOURCEWEB_VERSION, true );
			wp_enqueue_script( 'sourceweb-glive' );
			wp_add_inline_script( 'sourceweb-glive', '(function(){if(!window.fetch)return;document.querySelectorAll(".sourceweb-glive-slot").forEach(function(s){fetch(s.dataset.src).then(function(r){return r.json()}).then(function(d){if(d&&d.html){s.insertAdjacentHTML("afterend",d.html);}s.remove();}).catch(function(){s.remove();});});})();' );
		}
	}
	$sig = array();
	if ( $m( 'directoryweb_ig_followers' ) || $m( 'directoryweb_last_post' ) ) {
		$bits = array();
		if ( $m( 'directoryweb_ig_followers' ) ) {
			$bits[] = number_format_i18n( (int) $m( 'directoryweb_ig_followers' ) ) . ' followers';
		}
		if ( $m( 'directoryweb_ig_posts' ) ) {
			$bits[] = number_format_i18n( (int) $m( 'directoryweb_ig_posts' ) ) . ' posts';
		}
		$sig[] = '<div class="sourceweb-org-fact"><dt><span class="sourceweb-org-fact-ico">' . sourceweb_front_icon( 'instagram' ) . '</span>On Instagram</dt><dd>' . esc_html( implode( ' · ', $bits ) ) . ( $m( 'directoryweb_last_post' ) ? ( $bits ? ' · ' : '' ) . 'latest post ' . sourceweb_front_date( $m( 'directoryweb_last_post' ) ) : '' ) . '</dd></div>';
	}
	$news = sourceweb_enrich_news_mentions( $id );
	if ( $news ) {
		$li = '';
		foreach ( $news as $nid ) {
			$li .= '<li><a href="' . esc_url( get_permalink( $nid ) ) . '">' . esc_html( get_the_title( $nid ) ) . '</a> ' . sourceweb_front_date( get_the_date( 'Y-m-d', $nid ) ) . '</li>';
		}
		$sig[] = '<div class="sourceweb-org-fact sourceweb-org-fact--wide"><dt><span class="sourceweb-org-fact-ico">' . sourceweb_front_icon( 'news' ) . '</span>In the news</dt><dd><ul class="sourceweb-org-news">' . $li . '</ul></dd></div>';
	}
	if ( $sig ) {
		$out .= '<h2 class="sourceweb-profile-h">Activity</h2><dl class="sourceweb-org-facts">' . implode( '', $sig ) . '</dl>';
	}
	return $out;
}

/** Up to three News items that name the organisation (exact name, names of 2+ words and 10+ letters only), cached a day. */
function sourceweb_enrich_news_mentions( $id ) {
	$name = trim( html_entity_decode( get_the_title( $id ), ENT_QUOTES ) );
	if ( str_word_count( $name ) < 2 || strlen( $name ) < 10 ) {
		return array();
	}
	if ( '' === sourceweb_type( 'news' ) ) {
		return array(); // no News type on this site
	}
	$key = 'sourceweb_newsm_' . $id;
	$ids = get_transient( $key );
	if ( false === $ids ) {
		$ids = get_posts( array( 'post_type' => sourceweb_type( 'news' ), 'post_status' => 'publish', 's' => $name, 'sentence' => true, 'posts_per_page' => 3, 'fields' => 'ids', 'no_found_rows' => true, 'orderby' => 'date' ) );
		set_transient( $key, $ids, DAY_IN_SECONDS );
	}
	return (array) $ids;
}

/* ---------- Live Google block ---------- */

/** A key is saved and this month's cap leaves room for one more request. */
function sourceweb_glive_ready() {
	$cap = (float) get_option( 'sourceweb_enrich_live_cap', '20' );
	return '' !== (string) get_option( 'sourceweb_enrich_google_key', '' ) && sourceweb_enrich_spent( 'live' ) + SOURCEWEB_GLIVE_COST <= $cap && ! empty( sourceweb_enrich_sources_on()['google_places'] );
}

add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'sourceweb/v1',
			'/listing-live',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'callback'            => function ( WP_REST_Request $req ) {
					$id = (int) $req['id'];
					if ( ! sourceweb_is_type( get_post_type( $id ), 'listing' ) || 'publish' !== get_post_status( $id ) ) {
						return array( 'html' => '' );
					}
					$data = sourceweb_glive_data( (string) get_post_meta( $id, 'directoryweb_place_id', true ) );
					return array( 'html' => $data ? sourceweb_glive_html( $data ) : '' );
				},
			)
		);
	}
);

/** Place details for the live block: from the 24-hour cache, else Google (not for crawlers, not past the cap). */
function sourceweb_glive_data( $place_id ) {
	if ( ! preg_match( '/^[A-Za-z0-9_-]{10,}$/', $place_id ) ) {
		return null;
	}
	$key    = 'sourceweb_glive_' . md5( $place_id );
	$cached = get_transient( $key );
	if ( is_array( $cached ) ) {
		return $cached ? $cached : null;
	}
	$ua = (string) ( $_SERVER['HTTP_USER_AGENT'] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	if ( '' === $ua || preg_match( '/bot|crawl|spider|slurp|preview|fetch|headless|lighthouse/i', $ua ) || ! sourceweb_glive_ready() ) {
		return null;
	}
	$market = sourceweb_market(); // the site's own country and language, never a fixed one
	$resp   = wp_remote_get(
		'https://places.googleapis.com/v1/places/' . rawurlencode( $place_id ) . '?languageCode=' . rawurlencode( $market['language'] ) . '&regionCode=' . rawurlencode( $market['country'] ),
		array(
			'timeout' => 8,
			'headers' => array(
				'X-Goog-Api-Key'   => (string) get_option( 'sourceweb_enrich_google_key', '' ),
				'X-Goog-FieldMask' => 'businessStatus,rating,userRatingCount,currentOpeningHours.openNow,regularOpeningHours.weekdayDescriptions,googleMapsUri,nationalPhoneNumber,reviews.publishTime',
			),
		)
	);
	sourceweb_enrich_spend( SOURCEWEB_GLIVE_COST, 'live' );
	if ( is_wp_error( $resp ) || 200 !== wp_remote_retrieve_response_code( $resp ) ) {
		set_transient( $key, array(), HOUR_IN_SECONDS ); // a failure is not retried for an hour
		return null;
	}
	$d      = (array) json_decode( wp_remote_retrieve_body( $resp ), true );
	$newest = '';
	foreach ( (array) ( $d['reviews'] ?? array() ) as $r ) {
		$newest = max( $newest, (string) ( $r['publishTime'] ?? '' ) );
	}
	$data = array(
		'status'  => (string) ( $d['businessStatus'] ?? '' ),
		'rating'  => isset( $d['rating'] ) ? (float) $d['rating'] : null,
		'count'   => (int) ( $d['userRatingCount'] ?? 0 ),
		'open'    => $d['currentOpeningHours']['openNow'] ?? null,
		'hours'   => array_values( (array) ( $d['regularOpeningHours']['weekdayDescriptions'] ?? array() ) ),
		'maps'    => (string) ( $d['googleMapsUri'] ?? '' ),
		'phone'   => (string) ( $d['nationalPhoneNumber'] ?? '' ),
		'review'  => $newest ? substr( $newest, 0, 10 ) : '',
		'fetched' => time(),
	);
	set_transient( $key, $data, DAY_IN_SECONDS ); // Google's data is kept for 24 hours at most
	return $data;
}

/** The live block. */
function sourceweb_glive_html( $d ) {
	$rows = array();
	if ( null !== $d['rating'] && $d['count'] ) {
		$rows[] = array( 'star', 'Rating', esc_html( number_format_i18n( $d['rating'], 1 ) . ' out of 5 (' . number_format_i18n( $d['count'] ) . ' reviews)' ) );
	}
	$state = array( 'CLOSED_TEMPORARILY' => 'Temporarily closed', 'CLOSED_PERMANENTLY' => 'Permanently closed' )[ $d['status'] ] ?? '';
	if ( $state ) {
		$rows[] = array( 'alert', 'Status', esc_html( $state ) );
	} elseif ( null !== $d['open'] ) {
		$rows[] = array( 'clock', 'Now', $d['open'] ? 'Open now' : 'Closed now' );
	}
	if ( $d['hours'] ) {
		$rows[] = array( 'clock', 'Hours', '<ul class="sourceweb-glive-hours">' . implode( '', array_map( fn( $h ) => '<li>' . esc_html( $h ) . '</li>', $d['hours'] ) ) . '</ul>' );
	}
	if ( $d['phone'] && function_exists( 'sourceweb_tel_url' ) && sourceweb_tel_url( $d['phone'] ) ) {
		$rows[] = array( 'phone', 'Phone', '<a href="' . esc_url( sourceweb_tel_url( $d['phone'] ) ) . '" data-act="phone">' . esc_html( $d['phone'] ) . '</a>' );
	}
	if ( $d['review'] ) {
		$rows[] = array( 'calendar', 'Latest review', sourceweb_front_date( $d['review'] ) );
	}
	if ( ! $rows ) {
		return '';
	}
	$facts = '';
	foreach ( $rows as $r ) {
		$facts .= '<div class="sourceweb-org-fact' . ( 'Hours' === $r[1] ? ' sourceweb-org-fact--wide' : '' ) . '"><dt><span class="sourceweb-org-fact-ico">' . sourceweb_front_icon( $r[0] ) . '</span>' . esc_html( $r[1] ) . '</dt><dd>' . $r[2] . '</dd></div>';
	}
	$attr = '<p class="sourceweb-glive-attr">' . ( $d['maps'] ? '<a href="' . esc_url( $d['maps'] ) . '" rel="noopener nofollow" target="_blank">View on Google Maps</a> · ' : '' ) . 'Live from Google Maps, ' . sourceweb_front_date( (int) $d['fetched'] ) . '</p>';
	return '<section class="sourceweb-glive" aria-label="Live from Google Maps"><h2 class="sourceweb-profile-h">On Google Maps</h2><dl class="sourceweb-org-facts">' . $facts . '</dl>' . $attr . '</section>';
}
