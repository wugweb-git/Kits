<?php
/**
 * Microsoft Clarity Data Export API (plan §5.2), daily at 00:10 site time, only when the owner has put a project API token in
 * InsightWeb → Settings → Connections or wp-config.php as INSIGHTWEB_CLARITY_TOKEN (never in the repo). Two calls a day for the last 24 hours:
 * by URL and device, then by device. The API allows 10 a day per project, so the job stops itself at 8. Only totals
 * per page and per device are stored: never recordings, session IDs or anything per session.
 *
 * Rows in obs, period day, d = the day before the run, kw_id 0:
 * - src clarity, per page: page = path (query strings and fragments dropped; URLs of one path combined), page_key =
 *   md5 of the path. Metrics sessions, users, bots, pps (pages per session), active and total (engagement seconds),
 *   scroll (average depth %), and the share of sessions (%) with dead clicks (dead), rage clicks (rage), quick-backs
 *   (quickback), excessive scrolling (xscroll), script errors (jserror) and error clicks (errclick); flag = 1 for a
 *   page over the thresholds below.
 * - src clarity-dev, per page and device: page = path, txt = device, page_key = md5 of "path|device". Metrics
 *   sessions, dead, rage, quickback, scroll.
 * - src clarity, per device for the whole site: page '', txt = device, page_key = md5 of "device:" and the device.
 *   The same metrics as a page, without flag.
 * Shares and averages are weighted by sessions wherever rows are combined. Clarity notes (the owner's dated
 * summaries): src clarity-note, metric note, txt = the note.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const INSIGHTWEB_SI_CLARITY_CRON  = 'insightweb_clarity';
const INSIGHTWEB_SI_CLARITY_API   = 'https://www.clarity.ms/export-data/api/v1/project-live-insights';
const INSIGHTWEB_SI_CLARITY_MAX   = 8; // Calls a day this job allows itself (Clarity's limit is 10).
const INSIGHTWEB_SI_CLARITY_RETRY = 'insightweb_clarity_retry'; // One later try on a day whose run failed (owner, 31 Oct 2026).
const INSIGHTWEB_SI_CLARITY_KEEP  = 35; // Daily clarity and clarity-dev rows are kept at least this many days (retention.php).

/** Whether the Clarity token is set in wp-config.php. */
function insightweb_si_clarity_on(): bool {
	return '' !== insightweb_si_key( 'INSIGHTWEB_CLARITY_TOKEN' ) && ! ( function_exists( 'insightweb_conn_blocked' ) && insightweb_conn_blocked( 'clarity' ) ); // a key that is set, and not disconnected on Settings → Connections
}

/**
 * Page-quality thresholds (provisional until a month of data; plan §5.2). A page is flagged when it had at least
 * `sessions` sessions and any share is at or over its limit. Filter insightweb_si_clarity_thresholds changes them.
 */
function insightweb_si_clarity_thresholds(): array {
	return (array) apply_filters(
		'insightweb_si_clarity_thresholds',
		array(
			'sessions'  => 20,
			'rage'      => 5.0,
			'dead'      => 10.0,
			'quickback' => 10.0,
		)
	);
}

/**
 * Where each stored metric comes from: Clarity block => metric => field in the block's rows.
 */
function insightweb_si_clarity_fields(): array {
	$share = 'sessionsWithMetricPercentage';
	return array(
		'traffic'          => array(
			'sessions' => 'totalSessionCount', // The dashboard's session count (bots excluded).
			'bots'     => 'totalBotSessionCount',
			'users'    => 'distinctUserCount',
			'pps'      => 'pagesPerSessionPercentage',
		),
		'engagementtime'   => array(
			'total'  => 'totalTime',
			'active' => 'activeTime',
		),
		'scrolldepth'      => array( 'scroll' => 'averageScrollDepth' ),
		'deadclickcount'   => array( 'dead' => $share ),
		'rageclickcount'   => array( 'rage' => $share ),
		'quickbackclick'   => array( 'quickback' => $share ),
		'excessivescroll'  => array( 'xscroll' => $share ),
		'scripterrorcount' => array( 'jserror' => $share ),
		'errorclickcount'  => array( 'errclick' => $share ),
	);
}

/** Metrics that are added up when rows are combined; all others are averages weighted by sessions. */
const INSIGHTWEB_SI_CLARITY_COUNTS = array( 'sessions', 'users', 'bots' );

/**
 * A dimension's value in one response row, whatever its case (the API sends "Url" for dimension URL).
 *
 * @param array  $info One row of a block's information list.
 * @param string $name Dimension name: URL or Device.
 */
