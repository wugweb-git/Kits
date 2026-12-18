<?php
/**
 * Bing keyword volumes (includes/integrations/bing-crawl.php): the monthly run has a time budget and starts each month
 * where the last one stopped, so keywords near the end of the list are not left out (audit A18: 60 calls of up to 20 s
 * each, no budget).
 *
 * Plain PHP with stand-ins for WordPress.
 *
 * Usage: php plugins/insightweb/tests/bing-kw-budget-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
const DAY_IN_SECONDS  = 86400;
const WEEK_IN_SECONDS = 604800;
function add_filter() {}
function add_action() {}
function __( $s ) { return $s; }
require_once dirname( __DIR__ ) . '/includes/integrations/bing-crawl.php';

$fail = 0;
$t    = function ( bool $ok, string $what ) use ( &$fail ): void {
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n";
	if ( ! $ok ) {
		++$fail;
	}
};

$t( array( 0, 1, 2, 3, 4 ) === insightweb_si_bing_kw_order( 5, 0 ), 'order: from the top when no run has stopped yet' );
$t( array( 3, 4, 0, 1, 2 ) === insightweb_si_bing_kw_order( 5, 3 ), 'order: starts where the last run stopped and wraps round' );
$t( array( 2, 3, 4, 0, 1 ) === insightweb_si_bing_kw_order( 5, 7 ), 'order: an offset past the end starts at offset mod count' );
$t( array() === insightweb_si_bing_kw_order( 0, 3 ), 'order: no keywords, no calls' );
$t( array( 0, 1, 2 ) === insightweb_si_bing_kw_order( 3, 3 ), 'order: an offset equal to the count starts at the top' );
$t( 0 === insightweb_si_bing_kw_next_offset( 5, 3, 2 ), 'next start: after the last two of five from 3 comes 0' );
$t( 5 === insightweb_si_bing_kw_next_offset( 60, 50, 15 ), 'next start: 15 keywords from 50 of 60 stops at 5' );
$t( 0 === insightweb_si_bing_kw_next_offset( 0, 0, 0 ), 'next start: no keywords stays at 0' );
$t( defined( 'INSIGHTWEB_SI_BING_KW_BUDGET' ) && INSIGHTWEB_SI_BING_KW_BUDGET >= 20 && INSIGHTWEB_SI_BING_KW_BUDGET <= 120, 'budget: a run stops starting new calls after a bounded time' );

// Follow-up steps (audit A18, owner list): a run the budget cut short books a step 5 minutes later from the saved offset,
// until the month's list is covered; no second pass in the same month. The clock is injected.
$t( insightweb_si_bing_kw_over_budget( 0.0, 49.9, 50 ) === false, 'budget clock: 49.9 s of a 50 s budget is not over' );
$t( insightweb_si_bing_kw_over_budget( 0.0, 50.5, 50 ) === true, 'budget clock: 50.5 s is over' );
$t( insightweb_si_bing_kw_over_budget( 100.0, 149.0, 50 ) === false, 'budget clock: measured from the start, not from zero' );
$t( insightweb_si_bing_kw_pass( array( 'month' => '2026-11', 'reached' => 40 ), '2026-12' ) === array( 'month' => '2026-12', 'reached' => 0 ), 'pass: a new month starts a new pass' );
$t( insightweb_si_bing_kw_pass( array( 'month' => '2026-12', 'reached' => 40 ), '2026-12' ) === array( 'month' => '2026-12', 'reached' => 40 ), 'pass: the same month keeps its count' );
$t( insightweb_si_bing_kw_more_left( 60, 40 ) === true, 'follow-up: 40 of 60 covered, more is left' );
$t( insightweb_si_bing_kw_more_left( 60, 60 ) === false, 'follow-up: the whole list covered, no more this month' );
$t( insightweb_si_bing_kw_more_left( 0, 0 ) === false, 'follow-up: an empty list has nothing left' );
$t( defined( 'INSIGHTWEB_SI_BING_KW_STEP' ) && 5 * 60 === INSIGHTWEB_SI_BING_KW_STEP, 'follow-up: a step is booked 5 minutes later' );
$t( defined( 'INSIGHTWEB_SI_BING_KW_MORE' ) && 'insightweb_bing_kw_more' === INSIGHTWEB_SI_BING_KW_MORE, 'follow-up: its own hook' );
$src = (string) file_get_contents( dirname( __DIR__ ) . '/includes/integrations/bing-crawl.php' );
$t( (bool) preg_match( '/add_filter\(\s*.insightweb_si_cron_hooks.*INSIGHTWEB_SI_BING_KW_MORE/s', $src ), 'follow-up: the hook is in insightweb_si_cron_hooks' );
$t( (bool) preg_match( '/add_action\(\s*INSIGHTWEB_SI_BING_KW_MORE/', $src ), 'follow-up: the hook runs the keyword run' );
$t( substr_count( $src, 'catch ( Throwable' ) >= 1 && (bool) preg_match( '/foreach \( insightweb_si_bing_kw_order.*?try \{.*?insightweb_si_bing_call.*?\} catch \( Throwable/s', $src ), 'each keyword call sits in a try/catch' );
$u = (string) file_get_contents( dirname( __DIR__ ) . '/includes/core/site-cleanup.php' ); // the clean-up moved here from uninstall.php.
$t( false !== strpos( $u, "'insightweb_bing_kw_more'" ), 'uninstall: the follow-up hook is unscheduled' );
$t( false !== strpos( $u, "delete_option( 'insightweb_bing_kw_pass' )" ), 'uninstall: the pass option is deleted' );
$t( false !== strpos( $u, "delete_option( 'insightweb_bing_kw_next' )" ), 'uninstall: the next-start option is deleted' );

$t( false === strpos( $src, '$cut = false' ) && false === strpos( $src, '$cut = true' ), 'the 12-week cut-off date is not overwritten by the budget flag' );

echo $fail ? "$fail failed\n" : "All passed\n";
exit( $fail ? 1 : 0 );
