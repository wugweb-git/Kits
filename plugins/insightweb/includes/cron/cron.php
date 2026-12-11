<?php
/**
 * Schedule (plan §6, site time): the daily run at 07:10 (after the Search demand refresh at 07:00) and the rollup at 23:30.
 * Each step records its own result in the run log, so one failure never hides the others.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const INSIGHTWEB_SI_CRON_DAILY          = 'insightweb_daily';
const INSIGHTWEB_SI_CRON_ROLLUP         = 'insightweb_rollup';
const INSIGHTWEB_CRON_TELEMETRY = 'insightweb_daily_telemetry_cron';

/**
 * The daily run: tables, the one-time seed, Search Console, roles, then the calculation. Skipped while the owner has
 * switched Search Insights off by deleting its data, unless started by hand.
 *
 * @param bool $by_hand Started from Settings or WP-CLI: switches Search Insights on again.
 */
function insightweb_si_daily( bool $by_hand = false ): array {
	return insightweb_si_run_guard( 'gsc', 'insightweb_si_daily_unguarded', $by_hand );
}

/**
 * The job itself, run under the guard by insightweb_si_daily() (A23).
 */
function insightweb_si_daily_unguarded( bool $by_hand = false ): array {
	if ( get_option( 'insightweb_off' ) ) {
		if ( ! $by_hand ) {
			return array( 'off' => true );
		}
		delete_option( 'insightweb_off' );
	}
	insightweb_si_install();
	insightweb_si_ga4_rekey_step( 5, 500 ); // the GA4 day rows keyed in the writer's form, a few thousand at a time (observation 14)
	if ( ! function_exists( 'insightweb_conn_blocked' ) || ! insightweb_conn_blocked( 'gsc' ) ) {
		insightweb_si_run_start( 'gsc' );
	}
	$out        = array( 'seed' => insightweb_si_seed() );
	$gsc        = insightweb_si_gsc_run();
	$out['gsc'] = $gsc;
	// Roles, the calculation and topics are one entry in the run log ("Keyword roles"): its Detail shows the seed's
	// problem, the role counts, the priorities worked out and any write that failed.
	insightweb_si_run_start( 'roles' );
	$errors = array();
	$failed = array(); // Step => message, for each step that threw (A24): the run log then shows the run failed, naming them.
	try {
		$out['roles'] = insightweb_si_sync_roles();
	} catch ( Throwable $e ) {
		$failed['roles'] = $e->getMessage();
		$out['roles']    = array();
	}
	try {
		$out['compute'] = insightweb_si_compute();
	} catch ( Throwable $e ) {
		$failed['priorities'] = $e->getMessage();
		$errors[]             = __( 'Priorities could not be worked out: ', 'insightweb' ) . $e->getMessage();
	}
	try {
		$out['topics'] = insightweb_si_sync_topics(); // After the calculation: it reads the page Google shows most.
	} catch ( Throwable $e ) {
		$failed['topics'] = $e->getMessage();
		$errors[]         = __( 'Topics could not be updated: ', 'insightweb' ) . $e->getMessage();
	}
	$info           = $out['roles'];
	$info['errors'] = array_merge( $errors, (array) ( $info['errors'] ?? array() ), (array) ( $out['compute']['errors'] ?? array() ) );
	foreach ( array( 'P1', 'P2', 'P3', 'P4' ) as $p ) {
		$info['prio'][ $p ] = (int) ( $out['compute'][ $p ] ?? 0 );
	}
	$failed_text = insightweb_si_daily_failure_text( $failed );
	if ( '' !== $failed_text ) {
		insightweb_si_run_fail( 'roles', $failed_text ); // the other steps above still ran; the failed ones are named here
	} else {
		insightweb_si_run_ok( 'roles', $info );
	}
	return $out;
}
/**
 * The daily run: Search Console sync and metric compute, then a fresh count of the Overview figures. It is the one daily
 * update; the separate telemetry event that ran the same work again at 07:10 is no longer booked (1 Dec 2026).
 */
function insightweb_daily_telemetry_refresh(): array {
	if ( get_option( 'insightweb_off' ) ) {
		return array( 'off' => true );
	}
	$res = insightweb_si_daily();
	if ( function_exists( 'insightweb_dash_request' ) ) {
		insightweb_dash_request();
	}
	return $res;
}
add_action( INSIGHTWEB_SI_CRON_DAILY, 'insightweb_daily_telemetry_refresh' );

/** The nightly rollup, with its result in the run log. */
function insightweb_si_rollup_cron(): void {
	insightweb_si_run_guard( 'rollup', 'insightweb_si_rollup_cron_unguarded' );
}

/**
 * The job itself, run under the guard by insightweb_si_rollup_cron() (A23).
 */
function insightweb_si_rollup_cron_unguarded(): void {
	if ( ! insightweb_si_ready() ) {
		return;
	}
	insightweb_si_run_start( 'rollup' );
	try {
		$result = insightweb_si_rollup();
		if ( ! empty( $result['error'] ) ) {
			insightweb_si_run_fail( 'rollup', $result['error'] );
		} else {
			insightweb_si_run_ok( 'rollup', $result );
		}
	} catch ( Throwable $e ) {
		insightweb_si_run_fail( 'rollup', $e->getMessage() );
	}
}
add_action( INSIGHTWEB_SI_CRON_ROLLUP, 'insightweb_si_rollup_cron' );

add_action(
	'init',
	function () {
		if ( get_option( 'insightweb_off' ) ) {
			return; // Switched off by Delete data.
		}
		$tz = wp_timezone();
		if ( ! wp_next_scheduled( INSIGHTWEB_SI_CRON_DAILY ) ) {
			wp_schedule_event( ( new DateTimeImmutable( 'tomorrow 07:10', $tz ) )->getTimestamp(), 'daily', INSIGHTWEB_SI_CRON_DAILY );
		}
		if ( ! wp_next_scheduled( INSIGHTWEB_SI_CRON_ROLLUP ) ) {
			wp_schedule_event( ( new DateTimeImmutable( 'today 23:30', $tz ) )->getTimestamp(), 'daily', INSIGHTWEB_SI_CRON_ROLLUP );
		}
		if ( wp_next_scheduled( INSIGHTWEB_CRON_TELEMETRY ) ) {
			wp_clear_scheduled_hook( INSIGHTWEB_CRON_TELEMETRY ); // booked by earlier versions: it ran the daily update a second time
		}
	}
);
