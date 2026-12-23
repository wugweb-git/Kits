<?php
/**
 * OpenAI ads, as a ready-made integration kind "openai-ads". Read only: once a day it reads the ad account's insights for
 * the last 28 days (account totals and per campaign) and, when a pixel id is given, the pixel's recent events. Nothing is
 * sent to OpenAI: the conversions write to OpenAI's event host is not built. The "openai-conversion" key is only for that.
 *
 * The key is the ad account's Advertiser key (ads host, Bearer). It is never the platform key or the conversions key.
 * Check calls the account insights once and is not counted toward the monthly cap.
 *
 * The time range is one unix_range item (start and end in Unix seconds, on full hours in the ad account's timezone). The
 * timezone is read from OpenAI's own 400 answer, which names it, and kept in the stored state.
 *
 * @package insightweb
 */

defined( 'ABSPATH' ) || exit;

const INSIGHTWEB_OPENAI_BASE   = 'https://api.ads.openai.com/v1/';
const INSIGHTWEB_OPENAI_OPTION = 'insightweb_openai_state';
const INSIGHTWEB_OPENAI_EVENT  = 'insightweb_openai_daily';
const INSIGHTWEB_OPENAI_CAP    = 93; // calls a month: 31 days of at most three.
const INSIGHTWEB_OPENAI_DAYS   = 28; // days of insights read each time.

/**
 * The address for a path and query on the ads host. Pure. The key is never in it.
 *
 * @param string $path  Path under v1, e.g. ad_account/insights.
 * @param array  $query Query values, added in order.
 */
function insightweb_openai_endpoint( string $path, array $query = array() ): string {
	$qs = $query ? '?' . http_build_query( $query ) : '';
	return INSIGHTWEB_OPENAI_BASE . ltrim( $path, '/' ) . $qs;
}

/**
 * One time_ranges item: a unix_range, start and end in Unix seconds. Pure.
 *
 * @param int $start Start, a full hour in the account's timezone.
 * @param int $end   End (exclusive), a full hour in the account's timezone.
 */
function insightweb_openai_range_item( int $start, int $end ): string {
	return (string) json_encode(
		array(
			'type'  => 'unix_range',
			'start' => $start,
			'end'   => $end,
		)
	);
}

/**
 * Whether a Unix time is on a full hour in a timezone (minute and second 0). Pure.
 *
 * @param int    $ts Unix time.
 * @param string $tz Timezone identifier.
 */
function insightweb_openai_full_hour( int $ts, string $tz ): bool {
	$d = ( new DateTimeImmutable( '@' . $ts ) )->setTimezone( new DateTimeZone( insightweb_openai_zone( $tz ) ) );
	return '00:00' === $d->format( 'i:s' );
}

/** A valid timezone identifier, or UTC. Pure. */
function insightweb_openai_zone( string $tz ): string {
	return in_array( $tz, timezone_identifiers_list(), true ) ? $tz : 'UTC';
}

/**
 * The window: the last $days days, from local midnight to local midnight in the account's timezone. Pure.
 *
 * @param int    $now  Unix time.
 * @param int    $days Days.
 * @param string $tz   Account timezone.
 * @return array{start: int, end: int}
 */
function insightweb_openai_window( int $now, int $days, string $tz ): array {
	$end = ( new DateTimeImmutable( '@' . $now ) )->setTimezone( new DateTimeZone( insightweb_openai_zone( $tz ) ) )->setTime( 0, 0 );
	return array(
		'start' => $end->modify( '-' . $days . ' days' )->getTimestamp(),
		'end'   => $end->getTimestamp(),
	);
}

/**
 * The timezone OpenAI names in a 400 answer, e.g. "... in the ad account timezone 'Asia/Kolkata' ...". '' if none. Pure.
 *
 * @param string $msg The error text.
 */
function insightweb_openai_tz_from_error( string $msg ): string {
	if ( preg_match( "/timezone '([A-Za-z_\\/+\\-0-9]+)'/", $msg, $m ) && in_array( $m[1], timezone_identifiers_list(), true ) ) {
		return $m[1];
	}
	return '';
}

