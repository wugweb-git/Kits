<?php
/**
 * The scheduled jobs, in one registry, and the Schedule table on Settings that is built from it.
 *
 * "When" is read from the real WP-Cron event (its next time and its recurrence), "Last run" and "Status" from the run
 * log, and the label from the run-log source's own label, so the table cannot drift from what runs. Adding a job later
 * is one entry in the filter insightweb_jobs:
 *   id      string  Unique.
 *   label   string  What it does, in a few words. Optional: the run-log source's label is used when it is left out.
 *   hook    string  The WP-Cron hook (the event the schedule is read from).
 *   source  string  Run-log key (insightweb_si_runs()). Optional.
 *   group   string  daily | weekly | monthly: used when the event cannot say (one-off events booked again after each run).
 *   needs   string  A connection id (insightweb_connections): the job is "Off" while it is disconnected, "Needs key" without one.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The built-in jobs. The hooks are the constants the jobs register their events with. */
function insightweb_jobs_builtin(): array {
	$h = static fn( string $const, string $fallback ): string => defined( $const ) ? (string) constant( $const ) : $fallback;
	return array(
		array(
			'id'     => 'gsc',
			'hook'   => 'insightweb_daily',
			'source' => 'gsc',
			'group'  => 'daily',
			'needs'  => 'gsc',
		),
		array(
			'id'     => 'roles',
			'hook'   => 'insightweb_daily',
			'source' => 'roles',
			'group'  => 'daily',
		),
		array(
			'id'     => 'gsc_types',
			'hook'   => $h( 'INSIGHTWEB_SI_GSC_TYPES_CRON', 'insightweb_gsc_types' ),
			'source' => 'gsc_types',
			'group'  => 'daily',
			'needs'  => 'gsc',
		),
		array(
			'id'     => 'inspect',
			'hook'   => $h( 'INSIGHTWEB_SI_INSPECT_CRON', 'insightweb_inspect' ),
			'source' => 'inspect',
			'group'  => 'daily',
			'needs'  => 'gsc',
		),
		array(
			'id'     => 'ga4',
			'hook'   => $h( 'INSIGHTWEB_SI_GA4_CRON', 'insightweb_ga4' ),
			'source' => 'ga4',
			'group'  => 'daily',
			'needs'  => 'ga4',
		),
		array(
			'id'     => 'clarity',
			'hook'   => $h( 'INSIGHTWEB_SI_CLARITY_CRON', 'insightweb_clarity' ),
			'source' => 'clarity',
			'label'  => __( 'Clarity', 'insightweb' ),
			'group'  => 'daily',
			'needs'  => 'clarity',
		),
		array(
			'id'     => 'alerts',
			'hook'   => $h( 'INSIGHTWEB_SI_ALERTS_CRON', 'insightweb_alerts' ),
			'source' => 'alerts',
			'label'  => __( 'Google Alerts', 'insightweb' ),
			'group'  => 'daily',
			'needs'  => 'alerts',
		),
		array(
			'id'     => 'rollup',
			'hook'   => $h( 'INSIGHTWEB_SI_CRON_ROLLUP', 'insightweb_rollup' ),
			'source' => 'rollup',
			'group'  => 'daily',
		),
		array(
			'id'     => 'psi',
			'hook'   => $h( 'INSIGHTWEB_SI_PSI_CRON', 'insightweb_psi' ),
			'source' => 'psi',
			'group'  => 'weekly',
			'needs'  => 'psi',
		),
		array(
			'id'     => 'bing_crawl',
			'hook'   => $h( 'INSIGHTWEB_SI_BING_CRAWL_CRON', 'insightweb_bing_crawl' ),
			'source' => 'bing_crawl',
			'label'  => __( 'Bing crawl figures', 'insightweb' ),
			'group'  => 'weekly',
		),
		array(
			'id'     => 'crawl',
			'hook'   => $h( 'INSIGHTWEB_SI_CRAWL_CRON', 'insightweb_crawl' ),
			'source' => 'crawl-in',
			'label'  => __( 'Crawler access, from the server', 'insightweb' ),
			'group'  => 'weekly',
		),
		array(
			'id'     => 'bing',
			'hook'   => $h( 'INSIGHTWEB_SI_BING_CRON', 'insightweb_bing' ),
			'source' => 'bing',
			'label'  => __( 'Bing Webmaster', 'insightweb' ),
			'group'  => 'monthly',
			'needs'  => 'bing',
		),
		array(
			'id'     => 'bing_kw',
			'hook'   => $h( 'INSIGHTWEB_SI_BING_KW_CRON', 'insightweb_bing_kw' ),
			'source' => 'bing_kw',
			'label'  => __( 'Bing keyword volumes', 'insightweb' ),
			'group'  => 'monthly',
		),
	);
}