function insightweb_si_clarity_dim( array $info, string $name ): string {
	foreach ( $info as $k => $v ) {
		if ( 0 === strcasecmp( (string) $k, $name ) ) {
			return trim( (string) $v );
		}
	}
	return '';
}

/**
 * What Clarity's 401, 403 and 429 answers mean, in words for the admin. Used by the run and by the Check button.
 * 403 is Clarity refusing a token it knows nothing of (deleted, regenerated, or another project's), as a made-up token gets the same answer.
 *
 * @return array<int, string>
 */
function insightweb_si_clarity_reasons(): array {
	return array(
		401 => __( 'Clarity rejected the token: it is missing, wrong or has expired. Tokens also stop working when they are deleted or regenerated in Clarity under Settings → Data Export. Make a new one there and paste it under InsightWeb → Settings → Connections', 'insightweb' ),
		403 => __( 'Clarity rejected the token. Tokens stop working when they are deleted or regenerated in Clarity under Settings → Data Export, or when they belong to another project. Make a new one there and paste it under InsightWeb → Settings → Connections. Also check that it is the Data Export token, not a project ID', 'insightweb' ),
		429 => __( 'the daily limit of 10 calls is used up', 'insightweb' ),
	);
}

/**
 * One API call.
 *
 * @param string[] $dimensions Up to three of URL, Device, …, in order.
 * @return array|WP_Error The decoded response: a list of {metricName, information[]}.
 */
function insightweb_si_clarity_call( array $dimensions, int $days = 3 ) {
	$day   = gmdate( 'Y-m-d' );
	$calls = get_option( 'insightweb_clarity_calls', array() );
	$same  = is_array( $calls ) && ( $calls['d'] ?? '' ) === $day;
	$used  = (int) ( $same ? ( $calls['n'] ?? 0 ) : 0 );
	if ( $same && ! empty( $calls['hit_429'] ) ) {
		return new WP_Error( 'insightweb_clarity', __( 'Clarity answered 429: the daily limit of 10 calls is used up. It resets at 00:00 UTC.', 'insightweb' ) );
	}
	if ( $used >= INSIGHTWEB_SI_CLARITY_MAX ) {
		return new WP_Error( 'insightweb_clarity', __( 'Clarity: the calls allowed today are used up; the next run tries again.', 'insightweb' ) );
	}
	update_option(
		'insightweb_clarity_calls',
		array(
			'd' => $day,
			'n' => $used + 1,
		),
		false
	);
	$query = array( 'numOfDays' => max( 1, min( 3, $days ) ) );
	foreach ( array_values( array_slice( $dimensions, 0, 3 ) ) as $i => $dim ) {
		$query[ 'dimension' . ( $i + 1 ) ] = $dim;
	}
	$http = wp_remote_get(
		add_query_arg( $query, INSIGHTWEB_SI_CLARITY_API ),
		array(
			'timeout' => 60, // Clarity's export can take over 30 s; the 30 s limit failed every run 27–31 Oct 2026.
			'headers' => array(
				'Authorization' => 'Bearer ' . insightweb_si_key( 'INSIGHTWEB_CLARITY_TOKEN' ),
				'Accept'        => 'application/json',
			),
		)
	);
	if ( is_wp_error( $http ) ) {
		return $http;
	}
	$code = (int) wp_remote_retrieve_response_code( $http );
	if ( 429 === $code ) {
		update_option(
			'insightweb_clarity_calls',
			array(
				'd'       => $day,
				'n'       => $used + 1,
				'hit_429' => true,
			),
			false
		);
	}
	if ( 200 !== $code ) {
		$why = insightweb_si_clarity_reasons();
		/* translators: 1: HTTP status, 2: reason. */
		return new WP_Error( 'insightweb_clarity', sprintf( __( 'Clarity answered %1$d: %2$s.', 'insightweb' ), $code, $why[ $code ] ?? __( 'unexpected answer', 'insightweb' ) ) );
	}
	$data = json_decode( (string) wp_remote_retrieve_body( $http ), true );
	return is_array( $data ) ? $data : new WP_Error( 'insightweb_clarity', __( 'Clarity returned no data.', 'insightweb' ) );
}

/** Extra Clarity dimensions available within the 10-call/day API cap. */
function insightweb_si_clarity_extra_dims(): array {
	return array( 'OS', 'Browser', 'Country', 'Source' );
}

