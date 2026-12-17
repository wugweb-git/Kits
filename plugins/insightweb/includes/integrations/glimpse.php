<?php
/**
 * Glimpse (meetglimpse.com) absolute search volume (30 Nov 2026). Connection "glimpse" on Settings → Connections, off until
 * a key is saved and Connect is pressed. Once a month, from the daily Trends event (trends.php), one request per P1 or P2
 * keyword (up to 40): GET https://enterprise.meetglimpse.com/v1/interest_enriched?keyword=..&geo=..&resolution=monthly with
 * the header "apikey: <key>".
 *
 * Stored as obs src "glimpse", metric "volume", period "month", d = first of the month, beside the Keyword Planner import
 * (src "kp"): the score reads both, the latest month winning, and the Keywords table shows each with its source.
 *
 * Glimpse's docs list the parameters but show no answer, so the reader accepts the usual shapes: a list at the root or
 * under data, timeline, results or interest; dates under date, time, timestamp, month, week, period or start_date; volumes
 * under absolute_volume, search_volume, volume, value, searches or count. Weekly points are summed by month. The month
 * still running is left out (it is not over). Unverified until a real key runs.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const INSIGHTWEB_SI_GLIMPSE_URL = 'https://enterprise.meetglimpse.com/v1/interest_enriched';
const INSIGHTWEB_SI_GLIMPSE_KEY = 'INSIGHTWEB_GLIMPSE_KEY';

// A late or failing Glimpse run shows in the notices and Site Health like the other sources, while the connection is on.
add_filter(
	'insightweb_si_sources',
	function ( $s ) {
		if ( function_exists( 'insightweb_si_glimpse_on' ) && insightweb_si_glimpse_on() ) {
			$s['glimpse'] = array(
				'label' => __( 'Glimpse search volume (monthly)', 'insightweb' ),
				'every' => 31 * DAY_IN_SECONDS,
			);
		}
		return $s;
	}
);
const INSIGHTWEB_SI_GLIMPSE_MAX = 40;

/** Whether the Glimpse connection is on and its key is set. */
function insightweb_si_glimpse_on(): bool {
	return '' !== insightweb_si_key( INSIGHTWEB_SI_GLIMPSE_KEY ) && function_exists( 'insightweb_conn_enabled' ) && insightweb_conn_enabled( 'glimpse' );
}

/** Whether a month has passed (less an hour) since the last good run. */
function insightweb_si_glimpse_due(): bool {
	$last = (int) ( insightweb_si_runs()['glimpse']['ok'] ?? 0 );
	return time() - $last >= 31 * DAY_IN_SECONDS - HOUR_IN_SECONDS;
}

/**
 * One Glimpse request.
 *
 * @param string $keyword Keyword.
 * @param string $value   Key (the saved one when empty).
 * @return array|WP_Error The decoded answer.
 */
function insightweb_si_glimpse_get( string $keyword, string $value = '' ) {
	$key = '' !== $value ? $value : insightweb_si_key( INSIGHTWEB_SI_GLIMPSE_KEY );
	if ( '' === $key ) {
		return new WP_Error( 'insightweb_glimpse', __( 'No Glimpse key is set.', 'insightweb' ) );
	}
	$m   = insightweb_si_rising_market();
	$url = add_query_arg(
		array(
			'keyword'      => rawurlencode( $keyword ),
			'geo'          => rawurlencode( strtoupper( (string) $m['country'] ) ),
			'resolution'   => 'monthly',
			'phrase_match' => 'false',
		),
		INSIGHTWEB_SI_GLIMPSE_URL
	);
	$res = wp_safe_remote_get(
		$url,
		array(
			'timeout' => 30,
			'headers' => array( 'apikey' => $key ),
		)
	);
	if ( is_wp_error( $res ) ) {
		return new WP_Error( 'insightweb_glimpse', insightweb_key_scrub( $res->get_error_message(), $key ) );
	}
	$code = (int) wp_remote_retrieve_response_code( $res );
	$raw  = (string) wp_remote_retrieve_body( $res );
	$data = json_decode( $raw, true );
	if ( 200 !== $code || ! is_array( $data ) ) {
		$why = is_array( $data ) ? (string) ( $data['error'] ?? ( $data['message'] ?? ( $data['detail'] ?? '' ) ) ) : mb_substr( wp_strip_all_tags( $raw ), 0, 160 );
		/* translators: 1: HTTP status, 2: Glimpse's message. */
		return new WP_Error( 'insightweb_glimpse', sprintf( __( 'Glimpse answered %1$d: %2$s', 'insightweb' ), $code, insightweb_key_scrub( '' !== $why ? $why : __( 'unexpected answer', 'insightweb' ), $key ) ) );
	}
	return $data;
}

/**
 * Monthly volumes of one answer: Y-m-01 => searches, months that are over only. No network: tests call it directly.
 *
 * @param array  $data  Answer.
 * @param string $today Y-m-d (the current month is left out).
 * @return array<string, int>
 */
