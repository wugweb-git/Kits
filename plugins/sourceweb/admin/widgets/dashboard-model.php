<?php
/**
 * The WordPress Dashboard widget "SourceWeb", the pure part: what each line says, worked out from numbers that are
 * already stored. No WordPress function is called here, so tests/dashboard-widget-test.php runs it alone.
 *
 * Definitions (the widget prints the short form of each next to its figure):
 *
 * - Status. Running: workers are reporting and at least one is not late or stuck. Paused: a worker is waiting to retry
 *   after an error (the retry back-off the plugin already stores) and none is running now. Stopped: no worker has
 *   reported yet, or every worker that reports is late or stuck.
 * - Workers: AI means the worker's definition names an AI job (worker-union-model.php, field "ai"); every other worker
 *   is counted as not AI. Workers that only plan a place in the list (Planned) are not counted.
 * - Efficacy: runs completed against runs scheduled, last 7 days. Capacity is how many scheduled runs the workers'
 *   cron schedules called for since the worker's first stored report (at most 7 days back); output is how many of those
 *   scheduled runs ended in success. Runs started by hand do not count as output. The figure is a share of runs, not of
 *   items: the plugin stores no per-run item limit, so "items the workers could take" does not exist as a number.
 * - Failed jobs: runs that ended failed or cancelled in the last 7 days, and when the latest one ended.
 * - Work per day: items fetched per day (the "new" count of the Dashboard's daily log), last 7 days; a day with no log
 *   row is a gap (null), not a zero.
 *
 * @package sourceweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Status of the sourcing, from counts the workers screen already uses.
 *
 * @param array $in { reporting: workers that reported at least once, stalled: of those, late or stuck, running: runs
 *                  in progress now, backoff: workers waiting to retry }.
 * @return array { state: running|paused|stopped, note: one plain sentence }.
 */
function sourceweb_dash_status( array $in ): array {
	$reporting = max( 0, (int) ( $in['reporting'] ?? 0 ) );
	$stalled   = max( 0, (int) ( $in['stalled'] ?? 0 ) );
	$running   = max( 0, (int) ( $in['running'] ?? 0 ) );
	$backoff   = max( 0, (int) ( $in['backoff'] ?? 0 ) );
	if ( 0 === $reporting ) {
		return array(
			'state' => 'stopped',
			'note'  => 'No worker has reported yet.',
		);
	}
	if ( $stalled >= $reporting ) {
		return array(
			'state' => 'stopped',
			'note'  => 'Every worker that reports is late or stuck.',
		);
	}
	if ( $backoff > 0 && 0 === $running ) {
		return array(
			'state' => 'paused',
			'note'  => 1 === $backoff ? 'One worker is waiting to retry after an error.' : $backoff . ' workers are waiting to retry after an error.',
		);
	}
	return array(
		'state' => 'running',
		'note'  => 1 === $reporting ? 'One worker is reporting on time.' : $reporting - $stalled . ' of ' . $reporting . ' reporting workers are on time.',
	);
}

/**
 * Workers split into those that use AI and those that do not.
 *
 * @param array[] $workers Each with "ai" (the AI job it uses, '' for none) and optionally "planned" (true: not counted).
 * @return array { total, ai, other }.
 */
function sourceweb_dash_ai_split( array $workers ): array {
	$ai    = 0;
	$other = 0;
	foreach ( $workers as $w ) {
		if ( ! is_array( $w ) || ! empty( $w['planned'] ) ) {
			continue;
		}
		if ( '' !== trim( (string) ( $w['ai'] ?? '' ) ) ) {
			++$ai;
		} else {
			++$other;
		}
	}
	return array(
		'total' => $ai + $other,
		'ai'    => $ai,
		'other' => $other,
	);
}

/**
 * How many times a cron schedule fires in a window (UTC, as the workflows' schedules are). Same grammar as
 * sourceweb_workers_cron_field(): *, n, a-b, a-b/n, * /n and lists. Day-of-month and weekday follow cron's own rule.
 *
 * @param string[] $crons Five-field cron lines.
 * @param int      $from  Window start (exclusive), Unix.
 * @param int      $to    Window end (inclusive), Unix.
 * @return int Distinct firing minutes across the lines.
 */
