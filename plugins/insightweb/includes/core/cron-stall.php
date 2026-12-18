<?php
/**
 * Stalled scheduled jobs (owner decision (a), 11 Dec 2026): InsightWeb's daily, weekly and source jobs run on WordPress's
 * scheduler. When WP-Cron is switched off, or its request to the site is blocked, they stop and nothing says so. This file
 * finds jobs that are more than twice their interval late (single events: two hours) and says why, with the server cron
 * line that runs them. Site Health shows it; the run log records it under the key "cron".
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const INSIGHTWEB_SI_CRON_ONE_OFF_GRACE = 7200; // A single (not repeating) event counts as late after two hours.
const INSIGHTWEB_SI_CRON_CACHE         = 'insightweb_cron_stall'; // Transient: the last check, for admin pages.
const INSIGHTWEB_SI_CRON_CACHE_SECONDS = 300; // Five minutes: an admin request does not re-check the scheduler each time.

/**
 * The jobs that are overdue. Pure: the caller passes what WordPress knows, so tests need no WordPress.
 *
 * @param array<string, int|false> $next  Hook => next run time (false when not scheduled: not judged).
 * @param array<string, int>       $every Hook => repeat interval in seconds (0 for a single event).
 * @param int                      $now   Current time.
 * @return array<string, int> Hook => seconds late, for each overdue job.
 */
function insightweb_si_cron_overdue( array $next, array $every, int $now ): array {
	$late = array();
	foreach ( $next as $hook => $at ) {
		if ( ! $at ) {
			continue;
		}
		$gap   = (int) ( $every[ $hook ] ?? 0 );
		$limit = $gap > 0 ? 2 * $gap : INSIGHTWEB_SI_CRON_ONE_OFF_GRACE;
		if ( $now - (int) $at > $limit ) {
			$late[ $hook ] = $now - (int) $at;
		}
	}
	return $late;
}

/**
 * The names an overdue hook's jobs go by on the schedule screen (their label, else the run-log source's label, else the
 * job id), joined with commas. A hook with no job of ours falls back to the hook name. Text only.
 *
 * @param string $hook WordPress cron hook.
 * @return string
 */
function insightweb_si_cron_job_names( string $hook ): string {
	if ( ! function_exists( 'insightweb_jobs' ) ) {
		return $hook;
	}
	$names = array();
	foreach ( insightweb_jobs() as $job ) {
		if ( (string) ( $job['hook'] ?? '' ) !== $hook ) {
			continue;
		}
		$label = (string) ( $job['label'] ?? '' );
		if ( '' === $label && function_exists( 'insightweb_si_sources' ) ) {
			$label = (string) ( insightweb_si_sources()[ (string) ( $job['source'] ?? '' ) ]['label'] ?? '' );
		}
		$names[] = '' !== $label ? $label : (string) $job['id'];
	}
	return $names ? implode( ', ', $names ) : $hook;
}

/**
 * What to tell the owner. The cause depends on DISABLE_WP_CRON: when it is true, WP-Cron is switched off and nothing runs
 * it; otherwise the jobs are not run by WP-Cron's request to the site, which may be blocked (a broken loopback or a host
 * that refuses it). Either way the fix is the same server cron line.
 *
 * @param array<string, int> $late     Hook => seconds late (from insightweb_si_cron_overdue()).
 * @param bool               $disabled Whether DISABLE_WP_CRON is true.
 * @param string             $root     The WordPress folder, for the server cron line.
 * @return string
 */
function insightweb_si_cron_message( array $late, bool $disabled, string $root ): string {
	$cause = $disabled
		? __( 'WP-Cron is switched off and no server cron runs it.', 'insightweb' )
		: __( "Search Insights' scheduled jobs are not running (WP-Cron's request to the site may be blocked).", 'insightweb' );
	$parts = array();
	foreach ( $late as $hook => $sec ) {
		$parts[] = insightweb_si_cron_job_names( (string) $hook ) . ' (' . (int) round( $sec / 3600 ) . ' h late)';
	}
	return $cause . ' ' . sprintf(
		/* translators: 1: overdue jobs, 2: the WordPress folder. */
		__( 'Overdue: %1$s. Add this line to the server crontab: */5 * * * * cd %2$s && wp cron event run --due-now', 'insightweb' ),
		implode( ', ', $parts ),
		$root
	);
}

/**
 * The overdue InsightWeb jobs now, read from WordPress's scheduler.
 *
 * @param int $now The time to judge by (0 for now).
 * @return array<string, int> Hook => seconds late.
 */
