<?php
/**
 * Pinterest adapter. An integration of kind "pinterest" (Settings → Connections) reads, once a day and only after its
 * token passes Check, the account analytics of the Pinterest account for the last 28 days: impressions, outbound clicks,
 * pin clicks and saves, per day (GET /v5/user_account/analytics, scope user_accounts:read).
 *
 * The owner pastes one OAuth user access token. Check calls GET /v5/user_account on the production host. Pinterest answers
 * a trial app (code 3) on that host, so only that exact answer makes Check try the sandbox host once; the card says which
 * host answered. Pinterest's own reference marks the analytics endpoints as not available on the sandbox, so a trial app
 * gets no analytics read until standard access is granted. Top pins is not read: its query parameters are not confirmed
 * in Pinterest's reference yet.
 *
 * Every call is a GET with the token in the Authorization header, never in an address. The reads share
 * INSIGHTWEB_PINTEREST_CAP calls a month; Check calls are not counted. An error is passed on in plain words with the token
 * removed, and nothing written to the run log carries the token.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const INSIGHTWEB_PINTEREST_HOST    = 'https://api.pinterest.com/v5';
const INSIGHTWEB_PINTEREST_SANDBOX = 'https://api-sandbox.pinterest.com/v5';
const INSIGHTWEB_PINTEREST_OPTION  = 'insightweb_pinterest_state';
const INSIGHTWEB_PINTEREST_EVENT   = 'insightweb_pinterest_daily';
const INSIGHTWEB_PINTEREST_CAP     = 30; // account analytics reads a month, across all Pinterest integrations.
const INSIGHTWEB_PINTEREST_DAYS    = 28;

/* ---------- Pure parts (no WordPress calls) ---------- */

/**
 * The address of a path on one host. The token is never put in it.
 *
 * @param string $host  Host base: INSIGHTWEB_PINTEREST_HOST or INSIGHTWEB_PINTEREST_SANDBOX.
 * @param string $path  Path, such as /user_account.
 * @param array  $query Query values, in order.
 */
function insightweb_pinterest_endpoint( string $host, string $path, array $query = array() ): string {
	$q = $query ? '?' . http_build_query( $query, '', '&', PHP_QUERY_RFC3986 ) : '';
	return rtrim( $host, '/' ) . '/' . ltrim( $path, '/' ) . $q;
}

/** Whether a 401 answer is Pinterest's trial-access refusal (code 3). Pure. */
function insightweb_pinterest_is_trial( int $code, array $json ): bool {
	return 401 === $code && '3' === (string) ( $json['code'] ?? '' );
}

/**
 * The reason for a failed answer, in plain words. The token is removed from the service's own words and tags are
 * stripped, so the reason never carries the token. Pure.
 *
 * @param array  $err    The decoded answer: code and message.
 * @param string $secret The token, to remove from any words shown.
 * @param int    $code   The HTTP status.
 */
function insightweb_pinterest_reason( array $err, string $secret, int $code ): string {
	$pc  = (string) ( $err['code'] ?? '' );
	$msg = wp_strip_all_tags( (string) ( $err['message'] ?? '' ) );
	if ( '' !== $secret ) {
		$msg = str_replace( $secret, '', $msg );
	}
	if ( '3' === $pc || insightweb_pinterest_is_trial( $code, $err ) ) {
		return __( 'Pinterest says this app is on trial access, which cannot read this data. Request standard access for the app in the Pinterest developer console.', 'insightweb' );
	}
	if ( '2' === $pc ) {
		return __( 'Pinterest says the access token has expired. Make a new access token for the app in the Pinterest developer console, and save it here.', 'insightweb' );
	}
	if ( in_array( $code, array( 401, 403 ), true ) && preg_match( '/scope/i', $msg ) ) {
		/* translators: %s: Pinterest's own words about the missing scope. */
		return sprintf( __( 'Pinterest says the token is missing a scope: %s', 'insightweb' ), $msg );
	}
	if ( 429 === $code || preg_match( '/rate|limit/i', $msg ) ) {
		return __( 'Pinterest\'s rate limit was reached. The next run tries again.', 'insightweb' );
	}
	if ( '' === $msg ) {
		/* translators: %d: HTTP status code. */
		return sprintf( __( 'Pinterest answered HTTP %d.', 'insightweb' ), $code );
	}
	return substr( $msg, 0, 200 );
}