/** Every job, by id. Filter insightweb_jobs. */
function insightweb_jobs(): array {
	$out = array();
	foreach ( (array) apply_filters( 'insightweb_jobs', insightweb_jobs_builtin() ) as $job ) {
		$id = is_array( $job ) ? preg_replace( '/[^a-z0-9_-]/i', '', (string) ( $job['id'] ?? '' ) ) : '';
		if ( '' === $id || '' === (string) ( $job['hook'] ?? '' ) || isset( $out[ $id ] ) ) {
			continue;
		}
		$out[ $id ] = array_merge(
			array(
				'label'  => '',
				'source' => '',
				'group'  => 'daily',
				'needs'  => '',
			),
			$job,
			array( 'id' => $id )
		);
	}
	return $out;
}

/**
 * The "When" text from a real event. Pure.
 *
 * @param array|null    $event {timestamp: int, schedule: string|false}, or null when nothing is booked.
 * @param string        $group daily | weekly | monthly (the definition's, for events that cannot say).
 * @param DateTimeZone  $tz    Site time zone.
 */
function insightweb_job_when( ?array $event, string $group, DateTimeZone $tz ): string {
	if ( ! $event || empty( $event['timestamp'] ) ) {
		return '';
	}
	$at   = ( new DateTimeImmutable( '@' . (int) $event['timestamp'] ) )->setTimezone( $tz );
	$time = $at->format( 'H:i' );
	$kind = (string) ( $event['schedule'] ?: '' );
	if ( 'weekly' === $kind || ( 'weekly' === $group && '' === $kind ) ) {
		/* translators: 1: weekday name in the plural, e.g. Mondays, 2: time. */
		return sprintf( __( '%1$s at %2$s', 'insightweb' ), $at->format( 'l' ) . 's', $time );
	}
	if ( 'monthly' === $group && '' === $kind ) {
		/* translators: 1: day of the month, e.g. 2nd, 2: time. */
		return sprintf( __( '%1$s of the month at %2$s', 'insightweb' ), $at->format( 'jS' ), $time );
	}
	if ( 'hourly' === $kind ) {
		return __( 'Every hour', 'insightweb' );
	}
	if ( 'twicedaily' === $kind ) {
		return __( 'Twice a day', 'insightweb' );
	}
	/* translators: %s: time. */
	return sprintf( __( 'Every day at %s', 'insightweb' ), $time );
}

/**
 * The words for a job with no booked event, in place of a time. Pure.
 *
 * @param array $f Facts: off ('' | 'off' | 'key'), keyed (bool: a key source), run (array, ok when it has run).
 */
function insightweb_job_when_reason( array $f ): string {
	if ( 'off' === ( $f['off'] ?? '' ) ) {
		// A source with a key saved that the owner switched off says so; one with no connection to speak of (Site Kit, OAuth) is not connected.
		return ! empty( $f['keyed'] ) ? __( 'Switched off', 'insightweb' ) : __( 'Not connected', 'insightweb' );
	}
	if ( 'key' === ( $f['off'] ?? '' ) ) {
		return __( 'Not connected: needs a key', 'insightweb' );
	}
	return empty( $f['run']['ok'] ) ? __( 'Not booked: never run', 'insightweb' ) : __( 'Nothing booked', 'insightweb' );
}

