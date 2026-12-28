<?php
/**
 * Unit test for JSON table export helpers and Google Trends 12-hour refresh cadence.
 *
 * Usage: php plugins/insightweb/tests/table-export-json-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- CLI test with minimal WordPress stubs.
define( 'ABSPATH', '/' );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'WEEK_IN_SECONDS', 604800 );

function __( $s ) { return $s; }
function sanitize_text_field( $s ) { return trim( (string) $s ); }
function wp_json_encode( $data, $flags = 0 ) { return json_encode( $data, $flags ); }

require_once dirname( __DIR__ ) . '/includes/functions/table-export.php';

$fails = 0;
function check_eq( $expected, $actual, string $label ): void {
	global $fails;
	if ( $expected === $actual ) {
		echo "ok   $label\n";
	} else {
		echo "FAIL $label (expected " . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . ")\n";
		++$fails;
	}
}

$cols = array( 'kw' => 'Keyword', 'clicks' => 'Clicks' );
$rows = array(
	array( 'kw' => 'wugweb design', 'clicks' => '42' ),
	array( 'kw' => 'seo audit', 'clicks' => '17' ),
);
$json = insightweb_table_json( $cols, $rows, fn( $r, $k ) => (string) $r[ $k ] );
$dec  = json_decode( $json, true );
check_eq( true, is_array( $dec ) && 2 === count( $dec ), 'json export produces array of 2 objects' );
check_eq( 'wugweb design', $dec[0]['Keyword'] ?? '', 'json export preserves column label key' );
check_eq( '17', $dec[1]['Clicks'] ?? '', 'json export preserves cell values' );
check_eq( 'insightweb-keywords-2026-12-27.json', insightweb_table_json_name( 'keywords', '2026-12-27' ), 'json export filename format' );

// Verify Trends RSS 12-hour cadence in source.
$rising_src = (string) file_get_contents( dirname( __DIR__ ) . '/includes/functions/rising.php' );
$trends_src = (string) file_get_contents( dirname( __DIR__ ) . '/includes/integrations/trends.php' );
check_eq( true, 1 === preg_match( "/'trends_rss'\\s*=>\\s*array\\(.*?'every'\\s*=>\\s*12\\s*\\*\\s*HOUR_IN_SECONDS/s", $rising_src ), 'trends_rss interval is 12 * HOUR_IN_SECONDS' );
check_eq( true, false !== strpos( $trends_src, "'twicedaily'" ), 'trends cron schedules twicedaily' );
check_eq( true, false !== strpos( $trends_src, 'function insightweb_si_trends_refresh_now' ), 'on-action trends refresh helper exists' );
check_eq( true, false !== strpos( $trends_src, 'insightweb_si_brightdata_interest_run' ), 'on-action trends refresh supports Bright Data fallback' );

// Verify CLI calls real reader functions and exports real keyword columns (no hardcoded zeros).
$cli_src = (string) file_get_contents( dirname( __DIR__ ) . '/includes/cli/cli.php' );
check_eq( true, false !== strpos( $cli_src, 'insightweb_amplitude_run( $dry )' ) && false === strpos( $cli_src, 'insightweb_amplitude_read_run' ), 'CLI fetch amplitude calls real insightweb_amplitude_run( $dry )' );
check_eq( true, false !== strpos( $cli_src, 'insightweb_seranking_run( $dry )' ) && false === strpos( $cli_src, 'insightweb_seranking_weekly_run' ), 'CLI fetch seranking calls real insightweb_seranking_run( $dry )' );
check_eq( true, false !== strpos( $cli_src, 'SELECT label, priority, status, clicks28, impr28, live_pos' ) && false === strpos( $cli_src, '0 AS clicks' ), 'CLI export keywords reads real stored columns' );

echo $fails ? "$fails failed\n" : "all ok\n";
exit( $fails ? 1 : 0 );