/** The state of one scope from the answer to a call that needs it: granted, missing, or not checked. Pure. */
function insightweb_pinterest_scope_state( int $code ): string {
	if ( 200 === $code ) {
		return 'granted';
	}
	if ( in_array( $code, array( 401, 403 ), true ) ) {
		return 'missing';
	}
	return 'not checked';
}

/**
 * The 28 days to read: the last 28 full days, ending yesterday (today is not complete). Pure.
 *
 * @param int $now Unix time.
 * @return array{start: string, end: string} Dates as Y-m-d, in UTC.
 */
function insightweb_pinterest_window( int $now ): array {
	return array(
		'start' => gmdate( 'Y-m-d', $now - INSIGHTWEB_PINTEREST_DAYS * 86400 ),
		'end'   => gmdate( 'Y-m-d', $now - 86400 ),
	);
}

/**
 * The daily rows of the account analytics answer. The answer groups the days under a split name (all, without a split);
 * each group has daily_metrics, one entry per day with its counts. A day with a bad date is left out, a count that is
 * not in the answer is 0, and at most the last 28 days are kept. Pure.
 *
 * @param array $json Decoded answer.
 * @return array<int, array{date: string, impressions: int, outbound_clicks: int, pin_clicks: int, saves: int}>
 */
function insightweb_pinterest_analytics_rows( array $json ): array {
	$out = array();
	foreach ( $json as $group ) {
		if ( ! is_array( $group ) ) {
			continue;
		}
		foreach ( (array) ( $group['daily_metrics'] ?? array() ) as $d ) {
			$date = is_array( $d ) ? (string) ( $d['date'] ?? '' ) : '';
			if ( 1 !== preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
				continue;
			}
			$m     = is_array( $d['metrics'] ?? null ) ? $d['metrics'] : array();
			$out[] = array(
				'date'            => $date,
				'impressions'     => (int) ( $m['IMPRESSION'] ?? 0 ),
				'outbound_clicks' => (int) ( $m['OUTBOUND_CLICK'] ?? 0 ),
				'pin_clicks'      => (int) ( $m['PIN_CLICK'] ?? 0 ),
				'saves'           => (int) ( $m['SAVE'] ?? 0 ),
			);
		}
	}
	usort( $out, static fn( $a, $b ) => strcmp( $a['date'], $b['date'] ) );
	return array_slice( $out, -INSIGHTWEB_PINTEREST_DAYS );
}

/**
 * Whether `$calls` more reads fit the month's cap. Returns [ok, state] where state holds the month and the calls counted
 * (not counted when refused). Pure.
 *
 * @param array  $state The stored state (month, calls).
 * @param string $month Current month, Y-m.
 * @param int    $calls Calls this read makes.
 * @param int    $cap   Calls allowed a month.
 * @return array{0: bool, 1: array{month: string, calls: int}}
 */
function insightweb_pinterest_budget( array $state, string $month, int $calls, int $cap ): array {
	$used = ( (string) ( $state['month'] ?? '' ) ) === $month ? (int) ( $state['calls'] ?? 0 ) : 0;
	if ( $used + $calls > $cap ) {
		return array( false, array( 'month' => $month, 'calls' => $used ) );
	}
	return array( true, array( 'month' => $month, 'calls' => $used + $calls ) );
}

/**
 * The card's status for one Pinterest integration: a label, a tone and a note. Pure.
 *
 * @param array       $st         The stored state of the integration.
 * @param array|null  $check      The last Check's outcome, from the custom-integration checks option, or null.
 * @param string      $check_when When the Check ran, as shown.
 */
