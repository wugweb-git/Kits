<?php
/**
 * Tests (no WordPress, no network) for the Bright Data pause (includes/integrations/brightdata.php, trends.php):
 *
 * 1. A Trends interest run where every answer is one series for several keywords (billed, nothing stored) pauses Bright
 *    Data for that source until it is next due, and the run's error says until when.
 * 2. While paused, the daily Trends event does not ask Bright Data for interest.
 * 3. A run that stored figures does not pause; a dry run does not pause.
 * 4. A passing key Test clears the pause.
 *
 * Usage: php plugins/insightweb/tests/brightdata-pause-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
const DAY_IN_SECONDS  = 86400;
const HOUR_IN_SECONDS = 3600;
const WEEK_IN_SECONDS = 604800;
class WP_Error {
	public $m;
	public function __construct( $c = '', $m = '' ) { $this->m = $m; }
	public function get_error_message() { return $this->m; }
}
function is_wp_error( $v ) { return $v instanceof WP_Error; }
function __( $s ) { return $s; }
function add_action() {}
function add_filter() {}
function wp_strip_all_tags( $s ) { return strip_tags( (string) $s ); }
function wp_date( $f, $t = null ) { return gmdate( $f, null === $t ? time() : $t ); }
function wp_json_encode( $v ) { return json_encode( $v ); }
function get_bloginfo() { return 'Site'; }
$GLOBALS['opts'] = array();
function get_option( $k, $d = false ) { return $GLOBALS['opts'][ $k ] ?? $d; }
function update_option( $k, $v ) { $GLOBALS['opts'][ $k ] = $v; return true; }
function insightweb_si_key() { return 'key'; }
function insightweb_key_scrub( $m ) { return $m; }
function insightweb_si_rising_market() { return array( 'country' => 'IN', 'language' => 'en' ); }
function sanitize_key( $k ) { return strtolower( (string) $k ); }
function insightweb_si_rising_lists() { return array( 'anchor' => 'animal welfare', 'interest' => array( 'stray dogs', 'rabies' ) ); }
function insightweb_si_rising_sources() { return array( 'trends_interest' => array( 'every' => 31 * DAY_IN_SECONDS ) ); }
function insightweb_si_rising_receive( $body ) { $GLOBALS['received'][] = $body; return $body; }
function insightweb_si_norm( string $s ): string { return trim( strtolower( $s ) ); }
$GLOBALS['calls']  = 0;
$GLOBALS['answer'] = array( 'widgets' => array( array( 'id' => 'TIMESERIES', 'data' => array( 'default' => array( 'timelineData' => array( array( 'time' => '1', 'value' => array( 50 ) ) ) ) ) ) ) );
function wp_safe_remote_post() { ++$GLOBALS['calls']; return array( 'code' => 200, 'body' => json_encode( $GLOBALS['answer'] ) ); }
function wp_remote_retrieve_response_code( $r ) { return $r['code']; }
function wp_remote_retrieve_body( $r ) { return $r['body']; }
function insightweb_si_runs() { return array(); } // the run log: no earlier run, so every term is asked (trends retry state, A11).
require dirname( __DIR__ ) . '/includes/integrations/trends.php';
require dirname( __DIR__ ) . '/includes/integrations/brightdata.php';

$fail = 0;
function chk( $ok, $what ) { global $fail; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n"; if ( ! $ok ) { ++$fail; } }

// 1. One series: billed, nothing stored, paused until next due.
chk( ! insightweb_si_brightdata_paused( 'trends_interest' ), 'not paused at first' );
$r = insightweb_si_brightdata_interest_run();
chk( 1 === $GLOBALS['calls'] && ! $r['obs'], 'one billed request, nothing stored' );
$until = insightweb_si_brightdata_pause( 'trends_interest' );
chk( insightweb_si_brightdata_paused( 'trends_interest' ) && abs( $until - ( time() + 31 * DAY_IN_SECONDS ) ) < 5, 'paused until the source is next due (31 days)' );
chk( false !== strpos( $r['error'], 'not asked for Trends interest again until ' . gmdate( 'j M Y', $until ) ), 'the run says until when' );

// 2. The daily event checks the pause before asking.
$src = (string) file_get_contents( dirname( __DIR__ ) . '/includes/integrations/trends.php' );
chk( 1 === preg_match( "/insightweb_si_trends_due\( 'trends_interest' \) && ! insightweb_si_brightdata_paused\( 'trends_interest' \)/", $src ), 'the daily Trends event skips Bright Data interest while paused' );

// 3. Dry runs and runs that stored figures do not pause.
insightweb_si_brightdata_pause( 'trends_interest', 0 );
insightweb_si_brightdata_interest_run( true );
chk( ! insightweb_si_brightdata_paused( 'trends_interest' ), 'a dry run does not pause' );
$GLOBALS['answer'] = array( 'widgets' => array( array( 'id' => 'TIMESERIES', 'data' => array( 'default' => array( 'timelineData' => array( array( 'time' => '1', 'value' => array( 40, 80, 10 ) ) ) ) ) ) ) );
$r = insightweb_si_brightdata_interest_run();
chk( $r['obs'] && ! insightweb_si_brightdata_paused( 'trends_interest' ), 'a run that stored figures does not pause' );

// 4. A passing key Test clears the pause.
insightweb_si_brightdata_pause( 'trends_interest', time() + DAY_IN_SECONDS );
chk( true === insightweb_key_test_brightdata( 'key' ) && ! insightweb_si_brightdata_paused( 'trends_interest' ), 'a passing key Test clears the pause' );

echo $fail ? "\n{$fail} failed\n" : "\nall ok\n";
exit( $fail ? 1 : 0 );
