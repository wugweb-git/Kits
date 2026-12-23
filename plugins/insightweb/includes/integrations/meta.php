<?php
/**
 * Meta (Facebook) adapter. An integration of kind "meta" (Settings → Connections) reads, once a day and only after its key
 * passes Check:
 * - the ad campaigns of one ad account, last 28 days (ads_read): impressions, link clicks and spend;
 * - the clicks of one Facebook Page per day (page_total_actions). The Page's own token comes from /me/accounts for the run
 *   and is kept in memory only.
 *
 * The owner pastes one user access token. Its ad accounts and Pages are listed (me/adaccounts, me/accounts), and one of
 * each is picked from a list, never typed. Every call is a GET to graph.facebook.com with the token in the Authorization
 * header, so it never sits in an address. The reads share INSIGHTWEB_META_CAP calls a month; Check calls are not counted.
 * Nothing is sent to Meta beyond these reads. An error is passed on in plain words with the token removed.
 *
 * Graph version: INSIGHTWEB_META_GRAPH (v27.0, released 4 November 2026, per Meta's blog). Change it here only.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const INSIGHTWEB_META_GRAPH  = 'v27.0';
const INSIGHTWEB_META_OPTION = 'insightweb_meta_state';
const INSIGHTWEB_META_EVENT  = 'insightweb_meta_daily';
const INSIGHTWEB_META_CAP    = 100; // Graph calls a month for the reads, across both reads and all Meta integrations.
const INSIGHTWEB_META_DAYS   = 28;

/* ---------- Pure parts (no WordPress calls) ---------- */

/**
 * The address of a Graph path on the one version. The token is never put in it.
 *
 * @param string $path  Path, such as me/permissions.
 * @param array  $query Query values, in order.
 */
function insightweb_meta_endpoint( string $path, array $query = array() ): string {
	$q = $query ? '?' . http_build_query( $query, '', '&', PHP_QUERY_RFC3986 ) : '';
	return 'https://graph.facebook.com/' . INSIGHTWEB_META_GRAPH . '/' . ltrim( $path, '/' ) . $q;
}

/** The permissions each read needs. */
function insightweb_meta_read_needs(): array {
	return array(
		'ads'  => array( 'ads_read' ),
		'page'    => array( 'pages_show_list', 'pages_read_engagement' ),
		'dataset' => array( 'read_ads_dataset_quality' ),
	);
}

/**
 * The names of the permissions the token has been granted, from /me/permissions. Pure.
 *
 * @param array $perms Decoded answer: data => [ permission, status ].
 * @return string[]
 */
function insightweb_meta_granted( array $perms ): array {
	$out = array();
	foreach ( (array) ( $perms['data'] ?? array() ) as $p ) {
		if ( is_array( $p ) && 'granted' === ( $p['status'] ?? '' ) && '' !== (string) ( $p['permission'] ?? '' ) ) {
			$out[] = (string) $p['permission'];
		}
	}
	return $out;
}

/**
 * The permissions a read needs that the token lacks.
 *
 * @param string   $read    ads or page.
 * @param string[] $granted Granted names.
 * @return string[]
 */
function insightweb_meta_missing( string $read, array $granted ): array {
	return array_values( array_diff( insightweb_meta_read_needs()[ $read ] ?? array(), $granted ) );
}

/**
 * A dataset (pixel) id as typed: digits only, at most 30. Anything else is ''. Pure.
 *
 * @param string $raw The typed value.
 */
function insightweb_meta_dataset_id( string $raw ): string {
	$id = trim( $raw );
	return 1 === preg_match( '/^\d{1,30}$/', $id ) ? $id : '';
}

/**
 * The event rows of a dataset quality answer: the event name and its composite score. Pure.
 *
 * @param array $json Graph's answer: web => [ event_name, composite_score, ... ].
 * @return array<int, array{event: string, score: float}>
 */
function insightweb_meta_dataset_rows( array $json ): array {
	$out = array();
	foreach ( (array) ( $json['web'] ?? array() ) as $e ) {
		if ( ! is_array( $e ) || '' === (string) ( $e['event_name'] ?? '' ) ) {
			continue;
		}
		$out[] = array(
			'event' => (string) $e['event_name'],
			'score' => (float) ( $e['composite_score'] ?? 0 ),
		);
	}
	return $out;
}

/**
 * For each read, whether this token allows it, and the permission it needs when not. Pure.
 *
 * @param string[] $granted Granted names.
 * @return array<int, array{read: string, label: string, allowed: bool, text: string}>
 */