/**
 * The query for an insights read: one time_ranges[] item, the level, daily for the account and none for campaigns. Pure.
 *
 * @param string $level Ad account or campaign.
 * @param int    $start Start.
 * @param int    $end   End.
 */
function insightweb_openai_insights_query( string $level, int $start, int $end ): array {
	return array(
		'aggregation_level'  => $level,
		'time_granularity'   => 'ad_account' === $level ? 'daily' : 'none',
		'limit'              => 100,
		'time_ranges[]'      => insightweb_openai_range_item( $start, $end ),
	);
}

/**
 * The plain-words reason for a failed call. OpenAI's own message is shown in full (the key taken out of it). Pure.
 *
 * @param array  $err    OpenAI's error body (error.message), or empty.
 * @param string $secret The key.
 * @param int    $code   HTTP status, or 0 when there was no reply.
 */
function insightweb_openai_reason( array $err, string $secret, int $code ): string {
	$msg = trim( str_replace( $secret, '[key]', wp_strip_all_tags( (string) ( $err['error']['message'] ?? $err['message'] ?? '' ) ) ) );
	$said = '' !== $msg ? ' ' . $msg : '';
	if ( 429 === $code ) {
		return __( "OpenAI's rate limit was reached. The read tries again on a later day.", 'insightweb' );
	}
	if ( 401 === $code ) {
		return __( 'OpenAI refused the key. Use the ad account\'s Advertiser API key; the conversions key cannot read reporting.', 'insightweb' ) . $said;
	}
	if ( 403 === $code ) {
		return __( 'OpenAI refused the read. It needs the ad account\'s Advertiser API key, not a platform key or the conversions key.', 'insightweb' ) . $said;
	}
	return 'OpenAI answered ' . $code . ( '' !== $msg ? ': ' . substr( $msg, 0, 400 ) : '.' );
}

/**
 * The line for the account's totals: no ad activity when there are no rows, else the figures. Pure.
 *
 * @param array $t Totals from insightweb_openai_totals().
 */
function insightweb_openai_activity_line( array $t ): string {
	if ( empty( $t['days'] ) ) {
		return __( 'No ad activity in the period.', 'insightweb' );
	}
	return sprintf(
		/* translators: 1: spend, 2: clicks, 3: impressions, 4: conversions, 5: days. */
		__( 'Last 28 days: spend $%1$s, clicks %2$s, impressions %3$s, conversions %4$s (%5$d days read).', 'insightweb' ),
		number_format( (float) $t['spend'], 2, '.', ',' ),
		number_format( (int) $t['clicks'] ),
		number_format( (int) $t['impressions'] ),
		number_format( (int) $t['conversions'] ),
		(int) $t['days']
	);
}

/**
 * Account totals from the ad-account insights rows. Ratios come from the totals; a zero denominator gives 0. Pure.
 *
 * @param array $json OpenAI's list: data => rows with spend, impressions, clicks, conversions.
 * @return array{spend: float, impressions: int, clicks: int, conversions: int, days: int, ctr: float, cpc: float, cpm: float, cpa: float}
 */
function insightweb_openai_totals( array $json ): array {
	$sp = 0.0;
	$im = 0;
	$cl = 0;
	$cv = 0;
	$dy = 0;
	foreach ( (array) ( $json['data'] ?? array() ) as $r ) {
		if ( ! is_array( $r ) ) {
			continue;
		}
		++$dy;
		$sp += (float) ( $r['spend'] ?? 0 );
		$im += (int) ( $r['impressions'] ?? 0 );
		$cl += (int) ( $r['clicks'] ?? 0 );
		$cv += (int) ( $r['conversions'] ?? 0 );
	}
	return array(
		'spend'       => round( $sp, 2 ),
		'impressions' => $im,
		'clicks'      => $cl,
		'conversions' => $cv,
		'days'        => $dy,
		'ctr'         => $im ? round( $cl / $im, 4 ) : 0.0,
		'cpc'         => $cl ? round( $sp / $cl, 2 ) : 0.0,
		'cpm'         => $im ? round( $sp / $im * 1000, 2 ) : 0.0,
		'cpa'         => $cv ? round( $sp / $cv, 2 ) : 0.0,
	);
}