function insightweb_pinterest_row_status( array $st, ?array $check, string $check_when ): array {
	if ( is_array( $check ) && empty( $check['ok'] ) ) {
		/* translators: 1: date and time of the check, 2: the reason. */
		return array( 'label' => __( 'Check failed', 'insightweb' ), 'tone' => 'error', 'note' => sprintf( __( 'Key check %1$s failed: %2$s', 'insightweb' ), $check_when, (string) ( $check['message'] ?? '' ) ) );
	}
	if ( empty( $st['passed'] ) ) {
		return array( 'label' => __( 'Key saved', 'insightweb' ), 'tone' => 'warn', 'note' => __( 'Press Check. Nothing is read until the key passes.', 'insightweb' ) );
	}
	if ( 'trial' === (string) ( $st['access'] ?? '' ) ) {
		return array( 'label' => __( 'On trial access', 'insightweb' ), 'tone' => 'warn', 'note' => __( 'Checked on the sandbox. The account analytics need standard access, so nothing is read until it is granted.', 'insightweb' ) );
	}
	$last = is_array( $st['last'] ?? null ) ? $st['last'] : null;
	if ( null === $last ) {
		return array( 'label' => __( 'Key checked', 'insightweb' ), 'tone' => 'ok', 'note' => __( 'Reads once a day: account analytics for the last 28 days. No read yet.', 'insightweb' ) );
	}
	if ( empty( $last['ok'] ) ) {
		return array( 'label' => __( 'Read failed', 'insightweb' ), 'tone' => 'error', 'note' => (string) ( $last['error'] ?? '' ) );
	}
	return array( 'label' => __( 'Reading', 'insightweb' ), 'tone' => 'ok', 'note' => sprintf( /* translators: %d: days of analytics read. */ __( '%d days of account analytics read.', 'insightweb' ), (int) ( $last['rows'] ?? 0 ) ) );
}

/** Whether a host is Pinterest's: pinterest.com or one of its subdomains. Pure. */
function insightweb_pinterest_is_pinterest( string $host ): bool {
	$h = strtolower( trim( $host ) );
	return 'pinterest.com' === $h || 1 === preg_match( '/\.pinterest\.com$/', $h );
}

/* ---------- Kind, state and calls ---------- */

add_filter(
	'insightweb_integration_kinds',
	static function ( $list ) {
		$list['pinterest'] = array(
			'label'    => __( 'Pinterest', 'insightweb' ),
			'provides' => array(),
			'driver'   => null, // reads its own data (account analytics), never keyword rows
			'src'      => 'ext_pinterest',
			'note'     => __( 'Reads the account analytics of one Pinterest account for the last 28 days, once a day, within 30 calls a month. Nothing is read until the token passes Check. Data needs standard access.', 'insightweb' ),
			'test'     => static fn( string $value, string $slug = '' ) => insightweb_pinterest_test( $value, $slug ),
		);
		return $list;
	}
);

/**
 * The stored state of one Pinterest integration, with the month's call count restarted when the month changes.
 *
 * @param string $slug Integration slug.
 */
function insightweb_pinterest_state( string $slug ): array {
	$all = (array) get_option( INSIGHTWEB_PINTEREST_OPTION, array() );
	$st  = is_array( $all[ $slug ] ?? null ) ? $all[ $slug ] : array();
	list( , $next ) = insightweb_pinterest_budget( $st, gmdate( 'Y-m' ), 0, INSIGHTWEB_PINTEREST_CAP );
	$st['month']    = $next['month'];
	$st['calls']    = $next['calls'];
	return $st;
}

/**
 * Keeps some of an integration's state. The rest stays.
 *
 * @param string $slug Integration slug.
 * @param array  $set  Keys to keep.
 */
function insightweb_pinterest_save( string $slug, array $set ): void {
	$all          = (array) get_option( INSIGHTWEB_PINTEREST_OPTION, array() );
	$all[ $slug ] = array_merge( is_array( $all[ $slug ] ?? null ) ? $all[ $slug ] : array(), $set );
	update_option( INSIGHTWEB_PINTEREST_OPTION, $all, false );
}

/**
 * One GET to Pinterest. Returns [code, decoded answer], or [0, message] when the request itself failed.
 *
 * @param string $host  Host base.
 * @param string $token The token (Authorization header only).
 * @param string $path  Path.
 * @param array  $query Query values.
 * @return array{0: int, 1: array}
 */
function insightweb_pinterest_get( string $host, string $token, string $path, array $query = array() ): array {
	$r = insightweb_drv_http( 'GET', insightweb_pinterest_endpoint( $host, $path, $query ), array( 'Authorization' => 'Bearer ' . $token ), null, $token );
	if ( is_wp_error( $r ) ) {
		return array( 0, array( 'message' => $r->get_error_message() ) );
	}
	list( $code, $data ) = $r;
	return array( (int) $code, is_array( $data ) ? $data : array() );
}

/**
 * Check: GET /v5/user_account on production. On the trial answer (code 3) only, the sandbox host is tried once. Then
 * /pins shows whether pins:read is granted. Not counted toward the cap.
 *
 * @param string $value Token.
 * @param string $slug  Integration slug, to save the result to.
 * @return true|array{ok: true, message: string}|WP_Error
 */
