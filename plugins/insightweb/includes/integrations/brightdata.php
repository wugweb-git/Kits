<?php
/**
 * Bright Data SERP API as a Google Trends source (30 Nov 2026), beside SerpApi (trends.php). Connection "brightdata" on
 * Settings → Connections, off until a key is saved and Connect is pressed. Runs from the same daily event as SerpApi and
 * only when a source is due, so with both connected SerpApi answers first and Bright Data is not asked that month or week;
 * with only Bright Data connected it fills the same rows.
 *
 * Request (docs.brightdata.com, SERP API → Google Trends): POST https://api.brightdata.com/request with
 * "Authorization: Bearer <key>" and { zone, url, format: "raw" }, where url is a trends.google.com/trends/explore address
 * with brd_trends=timeseries&brd_json=1. The answer is { widgets: [ { id: TIMESERIES, data.default.timelineData[]
 * { time, value[] } }, { id: RELATED_QUERIES, data.default.rankedList[] { rankedKeyword[] { query, value,
 * formattedValue } } } ], keywords: [ { keyword } ] }.
 *
 * Bright Data's docs show one keyword per request and also say only the "Trending now" tab is supported, so two things are
 * unverified until a real key runs: several keywords in one q (comma-separated, as on trends.google.com) and the explore
 * address itself. When the answer has fewer series than keywords asked, nothing is stored and the run log says why.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const INSIGHTWEB_SI_BRIGHTDATA_URL  = 'https://api.brightdata.com/request';
const INSIGHTWEB_SI_BRIGHTDATA_KEY  = 'INSIGHTWEB_BRIGHTDATA_KEY';
const INSIGHTWEB_SI_BRIGHTDATA_ZONE = 'INSIGHTWEB_BRIGHTDATA_ZONE';
const INSIGHTWEB_SI_BRIGHTDATA_PAUSE = 'insightweb_brightdata_pause'; // Option: source => time before which Bright Data is not asked.

/** Whether the Bright Data connection is on and its key is set. */
function insightweb_si_brightdata_on(): bool {
	return '' !== insightweb_si_key( INSIGHTWEB_SI_BRIGHTDATA_KEY ) && function_exists( 'insightweb_conn_enabled' ) && insightweb_conn_enabled( 'brightdata' );
}

/** The SERP zone: the saved name, else serp_api1 (Bright Data's default name). */
function insightweb_si_brightdata_zone(): string {
	$z = sanitize_key( insightweb_si_key( INSIGHTWEB_SI_BRIGHTDATA_ZONE ) );
	return '' !== $z ? $z : 'serp_api1';
}

/**
 * The trends.google.com explore address Bright Data is asked to read.
 *
 * @param string[] $terms Up to five keywords.
 * @param string   $date  Trends time range, such as "today 12-m".
 */
function insightweb_si_brightdata_trends_url( array $terms, string $date ): string {
	$m = insightweb_si_rising_market();
	return 'https://trends.google.com/trends/explore?' . http_build_query(
		array(
			'q'          => implode( ',', $terms ),
			'date'       => $date,
			'geo'        => $m['country'],
			'hl'         => $m['language'],
			'brd_trends' => 'timeseries',
			'brd_json'   => 1,
		),
		'',
		'&',
		PHP_QUERY_RFC3986
	);
}

/**
 * One Bright Data request.
 *
 * @param string $url   Address for Bright Data to read.
 * @param string $value Key (the saved one when empty).
 * @return array|WP_Error The decoded answer.
 */
function insightweb_si_brightdata_get( string $url, string $value = '' ) {
	$key = '' !== $value ? $value : insightweb_si_key( INSIGHTWEB_SI_BRIGHTDATA_KEY );
	if ( '' === $key ) {
		return new WP_Error( 'insightweb_brightdata', __( 'No Bright Data key is set.', 'insightweb' ) );
	}
	$res = wp_safe_remote_post(
		INSIGHTWEB_SI_BRIGHTDATA_URL,
		array(
			'timeout' => 90,
			'headers' => array(
				'Authorization' => 'Bearer ' . $key,
				'Content-Type'  => 'application/json',
			),
			'body'    => wp_json_encode(
				array(
					'zone'   => insightweb_si_brightdata_zone(),
					'url'    => $url,
					'format' => 'raw',
				)
			),
		)
	);
	if ( is_wp_error( $res ) ) {
		return new WP_Error( 'insightweb_brightdata', insightweb_key_scrub( $res->get_error_message(), $key ) );
	}
	$code = (int) wp_remote_retrieve_response_code( $res );
	$raw  = (string) wp_remote_retrieve_body( $res );
	$data = json_decode( $raw, true );
	if ( 200 !== $code || ! is_array( $data ) ) {
		$why = is_array( $data ) && ! empty( $data['error'] ) ? (string) $data['error'] : mb_substr( wp_strip_all_tags( $raw ), 0, 160 );
		/* translators: 1: HTTP status, 2: Bright Data's message. */
		return new WP_Error( 'insightweb_brightdata', sprintf( __( 'Bright Data answered %1$d: %2$s', 'insightweb' ), $code, insightweb_key_scrub( '' !== $why ? $why : __( 'unexpected answer', 'insightweb' ), $key ) ) );
	}
	return $data;
}

