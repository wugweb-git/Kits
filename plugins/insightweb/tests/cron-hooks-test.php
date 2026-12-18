<?php
/**
 * Tests (no WordPress, no network): the cron hooks list (includes/core/sources.php) names every scheduled job of the
 * plugin, so Delete data, deactivation and the stalled-jobs notice see them. A26: the reader's daily job and the favicon
 * job were missing from it.
 *
 * The list is read from the source file, as tests/brand-logos-test.php reads its helpers.
 *
 * Usage: php plugins/insightweb/tests/cron-hooks-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test runner.

$base = __DIR__ . '/../';
$fail = 0;
$ok   = function ( $name, $cond ) use ( &$fail ) {
	if ( ! $cond ) {
		++$fail;
		echo "FAIL: $name\n";
	} else {
		echo "ok   $name\n";
	}
};

$src = file_get_contents( $base . 'includes/core/sources.php' );
if ( ! preg_match( '/^function insightweb_si_cron_hooks\(\).*?^\}/ms', $src, $m ) ) {
	fwrite( STDERR, "FAIL: insightweb_si_cron_hooks not found\n" );
	exit( 1 );
}
$body = $m[0];

$reader = file_get_contents( $base . 'includes/integrations/rest-reader.php' );
$icons  = file_get_contents( $base . 'includes/integrations/referrer-icons.php' );
$ok( 'the reader event is named insightweb_reader_run', 1 === preg_match( "/INSIGHTWEB_READER_EVENT\s*=\s*'insightweb_reader_run'/", $reader ) );
$ok( 'the favicon event is named insightweb_fetch_favicons', false !== strpos( $icons, "'insightweb_fetch_favicons'" ) );
$ok( 'the reader job is in the cron hooks list', false !== strpos( $body, "'insightweb_reader_run'" ) );
$ok( 'the favicon job is in the cron hooks list', false !== strpos( $body, "'insightweb_fetch_favicons'" ) );

echo $fail ? "FAILED\n" : "All passed\n";
exit( $fail ? 1 : 0 );
