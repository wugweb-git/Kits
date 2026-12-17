<?php
/**
 * Run log per source (option insightweb_si_runs): last good run, last error, rows written. Feeds the "last updated" notices on
 * every tab and the Site Health test. A failed run never clears the last good data (plan §5, failure rule).
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const INSIGHTWEB_SI_RUNS      = 'insightweb_runs';
const INSIGHTWEB_SI_RUNS_LOCK = 'insightweb_runs_lock'; // Held while the run log is read and written (A24).
const INSIGHTWEB_SI_LOCK_STALE = 15; // Seconds after which a held lock is taken over (A24: a crash leaves it at most this long).

/**
 * Sources and how often each should run. Later phases add theirs through the insightweb_si_sources filter.
 *
 * @return array<string, array{label: string, every: int}>
 */
function insightweb_si_sources(): array {
	$s = array(
		'gsc'    => array(
			'label' => __( 'Search Console (Site Kit)', 'insightweb' ),
			'every' => DAY_IN_SECONDS,
		),
		'roles'  => array(
			'label' => __( 'Keyword roles (Rank Math)', 'insightweb' ),
			'every' => DAY_IN_SECONDS,
		),
		'recs'   => array(
			'label' => __( 'Recommendations (daily attempt)', 'insightweb' ),
			'every' => DAY_IN_SECONDS,
		),
		'rollup' => array(
			/* translators: %d: days. */
			'label' => sprintf( __( 'Retention (%d-day rollup)', 'insightweb' ), insightweb_si_keep_days() ),
			'every' => DAY_IN_SECONDS,
		),
	);
	return (array) apply_filters( 'insightweb_si_sources', $s );
}

/**
 * A service key: InsightWeb's own reader (admin/sections/settings/keys.php: wp-config.php constant, then Settings → Connections,
 * then the old Kits → Keys during the move). Kept under this name for the callers.
 *
 * @param string $name Constant name, e.g. INSIGHTWEB_CLARITY_TOKEN.
 */
function insightweb_si_key( string $name ): string {
	return insightweb_key( $name );
}

/** The run log: source => ok, error, info. */
function insightweb_si_runs(): array {
	$r = get_option( INSIGHTWEB_SI_RUNS, array() );
	return is_array( $r ) ? $r : array();
}

/**
 * Take a named lock. The lock is an option whose value is "time:token", one token per holder. Taking a free lock is an
 * add, which the unique option name makes exclusive. A lock older than INSIGHTWEB_SI_LOCK_STALE seconds (a run that died
 * holding it) is taken over only by a conditional UPDATE: it changes the row when the stored value is still the stale one
 * read here, so two writers cannot both take it (A24, iw-research review).
 *
 * @param string $key Option name of the lock.
 * @param int    $now Unix time (0 = now); a parameter so the test can drive the clock.
 * @return string The holder's token when the lock is taken, or '' when it is held.
 */