function insightweb_meta_read_lines( array $granted ): array {
	$labels = array(
		'ads'     => __( 'Ad campaigns (last 28 days)', 'insightweb' ),
		'page'    => __( 'Facebook Page clicks', 'insightweb' ),
		'dataset' => __( 'Pixel event match quality', 'insightweb' ),
	);
	$out    = array();
	foreach ( $labels as $read => $label ) {
		$miss  = insightweb_meta_missing( $read, $granted );
		$out[] = array(
			'read'    => $read,
			'label'   => $label,
			'allowed' => ! $miss,
			'text'    => $miss
				? sprintf( /* translators: 1: a read, 2: the permissions it needs. */ __( '%1$s: not read. This token needs %2$s.', 'insightweb' ), $label, implode( ', ', $miss ) )
				: sprintf( /* translators: %s: a read. */ __( '%s: allowed by this token.', 'insightweb' ), $label ),
		);
	}
	return $out;
}

/**
 * What a failed answer means, in plain words. The token is removed from anything shown. Pure.
 *
 * @param array  $err    The error object from Graph (message, code), or what the network said.
 * @param string $secret The token.
 * @param int    $code   HTTP status (0 for a network failure).
 */
function insightweb_meta_reason( array $err, string $secret, int $code ): string {
	$msg  = (string) ( $err['message'] ?? '' );
	$n    = (int) ( $err['code'] ?? 0 );
	$flat = strtolower( $msg );
	if ( false !== strpos( $flat, 'ads_read' ) ) {
		return __( 'Missing permission ads_read. Grant it when the token is made, then press Check again.', 'insightweb' );
	}
	if ( false !== strpos( $flat, 'pages_read_engagement' ) || false !== strpos( $flat, 'pages_show_list' ) ) {
		return __( 'Missing a Page permission (pages_show_list or pages_read_engagement). Grant it when the token is made, then press Check again.', 'insightweb' );
	}
	if ( 190 === $n || false !== strpos( $flat, 'session has expired' ) || false !== strpos( $flat, 'validating access token' ) ) {
		return __( 'The token is expired or no longer valid. Make a new token and save it.', 'insightweb' );
	}
	if ( 429 === $code || in_array( $n, array( 4, 17, 32, 613 ), true ) ) {
		return __( 'Meta limits how often this app can read. The read waits for the next run.', 'insightweb' );
	}
	$clean = '' === $secret ? $msg : str_replace( $secret, '…', $msg );
	$clean = wp_strip_all_tags( $clean );
	/* translators: %d: HTTP status code. */
	return '' === $clean ? sprintf( __( 'Meta refused the read (HTTP %d).', 'insightweb' ), $code ) : sprintf( /* translators: 1: HTTP status code, 2: Meta's own words. */ __( 'Meta answered %1$d: %2$s', 'insightweb' ), $code, mb_substr( $clean, 0, 160 ) );
}

/**
 * The campaign rows of the ads read: name, impressions, link clicks, spend. Pure.
 *
 * @param array $json Decoded insights answer.
 */
function insightweb_meta_ads_rows( array $json ): array {
	$out = array();
	foreach ( (array) ( $json['data'] ?? array() ) as $r ) {
		if ( ! is_array( $r ) || '' === trim( (string) ( $r['campaign_name'] ?? '' ) ) ) {
			continue;
		}
		$out[] = array(
			'name'        => (string) $r['campaign_name'],
			'impressions' => (int) ( $r['impressions'] ?? 0 ),
			'clicks'      => (int) ( $r['inline_link_clicks'] ?? 0 ),
			'spend'       => (float) ( $r['spend'] ?? 0 ),
		);
	}
	return $out;
}

/**
 * The day rows of the Page read: one total per day. An end time is the close of the day in Pacific time, so the day
 * it counts is the one before it in UTC. Pure.
 *
 * @param array $json Decoded insights answer.
 */
function insightweb_meta_page_rows( array $json ): array {
	$out = array();
	foreach ( (array) ( $json['data'] ?? array() ) as $metric ) {
		if ( ! is_array( $metric ) || 'page_total_actions' !== ( $metric['name'] ?? '' ) ) {
			continue;
		}
		foreach ( (array) ( $metric['values'] ?? array() ) as $v ) {
			$t = is_array( $v ) ? strtotime( (string) ( $v['end_time'] ?? '' ) ) : false;
			if ( ! $t ) {
				continue;
			}
			$out[] = array(
				'date'   => gmdate( 'Y-m-d', $t - 43200 ),
				'clicks' => (int) ( $v['value'] ?? 0 ),
			);
		}
	}
	return $out;
}

/**
 * Whether a call fits this month's cap, and the count after it. A call that would pass the cap is refused and not
 * counted. Pure.
 *
 * @param array  $state State with month and calls.
 * @param string $month Y-m.
 * @param int    $calls Calls wanted.
 * @param int    $cap   Calls a month.
 * @return array{0: bool, 1: array{month: string, calls: int}}
 */
