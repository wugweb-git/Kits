<?php
/**
 * The inside crawler check stops on its time budget after the pause, not before it: the 240-second check runs after each
 * pause, so a run cannot pass its budget by a pause and a request (audit nit 4). The clock is injected.
 *
 * Usage: php plugins/insightweb/tests/crawl-stop-clock-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
function __( $s ) { return $s; }
function add_action() {}
function add_filter() {}
const DAY_IN_SECONDS = 86400;
require_once dirname( __DIR__ ) . '/includes/integrations/crawl-check.php';

$fail = 0;
$t    = function ( bool $ok, string $what ) use ( &$fail ): void {
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n";
	if ( ! $ok ) {
		++$fail;
	}
};

$budget = INSIGHTWEB_SI_CRAWL_TIME;
$t( false === insightweb_si_crawl_over_time( 1000, 1000 + $budget ), 'clock: exactly the budget is not over' );
$t( true === insightweb_si_crawl_over_time( 1000, 1000 + $budget + 1 ), 'clock: one second past the budget is over' );
$t( false === insightweb_si_crawl_over_time( 1000, 1010 ), 'clock: early in the run is not over' );

$src   = (string) file_get_contents( dirname( __DIR__ ) . '/includes/integrations/crawl-check.php' );
$loop  = strpos( $src, 'if ( $checks ) {' );
$pause = strpos( $src, 'sleep( INSIGHTWEB_SI_CRAWL_PAUSE )', (int) $loop );
$stop  = strpos( $src, 'insightweb_si_crawl_over_time( $start, time() )', (int) $loop );
$t( false !== $pause && false !== $stop && $pause < $stop, 'order: the stop check comes after the pause, before the next request' );
$t( false === strpos( $src, "if ( time() - \$start > INSIGHTWEB_SI_CRAWL_TIME ) {" ), 'order: the old check before the pause is gone' );

echo $fail ? "$fail failed\n" : "All passed\n";
exit( $fail ? 1 : 0 );
