<?php
/**
 * The plugin header says Rank Math is optional. It said InsightWeb needs Rank Math; the code reads Rank Math only when
 * it is active (INSIGHTWEB_RANKMATH_ACTIVE, set in includes/core/bootstrap.php).
 *
 * Usage: php plugins/insightweb/tests/header-rank-math-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line text check.
$fail = 0;
$chk  = function ( bool $ok, string $what ) use ( &$fail ): void {
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n";
	if ( ! $ok ) {
		++$fail;
	}
};

$code   = (string) file_get_contents( dirname( __DIR__ ) . '/insightweb.php' );
$header = substr( $code, 0, (int) strpos( $code, '*/' ) );
$chk( false === stripos( $header, 'needs Rank Math' ), 'header: does not say InsightWeb needs Rank Math' );
$chk( false !== stripos( $header, 'Rank Math is optional' ), 'header: says Rank Math is optional' );
$chk( false !== strpos( $header, 'INSIGHTWEB_RANKMATH_ACTIVE' ), 'header: names the flag that is checked' );
$chk( (bool) preg_match( '/define\(\s*.INSIGHTWEB_RANKMATH_ACTIVE/', (string) file_get_contents( dirname( __DIR__ ) . '/includes/core/bootstrap.php' ) ), 'the flag is defined in bootstrap.php (the header points at a real check)' );

echo $fail ? "$fail failed\n" : "All passed\n";
exit( $fail ? 1 : 0 );