/**
 * One row per campaign with an id: spend, clicks, conversions. Rows without an id are left out. Pure.
 *
 * @param array $json OpenAI's list from the campaign-level insights.
 * @return array<int, array{campaign_id: string, spend: float, clicks: int, conversions: int}>
 */
function insightweb_openai_campaign_rows( array $json ): array {
	$out = array();
	foreach ( (array) ( $json['data'] ?? array() ) as $r ) {
		$id = is_array( $r ) ? (string) ( $r['campaign_id'] ?? '' ) : '';
		if ( '' === $id ) {
			continue;
		}
		$out[] = array(
			'campaign_id' => $id,
			'spend'       => round( (float) ( $r['spend'] ?? 0 ), 2 ),
			'clicks'      => (int) ( $r['clicks'] ?? 0 ),
			'conversions' => (int) ( $r['conversions'] ?? 0 ),
		);
	}
	return $out;
}

/**
 * The pixel id, typed once: letters, digits, dash and underscore, up to 64. '' when it is not one. Pure.
 *
 * @param string $raw Typed value.
 */
function insightweb_openai_pixel_id( string $raw ): string {
	$p = trim( $raw );
	return preg_match( '/^[A-Za-z0-9_-]{1,64}$/', $p ) ? $p : '';
}

/**
 * The number of events the pixel returned for the last window. Pure.
 *
 * @param array $json OpenAI's answer: data => events.
 */
function insightweb_openai_events_count( array $json ): int {
	return isset( $json['data'] ) && is_array( $json['data'] ) ? count( $json['data'] ) : 0;
}

/**
 * Calls a day: account insights and campaign insights, plus the pixel's events when a pixel id is saved. Pure.
 *
 * @param bool $pixel Whether a pixel id is saved.
 */
function insightweb_openai_calls_per_day( bool $pixel ): int {
	return $pixel ? 3 : 2;
}

/**
 * Whether the daily read is due: not within 20 hours of the last one, whether it passed or not. Pure.
 *
 * @param array $st  Stored state.
 * @param int   $now Unix time.
 */
function insightweb_openai_due( array $st, int $now ): bool {
	$last = $st['last'] ?? null;
	return ! is_array( $last ) || empty( $last['at'] ) || $now - (int) $last['at'] >= 20 * 3600;
}

/**
 * Whether $calls more fit in this month's cap. Pure.
 *
 * @param array  $state Stored state (month, calls).
 * @param string $month Y-m.
 * @param int    $calls Calls wanted.
 * @param int    $cap   Calls a month.
 */
function insightweb_openai_within( array $state, string $month, int $calls, int $cap ): bool {
	$used = ( $state['month'] ?? '' ) === $month ? (int) ( $state['calls'] ?? 0 ) : 0;
	return $used + $calls <= $cap;
}

/**
 * The note offered to an entry saved as a generic key whose label is "openai": it is told how to become OpenAI ads, and
 * nothing changes until the owner chooses it in Edit. Pure.
 *
 * @param string $kind  The entry's kind.
 * @param string $label The entry's label.
 */
function insightweb_openai_offer_line( string $kind, string $label ): string {
	if ( 'generic' !== $kind || 'openai' !== strtolower( trim( $label ) ) ) {
		return '';
	}
	return __( 'This looks like the OpenAI ads entry. Edit it and choose For: OpenAI ads to read its reporting. Nothing changes until you do.', 'insightweb' );
}

/** The line that says what the openai-conversion key is for. Pure. */
function insightweb_openai_conversion_line(): string {
	return __( 'The openai-conversion key is only for sending events to OpenAI. This plugin does not send events, so that key is not used here.', 'insightweb' );
}

/**
 * The card's status for an OpenAI ads row: its own words. Pure.
 *
 * @param array      $st         Stored state (passed, last).
 * @param array|null $check      The last Check (ok, message), or null.
 * @param string     $check_when Formatted time of that Check.
 * @return array{label: string, tone: string, note: string}
 */