function insightweb_meta_budget( array $state, string $month, int $calls, int $cap ): array {
	$used = ( $state['month'] ?? '' ) === $month ? (int) ( $state['calls'] ?? 0 ) : 0;
	if ( $used + $calls > $cap ) {
		return array( false, array( 'month' => $month, 'calls' => $used ) );
	}
	return array( true, array( 'month' => $month, 'calls' => $used + $calls ) );
}

/**
 * The item with this id in a listed set, or null. An empty id is never found. Pure.
 *
 * @param array  $list Items with id and name.
 * @param string $id   Id.
 */
function insightweb_meta_pick( array $list, string $id ): ?array {
	if ( '' === $id ) {
		return null;
	}
	foreach ( $list as $a ) {
		if ( is_array( $a ) && (string) ( $a['id'] ?? '' ) === $id ) {
			return $a;
		}
	}
	return null;
}

/**
 * The id and name of each listed account or Page. Anything else in the answer (a Page's token, status) is dropped. Pure.
 *
 * @param array $json Decoded answer: data => [ id, name ].
 * @return array<int, array{id: string, name: string}>
 */
function insightweb_meta_accounts( array $json ): array {
	$out = array();
	foreach ( (array) ( $json['data'] ?? array() ) as $a ) {
		if ( ! is_array( $a ) || '' === (string) ( $a['id'] ?? '' ) ) {
			continue;
		}
		$out[] = array(
			'id'   => (string) $a['id'],
			'name' => (string) ( $a['name'] ?? $a['id'] ),
		);
	}
	return $out;
}

/** Whether a host is facebook.com or one of its subdomains (graph, business, …). Pure. */
function insightweb_meta_is_facebook( string $host ): bool {
	return (bool) preg_match( '/(^|\.)facebook\.com$/', strtolower( trim( $host, ". \t" ) ) );
}

/**
 * The row's status for a Meta integration: its key check, then its last read. Pure.
 *
 * @param array       $st         Stored state (passed, last).
 * @param array|null  $check      The last Check (ok, message), or null.
 * @param string      $check_when Formatted time of that Check.
 * @return array{label: string, tone: string, note: string}
 */
function insightweb_meta_row_status( array $st, ?array $check, string $check_when ): array {
	if ( is_array( $check ) && empty( $check['ok'] ) ) {
		/* translators: 1: date and time of the check, 2: the reason. */
		return array( 'label' => __( 'Check failed', 'insightweb' ), 'tone' => 'error', 'note' => sprintf( __( 'Key check %1$s failed: %2$s', 'insightweb' ), $check_when, (string) ( $check['message'] ?? '' ) ) );
	}
	if ( empty( $st['passed'] ) ) {
		return array( 'label' => __( 'Key saved', 'insightweb' ), 'tone' => 'warn', 'note' => __( 'Press Check. Nothing is read until the key passes.', 'insightweb' ) );
	}
	$last = is_array( $st['last'] ?? null ) ? $st['last'] : null;
	if ( null === $last ) {
		return array( 'label' => __( 'Key checked', 'insightweb' ), 'tone' => 'ok', 'note' => __( 'Reads once a day, from the ad account and Page chosen below. No read yet.', 'insightweb' ) );
	}
	if ( empty( $last['ok'] ) ) {
		return array( 'label' => __( 'Read failed', 'insightweb' ), 'tone' => 'error', 'note' => (string) ( $last['error'] ?? '' ) );
	}
	return array( 'label' => __( 'Reading', 'insightweb' ), 'tone' => 'ok', 'note' => __( 'Reads once a day, from the ad account and Page chosen below.', 'insightweb' ) );
}

/* ---------- Kind, state and calls ---------- */

add_filter(
	'insightweb_integration_kinds',
	static function ( $list ) {
		$list['meta'] = array(
			'label'    => __( 'Meta (Facebook)', 'insightweb' ),
			'provides' => array(),
			'driver'   => null, // reads its own data (campaigns and Page clicks), never keyword rows
			'src'      => 'ext_meta',
			'note'     => __( 'Reads the ad campaigns of one ad account (last 28 days) and the clicks of one Facebook Page, once a day, within 100 calls a month. Nothing is read until the key passes Check.', 'insightweb' ),
			'test'     => static fn( string $value, string $slug = '' ) => insightweb_meta_test( $value, $slug ),
		);
		return $list;
	}
);

/**
 * The stored state of one Meta integration, with the month's call count restarted when the month changes.
 *
 * @param string $slug Integration slug.
 */