function insightweb_pinterest_test( string $value, string $slug = '' ) {
	if ( '' === $value ) {
		return new WP_Error( 'insightweb_key_test', __( 'Nothing is saved to test.', 'insightweb' ) );
	}
	list( $code, $json ) = insightweb_pinterest_get( INSIGHTWEB_PINTEREST_HOST, $value, '/user_account' );
	$host                = INSIGHTWEB_PINTEREST_HOST;
	$access              = 'standard';
	if ( 200 !== $code && insightweb_pinterest_is_trial( $code, $json ) ) {
		list( $code, $json ) = insightweb_pinterest_get( INSIGHTWEB_PINTEREST_SANDBOX, $value, '/user_account' );
		$host                = INSIGHTWEB_PINTEREST_SANDBOX;
		$access              = 'trial';
	}
	if ( 200 !== $code ) {
		$msg = insightweb_pinterest_reason( $json, $value, $code );
		if ( '' !== $slug ) {
			insightweb_pinterest_save( $slug, array( 'passed' => false, 'checked' => time(), 'message' => $msg ) );
		}
		return new WP_Error( 'insightweb_key_test', $msg );
	}
	list( $pc ) = insightweb_pinterest_get( $host, $value, '/pins' );
	$scopes     = array(
		'user_accounts:read' => 'granted',
		'pins:read'          => insightweb_pinterest_scope_state( $pc ),
		'boards:read'        => 'not checked', // no read uses it yet, so it is not called
	);
	$message    = 'trial' === $access
		? __( 'Key accepted on the sandbox, because the app is on trial access. The account analytics need standard access; nothing is read until it is granted.', 'insightweb' )
		: __( 'Key accepted on production. The account analytics can be read once a day.', 'insightweb' );
	if ( '' !== $slug ) {
		insightweb_pinterest_save(
			$slug,
			array(
				'passed'  => true,
				'checked' => time(),
				'host'    => 'trial' === $access ? 'sandbox' : 'production',
				'access'  => $access,
				'scopes'  => $scopes,
				'message' => $message,
			)
		);
	}
	return array( 'ok' => true, 'message' => $message );
}

/**
 * One run for one integration: the account analytics of the last 28 days. One counted call. A trial app reads nothing
 * (the analytics are not on the sandbox). Keeps the days read and the outcome.
 *
 * @param string $slug Integration slug.
 * @return array|WP_Error Outcome: at, ok, rows, error.
 */
function insightweb_pinterest_run( string $slug ) {
	$data  = (array) apply_filters( 'insightweb_custom_integration_data', array(), 'custom-' . $slug );
	$token = trim( (string) ( $data['value'] ?? '' ) );
	$st    = insightweb_pinterest_state( $slug );
	if ( '' === $token || empty( $st['passed'] ) ) {
		return new WP_Error( 'insightweb_pinterest', __( 'Off until the key passes its Check.', 'insightweb' ) );
	}
	$now    = time();
	$report = array( 'at' => $now, 'ok' => false, 'rows' => 0, 'error' => '' );
	if ( 'trial' === (string) ( $st['access'] ?? '' ) ) {
		$report['error'] = __( 'This app is on trial access. The account analytics need standard access, so nothing is read until it is granted. Press Check again after that.', 'insightweb' );
		insightweb_pinterest_save( $slug, array( 'last' => $report ) );
		return $report;
	}
	list( $ok, $next ) = insightweb_pinterest_budget( $st, gmdate( 'Y-m' ), 1, INSIGHTWEB_PINTEREST_CAP );
	if ( ! $ok ) {
		$report['error'] = __( 'The monthly call limit is used up. The reads start again next month.', 'insightweb' );
		insightweb_pinterest_save( $slug, array( 'last' => $report ) );
		return $report;
	}
	insightweb_pinterest_save( $slug, array( 'month' => $next['month'], 'calls' => $next['calls'] ) );
	$w                   = insightweb_pinterest_window( $now );
	list( $code, $json ) = insightweb_pinterest_get(
		INSIGHTWEB_PINTEREST_HOST,
		$token,
		'/user_account/analytics',
		array(
			'start_date'   => $w['start'],
			'end_date'     => $w['end'],
			'metric_types' => 'IMPRESSION,OUTBOUND_CLICK,PIN_CLICK,SAVE',
		)
	);
	$save = array();
	if ( 200 !== $code ) {
		$report['error'] = insightweb_pinterest_reason( $json, $token, $code );
	} else {
		$days                  = insightweb_pinterest_analytics_rows( $json );
		$report['ok']          = true;
		$report['rows']        = count( $days );
		$save['days']          = $days;
	}
	$save['last'] = $report;
	insightweb_pinterest_save( $slug, $save );
	return $report;
}