function insightweb_openai_row_status( array $st, ?array $check, string $check_when ): array {
	if ( is_array( $check ) && empty( $check['ok'] ) ) {
		/* translators: 1: date and time of the check, 2: the reason. */
		return array( 'label' => __( 'Check failed', 'insightweb' ), 'tone' => 'error', 'note' => sprintf( __( 'Key check %1$s failed: %2$s', 'insightweb' ), $check_when, (string) ( $check['message'] ?? '' ) ) );
	}
	if ( empty( $st['passed'] ) ) {
		return array( 'label' => __( 'Key saved', 'insightweb' ), 'tone' => 'warn', 'note' => __( 'Press Check. Nothing is read until the key passes.', 'insightweb' ) );
	}
	$last = is_array( $st['last'] ?? null ) ? $st['last'] : null;
	if ( null === $last ) {
		return array( 'label' => __( 'Key checked', 'insightweb' ), 'tone' => 'ok', 'note' => __( 'Reads the ad account once a day. No read yet.', 'insightweb' ) );
	}
	if ( empty( $last['ok'] ) ) {
		return array( 'label' => __( 'Read failed', 'insightweb' ), 'tone' => 'error', 'note' => (string) ( $last['error'] ?? '' ) );
	}
	return array( 'label' => __( 'Reading', 'insightweb' ), 'tone' => 'ok', 'note' => __( 'Reads the ad account once a day.', 'insightweb' ) );
}

/* ---------- Kind, state and calls ---------- */

add_filter(
	'insightweb_integration_kinds',
	static function ( $list ) {
		$list['openai-ads'] = array(
			'label'    => __( 'OpenAI ads', 'insightweb' ),
			'provides' => array(),
			'driver'   => null, // reads its own data (insights and pixel events), never keyword rows
			'src'      => 'ext_openai_ads',
			'note'     => __( 'Reads the ad account\'s spend, clicks and conversions for the last 28 days, once a day, and the pixel\'s recent events. Needs the Advertiser API key. Nothing is sent to OpenAI.', 'insightweb' ),
			'test'     => static fn( string $value, string $slug = '' ) => insightweb_openai_test( $value, $slug ),
		);
		return $list;
	}
);

/**
 * The stored state of one OpenAI ads integration, with the month's calls restarted when the month changes.
 *
 * @param string $slug Integration slug.
 */
function insightweb_openai_state( string $slug ): array {
	$all = get_option( INSIGHTWEB_OPENAI_OPTION, array() );
	$st  = is_array( $all ) && is_array( $all[ $slug ] ?? null ) ? $all[ $slug ] : array();
	if ( ( $st['month'] ?? '' ) !== gmdate( 'Y-m' ) ) {
		$st['month'] = gmdate( 'Y-m' );
		$st['calls'] = 0;
	}
	return $st;
}

/** Merge values into one OpenAI ads integration's state. */
function insightweb_openai_save( string $slug, array $set ): void {
	$all          = get_option( INSIGHTWEB_OPENAI_OPTION, array() );
	$all          = is_array( $all ) ? $all : array();
	$all[ $slug ] = array_merge( insightweb_openai_state( $slug ), $set );
	update_option( INSIGHTWEB_OPENAI_OPTION, $all, false );
}

/**
 * One GET to the ads host. A counted call is refused past the monthly cap. Returns the decoded body, or WP_Error with the
 * reason in plain words (OpenAI's own message included).
 *
 * @param string $slug    Integration slug (for the count).
 * @param string $key     The Advertiser key for the Authorization header.
 * @param string $path    Path under v1.
 * @param array  $query   Query values.
 * @param bool   $counted Whether this call counts toward the monthly cap.
 * @return array|WP_Error
 */
function insightweb_openai_get( string $slug, string $key, string $path, array $query = array(), bool $counted = false ) {
	if ( $counted ) {
		$st = insightweb_openai_state( $slug );
		if ( ! insightweb_openai_within( $st, gmdate( 'Y-m' ), 1, INSIGHTWEB_OPENAI_CAP ) ) {
			return new WP_Error( 'insightweb_openai', __( 'The monthly read limit is used up. The reads start again next month.', 'insightweb' ) );
		}
		insightweb_openai_save( $slug, array( 'calls' => (int) $st['calls'] + 1 ) );
	}
	$r = insightweb_drv_http( 'GET', insightweb_openai_endpoint( $path, $query ), array( 'Authorization' => 'Bearer ' . $key ), null, $key );
	if ( is_wp_error( $r ) ) {
		return new WP_Error( 'insightweb_openai', insightweb_openai_reason( array(), $key, 0 ) );
	}
	list( $code, $data ) = $r;
	if ( 200 !== $code ) {
		return new WP_Error( 'insightweb_openai', insightweb_openai_reason( is_array( $data ) ? $data : array(), $key, (int) $code ) );
	}
	return is_array( $data ) ? $data : array();
}