/**
 * Totals per group from one response. Each response row is one combination of the call's dimensions; $keyof names
 * the group it adds to ('' skips it). Counts are added up; averages and shares are weighted by the row's sessions.
 *
 * @param array    $resp   Decoded response.
 * @param string[] $dims   The call's dimensions, in order (they identify a row across blocks).
 * @param callable $keyof  Row => group key.
 * @return array<string, array<string, float>> group => metric => value (every group has sessions).
 */
function insightweb_si_clarity_totals( array $resp, array $dims, callable $keyof ): array {
	$fields = insightweb_si_clarity_fields();
	$rowid  = function ( array $info ) use ( $dims ): string {
		return implode( "\n", array_map( fn( $d ) => insightweb_si_clarity_dim( $info, $d ), $dims ) );
	};
	// Sessions of each response row, the weight of its other figures.
	$weight = array();
	foreach ( $resp as $block ) {
		if ( 'traffic' !== strtolower( (string) ( $block['metricName'] ?? '' ) ) ) {
			continue;
		}
		foreach ( (array) ( $block['information'] ?? array() ) as $info ) {
			$id            = $rowid( (array) $info );
			$weight[ $id ] = ( $weight[ $id ] ?? 0 ) + (float) ( $info['totalSessionCount'] ?? 0 );
		}
	}
	$sum = array(); // group => metric => [weighted sum, weight, plain sum, rows].
	foreach ( $resp as $block ) {
		$map = $fields[ strtolower( (string) ( $block['metricName'] ?? '' ) ) ] ?? null;
		if ( ! $map ) {
			continue;
		}
		foreach ( (array) ( $block['information'] ?? array() ) as $info ) {
			$info = (array) $info;
			$k    = (string) $keyof( $info );
			if ( '' === $k ) {
				continue;
			}
			$w = (float) ( $weight[ $rowid( $info ) ] ?? ( $info['sessionsCount'] ?? 0 ) );
			foreach ( $map as $m => $field ) {
				if ( ! isset( $info[ $field ] ) || ! is_numeric( $info[ $field ] ) ) {
					continue;
				}
				$v               = (float) $info[ $field ];
				$s               = $sum[ $k ][ $m ] ?? array( 0.0, 0.0, 0.0, 0 );
				$sum[ $k ][ $m ] = array( $s[0] + $v * $w, $s[1] + $w, $s[2] + $v, $s[3] + 1 );
			}
		}
	}
	$out = array();
	foreach ( $sum as $k => $metrics ) {
		$out[ $k ]['sessions'] = 0.0;
		foreach ( $metrics as $m => $s ) {
			if ( in_array( $m, INSIGHTWEB_SI_CLARITY_COUNTS, true ) ) {
				$out[ $k ][ $m ] = $s[2];
			} else {
				// Rows without sessions (bots only) get a plain mean.
				$out[ $k ][ $m ] = round( $s[1] > 0 ? $s[0] / $s[1] : $s[2] / max( 1, $s[3] ), 2 );
			}
		}
	}
	return $out;
}

/**
 * Whether a page's figures cross the page-quality thresholds.
 *
 * @param array $m Metric => value for one page.
 */
function insightweb_si_clarity_flagged( array $m ): bool {
	$t = insightweb_si_clarity_thresholds();
	if ( (float) ( $m['sessions'] ?? 0 ) < (float) $t['sessions'] ) {
		return false;
	}
	foreach ( array( 'rage', 'dead', 'quickback' ) as $k ) {
		if ( isset( $m[ $k ] ) && (float) $m[ $k ] >= (float) $t[ $k ] ) {
			return true;
		}
	}
	return false;
}

/**
 * The next 00:10 on the site's clock after $now: when the daily Clarity run is first due. Pure.
 *
 * @param DateTimeImmutable $now The current time, on the site's clock.
 * @return int Unix time.
 */
function insightweb_si_clarity_next_slot( DateTimeImmutable $now ): int {
	$slot = $now->setTime( 0, 10 );
	return ( $slot > $now ? $slot : $slot->modify( '+1 day' ) )->getTimestamp();
}

/**
 * Whether a Clarity run's figures are stored, and when its window ended. Clarity counts the 24 hours up to the call, so
 * the figures are labelled with the day before. An on-time run starts within an hour after 00:10. A later run (a retry,
 * or WP-Cron running late) is late: it says when its window ended, and it never replaces a day that an on-time run has
 * stored. Pure.
 *
 * @param string            $day    The day the figures are labelled with (Y-m-d).
 * @param DateTimeImmutable $now    When the run calls Clarity: the window ends then.
 * @param array             $stored The day stored last (d, late, end); empty when none.
 * @return array{write: bool, late: bool, end: string}
 */
