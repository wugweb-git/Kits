<?php
/**
 * Test (no WordPress): the notice after a Settings run does not send the owner to per-source notices that no screen shows
 * (they moved to the Schedule table on Settings, commit 570609c5); it names Settings → Schedule.
 *
 * Usage: php plugins/insightweb/tests/run-finished-notice-test.php
 *
 * @package insightweb
 */

$fails = 0;
function t( $ok, $name ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { ++$fails; } }

$src = (string) file_get_contents( dirname( __DIR__ ) . '/admin/screen.php' );
t( false === strpos( $src, 'See the notices above for each source' ), 'the run notice does not point at notices that are not shown' );
t( 1 === preg_match( "/'Run finished\\. See Settings → Schedule for each source\\.'/", $src ), 'the run notice names Settings → Schedule' );

t( false === strpos( $src, 'function insightweb_screen_notices' ), 'the unused insightweb_screen_notices() is gone' );
t( false === strpos( $src, 'function insightweb_screen_source_notices' ), 'the unused insightweb_screen_source_notices() is gone' );
t( 1 === preg_match( '/function insightweb_screen_action_notices\(/', $src ), 'the used insightweb_screen_action_notices() stays' );

echo $fails ? "\n$fails failed\n" : "\nall ok\n";
exit( $fails ? 1 : 0 );