function insightweb_si_lock_take( string $key, int $now = 0 ): string {
	global $wpdb;
	$now  = $now > 0 ? $now : time();
	$mine = $now . ':' . bin2hex( random_bytes( 8 ) );
	$held = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $wpdb->options, $key ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	if ( '' === $held ) {
		return add_option( $key, $mine, '', 'no' ) ? $mine : '';
	}
	if ( $now - (int) explode( ':', $held, 2 )[0] <= INSIGHTWEB_SI_LOCK_STALE ) {
		return '';
	}
	$rows = (int) $wpdb->query( $wpdb->prepare( 'UPDATE %i SET option_value = %s WHERE option_name = %s AND option_value = %s', $wpdb->options, $mine, $key, $held ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	wp_cache_delete( $key, 'options' );
	return 1 === $rows ? $mine : '';
}

/**
 * Release a named lock, only if this holder still owns it (its token is the stored value). A holder that ran past the stale
 * age may have lost the lock to another writer; then it leaves that writer's lock alone.
 *
 * @param string $key  Option name of the lock.
 * @param string $mine The token the take returned ('' = the lock was not taken; nothing to release).
 */
function insightweb_si_lock_release( string $key, string $mine ): void {
	global $wpdb;
	if ( '' === $mine ) {
		return;
	}
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE option_name = %s AND option_value = %s', $wpdb->options, $key, $mine ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	wp_cache_delete( $key, 'options' );
}

/**
 * How long a run-log write may wait for the lock, in seconds, in total: 1 in cron and WP-CLI, 0 in a web request. A web request
 * (an admin page, an AJAX call) never sleeps on the lock; it tries once and writes either way (A24).
 */
function insightweb_si_lock_wait_budget(): float {
	return ( ( defined( 'DOING_CRON' ) && DOING_CRON ) || ( defined( 'WP_CLI' ) && WP_CLI ) ) ? 1.0 : 0.0;
}

/**
 * Run $fn while holding the lock. The wait is bounded by insightweb_si_lock_wait_budget(). If the lock is still held after the
 * wait, $fn still runs (a lost run-log record is worse than two writes overlapping) and the lock is not released.
 *
 * @param string   $key    Option name of the lock.
 * @param callable $fn     The work.
 * @param ?float   $budget Seconds to wait in total (null = insightweb_si_lock_wait_budget()).
 * @return mixed What $fn returns.
 */
function insightweb_si_with_lock( string $key, callable $fn, ?float $budget = null ) {
	$budget   = null === $budget ? insightweb_si_lock_wait_budget() : $budget;
	$deadline = microtime( true ) + $budget;
	$mine     = insightweb_si_lock_take( $key );
	while ( '' === $mine && microtime( true ) < $deadline ) {
		usleep( 100000 );
		$mine = insightweb_si_lock_take( $key );
	}
	try {
		return $fn();
	} finally {
		insightweb_si_lock_release( $key, $mine );
	}
}

/**
 * The run log as the database holds it now, read from the option row (not the object cache, which another process may not
 * have refreshed). Unserialised without allowing objects.
 */
function insightweb_si_runs_fresh(): array {
	global $wpdb;
	$raw = $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $wpdb->options, INSIGHTWEB_SI_RUNS ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	if ( ! is_string( $raw ) || '' === $raw ) {
		return array();
	}
	$runs = @unserialize( $raw, array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a corrupt row reads as an empty log.
	return is_array( $runs ) ? $runs : array();
}

/**
 * Change the run log under the lock: read the log fresh from the database, change it, write it, and put the new value in the
 * object cache. $change gets the log and returns the new log, or null to leave it. A writer that lost the lock race still reads
 * the current log, so another writer's entry is kept (A24, follow-up to the lock review).
 *
 * @param callable $change fn( array $runs ): ?array
 */
function insightweb_si_runs_update( callable $change ): void {
	insightweb_si_with_lock(
		INSIGHTWEB_SI_RUNS_LOCK,
		function () use ( $change ) {
			$new = $change( insightweb_si_runs_fresh() );
			if ( null !== $new ) {
				update_option( INSIGHTWEB_SI_RUNS, $new, false );
				wp_cache_set( INSIGHTWEB_SI_RUNS, $new, 'options' );
			}
		}
	);
}

/**
 * The failed steps of a daily run in one line for the run log, or ''. Each step is named in plain words.
 *
 * @param array<string, string> $failed Step key => message.
 */
function insightweb_si_daily_failure_text( array $failed ): string {
	$names = array(
		'roles'      => __( 'Keyword roles', 'insightweb' ),
		'priorities' => __( 'Priorities', 'insightweb' ), // The calculation step of the daily run.
		'topics'     => __( 'Topics', 'insightweb' ),
	);
	$parts = array();
	foreach ( $failed as $step => $message ) {
		$parts[] = ( $names[ $step ] ?? $step ) . ': ' . $message;
	}
	return implode( '; ', $parts );
}

/**
 * Mark a run as started. A run that started over an hour ago and never logged a result was cut short (time limit).
 *
 * @param string $src Source key.
 */
function insightweb_si_run_start( string $src ): void {
	insightweb_si_runs_update(
		function ( array $r ) use ( $src ): array {
			$r[ $src ]            = $r[ $src ] ?? array( 'ok' => 0 );
			$r[ $src ]['started'] = time();
			return $r;
		}
	);
}

/**
 * Mark a run that works in steps as still going, so a queue that takes hours is not taken for a run cut short.
 *
 * @param string $src Source key.
 */
function insightweb_si_run_beat( string $src ): void {
	insightweb_si_runs_update(
		function ( array $r ) use ( $src ): ?array {
			if ( empty( $r[ $src ]['started'] ) ) {
				return null;
			}
			$r[ $src ]['beat'] = time();
			return $r;
		}
	);
}

/**
 * The problem with a source's last run in plain words, or ''.
 *
 * @param string $src Source key.
 */
function insightweb_si_run_problem( string $src ): string {
	$r   = insightweb_si_runs()[ $src ] ?? array();
	$err = $r['error'] ?? null;
	$end = max( (int) ( $r['ok'] ?? 0 ), (int) ( $err['time'] ?? 0 ) );
	$last = max( (int) ( $r['started'] ?? 0 ), (int) ( $r['beat'] ?? 0 ) ); // A run in steps (URL Inspection, PageSpeed) beats at each step.
	if ( ! empty( $r['started'] ) && (int) $r['started'] > $end && time() - $last > HOUR_IN_SECONDS ) {
		/* translators: %s: date and time. */
		return sprintf( __( 'The run started on %s did not finish (probably a time limit).', 'insightweb' ), wp_date( 'j M, H:i', (int) $r['started'] ) );
	}
	return $err ? (string) $err['message'] : '';
}

/**
 * When a source last failed and when its data last came good: "Last failure: 3 Dec 2026, 07:10. Last good data: 2 Dec
 * 2026, 07:10." Shown with the problem on the screens and in Site Health (observations, item 7a).
 *
 * @param string $src Source key.
 */
function insightweb_si_run_failure_dates( string $src ): string {
	$r   = insightweb_si_runs()[ $src ] ?? array();
	$bad = (int) ( $r['error']['time'] ?? 0 );
	$ok  = (int) ( $r['ok'] ?? 0 );
	/* translators: 1: date and time of the last failure, 2: date and time of the last good data. */
	return sprintf( __( 'Last failure: %1$s. Last good data: %2$s.', 'insightweb' ), $bad ? wp_date( 'j M Y, H:i', $bad ) : __( 'unknown', 'insightweb' ), $ok ? wp_date( 'j M Y, H:i', $ok ) : __( 'none yet', 'insightweb' ) );
}

/**
 * Whether a source's run was started and has logged no result since.
 *
 * @param string $src Source key.
 */
function insightweb_si_run_open( string $src ): bool {
	$r = insightweb_si_runs()[ $src ] ?? array();
	return ! empty( $r['started'] ) && (int) $r['started'] > max( (int) ( $r['ok'] ?? 0 ), (int) ( $r['error']['time'] ?? 0 ) );
}

/**
 * The sources whose guarded job is running now, with the time each started. A PHP fatal (a time or memory limit) skips
 * the catch, so the shutdown hook closes these runs instead.
 *
 * @param string|null $src  Source to add, or to remove when $done.
 * @param int         $t    Start time.
 * @param bool        $done Remove the source (the job returned or threw).
 * @return array<string, int>
 */
function insightweb_si_guard_watch( ?string $src = null, int $t = 0, bool $done = false ): array {
	static $open       = array();
	static $registered = false;
	if ( ! $registered ) {
		$registered = true;
		register_shutdown_function( 'insightweb_si_guard_shutdown' );
	}
	if ( null !== $src ) {
		if ( $done ) {
			unset( $open[ $src ] );
		} else {
			$open[ $src ] = $t;
		}
	}
	return $open;
}

/**
 * Shutdown: close the runs a fatal left open, as failed, naming the error's place. Only runs this request opened are
 * closed (a run that started before it is left as it was).
 */
function insightweb_si_guard_shutdown(): void {
	$open = insightweb_si_guard_watch();
	if ( ! $open ) {
		return;
	}
	$err   = error_get_last();
	$fatal = is_array( $err ) && in_array( (int) $err['type'], array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR ), true );
	$place = $fatal ? basename( (string) $err['file'] ) . ':' . (int) $err['line'] : '';
	foreach ( $open as $src => $t0 ) {
		/* translators: %s: file and line where the fatal error happened, or a time or memory limit. */
		$why = $fatal ? sprintf( __( 'The run stopped on a PHP fatal error (%s).', 'insightweb' ), $place ) : __( 'The run stopped before it finished (a time or memory limit).', 'insightweb' );
		if ( insightweb_si_run_open( $src ) && (int) ( insightweb_si_runs()[ $src ]['started'] ?? 0 ) >= $t0 ) {
			insightweb_si_run_fail( $src, $why );
		}
		$log = $fatal ? insightweb_si_log_scrubbed( 'InsightWeb ' . $src . ': fatal ' . (string) $err['message'] . ' in ' . $place ) : 'InsightWeb ' . $src . ': run stopped before it finished';
		error_log( $log ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- the one place a fatal leaves a trace.
		insightweb_si_guard_watch( $src, 0, true );
	}
}

/**
 * A message fit for the server log: no key value, and no query-string value (a request URL can carry a key).
 *
 * @param string $text The message.
 */
function insightweb_si_log_scrubbed( string $text ): string {
	$text = (string) preg_replace( '/([?&][^=&\s#]+=)[^&\s#]+/', '$1…', $text );
	if ( function_exists( 'insightweb_key_registry' ) && function_exists( 'insightweb_key' ) ) {
		foreach ( insightweb_key_registry() as $k ) {
			$v = insightweb_key( (string) ( $k['id'] ?? '' ) );
			if ( '' !== $v ) {
				$text = str_replace( array( $v, rawurlencode( $v ) ), '…', $text );
			}
		}
	}
	return $text;
}

/**
 * The server-log line for a caught error: its class, its message (with key values removed) and place, then one line per
 * frame of the trace with file, line and function only. Arguments are left out, so a key passed to a function never
 * reaches the log (PHP's own text for an exception can include them).
 *
 * @param string    $src Source key.
 * @param Throwable $e   The error.
 * @return string
 */
function insightweb_si_exception_log( string $src, Throwable $e ): string {
	$out = array(
		'InsightWeb ' . $src . ': ' . get_class( $e ) . ': ' . insightweb_si_log_scrubbed( $e->getMessage() ) . ' in ' . $e->getFile() . ':' . $e->getLine(),
	);
	$n   = 0;
	foreach ( $e->getTrace() as $frame ) {
		$fn    = (string) ( $frame['class'] ?? '' ) . (string) ( $frame['type'] ?? '' ) . (string) ( $frame['function'] ?? '' );
		$out[] = '#' . $n++ . ' ' . (string) ( $frame['file'] ?? '?' ) . ':' . (int) ( $frame['line'] ?? 0 ) . ' ' . $fn . '()';
	}
	return insightweb_si_log_scrubbed( implode( "\n", $out ) );
}

/**
 * Run a source's job so that a PHP error (caught) or a fatal (a time or memory limit, closed at shutdown) closes the run
 * as failed, instead of leaving it "started" until the notices call it cut short. The run's message names the error's
 * class and place, never its text (which can hold a request URL, and so a key). The full message and trace go to the
 * server log, with key values removed.
 *
 * @param string   $src  Source key.
 * @param callable $fn   The job.
 * @param mixed    ...$args Passed to the job.
 * @return mixed The job's result, or array( 'error' => message ) when it threw.
 */
function insightweb_si_run_guard( string $src, callable $fn, ...$args ) {
	$t0 = time();
	insightweb_si_guard_watch( $src, $t0 );
	try {
		$out = $fn( ...$args );
		insightweb_si_guard_watch( $src, 0, true );
		return $out;
	} catch ( Throwable $e ) {
		insightweb_si_guard_watch( $src, 0, true );
		/* translators: 1: error class, 2: file and line. */
		$msg = sprintf( __( 'The run stopped on a PHP error (%1$s in %2$s).', 'insightweb' ), get_class( $e ), basename( $e->getFile() ) . ':' . $e->getLine() );
		error_log( insightweb_si_exception_log( $src, $e ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		if ( insightweb_si_run_open( $src ) && (int) ( insightweb_si_runs()[ $src ]['started'] ?? 0 ) >= $t0 ) {
			insightweb_si_run_fail( $src, $msg ); // Only a run this call opened (a dry run opens none).
		}
		return array( 'error' => $msg );
	}
}

/**
 * Record a good run.
 *
 * @param string $src  Source key.
 * @param array  $info Kept as is: rows written, days fetched, warnings.
 */
function insightweb_si_run_ok( string $src, array $info = array() ): void {
	insightweb_si_runs_update(
		function ( array $r ) use ( $src, $info ): array {
			$had       = (int) ( $r[ $src ]['rows_at'] ?? 0 );
			$r[ $src ] = array(
				'ok'      => time(),
				'error'   => null,
				'info'    => $info,
				'started' => (int) ( $r[ $src ]['started'] ?? 0 ),
				// When this source last stored rows (1 Nov 2026): a run that keeps "succeeding" with 0 rows is a failing source.
				'rows_at' => ! array_key_exists( 'rows', $info ) || (int) $info['rows'] > 0 ? time() : ( $had ? $had : time() ),
			);
			return $r;
		}
	);
}

/**
 * Record a failed run; the last good time and data stay.
 *
 * @param string $src     Source key.
 * @param string $message What went wrong, in plain words.
 */
function insightweb_si_run_fail( string $src, string $message ): void {
	insightweb_si_runs_update(
		function ( array $r ) use ( $src, $message ): array {
			$r[ $src ]          = $r[ $src ] ?? array( 'ok' => 0 );
			$r[ $src ]['error'] = array(
				'time'    => time(),
				'message' => $message,
			);
			return $r;
		}
	);
}

/**
 * True when a source's last good run is older than twice its schedule. A source that has not run yet counts as late
 * only once twice its schedule has passed since Search Insights was installed (no warning on the day of a deploy).
 *
 * @param string $src Source key.
 */
function insightweb_si_stale( string $src ): bool {
	$every = (int) ( insightweb_si_sources()[ $src ]['every'] ?? DAY_IN_SECONDS );
	$r     = insightweb_si_runs()[ $src ] ?? array();
	$ok    = (int) ( $r['ok'] ?? 0 );
	if ( (int) ( $r['started'] ?? 0 ) > $ok && time() - (int) ( $r['beat'] ?? 0 ) <= HOUR_IN_SECONDS ) {
		return false; // A run in steps is working now (a step in the last hour): not late.
	}
	$since = $ok ? $ok : (int) get_option( 'insightweb_installed', time() );
	return ( time() - $since ) > $every + DAY_IN_SECONDS; // late once a day past its schedule (12 Nov 2026; was twice the schedule)
}

/** When a source's next run is due (its last good run plus its schedule), or 0 when it has never run. */
function insightweb_si_next_due( string $src ): int {
	$ok = (int) ( insightweb_si_runs()[ $src ]['ok'] ?? 0 );
	return $ok ? $ok + (int) ( insightweb_si_sources()[ $src ]['every'] ?? DAY_IN_SECONDS ) : 0;
}

/**
 * Days since a source last stored rows, when its runs have stored none for 7 days or more; 0 otherwise. Sources whose
 * runs report no row count are never counted.
 *
 * @param string $src Source key.
 */
function insightweb_si_rows_dry_days( string $src ): int {
	$r = insightweb_si_runs()[ $src ] ?? array();
	if ( empty( $r['ok'] ) || ! array_key_exists( 'rows', (array) ( $r['info'] ?? array() ) ) || (int) $r['info']['rows'] > 0 || empty( $r['rows_at'] ) ) {
		return 0;
	}
	$days = (int) floor( ( time() - (int) $r['rows_at'] ) / DAY_IN_SECONDS );
	return $days >= 7 ? $days : 0;
}