function insightweb_si_clarity_window( string $day, DateTimeImmutable $now, array $stored ): array {
	$minutes = (int) $now->format( 'G' ) * 60 + (int) $now->format( 'i' );
	$kept    = ( $stored['d'] ?? '' ) === $day && empty( $stored['late'] ); // an on-time day is already stored
	return array(
		'write' => ! $kept,
		'late'  => $minutes > 70, // 00:10 and an hour of slack
		'end'   => $now->format( 'H:i' ),
	);
}

/**
 * The daily Clarity run.
 *
 * @param array $args dry (fetch only).
 * @return array Report: pages, devices, flagged, rows, error.
 */
function insightweb_si_clarity_run( array $args = array() ): array {
	return insightweb_si_run_guard( 'clarity', 'insightweb_si_clarity_run_unguarded', $args );
}

/**
 * The run itself; insightweb_si_clarity_run() calls it so a PHP error closes the run.
 *
 * @param array $args See above.
 */
function insightweb_si_clarity_run_unguarded( array $args = array() ): array {
	$dry = ! empty( $args['dry'] );
	if ( ! insightweb_si_clarity_on() ) {
		return array( 'error' => '' === insightweb_si_key( 'INSIGHTWEB_CLARITY_TOKEN' ) ? __( 'No Clarity token: add it under Settings → Connections.', 'insightweb' ) : __( 'Clarity is disconnected: connect it again under Settings → Connections.', 'insightweb' ) );
	}
	if ( ! $dry ) {
		insightweb_si_run_start( 'clarity' );
	}
	$day    = ( new DateTimeImmutable( 'today', wp_timezone() ) )->modify( '-1 day' )->format( 'Y-m-d' );
	$now    = new DateTimeImmutable( 'now', wp_timezone() );
	$stored = (array) get_option( 'insightweb_clarity_window', array() );
	$win    = insightweb_si_clarity_window( $day, $now, $stored );
	$rep    = array(
		'pages'   => 0,
		'devices' => 0,
		'flagged' => 0,
		'rows'    => 0,
		'error'   => '',
		'kept'    => false,
	);
	$rows   = array(
		'clarity'     => array(),
		'clarity-dev' => array(),
	);
	$device = fn( array $info ): string => mb_substr( insightweb_si_clarity_dim( $info, 'Device' ), 0, 60 );
	$path   = function ( array $info ): string {
		$url = insightweb_si_clarity_dim( $info, 'URL' );
		return '' === $url ? '' : insightweb_si_page_key( $url );
	};

	// Call 1: by URL and device, for the page rows and the page-and-device rows.
	$resp = insightweb_si_clarity_call( array( 'URL', 'Device' ) );
	if ( is_wp_error( $resp ) ) {
		$rep['error'] = $resp->get_error_message();
	} else {
		$dims = array( 'URL', 'Device' );
		foreach ( insightweb_si_clarity_totals( $resp, $dims, $path ) as $page => $metrics ) {
			$pk = md5( $page );
			foreach ( $metrics as $m => $v ) {
				$rows['clarity'][] = array( 0, $page, $pk, $m, $v, '' );
			}
			++$rep['pages'];
			if ( insightweb_si_clarity_flagged( $metrics ) ) {
				$rows['clarity'][] = array( 0, $page, $pk, 'flag', 1.0, '' );
				++$rep['flagged'];
			}
		}
		$pair = function ( array $info ) use ( $path, $device ): string {
			$p = $path( $info );
			$d = $device( $info );
			return '' === $p || '' === $d ? '' : $p . "\n" . $d;
		};
		$keep = array( 'sessions', 'dead', 'rage', 'quickback', 'scroll' );
		foreach ( insightweb_si_clarity_totals( $resp, $dims, $pair ) as $key => $metrics ) {
			list( $page, $dev ) = explode( "\n", $key, 2 );
			$pk                 = md5( $page . '|' . $dev );
			foreach ( array_intersect_key( $metrics, array_flip( $keep ) ) as $m => $v ) {
				$rows['clarity-dev'][] = array( 0, $page, $pk, $m, $v, $dev );
			}
		}
	}

	// Call 2: by device, for the site's totals per device.
	if ( '' === $rep['error'] ) {
		$resp = insightweb_si_clarity_call( array( 'Device' ) );
		if ( is_wp_error( $resp ) ) {
			$rep['error'] = $resp->get_error_message();
		} else {
			foreach ( insightweb_si_clarity_totals( $resp, array( 'Device' ), $device ) as $dev => $metrics ) {
				$pk = md5( 'device:' . $dev );
				foreach ( $metrics as $m => $v ) {
					$rows['clarity'][] = array( 0, '', $pk, $m, $v, $dev );
				}
				++$rep['devices'];
			}
		}
	}

	// Both calls answered: replace the day's rows of each source, unless an on-time run has stored the day already.
	if ( '' === $rep['error'] ) {
		if ( ! $win['write'] ) {
			$rep['kept'] = true;
		} else {
			foreach ( $rows as $src => $list ) {
				$n = $dry ? count( $list ) : insightweb_si_obs_replace_day( $src, $day, $list );
				if ( is_wp_error( $n ) ) {
					$rep['error'] = $n->get_error_message();
					break;
				}
				$rep['rows'] += $n;
			}
		}
	}
	if ( $dry ) {
		$rep['sample'] = array_merge( array_slice( $rows['clarity'], 0, 8 ), array_slice( $rows['clarity-dev'], 0, 5 ) );
		return $rep;
	}
	if ( '' !== $rep['error'] ) {
		insightweb_si_run_fail( 'clarity', $rep['error'] );
		$delay = 3 * HOUR_IN_SECONDS;
		if ( function_exists( 'insightweb_integration_error' ) && function_exists( 'insightweb_get_connection_status' ) && function_exists( 'insightweb_backoff_delay' ) ) {
			$prior = insightweb_get_connection_status( 'clarity' );
			$delay = max( 3 * HOUR_IN_SECONDS, insightweb_backoff_delay( is_array( $prior ) ? (int) ( $prior['failures'] ?? 0 ) : 0 ) );
			$code  = false !== strpos( $rep['error'], '429' ) ? '429' : ( false !== strpos( $rep['error'], '401' ) ? '401' : ( false !== strpos( $rep['error'], '403' ) ? '403' : 'error' ) );
			insightweb_integration_error( 'clarity', $code, $rep['error'] );
		}
		// Retry with exponential backoff (1h/3h/6h/12h/24h via errors.php), capped once a day inside Clarity's quota.
		$today = wp_date( 'Y-m-d' );
		if ( get_option( 'insightweb_clarity_retried' ) !== $today && ! wp_next_scheduled( INSIGHTWEB_SI_CLARITY_RETRY ) ) {
			update_option( 'insightweb_clarity_retried', $today, false );
			wp_schedule_single_event( time() + $delay, INSIGHTWEB_SI_CLARITY_RETRY );
		}
	} else {
		if ( function_exists( 'insightweb_reset_error_count' ) ) {
			insightweb_reset_error_count( 'clarity' );
		}
		$shown = $win['write'] ? $win : array(
			'end'  => (string) ( $stored['end'] ?? '' ),
			'late' => ! empty( $stored['late'] ),
		);
		if ( $win['write'] ) {
			update_option( 'insightweb_clarity_window', array( 'd' => $day, 'late' => $win['late'], 'end' => $win['end'] ), false );
		}
		insightweb_si_run_ok( 'clarity', $rep + array( 'up_to' => $day, 'window_end' => $shown['end'], 'late' => $shown['late'] ) );
	}
	return $rep;
}
add_action( INSIGHTWEB_SI_CLARITY_CRON, fn() => get_option( 'insightweb_off' ) || ! insightweb_si_clarity_on() ? null : insightweb_si_clarity_run() );
add_action( INSIGHTWEB_SI_CLARITY_RETRY, fn() => get_option( 'insightweb_off' ) || ! insightweb_si_clarity_on() ? null : insightweb_si_clarity_run() );