function insightweb_meta_state( string $slug ): array {
	$all = get_option( INSIGHTWEB_META_OPTION, array() );
	$st  = is_array( $all ) && is_array( $all[ $slug ] ?? null ) ? $all[ $slug ] : array();
	if ( ( $st['month'] ?? '' ) !== gmdate( 'Y-m' ) ) {
		$st['month'] = gmdate( 'Y-m' );
		$st['calls'] = 0;
	}
	return $st;
}

/** Merge values into one Meta integration's state. */
function insightweb_meta_save( string $slug, array $set ): void {
	$all          = get_option( INSIGHTWEB_META_OPTION, array() );
	$all          = is_array( $all ) ? $all : array();
	$all[ $slug ] = array_merge( insightweb_meta_state( $slug ), $set );
	update_option( INSIGHTWEB_META_OPTION, $all, false );
}

/**
 * One GET to Graph. A counted call (a read) is refused past the monthly cap. Returns the decoded body, or WP_Error with
 * the reason in plain words.
 *
 * @param string $slug    Integration slug (for the count).
 * @param string $token   Token for the Authorization header.
 * @param string $path    Graph path.
 * @param array  $query   Query values.
 * @param bool   $counted Whether this call counts toward the monthly cap.
 * @return array|WP_Error
 */
function insightweb_meta_get( string $slug, string $token, string $path, array $query = array(), bool $counted = false ) {
	if ( $counted ) {
		list( $ok, $now ) = insightweb_meta_budget( insightweb_meta_state( $slug ), gmdate( 'Y-m' ), 1, INSIGHTWEB_META_CAP );
		if ( ! $ok ) {
			return new WP_Error( 'insightweb_meta', __( 'The monthly call limit is used up. The reads start again next month.', 'insightweb' ) );
		}
		insightweb_meta_save( $slug, array( 'calls' => $now['calls'] ) );
	}
	$r = insightweb_drv_http( 'GET', insightweb_meta_endpoint( $path, $query ), array( 'Authorization' => 'Bearer ' . $token ), null, $token );
	if ( is_wp_error( $r ) ) {
		return new WP_Error( 'insightweb_meta', insightweb_meta_reason( array( 'message' => $r->get_error_message() ), $token, 0 ) );
	}
	list( $code, $data ) = $r;
	if ( 200 !== $code ) {
		return new WP_Error( 'insightweb_meta', insightweb_meta_reason( (array) ( $data['error'] ?? array() ), $token, $code ) );
	}
	return $data;
}

/**
 * Check: the token's permissions, and the ad accounts and Pages it lists (ids and names only). Not counted toward the cap.
 *
 * @param string $value Token.
 * @param string $slug  Integration slug, to save the result to.
 * @return true|WP_Error
 */
function insightweb_meta_test( string $value, string $slug = '' ) {
	if ( '' === $value ) {
		return new WP_Error( 'insightweb_key_test', __( 'Nothing is saved to test.', 'insightweb' ) );
	}
	$perms = insightweb_meta_get( $slug, $value, 'me/permissions' );
	if ( is_wp_error( $perms ) ) {
		if ( '' !== $slug ) {
			insightweb_meta_save( $slug, array( 'passed' => false, 'key_bad' => true ) );
		}
		return new WP_Error( 'insightweb_key_test', $perms->get_error_message() );
	}
	$ads = insightweb_meta_get( $slug, $value, 'me/adaccounts', array( 'fields' => 'id,name', 'limit' => 50 ) );
	$pgs = insightweb_meta_get( $slug, $value, 'me/accounts', array( 'fields' => 'id,name', 'limit' => 50 ) );
	if ( '' !== $slug ) {
		insightweb_meta_save(
			$slug,
			array(
				'passed'      => true,
				'key_bad'     => false,
				'checked'     => time(),
				'granted'     => insightweb_meta_granted( $perms ),
				'ad_accounts' => is_wp_error( $ads ) ? array() : insightweb_meta_accounts( $ads ),
				'pages'       => is_wp_error( $pgs ) ? array() : insightweb_meta_accounts( $pgs ),
				'list_error'  => is_wp_error( $ads ) ? $ads->get_error_message() : ( is_wp_error( $pgs ) ? $pgs->get_error_message() : '' ),
			)
		);
	}
	return true;
}

/**
 * One run for one integration: the chosen ad account's campaigns and the chosen Page's day clicks. Each read is one or
 * two counted calls. Keeps what was read, and the outcome.
 *
 * @param string $slug Integration slug.
 * @return array|WP_Error Outcome: at, ok, rows, error.
 */