function insightweb_si_cron_stall( int $now = 0 ): array {
	$next  = array();
	$every = array();
	$now   = $now > 0 ? $now : time();
	$sched = function_exists( 'wp_get_schedules' ) ? wp_get_schedules() : array();
	foreach ( insightweb_si_cron_hooks() as $hook ) {
		$next[ $hook ] = wp_next_scheduled( $hook );
		$recur         = wp_get_schedule( $hook );
		$every[ $hook ] = $recur && isset( $sched[ $recur ]['interval'] ) ? (int) $sched[ $recur ]['interval'] : 0;
	}
	return insightweb_si_cron_overdue( $next, $every, $now );
}

/**
 * Write the run-log entry for the check: closed as ok when nothing is late, else as failed with the message.
 *
 * @param array<string, int> $late     Hook => seconds late.
 * @param bool               $disabled Whether DISABLE_WP_CRON is true.
 */
function insightweb_si_cron_record( array $late, bool $disabled ): void {
	if ( ! $late ) {
		insightweb_si_run_ok( 'cron', array() );
		return;
	}
	insightweb_si_run_fail( 'cron', insightweb_si_cron_message( $late, $disabled, untrailingslashit( ABSPATH ) ) );
}

/**
 * The check as the admin screens see it: read from the scheduler at most every five minutes (a transient), and each fresh
 * read writes the run log's "cron" entry. Pure apart from the transient and the log, and the time is passed in for tests.
 *
 * @param int $now The time (0 for now).
 * @return array{late: array<string, int>, disabled: bool} What was late, and whether WP-Cron is switched off.
 */
function insightweb_si_cron_check( int $now = 0 ): array {
	$now    = $now > 0 ? $now : time();
	$cached = get_transient( INSIGHTWEB_SI_CRON_CACHE );
	if ( is_array( $cached ) && isset( $cached['late'], $cached['disabled'] ) ) {
		return array( 'late' => (array) $cached['late'], 'disabled' => (bool) $cached['disabled'] );
	}
	$late     = insightweb_si_cron_stall( $now );
	$disabled = defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON;
	set_transient( INSIGHTWEB_SI_CRON_CACHE, array( 'late' => $late, 'disabled' => $disabled ), INSIGHTWEB_SI_CRON_CACHE_SECONDS );
	insightweb_si_cron_record( $late, $disabled );
	return array( 'late' => $late, 'disabled' => $disabled );
}

/**
 * The notice above the Overview's daily jobs and the Connections list, for a user who can manage InsightWeb: the same
 * wording and server line as Site Health. Empty when nothing is late.
 *
 * @return string HTML.
 */
function insightweb_si_cron_notice_html( int $now = 0 ): string {
	if ( ! function_exists( 'current_user_can' ) || ! current_user_can( INSIGHTWEB_CAP ) ) {
		return '';
	}
	$check = insightweb_si_cron_check( $now );
	if ( ! $check['late'] ) {
		return '';
	}
	return '<div class="notice notice-warning inline"><p>' . esc_html( insightweb_si_cron_message( $check['late'], $check['disabled'], untrailingslashit( ABSPATH ) ) ) . '</p></div>';
}

/** Site Health test: are InsightWeb's scheduled jobs running? */
function insightweb_si_cron_health_test(): array {
	$late     = insightweb_si_cron_stall();
	$disabled = defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON;
	$ok       = ! $late;
	insightweb_si_cron_record( $late, $disabled );
	return array(
		'label'       => $ok ? __( 'Search Insights scheduled jobs are running', 'insightweb' ) : __( 'Search Insights scheduled jobs are not running', 'insightweb' ),
		'status'      => $ok ? 'good' : 'recommended',
		'badge'       => array(
			'label' => __( 'Search Insights', 'insightweb' ),
			'color' => $ok ? 'blue' : 'red',
		),
		'description' => '<p>' . esc_html( $ok ? __( 'Every scheduled job ran on time.', 'insightweb' ) : insightweb_si_cron_message( $late, $disabled, untrailingslashit( ABSPATH ) ) ) . '</p>',
		'test'        => 'insightweb_search_insights_cron',
	);
}

// The admin-side check: runs on admin requests by users who manage InsightWeb, so a stalled cron shows up on the screens
// and in the run log without anyone opening Site Health. Cached five minutes (insightweb_si_cron_check()).
add_action(
	'admin_init',
	function () {
		if ( current_user_can( INSIGHTWEB_CAP ) ) {
			insightweb_si_cron_check();
		}
	}
);

add_filter(
	'site_status_tests',
	function ( $tests ) {
		$tests['direct']['insightweb_search_insights_cron'] = array(
			'label' => __( 'Search Insights scheduled jobs run', 'insightweb' ),
			'test'  => 'insightweb_si_cron_health_test',
		);
		return $tests;
	}
);