/** The daily job: every Pinterest integration whose token has passed, each under the run log. */
function insightweb_pinterest_run_all(): void {
	if ( get_option( 'insightweb_off' ) || ! function_exists( 'insightweb_custom_all' ) ) {
		return;
	}
	foreach ( insightweb_custom_all() as $slug => $d ) {
		if ( 'pinterest' !== (string) ( $d['kind'] ?? '' ) || ! insightweb_conn_enabled( 'custom-' . $slug ) ) {
			continue;
		}
		if ( empty( insightweb_pinterest_state( (string) $slug )['passed'] ) ) {
			continue; // off until the token passes its Check
		}
		insightweb_pinterest_run_one( 'custom-' . $slug );
	}
}

/**
 * One integration's run under the run-log guard.
 *
 * @param string $id custom-<slug>.
 */
function insightweb_pinterest_run_one( string $id ) {
	return insightweb_si_run_guard( $id, 'insightweb_pinterest_run_unguarded', $id );
}

/** The job itself, run under the guard by insightweb_pinterest_run_one(). Failures are logged without the token. */
function insightweb_pinterest_run_unguarded( string $id ) {
	insightweb_si_run_start( $id );
	$r = insightweb_pinterest_run( substr( $id, 7 ) );
	if ( is_wp_error( $r ) ) {
		insightweb_si_run_fail( $id, $r->get_error_message() );
		return $r->get_error_message();
	}
	if ( empty( $r['ok'] ) ) {
		insightweb_si_run_fail( $id, (string) $r['error'] );
		return (string) $r['error'];
	}
	insightweb_si_run_ok( $id, array( 'rows' => (int) $r['rows'] ) );
	return $r;
}

/**
 * Whether a Pinterest integration is wanted now: switched on, and its token has passed its Check. The daily job applies the same test.
 */