function sourceweb_dash_cron_slots( array $crons, int $from, int $to ): int {
	if ( $to <= $from ) {
		return 0;
	}
	$field = static function ( string $spec, int $lo, int $hi ): array {
		$out = array();
		foreach ( explode( ',', $spec ) as $part ) {
			$bits = explode( '/', $part );
			$step = max( 1, (int) ( $bits[1] ?? 1 ) );
			if ( '*' === $bits[0] ) {
				$a = $lo;
				$b = $hi;
			} elseif ( false !== strpos( $bits[0], '-' ) ) {
				list( $a, $b ) = array_map( 'intval', explode( '-', $bits[0] ) );
			} else {
				$a = (int) $bits[0];
				$b = isset( $bits[1] ) ? $hi : $a;
			}
			for ( $i = $a; $i <= $b; $i += $step ) {
				$out[ $i ] = $i;
			}
		}
		return array_values( $out );
	};
	$seen = array();
	foreach ( $crons as $cron ) {
		$parts = preg_split( '/\s+/', trim( (string) $cron ) );
		if ( ! is_array( $parts ) || 5 !== count( $parts ) ) {
			continue;
		}
		list( $m, $h, $dom, $mon, $dow ) = $parts;
		$mins = $field( $m, 0, 59 );
		$hrs  = $field( $h, 0, 23 );
		$doms = $field( $dom, 1, 31 );
		$mons = $field( $mon, 1, 12 );
		$dows = array_map( static fn( $d ) => $d % 7, $field( $dow, 0, 7 ) );
		for ( $day = (int) ( floor( $from / 86400 ) * 86400 ); $day <= $to; $day += 86400 ) {
			$dok = in_array( (int) gmdate( 'j', $day ), $doms, true );
			$wok = in_array( (int) gmdate( 'w', $day ), $dows, true );
			$ok  = ( '*' !== $dom && '*' !== $dow ) ? ( $dok || $wok ) : ( $dok && $wok );
			if ( ! $ok || ! in_array( (int) gmdate( 'n', $day ), $mons, true ) ) {
				continue;
			}
			foreach ( $hrs as $hh ) {
				foreach ( $mins as $mm ) {
					$t = $day + $hh * 3600 + $mm * 60;
					if ( $t > $from && $t <= $to ) {
						$seen[ $t ] = true;
					}
				}
			}
		}
	}
	return count( $seen );
}

/**
 * One worker's runs completed against runs scheduled (see the definition in the file header).
 *
 * @param string[] $crons Its cron lines (none: nothing is scheduled, so nothing to measure).
 * @param array[]  $runs  Its stored runs: started, result, event.
 * @param int      $now   Unix time.
 * @param int      $days  Window length, at most.
 * @return array { output, capacity }.
 */
function sourceweb_dash_worker_efficacy( array $crons, array $runs, int $now, int $days = 7 ): array {
	$starts = array();
	foreach ( $runs as $r ) {
		if ( is_array( $r ) && ! empty( $r['started'] ) ) {
			$starts[] = (int) $r['started'];
		}
	}
	if ( ! $crons || ! $starts ) {
		return array(
			'output'   => 0,
			'capacity' => 0,
		);
	}
	// The window opens at the first stored report (minus a ten-minute grace, since a run starts after its slot), never
	// earlier than $days back: the plugin keeps only the newest runs, and a worker not set up yet is not a miss.
	$from     = max( $now - $days * 86400, min( $starts ) - 600 );
	$capacity = sourceweb_dash_cron_slots( $crons, $from, $now );
	$output   = 0;
	foreach ( $runs as $r ) {
		if ( is_array( $r ) && 'success' === ( $r['result'] ?? '' ) && 'schedule' === ( $r['event'] ?? '' ) && (int) ( $r['started'] ?? 0 ) >= $from ) {
			++$output;
		}
	}
	return array(
		'output'   => min( $output, $capacity ),
		'capacity' => $capacity,
	);
}

