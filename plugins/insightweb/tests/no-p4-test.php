<?php
/**
 * Test (no WordPress): the priority scale is P1 to P3 (insightweb_si_priority() returns nothing else), so the daily run log
 * and the Overview Sources row do not count or show a P4.
 *
 * Usage: php plugins/insightweb/tests/no-p4-test.php
 *
 * @package insightweb
 */

$fails = 0;
function t( $ok, $name ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { ++$fails; } }

$root = dirname( __DIR__ );
$cron = (string) file_get_contents( $root . '/includes/cron/cron.php' );
$jobs = (string) file_get_contents( $root . '/admin/sections/overview/jobs.php' );
$calc = (string) file_get_contents( $root . '/includes/functions/compute.php' );

t( 1 === preg_match( "/foreach \( array\( 'P1', 'P2', 'P3' \) as \\\$p \)/", $cron ), 'the run log counts P1, P2 and P3' );
t( false === strpos( $cron, 'P4' ), 'cron.php does not mention P4' );
t( false === strpos( $jobs, 'P4' ), 'the Sources row does not mention P4' );
t( 1 === preg_match( '/P1 %1\$s, P2 %2\$s, P3 %3\$s\'/', $jobs ), 'the Sources row sentence lists P1, P2, P3' );
t( false === strpos( $calc, "'P4'" ), 'insightweb_si_priority() returns no P4 (assignment unchanged)' );

echo $fails ? "\n$fails failed\n" : "\nall ok\n";
exit( $fails ? 1 : 0 );