function insightweb_pinterest_wanted(): bool {
	if ( ! function_exists( 'insightweb_custom_all' ) ) {
		return false;
	}
	foreach ( insightweb_custom_all() as $slug => $d ) {
		if ( 'pinterest' === ( $d['kind'] ?? '' ) && insightweb_conn_enabled( 'custom-' . $slug ) && ! empty( insightweb_pinterest_state( (string) $slug )['passed'] ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Keep the daily job booked while a Pinterest integration is wanted, and take it off once none is. With the plugin off nothing changes.
 */
function insightweb_pinterest_schedule(): void {
	if ( get_option( 'insightweb_off' ) ) {
		return;
	}
	$next = wp_next_scheduled( INSIGHTWEB_PINTEREST_EVENT );
	if ( insightweb_pinterest_wanted() ) {
		if ( ! $next ) {
			wp_schedule_event( time() + 2100, 'daily', INSIGHTWEB_PINTEREST_EVENT );
		}
	} elseif ( $next ) {
		wp_clear_scheduled_hook( INSIGHTWEB_PINTEREST_EVENT );
	}
}

add_action( INSIGHTWEB_PINTEREST_EVENT, 'insightweb_pinterest_run_all' );
add_action( 'init', 'insightweb_pinterest_schedule' );
add_filter( 'insightweb_si_cron_hooks', fn( $h ) => array_merge( (array) $h, array( INSIGHTWEB_PINTEREST_EVENT ) ) );

/* ---------- The card ---------- */

/**
 * The card's extra HTML for a connection row: the Pinterest status for a Pinterest integration, and a note for a generic
 * one on a Pinterest address. Nothing changes by itself. '' for anything else.
 *
 * @param string $conn_id custom-<slug>.
 */
function insightweb_pinterest_card_html( string $conn_id ): string {
	if ( 0 !== strpos( $conn_id, 'custom-' ) || ! function_exists( 'insightweb_custom_all' ) ) {
		return '';
	}
	$slug = substr( $conn_id, 7 );
	$d    = insightweb_custom_all()[ $slug ] ?? null;
	if ( ! $d ) {
		return '';
	}
	if ( 'pinterest' === (string) $d['kind'] ) {
		return insightweb_pinterest_labels_html( $slug );
	}
	return insightweb_pinterest_offer_html( $d );
}

/** The status pills, the scopes, the last read and the calls used, for one Pinterest integration. Escaped. */
function insightweb_pinterest_labels_html( string $slug ): string {
	$st    = insightweb_pinterest_state( $slug );
	$pill  = static function ( string $state, string $text, string $title ): string {
		return '<span class="insightweb-drv-label" title="' . esc_attr( $title ) . '">' . insightweb_pill( $state, $text, '', 'sm' ) . '<span class="screen-reader-text">' . esc_html( $title ) . '</span></span> ';
	};
	$out = '';
	if ( empty( $st['passed'] ) ) {
		$out .= $pill( 'neutral', __( 'Off until the token passes', 'insightweb' ), __( 'Press Check after saving the token. Nothing is read until it passes.', 'insightweb' ) );
	} elseif ( 'trial' === (string) ( $st['access'] ?? '' ) ) {
		$out .= $pill( 'warning', __( 'Trial access (sandbox)', 'insightweb' ), __( 'The app is on trial access. Its analytics need standard access, so nothing is read.', 'insightweb' ) );
	} else {
		/* translators: %s: date and time of the Check. */
		$out .= $pill( 'success', __( 'Token passes (production)', 'insightweb' ), sprintf( __( 'Checked %s', 'insightweb' ), wp_date( 'j M Y, H:i', (int) ( $st['checked'] ?? time() ) ) ) );
	}
	if ( isset( $st['last'] ) && is_array( $st['last'] ) ) {
		$last = $st['last'];
		/* translators: %s: date and time of the read. */
		$when = wp_date( 'j M Y, H:i', (int) $last['at'] );
		$out .= ! empty( $last['ok'] )
			? $pill( 'success', sprintf( /* translators: %d: days of analytics read. */ __( 'Last read: %d days', 'insightweb' ), (int) $last['rows'] ), sprintf( __( 'Read %s', 'insightweb' ), $when ) )
			: $pill( 'error', __( 'Last read failed', 'insightweb' ), (string) $last['error'] );
	}
	$out .= $pill(
		'neutral',
		sprintf( /* translators: 1: calls used, 2: calls allowed. */ __( '%1$d of %2$d calls used this month', 'insightweb' ), (int) ( $st['calls'] ?? 0 ), INSIGHTWEB_PINTEREST_CAP ),
		__( 'The monthly limit for the reads. Check calls are not counted.', 'insightweb' )
	);
	$scopes = (array) ( $st['scopes'] ?? array() );
	$parts  = array();
	foreach ( $scopes as $name => $state ) {
		/* translators: 1: scope name, 2: granted, missing or not checked. */
		$parts[] = sprintf( __( '%1$s %2$s', 'insightweb' ), (string) $name, (string) $state );
	}
	$desc = '' !== implode( '', $parts ) ? sprintf( /* translators: %s: the scopes and their states. */ __( 'Scopes: %s.', 'insightweb' ), implode( '; ', $parts ) ) : '';
	$desc = '<p class="description">' . esc_html( $desc . ( '' !== (string) ( $st['message'] ?? '' ) ? ' ' . (string) $st['message'] : '' ) ) . '</p>';
	return '<span class="insightweb-drv-labels">' . $out . '</span>'
		. ( '' !== $desc ? '<details class="insightweb-row__keys"><summary class="insightweb-row__keys-summary">' . esc_html__( 'Pinterest details', 'insightweb' ) . '</summary>' . $desc . '</details>' : '' );
}

/** A generic integration on a Pinterest address: a note that it can be set to Pinterest. Nothing changes by itself. */
function insightweb_pinterest_offer_html( array $d ): string {
	if ( 'generic' !== (string) ( $d['kind'] ?? 'generic' ) ) {
		return '';
	}
	foreach ( array( (string) ( $d['site'] ?? '' ), (string) ( $d['test_url'] ?? '' ) ) as $v ) {
		if ( '' === $v ) {
			continue;
		}
		$host = (string) wp_parse_url( false === strpos( $v, '://' ) ? 'https://' . $v : $v, PHP_URL_HOST );
		if ( insightweb_pinterest_is_pinterest( $host ) ) {
			return '<p class="description insightweb-pinterest-offer">' . esc_html__( 'This looks like Pinterest. Set its kind to Pinterest on its edit screen to read it. Nothing changes until you do.', 'insightweb' ) . '</p>';
		}
	}
	return '';
}
