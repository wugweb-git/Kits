<?php
/**
 * The daily recommendations job: stores one attempt for today's run, then brings held issues back on their review date
 * and runs the 14-day check. It runs on the daily schedule after the calculation (priority 25), and by hand with WP-CLI
 * (wp insightweb rec-run). Screens never run it: they read the store.
 *
 * An attempt is complete only when every source the rules need is ok and fresh (insightweb_rec_attempt_status()); a
 * failed attempt is kept but not accepted, and it flags, never expires, the issues it did not find.
 *
 * Safe to run twice: once a run has an accepted complete attempt, a second run stores nothing more. The review and the
 * check act only on issues that are due, so a second pass finds nothing to change. The owner's decision, hold and review
 * date are never written by a run (see insightweb_rec_set_state() and insightweb_rec_accept()).
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The daily job: one attempt for the run, then reviews and checks. Returns what it did; the run log keeps the same. */
function insightweb_rec_daily( bool $by_hand = false ): array {
	if ( ! $by_hand && get_option( 'insightweb_off' ) ) {
		return array( 'off' => true );
	}
	if ( ! insightweb_rec_ensure() ) {
		return array( 'skipped' => 'records not ready' );
	}
	$now    = time();
	$rv     = insightweb_rec_rule_set_version();
	$window = insightweb_rec_window( insightweb_rec_today() );
	$run    = insightweb_rec_run_id( $rv, $window['to'] );
	$out    = array(
		'run'      => $run,
		'attempt'  => '',
		'status'   => '',
		'items'    => 0,
		'reopened' => 0,
		'checked'  => 0,
	);
	insightweb_si_run_start( 'recs' );
	try {
		if ( insightweb_rec_has_accepted( $run ) ) {
			$out['status']  = 'complete';
			$out['attempt'] = 'accepted';  // the run is already stored: nothing more to add today
		} else {
			$feeds          = insightweb_rec_feeds();
			$raw            = (array) apply_filters( 'insightweb_rec_source_states', (array) ( $feeds['source_states'] ?? array() ) );
			$status         = insightweb_rec_attempt_status( insightweb_rec_norm_states( $raw ), insightweb_rec_daily_fresh_map( $raw ), insightweb_rec_needed_sources() );
			$items          = insightweb_recommendations( 200 );
			$out['status']  = $status;
			$out['items']  = count( $items );
			$out['attempt'] = insightweb_rec_store_attempt( $run, $items, $status, $rv, $now );
		}
		$out['reopened'] = insightweb_rec_run_reviews( $now );
		$out['checked']  = insightweb_rec_run_checks( $now, insightweb_rec_check_days() );
		insightweb_si_run_ok( 'recs', $out );
	} catch ( Throwable $e ) {
		$out['error'] = $e->getMessage();
		insightweb_si_run_fail( 'recs', $e->getMessage() );
	}
	return $out;
}
add_action( 'insightweb_daily', 'insightweb_rec_daily', 25 );