function insightweb_meta_run( string $slug ) {
	$data  = (array) apply_filters( 'insightweb_custom_integration_data', array(), 'custom-' . $slug );
	$token = trim( (string) ( $data['value'] ?? '' ) );
	$st    = insightweb_meta_state( $slug );
	if ( '' === $token || empty( $st['passed'] ) ) {
		return new WP_Error( 'insightweb_meta', __( 'Off until the key passes its Check.', 'insightweb' ) );
	}
	$ad_id   = (string) ( $st['ad_account'] ?? '' );
	$page    = (string) ( $st['page_id'] ?? '' );
	$dataset = (string) ( $st['dataset_id'] ?? '' );
	if ( '' === $ad_id && '' === $page && '' === $dataset ) {
		return new WP_Error( 'insightweb_meta', __( 'Choose an ad account, a Page or a pixel first.', 'insightweb' ) );
	}
	$granted = (array) ( $st['granted'] ?? array() );
	$errors  = array();
	$rows    = 0;
	$save    = array();

	if ( '' !== $ad_id ) {
		$miss = insightweb_meta_missing( 'ads', $granted );
		if ( $miss ) {
			$errors[] = 'Ads: missing ' . implode( ', ', $miss ) . '.';
		} else {
			$j = insightweb_meta_get(
				$slug,
				$token,
				$ad_id . '/insights',
				array(
					'level'       => 'campaign',
					'date_preset' => 'last_28d',
					'fields'      => 'campaign_name,impressions,inline_link_clicks,spend',
					'limit'       => 100,
				),
				true
			);
			if ( is_wp_error( $j ) ) {
				$errors[] = 'Ads: ' . $j->get_error_message();
			} else {
				$camps          = insightweb_meta_ads_rows( $j );
				$rows          += count( $camps );
				$save['campaigns'] = $camps;
			}
		}
	}

	if ( '' !== $page ) {
		$miss = insightweb_meta_missing( 'page', $granted );
		if ( $miss ) {
			$errors[] = 'Page: missing ' . implode( ', ', $miss ) . '.';
		} else {
			$pages = insightweb_meta_get( $slug, $token, 'me/accounts', array( 'fields' => 'id,access_token' ), true );
			if ( is_wp_error( $pages ) ) {
				$errors[] = 'Page: ' . $pages->get_error_message();
			} else {
				$ptok = '';
				foreach ( (array) ( $pages['data'] ?? array() ) as $p ) {
					if ( is_array( $p ) && (string) ( $p['id'] ?? '' ) === $page ) {
						$ptok = (string) ( $p['access_token'] ?? '' ); // kept in memory for this run only
					}
				}
				if ( '' === $ptok ) {
					$errors[] = 'Page: the chosen Page is not on this token. Choose it again after a Check.';
				} else {
					$now = time();
					$j   = insightweb_meta_get(
						$slug,
						$ptok,
						$page . '/insights',
						array(
							'metric' => 'page_total_actions',
							'period' => 'day',
							'since'  => $now - 28 * 86400,
							'until'  => $now,
						),
						true
					);
					if ( is_wp_error( $j ) ) {
						$errors[] = 'Page: ' . $j->get_error_message();
					} else {
						$days          = insightweb_meta_page_rows( $j );
						$rows         += count( $days );
						$save['days']  = array_slice( $days, -INSIGHTWEB_META_DAYS );
					}
				}
			}
		}
	}

	if ( '' !== $dataset ) {
		$miss = insightweb_meta_missing( 'dataset', $granted );
		if ( $miss ) {
			$errors[] = 'Dataset: missing ' . implode( ', ', $miss ) . '.';
		} else {
			$j = insightweb_meta_get( $slug, $token, 'dataset_quality', array( 'dataset_id' => $dataset, 'fields' => 'web{event_match_quality,event_name}' ), true );
			if ( is_wp_error( $j ) ) {
				$errors[] = 'Dataset: ' . $j->get_error_message();
			} else {
				$events         = insightweb_meta_dataset_rows( $j );
				$rows          += count( $events );
				$save['events'] = $events;
			}
		}
	}

	$report = array(
		'at'    => time(),
		'ok'    => ! $errors,
		'rows'  => $rows,
		'error' => implode( ' ', $errors ),
	);
	$save['last'] = $report;
	insightweb_meta_save( $slug, $save );
	return $report;
}

/** The daily job: every Meta integration whose key has passed, each under the run log. */
function insightweb_meta_run_all(): void {
	if ( get_option( 'insightweb_off' ) || ! function_exists( 'insightweb_custom_all' ) ) {
		return;
	}
	foreach ( insightweb_custom_all() as $slug => $d ) {
		if ( 'meta' !== (string) ( $d['kind'] ?? '' ) || ! insightweb_conn_enabled( 'custom-' . $slug ) ) {
			continue;
		}
		if ( empty( insightweb_meta_state( (string) $slug )['passed'] ) ) {
			continue; // off until the key passes its Check
		}
		insightweb_meta_run_one( 'custom-' . $slug );
	}
}

