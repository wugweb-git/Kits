<?php
/**
 * The daily recommendations job: stores one attempt for today's run, then brings held issues back on their review date
 * and runs the check. It runs on the daily schedule after the calculation (priority 25), and by hand with WP-CLI
 * (wp insightweb rec-run). Screens never run it: they read the store.
 *
 * An attempt is complete when every source the rules need is ok and fresh, partial when Search Console is but some
 * other source is not, and failed otherwise (insightweb_rec_attempt_status()). Complete and partial attempts are
 * accepted and judged per rule (insightweb_rec_rule_eval()): an issue whose rule could not be judged is flagged, never
 * expired; one the per-rule quota (filter insightweb_rec_per_rule, default 100) left out of the list is kept as it is,
 * by its id (insightweb_rec_daily_list()). A failed attempt
 * is kept but not accepted, and it flags, never expires, the issues it did not find.
 *
 * Safe to run twice: once a run has an accepted attempt, a second run stores nothing more. The review and the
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
	return insightweb_si_run_guard( 'recs', 'insightweb_rec_daily_unguarded', $by_hand );
}

/**
 * The job itself, run under the guard by insightweb_rec_daily() (A23).
 */
function insightweb_rec_daily_unguarded( bool $by_hand = false ): array {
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
			$states         = insightweb_rec_norm_states( $raw );
			$fresh          = insightweb_rec_daily_fresh_map( $raw );
			$status         = insightweb_rec_attempt_status( $states, $fresh, insightweb_rec_needed_sources() );
			$rule_eval      = insightweb_rec_rule_eval( $states, $fresh, insightweb_rec_registry() );
			// A quota per rule, so every rule gets a place in the stored list and none is cut by another's count.
			$per_rule       = max( 1, (int) apply_filters( 'insightweb_rec_per_rule', 100 ) );
			$list           = insightweb_rec_daily_list( $per_rule );
			$items          = $list['items'];
			$cut            = $list['cut'];
			$extra          = array(
				'why'      => insightweb_rec_source_why( insightweb_rec_needed_sources(), $states, $fresh ),
				'per_rule' => $per_rule,
			);
			$out['status']  = $status;
			$out['items']  = count( $items );
			$out['cut']     = $cut;
			$out['attempt'] = insightweb_rec_store_attempt( $run, $items, $status, $rv, $now, $rule_eval, $cut, $extra, $list['cut_ids'] );
		}
		// Every reopen of the run: the held issues whose review date came, and the decided ones a material change reopened (bug 14).
		$out['reopened'] = insightweb_rec_run_reviews( $now ) + insightweb_rec_count_material_reopens( $now );
		$out['checked']  = insightweb_rec_run_checks( $now, insightweb_rec_check_wait_days() );
		insightweb_si_run_ok( 'recs', $out );
	} catch ( Throwable $e ) {
		$out['error'] = $e->getMessage();
		insightweb_si_run_fail( 'recs', $e->getMessage() );
	}
	return $out;
}
add_action( 'insightweb_daily', 'insightweb_rec_daily', 25 );