/**
 * A widget of a Trends answer, by id (TIMESERIES, RELATED_QUERIES).
 *
 * @param array  $data Answer.
 * @param string $id   Widget id.
 */
function insightweb_si_brightdata_widget( array $data, string $id ): array {
	foreach ( (array) ( $data['widgets'] ?? array() ) as $w ) {
		if ( is_array( $w ) && strtoupper( (string) ( $w['id'] ?? '' ) ) === $id ) {
			return $w;
		}
	}
	return array();
}

/**
 * Each asked term's average over the time series: norm => average. A series is matched to a term by its place (value[i]
 * is the i-th keyword). Fewer series than terms: an empty array, so nothing is guessed.
 *
 * @param array    $data  Answer.
 * @param string[] $asked Terms in the order asked.
 * @return array<string, float>
 */
function insightweb_si_brightdata_averages( array $data, array $asked ): array {
	$points = (array) ( insightweb_si_brightdata_widget( $data, 'TIMESERIES' )['data']['default']['timelineData'] ?? array() );
	$sum    = array_fill( 0, count( $asked ), 0.0 );
	$n      = 0;
	foreach ( $points as $p ) {
		$vals = array_values( (array) ( $p['value'] ?? array() ) );
		if ( count( $vals ) < count( $asked ) ) {
			return array(); // one series for several keywords: Bright Data did not compare them
		}
		foreach ( $asked as $i => $unused ) {
			$sum[ $i ] += is_numeric( $vals[ $i ] ) ? (float) $vals[ $i ] : 0.0;
		}
		++$n;
	}
	if ( ! $n ) {
		return array();
	}
	$out = array();
	foreach ( $asked as $i => $t ) {
		$out[ insightweb_si_norm( $t ) ] = $sum[ $i ] / $n;
	}
	return $out;
}

/**
 * Trends interest through Bright Data, in batches of four beside the anchor, scaled so the anchor = 100.
 *
 * @param bool $dry Count only.
 */