/**
 * Check: the ad account's insights with no time range, as the Advertiser key's own check. Not counted toward the cap.
 *
 * @param string $value Advertiser key.
 * @param string $slug  Integration slug, to save the result to.
 * @return true|WP_Error
 */
function insightweb_openai_test( string $value, string $slug = '' ) {
	if ( '' === $value ) {
		return new WP_Error( 'insightweb_key_test', __( 'Nothing is saved to test.', 'insightweb' ) );
	}
	$res = insightweb_openai_get( $slug, $value, 'ad_account/insights' );
	if ( is_wp_error( $res ) ) {
		if ( '' !== $slug ) {
			insightweb_openai_save( $slug, array( 'passed' => false ) );
		}
		return new WP_Error( 'insightweb_key_test', $res->get_error_message() );
	}
	if ( '' !== $slug ) {
		insightweb_openai_save(
			$slug,
			array(
				'passed'  => true,
				'checked' => time(),
			)
		);
	}
	return true;
}

/**
 * One insights read for a level over the window. If OpenAI's 400 names the account's timezone, that timezone is stored
 * and the read is made once more with the window in it. Counted per call.
 *
 * @param string $slug  Integration slug.
 * @param string $key   Advertiser key.
 * @param string $level ad_account or campaign.
 * @param int    $now   Unix time.
 * @return array|WP_Error
 */
function insightweb_openai_insights( string $slug, string $key, string $level, int $now ) {
	$tz = insightweb_openai_zone( (string) ( insightweb_openai_state( $slug )['tz'] ?? 'UTC' ) );
	$w  = insightweb_openai_window( $now, INSIGHTWEB_OPENAI_DAYS, $tz );
	$r  = insightweb_openai_get( $slug, $key, 'ad_account/insights', insightweb_openai_insights_query( $level, $w['start'], $w['end'] ), true );
	if ( is_wp_error( $r ) ) {
		$named = insightweb_openai_tz_from_error( $r->get_error_message() );
		if ( '' !== $named && $named !== $tz ) {
			insightweb_openai_save( $slug, array( 'tz' => $named ) );
			$w = insightweb_openai_window( $now, INSIGHTWEB_OPENAI_DAYS, $named );
			$r = insightweb_openai_get( $slug, $key, 'ad_account/insights', insightweb_openai_insights_query( $level, $w['start'], $w['end'] ), true );
		}
	}
	return $r;
}

/**
 * One run: the account's insights for the last 28 days, the campaigns, and the pixel's events when a pixel is saved.
 * Stops at the first failed call and keeps the reason. Saves the totals only when every call succeeds.
 *
 * @param string $slug Integration slug.
 * @return array|WP_Error Outcome: at, ok, rows, calls, error.
 */