/**
 * The group a job belongs to: from its real recurrence when it has one, else the definition's. Pure.
 *
 * @param array|null $event Event.
 * @param string     $group Definition's group.
 */
function insightweb_job_group( ?array $event, string $group ): string {
	$kind = $event ? (string) ( $event['schedule'] ?: '' ) : '';
	if ( 'weekly' === $kind ) {
		return 'weekly';
	}
	if ( in_array( $kind, array( 'daily', 'twicedaily', 'hourly' ), true ) ) {
		return 'daily';
	}
	return in_array( $group, array( 'daily', 'weekly', 'monthly' ), true ) ? $group : 'daily';
}

/**
 * The Status words and tone for a job. Pure.
 *
 * @param array $f {off: string (''|'off'|'key'), scheduled: bool, run: array (ok, error, started), stale: bool, problem: string}
 * @return array{0: string, 1: string} [word, tone]
 */
function insightweb_job_status( array $f ): array {
	if ( 'off' === ( $f['off'] ?? '' ) ) {
		return array( __( 'Off (disconnected)', 'insightweb' ), '' );
	}
	if ( 'key' === ( $f['off'] ?? '' ) ) {
		return array( __( 'Needs a key', 'insightweb' ), 'warn' );
	}
	if ( '' !== (string) ( $f['problem'] ?? '' ) ) {
		return array( __( 'Failed', 'insightweb' ), 'error' );
	}
	$ok = (int) ( $f['run']['ok'] ?? 0 );
	if ( $ok && ! empty( $f['stale'] ) ) {
		return array( __( 'Late', 'insightweb' ), 'warn' );
	}
	if ( $ok ) {
		return array( __( 'OK', 'insightweb' ), 'ok' );
	}
	return array( empty( $f['scheduled'] ) ? __( 'Not scheduled', 'insightweb' ) : __( 'Waiting for first run', 'insightweb' ), '' );
}

/**
 * The table: groups of one-line rows. Pure; the WordPress facts come in through the callables.
 *
 * @param array        $jobs   insightweb_jobs().
 * @param callable     $event  fn( string $hook ): array|null  {timestamp, schedule}.
 * @param callable     $facts  fn( array $job ): array  {off, run, stale, problem, label}.
 * @param DateTimeZone $tz     Site time zone.
 * @return array<int, array{key: string, label: string, rows: array}>
 */
function insightweb_jobs_table( array $jobs, callable $event, callable $facts, DateTimeZone $tz ): array {
	$groups = array(
		'daily'   => array(),
		'weekly'  => array(),
		'monthly' => array(),
	);
	foreach ( $jobs as $job ) {
		$ev    = call_user_func( $event, (string) $job['hook'] );
		$f     = call_user_func( $facts, $job ) + array(
			'label' => '',
			'run'   => array(),
		);
		$g     = insightweb_job_group( $ev, (string) $job['group'] );
		$word  = insightweb_job_status( $f + array( 'scheduled' => (bool) $ev ) );
		$last  = (int) ( $f['run']['ok'] ?? 0 );
		$when  = in_array( $f['off'] ?? '', array( 'off', 'key' ), true ) ? '' : insightweb_job_when( $ev, (string) $job['group'], $tz ); // a disconnected source shows no run time, even when an event is still booked
		$groups[ $g ][] = array(
			'id'     => (string) $job['id'],
			'job'    => '' !== (string) $job['label'] ? (string) $job['label'] : (string) $f['label'],
			'when'   => '' !== $when ? $when : insightweb_job_when_reason( $f ),
			'last'   => $last ? ( new DateTimeImmutable( '@' . $last ) )->setTimezone( $tz )->format( 'j M, H:i' ) : __( 'Not run yet', 'insightweb' ),
			'status' => $word[0],
			'tone'   => $word[1],
			'why'    => (string) ( $f['problem'] ?? '' ),
		);
	}
	$labels = array(
		'daily'   => __( 'Daily', 'insightweb' ),
		'weekly'  => __( 'Weekly', 'insightweb' ),
		'monthly' => __( 'Monthly', 'insightweb' ),
	);
	$out    = array();
	foreach ( $groups as $key => $rows ) {
		if ( $rows ) {
			usort( $rows, fn( $a, $b ) => strcmp( (string) $a['when'], (string) $b['when'] ) ?: strcmp( $a['job'], $b['job'] ) );
			$out[] = array(
				'key'   => $key,
				'label' => $labels[ $key ],
				'rows'  => $rows,
			);
		}
	}
	return $out;
}

