<?php
/**
 * The Clarity export has one later try (owner, 31 Oct 2026): a run that fails (a timed-out call, a refusal) books one
 * single event 3 hours later, once a day, so a slow answer does not cost the whole day. PENDING.md said "the Clarity
 * export has no retry"; the code has had it since 29 Nov, with no test. This test runs the real run path on a throwaway
 * install with the call answered by a timeout, and reads what is booked. No network, no real token.
 *
 * Usage: wp eval-file plugins/insightweb/tests/clarity-retry-wp-test.php   (a throwaway install, InsightWeb active)
 *
 * @package insightweb
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput, WordPress.DB, PluginCheck.Security.DirectDB -- a command-line test runner.

if ( ! defined( 'ABSPATH' ) || ! function_exists( 'insightweb_si_clarity_run' ) ) {
	fwrite( STDOUT, "FAIL setup: run with wp eval-file, on a throwaway install with InsightWeb active.\n" );
	exit( 1 );
}

$fail = 0;
$ok   = function ( $cond, $name ) use ( &$fail ) {
	echo ( $cond ? 'ok   ' : 'FAIL ' ) . $name . "\n";
	if ( ! $cond ) {
		++$fail;
	}
};

// A made-up token, held by a constant (wp-config.php wins over the saved keys), so the run is on.
defined( 'INSIGHTWEB_CLARITY_TOKEN' ) || define( 'INSIGHTWEB_CLARITY_TOKEN', 'test-token-not-real' );
delete_option( 'insightweb_off' );
delete_option( 'insightweb_clarity_retried' );
delete_option( 'insightweb_clarity_calls' );
wp_clear_scheduled_hook( INSIGHTWEB_SI_CLARITY_RETRY );
$ok( insightweb_si_clarity_on(), 'Clarity is on with the made-up token' );
$ok( false !== has_action( INSIGHTWEB_SI_CLARITY_RETRY ), 'the retry event has a handler' );

// Every call times out: no network is touched.
$hits = 0;
add_filter(
	'pre_http_request',
	function ( $pre, $args, $url ) use ( &$hits ) {
		if ( false !== strpos( $url, 'clarity' ) ) {
			++$hits;
			return new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out after 60001 milliseconds' );
		}
		return $pre;
	},
	10,
	3
);

$t0  = time();
$rep = insightweb_si_clarity_run();
$ok( 1 === $hits && '' !== (string) ( $rep['error'] ?? '' ), 'a timed-out call fails the run with the reason (one call made, ' . $hits . ')' );
$when = wp_next_scheduled( INSIGHTWEB_SI_CLARITY_RETRY );
$ok( false !== $when && $when >= $t0 + 3 * HOUR_IN_SECONDS - 5 && $when <= time() + 3 * HOUR_IN_SECONDS + 5, 'the failed run books one retry 3 hours later' );
$ok( get_option( 'insightweb_clarity_retried' ) === wp_date( 'Y-m-d' ), 'the day is marked as retried' );
$runs = insightweb_si_runs();
$ok( ! empty( $runs['clarity'] ) && empty( $runs['clarity']['ok'] ), 'the run log records the failure' );

// The retry itself fails the same day: no second retry.
wp_clear_scheduled_hook( INSIGHTWEB_SI_CLARITY_RETRY );
insightweb_si_clarity_run();
$ok( false === wp_next_scheduled( INSIGHTWEB_SI_CLARITY_RETRY ), 'a second failure the same day books no further retry (once a day)' );

// A new day books one again.
update_option( 'insightweb_clarity_retried', gmdate( 'Y-m-d', time() - 2 * DAY_IN_SECONDS ), false );
insightweb_si_clarity_run();
$ok( false !== wp_next_scheduled( INSIGHTWEB_SI_CLARITY_RETRY ), 'the next day books a retry again' );

// Clarity's 401 and 403 wording: 403 means Clarity rejected the token, not that it has the wrong kind.
remove_all_filters( 'pre_http_request' );
$answer = 403;
add_filter(
	'pre_http_request',
	function ( $pre, $args, $url ) use ( &$answer ) {
		return false !== strpos( $url, 'clarity' ) ? array( 'response' => array( 'code' => $answer, 'message' => '' ), 'body' => '', 'headers' => array(), 'cookies' => array() ) : $pre;
	},
	10,
	3
);
delete_option( 'insightweb_clarity_calls' );
foreach ( array( 403, 401 ) as $answer ) {
	delete_option( 'insightweb_clarity_calls' );
	$e1 = insightweb_si_clarity_call( array( 'Device' ) );
	$e2 = insightweb_key_test_clarity( 'made-up-token' );
	foreach ( array( 'the run' => $e1, 'the Check button' => $e2 ) as $who => $e ) {
		$m = is_wp_error( $e ) ? $e->get_error_message() : '';
		$ok( false !== strpos( $m, (string) $answer ), "{$who} names the {$answer}" );
		$ok( false !== stripos( $m, 'rejected' ) && false !== strpos( $m, 'deleted or regenerated' ) && false !== strpos( $m, 'Data Export' ) && false !== strpos( $m, 'Settings → Connections' ), "{$who}: {$answer} says Clarity rejected the token, that deleting or regenerating stops it, and where to make a new one (" . $m . ')' );
		if ( 403 === $answer ) {
			$ok( false === strpos( $m, 'not allowed to export' ) && false !== stripos( $m, 'project ID' ), "{$who}: the 403 keeps the project-ID hint only as a second possibility" );
		}
	}
}

wp_clear_scheduled_hook( INSIGHTWEB_SI_CLARITY_RETRY );
delete_option( 'insightweb_clarity_retried' );
delete_option( 'insightweb_clarity_calls' );
echo $fail ? "clarity-retry: FAIL={$fail}\n" : "clarity-retry: all ok\n";
exit( $fail ? 1 : 0 );