function insightweb_openai_run( string $slug ) {
	$data  = (array) apply_filters( 'insightweb_custom_integration_data', array(), 'custom-' . $slug );
	$key   = trim( (string) ( $data['value'] ?? '' ) );
	$st    = insightweb_openai_state( $slug );
	$pixel = (string) ( $st['pixel'] ?? '' );
	if ( '' === $key || empty( $st['passed'] ) ) {
		return new WP_Error( 'insightweb_openai', __( 'Off until the key passes its Check.', 'insightweb' ) );
	}
	$now  = time();
	$need = insightweb_openai_calls_per_day( '' !== $pixel );
	if ( ! insightweb_openai_within( $st, gmdate( 'Y-m' ), $need, INSIGHTWEB_OPENAI_CAP ) ) {
		return new WP_Error( 'insightweb_openai', __( 'The monthly read limit is used up. The reads start again next month.', 'insightweb' ) );
	}
	$done = 0;
	$fail = static function ( string $what, WP_Error $e, int $done ) use ( $slug, $now ) {
		$report = array(
			'at'    => $now,
			'ok'    => false,
			'rows'  => 0,
			'calls' => $done,
			'error' => $what . ': ' . $e->get_error_message(),
		);
		insightweb_openai_save( $slug, array( 'last' => $report ) );
		return $report;
	};

	$acct = insightweb_openai_insights( $slug, $key, 'ad_account', $now );
	if ( is_wp_error( $acct ) ) {
		return $fail( __( 'Account read', 'insightweb' ), $acct, $done );
	}
	++$done;
	$camp = insightweb_openai_insights( $slug, $key, 'campaign', $now );
	if ( is_wp_error( $camp ) ) {
		return $fail( __( 'Campaign read', 'insightweb' ), $camp, $done );
	}
	++$done;
	$events = null;
	if ( '' !== $pixel ) {
		$ev = insightweb_openai_get( $slug, $key, 'conversions/events', array( 'pid' => $pixel, 'limit' => 50 ), true );
		if ( is_wp_error( $ev ) ) {
			return $fail( __( 'Pixel events read', 'insightweb' ), $ev, $done );
		}
		++$done;
		$events = insightweb_openai_events_count( $ev );
	}

	$totals = insightweb_openai_totals( $acct );
	$report = array(
		'at'    => $now,
		'ok'    => true,
		'rows'  => (int) $totals['days'],
		'calls' => $done,
		'error' => '',
	);
	$save = array(
		'totals'    => $totals,
		'campaigns' => insightweb_openai_campaign_rows( $camp ),
		'events'    => $events,
		'last'      => $report,
	);
	// The answer names the account's timezone too; keep it, so the next window is in it.
	$answered = insightweb_openai_zone( (string) ( $acct['timezone'] ?? '' ) );
	if ( isset( $acct['timezone'] ) && 'UTC' !== $answered ) {
		$save['tz'] = $answered;
	}
	insightweb_openai_save( $slug, $save );
	return $report;
}

/** The daily job: every OpenAI ads integration whose key has passed and whose read is due, each under the run log. */
function insightweb_openai_run_all(): void {
	if ( get_option( 'insightweb_off' ) || ! function_exists( 'insightweb_custom_all' ) ) {
		return;
	}
	foreach ( insightweb_custom_all() as $slug => $d ) {
		if ( 'openai-ads' !== (string) ( $d['kind'] ?? '' ) || ! insightweb_conn_enabled( 'custom-' . $slug ) ) {
			continue;
		}
		$st = insightweb_openai_state( (string) $slug );
		if ( empty( $st['passed'] ) || ! insightweb_openai_due( $st, time() ) ) {
			continue;
		}
		insightweb_openai_run_one( 'custom-' . $slug );
	}
}

/**
 * One integration's run under the run-log guard.
 *
 * @param string $id custom-<slug>.
 */
function insightweb_openai_run_one( string $id ) {
	return insightweb_si_run_guard( $id, 'insightweb_openai_run_unguarded', $id );
}

/** The job itself, run under the guard by insightweb_openai_run_one(). */
function insightweb_openai_run_unguarded( string $id ) {
	insightweb_si_run_start( $id );
	$r = insightweb_openai_run( substr( $id, 7 ) );
	if ( is_wp_error( $r ) ) {
		insightweb_si_run_fail( $id, $r->get_error_message() );
		return $r->get_error_message();
	}
	if ( ! $r['ok'] ) {
		insightweb_si_run_fail( $id, (string) $r['error'] );
		return $r;
	}
	insightweb_si_run_ok(
		$id,
		array(
			'rows'  => (int) $r['rows'],
			'calls' => (int) $r['calls'],
		)
	);
	return $r;
}

/**
 * Whether an OpenAI ads integration is wanted now: switched on, and its key has passed its Check. The daily job applies the same test.
 */