/** The facts for one job from the live site. */
function insightweb_jobs_live_facts( array $job ): array {
	$src    = (string) $job['source'];
	$off    = '';
	$keyed  = false;
	$needs  = (string) $job['needs'];
	$all    = function_exists( 'insightweb_connections' ) ? insightweb_connections() : array();
	if ( '' !== $needs && isset( $all[ $needs ] ) ) {
		$entry = $all[ $needs ];
		$keyed = 'key' === $entry['provider'] && ! empty( $entry['keys'] );
		// The missing key is tested first, as on Connections: a fresh install has no key and is not enabled, and reads "Needs a key".
		if ( 'key' === $entry['provider'] && $entry['keys'] && function_exists( 'insightweb_conn_key_set' ) && ! insightweb_conn_key_set( $entry ) ) {
			$off = 'key';
		} elseif ( function_exists( 'insightweb_conn_enabled' ) && ! insightweb_conn_enabled( $needs ) ) {
			$off = 'off';
		}
	}
	$label = '';
	if ( '' !== $src && function_exists( 'insightweb_si_sources' ) ) {
		$label = (string) ( insightweb_si_sources()[ $src ]['label'] ?? '' );
	}
	if ( '' === $label ) {
		$label = (string) $job['id'];
	}
	$runs = function_exists( 'insightweb_si_runs' ) ? insightweb_si_runs() : array();
	return array(
		'off'     => $off,
		'keyed'   => $keyed,
		'run'     => (array) ( $runs[ $src ] ?? array() ),
		'stale'   => '' !== $src && function_exists( 'insightweb_si_stale' ) && insightweb_si_stale( $src ),
		'problem' => '' !== $src && function_exists( 'insightweb_si_run_problem' ) ? insightweb_si_run_problem( $src ) : '',
		'label'   => $label,
	);
}

/** The real event for a hook: {timestamp, schedule}, or null. */
function insightweb_jobs_live_event( string $hook ): ?array {
	$ev = function_exists( 'wp_get_scheduled_event' ) ? wp_get_scheduled_event( $hook ) : false;
	return $ev ? array(
		'timestamp' => (int) $ev->timestamp,
		'schedule'  => $ev->schedule,
	) : null;
}

/** The Schedule table for the screen. */
function insightweb_jobs_payload(): array {
	return array(
		'note'   => __( 'Times are site time.', 'insightweb' ),
		'groups' => insightweb_jobs_table( insightweb_jobs(), 'insightweb_jobs_live_event', 'insightweb_jobs_live_facts', wp_timezone() ),
	);
}

