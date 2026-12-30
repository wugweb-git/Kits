<?php
/**
 * PageSpeed (plan §5.1): mobile and desktop for the key pages and every campaign page, weekly on Sunday 06:00 site time, through Site Kit's
 * pagespeed-insights module as its owner; when the module can't be used (no owner, not connected), the public PageSpeed
 * API directly, with the free INSIGHTWEB_PSI_KEY (InsightWeb → Settings → Connections or wp-config.php) when set (keyless calls have a small shared quota). One PageSpeed call can take 10–40 seconds, so the 32 calls run as a queue: a few per cron run, the next run
 * five minutes later, until the queue is empty.
 *
 * Rows in obs: src psi, period day (the week's run date), page = path; metrics score-mobile, lcp-mobile, tbt-mobile,
 * cls-mobile and the same for desktop; flag = 1 when the mobile score is under 50. Chrome's real-user figures (CrUX)
 * come in the same answer: field-lcp/inp/cls-{strategy} per page when Chrome has them for it, and the whole site's
 * site-lcp/inp/cls-{strategy} on the home page row.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const INSIGHTWEB_SI_PSI_CRON   = 'insightweb_psi';
const INSIGHTWEB_SI_PSI_MORE   = 'insightweb_psi_more';
const INSIGHTWEB_SI_PSI_QUEUE  = 'insightweb_psi_queue';
const INSIGHTWEB_SI_PSI_BUDGET = 25; // Seconds: no new call starts after this, so a run stays inside host time limits.
const INSIGHTWEB_SI_PSI_TRIES  = 2; // A call the host's time limit cuts off is tried this many times, then skipped and listed (test report: retried every 5 min).
// INSIGHTWEB_SI_PSI_FLAG: RankWeb → Settings (settings.php).

/**
 * The key pages of the PageSpeed audit: the home page and the site's hubs (filter insightweb_si_psi_fixed_paths), the
 * Directory places a site names (filter insightweb_si_psi_place_slugs), the newest item of each type and every published
 * campaign page. Filter insightweb_si_psi_pages changes the whole list.
 *
 * @return string[] Site paths.
 */
