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
		: __( "Scheduled jobs are not running (WP-Cron's request to the site may be blocked).", 'insightweb' );
	$parts = array();
	foreach ( $late as $hook => $sec ) {
		$parts[] = $hook . ' (' . (int) round( $sec / 3600 ) . ' h late)';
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
 * @return array<string, int> Hook => seconds late.
 */
function insightweb_si_cron_stall(): array {
	$next  = array();
	$every = array();
	$now   = time();
	$sched = function_exists( 'wp_get_schedules' ) ? wp_get_schedules() : array();
	foreach ( insightweb_si_cron_hooks() as $hook ) {
		$next[ $hook ] = wp_next_scheduled( $hook );
		$recur         = wp_get_schedule( $hook );
		$every[ $hook ] = $recur && isset( $sched[ $recur ]['interval'] ) ? (int) $sched[ $recur ]['interval'] : 0;
	}
	return insightweb_si_cron_overdue( $next, $every, $now );
}

/** Site Health test: are InsightWeb's scheduled jobs running? */
function insightweb_si_cron_health_test(): array {
	$late     = insightweb_si_cron_stall();
	$disabled = defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON;
	$ok       = ! $late;
	if ( $ok ) {
		insightweb_si_run_ok( 'cron', array() );
	} else {
		$msg = insightweb_si_cron_message( $late, $disabled, untrailingslashit( ABSPATH ) );
		insightweb_si_run_fail( 'cron', $msg );
	}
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