/**
 * One integration's run under the run-log guard.
 *
 * @param string $id custom-<slug>.
 */
function insightweb_meta_run_one( string $id ) {
	return insightweb_si_run_guard( $id, 'insightweb_meta_run_unguarded', $id );
}

/** The job itself, run under the guard by insightweb_meta_run_one(). */
function insightweb_meta_run_unguarded( string $id ) {
	insightweb_si_run_start( $id );
	$r = insightweb_meta_run( substr( $id, 7 ) );
	if ( is_wp_error( $r ) ) {
		insightweb_si_run_fail( $id, $r->get_error_message() );
		return $r->get_error_message();
	}
	insightweb_si_run_ok( $id, array( 'rows' => (int) $r['rows'] ) );
	return $r;
}

/**
 * Whether a Meta integration is wanted now: switched on, and its key has passed its Check. The daily job applies the same test.
 */
function insightweb_meta_wanted(): bool {
	if ( ! function_exists( 'insightweb_custom_all' ) ) {
		return false;
	}
	foreach ( insightweb_custom_all() as $slug => $d ) {
		if ( 'meta' === ( $d['kind'] ?? '' ) && insightweb_conn_enabled( 'custom-' . $slug ) && ! empty( insightweb_meta_state( (string) $slug )['passed'] ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Keep the daily job booked while a Meta integration is wanted, and take it off once none is (its key stopped passing,
 * or it was switched off). With the plugin off nothing changes.
 */
function insightweb_meta_schedule(): void {
	if ( get_option( 'insightweb_off' ) ) {
		return;
	}
	$next = wp_next_scheduled( INSIGHTWEB_META_EVENT );
	if ( insightweb_meta_wanted() ) {
		if ( ! $next ) {
			wp_schedule_event( time() + 1800, 'daily', INSIGHTWEB_META_EVENT );
		}
	} elseif ( $next ) {
		wp_clear_scheduled_hook( INSIGHTWEB_META_EVENT );
	}
}

add_action( INSIGHTWEB_META_EVENT, 'insightweb_meta_run_all' );
add_action( 'init', 'insightweb_meta_schedule' );
add_filter( 'insightweb_si_cron_hooks', fn( $h ) => array_merge( (array) $h, array( INSIGHTWEB_META_EVENT ) ) );

/* ---------- The card ---------- */

/**
 * The card's extra HTML for a connection row: Meta's own pills, what was chosen, and the choice form for a Meta
 * integration; the Facebook note for a generic one. '' for anything else.
 *
 * @param string $conn_id custom-<slug>.
 */
function insightweb_meta_card_html( string $conn_id ): string {
	if ( 0 !== strpos( $conn_id, 'custom-' ) || ! function_exists( 'insightweb_custom_all' ) ) {
		return '';
	}
	$slug = substr( $conn_id, 7 );
	$d    = insightweb_custom_all()[ $slug ] ?? null;
	if ( ! $d ) {
		return '';
	}
	if ( 'meta' === (string) $d['kind'] ) {
		return '<details class="insightweb-row__keys"><summary class="insightweb-row__keys-summary">' . esc_html__( 'Meta settings', 'insightweb' ) . '</summary>' . insightweb_meta_labels_html( $slug ) . insightweb_meta_form_html( $slug ) . '</details>';
	}
	return insightweb_meta_offer_html( $d );
}

/** The name of the chosen account or Page, or None. Pure. */
function insightweb_meta_name( array $list, string $id ): string {
	$hit = insightweb_meta_pick( $list, $id );
	return null === $hit ? __( 'None chosen', 'insightweb' ) : (string) $hit['name'];
}

/** The state pills, the last read and the calls used, for one Meta integration. */
function insightweb_meta_labels_html( string $slug ): string {
	$st      = insightweb_meta_state( $slug );
	$granted = (array) ( $st['granted'] ?? array() );
	$pill    = static function ( string $state, string $text, string $title ): string {
		return '<span class="insightweb-drv-label" title="' . esc_attr( $title ) . '">' . insightweb_pill( $state, $text, '', 'sm' ) . '<span class="screen-reader-text">' . esc_html( $title ) . '</span></span> ';
	};
	$out = '';
	if ( empty( $st['passed'] ) ) {
		$out .= $pill( 'neutral', __( 'Off until the key passes', 'insightweb' ), __( 'Press Check after saving the key. Nothing is read until it passes.', 'insightweb' ) );
	} else {
		/* translators: %s: date and time of the Check. */
		$out .= $pill( 'success', __( 'Key passes', 'insightweb' ), sprintf( __( 'Checked %s', 'insightweb' ), wp_date( 'j M Y, H:i', (int) ( $st['checked'] ?? time() ) ) ) );
	}
	if ( ! empty( $st['ad_account'] ) && insightweb_meta_missing( 'ads', $granted ) ) {
		$out .= $pill( 'warning', __( 'Ads: needs ads_read', 'insightweb' ), __( 'The token lacks ads_read, so no campaigns are read. Grant it when the token is made, then press Check again.', 'insightweb' ) );
	}
	if ( ! empty( $st['page_id'] ) && insightweb_meta_missing( 'page', $granted ) ) {
		$out .= $pill( 'warning', __( 'Page: needs permissions', 'insightweb' ), __( 'The token lacks pages_show_list or pages_read_engagement, so no Page clicks are read. Grant them when the token is made, then press Check again.', 'insightweb' ) );
	}
	if ( ! empty( $st['dataset_id'] ) && insightweb_meta_missing( 'dataset', $granted ) ) {
		$out .= $pill( 'warning', __( 'Dataset: needs read_ads_dataset_quality', 'insightweb' ), __( 'The token lacks read_ads_dataset_quality, so no event match quality is read. Grant it when the token is made, then press Check again.', 'insightweb' ) );
	}
	if ( isset( $st['last'] ) && is_array( $st['last'] ) ) {
		$last = $st['last'];
		/* translators: %s: date and time of the read. */
		$when = wp_date( 'j M Y, H:i', (int) $last['at'] );
		$out .= ! empty( $last['ok'] )
			? $pill( 'success', sprintf( /* translators: %d: rows read. */ __( 'Last read: %d rows', 'insightweb' ), (int) $last['rows'] ), sprintf( __( 'Read %s', 'insightweb' ), $when ) )
			: $pill( 'error', __( 'Last read failed', 'insightweb' ), (string) $last['error'] );
	}
	$out .= $pill(
		'neutral',
		sprintf( /* translators: 1: calls used, 2: calls allowed. */ __( '%1$d of %2$d calls used this month', 'insightweb' ), (int) ( $st['calls'] ?? 0 ), INSIGHTWEB_META_CAP ),
		__( 'The monthly limit for the reads. Check calls are not counted.', 'insightweb' )
	);
	$desc = sprintf(
		/* translators: 1: ad account name, 2: Page name. */
		__( 'Ad account: %1$s. Facebook Page: %2$s.', 'insightweb' ),
		insightweb_meta_name( (array) ( $st['ad_accounts'] ?? array() ), (string) ( $st['ad_account'] ?? '' ) ),
		insightweb_meta_name( (array) ( $st['pages'] ?? array() ), (string) ( $st['page_id'] ?? '' ) )
	);
	$desc = '<p class="description">' . esc_html( $desc ) . ( '' !== (string) ( $st['list_error'] ?? '' ) ? ' ' . esc_html( (string) $st['list_error'] ) : '' ) . '</p>';
	$allowed = '<ul class="description">';
	foreach ( insightweb_meta_read_lines( $granted ) as $l ) {
		$allowed .= '<li>' . esc_html( $l['text'] ) . '</li>';
	}
	$allowed .= '</ul>';
	return $desc . $allowed . '<span class="insightweb-drv-labels">' . $out . '</span>';
}

/** One option per listed account or Page, with None first. Escaped. */
function insightweb_meta_options( array $list, string $selected ): string {
	$out = '<option value="">' . esc_html__( 'None', 'insightweb' ) . '</option>';
	foreach ( $list as $a ) {
		$out .= '<option value="' . esc_attr( (string) $a['id'] ) . '"' . selected( $selected, (string) $a['id'], false ) . '>' . esc_html( (string) $a['name'] ) . ' (' . esc_html( (string) $a['id'] ) . ')</option>';
	}
	return $out;
}

/** The choice form: an ad account and a Page, each picked from the list the Check loaded. Never typed. */
function insightweb_meta_form_html( string $slug ): string {
	$st   = insightweb_meta_state( $slug );
	$ads  = (array) ( $st['ad_accounts'] ?? array() );
	$pgs  = (array) ( $st['pages'] ?? array() );
	$hint = '';
	if ( empty( $st['passed'] ) ) {
		$hint = __( 'Press Check to load your ad accounts and Pages.', 'insightweb' );
	} elseif ( ! $ads && ! $pgs ) {
		$hint = __( 'No ad accounts or Pages are listed for this token.', 'insightweb' );
	}
	$id   = 'iw-meta-' . $slug;
	$out  = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="insightweb-readform insightweb-meta-pick">';
	$out .= '<input type="hidden" name="action" value="insightweb_meta_pick"><input type="hidden" name="slug" value="' . esc_attr( $slug ) . '">' . wp_nonce_field( 'insightweb_meta_pick_' . $slug, '_wpnonce', true, false );
	$out .= '<div class="insightweb-field-row">';
	$out .= '<div class="insightweb-field"><label for="' . esc_attr( $id ) . '-ad">' . esc_html__( 'Ad account', 'insightweb' ) . '</label><select id="' . esc_attr( $id ) . '-ad" name="ad_account">' . insightweb_meta_options( $ads, (string) ( $st['ad_account'] ?? '' ) ) . '</select></div>';
	$out .= '<div class="insightweb-field"><label for="' . esc_attr( $id ) . '-page">' . esc_html__( 'Facebook Page', 'insightweb' ) . '</label><select id="' . esc_attr( $id ) . '-page" name="page_id">' . insightweb_meta_options( $pgs, (string) ( $st['page_id'] ?? '' ) ) . '</select></div>';
	$out .= '</div>';
	$out .= '<div class="insightweb-field-row"><div class="insightweb-field"><label for="' . esc_attr( $id ) . '-ds">' . esc_html__( 'Pixel (dataset) id', 'insightweb' ) . '</label><input type="text" inputmode="numeric" id="' . esc_attr( $id ) . '-ds" name="dataset_id" value="' . esc_attr( (string) ( $st['dataset_id'] ?? '' ) ) . '"></div></div>';
	$out .= '<p class="description">' . esc_html__( 'This token cannot list pixels: copy the pixel id from Events Manager.', 'insightweb' ) . '</p>';
	$out .= '<p><button type="submit" class="button">' . esc_html__( 'Save choice', 'insightweb' ) . '</button></p>';
	if ( '' !== $hint ) {
		$out .= '<p class="description">' . esc_html( $hint ) . '</p>';
	}
	return $out . '</form>';
}

/** Saves the choice, only if the id is one the Check listed. */
function insightweb_meta_pick_save(): void {
	$slug  = isset( $_POST['slug'] ) ? sanitize_key( wp_unslash( $_POST['slug'] ) ) : '';
	$nonce = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
	if ( ! current_user_can( 'manage_options' ) || '' === $slug || ! wp_verify_nonce( $nonce, 'insightweb_meta_pick_' . $slug ) ) {
		wp_die( esc_html__( 'The choice could not be saved. Please try again from Settings.', 'insightweb' ) );
	}
	$st   = insightweb_meta_state( $slug );
	$ad   = isset( $_POST['ad_account'] ) ? sanitize_text_field( wp_unslash( $_POST['ad_account'] ) ) : '';
	$page = isset( $_POST['page_id'] ) ? sanitize_text_field( wp_unslash( $_POST['page_id'] ) ) : '';
	$ds   = isset( $_POST['dataset_id'] ) ? insightweb_meta_dataset_id( sanitize_text_field( wp_unslash( $_POST['dataset_id'] ) ) ) : '';
	// Only an id from the listed accounts or Pages is kept; a stale or typed one is dropped.
	insightweb_meta_save(
		$slug,
		array(
			'ad_account' => ( '' === $ad || insightweb_meta_pick( (array) ( $st['ad_accounts'] ?? array() ), $ad ) ) ? $ad : '',
			'page_id'    => ( '' === $page || insightweb_meta_pick( (array) ( $st['pages'] ?? array() ), $page ) ) ? $page : '',
			'dataset_id' => $ds,
		)
	);
	wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
	exit;
}
add_action( 'admin_post_insightweb_meta_pick', 'insightweb_meta_pick_save' );

/** A generic integration on a Facebook address: a note that it can be set to Meta. Nothing changes by itself. */
function insightweb_meta_offer_html( array $d ): string {
	if ( 'generic' !== (string) ( $d['kind'] ?? 'generic' ) ) {
		return '';
	}
	foreach ( array( (string) ( $d['site'] ?? '' ), (string) ( $d['test_url'] ?? '' ) ) as $v ) {
		if ( '' === $v ) {
			continue;
		}
		$host = (string) wp_parse_url( false === strpos( $v, '://' ) ? 'https://' . $v : $v, PHP_URL_HOST );
		if ( insightweb_meta_is_facebook( $host ) ) {
			return '<p class="description insightweb-meta-offer">' . esc_html__( 'This looks like Meta. Set its kind to Meta on its edit screen to read it. Nothing changes until you do.', 'insightweb' ) . '</p>';
		}
	}
	return '';
}