function insightweb_openai_wanted(): bool {
	if ( ! function_exists( 'insightweb_custom_all' ) ) {
		return false;
	}
	foreach ( insightweb_custom_all() as $slug => $d ) {
		if ( 'openai-ads' === ( $d['kind'] ?? '' ) && insightweb_conn_enabled( 'custom-' . $slug ) && ! empty( insightweb_openai_state( (string) $slug )['passed'] ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Keep the daily job booked while an OpenAI ads integration is wanted, and take it off once none is. With the plugin off nothing changes.
 */
function insightweb_openai_schedule(): void {
	if ( get_option( 'insightweb_off' ) ) {
		return;
	}
	$next = wp_next_scheduled( INSIGHTWEB_OPENAI_EVENT );
	if ( insightweb_openai_wanted() ) {
		if ( ! $next ) {
			wp_schedule_event( time() + 1800, 'daily', INSIGHTWEB_OPENAI_EVENT );
		}
	} elseif ( $next ) {
		wp_clear_scheduled_hook( INSIGHTWEB_OPENAI_EVENT );
	}
}

/** Save the pixel id typed on the card, from the form's own nonce. An empty or invalid id clears it. */
function insightweb_openai_pixel_save(): void {
	$slug  = isset( $_POST['slug'] ) ? sanitize_key( wp_unslash( $_POST['slug'] ) ) : '';
	$nonce = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
	if ( ! current_user_can( 'manage_options' ) || '' === $slug || ! wp_verify_nonce( $nonce, 'insightweb_openai_pixel_' . $slug ) ) {
		wp_die( esc_html__( 'The pixel id could not be saved. Please try again from Settings.', 'insightweb' ) );
	}
	$pixel = isset( $_POST['pixel_id'] ) ? insightweb_openai_pixel_id( sanitize_text_field( wp_unslash( $_POST['pixel_id'] ) ) ) : '';
	insightweb_openai_save(
		$slug,
		array(
			'pixel'  => $pixel,
			'events' => null,
		)
	);
	wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=insightweb' ) );
	exit;
}
add_action( 'admin_post_insightweb_openai_pixel', 'insightweb_openai_pixel_save' );
add_action( INSIGHTWEB_OPENAI_EVENT, 'insightweb_openai_run_all' );
add_action( 'init', 'insightweb_openai_schedule' );
add_filter( 'insightweb_si_cron_hooks', fn( $h ) => array_merge( (array) $h, array( INSIGHTWEB_OPENAI_EVENT ) ) );

/* ---------- The card ---------- */

/**
 * The card's extra HTML for a connection row: the OpenAI ads readout for the kind, or the offer for an entry named
 * "openai" that is still a generic key. '' for any other row.
 *
 * @param string $conn_id custom-<slug>.
 */
function insightweb_openai_card_html( string $conn_id ): string {
	if ( 0 !== strpos( $conn_id, 'custom-' ) || ! function_exists( 'insightweb_custom_all' ) ) {
		return '';
	}
	$slug = substr( $conn_id, 7 );
	$d    = insightweb_custom_all()[ $slug ] ?? null;
	if ( ! $d ) {
		return '';
	}
	if ( 'openai-ads' === (string) $d['kind'] ) {
		return insightweb_openai_labels_html( $slug );
	}
	$offer = insightweb_openai_offer_line( (string) $d['kind'], (string) ( $d['label'] ?? '' ) );
	return '' !== $offer ? '<p class="description">' . esc_html( $offer ) . '</p>' : '';
}

/** The state pills, the last read, the totals and the pixel form, for one OpenAI ads integration. */
function insightweb_openai_labels_html( string $slug ): string {
	$st   = insightweb_openai_state( $slug );
	$pill = static function ( string $state, string $text, string $title ): string {
		return '<span class="insightweb-drv-label" title="' . esc_attr( $title ) . '">' . insightweb_pill( $state, $text, '', 'sm' ) . '<span class="screen-reader-text">' . esc_html( $title ) . '</span></span> ';
	};
	$out = '';
	if ( empty( $st['passed'] ) ) {
		$out .= $pill( 'neutral', __( 'Off until the key passes', 'insightweb' ), __( 'Press Check after saving the Advertiser key. Nothing is read until it passes.', 'insightweb' ) );
	} else {
		/* translators: %s: date and time of the Check. */
		$out .= $pill( 'success', __( 'Key passes', 'insightweb' ), sprintf( __( 'Checked %s', 'insightweb' ), wp_date( 'j M Y, H:i', (int) ( $st['checked'] ?? time() ) ) ) );
	}
	if ( isset( $st['last'] ) && is_array( $st['last'] ) ) {
		$last = $st['last'];
		/* translators: %s: date and time of the read. */
		$when = wp_date( 'j M Y, H:i', (int) $last['at'] );
		if ( ! empty( $last['ok'] ) && 0 === (int) $last['rows'] ) {
			/* translators: %s: date and time of the last read. */
			$out .= $pill( 'neutral', __( 'Last read: no ad activity', 'insightweb' ), sprintf( __( 'Read %s', 'insightweb' ), $when ) );
		} elseif ( ! empty( $last['ok'] ) ) {
			$out .= $pill( 'success', sprintf( /* translators: %d: days read. */ __( 'Last read: %d days', 'insightweb' ), (int) $last['rows'] ), sprintf( __( 'Read %s', 'insightweb' ), $when ) );
		} else {
			$out .= $pill( 'error', __( 'Last read failed', 'insightweb' ), (string) $last['error'] );
		}
	}
	$out .= $pill(
		'neutral',
		sprintf( /* translators: 1: calls used, 2: calls allowed. */ __( '%1$d of %2$d calls used this month', 'insightweb' ), (int) ( $st['calls'] ?? 0 ), INSIGHTWEB_OPENAI_CAP ),
		__( 'One read a day: the account, the campaigns and, with a pixel, its events. Check calls are not counted.', 'insightweb' )
	);

	$lines = '';
	if ( ! empty( $st['tz'] ) ) {
		$lines .= '<p class="description">' . esc_html( sprintf( /* translators: %s: timezone. */ __( 'Ad account timezone: %s.', 'insightweb' ), (string) $st['tz'] ) ) . '</p>';
	}
	if ( ! empty( $st['totals'] ) && is_array( $st['totals'] ) ) {
		$lines .= '<p class="description">' . esc_html( insightweb_openai_activity_line( $st['totals'] ) ) . '</p>';
	}
	if ( ! empty( $st['campaigns'] ) ) {
		$lines .= '<p class="description">' . esc_html( sprintf( /* translators: %d: campaigns read. */ __( 'Campaigns read: %d.', 'insightweb' ), count( $st['campaigns'] ) ) ) . '</p>';
	}
	$pixel = (string) ( $st['pixel'] ?? '' );
	if ( '' !== $pixel && isset( $st['events'] ) ) {
		$lines .= '<p class="description">' . esc_html( (int) $st['events'] > 0
			? sprintf( /* translators: %d: events. */ __( 'Pixel: %d events in the last 15 minutes.', 'insightweb' ), (int) $st['events'] )
			: __( 'Pixel: no events in the last 15 minutes. A quiet pixel is not an error; check Test in Ads Manager.', 'insightweb' ) ) . '</p>';
	}

	$form = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="insightweb-readform">'
		. '<input type="hidden" name="action" value="insightweb_openai_pixel"><input type="hidden" name="slug" value="' . esc_attr( $slug ) . '">'
		. wp_nonce_field( 'insightweb_openai_pixel_' . $slug, '_wpnonce', true, false )
		. '<label>' . esc_html__( 'Pixel id', 'insightweb' ) . ' <input type="text" name="pixel_id" value="' . esc_attr( $pixel ) . '" maxlength="64"></label> '
		. '<button type="submit" class="button">' . esc_html__( 'Save pixel id', 'insightweb' ) . '</button>'
		. '<p class="description">' . esc_html__( 'Copy the pixel id from Ads Manager. Leave it empty to read the account only.', 'insightweb' ) . '</p></form>';

	return '<span class="insightweb-drv-labels">' . $out . '</span>'
		. '<details class="insightweb-row__keys"><summary class="insightweb-row__keys-summary">' . esc_html__( 'OpenAI Ads settings', 'insightweb' ) . '</summary>'
		. '<p class="description">' . esc_html__( 'Reads the ad account\'s spend, clicks, impressions and conversions for the last 28 days, once a day. Nothing is sent to OpenAI.', 'insightweb' ) . '</p>'
		. $lines . $form
		. '<p class="description">' . esc_html( insightweb_openai_conversion_line() ) . '</p></details>';
}