// A14: sites scheduled at 06:30 move to the 00:10 slot once, on upgrade. Off, nothing is scheduled; sources.php does it when on.
add_action(
	'init',
	function () {
		if ( get_option( 'insightweb_clarity_slot' ) || get_option( 'insightweb_off' ) || ! insightweb_si_clarity_on() ) {
			return;
		}
		wp_clear_scheduled_hook( INSIGHTWEB_SI_CLARITY_CRON );
		wp_schedule_event( insightweb_si_clarity_next_slot( new DateTimeImmutable( 'now', wp_timezone() ) ), 'daily', INSIGHTWEB_SI_CLARITY_CRON );
		update_option( 'insightweb_clarity_slot', 1, false );
	}
);

// Monthly rows keep the last value of averages and shares (a sum of them would mean nothing); counts are summed.
add_filter(
	'insightweb_si_last_value_metrics',
	function ( $last ) {
		foreach ( array( 'pps', 'active', 'total', 'xscroll', 'errclick' ) as $m ) {
			$last[] = 'clarity:' . $m;
		}
		foreach ( array( 'scroll', 'rage', 'dead', 'quickback' ) as $m ) {
			$last[] = 'clarity-dev:' . $m;
		}
		return $last;
	}
);

/** First day (Y-m-d) of a window of the last $days days, which ends yesterday. */
function insightweb_si_clarity_since( int $days ): string {
	return ( new DateTimeImmutable( 'today', wp_timezone() ) )->modify( '-' . max( 1, $days ) . ' days' )->format( 'Y-m-d' );
}

