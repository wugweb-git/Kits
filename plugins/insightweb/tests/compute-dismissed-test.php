<?php
/**
 * The daily keyword run reads a keyword row's "dismissed" flag. The row query in insightweb_si_compute() does not select
 * that column, so the read raised "Undefined property: stdClass::$dismissed" on every row (a PHP warning). The guard is
 * isset(): with the column absent the branch is not taken, as before, so nothing else changes.
 *
 * The test takes the real condition from includes/functions/compute.php and evaluates it on a row without the column.
 * It fails if that evaluation raises any warning.
 *
 * Usage: php plugins/insightweb/tests/compute-dismissed-test.php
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

$code = (string) file_get_contents( dirname( __DIR__ ) . '/includes/functions/compute.php' );
$ok   = preg_match( '/if \( ([^\n{}]+?) \) \{\s*\n\s*insightweb_kw_daily_decision\(/', $code, $m ) === 1;
$chk( $ok, 'compute.php: the dismissed branch is found (its condition)' );
$cond = $ok ? $m[1] : '0';

// A row as the daily run's SELECT returns it: no dismissed column.
$r = (object) array( 'id' => 1, 'label' => 'example', 'roles' => 0 );

$warnings = array();
set_error_handler(
	function ( $no, $str ) use ( &$warnings ) {
		$warnings[] = $str;
		return true;
	}
);
$value = eval( 'return (bool) ( ' . $cond . ' );' );
restore_error_handler();

$chk( array() === $warnings, 'dismissed guard: no warning on a row without the column' . ( $warnings ? ' [' . implode( '; ', $warnings ) . ']' : '' ) );
$chk( false === $value, 'dismissed guard: a row without the column is not treated as dismissed' );

// A dismissed row still takes the branch.
$r->dismissed = 1;
$chk( true === eval( 'return (bool) ( ' . $cond . ' );' ), 'dismissed guard: a row with dismissed = 1 takes the branch' );

echo $fail ? "$fail failed\n" : "All passed\n";
exit( $fail ? 1 : 0 );
