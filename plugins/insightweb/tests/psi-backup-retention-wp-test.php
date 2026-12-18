<?php
/**
 * The PageSpeed repair's copies (psi_backup) are pruned by the daily retention step (insightweb_si_rollup), not only
 * inside a repair run: once the repair is done, nothing else would remove them.
 *
 * RUN ON A THROWAWAY INSTALL ONLY: wp eval-file plugins/insightweb/tests/psi-backup-retention-wp-test.php
 *
 * @package insightweb
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput, WordPress.DB, PluginCheck.Security.DirectDB -- a command-line test runner.

if ( ! defined( 'ABSPATH' ) || ! function_exists( 'add_filter' ) ) {
	fwrite( STDERR, "Run with wp eval-file, on a throwaway install.\n" );
	exit( 1 );
}
$dir = defined( 'INSIGHTWEB_DIR' ) ? INSIGHTWEB_DIR : dirname( __DIR__ ) . '/';
require_once $dir . 'includes/db/schema.php';
require_once $dir . 'includes/db/psi-repair.php';
require_once $dir . 'includes/db/retention.php';

$fail = 0;
$ok   = function ( $cond, $name ) use ( &$fail ) {
	echo ( $cond ? 'ok   ' : 'FAIL ' ) . $name . "\n";
	if ( ! $cond ) {
		++$fail;
	}
};
global $wpdb;
insightweb_si_install();
$b = insightweb_si_table( 'psi_backup' );
$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', $b ) );

foreach ( array( 'OLD91' => 91, 'OLD89' => 89 ) as $run => $days ) {
	$wpdb->query( $wpdb->prepare(
		"INSERT INTO %i (run_id, backed_at, change_kind, obs_id, kw_id, page, page_key, src, metric, period, d, value, txt, fetched) VALUES (%s, %s, 'recompute', 1, 0, '/a/', 'ka', 'psi', 'field-lcp-mobile', 'month', '2026-09-01', 1, '', '2026-12-01 00:00:00')",
		$b,
		$run,
		gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS )
	) );
}

insightweb_si_rollup( false );

$ok( 0 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE run_id = %s', $b, 'OLD91' ) ), 'the daily retention step prunes a copy 91 days old' );
$ok( 1 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE run_id = %s', $b, 'OLD89' ) ), 'the daily retention step keeps a copy 89 days old' );

echo $fail ? "$fail failed\n" : "All passed\n";
exit( $fail ? 1 : 0 );