function insightweb_si_brightdata_interest_run( bool $dry = false ): array {
	list( $anchor, $terms ) = insightweb_si_serpapi_interest_terms( insightweb_si_rising_lists() );
	$body                   = array(
		'source'  => 'trends_interest',
		'obs'     => array(),
		'dry_run' => $dry,
		'log'     => 'trends_brightdata',
		'info'    => array(
			'by'       => 'site (Bright Data)',
			'anchor'   => $anchor,
			'searches' => 0,
		),
	);
	if ( '' === $anchor ) {
		$body['error'] = __( 'No keyword has priority P1 or P2 yet, so there is nothing to compare.', 'insightweb' );
		return insightweb_si_rising_receive( $body );
	}
	$plan = $dry ? array( 'terms' => $terms, 'refused' => '' ) : insightweb_si_trends_plan( 'trends_interest', $terms );
	if ( '' !== $plan['refused'] ) {
		$body['error'] = $plan['refused'];
		return insightweb_si_rising_receive( $body );
	}
	$day    = wp_date( 'Y-m' ) . '-01';
	$a      = insightweb_si_norm( $anchor );
	$errs   = array();
	$single = false; // Bright Data answered (a billed request) with one series for several keywords.
	foreach ( array_chunk( $plan['terms'], INSIGHTWEB_SI_SERPAPI_BATCH ) as $batch ) {
		$asked = array_merge( array( $anchor ), $batch );
		$data  = insightweb_si_brightdata_get( insightweb_si_brightdata_trends_url( $asked, 'today 12-m' ) );
		++$body['info']['searches'];
		if ( is_wp_error( $data ) ) {
			$errs[] = $data->get_error_message();
			if ( ! $body['obs'] ) {
				break;
			}
			continue;
		}
		// billed and answered: not asked again this month (A5)
		if ( ! $dry ) {
			insightweb_si_trends_mark_done( 'trends_interest', $batch );
		}
		$rows = insightweb_si_brightdata_interest_obs( $data, $a, $asked, $day, $anchor );
		if ( ! $rows ) {
			$single = true;
			$errs[] = __( 'Bright Data returned one series for several keywords, so they could not be compared. Nothing was stored.', 'insightweb' );
			if ( ! $body['obs'] ) {
				break;
			}
			continue;
		}
		foreach ( $rows as $o ) {
			$body['obs'][ insightweb_si_norm( $o['term'] ) ] = $o;
		}
	}
	$body['obs'] = array_values( $body['obs'] );
	if ( $single && ! $body['obs'] && ! $dry ) {
		// Every answer was billed and none could be stored: asking again tomorrow would be billed the same way. Wait until
		// the source is next due (a passing key Test clears the pause).
		$every = (int) ( insightweb_si_rising_sources()['trends_interest']['every'] ?? 31 * DAY_IN_SECONDS );
		$until = insightweb_si_brightdata_pause( 'trends_interest', time() + $every );
		/* translators: %s: date. */
		$errs[0] .= ' ' . sprintf( __( 'Bright Data is not asked for Trends interest again until %s.', 'insightweb' ), wp_date( 'j M Y', $until ) );
	}
	if ( $errs ) {
		$body['error'] = $errs[0];
	}
	return insightweb_si_rising_receive( $body );
}

/**
 * Pause Bright Data for one source until a time, or read the pause.
 *
 * @param string   $source Rising source (trends_interest).
 * @param int|null $until  Time to pause until; 0 clears; null reads.
 * @return int The time before which the source is not asked (0: not paused).
 */
function insightweb_si_brightdata_pause( string $source, ?int $until = null ): int {
	$all = (array) get_option( INSIGHTWEB_SI_BRIGHTDATA_PAUSE, array() );
	if ( null !== $until ) {
		if ( $until > 0 ) {
			$all[ $source ] = $until;
		} else {
			unset( $all[ $source ] );
		}
		update_option( INSIGHTWEB_SI_BRIGHTDATA_PAUSE, $all, false );
	}
	return (int) ( $all[ $source ] ?? 0 );
}

/**
 * Whether Bright Data is paused for a source now.
 *
 * @param string $source Rising source.
 */
function insightweb_si_brightdata_paused( string $source ): bool {
	return insightweb_si_brightdata_pause( $source ) > time();
}

/**
 * The obs rows of one Bright Data interest answer. No network: tests call it directly.
 *
 * @param array    $data   Answer.
 * @param string   $a      Normalised anchor.
 * @param string[] $asked  Terms in the order asked (the anchor first).
 * @param string   $day    Y-m-01.
 * @param string   $anchor Anchor as written.
 */
function insightweb_si_brightdata_interest_obs( array $data, string $a, array $asked, string $day, string $anchor ): array {
	$avg = insightweb_si_brightdata_averages( $data, $asked );
	$out = array();
	if ( empty( $avg[ $a ] ) ) {
		return $out;
	}
	foreach ( $asked as $t ) {
		$q     = insightweb_si_norm( $t );
		$out[] = array(
			'term'   => $t,
			'metric' => 'index',
			'period' => '12m',
			'd'      => $day,
			'value'  => (int) round( $avg[ $q ] / $avg[ $a ] * 100 ),
			/* translators: %s: the anchor topic. */
			'txt'    => sprintf( __( 'anchor topic = 100 (%s, Bright Data)', 'insightweb' ), $anchor ),
		);
	}
	return $out;
}

/**
 * The rising list of a RELATED_QUERIES widget in SerpApi's shape ({ related_queries: { rising: [ { query, value,
 * extracted_value } ] } }), so insightweb_si_serpapi_related_rows() reads it. The rising list is the one whose figures
 * are "+250%" or "Breakout" (Bright Data does not label the two lists).
 *
 * @param array $data Answer.
 */