/**
 * The efficacy figure from the totals of every scheduled worker.
 *
 * @param int $output   Scheduled runs that ended in success.
 * @param int $capacity Scheduled runs the schedules called for.
 * @return array { output, capacity, pct: whole percent, or null when capacity is 0 (nothing to measure) }.
 */
function sourceweb_dash_efficacy( int $output, int $capacity ): array {
	$capacity = max( 0, $capacity );
	$output   = max( 0, min( $output, $capacity ) );
	return array(
		'output'   => $output,
		'capacity' => $capacity,
		'pct'      => $capacity > 0 ? (int) round( 100 * $output / $capacity ) : null,
	);
}

/**
 * Jobs that failed recently.
 *
 * @param array[] $runs_by_worker Worker name => its stored runs (started, ended, result).
 * @param int     $now            Unix time.
 * @param int     $days           How far back.
 * @return array { count, latest: Unix time of the newest failure (0 for none), worker: its name }.
 */
function sourceweb_dash_failures( array $runs_by_worker, int $now, int $days = 7 ): array {
	$since  = $now - $days * 86400;
	$count  = 0;
	$latest = 0;
	$who    = '';
	foreach ( $runs_by_worker as $name => $runs ) {
		foreach ( (array) $runs as $r ) {
			if ( ! is_array( $r ) || ! in_array( $r['result'] ?? '', array( 'failed', 'cancelled' ), true ) ) {
				continue;
			}
			$t = max( (int) ( $r['ended'] ?? 0 ), (int) ( $r['started'] ?? 0 ) );
			if ( $t < $since || $t > $now + 3600 ) {
				continue;
			}
			++$count;
			if ( $t > $latest ) {
				$latest = $t;
				$who    = (string) $name;
			}
		}
	}
	return array(
		'count'  => $count,
		'latest' => $latest,
		'worker' => $who,
	);
}

/**
 * Items fetched per day for the last $days days, oldest first. A day with no row in the log is null (a gap).
 *
 * @param array  $log   Date (Y-m-d) => numbers (the Dashboard's daily log).
 * @param string $today Today (Y-m-d).
 * @param int    $days  How many days.
 * @return array<string, int|null> Label ("28 Nov") => items, or null.
 */
function sourceweb_dash_week( array $log, string $today, int $days = 7 ): array {
	$out = array();
	$end = date_create_immutable( $today ) ?: date_create_immutable();
	for ( $i = max( 1, $days ) - 1; $i >= 0; $i-- ) {
		$d     = $end->modify( "-$i day" );
		$row   = $log[ $d->format( 'Y-m-d' ) ] ?? null;
		$value = is_array( $row ) && isset( $row['new'] ) && is_numeric( $row['new'] ) ? max( 0, (int) $row['new'] ) : null;
		$out[ $d->format( 'j M' ) ] = $value;
	}
	return $out;
}

/**
 * The whole widget as data, ready to draw.
 *
 * @param array $in { status: input of sourceweb_dash_status(), workers: input of sourceweb_dash_ai_split(),
 *                  output, capacity: efficacy totals, runs_by_worker: for failures, log, today, now, reported: bool }.
 * @return array { status, workers, efficacy, failures, week }.
 */
function sourceweb_dash_widget_build( array $in ): array {
	$now = (int) ( $in['now'] ?? 0 );
	return array(
		'status'   => sourceweb_dash_status( (array) ( $in['status'] ?? array() ) ),
		'workers'  => sourceweb_dash_ai_split( (array) ( $in['workers'] ?? array() ) ),
		'efficacy' => sourceweb_dash_efficacy( (int) ( $in['output'] ?? 0 ), (int) ( $in['capacity'] ?? 0 ) ),
		'failures' => sourceweb_dash_failures( (array) ( $in['runs_by_worker'] ?? array() ), $now ),
		'week'     => sourceweb_dash_week( (array) ( $in['log'] ?? array() ), (string) ( $in['today'] ?? gmdate( 'Y-m-d', $now ) ) ),
		'reported' => ! empty( $in['reported'] ),
	);
}