function insightweb_si_glimpse_months( array $data, string $today ): array {
	$list = $data;
	foreach ( array( 'data', 'timeline', 'results', 'interest', 'timeseries' ) as $k ) {
		if ( isset( $list[ $k ] ) && is_array( $list[ $k ] ) ) {
			$list = $list[ $k ];
			if ( isset( $list['timeline'] ) && is_array( $list['timeline'] ) ) {
				$list = $list['timeline'];
			}
			break;
		}
	}
	$now = substr( $today, 0, 7 );
	$out = array();
	foreach ( $list as $p ) {
		if ( ! is_array( $p ) ) {
			continue;
		}
		$d = null;
		foreach ( array( 'date', 'time', 'timestamp', 'month', 'week', 'period', 'start_date' ) as $k ) {
			if ( isset( $p[ $k ] ) && is_scalar( $p[ $k ] ) && '' !== (string) $p[ $k ] ) {
				$d = (string) $p[ $k ];
				break;
			}
		}
		$v = null;
		foreach ( array( 'absolute_volume', 'search_volume', 'volume', 'value', 'searches', 'count' ) as $k ) {
			if ( isset( $p[ $k ] ) && is_numeric( $p[ $k ] ) ) {
				$v = (float) $p[ $k ];
				break;
			}
		}
		if ( null === $d || null === $v ) {
			continue;
		}
		$t = ctype_digit( $d ) ? ( strlen( $d ) > 10 ? (int) ( (int) $d / 1000 ) : (int) $d ) : strtotime( 7 === strlen( $d ) ? $d . '-01' : $d );
		if ( ! $t ) {
			continue;
		}
		$ym = gmdate( 'Y-m', $t );
		if ( $ym >= $now ) {
			continue; // not over yet
		}
		$out[ $ym . '-01' ] = ( $out[ $ym . '-01' ] ?? 0 ) + (int) round( $v );
	}
	ksort( $out );
	return $out;
}

/**
 * The keywords asked: the interest list (P1 and P2), at most 40.
 *
 * @param array $lists insightweb_si_rising_lists().
 * @return string[]
 */
function insightweb_si_glimpse_terms( array $lists ): array {
	$seen = array();
	foreach ( (array) ( $lists['interest'] ?? array() ) as $t ) {
		$t = trim( (string) $t );
		$n = insightweb_si_norm( $t );
		if ( '' !== $n && ! isset( $seen[ $n ] ) ) {
			$seen[ $n ] = $t;
		}
	}
	return array_slice( array_values( $seen ), 0, INSIGHTWEB_SI_GLIMPSE_MAX );
}

/**
 * The monthly run: one request per keyword, the last 12 months that are over stored for each keyword that has a record.
 *
 * @return array Counts, or error.
 */
function insightweb_si_glimpse_run(): array {
	return insightweb_si_run_guard( 'glimpse', 'insightweb_si_glimpse_run_unguarded' );
}

/**
 * The job itself, run under the guard by insightweb_si_glimpse_run() (A23).
 */
function insightweb_si_glimpse_run_unguarded(): array {
	if ( get_option( 'insightweb_off' ) ) {
		return array( 'error' => 'Search Insights is switched off; nothing stored' );
	}
	insightweb_si_run_start( 'glimpse' );
	$terms = insightweb_si_glimpse_terms( insightweb_si_rising_lists() );
	$map   = insightweb_si_kw_map();
	$today = wp_date( 'Y-m-d' );
	$out   = array(
		'asked'    => 0,
		'rows'     => 0,
		'keywords' => 0,
		'empty'    => 0,
	);
	$errs  = array();
	if ( ! $terms ) {
		insightweb_si_run_fail( 'glimpse', __( 'No keyword has priority P1 or P2 yet, so there is nothing to ask Glimpse.', 'insightweb' ) );
		return $out;
	}
	foreach ( $terms as $t ) {
		$kw_id = (int) ( $map[ insightweb_si_norm( $t ) ] ?? 0 );
		if ( ! $kw_id ) {
			continue;
		}
		$data = insightweb_si_glimpse_get( $t );
		++$out['asked'];
		if ( is_wp_error( $data ) ) {
			$errs[] = $data->get_error_message();
			if ( ! $out['rows'] ) {
				break; // the first request failed: the key or the plan, not one keyword
			}
			continue;
		}
		$months = array_slice( insightweb_si_glimpse_months( $data, $today ), -12, null, true );
		if ( ! $months ) {
			++$out['empty'];
			continue;
		}
		foreach ( $months as $d => $v ) {
			$out['rows'] += insightweb_si_obs_put(
				$kw_id,
				'',
				'glimpse',
				'volume',
				'month',
				$d,
				array(
					'value' => $v,
					'txt'   => '',
				)
			) ? 1 : 0;
		}
		++$out['keywords'];
	}
	if ( $errs && ! $out['rows'] ) {
		insightweb_si_run_fail( 'glimpse', $errs[0] );
	} else {
		insightweb_si_run_ok( 'glimpse', $out );
		if ( $errs ) {
			insightweb_si_run_fail( 'glimpse', $errs[0] );
		}
	}
	return $out;
}

/**
 * Settings → Connections "Test": one request for the site's own name.
 *
 * @param string $value Key.
 * @return true|WP_Error
 */
function insightweb_key_test_glimpse( string $value ) {
	$data = insightweb_si_glimpse_get( (string) get_bloginfo( 'name' ), $value );
	return is_wp_error( $data ) ? new WP_Error( 'insightweb_key_test', $data->get_error_message() ) : true;
}
