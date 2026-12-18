<?php
/**
 * The inside crawler check (includes/integrations/crawl-check.php) paces its requests to this server and asks again
 * once after a pause when the server gives no answer, so a busy host's own PHP workers are not taken for a problem
 * (audit A19: 66 requests back to back from cron; a starved host produced "no answer" emails).
 *
 * Checks the source, as brightdata-pause-test does: this needs WordPress for a live run.
 *
 * Usage: php plugins/insightweb/tests/crawl-check-pacing-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test.
$fail = 0;
$chk  = function ( bool $ok, string $what ) use ( &$fail ): void {
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n";
	if ( ! $ok ) {
		++$fail;
	}
};
$src = (string) file_get_contents( dirname( __DIR__ ) . '/includes/integrations/crawl-check.php' );

$chk( 1 === preg_match( '/const INSIGHTWEB_SI_CRAWL_PAUSE\s*=\s*([0-9.]+)/', $src, $m ) && (float) $m[1] >= 1, 'pacing: the inside run has a pause of at least one second between requests' );
$chk( 1 === preg_match( '/sleep\(\s*INSIGHTWEB_SI_CRAWL_PAUSE\s*\)/', $src ), 'pacing: the inside loop sleeps INSIGHTWEB_SI_CRAWL_PAUSE between requests' );
$chk( 1 === preg_match( "/INSIGHTWEB_SI_CRAWL_RETRY_PAUSE|'retry'\s*=>|retry_needed|\\\$retry/", $src ), 'retry: a server request with no answer is asked again after a pause' );
$chk( 1 === preg_match( '/insightweb_si_crawl_over_time\( \$start, time\(\) \)/', $src ) && 1 === preg_match( '/return \$now - \$start > INSIGHTWEB_SI_CRAWL_TIME/', $src ), 'bounded: the run still stops at INSIGHTWEB_SI_CRAWL_TIME, checked after the pauses' );

echo $fail ? "$fail failed\n" : "All passed\n";
exit( $fail ? 1 : 0 );