function insightweb_si_brightdata_rising( array $data ): array {
	$rising = array();
	foreach ( (array) ( insightweb_si_brightdata_widget( $data, 'RELATED_QUERIES' )['data']['default']['rankedList'] ?? array() ) as $list ) {
		$items = (array) ( $list['rankedKeyword'] ?? array() );
		$is    = false;
		foreach ( $items as $it ) {
			$f = (string) ( $it['formattedValue'] ?? '' );
			if ( false !== strpos( $f, '%' ) || false !== stripos( $f, 'breakout' ) ) {
				$is = true;
				break;
			}
		}
		if ( ! $is ) {
			continue;
		}
		foreach ( $items as $it ) {
			$f        = (string) ( $it['formattedValue'] ?? '' );
			$rising[] = array(
				'query'           => (string) ( $it['query'] ?? '' ),
				'value'           => $f,
				'extracted_value' => false !== stripos( $f, 'breakout' ) ? null : ( is_numeric( $it['value'] ?? null ) ? (float) $it['value'] : (float) str_replace( array( '+', ',', '%' ), '', $f ) ),
			);
		}
	}
	return array( 'related_queries' => array( 'rising' => $rising ) );
}

/**
 * Rising related searches through Bright Data: one request per keyword, the same five as SerpApi.
 *
 * @param bool $dry Count only.
 */
function insightweb_si_brightdata_related_run( bool $dry = false ): array {
	$lists = insightweb_si_rising_lists();
	$terms = (array) ( $lists['trends_related'] ?? array() );
	$terms = array_slice( array_values( array_filter( array_map( 'strval', $terms ? $terms : (array) ( $lists['interest'] ?? array() ) ) ) ), 0, INSIGHTWEB_SI_SERPAPI_RELATED );
	$body  = array(
		'source'  => 'trends_related',
		'rising'  => array(),
		'dropped' => array(),
		'dry_run' => $dry,
		'log'     => 'trends_brightdata',
		'info'    => array(
			'by'       => 'site (Bright Data)',
			'searches' => 0,
			'excluded' => 0,
		),
	);
	$plan  = $dry ? array( 'terms' => $terms, 'refused' => '' ) : insightweb_si_trends_plan( 'trends_related', $terms );
	if ( '' !== $plan['refused'] ) {
		$body['error'] = $plan['refused'];
		return insightweb_si_rising_receive( $body );
	}
	$errs  = array();
	foreach ( $plan['terms'] as $t ) {
		$data = insightweb_si_brightdata_get( insightweb_si_brightdata_trends_url( array( $t ), 'today 3-m' ) );
		++$body['info']['searches'];
		if ( is_wp_error( $data ) ) {
			$errs[] = $data->get_error_message();
			if ( ! $body['rising'] ) {
				break;
			}
			continue;
		}
		if ( ! $dry ) {
			insightweb_si_trends_mark_done( 'trends_related', array( $t ) );
		}
		$rows                      = insightweb_si_serpapi_related_rows( insightweb_si_brightdata_rising( $data ), $t, (array) ( $lists['exclude'] ?? array() ) );
		$rows['rising']            = array_map(
			function ( $r ) {
				$r['note'] = str_replace( '(SerpApi)', '(Bright Data)', $r['note'] );
				return $r;
			},
			$rows['rising']
		);
		$body['rising']            = array_merge( $body['rising'], $rows['rising'] );
		$body['dropped']           = array_merge( $body['dropped'], $rows['dropped'] );
		$body['info']['excluded'] += count( $rows['dropped'] );
	}
	if ( $errs ) {
		$body['error'] = $errs[0];
	}
	return insightweb_si_rising_receive( $body );
}

/**
 * Settings → Connections "Test": one Trends request for the site's own name over the last month (one request of the plan).
 *
 * @param string $value Key.
 * @return true|WP_Error
 */
function insightweb_key_test_brightdata( string $value ) {
	$data = insightweb_si_brightdata_get( insightweb_si_brightdata_trends_url( array( (string) get_bloginfo( 'name' ) ), 'today 1-m' ), $value );
	if ( is_wp_error( $data ) ) {
		return new WP_Error( 'insightweb_key_test', $data->get_error_message() );
	}
	if ( ! isset( $data['widgets'] ) ) {
		return new WP_Error( 'insightweb_key_test', __( 'Bright Data answered, but not with Google Trends data. Check the zone name.', 'insightweb' ) );
	}
	insightweb_si_brightdata_pause( 'trends_interest', 0 ); // A passing Test lets the next due run ask again.
	return true;
}