/** The same table as HTML, for the plain Settings screen (no shell). */
function insightweb_jobs_html( bool $run = false ): string {
	$p     = insightweb_jobs_payload();
	$what  = array( 'gsc' => array( 'daily', __( 'Run daily update', 'insightweb' ) ), 'rollup' => array( 'rollup', __( 'Run rollup', 'insightweb' ) ), 'ga4' => array( 'ga4', __( 'Run GA4', 'insightweb' ) ), 'psi' => array( 'psi', __( 'Start PageSpeed', 'insightweb' ) ), 'bing' => array( 'bing', __( 'Run Bing', 'insightweb' ) ), 'bing_kw' => array( 'bing_kw', __( 'Fetch volumes', 'insightweb' ) ), 'clarity' => array( 'clarity', __( 'Run Clarity', 'insightweb' ) ) );
	$marks = array(
		'gsc' => array( 'search-console', 'Search Console' ), 'gsc_types' => array( 'search-console', 'Search Console' ), 'inspect' => array( 'search-console', 'Search Console' ),
		'ga4' => array( 'ga4', 'Google Analytics' ), 'psi' => array( 'psi', 'PageSpeed Insights' ), 'bing' => array( 'bing', 'Bing' ), 'bing_crawl' => array( 'bing', 'Bing' ), 'bing_kw' => array( 'bing', 'Bing' ),
		'clarity' => array( 'clarity', 'Clarity' ), 'roles' => array( 'rankmath', 'Rank Math' ), 'alerts' => array( 'alerts', 'Google Alerts' ),
	);
	$util  = array( 'rollup' => 'database', 'crawl' => 'shield' );
	$out   = '<p class="description">' . esc_html( $p['note'] ) . '</p><ul class="insightweb-rows insightweb-jobs">';
	foreach ( $p['groups'] as $g ) { // one list, no section headings: each row carries its frequency (Daily, Weekly, Monthly) as a label.
		foreach ( $g['rows'] as $r ) {
			$mark = isset( $marks[ $r['id'] ] ) ? insightweb_brand_chip( $marks[ $r['id'] ][0], $marks[ $r['id'] ][1] ) : '<span class="insightweb-brand" aria-hidden="true">' . insightweb_icon( $util[ $r['id'] ] ?? 'clock' ) . '</span>';
			$icon = array( 'ok' => 'success', 'warn' => 'warning', 'error' => 'error' )[ $r['tone'] ] ?? ( false !== stripos( $r['status'], 'off' ) ? 'power' : 'clock' );
			$text = 'OK' === $r['status'] ? __( 'Ran', 'insightweb' ) : $r['status'];
			$out .= '<li class="insightweb-row"><span class="insightweb-row__mark">' . $mark . '</span><div class="insightweb-row__main"><h3 class="insightweb-row__name">' . esc_html( $r['job'] ) . '</h3><p class="insightweb-row__desc" title="' . esc_attr( $r['when'] ) . '">' . insightweb_icon( 'calendar' ) . ' ' . esc_html( $r['when'] ) . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
			$out .= '<div class="insightweb-row__status" title="' . esc_attr( $r['why'] ) . '">' . insightweb_pill( 'neutral', (string) $g['label'], 'calendar', 'sm' ) . ' ' . insightweb_tone_pill( (string) $r['tone'], $text, $icon ) . ( __( 'Not run yet', 'insightweb' ) !== $r['last'] ? '<span class="insightweb-meta">' . esc_html( sprintf( /* translators: %s: date and time. */ __( 'Last run %s', 'insightweb' ), $r['last'] ) ) . '</span>' : '' ) . '</div>';
			if ( $run && isset( $what[ $r['id'] ] ) && function_exists( 'insightweb_btn' ) ) {
				$out .= '<div class="insightweb-row__actions">' . insightweb_btn( $what[ $r['id'] ][1], 'play', array( 'type' => 'submit', 'name' => 'what', 'value' => $what[ $r['id'] ][0], 'size' => 'sm' ) ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
			}
			$out .= '</li>';
		}
	}
	$out .= '</ul>';
	if ( $run ) {
		$out = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="insightweb_run">' . wp_nonce_field( 'insightweb_run', '_wpnonce', true, false ) . $out . '</form><p class="description">' . esc_html__( 'The first daily update can take a minute (it fetches up to 19 days of Search Console).', 'insightweb' ) . '</p>';
	}
	return $out;
}