function insightweb_si_psi_pages(): array {
	// Fixed pages: the home page and the site's own hubs (blog page, public archives); a site names its own with the filter.
	$paths = array_values( (array) apply_filters( 'insightweb_si_psi_fixed_paths', array_merge( array( '/' ), insightweb_site_hub_paths() ) ) );
	// Directory places (slugs) when DirectoryWeb is loaded; none unless a site names them.
	$places = array_values( array_filter( array_map( 'strval', (array) apply_filters( 'insightweb_si_psi_place_slugs', array() ) ), 'strlen' ) );
	if ( $places && function_exists( 'directoryweb_directory_url' ) ) {
		foreach ( $places as $slug ) {
			$paths[] = insightweb_si_page_key( (string) directoryweb_directory_url( $slug ) );
		}
	}
	// Every published campaign (a handful), so each campaign page gets LCP and TBT figures.
	$camps = ! insightweb_type( 'campaign' ) ? array() : get_posts(
		array(
			'post_type'      => insightweb_type( 'campaign' ),
			'post_status'    => 'publish',
			'posts_per_page' => 20,
			'fields'         => 'ids',
			'orderby'        => 'date',
			'order'          => 'DESC',
		)
	);
	foreach ( $camps as $id ) {
		$paths[] = insightweb_si_object_path( 'post', (int) $id );
	}
	foreach ( insightweb_types_with( array( 'news', 'library', 'opportunity', 'listing' ), array( 'post' ) ) as $type ) {
		$ids = get_posts(
			array(
				'post_type'      => $type,
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);
		if ( $ids ) {
			$paths[] = insightweb_si_object_path( 'post', (int) $ids[0] );
		}
	}
	return array_values( array_unique( array_filter( (array) apply_filters( 'insightweb_si_psi_pages', $paths ) ) ) );
}

/**
 * Lab figures of one PageSpeed response: score (0–100), LCP and TBT (ms), CLS.
 *
 * @param mixed $resp Site Kit's response object, or the decoded JSON of the PSI API.
 * @return array{score: float|null, lcp: float|null, tbt: float|null, cls: float|null}
 */
function insightweb_si_psi_figures( $resp ): array {
	if ( is_object( $resp ) && method_exists( $resp, 'toSimpleObject' ) ) {
		$resp = json_decode( (string) wp_json_encode( $resp->toSimpleObject() ), true );
	} elseif ( is_object( $resp ) ) {
		$resp = json_decode( (string) wp_json_encode( $resp ), true );
	}
	$lh    = (array) ( $resp['lighthouseResult'] ?? array() );
	$audit = fn( $k ) => isset( $lh['audits'][ $k ]['numericValue'] ) ? (float) $lh['audits'][ $k ]['numericValue'] : null;
	$score = $lh['categories']['performance']['score'] ?? null;
	return array_merge(
		array(
			'score' => null === $score ? null : round( (float) $score * 100 ),
			'lcp'   => $audit( 'largest-contentful-paint' ),
			'tbt'   => $audit( 'total-blocking-time' ),
			'cls'   => $audit( 'cumulative-layout-shift' ),
		),
		insightweb_si_psi_field( (array) ( $resp['loadingExperience'] ?? array() ), 'field' ),
		insightweb_si_psi_field( (array) ( $resp['originLoadingExperience'] ?? array() ), 'site' )
	);
}

/**
 * Chrome's real-user figures (CrUX, 28 days, 75th percentile) from a PageSpeed response: LCP and INP in ms, CLS. The
 * same free PageSpeed call carries them, so no CrUX key is needed. Page figures only when Chrome has them for that page
 * (not the site's figures given in their place); the site's figures as site-*.
 *
 * @param array  $exp    loadingExperience or originLoadingExperience.
 * @param string $prefix field (this page) or site (the whole site).
 * @return array<string, float> e.g. field-lcp => 2100.
 */
function insightweb_si_psi_field( array $exp, string $prefix ): array {
	if ( ! $exp || ( 'field' === $prefix && ! empty( $exp['origin_fallback'] ) ) ) {
		return array();
	}
	$m   = (array) ( $exp['metrics'] ?? array() );
	$out = array();
	foreach (
		array(
			'lcp' => array( 'LARGEST_CONTENTFUL_PAINT_MS', 1 ),
			'inp' => array( 'INTERACTION_TO_NEXT_PAINT', 1 ),
			'cls' => array( 'CUMULATIVE_LAYOUT_SHIFT_SCORE', 100 ), // CrUX gives CLS × 100.
		) as $key => $def
	) {
		if ( isset( $m[ $def[0] ]['percentile'] ) && is_numeric( $m[ $def[0] ]['percentile'] ) ) {
			$out[ $prefix . '-' . $key ] = (float) $m[ $def[0] ]['percentile'] / $def[1];
		}
	}
	return $out;
}

/**
 * One PageSpeed call: Site Kit's module first, the INSIGHTWEB_PSI_KEY API second.
 *
 * @param string $path     Site path.
 * @param string $strategy mobile or desktop.
 * @return array|WP_Error What insightweb_si_psi_figures() returns.
 */
function insightweb_si_psi_call( string $path, string $strategy, string &$how = '', array &$opps = array() ) {
	$url  = home_url( $path );
	$resp = insightweb_si_with_module(
		'pagespeed-insights',
		function ( $module ) use ( $url, $strategy ) {
			try {
				return $module->get_data(
					'pagespeed',
					array(
						'url'      => $url,
						'strategy' => $strategy,
					)
				);
			} catch ( Throwable $e ) {
				return new WP_Error( 'insightweb_psi', $e->getMessage() );
			}
		}
	);
	if ( is_wp_error( $resp ) ) {
		$how   = '' !== insightweb_si_key( 'INSIGHTWEB_PSI_KEY' ) ? 'key' : 'keyless'; // which path answered, for the run log
		$query = array(
			'url'      => rawurlencode( $url ),
			'strategy' => $strategy,
			'category' => 'performance',
		);
		if ( '' !== insightweb_si_key( 'INSIGHTWEB_PSI_KEY' ) ) {
			$query['key'] = insightweb_si_key( 'INSIGHTWEB_PSI_KEY' );
		}
		$http = wp_remote_get(
			add_query_arg(
				$query,
				'https://www.googleapis.com/pagespeedonline/v5/runPagespeed'
			),
			array( 'timeout' => 60 )
		);
		if ( is_wp_error( $http ) ) {
			return $http;
		}
		if ( 200 !== (int) wp_remote_retrieve_response_code( $http ) ) {
			/* translators: 1: Site Kit's problem, 2: HTTP status. */
			return new WP_Error( 'insightweb_psi', sprintf( __( '%1$s The PageSpeed API answered %2$d.', 'insightweb' ), $resp->get_error_message(), (int) wp_remote_retrieve_response_code( $http ) ) );
		}
		$resp = json_decode( (string) wp_remote_retrieve_body( $http ), true );
	} else {
		$how = 'site_kit';
	}
	if ( is_wp_error( $resp ) ) {
		return $resp;
	}
	$opps = is_array( $resp ) && isset( $resp['lighthouseResult'] ) && is_array( $resp['lighthouseResult'] )
		? insightweb_psi_extract_opportunities( $resp['lighthouseResult'] )
		: array();
	$fig  = insightweb_si_psi_figures( $resp );
	return null === $fig['score'] ? new WP_Error( 'insightweb_psi', __( 'PageSpeed returned no performance score.', 'insightweb' ) ) : $fig;
}

/**
 * Counts one PageSpeed call by the path that answered it: site_kit, key or keyless. Pure.
 *
 * @param array  $by  Calls counted so far, per path.
 * @param string $how The path of this call, or '' (not counted).
 */
function insightweb_si_psi_note_by( array $by, string $how ): array {
	if ( '' !== $how ) {
		$by[ $how ] = (int) ( $by[ $how ] ?? 0 ) + 1;
	}
	return $by;
}

/**
 * Whether a PageSpeed read may run now: the plugin is on, the site is ready and the PageSpeed connection is not switched
 * off. The scheduled run and the CLI's dry run both ask this, so a dry run does not call PageSpeed while it is switched off.
 */
function insightweb_si_psi_may_run(): bool {
	return ! get_option( 'insightweb_off' ) && insightweb_si_ready() && ! ( function_exists( 'insightweb_conn_blocked' ) && insightweb_conn_blocked( 'psi' ) );
}

/** Start this week's queue: every key page, mobile and desktop. */
function insightweb_si_psi_start(): void {
	insightweb_si_run_guard( 'psi', 'insightweb_si_psi_start_unguarded' );
}

/**
 * The job itself, run under the guard by insightweb_si_psi_start() (A23).
 */
function insightweb_si_psi_start_unguarded(): void {
	if ( get_option( 'insightweb_off' ) || ! insightweb_si_ready() || ( function_exists( 'insightweb_conn_blocked' ) && insightweb_conn_blocked( 'psi' ) ) ) {
		return;
	}
	$q = get_option( INSIGHTWEB_SI_PSI_QUEUE );
	if ( is_array( $q ) && ! empty( $q['todo'] ) && ( $q['d'] ?? '' ) >= wp_date( 'Y-m-d', time() - DAY_IN_SECONDS ) ) {
		insightweb_si_psi_step(); // A run is still in progress: carry on with it instead of starting over.
		return;
	}
	$todo = array();
	foreach ( insightweb_si_psi_pages() as $path ) {
		$todo[] = array( $path, 'mobile' );
		$todo[] = array( $path, 'desktop' );
	}
	update_option(
		INSIGHTWEB_SI_PSI_QUEUE,
		array(
			'd'      => wp_date( 'Y-m-d' ),
			'todo'   => $todo,
			'done'   => 0,
			'errors' => array(),
		),
		false
	);
	insightweb_si_run_start( 'psi' );
	insightweb_si_psi_step();
}

/**
 * Work through the queue for up to INSIGHTWEB_SI_PSI_BUDGET seconds; schedule the next step when calls are left.
 *
 * @return array The queue as it stands.
 */
function insightweb_si_psi_step(): array {
	$q = get_option( INSIGHTWEB_SI_PSI_QUEUE );
	if ( ! is_array( $q ) || empty( $q['todo'] ) || get_option( 'insightweb_off' ) || ! insightweb_si_ready() || ( function_exists( 'insightweb_conn_blocked' ) && insightweb_conn_blocked( 'psi' ) ) ) {
		return is_array( $q ) ? $q : array();
	}
	// The next step is booked before any call (25 Oct 2026): a step the host's time limit cuts off mid-call never reached
	// the booking after the loop, so the queue stopped until someone pressed Start PageSpeed again. The call it was making
	// is still in the saved queue and is tried again.
	if ( ! wp_next_scheduled( INSIGHTWEB_SI_PSI_MORE ) ) {
		wp_schedule_single_event( time() + 5 * MINUTE_IN_SECONDS, INSIGHTWEB_SI_PSI_MORE );
	}
	$start = microtime( true );
	while ( $q['todo'] && microtime( true ) - $start < INSIGHTWEB_SI_PSI_BUDGET ) {
		list( $path, $strategy ) = $q['todo'][0];
		$key                     = $path . ' (' . $strategy . ')';
		// The call is saved as "doing" before it runs. A step that starts and finds the same call still "doing" means the last
		// try was cut off by the host: count the tries, and skip the call once it has been cut off INSIGHTWEB_SI_PSI_TRIES times.
		$tries = ( ( $q['doing'] ?? '' ) === $key ) ? (int) ( $q['tries'] ?? 0 ) + 1 : 1;
		if ( $tries > INSIGHTWEB_SI_PSI_TRIES ) {
			array_shift( $q['todo'] );
			$q['errors'][] = $key . ': cut off by the host time limit on every try; skipped';
			$q['doing']    = '';
			$q['tries']    = 0;
			update_option( INSIGHTWEB_SI_PSI_QUEUE, $q, false );
			continue;
		}
		$q['doing'] = $key;
		$q['tries'] = $tries;
		update_option( INSIGHTWEB_SI_PSI_QUEUE, $q, false ); // Saved before the call, so a cut-off try is counted on the next step.
		array_shift( $q['todo'] );
		$how  = '';
		$opps = array();
		$fig  = insightweb_si_psi_call( $path, $strategy, $how, $opps );
		if ( is_wp_error( $fig ) ) {
			$q['errors'][] = $path . ' (' . $strategy . '): ' . $fig->get_error_message();
		} else {
			foreach ( $fig as $metric => $value ) {
				if ( null !== $value && ( '/' === $path || 0 !== strpos( $metric, 'site-' ) ) ) { // The site's figures once, on the home page row.
					insightweb_si_obs_put( 0, $path, 'psi', $metric . '-' . $strategy, 'day', $q['d'], array( 'value' => (float) $value ) );
				}
			}
			if ( 'mobile' === $strategy ) {
				insightweb_si_obs_put( 0, $path, 'psi', 'flag', 'day', $q['d'], array( 'value' => $fig['score'] < INSIGHTWEB_SI_PSI_FLAG ? 1.0 : 0.0 ) );
			}
			if ( $opps ) {
				insightweb_psi_store_opportunities( $path, $strategy, (string) $q['d'], $opps );
			}
			if ( function_exists( 'insightweb_psi_record_audit' ) ) {
				insightweb_psi_record_audit( $path, $strategy, (string) $q['d'], $fig );
			}
			++$q['done'];
			$q['by'] = insightweb_si_psi_note_by( (array) ( $q['by'] ?? array() ), $how );
		}
		$q['doing'] = '';
		$q['tries'] = 0;
		update_option( INSIGHTWEB_SI_PSI_QUEUE, $q, false ); // Saved after each call, so a run cut short loses nothing.
	}
	if ( $q['todo'] ) {
		insightweb_si_run_beat( 'psi' );
		return $q; // The next step is already booked (above).
	}
	wp_clear_scheduled_hook( INSIGHTWEB_SI_PSI_MORE ); // Done: no further step.
	// Finished: good when at least one call worked; every error is listed either way.
	if ( $q['done'] ) {
		insightweb_si_run_ok(
			'psi',
			array(
				'rows'   => $q['done'], // calls that worked (each call stores a figure set, not one row)
				'by'     => (array) ( $q['by'] ?? array() ), // calls per path that answered: site_kit, key, keyless
				'up_to'  => $q['d'],
				'errors' => array_slice( $q['errors'], 0, 10 ),
			)
		);
	} else {
		/* translators: %s: first error. */
		insightweb_si_run_fail( 'psi', sprintf( __( 'No PageSpeed call worked: %s', 'insightweb' ), (string) ( $q['errors'][0] ?? '' ) ) );
	}
	return $q;
}
add_action( INSIGHTWEB_SI_PSI_CRON, 'insightweb_si_psi_start' );
add_action( INSIGHTWEB_SI_PSI_MORE, 'insightweb_si_psi_step' );

/**
 * Extract top actionable Lighthouse diagnostic opportunities from a PageSpeed payload (Section 9.30 IW-03). Pure.
 * Keeps only compact fields (id, title, score, display_value, savings_ms) sorted by savings descending.
 *
 * @param array<string,mixed> $lighthouse Decoded lighthouseResult object.
 * @param int                 $limit      Max opportunities to keep (default 5).
 * @return array<int,array{id:string,title:string,score:float|null,display_value:string,savings_ms:float}>
 */
function insightweb_psi_extract_opportunities( array $lighthouse, int $limit = 5 ): array {
	$audits = (array) ( $lighthouse['audits'] ?? array() );
	$items  = array();
	foreach ( $audits as $id => $audit ) {
		if ( ! is_array( $audit ) ) {
			continue;
		}
		$type    = (string) ( $audit['details']['type'] ?? '' );
		$savings = isset( $audit['details']['overallSavingsMs'] ) && is_numeric( $audit['details']['overallSavingsMs'] )
			? (float) $audit['details']['overallSavingsMs']
			: 0.0;
		$score   = isset( $audit['score'] ) && is_numeric( $audit['score'] ) ? (float) $audit['score'] : null;
		if ( 'opportunity' !== $type || ( $savings <= 0 && ( null === $score || $score >= 0.9 ) ) ) {
			continue;
		}
		$items[] = array(
			'id'            => (string) $id,
			'title'         => (string) ( $audit['title'] ?? $id ),
			'score'         => $score,
			'display_value' => (string) ( $audit['displayValue'] ?? '' ),
			'savings_ms'    => round( $savings, 1 ),
		);
	}
	usort(
		$items,
		static fn( array $a, array $b ): int => $b['savings_ms'] <=> $a['savings_ms']
	);
	return array_slice( $items, 0, max( 0, $limit ) );
}

const INSIGHTWEB_SI_PSI_OPPS_OPT = 'insightweb_psi_opps';

/**
 * Persist compact Lighthouse opportunities per page and strategy (non-autoloaded, capped at 100).
 *
 * @param string $path     Site path.
 * @param string $strategy mobile or desktop.
 * @param string $day      Snapshot date (Y-m-d).
 * @param array  $opps     Output of insightweb_psi_extract_opportunities().
 */
function insightweb_psi_store_opportunities( string $path, string $strategy, string $day, array $opps ): bool {
	$all = get_option( INSIGHTWEB_SI_PSI_OPPS_OPT, array() );
	if ( ! is_array( $all ) ) {
		$all = array();
	}
	$key         = $path . '|' . $strategy;
	$all[ $key ] = array(
		'path'     => $path,
		'strategy' => $strategy,
		'day'      => $day,
		'items'    => array_slice( array_values( $opps ), 0, 5 ),
	);
	if ( count( $all ) > 100 ) {
		$all = array_slice( $all, -100, null, true );
	}
	return (bool) update_option( INSIGHTWEB_SI_PSI_OPPS_OPT, $all, false );
}

/**
 * Read-only count of PageSpeed rows already stored/summed in obs (Section 14.3 row 11).
 *
 * @return array{total:int,day:int,month:int,pages:int,flags:int}
 */
function insightweb_si_psi_summed_counts(): array {
	global $wpdb;
	if ( ! isset( $wpdb ) || ! function_exists( 'insightweb_si_table' ) ) {
		return array( 'total' => 0, 'day' => 0, 'month' => 0, 'pages' => 0, 'flags' => 0 );
	}
	$t = insightweb_si_table( 'obs' );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- read-only count from plugin's own obs table.
	$rows = (array) $wpdb->get_results(
		$wpdb->prepare(
			"SELECT period, metric, COUNT(*) AS c, COUNT(DISTINCT page) AS p FROM %i WHERE src = 'psi' GROUP BY period, metric",
			$t
		),
		ARRAY_A
	);
	$out = array( 'total' => 0, 'day' => 0, 'month' => 0, 'pages' => 0, 'flags' => 0 );
	foreach ( $rows as $r ) {
		$c            = (int) ( $r['c'] ?? 0 );
		$out['total'] += $c;
		$period       = (string) ( $r['period'] ?? '' );
		if ( 'day' === $period ) {
			$out['day'] += $c;
		} elseif ( 'month' === $period ) {
			$out['month'] += $c;
		}
		if ( 'flag' === (string) ( $r['metric'] ?? '' ) ) {
			$out['flags'] += $c;
		}
		$out['pages'] = max( $out['pages'], (int) ( $r['p'] ?? 0 ) );
	}
	return $out;
}