/** Days a Clarity page must be flagged on to count (filter insightweb_si_quality_min_days, as in insightweb_si_quality_pages()). */
function insightweb_si_clarity_min_days(): int {
	return max( 1, (int) apply_filters( 'insightweb_si_quality_min_days', 3 ) );
}

/**
 * Site figures from Clarity over the last $days days (the per-device rows of the whole site).
 *
 * @param int $days Window in days, ending yesterday.
 * @return array days, last, sessions, users, bots (ints), pps, active, scroll, dead, rage, quickback, xscroll,
 *               jserror, errclick (floats weighted by sessions), flagged (pages flagged on enough days), devices
 *               (device => sessions).
 */
function insightweb_si_clarity_summary( int $days = 28 ): array {
	global $wpdb;
	$o     = insightweb_si_table( 'obs' );
	$since = insightweb_si_clarity_since( $days );
	$avg   = array( 'pps', 'active', 'scroll', 'dead', 'rage', 'quickback', 'xscroll', 'jserror', 'errclick' );
	$out   = array(
		'days'     => 0,
		'last'     => '',
		'sessions' => 0,
		'users'    => 0,
		'bots'     => 0,
	);
	foreach ( $avg as $m ) {
		$out[ $m ] = 0.0;
	}
	$out['flagged'] = 0;
	$out['devices'] = array();
	// phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name only.
	$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT d, page_key, txt, metric, value FROM %i WHERE src = 'clarity' AND period = 'day' AND kw_id = 0 AND page = '' AND d >= %s", $o, $since ) );
	$out['flagged'] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM (SELECT page FROM %i WHERE src = 'clarity' AND metric = 'flag' AND period = 'day' AND value > 0 AND d >= %s AND page <> '' GROUP BY page HAVING COUNT(DISTINCT d) >= %d) f", $o, $since, insightweb_si_clarity_min_days() ) );
	// phpcs:enable
	// One device on one day => metric => value.
	$cells = array();
	foreach ( $rows as $r ) {
		$id                         = $r->d . '|' . $r->page_key;
		$cells[ $id ]['_d']         = (string) $r->d;
		$cells[ $id ]['_dev']       = (string) $r->txt;
		$cells[ $id ][ $r->metric ] = (float) $r->value;
	}
	$sum  = array(); // metric => [weighted sum, weight].
	$seen = array();
	foreach ( $cells as $c ) {
		if ( ! isset( $c['sessions'] ) ) {
			continue;
		}
		$seen[ $c['_d'] ] = true;
		$n                = $c['sessions'];
		foreach ( array( 'sessions', 'users', 'bots' ) as $m ) {
			$out[ $m ] += (int) round( $c[ $m ] ?? 0 );
		}
		$dev                    = $c['_dev'];
		$out['devices'][ $dev ] = ( $out['devices'][ $dev ] ?? 0 ) + (int) round( $n );
		foreach ( $avg as $m ) {
			if ( isset( $c[ $m ] ) ) {
				$sum[ $m ][0] = ( $sum[ $m ][0] ?? 0 ) + $c[ $m ] * $n;
				$sum[ $m ][1] = ( $sum[ $m ][1] ?? 0 ) + $n;
			}
		}
	}
	foreach ( $sum as $m => $s ) {
		$out[ $m ] = $s[1] > 0 ? round( $s[0] / $s[1], 2 ) : 0.0;
	}
	if ( $seen ) {
		$out['days'] = count( $seen );
		$out['last'] = max( array_keys( $seen ) );
	}
	arsort( $out['devices'] );
	return $out;
}

/**
 * Clarity figures per page over the last $days days.
 *
 * @param int $days Window in days, ending yesterday.
 * @return array[] Rows sorted by sessions (most first): page, sessions (int), pps, active, scroll, dead, rage,
 *                 quickback, xscroll, jserror (floats weighted by sessions), flag_days (int), flagged (bool),
 *                 devices (device => sessions).
 */
