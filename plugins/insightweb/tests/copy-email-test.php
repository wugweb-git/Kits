<?php
/**
 * The report email and the crawler alert say what is true (19 Dec 2026, copy deck, branch 4).
 * 1. The report subject says whose report it is; the crawler alert subject keeps the first problem after a plain opening.
 * 2. The "nothing to send" notice gives the daily time it depends on, which is 07:10 (cron.php), not a guessed time.
 * 3. The "could not be sent" notice names the next step that exists: check the email settings, then try again.
 * Failing-first: this test fails until the wording changes.
 *
 * Usage: php plugins/insightweb/tests/copy-email-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test that reads the source; no WordPress needed.

$root  = dirname( __DIR__ );
$fails = 0;
$read  = function ( $f ) use ( $root ) {
	return (string) file_get_contents( $root . '/' . $f );
};
$must  = function ( $src, $needle, $why ) use ( &$fails ) {
	if ( false === strpos( $src, $needle ) ) {
		$fails++;
		echo 'FAIL ' . $why . "\n";
	}
};
$mustnot = function ( $src, $needle, $why ) use ( &$fails ) {
	if ( false !== strpos( $src, $needle ) ) {
		$fails++;
		echo 'FAIL ' . $why . "\n";
	}
};

$email = $read( 'includes/cron/report-email.php' );
$must( $email, "'%1\$s: your %2\$s'", 'report subject is not "{site}: your {report}"' );
$must( $email, "daily update at 07:10 has not stored a Search Console day yet", 'nothing-to-send notice does not name the 07:10 daily update' );
$mustnot( $email, 'Nothing to send yet: no Search Console day is stored.', 'nothing-to-send notice still has the old sentence' );
$must( $email, "email settings, then try again.", 'could-not-send notice does not name the next step' );
$mustnot( $email, "email setup.", 'could-not-send notice still has the old sentence' );

$crawl = $read( 'includes/integrations/crawl-check.php' );
$must( $crawl, 'some crawlers cannot read some pages: ', 'crawler alert subject does not say what broke after a plain opening' );
$mustnot( $crawl, 'crawler access problem', 'crawler alert subject still says "crawler access problem"' );

$all = $email . $crawl;
$mustnot( $all, '07:15', 'a guessed 07:15 time is still in the copy' );

if ( 0 === $fails ) {
	echo "ok: the report and crawler alert say what is true\n";
	exit( 0 );
}
echo 'FAIL=' . $fails . "\n";
exit( 1 );