function insightweb_si_clarity_pages( int $days = 28 ): array {
	global $wpdb;
	$o     = insightweb_si_table( 'obs' );
	$since = insightweb_si_clarity_since( $days );
	$avg   = array( 'pps', 'active', 'scroll', 'dead', 'rage', 'quickback', 'xscroll', 'jserror' );
	// Each metric row is weighted by its own day's sessions (same day and page_key; the unique key finds it).
	// phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name only.
	$rows = (array) $wpdb->get_results(
		$wpdb->prepare(
			"SELECT m.page, m.metric, SUM(m.value) v, SUM(m.value * COALESCE(s.value, 0)) wv, SUM(COALESCE(s.value, 0)) w, COUNT(*) n, SUM(m.value > 0) pos
			FROM %i m LEFT JOIN %i s ON s.src = m.src AND s.metric = 'sessions' AND s.period = m.period AND s.d = m.d AND s.kw_id = m.kw_id AND s.page_key = m.page_key
			WHERE m.src = 'clarity' AND m.period = 'day' AND m.kw_id = 0 AND m.page <> '' AND m.d >= %s
			GROUP BY m.page, m.metric",
			$o,
			$o,
			$since
		)
	);
	$devs = (array) $wpdb->get_results( $wpdb->prepare( "SELECT page, txt, SUM(value) v FROM %i WHERE src = 'clarity-dev' AND metric = 'sessions' AND period = 'day' AND kw_id = 0 AND d >= %s GROUP BY page, txt", $o, $since ) );
	// phpcs:enable
	$min = insightweb_si_clarity_min_days();
	$out = array();
	foreach ( $rows as $r ) {
		$p = (string) $r->page;
		if ( ! isset( $out[ $p ] ) ) {
			$out[ $p ] = array(
				'page'     => $p,
				'sessions' => 0,
			) + array_fill_keys( $avg, 0.0 ) + array(
				'flag_days' => 0,
				'flagged'   => false,
				'devices'   => array(),
			);
		}
		if ( 'sessions' === $r->metric ) {
			$out[ $p ]['sessions'] = (int) round( (float) $r->v );
		} elseif ( 'flag' === $r->metric ) {
			$out[ $p ]['flag_days'] = (int) $r->pos; // One flag row per page a day.
			$out[ $p ]['flagged']   = $out[ $p ]['flag_days'] >= $min;
		} elseif ( in_array( $r->metric, $avg, true ) ) {
			$w                       = (float) $r->w;
			$out[ $p ][ $r->metric ] = round( $w > 0 ? (float) $r->wv / $w : (float) $r->v / max( 1, (int) $r->n ), 2 );
		}
	}
	foreach ( $devs as $r ) {
		if ( isset( $out[ (string) $r->page ] ) ) {
			$out[ (string) $r->page ]['devices'][ (string) $r->txt ] = (int) round( (float) $r->v );
		}
	}
	foreach ( $out as $p => $row ) {
		arsort( $out[ $p ]['devices'] );
	}
	$out = array_values( $out );
	usort( $out, fn( $a, $b ) => $a['sessions'] === $b['sessions'] ? strcmp( $a['page'], $b['page'] ) : $b['sessions'] <=> $a['sessions'] );
	return $out;
}

/**
 * Save a Clarity note for a page (the owner's short dated summary of the recordings; plan §5.2).
 *
 * @param string $path Site path.
 * @param string $note Note text (up to 255 characters).
 */
function insightweb_si_clarity_note_save( string $path, string $note ): bool {
	return insightweb_si_obs_put( 0, $path, 'clarity-note', 'note', 'day', wp_date( 'Y-m-d' ), array( 'txt' => $note ) );
}

add_action(
	'admin_post_insightweb_note',
	function () {
		if ( ! current_user_can( insightweb_si_cap() ) || ! check_admin_referer( 'insightweb_note' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'insightweb' ), 403 );
		}
		$path = isset( $_POST['path'] ) ? insightweb_si_page_key( home_url( sanitize_text_field( wp_unslash( $_POST['path'] ) ) ) ) : '';
		$note = isset( $_POST['note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['note'] ) ) : '';
		$ok   = '' !== $path && '' !== trim( $note ) && insightweb_si_clarity_note_save( $path, mb_substr( trim( $note ), 0, 255 ) );
		wp_safe_redirect( add_query_arg( $ok ? 'noted' : 'not_noted', 1, insightweb_si_return_url( 'pages' ) ) );
		exit;
	}
);

/**
 * Honest capability matrix for Microsoft Clarity's public Data Export API (IW-06).
 * Clarity's export API returns aggregated metrics only — it does NOT expose raw session
 * recordings, session IDs, full heatmap coordinates, or funnel definitions.
 *
 * @return array<string, array{api_supported: bool, mode: string, note: string}>
 */
function insightweb_si_clarity_capabilities(): array {
	return array(
		'aggregate_metrics'  => array(
			'api_supported' => true,
			'mode'          => 'export_api',
			'note'          => 'Sessions, users, bots, scroll depth, engagement time, dead/rage/quickback/error clicks.',
		),
		'extra_dimensions'   => array(
			'api_supported' => true,
			'mode'          => 'export_api',
			'note'          => 'Up to 3 dimensions per call (URL, Device, OS, Browser, Country, Source) within 10 calls/day.',
		),
		'custom_event_tags'  => array(
			'api_supported' => true,
			'mode'          => 'export_or_import',
			'note'          => 'Aggregated custom event counts normalized via insightweb_si_clarity_custom_events_normalize().',
		),
		'session_recordings' => array(
			'api_supported' => false,
			'mode'          => 'dashboard_deep_link',
			'note'          => 'Not exposed by Clarity Data Export API; open Recordings directly in Clarity dashboard.',
		),
		'session_ids'        => array(
			'api_supported' => false,
			'mode'          => 'not_available',
			'note'          => 'Never exported by Clarity Data Export API and intentionally never stored (privacy rule).',
		),
		'raw_heatmaps'       => array(
			'api_supported' => false,
			'mode'          => 'dashboard_deep_link',
			'note'          => 'Coordinate-level heatmaps are not exposed by the Export API; open Heatmaps in Clarity dashboard.',
		),
		'raw_funnels'        => array(
			'api_supported' => false,
			'mode'          => 'dashboard_deep_link',
			'note'          => 'Funnel definitions/step breakdowns are not exposed by the Export API; open Funnels in Clarity dashboard.',
		),
	);
}

/**
 * Normalize Clarity custom event rows from export blocks or manual imports (IW-06). Pure.
 *
 * @param array $raw Array of event rows or Clarity metric blocks.
 * @return array<int, array{event: string, count: int, url: string}>
 */
function insightweb_si_clarity_custom_events_normalize( array $raw ): array {
	$out = array();
	foreach ( $raw as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		if ( isset( $row['metricName'], $row['information'] ) && is_array( $row['information'] ) ) {
			$name = strtolower( (string) $row['metricName'] );
			if ( false === strpos( $name, 'custom' ) && false === strpos( $name, 'event' ) ) {
				continue;
			}
			foreach ( $row['information'] as $info ) {
				if ( ! is_array( $info ) ) {
					continue;
				}
				$ev = trim( (string) ( $info['customEventName'] ?? $info['eventName'] ?? $info['name'] ?? '' ) );
				if ( '' === $ev ) {
					continue;
				}
				$out[] = array(
					'event' => $ev,
					'count' => (int) ( $info['sessionsCount'] ?? $info['count'] ?? $info['totalSessionCount'] ?? 0 ),
					'url'   => trim( (string) ( $info['Url'] ?? $info['URL'] ?? $info['url'] ?? '' ) ),
				);
			}
			continue;
		}
		$ev = trim( (string) ( $row['event'] ?? $row['customEventName'] ?? $row['eventName'] ?? $row['name'] ?? '' ) );
		if ( '' === $ev ) {
			continue;
		}
		$out[] = array(
			'event' => $ev,
			'count' => (int) ( $row['count'] ?? $row['sessionsCount'] ?? 0 ),
			'url'   => trim( (string) ( $row['url'] ?? $row['Url'] ?? '' ) ),
		);
	}
	return $out;
}

/**
 * Direct Clarity dashboard deep links for views not exposed by the Export API (IW-06). Pure.
 *
 * @param string $project_id Optional Clarity project ID.
 * @return array{recordings: string, heatmaps: string, funnels: string}
 */
function insightweb_si_clarity_dashboard_links( string $project_id = '' ): array {
	$id = preg_replace( '/[^a-zA-Z0-9_-]/', '', $project_id );
	if ( '' === $id ) {
		return array(
			'recordings' => 'https://clarity.microsoft.com/projects',
			'heatmaps'   => 'https://clarity.microsoft.com/projects',
			'funnels'    => 'https://clarity.microsoft.com/projects',
		);
	}
	$base = 'https://clarity.microsoft.com/projects/view/' . $id;
	return array(
		'recordings' => $base . '/impressions',
		'heatmaps'   => $base . '/heatmaps',
		'funnels'    => $base . '/funnels',
	);
}
